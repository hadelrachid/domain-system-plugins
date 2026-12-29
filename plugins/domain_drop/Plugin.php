<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\commerce\Contracts\PurchasableItemResolverInterface;
use DomainSystem\Plugins\domain_drop\Adapters\DropshipProductPurchasableAdapter;
use DomainSystem\Plugins\domain_drop\Contracts\AiProductEnricherInterface;
use DomainSystem\Plugins\domain_drop\Contracts\AliExpressApiClientInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CategoryRegistryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CategoryTaxonomyInterface;
use DomainSystem\Plugins\domain_drop\Contracts\CurrencyConverterInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCatalogRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipCustomerRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipDisputeRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\DropshipOrderRepositoryInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductLinkScraperInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMediaSyncInterface;
use DomainSystem\Plugins\domain_drop\Contracts\ProductMiningServiceInterface;
use DomainSystem\Plugins\domain_drop\Contracts\StorefrontHomeProviderInterface;
use DomainSystem\Plugins\domain_drop\Controllers\CustomerAccountController;
use DomainSystem\Plugins\domain_drop\Controllers\DropshipAdminController;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCatalogRepository;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipCustomerRepository;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipDisputeRepository;
use DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipOrderRepository;
use DomainSystem\Plugins\domain_drop\Services\AiProductEnricherService;
use DomainSystem\Plugins\domain_drop\Services\AliExpressApiClient;
use DomainSystem\Plugins\domain_drop\Services\AliExpressLinkScraperService;
use DomainSystem\Plugins\domain_drop\Services\CategoryTaxonomyService;
use DomainSystem\Plugins\domain_drop\Services\CurrencyConverterService;
use DomainSystem\Plugins\domain_drop\Services\DisputeAttachmentService;
use DomainSystem\Plugins\domain_drop\Services\OrderSlaProgressService;
use DomainSystem\Plugins\domain_drop\Services\ProductMediaSyncService;
use DomainSystem\Plugins\domain_drop\Services\ProductMiningService;
use DomainSystem\Plugins\domain_drop\Services\SellerMediationService;
use DomainSystem\Plugins\domain_drop\Services\Storefront\ProductCardPresenter;
use DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontHomeProvider;
use DomainSystem\SystemApps\auth\Contracts\EmailSenderInterface;
use Throwable;

/**
 * ════════════════════════════════════════════════════════════════════════════
 * PLUGIN: DomainDrop (Motor Autônomo de Dropshipping & Mineração E-commerce)
 * ════════════════════════════════════════════════════════════════════════════
 *
 * Responsável pelo Hub central de dropshipping, integração direta com a API
 * AliExpress Open Platform (App ISV Drop Shipping 558628), conversão cambial
 * em tempo real, enriquecimento de produtos com IA e orquestração de catálogo.
 */
