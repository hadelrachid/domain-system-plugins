<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMediaSyncInterface;
use DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto;
use Throwable;

/**
 * Controller especializado em Mídia, Galerias e Vídeos de Produtos (SRP).
 */
class DropshipMediaAdminController
{
    public function __construct(
        private readonly DropshipCatalogRepositoryInterface $catalogRepo,
        private readonly SessionManagerInterface $session,
        private readonly CurrencyConverterInterface $currencyConverter,
        private readonly ?ProductMediaSyncInterface $mediaSync = null
    ) {
    }

    /**
     * Faz download/streaming seguro do vídeo promocional oficial do produto (.mp4)
     * para veiculação de anúncios em redes sociais (TikTok, Reels, Facebook Ads, WhatsApp).
     */
    public function downloadVideo(Request $request): ResponseInterface
    {
        $id = (int)$request->input('id', 0);
        $urlParam = trim((string)$request->input('url', ''));
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        $videoUrl = '';
        $slug = 'produto';

        if ($urlParam !== '' && (filter_var($urlParam, FILTER_VALIDATE_URL) || str_starts_with($urlParam, '//'))) {
            $videoUrl = str_starts_with($urlParam, '//') ? ('https:' . $urlParam) : $urlParam;
        }

        if ($videoUrl === '' && $id > 0) {
            $product = $this->catalogRepo->findById($id);
            if ($product !== null) {
                $slug = $product->slug ?: 'produto';
                $videoUrl = (string)($product->attributes['video_url'] ?? '');
                if ($videoUrl === '' && !empty($product->description)) {
                    if (preg_match('/<source\s+src="([^"]+\.mp4[^"]*)"/i', $product->description, $mVid)) {
                        $videoUrl = $mVid[1];
                    }
                }
            }
        }

        if ($videoUrl === '') {
            $this->session->setFlash('error', 'Este produto não possui arquivo de vídeo cadastrado pelo fornecedor.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        if (str_starts_with($videoUrl, '//')) {
            $videoUrl = 'https:' . $videoUrl;
        }

        $host = strtolower((string)parse_url($videoUrl, PHP_URL_HOST));
        $scheme = strtolower((string)parse_url($videoUrl, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            $this->session->setFlash('error', 'URL de vídeo com protocolo inválido.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        // Bloqueia IPs privados e loopback (SSRF prevention)
        $ip = gethostbyname($host);
        if ($ip !== $host && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $this->session->setFlash('error', 'Acesso a endereços de rede privada não é permitido.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $cleanSlug = preg_replace('/[^a-zA-Z0-9_-]/', '-', $slug ?: 'produto') ?: 'video';
        $filename = "{$cleanSlug}-video.mp4";

        // Download seguro via cURL com SSL estrito e retorno via objeto Response
        $ch = curl_init($videoUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        curl_setopt($ch, CURLOPT_TIMEOUT, 120);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $videoBody = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($videoBody) || $videoBody === '' || $httpCode >= 400) {
            $this->session->setFlash('error', 'Não foi possível baixar o vídeo do fornecedor no momento.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        return new Response($videoBody, 200, [
            'Content-Type'        => 'video/mp4',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control'       => 'public, must-revalidate, max-age=0',
            'Pragma'              => 'public',
        ]);
    }

    public function syncImages(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        if ($this->mediaSync === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Serviço de sincronização de mídia indisponível.'], 503);
            }
            $this->session->setFlash('error', 'Serviço de sincronização de mídia indisponível.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $updated = $this->mediaSync->syncProductMedia((int)$id);
            $images = $this->filterImageUrls(array_merge([$updated->mainImageUrl], $updated->images));
            $mainImageUrl = $updated->mainImageUrl ?: ($images[0] ?? '');
            $imgCount = count($images);
            $msg = "🔄 Produto '{$updated->title}' sincronizado com sucesso! {$imgCount} foto(s) em alta resolução carregada(s).";

            if ($isAjax) {
                $rate = $this->currencyConverter->getExchangeRate('USD', 'BRL');
                if ($rate <= 0) {
                    $rate = 5.50;
                }
                return new JsonResponse([
                    'success'        => true,
                    'message'        => $msg,
                    'title'          => $updated->title,
                    'main_image_url' => $mainImageUrl,
                    'images'         => $images,
                    'count'          => $imgCount,
                    'sale_formatted' => 'R$ ' . number_format($updated->salePriceBrl, 2, ',', '.'),
                    'cost_formatted' => 'R$ ' . number_format($updated->costPriceUsd * $rate, 2, ',', '.'),
                    'cost_price_usd' => $updated->costPriceUsd,
                ]);
            }

            $this->session->setFlash('success', $msg);
        } catch (Throwable $e) {
            $prodId = (int)$id;
            $autoPurge = filter_var($request->input('auto_purge', false), FILTER_VALIDATE_BOOLEAN);
            $isNotFoundOnSupplier = str_starts_with($e->getMessage(), 'PAGINA_NAO_ENCONTRADA:')
                || stripos($e->getMessage(), 'Página não encontrada') !== false
                || stripos($e->getMessage(), 'não foi encontrado') !== false
                || stripos($e->getMessage(), 'não está mais disponível') !== false
                || stripos($e->getMessage(), 'Item no longer available') !== false;

            if (($isNotFoundOnSupplier || $autoPurge) && $prodId > 0) {
                $this->catalogRepo->delete($prodId);
                $delMsg = "🗑️ Produto #{$prodId} excluído automaticamente: fornecedor sem estoque, link desativado ou página não encontrada no AliExpress.";
                if ($isAjax) {
                    return new JsonResponse([
                        'success'    => false,
                        'deleted'    => true,
                        'reason'     => 'not_found',
                        'product_id' => $prodId,
                        'message'    => $delMsg,
                    ], 200);
                }
                $this->session->setFlash('success', $delMsg);
                return Response::redirect($baseUrl . '/admin/dropship');
            }

            if (str_starts_with($e->getMessage(), 'SDK_NAO_AUTORIZADO:')) {
                $authMsg = "🔑 Access Token OAuth do AliExpress não autorizado em Configurações & API: o produto #{$prodId} foi preservado publicado sem recorrer a scraping.";
                if ($isAjax) {
                    return new JsonResponse([
                        'success'         => false,
                        'temporary_block' => true,
                        'product_id'      => $prodId,
                        'message'         => $authMsg,
                    ], 200);
                }
                $this->session->setFlash('warning', $authMsg);
                return Response::redirect($baseUrl . '/admin/dropship');
            }

            if (str_starts_with($e->getMessage(), 'BLOQUEIO_TEMPORARIO_FORNECEDOR:')) {
                $tempMsg = "⏳ Verificação anti-robô temporária (captcha) do AliExpress: o produto #{$prodId} foi preservado publicado sem alterações.";
                if ($isAjax) {
                    return new JsonResponse([
                        'success'         => false,
                        'temporary_block' => true,
                        'product_id'      => $prodId,
                        'message'         => $tempMsg,
                    ], 200);
                }
                $this->session->setFlash('warning', $tempMsg);
                return Response::redirect($baseUrl . '/admin/dropship');
            }

            // Regra de Integridade: Se houve erro de conteúdo sem fotos, move para Rascunho
            if ($prodId > 0) {
                $this->catalogRepo->updateStatus($prodId, 'draft');
            }

            $errMsg = "⚠️ Fornecedor não encontrado ou sem fotos reais: {$e->getMessage()}. O produto foi despublicado da loja e movido para Rascunho / Fila de Exclusão.";
            if ($isAjax) {
                return new JsonResponse([
                    'success'      => false,
                    'message'      => $errMsg,
                    'unregistered' => true,
                    'product_id'   => $prodId,
                    'new_status'   => 'draft'
                ], 422);
            }
            $this->session->setFlash('warning', $errMsg);
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function updateImages(Request $request, string $id): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        $isAjax = $this->isAjaxOrJson($request);

        if (!$this->verifyCsrf($request)) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Token de segurança expirado.'], 403);
            }
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $product = $this->catalogRepo->findById((int)$id);
        if ($product === null) {
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => 'Produto não encontrado.'], 404);
            }
            $this->session->setFlash('error', 'Produto não encontrado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        $rawImages = $request->input('images_json');
        $parsedImages = [];
        if (is_string($rawImages) && trim($rawImages) !== '') {
            $decoded = json_decode($rawImages, true);
            if (is_array($decoded)) {
                $parsedImages = $decoded;
            }
        } elseif (is_array($request->input('images'))) {
            $parsedImages = $request->input('images');
        }

        $mainImageInput = trim((string)$request->input('main_image_url', ''));
        $validImages = $this->filterImageUrls($parsedImages);
        $validMain = $this->filterImageUrls([$mainImageInput])[0] ?? ($validImages[0] ?? '');

        if ($validMain === '' && empty($validImages)) {
            $errMsg = 'Informe pelo menos 1 URL de imagem HTTP/HTTPS válida.';
            if ($isAjax) {
                return new JsonResponse(['success' => false, 'message' => $errMsg], 422);
            }
            $this->session->setFlash('error', $errMsg);
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        // Garante que a imagem principal esteja na lista (em primeiro lugar)
        $orderedImages = $this->filterImageUrls(array_merge([$validMain], $validImages));

        $attributes = is_array($product->attributes) ? $product->attributes : [];
        if ($request->has('video_url')) {
            $videoInput = trim((string)$request->input('video_url', ''));
            if ($videoInput === '' || filter_var($videoInput, FILTER_VALIDATE_URL) || str_starts_with($videoInput, '//')) {
                if (str_starts_with($videoInput, '//')) {
                    $videoInput = 'https:' . $videoInput;
                }
                $attributes['video_url'] = $videoInput;
                $attributes['product_video_url'] = $videoInput;
            }
        }

        if (!isset($attributes['manual_overrides']) || !is_array($attributes['manual_overrides'])) {
            $attributes['manual_overrides'] = [];
        }
        $attributes['manual_overrides']['images'] = date('Y-m-d H:i:s');

        $updatedDto = new DropshipProductDto(
            aliexpressId: $product->aliexpressId,
            title: $product->title,
            slug: $product->slug,
            costPriceUsd: $product->costPriceUsd,
            salePriceBrl: $product->salePriceBrl,
            mainImageUrl: $validMain,
            images: $orderedImages,
            category: $product->category,
            description: $product->description,
            rating: $product->rating,
            ordersCount: $product->ordersCount,
            attributes: $attributes,
            status: $product->status,
            id: $product->id
        );

        $this->catalogRepo->save($updatedDto);

        $count = count($orderedImages);
        $savedVideoUrl = (string)($attributes['video_url'] ?? '');
        $msg = "🖼️ Galeria de '{$product->title}' atualizada! {$count} foto(s) salva(s).";

        if ($isAjax) {
            return new JsonResponse([
                'success'        => true,
                'message'        => $msg,
                'main_image_url' => $validMain,
                'images'         => $orderedImages,
                'video_url'      => $savedVideoUrl,
                'count'          => $count,
            ]);
        }

        $this->session->setFlash('success', $msg);
        return Response::redirect($baseUrl . '/admin/dropship');
    }

    public function syncQueue(Request $request): ResponseInterface
    {
        $products = $this->catalogRepo->list([], 500, 0);
        $items = [];
        $totalSingleOrEmpty = 0;
        $totalMulti = 0;

        foreach ($products as $p) {
            if ($p->id === null) {
                continue;
            }
            $images = !empty($p->images) ? array_values(array_filter($p->images)) : [];
            $imgCount = count($images);
            $hasMultiple = $imgCount > 1;

            if ($hasMultiple) {
                $totalMulti++;
            } else {
                $totalSingleOrEmpty++;
            }

            $items[] = [
                'id'            => (int)$p->id,
                'title'         => $p->title,
                'aliexpress_id' => $p->aliexpressId,
                'images_count'  => $imgCount,
                'needs_sync'    => !$hasMultiple,
                'category'      => $p->category,
                'main_image'    => $p->mainImageUrl,
            ];
        }

        return new JsonResponse([
            'success'               => true,
            'total'                 => count($items),
            'single_or_empty_count' => $totalSingleOrEmpty,
            'multi_count'           => $totalMulti,
            'items'                 => $items,
        ]);
    }

    public function syncAllImages(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';

        if (!$this->verifyCsrf($request)) {
            $this->session->setFlash('error', 'Token de segurança expirado.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        if ($this->mediaSync === null) {
            $this->session->setFlash('error', 'Serviço de sincronização de mídia indisponível.');
            return Response::redirect($baseUrl . '/admin/dropship');
        }

        try {
            $res = $this->mediaSync->syncAllCatalogMedia(true);
            $skipped = (int)($res['skipped_already_multiple'] ?? 0);
            $msg = "🔄 Varredura inteligente concluída: {$res['synced']} produto(s) sincronizado(s) com a galeria oficial.";
            if ($skipped > 0) {
                $msg .= " ({$skipped} produtos já possuíam galeria completa com mais de 1 foto e foram preservados).";
            }
            $this->session->setFlash('success', $msg);
        } catch (Throwable $e) {
            $this->session->setFlash('error', "Falha na sincronização em lote: " . $e->getMessage());
        }

        return Response::redirect($baseUrl . '/admin/dropship');
    }

    private function filterImageUrls(array $urls): array
    {
        $clean = [];
        $seenKeys = [];
        foreach ($urls as $raw) {
            if (!is_string($raw)) {
                continue;
            }
            $u = trim($raw);
            if ($u === '') {
                continue;
            }
            if (str_starts_with($u, '//')) {
                $u = 'https:' . $u;
            }
            if (!filter_var($u, FILTER_VALIDATE_URL)) {
                continue;
            }
            $scheme = strtolower((string)parse_url($u, PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                continue;
            }
            // Deduplica espelhos do mesmo arquivo entre ae-pic-a1.aliexpress-media.com e ae01.alicdn.com
            $dedupKey = $u;
            $host = strtolower((string)parse_url($u, PHP_URL_HOST));
            $path = (string)parse_url($u, PHP_URL_PATH);
            if (
                (str_contains($host, 'aliexpress-media.com') || str_contains($host, 'alicdn.com'))
                && preg_match('#/kf/([^/?\#]+)#i', $path, $kfMatch) === 1
            ) {
                $dedupKey = 'ae_kf:' . strtolower($kfMatch[1]);
            }
            if (!isset($seenKeys[$dedupKey])) {
                $seenKeys[$dedupKey] = true;
                $clean[] = $u;
            }
        }
        return $clean;
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', (string)$request->input('_csrf', (string)($request->server['HTTP_X_CSRF_TOKEN'] ?? '')));
        $expected = (string)$this->session->getCsrfToken();
        return $token !== '' && hash_equals($expected, $token);
    }

    private function isAjaxOrJson(Request $request): bool
    {
        $serverAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
        $serverFetch = !empty($_SERVER['HTTP_SEC_FETCH_DEST']) && $_SERVER['HTTP_SEC_FETCH_DEST'] === 'empty';
        $serverAccept = !empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json');
        $reqIsAjax = method_exists($request, 'isAjax') && $request->isAjax();
        return $serverAjax || $serverFetch || $serverAccept || $reqIsAjax;
    }
}
