<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Services\Assembly\Stations;

use DomainSystem\Plugins\domain_drop\Contracts\Assembly\AssemblyStationInterface;
use DomainSystem\Plugins\domain_drop\Contracts\Assembly\ProductAssemblyContextInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;

/**
 * Estação 2: Extração de Detalhes e SKUs
 *
 * Obtém a árvore completa do produto (preço de custo original, variações de SKU e estoque).
 * Documentação de referência: ae-product-management.pdf (aliexpress.ds.product.get)
 */
class ProductDetailExtractionStation implements AssemblyStationInterface
{
    private ?AliExpressApiClientInterface $apiClient;

    public function __construct(?AliExpressApiClientInterface $apiClient = null)
    {
        $this->apiClient = $apiClient;
    }

    public function getName(): string
    {
        return 'ProductDetailExtraction';
    }

    public function process(ProductAssemblyContextInterface $context): ProductAssemblyContextInterface
    {
        $id = (string) $context->get('id');

        // Se já tiver dados enriquecidos de SKU no contexto, aproveita
        $skus = $context->get('skus', []);
        $price = (float) $context->get('price', $context->get('target_sale_price', $context->get('cost_price_usd', 0.0)));
        $images = $context->get('images', []);
        $mainImage = (string) $context->get('main_image', $context->get('image_url', ''));

        // Se o cliente da API estiver disponível e faltarem detalhes críticos, consulta a API oficial
        if ($this->apiClient !== null && (empty($skus) || $price <= 0.0 || empty($mainImage))) {
            try {
                if (method_exists($this->apiClient, 'getProductDetails')) {
                    $detailResponse = $this->apiClient->getProductDetails($id);
                } elseif (method_exists($this->apiClient, 'getProductDetail')) {
                    $detailResponse = $this->apiClient->getProductDetail($id);
                } else {
                    $detailResponse = [];
                }
                $result = $detailResponse['aliexpress_ds_product_get_response']['result'] 
                    ?? ($detailResponse['result'] 
                    ?? (isset($detailResponse['ae_item_base_info_dto']) || isset($detailResponse['ae_item_sku_info_dtos']) ? $detailResponse : null));

                if (!$result) {
                    // Se a API devolveu erro explícito (ex.: ITEM_ID_NOT_FOUND, OFFLINE, PRODUCT_NOT_FOUND), aborta sempre
                    $errPayload = is_array($detailResponse['error_response'] ?? null)
                        ? $detailResponse['error_response']
                        : (is_array($detailResponse['aliexpress_ds_product_get_response'] ?? null)
                            ? $detailResponse['aliexpress_ds_product_get_response']
                            : $detailResponse);
                    $rspCode = trim((string)($errPayload['rsp_code'] ?? ($errPayload['code'] ?? '')));
                    $rspMsg = trim((string)($errPayload['rsp_msg'] ?? ($errPayload['msg'] ?? ($errPayload['sub_msg'] ?? ''))));
                    $hasNotFoundErr = ($rspCode !== '' && $rspCode !== '0' && $rspCode !== '200')
                        || ($rspCode === '200' && is_array($detailResponse['aliexpress_ds_product_get_response'] ?? null) && empty($detailResponse['aliexpress_ds_product_get_response']['result']))
                        || preg_match('/ITEM_ID_NOT_FOUND|ITEM_NOT_FOUND|NOT_FOUND|NOT_EXIST|OFFLINE|INVALID_PRODUCT|REMOVED|NOT\s+ALLOWED\s+TO\s+THIS\s+COUNTRY|SHIP_TO_COUNTRY_PROHIBITED|ALL\s+SKU\s+UNSALEABLE/i', $rspMsg) === 1;

                    $shared = $context->getSharedOptions();
                    $requireLiveDetail = !empty($shared['require_live_api_detail']);
                    if ($hasNotFoundErr || $requireLiveDetail || $price <= 0.0 || empty($mainImage)) {
                        return $context->abort($this->getName(), "Produto {$id} fora do ar, removido ou indisponível no fornecedor" . ($rspMsg !== '' ? " ({$rspMsg})" : '') . '.');
                    }
                } else {
                    $baseInfo = is_array($result['ae_item_base_info_dto'] ?? null) ? $result['ae_item_base_info_dto'] : [];
                    if ($baseInfo !== []) {
                        $context->set('ae_item_base_info_dto', $baseInfo);
                        $statusType = strtolower(trim((string)($baseInfo['product_status_type'] ?? '')));
                        if ($statusType !== '' && $statusType !== 'onselling') {
                            return $context->abort($this->getName(), "Produto {$id} inativo no fornecedor (product_status_type={$statusType}).");
                        }
                        if (!empty($baseInfo['ws_offline_date'])) {
                            $offlineTs = strtotime((string)$baseInfo['ws_offline_date']);
                            if ($offlineTs !== false && $offlineTs < time()) {
                                return $context->abort($this->getName(), "Produto {$id} expirado no fornecedor (ws_offline_date={$baseInfo['ws_offline_date']}).");
                            }
                        }
                    }
                    $multiMedia = is_array($result['ae_multimedia_info_dto'] ?? null) ? $result['ae_multimedia_info_dto'] : [];

                    $title = $result['item_title'] ?? $result['subject'] ?? $result['product_title'] ?? ($baseInfo['subject'] ?? $context->get('title'));
                    $context->set('title', $title);
                    if (!empty($baseInfo['detail']) || !empty($result['product_description'])) {
                        $context->set('description', (string)($result['product_description'] ?? $baseInfo['detail']));
                    }
                    $existingCurrency = strtoupper(trim((string)$context->get('currency', '')));
                    $detailCurrency = strtoupper(trim((string)(
                        $result['target_sale_price_currency']
                        ?? $result['targetSalePriceCurrency']
                        ?? ($baseInfo['currency_code'] ?? '')
                    )));
                    // Só altera a moeda do contexto se ainda não estava em BRL (evita sobrescrever BRL -> USD e multiplicar por 5.80x)
                    if ($existingCurrency !== 'BRL' && $existingCurrency !== 'R$' && $detailCurrency !== '') {
                        $context->set('currency', $detailCurrency);
                    }

                    // Imagem principal e galeria (atômicas com o título retornado por aliexpress.ds.product.get)
                    $explicitDetailMainImage = '';
                    if (!empty($result['item_main_image_url'])) {
                        $explicitDetailMainImage = (string)$result['item_main_image_url'];
                    } elseif (!empty($result['product_main_image_url'])) {
                        $explicitDetailMainImage = (string)$result['product_main_image_url'];
                    } elseif (!empty($result['image_url'])) {
                        $explicitDetailMainImage = (string)$result['image_url'];
                    }
                    $rawGallery = $result['item_image_urls'] ?? ($multiMedia['image_urls'] ?? null);
                    if (!empty($rawGallery)) {
                        $images = array_values(is_array($rawGallery) ? $rawGallery : array_filter(array_map('trim', explode(';', (string)$rawGallery))));
                    }
                    if ($explicitDetailMainImage !== '') {
                        $mainImage = $explicitDetailMainImage;
                    } elseif (!empty($images[0]) && is_string($images[0])) {
                        // Sempre sincroniza a imagem principal com a galeria oficial deste ID para evitar mistura título/imagem
                        $mainImage = (string)$images[0];
                    }

                    // Preço bruto vindo da resposta do detalhe
                    $resPrice = (float)($result['target_sale_price'] ?? ($result['targetSalePrice'] ?? ($result['sale_price'] ?? ($result['salePrice'] ?? ($result['price'] ?? ($baseInfo['offer_sale_price'] ?? 0.0))))));
                    if ($price <= 0.0 && $resPrice > 0.0) {
                        $price = $resPrice;
                        if ($detailCurrency !== '') {
                            $context->set('currency', $detailCurrency);
                        }
                    }

                    // Extração robusta de SKUs (suporta lista direta, wrapper d_t_o e SKU único associativo)
                    $rawSkus = $result['ae_item_sku_info_dtos']['ae_item_sku_info_d_t_o']
                        ?? ($result['ae_item_sku_info_dtos'] ?? []);
                    $skuMatrix = [];
                    if (is_array($rawSkus) && !empty($rawSkus)) {
                        $skuMatrix = (isset($rawSkus['sku_id']) || isset($rawSkus['id']) || isset($rawSkus['offer_sale_price']) || isset($rawSkus['sku_price']))
                            ? [$rawSkus]
                            : $rawSkus;
                    }
                    if (!empty($skuMatrix)) {
                        $parsedSkus = [];
                        $totalStock = 0;
                        $hasExplicitStockField = false;
                        foreach ($skuMatrix as $sku) {
                            if (!is_array($sku)) continue;
                            $skuPrice = (float)($sku['offer_sale_price'] ?? $sku['sku_price'] ?? 0.0);
                            if (array_key_exists('sku_available_stock', $sku) || array_key_exists('ipm_sku_stock', $sku)) {
                                $hasExplicitStockField = true;
                            }
                            $skuStock = (int)($sku['sku_available_stock'] ?? $sku['ipm_sku_stock'] ?? 0);
                            $totalStock += max(0, $skuStock);
                            $skuId = (string)($sku['sku_id'] ?? '');

                            $parsedSku = $sku;
                            $parsedSku['sku_id'] = $skuId;
                            $parsedSku['price'] = $skuPrice;
                            $parsedSku['offer_sale_price'] = $skuPrice;
                            $parsedSku['sku_price'] = $skuPrice;
                            $parsedSku['stock'] = $skuStock;
                            $parsedSku['sku_available_stock'] = $skuStock;
                            $parsedSku['sku_attr'] = $sku['sku_attr'] ?? '';
                            $parsedSkus[] = $parsedSku;

                            if ($price <= 0.0 && $skuPrice > 0.0) {
                                $price = $skuPrice;
                            }
                        }
                        if ($hasExplicitStockField && $totalStock <= 0) {
                            return $context->abort($this->getName(), "Produto {$id} esgotado no fornecedor (estoque total = 0 em todos os SKUs).");
                        }
                        $context->set('skus', $parsedSkus);
                        $context->set('ae_item_sku_info_dtos', $result['ae_item_sku_info_dtos']);
                    }

                    if (!empty($result['store_info'])) {
                        $context->set('store_info', $result['store_info']);
                    }
                    if (!empty($result['ae_store_info'])) {
                        $context->set('store_info', $result['ae_store_info']);
                        $context->set('ae_store_info', $result['ae_store_info']);
                    }

                    // Extração de Propriedades Técnicas Oficiais (ae_item_property_dtos)
                    if (!empty($result['ae_item_property_dtos'])) {
                        $context->set('ae_item_property_dtos', $result['ae_item_property_dtos']);
                    }
                    if (!empty($result['properties'])) {
                        $context->set('properties', $result['properties']);
                    }

                    // Extração de Guia e Tabela de Tamanhos Oficial
                    $sizeChartData = $result['size_chart'] ?? ($result['size_chart_info'] ?? ($result['size_chart_url'] ?? null));
                    if (!empty($sizeChartData)) {
                        $context->set('size_chart', $sizeChartData);
                    }

                    // Extração de Destaques Comerciais
                    if (!empty($result['sellingPoints'])) {
                        $context->set('sellingPoints', $result['sellingPoints']);
                    }

                    // Extração Oficial de Vídeo Demonstrativo (ae-product-management.pdf / ae_multimedia_info_dto)
                    $videoUrl = (string)$context->get('video_url', '');
                    if (empty($videoUrl) && !empty($result['ae_multimedia_info_dto']['ae_video_dtos'])) {
                        $vDtos = $result['ae_multimedia_info_dto']['ae_video_dtos'];
                        $vItem = $vDtos['ae_video_d_t_o'] ?? ($vDtos[0] ?? null);
                        if (is_array($vItem)) {
                            $firstV = isset($vItem[0]) ? $vItem[0] : $vItem;
                            if (!empty($firstV['media_url'])) {
                                $videoUrl = (string)$firstV['media_url'];
                            }
                        }
                    }
                    if (empty($videoUrl) && !empty($result['product_video_url'])) {
                        $videoUrl = (string)$result['product_video_url'];
                    }
                    if (!empty($videoUrl)) {
                        if (str_starts_with($videoUrl, '//')) {
                            $videoUrl = 'https:' . $videoUrl;
                        }
                        $context->set('video_url', $videoUrl);
                    }
                }
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                $isFactualUnavailable = preg_match(
                    '/ITEM_ID_NOT_FOUND|ITEM_NOT_FOUND|PRODUCT_NOT_FOUND|NOT_EXIST|OFFLINE|DELETED|REMOVED|NOT\s+ALLOWED\s+TO\s+THIS\s+COUNTRY|SHIP_TO_COUNTRY_PROHIBITED|ALL\s+SKU\s+UNSALEABLE|DELIVERY_NOT_AVAILABLE/i',
                    $errMsg
                ) === 1;
                if ($isFactualUnavailable || $price <= 0.0 || empty($mainImage)) {
                    return $context->abort($this->getName(), "Produto {$id} indisponível no fornecedor: {$errMsg}");
                }
            }
        }

        $context->set('main_image', $mainImage);
        $context->set('images', $images);
        $context->set('raw_price', $price);

        return $context->recordStationPass($this->getName(), [
            'has_skus' => !empty($context->get('skus')),
            'raw_price' => $price,
            'has_images' => !empty($mainImage)
        ]);
    }
}
