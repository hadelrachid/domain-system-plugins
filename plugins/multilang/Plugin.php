<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang;

use DomainSystem\Core\Contracts\OsConnectorInterface;
use DomainSystem\Core\Contracts\OsExtensionInterface;
use DomainSystem\Core\Contracts\OsRuntimeInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Plugin\AbstractPlugin;
use DomainSystem\Core\Routing\Router;
use DomainSystem\Plugins\multilang\Contracts\ContentTranslationRepositoryInterface;
use DomainSystem\Plugins\multilang\Contracts\CurrencyFormatterInterface;
use DomainSystem\Plugins\multilang\Contracts\LocaleDetectorInterface;
use DomainSystem\Plugins\multilang\Contracts\MultilangManagerInterface;
use DomainSystem\Plugins\multilang\Contracts\TranslatorInterface;
use DomainSystem\Plugins\multilang\Controllers\LocaleSwitchController;
use DomainSystem\Plugins\multilang\Controllers\MultilangAdminController;
use DomainSystem\Plugins\multilang\Repositories\PdoContentTranslationRepository;
use DomainSystem\Plugins\multilang\Services\CurrencyFormatterService;
use DomainSystem\Plugins\multilang\Services\FileDictionaryTranslator;
use DomainSystem\Plugins\multilang\Services\MultilangConfigStore;
use DomainSystem\Plugins\multilang\Services\MultilangManager;
use DomainSystem\Plugins\multilang\Services\VisitorLocaleDetector;
use Throwable;

/**
 * Plugin Oficial DomainMultiLang (`multilang`) — Multi-Idioma (PT/ES/EN) & Multi-Moeda (BRL/EUR/USD/GBP).
 * Arquitetura Ring 3 desacoplada: expõe `core.i18n` (`MultilangManagerInterface`) via OS Link.
 */
final class Plugin extends AbstractPlugin implements OsExtensionInterface
{
    public function register(): void
    {
    }

    public function boot(): void
    {
    }

    public function osRegister(OsConnectorInterface $os): void
    {
        $os->requireLink('core.db');
        $os->requireLink('core.session');
        $os->provideLink('core.i18n', MultilangManagerInterface::class);
        $os->provideHook('multilang.translations.register');
        $os->provideHook('multilang.locale.resolved');
        $os->listenHook('router.before_dispatch');
        $os->listenHook('admin.menu');
        $os->listenHook('router.register');
        $os->listenHook('theme.layout.data');
        $os->listenHook('theme.home.data');
        $os->listenHook('commerce.register_currency_context');
    }