class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void
    {
    }

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db.schema');
        $os->requireLink('core.db');
        $os->requireLink('core.session');
        $os->requireLink('core.theme');
        $os->requireLink('core.events');
        if (method_exists($os, 'optionalLink')) {
            $os->optionalLink('core.i18n');
        }
        $os->requireLink('core.mailer');
        $os->listenHook('admin.menu');
        $os->listenHook('router.register');
        $os->listenHook('commerce.register_item_resolvers');
        $os->listenHook('commerce.register_stock_guards');
        $os->listenHook('commerce.register_external_order_context');
        $os->provideHook('domain_drop.resolve_api_client');
        $os->provideHook('domain_drop.register_tracking_providers');
        $os->provideHook('domain_drop.tracking.updated');
        $os->provideHook('domain_drop.product.unavailable');
        $os->provideHook('domain_drop.product.available');
        $os->provideHook('media.resolve_url');
        $os->provideHook('media.ingest.enqueue');
        $os->provideHook('media.ingest.tick');
        $os->listenHook('domain_media.collect_catalog_urls');
        $os->listenHook('domain_drop.tracking.updated');
        $os->listenHook('payment.approved');
        $os->listenHook('payment.refunded');
        $os->listenHook('dropship.order_created');
        $os->listenHook('theme.blocks.register');
        $os->listenHook('flexbuilder.register_blocks');
        $os->listenHook('shortcodes.register');
        $os->listenHook('dashboard.register_widgets');
        $os->listenHook('seo.sitemap.collect');
        $os->listenHook('seo.merchant_feed.collect');
        $os->listenHook('theme.home.data');
        $os->listenHook('theme.layout.data');
        $os->listenHook('domain_mcp.register');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $root = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 3);
        $configFile = $root . '/config/plugins/domain_drop.json';

        // 1. Injeção de Dependências no Container via Contratos (SOLID / DIP)
        $runtime->singleton(CurrencyConverterInterface::class, function () use ($root, $configFile) {
            $markup = 100.0;
            $minMargin = 30.0;
            $volatility = 12.0;
            if (file_exists($configFile)) {
                $data = @json_decode((string)file_get_contents($configFile), true);
                if (is_array($data)) {
                    $markup = (float)($data['default_markup_percent'] ?? $markup);
                    $minMargin = (float)($data['min_profit_margin_brl'] ?? $minMargin);
                    $volatility = (float)($data['volatility_index_percent'] ?? $volatility);
                }
            }

            return new CurrencyConverterService(
                cacheDirOrFile: $root . '/storage/cache/exchange_rates.json',
                defaultMarkupPercent: $markup,
                minProfitBrl: $minMargin,
                defaultVolatilityPercent: $volatility
            );
        });

        $runtime->singleton(AliExpressApiClientInterface::class, function () use ($configFile, $runtime) {
            // Porteira DI: permite que um plugin paralelo de simulação (ex.: dropship_sandbox) substitua
            // temporariamente a API real do AliExpress quando o Disjuntor de Teste estiver ON.
            try {
                $dispatcher = $runtime->getLink('core.events');
                if ($dispatcher instanceof \DomainSystem\Core\Contracts\EventDispatcherInterface) {
                    $override = $dispatcher->applyFilters('domain_drop.resolve_api_client', null);
                    if ($override instanceof AliExpressApiClientInterface) {
                        return $override;
                    }
                }
            } catch (Throwable $ignored) {
            }

            $appKey = '558628';
            $appSecret = '';
            $accessToken = null;
            $refreshToken = null;
            $expiresAt = 0;
            $refreshExpiresAt = 0;
            $data = [];

            if (file_exists($configFile)) {
                $decoded = @json_decode((string)file_get_contents($configFile), true);
                if (is_array($decoded)) {
                    $data = $decoded;
                    $appKey = (string)($data['app_key'] ?? $appKey);
                    $appSecret = (string)($data['app_secret'] ?? '');
                    $accessToken = !empty($data['access_token']) ? (string)$data['access_token'] : null;
                    $refreshToken = !empty($data['refresh_token']) ? (string)$data['refresh_token'] : null;
                    $expiresAt = (int)($data['access_token_expires_at'] ?? 0);
                    $refreshExpiresAt = (int)($data['refresh_token_expires_at'] ?? 0);
                }
            }

            $configuredGateway = trim((string)($data['gateway_url'] ?? 'https://api-sg.aliexpress.com/sync'));
            $syncGateway = preg_replace('#/rest/?$#i', '/sync', $configuredGateway) ?: 'https://api-sg.aliexpress.com/sync';

            $aeCountry = 'BR';
            $aeCurrency = 'BRL';
            $aeLang = 'pt';
            $aeLocale = 'pt_BR';
            $aePreferredShipFrom = ['BR', 'CN'];
            try {
                $i18n = $runtime->getLink('core.i18n');
                if (is_object($i18n) && method_exists($i18n, 'getStoreRegionContext')) {
                    $mapped = \DomainSystem\Plugins\domain_drop\Helpers\StoreRegionResolver::fromGenericStoreContext($i18n->getStoreRegionContext());
                    $aeCountry = $mapped['ship_to_country'];
                    $aeCurrency = $mapped['target_currency'];
                    $aeLang = $mapped['target_language'];
                    $aeLocale = $mapped['local'];
                    $aePreferredShipFrom = $mapped['preferred_ship_from'];
                } elseif (is_object($i18n) && method_exists($i18n, 'getAliExpressRegionParams')) {
                    $reg = $i18n->getAliExpressRegionParams();
                    $aeCountry = (string)($reg['ship_to_country'] ?? 'BR');
                    $aeCurrency = (string)($reg['target_currency'] ?? 'BRL');
                    $aeLang = strtolower((string)($reg['target_language'] ?? 'pt'));
                    $aeLocale = method_exists($i18n, 'getConfig')
                        ? str_replace('-', '_', (string)($i18n->getConfig()->defaultLocale ?: 'pt_BR'))
                        : 'pt_BR';
                    if (is_array($reg['preferred_ship_from'] ?? null)) {
                        $aePreferredShipFrom = array_values(array_filter(array_map('strtoupper', $reg['preferred_ship_from'])));
                    }
                }
            } catch (\Throwable) {
            }

            $client = new AliExpressApiClient(
                appKey: $appKey,
                appSecret: $appSecret,
                gatewayUrl: $syncGateway,
                timeout: 15,
                accessToken: $accessToken,
                defaultShipToCountry: $aeCountry,
                defaultTargetCurrency: $aeCurrency,
                defaultTargetLanguage: $aeLang,
                defaultLocale: $aeLocale,
                preferredShipFrom: $aePreferredShipFrom
            );

            // Renovação automática 30 minutos antes do vencimento com flock exclusivo + cooldown em falha (evita thundering herd / auto-DoS)
            if ($appKey !== '' && $appSecret !== '' && $accessToken !== null && $refreshToken !== null
                && $expiresAt > 0 && time() >= ($expiresAt - 1800)
                && ($refreshExpiresAt === 0 || time() < $refreshExpiresAt)
            ) {
                $rootDir = dirname($configFile, 3);
                $cooldownFile = $rootDir . '/storage/cache/aliexpress_token_refresh_cooldown.ts';
                $cooldownUntil = is_file($cooldownFile) ? (int)trim((string)@file_get_contents($cooldownFile)) : 0;
                $lockDir = $rootDir . '/storage/locks';
                if (!is_dir($lockDir)) {
                    @mkdir($lockDir, 0775, true);
                }
                $refreshLockFp = ($cooldownUntil <= time()) ? @fopen($lockDir . '/aliexpress_token_refresh.lock', 'c+') : false;
                if ($refreshLockFp !== false && @flock($refreshLockFp, LOCK_EX | LOCK_NB)) {
                    try {
                        // Re-lê config sob lock para confirmar se outro worker já renovou o token
                        $freshCfg = \DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage::read($configFile);
                        $freshExp = (int)($freshCfg['access_token_expires_at'] ?? 0);
                        $freshTok = !empty($freshCfg['access_token']) ? trim((string)$freshCfg['access_token']) : null;
                        if ($freshTok !== null && $freshExp > (time() + 1800)) {
                            return new AliExpressApiClient(
                                appKey: $appKey,
                                appSecret: $appSecret,
                                gatewayUrl: $syncGateway,
                                timeout: 15,
                                accessToken: $freshTok,
                                defaultShipToCountry: $aeCountry,
                                defaultTargetCurrency: $aeCurrency,
                                defaultTargetLanguage: $aeLang,
                                defaultLocale: $aeLocale,
                                preferredShipFrom: $aePreferredShipFrom
                            );
                        }

                        $refreshed = $client->refreshAccessToken($refreshToken);
                        if (!empty($refreshed['access_token'])) {
                            $newToken = (string)$refreshed['access_token'];
                            $newRefreshToken = !empty($refreshed['refresh_token']) ? (string)$refreshed['refresh_token'] : null;

                            // Normalização rigorosa em 3 formatos (ms epoch / seg epoch / segundos relativos)
                            $normalizeExpiry = static function (int $raw): int {
                                if ($raw > 100000000000) {
                                    return (int)round($raw / 1000);
                                }
                                if ($raw > 1000000000) {
                                    return $raw;
                                }
                                return $raw > 0 ? (time() + $raw) : (time() + 2592000);
                            };

                            if (isset($refreshed['expires_in']) && (int)$refreshed['expires_in'] > 0) {
                                $newAccessExpiresAt = time() + (int)$refreshed['expires_in'];
                            } elseif (isset($refreshed['expire_time'])) {
                                $newAccessExpiresAt = $normalizeExpiry((int)$refreshed['expire_time']);
                            } else {
                                $newAccessExpiresAt = time() + 2592000;
                            }

                            $newRefreshExpiresAt = null;
                            if (isset($refreshed['refresh_expires_in']) && (int)$refreshed['refresh_expires_in'] > 0) {
                                $newRefreshExpiresAt = time() + (int)$refreshed['refresh_expires_in'];
                            } elseif (isset($refreshed['refresh_token_valid_time'])) {
                                $newRefreshExpiresAt = $normalizeExpiry((int)$refreshed['refresh_token_valid_time']);
                            }

                            \DomainSystem\Plugins\domain_drop\Services\AtomicConfigStorage::update($configFile, function (array $cfg) use ($newToken, $newRefreshToken, $newAccessExpiresAt, $newRefreshExpiresAt): array {
                                $cfg['access_token'] = $newToken;
                                if ($newRefreshToken !== null) {
                                    $cfg['refresh_token'] = $newRefreshToken;
                                }
                                $cfg['access_token_expires_at'] = $newAccessExpiresAt;
                                if ($newRefreshExpiresAt !== null) {
                                    $cfg['refresh_token_expires_at'] = $newRefreshExpiresAt;
                                }
                                return $cfg;
                            });
                            if (is_file($cooldownFile)) {
                                @unlink($cooldownFile);
                            }

                            return new AliExpressApiClient(
                                appKey: $appKey,
                                appSecret: $appSecret,
                                gatewayUrl: $syncGateway,
                                timeout: 15,
                                accessToken: $newToken,
                                defaultShipToCountry: $aeCountry,
                                defaultTargetCurrency: $aeCurrency,
                                defaultTargetLanguage: $aeLang,
                                defaultLocale: $aeLocale,
                                preferredShipFrom: $aePreferredShipFrom
                            );
                        }
                    } catch (Throwable $e) {
                        @mkdir(dirname($cooldownFile), 0775, true);
                        @file_put_contents($cooldownFile, (string)(time() + 300), LOCK_EX);
                        error_log("[DomainDrop Token Refresh] Falha na renovação automática do access_token (cooldown 5min ativado): " . $e->getMessage());
                    } finally {
                        @flock($refreshLockFp, LOCK_UN);
                        @fclose($refreshLockFp);
                    }
                } elseif ($refreshLockFp !== false) {
                    @fclose($refreshLockFp);
                }
            }

            return $client;
        });

        $runtime->singleton(AiProductEnricherInterface::class, function () {
            return new AiProductEnricherService();
        });

        $runtime->singleton(CategoryTaxonomyInterface::class, function () {
            return new CategoryTaxonomyService();
        });

        $runtime->singleton(CategoryRegistryInterface::class, function () use ($runtime) {
            return $runtime->make(CategoryTaxonomyInterface::class);
        });

        $runtime->singleton(DropshipCatalogRepositoryInterface::class, function () use ($runtime) {
            $onProductSaved = static function (int $productId, \DomainSystem\Plugins\domain_drop\DTO\DropshipProductDto $product) use ($runtime): void {
                $urls = PdoDropshipCatalogRepository::extractProductImageUrls($product);
                if ($urls === []) {
                    return;
                }
                $runtime->dispatchHook('media.ingest.enqueue', [
                    'product_id' => (string)$productId,
                    'urls'       => $urls,
                ]);
            };

            return new PdoDropshipCatalogRepository(
                $runtime->getLink('core.db'),
                $runtime->make(CategoryTaxonomyInterface::class),
                null,
                $onProductSaved
            );
        });

        $runtime->singleton(DropshipOrderRepositoryInterface::class, function () use ($runtime) {
            return new PdoDropshipOrderRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(DropshipCustomerRepositoryInterface::class, function () use ($runtime) {
            return new PdoDropshipCustomerRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(DropshipDisputeRepositoryInterface::class, function () use ($runtime) {
            return new PdoDropshipDisputeRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Repositories\PdoDemandMetricsRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface::class, function () use ($root) {
            return new \DomainSystem\Plugins\domain_drop\Services\FileDemandLogStorage(
                baseDir: $root . '/storage/demand_logs'
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\SessionGuardedDemandTracker(
                repository: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface::class),
                session: $runtime->getLink('core.session'),
                logStorage: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface::class)
            );
        });

        $runtime->singleton(OrderSlaProgressService::class, function () {
            return new OrderSlaProgressService();
        });

        $runtime->singleton(DisputeAttachmentService::class, function () use ($root) {
            return new DisputeAttachmentService($root, true);
        });

        $runtime->singleton(SellerMediationService::class, function () use ($runtime) {
            $mailer = null;
            try {
                $mailer = $runtime->getLink('core.mailer');
            } catch (Throwable $e) {
                $mailer = null;
            }

            return new SellerMediationService(
                disputeRepo: $runtime->make(DropshipDisputeRepositoryInterface::class),
                mailer: $mailer instanceof EmailSenderInterface ? $mailer : null
            );
        });

        $runtime->singleton(CustomerAccountController::class, function ($c = null) use ($runtime) {
            $themeManager = null;
            try {
                $themeManager = $runtime->getLink('core.theme');
            } catch (Throwable $e) {
            }

            // Callback desacoplado (DIP) para listar pedidos financeiros (pendentes, pagos, cancelados) do commerce
            $commerceOrdersFinder = null;
            if (interface_exists(\DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface::class)
                && $runtime->has(\DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface::class)
            ) {
                $commerceOrdersFinder = static function (int $customerId, string $customerEmail = '') use ($c, $runtime): array {
                    try {
                        $repo = (is_object($c) && method_exists($c, 'make'))
                            ? $c->make(\DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface::class)
                            : $runtime->make(\DomainSystem\Plugins\commerce\Contracts\OrderRepositoryInterface::class);
                        if ($customerId <= 0) {
                            return [];
                        }
                        $rows = $repo->getUserOrders($customerId);
                        foreach ($rows as &$row) {
                            $oid = (int)($row['id'] ?? 0);
                            $row['items'] = $oid > 0 ? $repo->findOrderItems($oid) : [];
                        }
                        unset($row);
                        return $rows;
                    } catch (Throwable $e) {
                        return [];
                    }
                };
            }

            return new CustomerAccountController(
                customerRepo: $runtime->make(DropshipCustomerRepositoryInterface::class),
                orderRepo: $runtime->make(DropshipOrderRepositoryInterface::class),
                disputeRepo: $runtime->make(DropshipDisputeRepositoryInterface::class),
                session: $runtime->getLink('core.session'),
                attachmentService: $runtime->make(DisputeAttachmentService::class),
                slaService: $runtime->make(OrderSlaProgressService::class),
                themeManager: $themeManager,
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                demandTracker: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface::class),
                commerceOrdersFinder: $commerceOrdersFinder,
                returnRepo: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Repositories\PdoDropshipReturnRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(ProductLinkScraperInterface::class, function () use ($runtime) {
            return new AliExpressLinkScraperService(
                $runtime->make(CategoryTaxonomyInterface::class)
            );
        });

        $runtime->singleton(ProductMediaSyncInterface::class, function () use ($runtime) {
            return new ProductMediaSyncService(
                repository: $runtime->make(DropshipCatalogRepositoryInterface::class),
                scraper: $runtime->make(ProductLinkScraperInterface::class),
                aiEnricher: $runtime->make(AiProductEnricherInterface::class),
                currencyConverter: $runtime->make(CurrencyConverterInterface::class),
                apiClient: $runtime->make(AliExpressApiClientInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\CuratedCatalogProviderInterface::class, function () {
            return new \DomainSystem\Plugins\domain_drop\Services\CuratedCatalogProvider();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\WarehouseOriginResolverInterface::class, function () {
            return new \DomainSystem\Plugins\domain_drop\Services\WarehouseOriginResolver();
        });

        $runtime->singleton(ProductMiningServiceInterface::class, function () use ($runtime) {
            return new ProductMiningService(
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                currencyConverter: $runtime->make(CurrencyConverterInterface::class),
                aiEnricher: $runtime->make(AiProductEnricherInterface::class),
                repository: $runtime->make(DropshipCatalogRepositoryInterface::class),
                linkScraper: $runtime->make(ProductLinkScraperInterface::class),
                demandMetricsRepo: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface::class),
                taxonomy: $runtime->make(CategoryTaxonomyInterface::class),
                catalogProvider: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\CuratedCatalogProviderInterface::class),
                originResolver: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\WarehouseOriginResolverInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\CustomerNotificationOutboxService::class, static function (): \DomainSystem\Plugins\domain_drop\Services\CustomerNotificationOutboxService {
            return new \DomainSystem\Plugins\domain_drop\Services\CustomerNotificationOutboxService();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class, function () use ($runtime) {
            $mailer = null;
            try {
                $mailer = $runtime->getLink('core.mailer');
            } catch (Throwable $e) {
                $mailer = null;
            }

            return new \DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService(
                mailer: $mailer instanceof EmailSenderInterface ? $mailer : null,
                storeName: 'RachidD Store',
                supportEmail: 'contato@rachidd.com',
                outbox: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\CustomerNotificationOutboxService::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\OAuthTokenRepositoryInterface::class, function () use ($root) {
            return new \DomainSystem\Plugins\domain_drop\Services\OAuth\ConfigOAuthTokenRepository($root);
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\IopHttpClientInterface::class, function () use ($root) {
            $configFile = $root . '/config/plugins/domain_drop.json';
            $config = [];
            if (file_exists($configFile)) {
                $raw = file_get_contents($configFile);
                $config = is_string($raw) ? (json_decode($raw, true) ?? []) : [];
            }
            return new \DomainSystem\Plugins\domain_drop\Services\OAuth\IopSdkHttpClient(
                appKey: (string)($config['app_key'] ?? ''),
                appSecret: (string)($config['app_secret'] ?? ''),
                gatewayUrl: (string)($config['gateway_url'] ?? 'https://api-sg.aliexpress.com/rest')
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressAuthorizationUrlBuilderInterface::class, function () use ($root) {
            $configFile = $root . '/config/plugins/domain_drop.json';
            $config = [];
            if (file_exists($configFile)) {
                $raw = file_get_contents($configFile);
                $config = is_string($raw) ? (json_decode($raw, true) ?? []) : [];
            }
            return new \DomainSystem\Plugins\domain_drop\Services\OAuth\AliExpressAuthorizationUrlBuilder(
                appKey: (string)($config['app_key'] ?? '')
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\TokenExchangeServiceInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\OAuth\TokenExchangeService(
                httpClient: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\IopHttpClientInterface::class),
                repository: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\OAuthTokenRepositoryInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater::class, function () {
            return new \DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService(
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                apiClient: $runtime->make(AliExpressApiClientInterface::class)
            );
        });

        // Container Abstrato da Esteira de Rastreios (SOLID / DIP — provedores injetáveis por fornecedor)
        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Repositories\PdoShipmentRepository($runtime->getLink('core.db'));
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class, function () use ($runtime) {
            $providers = [
                new \DomainSystem\Plugins\domain_drop\Services\Tracking\AliExpressTrackingProvider(
                    $runtime->make(AliExpressApiClientInterface::class)
                ),
            ];
            $dispatcher = null;
            try {
                $link = $runtime->getLink('core.events');
                if ($link instanceof \DomainSystem\Core\Contracts\EventDispatcherInterface) {
                    $dispatcher = $link;
                    $bucket = new \ArrayObject($providers);
                    $dispatcher->dispatch('domain_drop.register_tracking_providers', $bucket);
                    $providers = $bucket->getArrayCopy();
                }
            } catch (Throwable $e) {
                $dispatcher = null;
            }

            return new \DomainSystem\Plugins\domain_drop\Services\DropshipTrackingService(
                shipmentRepo: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ShipmentRepositoryInterface::class),
                providers: $providers,
                dispatcher: $dispatcher
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface::class, function () {
            return new \DomainSystem\Plugins\domain_drop\Services\ProductFulfillmentPolicy();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\OwnInventoryProductService(
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                policy: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface::class),
                currencyConverter: $runtime->make(CurrencyConverterInterface::class)
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\AliExpressOrderDispatchService(
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                orderRepo: $runtime->make(DropshipOrderRepositoryInterface::class),
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                trackingContainer: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class),
                policy: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface::class),
                notificationService: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class)
            );
        });

        $runtime->singleton(DropshipAdminController::class, function ($c = null) use ($runtime, $root) {
            $refundExecutor = null;
            if (interface_exists(\DomainSystem\Plugins\commerce\Contracts\PaymentRefundServiceInterface::class)) {
                $refundExecutor = static function (string $orderRef, ?float $amount = null, string $reason = '') use ($c, $runtime): array {
                    $iface = \DomainSystem\Plugins\commerce\Contracts\PaymentRefundServiceInterface::class;
                    $svc = null;
                    if (is_object($c) && method_exists($c, 'has') && $c->has($iface)) {
                        $svc = $c->make($iface);
                    } elseif ($runtime->has($iface)) {
                        $svc = $runtime->make($iface);
                    }
                    if ($svc === null) {
                        return [
                            'success' => false,
                            'message' => 'Serviço de estorno do DomainCommerce indisponível.',
                        ];
                    }
                    return $svc->refundOrder($orderRef, $amount, $reason);
                };
            }

            return new DropshipAdminController(
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                miningService: $runtime->make(ProductMiningServiceInterface::class),
                currencyConverter: $runtime->make(CurrencyConverterInterface::class),
                session: $runtime->getLink('core.session'),
                orderRepo: $runtime->make(DropshipOrderRepositoryInterface::class),
                mediaSync: $runtime->make(ProductMediaSyncInterface::class),
                basePath: $root,
                customerRepo: $runtime->make(DropshipCustomerRepositoryInterface::class),
                disputeRepo: $runtime->make(DropshipDisputeRepositoryInterface::class),
                slaService: $runtime->make(OrderSlaProgressService::class),
                mediationService: $runtime->make(SellerMediationService::class),
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                metricsRepo: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandMetricsRepositoryInterface::class),
                logStorage: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandLogStorageInterface::class),
                notificationService: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class),
                authUrlBuilder: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressAuthorizationUrlBuilderInterface::class),
                tokenExchangeService: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TokenExchangeServiceInterface::class),
                pricingUpdater: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\PricingConfigUpdater::class),
                orderDispatcher: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface::class),
                expiryService: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\ProductVisibilityExpiryService::class),
                refundExecutor: $refundExecutor,
                returnRepo: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DropshipReturnRepositoryInterface::class),
                ownInventoryService: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface::class),
                trackingContainer: $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                    ? $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                    : null,
                events: $runtime->getLink('core.events')
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter::class, function () use ($runtime) {
            $multilang = null;
            try {
                $multilang = $runtime->getLink('core.i18n');
            } catch (Throwable) {
            }
            $translationRepo = null;
            $repoIface = 'DomainSystem\\Plugins\\multilang\\Contracts\\ContentTranslationRepositoryInterface';
            if (interface_exists($repoIface) && $runtime->has($repoIface)) {
                try {
                    $translationRepo = $runtime->make($repoIface);
                } catch (Throwable) {
                }
            }
            $mediaUrlResolver = static function (string $url, string $variant = 'gallery', string $productId = '') use ($runtime): string {
                $base = rtrim(trim((string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: '')), '/');
                if ($base === '' && defined('BASE_URL') && is_string(BASE_URL) && preg_match('#^https?://#i', trim(BASE_URL))) {
                    $base = rtrim(trim(BASE_URL), '/');
                }
                if ($base === '' && !empty($_SERVER['HTTP_HOST']) && preg_match('/^[a-z0-9.\-:\[\]]+$/i', (string)$_SERVER['HTTP_HOST'])) {
                    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
                        || (($_SERVER['SERVER_PORT'] ?? null) == 443)
                        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
                    $base = ($https ? 'https' : 'http') . '://' . trim((string)$_SERVER['HTTP_HOST']);
                }
                if ($base === '') {
                    return $url;
                }
                $resolved = $runtime->applyFilter('media.resolve_url', $url, $base, [
                    'context' => 'storefront',
                    'variant' => $variant,
                    'item_id' => $productId,
                ]);
                return (is_string($resolved) && trim($resolved) !== '') ? trim($resolved) : $url;
            };

            return new \DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter(
                translationRepo: is_object($translationRepo) ? $translationRepo : null,
                multilangManager: is_object($multilang) ? $multilang : null,
                mediaUrlResolver: $mediaUrlResolver
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService::class, static function (): \DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService {
            return new \DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService();
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService::class, function () use ($runtime) {
            return new \DomainSystem\Plugins\domain_drop\Services\SupplierHealthSentinelService(
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                events: $runtime->getLink('core.events')
            );
        });

        $runtime->singleton(\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, function () use ($runtime) {
            $themeManager = null;
            try {
                $themeManager = $runtime->getLink('core.theme');
            } catch (Throwable $e) {
            }

            $session = null;
            try {
                $session = $runtime->getLink('core.session');
            } catch (Throwable $e) {
            }

            return new \DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController(
                catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                themeManager: $themeManager,
                miningService: $runtime->make(ProductMiningServiceInterface::class),
                orderRepo: $runtime->make(DropshipOrderRepositoryInterface::class),
                apiClient: $runtime->make(AliExpressApiClientInterface::class),
                demandTracker: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface::class),
                session: $session,
                customerRepo: $runtime->make(DropshipCustomerRepositoryInterface::class),
                productPresenter: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter::class),
                trackingContainer: $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                    ? $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)
                    : null,
                dispatchQueue: $runtime->make(\DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService::class),
                orderDispatcher: $runtime->has(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface::class)
                    ? $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\AliExpressOrderDispatchServiceInterface::class)
                    : null,
                mediaIngestTicker: static function (int $limit = 8) use ($runtime): array {
                    $res = $runtime->applyFilter('media.ingest.tick', $limit);
                    return is_array($res)
                        ? $res
                        : ['processed' => 0, 'ready' => 0, 'skipped' => 0, 'failed' => 0, 'recovered' => 0];
                },
                notificationOutboxDrainer: static function (int $limit = 10) use ($runtime): array {
                    /** @var \DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService $notifier */
                    $notifier = $runtime->make(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class);
                    return $notifier->drainPendingOutbox($limit);
                },
                events: $runtime->getLink('core.events')
            );
        });

        // 2. Menu Administrativo
        $runtime->onHook('admin.menu', function ($menus, $role = 'guest') {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'DomainDrop',
                    'url'     => '#',
                    'icon'    => '📦',
                    'submenu' => [
                        [
                            'title' => 'Catálogo & Mineração',
                            'url'   => '/admin/dropship',
                            'icon'  => '🛰️',
                        ],
                        [
                            'title' => 'Pedidos Dropshipping',
                            'url'   => '/admin/dropship/orders',
                            'icon'  => '🛍️',
                        ],
                        [
                            'title' => 'Clientes & Compradores',
                            'url'   => '/admin/dropship/customers',
                            'icon'  => '👥',
                        ],
                        [
                            'title' => 'Inteligência de Demanda',
                            'url'   => '/admin/dropship/demand',
                            'icon'  => '📊',
                        ],
                        [
                            'title' => 'Configurações & API',
                            'url'   => '/admin/dropship/settings',
                            'icon'  => '⚙️',
                        ],
                    ],
                ];
            }
            return $menus;
        });

        // 3. Rotas Administrativas
        $runtime->onHook('router.register', function (Router $router) {
            $router->addRoute('GET', '/admin/dropship', [DropshipAdminController::class, 'index'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/mine', [DropshipAdminController::class, 'mine'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/import-url', [DropshipAdminController::class, 'importUrl'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/own-product', [DropshipAdminController::class, 'createOwnProduct'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/import-browser-source', [DropshipAdminController::class, 'importBrowserSource'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/orders', [DropshipAdminController::class, 'orders'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/orders/{id}', [DropshipAdminController::class, 'orderDetail'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/fulfillment', [DropshipAdminController::class, 'updateFulfillment'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/recipient', [DropshipAdminController::class, 'updateOrderRecipient'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/dispatch-aliexpress', [DropshipAdminController::class, 'dispatchToAliExpress'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/reconcile-aliexpress', [DropshipAdminController::class, 'reconcileAliExpressDispatch'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/check-sdk', [DropshipAdminController::class, 'checkOrderSdk'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/notify-email', [DropshipAdminController::class, 'sendOrderEmailManual'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/orders/{id}/mediate', [DropshipAdminController::class, 'mediateDispute'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/disputes/{id}/legs', [DropshipAdminController::class, 'updateDisputeLegs'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/disputes/{id}/refund-mercadopago', [DropshipAdminController::class, 'refundDisputeViaGateway'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/disputes/{id}/rma', [DropshipAdminController::class, 'saveReturnRma'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/customers', [DropshipAdminController::class, 'customers'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/customers/{id}/status', [DropshipAdminController::class, 'updateCustomerStatus'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/demand', [DropshipAdminController::class, 'demandLedger'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/demand/archive', [DropshipAdminController::class, 'archiveDemandMonth'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/demand/clear', [DropshipAdminController::class, 'clearDemandMonth'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/settings', [DropshipAdminController::class, 'settings'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/settings', [DropshipAdminController::class, 'saveSettings'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/test-connection', [DropshipAdminController::class, 'testConnection'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/oauth/authorize', [DropshipAdminController::class, 'oauthAuthorize'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/oauth/callback', [DropshipAdminController::class, 'oauthCallback'], 'domain_drop');
            $router->addRoute('GET', '/admin/dropship/callback', [DropshipAdminController::class, 'oauthCallback'], 'domain_drop');
            $router->addRoute('GET', '/dropship/oauth/callback', [DropshipAdminController::class, 'oauthCallback'], 'domain_drop');
            $router->addRoute('GET', '/dropship/callback', [DropshipAdminController::class, 'oauthCallback'], 'domain_drop');
            $router->addRoute('POST', '/admin/dropship/product/{id}/sync-images', [DropshipAdminController::class, 'syncImages'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/images', [DropshipAdminController::class, 'updateImages'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/price', [DropshipAdminController::class, 'updatePrice'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/category', [DropshipAdminController::class, 'updateCategory'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/origin', [DropshipAdminController::class, 'updateOrigin'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/config', [DropshipAdminController::class, 'updateProductConfig'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/status', [DropshipAdminController::class, 'updateStatus'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/visibility-ttl', [DropshipAdminController::class, 'updateVisibilityTtl'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/flash-deal', [DropshipAdminController::class, 'toggleFlashDeal'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/revalidate', [DropshipAdminController::class, 'revalidateProduct'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/recheck-health', [DropshipAdminController::class, 'recheckSupplierHealth'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/sentinel/health-sweep', [DropshipAdminController::class, 'runSupplierHealthSweep'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/sentinel/purge-offline', [DropshipAdminController::class, 'purgeOfflineSupplierProducts'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/batch-status', [DropshipAdminController::class, 'batchStatus'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/batch-delete', [DropshipAdminController::class, 'batchDelete'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/titles-queue', [DropshipAdminController::class, 'batchTitlesQueue'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/batch-titles', [DropshipAdminController::class, 'batchUpdateTitles'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/toggle-daily-cycle', [DropshipAdminController::class, 'toggleDailyCycle'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/run-daily-cycle', [DropshipAdminController::class, 'runDailyCycle'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/mine-category-step', [DropshipAdminController::class, 'mineCategoryStep'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/finish-daily-cycle', [DropshipAdminController::class, 'finishDailyCycle'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/clear-catalog', [DropshipAdminController::class, 'clearCatalog'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/publish-drafts', [DropshipAdminController::class, 'publishDrafts'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/acquire-new', [DropshipAdminController::class, 'acquireNew'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/save-pricing', [DropshipAdminController::class, 'savePricing'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/download-video', [DropshipAdminController::class, 'downloadVideo'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/sync-queue', [DropshipAdminController::class, 'syncQueue'], 'domain_drop', ['admin']);
            $router->addRoute('GET', '/admin/dropship/price-sync-queue', [DropshipAdminController::class, 'priceSyncQueue'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/sync-price', [DropshipAdminController::class, 'syncProductPrice'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/sync-all-images', [DropshipAdminController::class, 'syncAllImages'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/delete/{id}', [DropshipAdminController::class, 'delete'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/product/{id}/delete', [DropshipAdminController::class, 'delete'], 'domain_drop', ['admin']);
            $router->addRoute('POST', '/admin/dropship/purge-invalid-products', [DropshipAdminController::class, 'purgeInvalidProducts'], 'domain_drop', ['admin']);

            // 4. Rotas Públicas da Loja Virtual, Páginas Dedicadas & Área do Cliente
            $router->addRoute('GET', '/loja', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'storefront'], 'domain_drop');
            $router->addRoute('GET', '/api/drop/departments', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'getDepartments'], 'domain_drop');
            $router->addRoute('GET', '/moda-intima', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'fashionAndLingerie'], 'domain_drop');
            $router->addRoute('GET', '/roupas', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'fashionAndLingerie'], 'domain_drop');
            $router->addRoute('GET', '/sexshop', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'sexShop'], 'domain_drop');
            $router->addRoute('POST', '/api/drop/track-demand', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'trackDemand'], 'domain_drop');
            $router->addRoute('POST', '/api/drop/check-availability', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'checkAvailability'], 'domain_drop');
            $router->addRoute('POST', '/dropship/cron-tick', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'cronTick'], 'domain_drop');
            $router->addRoute('GET', '/produto/{slug}', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'singleProduct'], 'domain_drop');
            $router->addRoute('POST', '/produto/{slug}/avaliar', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'submitReview'], 'domain_drop');
            $router->addRoute('GET', '/rastrear', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'trackOrder'], 'domain_drop');
            $router->addRoute('GET', '/politica-de-envio', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'shippingPolicy'], 'domain_drop');
            $router->addRoute('GET', '/politica-de-devolucao', [\DomainSystem\Plugins\domain_drop\Controllers\DropshipFrontController::class, 'returnPolicy'], 'domain_drop');

            // 5. Cadastro, Login, Pedidos e Reclamações de Clientes
            $router->addRoute('GET', '/cadastro', [CustomerAccountController::class, 'showRegister'], 'domain_drop');
            $router->addRoute('POST', '/cadastro', [CustomerAccountController::class, 'register'], 'domain_drop');
            $router->addRoute('GET', '/entrar', [CustomerAccountController::class, 'showLogin'], 'domain_drop');
            $router->addRoute('POST', '/entrar', [CustomerAccountController::class, 'login'], 'domain_drop');
            $router->addRoute('GET', '/sair', [CustomerAccountController::class, 'logout'], 'domain_drop');
            $router->addRoute('POST', '/sair', [CustomerAccountController::class, 'logout'], 'domain_drop');
            $router->addRoute('GET', '/minha-conta', [CustomerAccountController::class, 'account'], 'domain_drop');
            $router->addRoute('GET', '/meus-pedidos', [CustomerAccountController::class, 'account'], 'domain_drop');
            $router->addRoute('GET', '/meus-pedidos/disputa/{orderRef}', [CustomerAccountController::class, 'orderDispute'], 'domain_drop');
            $router->addRoute('GET', '/minha-conta/disputa/{orderRef}', [CustomerAccountController::class, 'orderDispute'], 'domain_drop');
            $router->addRoute('POST', '/meus-pedidos/disputa/{orderRef}/rma-rastreio', [CustomerAccountController::class, 'submitReturnTracking'], 'domain_drop');
            $router->addRoute('POST', '/minha-conta/endereco', [CustomerAccountController::class, 'updateAddress'], 'domain_drop');
            $router->addRoute('POST', '/minha-conta/reclamar', [CustomerAccountController::class, 'submitComplaint'], 'domain_drop');
            $router->addRoute('GET', '/dropship/disputes/attachment/{id}/{file}', [CustomerAccountController::class, 'serveAttachment'], 'domain_drop');
        });

        // 4. Integração com DomainCommerce (Resolução de Itens Vendáveis no Checkout)
        $runtime->onHook('commerce.register_item_resolvers', function ($resolver) use ($runtime) {
            if ($resolver instanceof PurchasableItemResolverInterface) {
                $resolveDropshipItem = function (int $id, array $context = []) use ($runtime) {
                    try {
                        /** @var DropshipCatalogRepositoryInterface $repo */
                        $repo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                        $product = $repo->findById($id);
                        if ($product !== null) {
                            // Resolve SKU exclusivamente a partir do contexto explicitamente fornecido (zero superglobais)
                            $requestedSku = trim((string)($context['sku'] ?? ''));
                            return new DropshipProductPurchasableAdapter($product, $requestedSku !== '' ? $requestedSku : null);
                        }
                        return null;
                    } catch (Throwable $e) {
                        return null;
                    }
                };

                $resolver->registerResolver('dropship_product', $resolveDropshipItem);
            }
        });

        // 4.1 Guarda de Estoque ao Vivo via API Oficial AliExpress + Recomendação de Produtos Semelhantes
        $runtime->onHook('commerce.register_stock_guards', function ($bucket) use ($runtime) {
            if (!interface_exists(\DomainSystem\Plugins\commerce\Contracts\StockAvailabilityGuardInterface::class)) {
                return;
            }
            if ($bucket instanceof \ArrayObject) {
                $bucket[] = new \DomainSystem\Plugins\domain_drop\Services\LiveStockGuardService(
                    catalogRepo: $runtime->make(DropshipCatalogRepositoryInterface::class),
                    apiClient: $runtime->make(AliExpressApiClientInterface::class),
                    policy: $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface::class)
                );
            }
        });

        // 4.2 Adaptador desacoplado de contexto externo de pedidos/clientes para o DomainCommerce (DIP)
        $runtime->onHook('commerce.register_external_order_context', function ($bucket) use ($runtime) {
            if (!interface_exists(\DomainSystem\Plugins\commerce\Contracts\ExternalOrderContextInterface::class)) {
                return;
            }
            if ($bucket instanceof \ArrayObject) {
                $bucket[] = new \DomainSystem\Plugins\domain_drop\Adapters\DropshipExternalOrderContextAdapter(
                    orderRepo: $runtime->has(DropshipOrderRepositoryInterface::class)
                        ? $runtime->make(DropshipOrderRepositoryInterface::class)
                        : null,
                    customerRepo: $runtime->has(DropshipCustomerRepositoryInterface::class)
                        ? $runtime->make(DropshipCustomerRepositoryInterface::class)
                        : null
                );
            }
        });

        // 5.5 Listener reativo da Esteira de Rastreios (atualiza dropship_orders + envia e-mails de despacho e entrega)
        $runtime->onHook('domain_drop.tracking.updated', function ($payload) use ($runtime) {
            if (!is_array($payload)) {
                return;
            }
            $orderRef = trim((string)($payload['order_ref'] ?? ''));
            $trackingCode = trim((string)($payload['tracking_code'] ?? ''));
            $status = strtolower(trim((string)($payload['status'] ?? '')));
            $prevStatus = strtolower(trim((string)($payload['previous_status'] ?? '')));
            if ($orderRef === '') {
                return;
            }

            try {
                /** @var DropshipOrderRepositoryInterface $orderRepo */
                $orderRepo = $runtime->make(DropshipOrderRepositoryInterface::class);
                $order = $orderRepo->findByOrderRef($orderRef);
                if (is_array($order)) {
                    $mappedStatus = match ($status) {
                        'delivered'                                         => 'delivered',
                        'in_transit', 'customs', 'out_for_delivery', 'label_created' => 'shipped',
                        default                                             => (string)($order['status'] ?? 'paid'),
                    };
                    if ($trackingCode !== '' || $mappedStatus !== (string)($order['status'] ?? '')) {
                        $orderRepo->updateTracking($orderRef, $trackingCode !== '' ? $trackingCode : (string)($order['tracking_code'] ?? ''), $mappedStatus);
                    }

                    /** @var \DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService $notifier */
                    $notifier = $runtime->make(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class);
                    $prevTrackingCode = trim((string)($payload['previous_tracking_code'] ?? ''));
                    if ($trackingCode !== '' && ($trackingCode !== $prevTrackingCode || $prevStatus === 'awaiting_code' || $prevStatus === '')) {
                        $notifier->notifyOrderShipped($order, $trackingCode);
                    }
                    if ($status === 'delivered' && $prevStatus !== 'delivered') {
                        $notifier->notifyOrderDelivered($order, $trackingCode);
                    }
                }
            } catch (Throwable $e) {
                error_log('[DomainDrop] Falha no listener domain_drop.tracking.updated: ' . $e->getMessage());
            }
        });

        // 5. Integração com Pagamentos Aprovados (Suporte v1 item único e v2 multi-item com split por fornecedor)
        $runtime->onHook('payment.approved', function ($payload) use ($runtime, $configFile) {
            if (!is_array($payload)) {
                return;
            }
            $approvedLines = \DomainSystem\Plugins\domain_drop\DTO\PaymentApprovedPayload::fromArrayToLines($payload);
            if ($approvedLines === []) {
                return;
            }

            $createdDropOrders = [];

            foreach ($approvedLines as $approvedDto) {
            $itemId = $approvedDto->itemId;
            $orderRef = $approvedDto->orderRef;

            if ($orderRef !== '') {
                try {
                    /** @var DropshipOrderRepositoryInterface $orderRepo */
                    $orderRepo = $runtime->make(DropshipOrderRepositoryInterface::class);
                    $existing = $orderRepo->findByOrderRef($orderRef);
                    if ($existing === null) {
                        $sellerOrigin = $approvedDto->originSnapshot;
                        $expectedDays = match ($sellerOrigin) {
                            'BR'    => 7,
                            'CN'    => 25,
                            default => null,
                        };
                        $sellerName = null;
                        $productSlug = null;
                        $productTitle = null;
                        $aeProductId = null;
                        $supplierUrl = null;
                        $selectedColor = null;
                        $selectedSize = null;
                        $requestedSku = $approvedDto->sku;
                        $qty = $approvedDto->quantity;

                        if ($itemId > 0) {
                            try {
                                /** @var DropshipCatalogRepositoryInterface $catRepo */
                                $catRepo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                                $productDto = $catRepo->findById($itemId);
                                if ($productDto !== null) {
                                    $sellerInfo = $productDto->getSellerInfo();
                                    if ($sellerOrigin === 'UNKNOWN') {
                                        $shipFrom = strtoupper(trim((string)($productDto->attributes['ship_from'] ?? ($sellerInfo['ship_from'] ?? ''))));
                                        if (!empty($sellerInfo['is_brazil']) || !empty($productDto->attributes['origem_brasil']) || $shipFrom === 'BR') {
                                            $sellerOrigin = 'BR';
                                            $expectedDays = 7;
                                        } elseif (!empty($productDto->attributes['origem_china']) || $shipFrom === 'CN') {
                                            $sellerOrigin = 'CN';
                                            $expectedDays = 25;
                                        }
                                    }
                                    $sellerName = (string)($sellerInfo['store_name'] ?? '');
                                    $productSlug = $productDto->slug;
                                    $productTitle = $productDto->title;
                                    $aeProductId = $productDto->aliexpressId;
                                    $fulfillmentPolicy = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\ProductFulfillmentPolicyInterface::class);
                                    $isOwnStockItem = $fulfillmentPolicy->isOwnInventory($productDto);

                                    if ($isOwnStockItem) {
                                        $sellerOrigin = 'BR';
                                        $expectedDays = 5;
                                        $supplierUrl = '';
                                    } else {
                                        $supplierUrl = !empty($productDto->attributes['aliexpress_url'])
                                            ? (string)$productDto->attributes['aliexpress_url']
                                            : 'https://pt.aliexpress.com/item/' . $aeProductId . '.html?country=BR&locale=pt_BR&currency=BRL';
                                    }

                                    // Resolve variação comprada (Cor, Tamanho, SKU, sku_attr)
                                    $variant = null;
                                    $selectedSkuAttr = null;
                                    if ($requestedSku !== '') {
                                        $variant = $productDto->findVariantBySku($requestedSku);
                                    }
                                    if ($variant !== null) {
                                        if (!empty($variant->skuAttr)) {
                                            $selectedSkuAttr = (string)$variant->skuAttr;
                                        }
                                        foreach ($variant->options as $optK => $optV) {
                                            if ($selectedColor === null && preg_match('/(?:cor|color|metal|acabamento)/iu', (string)$optK)) {
                                                $selectedColor = (string)$optV;
                                            } elseif ($selectedSize === null && preg_match('/(?:tamanho|size|aro|comprimento|capacidade|modelo|kit)/iu', (string)$optK)) {
                                                $selectedSize = (string)$optV;
                                            }
                                        }
                                        if ($selectedColor === null) {
                                            $selectedColor = $variant->getColor();
                                        }
                                        if ($selectedSize === null) {
                                            $selectedSize = $variant->getSize();
                                        }
                                    } else {
                                        $selectedColor = $payload['color'] ?? ($payload['cor'] ?? null);
                                        $selectedSize = $payload['size'] ?? ($payload['tamanho'] ?? null);
                                    }
                                }
                            } catch (Throwable $e) {
                                error_log("[DomainDrop][payment.approved] Falha ao consultar catálogo para item_id={$itemId} order={$orderRef}: " . $e->getMessage());
                            }
                        }

                        // Normalização do endereço e criação do Dossiê Cópia Carbono (Contingência de Compra Manual no Fornecedor)
                        $rawShipAddr = $payload['shipping_address'] ?? [];
                        if (is_string($rawShipAddr)) {
                            $decoded = @json_decode($rawShipAddr, true);
                            $shipAddr = is_array($decoded) ? $decoded : ['raw' => $rawShipAddr];
                        } elseif (is_array($rawShipAddr)) {
                            $shipAddr = $rawShipAddr;
                        } else {
                            $shipAddr = [];
                        }
                        $custName = (string)($payload['customer_name'] ?? 'Cliente');
                        $custEmail = (string)($payload['customer_email'] ?? '');
                        $custDoc = (string)($payload['customer_document'] ?? ($payload['customer_cpf'] ?? ''));
                        $custPhone = (string)($payload['customer_phone'] ?? ($shipAddr['phone'] ?? ''));

                        $shippingMethod = (string)($shipAddr['shipping_method'] ?? 'Frete Padrão com Rastreio');
                        $shippingPrice = (float)($shipAddr['shipping_price'] ?? 0.0);

                        $formattedClipboard = "=== CÓPIA CARBONO / DOSSIÊ DE EXPEDIÇÃO DROPSHIPPING ===\n"
                            . "REFERÊNCIA DO PEDIDO: {$orderRef}\n"
                            . "FORNECEDOR ALIEXPRESS: {$sellerName}\n"
                            . "PRODUTO: {$productTitle}\n"
                            . "ID ALIEXPRESS: {$aeProductId}\n"
                            . "LINK DO ANÚNCIO: {$supplierUrl}\n"
                            . "QUANTIDADE: {$qty}\n"
                            . ($selectedColor ? "COR: {$selectedColor}\n" : "")
                            . ($selectedSize ? "TAMANHO: {$selectedSize}\n" : "")
                            . ($requestedSku ? "SKU: {$requestedSku}\n" : "")
                            . "TOTAL PAGO: R$ " . number_format($approvedDto->total, 2, ',', '.') . "\n"
                            . "TIPO DE ENVIO: {$shippingMethod}\n\n"
                            . "--- DADOS DO COMPRADOR PARA ENTREGA NO ALIEXPRESS ---\n"
                            . "DESTINATÁRIO: {$custName}\n"
                            . "CPF: {$custDoc}\n"
                            . "TELEFONE: {$custPhone}\n"
                            . "E-MAIL: {$custEmail}\n"
                            . "ENDEREÇO: " . ($shipAddr['street'] ?? '') . ", Nº " . ($shipAddr['number'] ?? '') . (!empty($shipAddr['complement']) ? ' (' . $shipAddr['complement'] . ')' : '') . "\n"
                            . "BAIRRO: " . ($shipAddr['neighborhood'] ?? '') . "\n"
                            . "CIDADE: " . ($shipAddr['city'] ?? '') . " - " . ($shipAddr['state'] ?? '') . "\n"
                            . "CEP: " . ($shipAddr['zip'] ?? '');

                        $dossier = [
                            'order_ref'             => $orderRef,
                            'parent_order_ref'      => $approvedDto->parentOrderRef !== '' ? $approvedDto->parentOrderRef : $orderRef,
                            'line_no'               => $approvedDto->lineNo,
                            'product_id'            => $itemId,
                            'aliexpress_product_id' => $aeProductId,
                            'supplier_store'        => $sellerName,
                            'supplier_url'          => $supplierUrl,
                            'product_title'         => $productTitle,
                            'quantity'              => $qty,
                            'selected_color'        => $selectedColor,
                            'selected_size'         => $selectedSize,
                            'selected_sku'          => $requestedSku,
                            'selected_sku_attr'     => $selectedSkuAttr ?? null,
                            'unit_price_brl'        => $approvedDto->unitPrice,
                            'total_paid_brl'        => $approvedDto->total,
                            'shipping_type'         => $shippingMethod,
                            'shipping_cost_brl'     => $shippingPrice,
                            'customer' => [
                                'name'     => $custName,
                                'email'    => $custEmail,
                                'cpf'      => $custDoc,
                                'phone'    => $custPhone,
                                'address'  => $shipAddr,
                            ],
                            'formatted_clipboard'   => $formattedClipboard,
                            'fulfillment_mode'      => !empty($isOwnStockItem) ? 'own_inventory' : 'dropship',
                            'instructions'          => !empty($isOwnStockItem)
                                ? "1. Separe o item do seu Estoque Próprio ({$productTitle} — Qtd: {$qty})\n2. Embale com etiqueta para o endereço do comprador acima\n3. Poste nos Correios / Melhor Envio / Transportadora Nacional\n4. Informe o código de rastreio nacional no painel de Pedidos do DomainDrop."
                                : "1. Abra o link do fornecedor no AliExpress ({$supplierUrl})\n2. Selecione Cor [{$selectedColor}] e Tamanho [{$selectedSize}]\n3. Cole o endereço do comprador no checkout do fornecedor\n4. Efetue o pagamento e copie o ID do pedido gerado para o DomainDrop.",
                        ];

                        $shipAddr['dossier'] = $dossier;
                        $shipAddr['carbon_copy'] = $dossier;
                        if ($custPhone !== '' && empty($shipAddr['phone'])) {
                            $shipAddr['phone'] = $custPhone;
                        }
                        $shipAddr['selected_color'] = $selectedColor;
                        $shipAddr['selected_size'] = $selectedSize;
                        $shipAddr['selected_sku_attr'] = $selectedSkuAttr ?? null;
                        $shipAddr['quantity'] = $qty;
                        $shipAddr['supplier_url'] = $supplierUrl;
                        $shipAddr['supplier_store'] = $sellerName;
                        $shipAddr['formatted_clipboard'] = $formattedClipboard;

                        $newDropOrder = [
                            'order_ref'              => $orderRef,
                            'customer_name'          => $custName,
                            'customer_email'         => $custEmail,
                            'customer_document'      => $custDoc !== '' ? $custDoc : null,
                            'shipping_address'       => $shipAddr,
                            'status'                 => 'paid',
                            'total_paid_brl'         => $approvedDto->total,
                            'seller_origin'          => $sellerOrigin,
                            'seller_name'            => $sellerName,
                            'expected_delivery_days' => $expectedDays,
                            'product_slug'           => $productSlug,
                            'product_title'          => $productTitle,
                            'aliexpress_product_id'  => $aeProductId,
                            'selected_sku'           => $requestedSku,
                            'selected_color'         => $selectedColor,
                            'selected_size'          => $selectedSize,
                            'quantity'               => $qty,
                            'supplier_url'           => $supplierUrl,
                            'supplier_store'         => $sellerName,
                            'shipping_type'          => $shippingMethod,
                            'shipping_cost_brl'      => $shippingPrice,
                            'fulfillment_dossier'    => $dossier,
                        ];
                        try {
                            $orderRepo->create($newDropOrder);
                        } catch (\PDOException $pdoEx) {
                            if (in_array((string)$pdoEx->getCode(), ['23000', '23505'], true)) {
                                // Corrida concorrente nesta linha: pula apenas esta linha e segue para as demais.
                                continue;
                            }
                            throw $pdoEx;
                        }

                        // Baixa automática de estoque local para produtos próprios (OWN_*) após criação confirmada do pedido
                        if (!empty($isOwnStockItem) && $itemId > 0) {
                            try {
                                /** @var \DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface $ownInvSvc */
                                $ownInvSvc = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\OwnInventoryServiceInterface::class);
                                $ownInvSvc->decrementStockOnPayment($itemId, $qty, $requestedSku !== '' ? $requestedSku : null, $orderRef);
                            } catch (Throwable $ownErr) {
                                error_log("[DomainDrop][OwnInventory] Falha ao decrementar estoque do produto #{$itemId}: " . $ownErr->getMessage());
                            }
                        }

                        // Se houver endereço e cliente cadastrado, atualiza endereço no cliente caso ainda não tenha
                        try {
                            /** @var DropshipCustomerRepositoryInterface $customerRepo */
                            $customerRepo = $runtime->make(DropshipCustomerRepositoryInterface::class);
                            $shipAddr = $payload['shipping_address'] ?? null;
                            $cEmail = (string)($payload['customer_email'] ?? '');
                            if (is_array($shipAddr) && !empty($shipAddr['zip']) && $cEmail !== '') {
                                $existingCustomer = $customerRepo->findByEmail($cEmail);
                                if ($existingCustomer !== null && (empty($existingCustomer['shipping_zip']) || empty($existingCustomer['shipping_address']))) {
                                    $customerRepo->updateAddress((int)$existingCustomer['id'], $shipAddr);
                                }
                            }
                        } catch (Throwable $e) {
                            // Isolamento gracioso
                        }

                        $createdDropOrders[] = $newDropOrder;
                    } else {
                        // Se o pedido já existia em status pending, atualiza para paid preservando os dados existentes
                        $currStatus = strtolower((string)($existing['status'] ?? 'pending'));
                        if (in_array($currStatus, ['pending', ''], true)) {
                            $orderRepo->updateFulfillment($orderRef, 'paid');
                        }

                        $productDto = null;
                        $aeProductId = (string)($existing['aliexpress_product_id'] ?? '');
                        $productTitle = (string)($existing['product_title'] ?? ('Pedido #' . $orderRef));
                        $requestedSku = (string)($existing['selected_sku'] ?? ($payload['sku'] ?? ($payload['selected_sku'] ?? '')));
                        $selectedColor = $existing['selected_color'] ?? null;
                        $selectedSize = $existing['selected_size'] ?? null;
                        $qty = max(1, (int)($existing['quantity'] ?? ($payload['quantity'] ?? 1)));
                        $supplierUrl = $existing['supplier_url'] ?? null;
                        $sellerName = $existing['supplier_store'] ?? null;
                        $dossier = $existing['fulfillment_dossier'] ?? null;

                        if ($itemId > 0) {
                            try {
                                /** @var DropshipCatalogRepositoryInterface $catRepo */
                                $catRepo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                                $productDto = $catRepo->findById($itemId);
                                if ($productDto !== null) {
                                    $aeProductId = $aeProductId !== '' ? $aeProductId : $productDto->aliexpressId;
                                    $productTitle = $productTitle !== '' ? $productTitle : $productDto->title;
                                }
                            } catch (Throwable $e) {
                                error_log("[DomainDrop][payment.approved] Falha ao consultar catálogo para item_id={$itemId} order={$orderRef}: " . $e->getMessage());
                            }
                        }

                        if (method_exists($orderRepo, 'updateOrderDossier') && $dossier !== null) {
                            $orderRepo->updateOrderDossier($orderRef, [
                                'selected_sku'        => $requestedSku,
                                'selected_color'      => $selectedColor,
                                'selected_size'       => $selectedSize,
                                'quantity'            => $qty,
                                'supplier_url'        => $supplierUrl,
                                'supplier_store'      => $sellerName,
                                'fulfillment_dossier' => $dossier,
                            ]);
                        }
                    }

                    // Registra conversão de venda no Livro de Demanda com identidade completa do comprador (sem session_id() em webhooks)
                    try {
                        /** @var \DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface $demandTracker */
                        $demandTracker = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface::class);
                        $cId = $approvedDto->userId;
                        $cName = $approvedDto->customerName;
                        $cEmail = $approvedDto->customerEmail;
                        $sessionId = $approvedDto->sessionId;

                        $demandTracker->recordInteraction(new \DomainSystem\Plugins\domain_drop\DTO\DemandEvent(
                            productId: ($aeProductId ?? '') !== '' ? (string)$aeProductId : (string)$itemId,
                            productTitle: ($productTitle ?? '') !== '' ? (string)$productTitle : ('Pedido #' . $orderRef),
                            categorySlug: isset($productDto) && $productDto !== null ? ($productDto->category ?: 'geral') : 'geral',
                            actionType: 'conversion',
                            sessionId: $sessionId,
                            customerId: $cId ?: null,
                            customerName: $cName ?: null,
                            customerEmail: $cEmail ?: null,
                            userType: ($cId > 0 || $cEmail !== '') ? 'cliente_logado' : 'externo'
                        ));
                    } catch (Throwable $e) {}
                } catch (Throwable $e) {
                    error_log('[DomainDrop] Falha crítica ao persistir pedido em payment.approved: ' . $e->getMessage());
                    throw $e;
                }
            }
            }

            // P1: Envia 1 único e-mail consolidado ao cliente (em vez de N e-mails para um carrinho com N itens)
            // + Insere cada ordem aceita na Esteira (Container) de Rastreios
            if ($createdDropOrders !== []) {
                try {
                    /** @var \DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer */
                    $trackingContainer = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class);
                    foreach ($createdDropOrders as $cOrder) {
                        $trackingContainer->enqueueShipment([
                            'order_ref'         => (string)($cOrder['order_ref'] ?? ''),
                            'customer_email'    => (string)($cOrder['customer_email'] ?? ''),
                            'seller_name'       => (string)($cOrder['seller_name'] ?? 'Fornecedor Oficial'),
                            'product_title'     => (string)($cOrder['product_title'] ?? ''),
                            'provider'          => 'aliexpress_cainiao',
                            'provider_order_id' => (string)($cOrder['aliexpress_order_id'] ?? ''),
                            'tracking_code'     => (string)($cOrder['tracking_code'] ?? ''),
                        ]);
                    }
                } catch (Throwable $e) {
                    error_log('[DomainDrop] Falha ao registrar pedidos na esteira de rastreios: ' . $e->getMessage());
                }
                try {
                    /** @var \DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService $notifService */
                    $notifService = $runtime->make(\DomainSystem\Plugins\domain_drop\Services\DropshipCustomerNotificationService::class);
                    if (count($createdDropOrders) === 1) {
                        $notifService->notifyOrderPaid($createdDropOrders[0]);
                    } else {
                        $firstOrder = $createdDropOrders[0];
                        $parentRef = (string)($payload['order_ref'] ?? ($firstOrder['order_ref'] ?? ''));
                        $firstTitle = (string)($firstOrder['product_title'] ?? 'Produto');
                        $consolidated = $firstOrder;
                        $consolidated['order_ref'] = $parentRef;
                        $consolidated['product_title'] = sprintf('%s (+%d item(ns) no pedido)', $firstTitle, count($createdDropOrders) - 1);
                        $consolidated['total_paid_brl'] = round((float)($payload['total'] ?? array_sum(array_column($createdDropOrders, 'total_paid_brl'))), 2);
                        $consolidated['items'] = $createdDropOrders;
                        $notifService->notifyOrderPaid($consolidated);
                    }
                } catch (Throwable $e) {
                    // Isolamento gracioso
                }

                // Política explícita de despacho: 'manual' (padrão seguro) ou 'automatic' (linha 100% automática)
                $dispatchMode = 'manual';
                if (file_exists($configFile)) {
                    $cfgData = @json_decode((string)@file_get_contents($configFile), true);
                    if (is_array($cfgData) && strtolower(trim((string)($cfgData['dispatch_mode'] ?? 'manual'))) === 'automatic') {
                        $dispatchMode = 'automatic';
                    }
                }
                if ($dispatchMode === 'automatic') {
                    // Desacopla o despacho externo do webhook HTTP de pagamento: enfileira em Outbox persistente para o worker (/dropship/cron-tick)
                    try {
                        /** @var \DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService $dispatchQueue */
                        $dispatchQueue = $runtime->make(\DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService::class);
                        $ownPolicy = new \DomainSystem\Plugins\domain_drop\Services\ProductFulfillmentPolicy();
                        foreach ($createdDropOrders as $cOrder) {
                            $cRef = trim((string)($cOrder['order_ref'] ?? ''));
                            $cProdAeId = trim((string)($cOrder['aliexpress_product_id'] ?? ''));
                            if ($cRef !== '' && $ownPolicy->allowsAliExpressDispatchByExternalId($cProdAeId)) {
                                $dispatchQueue->enqueue($cRef, true);
                            }
                        }
                    } catch (Throwable $e) {
                        error_log('[DomainDrop][AutoDispatchQueue] Falha ao enfileirar despacho automático: ' . $e->getMessage());
                    }
                }
            }
        });

        // 5.0.1 Sincronização de Reembolso do Commerce -> DomainDrop (suporta item único `ORD_X` e multi-item `ORD_X-L#`)
        $runtime->onHook('payment.refunded', function ($payload) use ($runtime) {
            if (!is_array($payload)) {
                return;
            }
            $itemType = (string)($payload['item_type'] ?? '');
            $orderRef = (string)($payload['order_ref'] ?? '');
            if ($orderRef !== '' && ($itemType === '' || in_array($itemType, ['dropship_product', 'dropship', 'product'], true))) {
                try {
                    /** @var DropshipOrderRepositoryInterface $orderRepo */
                    $orderRepo = $runtime->make(DropshipOrderRepositoryInterface::class);
                    $matches = method_exists($orderRepo, 'findByParentOrderRef')
                        ? $orderRepo->findByParentOrderRef($orderRef)
                        : (($single = $orderRepo->findByOrderRef($orderRef)) !== null ? [$single] : []);
                    foreach ($matches as $row) {
                        $refToRefund = (string)($row['order_ref'] ?? '');
                        if ($refToRefund !== '') {
                            $orderRepo->updateFulfillment($refToRefund, 'refunded');
                        }
                    }
                } catch (Throwable $e) {
                    error_log('[DomainDrop] Falha ao atualizar reembolso em payment.refunded: ' . $e->getMessage());
                }
            }
        });

        // 5.1 Registro de Intenção e Atribuição de Demanda ao Gerar Pedido no Checkout
        $runtime->onHook('dropship.order_created', function ($payload) use ($runtime) {
            if (!is_array($payload)) {
                return;
            }
            $itemType = (string)($payload['item_type'] ?? '');
            if (!in_array($itemType, ['dropship_product', 'dropship', 'product'], true)) {
                return;
            }

            try {
                /** @var \DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface $demandTracker */
                $demandTracker = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\DemandTrackerInterface::class);
                $sessionId = session_id() ?: '';
                $cId = (int)($payload['user_id'] ?? 0);
                $cName = trim((string)($payload['customer_name'] ?? ''));
                $cEmail = strtolower(trim((string)($payload['customer_email'] ?? '')));

                $clientIp = \DomainSystem\Plugins\domain_drop\DTO\DemandEvent::resolveClientIp();
                if ($cId > 0) {
                    $demandTracker->promoteSession($sessionId, $cId, $cName, $cEmail, $clientIp);
                }
            } catch (Throwable $e) {
                // Isolamento gracioso
            }
        });

        // 6. Registro de Blocos Semânticos no Flex Builder via Contrato (SOLID - OCP / DIP)
        $registerDropshipBlocks = function ($registry) use ($runtime) {
            if (is_object($registry) && method_exists($registry, 'has') && !$registry->has('dropship_showcase')) {
                try {
                    $provider = new \DomainSystem\Plugins\domain_drop\Blocks\DropshipBlockProvider(
                        $runtime->make(DropshipCatalogRepositoryInterface::class)
                    );
                    $provider->registerBlocks($registry);
                } catch (Throwable $e) {
                    // Isolamento gracioso
                }
            }
        };

        $runtime->onHook('theme.blocks.register', $registerDropshipBlocks);
        $runtime->onHook('flexbuilder.register_blocks', $registerDropshipBlocks);

        // 7. Shortcode para Vitrine de Dropshipping: [dropship_vitrine limit="8" cols="4" category=""]
        $runtime->onHook('shortcodes.register', function (\DomainSystem\Core\Theme\ShortcodeManager $manager) use ($runtime) {
            $manager->add('dropship_vitrine', function ($attrs = []) use ($runtime) {
                try {
                    $block = new \DomainSystem\Plugins\domain_drop\Blocks\DropshipShowcaseBlock(
                        $runtime->make(DropshipCatalogRepositoryInterface::class)
                    );
                    $attributes = [
                        'limit'    => isset($attrs['limit']) ? (int)$attrs['limit'] : 8,
                        'columns'  => isset($attrs['cols']) ? (int)$attrs['cols'] : (isset($attrs['columns']) ? (int)$attrs['columns'] : 4),
                        'category' => isset($attrs['category']) ? (string)$attrs['category'] : '',
                        'title'    => isset($attrs['title']) ? (string)$attrs['title'] : 'Tendências em Alta & Mais Vendidos',
                    ];
                    return $block->render($attributes);
                } catch (Throwable $e) {
                    return "<div style='text-align:center; padding:30px; background:rgba(255,255,255,0.03); border-radius:8px; color:#8c8f94;'>Vitrine Dropshipping em configuração.</div>";
                }
            });
        });

        // 8. Contribui vitrine, categorias e produtos publicados para o /sitemap.xml
        $runtime->onHook('seo.sitemap.collect', function (array $entries, string $baseUrl = '') use ($runtime): array {
            try {
                $base = rtrim($baseUrl, '/');
                if ($base === '') {
                    return $entries;
                }
                $entries[] = [
                    'loc'        => $base . '/loja',
                    'changefreq' => 'daily',
                    'priority'   => '0.9',
                ];
                $entries[] = [
                    'loc'        => $base . '/moda-intima',
                    'changefreq' => 'weekly',
                    'priority'   => '0.8',
                ];
                $entries[] = [
                    'loc'        => $base . '/politica-de-envio',
                    'changefreq' => 'monthly',
                    'priority'   => '0.5',
                ];
                $entries[] = [
                    'loc'        => $base . '/politica-de-devolucao',
                    'changefreq' => 'monthly',
                    'priority'   => '0.5',
                ];

                $repo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                $products = $repo->list(['status' => 'published', 'sort' => 'updated_desc'], 5000);
                $categories = [];

                foreach ($products as $product) {
                    if ($product->isVisibilityExpired()) {
                        continue;
                    }
                    $slug = trim((string)($product->slug ?? ''), '/');
                    if ($slug !== '') {
                        $entries[] = [
                            'loc'        => $base . '/produto/' . rawurlencode($slug),
                            'lastmod'    => (string)($product->updatedAt ?? ($product->createdAt ?? '')),
                            'changefreq' => 'daily',
                            'priority'   => '0.8',
                        ];
                    }
                    $cat = trim((string)($product->category ?? ''));
                    if ($cat !== '' && !isset($categories[$cat])) {
                        $categories[$cat] = true;
                        $entries[] = [
                            'loc'        => $base . '/loja?cat=' . rawurlencode($cat),
                            'changefreq' => 'weekly',
                            'priority'   => '0.7',
                        ];
                    }
                }
            } catch (Throwable $e) {
                // Isolamento gracioso
            }
            return $entries;
        });

        // 9. Contribui produtos ativos (preço > 0 + imagem HTTPS) para o /feed/google-shopping.xml
        $runtime->onHook('seo.merchant_feed.collect', function (array $items, string $baseUrl = '') use ($runtime): array {
            try {
                $base = rtrim($baseUrl, '/');
                if ($base === '') {
                    return $items;
                }
                $repo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                $products = $repo->list(['status' => 'published', 'sort' => 'updated_desc'], 5000);
                $builder = new \DomainSystem\Plugins\domain_drop\Services\Storefront\MerchantFeedItemBuilder();

                foreach ($products as $product) {
                    if ($product->isVisibilityExpired()) {
                        continue;
                    }
                    $built = $builder->build($product, $base);
                    if ($built !== null) {
                        $items[] = $built;
                    }
                }
            } catch (Throwable $e) {
                // Isolamento gracioso
            }
            return $items;
        });

        // 10. Fornece dados prontos e desacoplados para a Home e Header dos temas (T1 + T5)
        $runtime->singleton(ProductCardPresenter::class, static fn () => new ProductCardPresenter());
        $runtime->singleton(StorefrontHomeProviderInterface::class, static function () use ($runtime) {
            $locPresenter = $runtime->has(\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter::class)
                ? $runtime->make(\DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter::class)
                : null;
            return new StorefrontHomeProvider(
                $runtime->make(DropshipCatalogRepositoryInterface::class),
                $runtime->make(ProductMiningServiceInterface::class),
                $runtime->make(ProductCardPresenter::class),
                null,
                null,
                null,
                60,
                $locPresenter instanceof \DomainSystem\Plugins\domain_drop\Services\LocalizedProductPresenter ? $locPresenter : null
            );
        });

        $runtime->onHook('theme.home.data', function (array $data, string $themeName = '', string $baseUrl = '') use ($runtime): array {
            try {
                /** @var StorefrontHomeProviderInterface $provider */
                $provider = $runtime->make(StorefrontHomeProviderInterface::class);
                $data['storefront'] = $provider->build(12, $baseUrl);
            } catch (Throwable $e) {
                error_log('[DomainDrop][theme.home.data] ' . $e->getMessage());
                $data['storefront'] = [
                    'cards' => [],
                    'cycle' => [
                        'seconds_remaining'   => 0,
                        'formatted_remaining' => '00:00:00',
                        'is_due'              => false,
                        'last_cycle_date'     => '',
                    ],
                    'state' => 'error',
                ];
            }
            return $data;
        });

        $runtime->onHook('theme.layout.data', function (array $data) use ($runtime): array {
            $currentCat = trim((string)($data['current_cat'] ?? ''));
            if ($currentCat !== '') {
                try {
                    /** @var CategoryTaxonomyInterface $taxonomy */
                    $taxonomy = $runtime->make(CategoryTaxonomyInterface::class);
                    $data['current_dept_code'] = $taxonomy->getDepartmentByName($currentCat)?->code ?? strtolower($currentCat);
                } catch (Throwable $e) {
                    $data['current_dept_code'] = strtolower($currentCat);
                }
            }
            if (!isset($data['visible_departments'])) {
                try {
                    $data['visible_departments'] = (new \DomainSystem\Plugins\domain_drop\Services\Storefront\StorefrontDepartmentVisibilityService())->getVisibleDepartments();
                } catch (Throwable) {
                    $data['visible_departments'] = [];
                }
            }
            return $data;
        });

        $runtime->onHook('domain_mcp.register', static function (mixed $registry) use ($runtime): void {
            if (!interface_exists(\DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface::class)) {
                return;
            }
            if (!$registry instanceof \DomainSystem\Plugins\domain_mcp\Contracts\McpRegistryInterface) {
                return;
            }
            try {
                /** @var DropshipCatalogRepositoryInterface $catalogRepo */
                $catalogRepo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                $registry->registerResource(
                    new \DomainSystem\Plugins\domain_drop\Mcp\CatalogProductResource($catalogRepo),
                    'domain_drop'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_drop\Mcp\CatalogListProductsTool($catalogRepo),
                    'domain_drop'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_drop\Mcp\CatalogGetProductTool($catalogRepo),
                    'domain_drop'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_drop\Mcp\CatalogUpdateProductTool($catalogRepo),
                    'domain_drop'
                );

                /** @var DropshipOrderRepositoryInterface $orderRepo */
                $orderRepo = $runtime->make(DropshipOrderRepositoryInterface::class);
                /** @var \DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer */
                $trackingContainer = $runtime->make(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class);
                /** @var \DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService $dispatchQueue */
                $dispatchQueue = $runtime->make(\DomainSystem\Plugins\domain_drop\Services\SupplierDispatchQueueService::class);

                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_drop\Mcp\DomainDropGetTrackingTool($trackingContainer, $orderRepo),
                    'domain_drop'
                );
                $registry->registerTool(
                    new \DomainSystem\Plugins\domain_drop\Mcp\DomainDropGetDispatchStatusTool($orderRepo, $dispatchQueue),
                    'domain_drop'
                );
            } catch (Throwable $e) {
                error_log('[DomainDrop][domain_mcp.register] ' . $e->getMessage());
            }
        });

        // 11. Plugue desacoplado para ingestão antecipada de imagens do catálogo no DomainMedia v2.0
        $runtime->onHook('domain_media.collect_catalog_urls', static function (array $items) use ($runtime): array {
            try {
                /** @var DropshipCatalogRepositoryInterface $repo */
                $repo = $runtime->make(DropshipCatalogRepositoryInterface::class);
                $products = $repo->list(['status' => 'published', 'sort' => 'updated_desc'], 500);
                foreach ($products as $product) {
                    $pid = (string)($product->id ?? $product->aliexpressId);
                    foreach (PdoDropshipCatalogRepository::extractProductImageUrls($product) as $u) {
                        $items[] = ['url' => $u, 'product_id' => $pid];
                    }
                }
            } catch (Throwable) {
            }
            return $items;
        });

        // 12. Widget de resumo e acesso rápido no Dashboard Principal (/admin)
        $runtime->onHook('dashboard.register_widgets', static function ($registry) use ($runtime): void {
            try {
                $pdo = $runtime->getLink('core.db')->getPdo();
                $registry->registerProvider(new \DomainSystem\Plugins\domain_drop\Widgets\DropshipWidgetProvider($pdo));
            } catch (Throwable) {
            }
        });
    }
}