    public function osBoot(OsRuntimeInterface $runtime): void
    {
        $pluginDir = $this->path !== '' ? $this->path : __DIR__;
        $rootStorage = defined('BASE_PATH')
            ? rtrim((string)BASE_PATH, '/\\') . '/storage/multilang/config.json'
            : dirname($pluginDir, 3) . '/storage/multilang/config.json';

        $runtime->singleton(MultilangConfigStore::class, static fn (): MultilangConfigStore => new MultilangConfigStore($rootStorage));

        $runtime->singleton(LocaleDetectorInterface::class, static function () use ($runtime): LocaleDetectorInterface {
            return new VisitorLocaleDetector($runtime->make(MultilangConfigStore::class));
        });

        $runtime->singleton(\DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider::class, static function (): \DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider {
            return new \DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider();
        });

        $runtime->singleton(CurrencyFormatterInterface::class, static function () use ($runtime): CurrencyFormatterInterface {
            return new CurrencyFormatterService(
                $runtime->make(MultilangConfigStore::class),
                $runtime->make(\DomainSystem\Plugins\multilang\Services\LiveExchangeRateProvider::class)
            );
        });

        $runtime->singleton(TranslatorInterface::class, static function () use ($pluginDir, $runtime): TranslatorInterface {
            $translator = new FileDictionaryTranslator($pluginDir . '/lang');
            $runtime->dispatchHook('multilang.translations.register', $translator);
            return $translator;
        });

        $runtime->singleton(ContentTranslationRepositoryInterface::class, static function () use ($runtime): ContentTranslationRepositoryInterface {
            $db = $runtime->getLink('core.db');
            $pdo = ($db instanceof \PDO) ? $db : $db->getPdo();
            return new PdoContentTranslationRepository($pdo);
        });

        $runtime->singleton(MultilangManagerInterface::class, static function () use ($runtime): MultilangManagerInterface {
            return new MultilangManager(
                configStore: $runtime->make(MultilangConfigStore::class),
                currencyFormatter: $runtime->make(CurrencyFormatterInterface::class),
                translator: $runtime->make(TranslatorInterface::class)
            );
        });

        // Registra adaptador desacoplado de contexto monetário para o DomainCommerce (DIP)
        $runtime->onHook('commerce.register_currency_context', static function ($bucket) use ($runtime): void {
            if (!interface_exists(\DomainSystem\Plugins\commerce\Contracts\CommerceCurrencyContextInterface::class)) {
                return;
            }
            if ($bucket instanceof \ArrayObject) {
                $bucket[] = new \DomainSystem\Plugins\multilang\Adapters\CommerceCurrencyContextAdapter(
                    $runtime->make(MultilangManagerInterface::class)
                );
            }
        });

        $runtime->singleton(LocaleSwitchController::class, static function () use ($runtime): LocaleSwitchController {
            return new LocaleSwitchController($runtime->make(MultilangConfigStore::class));
        });

        $runtime->singleton(MultilangAdminController::class, static function () use ($runtime): MultilangAdminController {
            return new MultilangAdminController(
                configStore: $runtime->make(MultilangConfigStore::class),
                formatter: $runtime->make(CurrencyFormatterInterface::class),
                translationRepo: $runtime->make(ContentTranslationRepositoryInterface::class),
                session: $runtime->getLink('core.session')
            );
        });

        // Resolve o contexto de idioma/moeda no início do despacho (zero latência)
        // Compatível com Core v2.9.9 (passa $uri, $request) e versões anteriores (passa apenas $uri).
        $runtime->onHook('router.before_dispatch', static function (mixed $first = null, mixed $second = null) use ($runtime): void {
            try {
                $request = $second instanceof Request
                    ? $second
                    : ($first instanceof Request ? $first : Request::capture());
                /** @var LocaleDetectorInterface $detector */
                $detector = $runtime->make(LocaleDetectorInterface::class);
                /** @var MultilangManagerInterface $manager */
                $manager = $runtime->make(MultilangManagerInterface::class);
                $resolved = $detector->detect($request);
                $manager->setCurrentLocale($resolved);
                $runtime->dispatchHook('multilang.locale.resolved', $resolved);
            } catch (Throwable $e) {
                error_log('[DomainMultiLang][before_dispatch] ' . $e->getMessage());
            }
        });

        $runtime->onHook('admin.menu', static function (array $menus, string $role = 'guest'): array {
            if ($role === 'admin') {
                $menus[] = [
                    'title'   => 'Idiomas & Moedas',
                    'url'     => '/admin/multilang',
                    'icon'    => '🌐',
                ];
            }
            return $menus;
        });

        $runtime->onHook('router.register', static function (Router $router): void {
            $router->addRoute('GET', '/admin/multilang', [MultilangAdminController::class, 'index'], 'multilang', ['admin']);
            $router->addRoute('POST', '/admin/multilang/preset', [MultilangAdminController::class, 'applyPreset'], 'multilang', ['admin']);
            $router->addRoute('POST', '/admin/multilang/save', [MultilangAdminController::class, 'saveConfig'], 'multilang', ['admin']);
            $router->addRoute('POST', '/admin/multilang/translations/save', [MultilangAdminController::class, 'saveTranslation'], 'multilang', ['admin']);
            $router->addRoute('POST', '/admin/multilang/translations/{id}/delete', [MultilangAdminController::class, 'deleteTranslation'], 'multilang', ['admin']);

            $router->addRoute('GET', '/i18n/switch', [LocaleSwitchController::class, 'switchLocale'], 'multilang');
            $router->addRoute('POST', '/i18n/switch', [LocaleSwitchController::class, 'switchLocale'], 'multilang');
        });

        // Expõe contexto i18n/moeda para layouts e para a Home via hooks do tema
        $injectI18nData = static function (array $data) use ($runtime): array {
            try {
                /** @var MultilangManagerInterface $manager */
                $manager = $runtime->make(MultilangManagerInterface::class);
                $cfg = $manager->getConfig();
                $cur = $manager->getCurrentLocale();
                /** @var CurrencyFormatterInterface $formatter */
                $formatter = $runtime->make(CurrencyFormatterInterface::class);
                $rateOf = static function (string $target) use ($formatter, $manager): float {
                    if ($formatter instanceof CurrencyFormatterService) {
                        return $formatter->getConversionRate('BRL', $target);
                    }
                    return $manager->convertMoney(1.0, 'BRL', $target);
                };
                $ratesFromBrl = [
                    'BRL' => 1.0,
                    'EUR' => $rateOf('EUR'),
                    'USD' => $rateOf('USD'),
                    'GBP' => $rateOf('GBP'),
                ];
                $data['i18n'] = [
                    'locale'             => $cur->locale,
                    'language'           => $cur->language,
                    'country_code'       => $cur->countryCode,
                    'currency'           => $cur->currency,
                    'currency_symbol'    => $manager->getCurrencySymbol($cur->currency),
                    'rate_from_brl'      => $ratesFromBrl[$cur->currency] ?? $manager->convertMoney(1.0, 'BRL', $cur->currency),
                    'rates_from_brl'     => $ratesFromBrl,
                    'enabled_locales'    => $cfg->enabledLocales,
                    'enabled_currencies' => $cfg->enabledCurrencies,
                    'switch_url'         => '/i18n/switch',
                    'format_money'       => static fn (float $brl): string => $manager->formatFromBase($brl),
                    't'                  => static fn (string $key, array $params = [], ?string $default = null): string => $manager->t($key, $params, $default),
                ];
            } catch (Throwable $e) {
                error_log('[DomainMultiLang][theme.i18n.data] ' . $e->getMessage());
            }
            return $data;
        };
        $runtime->onHook('theme.layout.data', $injectI18nData);
        $runtime->onHook('theme.home.data', $injectI18nData);
    }
}
