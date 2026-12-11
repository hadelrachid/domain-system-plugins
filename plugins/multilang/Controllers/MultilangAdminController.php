<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\multilang\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\multilang\Contracts\ContentTranslationRepositoryInterface;
use DomainSystem\Plugins\multilang\Contracts\CurrencyFormatterInterface;
use DomainSystem\Plugins\multilang\DTO\MultilangConfigDto;
use DomainSystem\Plugins\multilang\Services\MultilangConfigStore;

/**
 * Painel Administrativo do DomainMultiLang (`/admin/multilang`).
 */
final class MultilangAdminController
{
    public function __construct(
        private readonly MultilangConfigStore $configStore,
        private readonly CurrencyFormatterInterface $formatter,
        private readonly ContentTranslationRepositoryInterface $translationRepo,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $config = $this->configStore->load();
        $translations = $this->translationRepo->listAll(100);
        $csrfToken = $this->session->getCsrfToken();
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $flashSuccess = $this->pullFlash('multilang_success');
        $flashError = $this->pullFlash('multilang_error');
        $formatter = $this->formatter;

        ob_start();
        require dirname(__DIR__) . '/views/admin/index.php';
        $html = (string)ob_get_clean();

        return new ViewResponse($html, true);
    }

    public function applyPreset(Request $request): Response
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->isValidCsrf($request)) {
            $this->setFlash('multilang_error', 'Token CSRF inválido. Recarregue a página.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }

        $preset = strtoupper(trim((string)($request->request['preset'] ?? 'BR')));
        $applied = $this->configStore->applyPreset($preset);
        $this->setFlash(
            'multilang_success',
            "Perfil aplicado: {$applied->defaultCountry} • {$applied->defaultLocale} • {$applied->defaultCurrency} (" . $this->formatter->format(1250.00, $applied->defaultCurrency) . ').'
        );

        return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
    }

    public function saveConfig(Request $request): Response
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->isValidCsrf($request)) {
            $this->setFlash('multilang_error', 'Token CSRF inválido. Recarregue a página.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }

        $post = $request->request;
        $rates = [
            'USD' => 1.0,
            'BRL' => (float)str_replace(',', '.', (string)($post['rate_brl'] ?? '5.50')),
            'EUR' => (float)str_replace(',', '.', (string)($post['rate_eur'] ?? '0.92')),
            'GBP' => (float)str_replace(',', '.', (string)($post['rate_gbp'] ?? '0.79')),
        ];

        $current = $this->configStore->load();
        $cfg = MultilangConfigDto::fromArray([
            'default_locale'     => (string)($post['default_locale'] ?? $current->defaultLocale),
            'default_currency'   => (string)($post['default_currency'] ?? $current->defaultCurrency),
            'default_country'    => (string)($post['default_country'] ?? $current->defaultCountry),
            'base_currency'      => (string)($post['base_currency'] ?? $current->baseCurrency),
            'auto_detect'        => !empty($post['auto_detect']),
            'enabled_locales'    => is_array($post['enabled_locales'] ?? null) ? $post['enabled_locales'] : $current->enabledLocales,
            'enabled_currencies' => is_array($post['enabled_currencies'] ?? null) ? $post['enabled_currencies'] : $current->enabledCurrencies,
            'exchange_rates'     => $rates,
        ]);

        $this->configStore->save($cfg);
        $this->setFlash('multilang_success', 'Configurações de idioma, moeda e câmbio salvas com sucesso!');

        return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
    }

    public function saveTranslation(Request $request): Response
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->isValidCsrf($request)) {
            $this->setFlash('multilang_error', 'Token CSRF inválido.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }

        $entityType = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string)($request->request['entity_type'] ?? 'product')))) ?: 'product';
        $entityId = trim((string)($request->request['entity_id'] ?? ''));
        $locale = trim((string)($request->request['locale'] ?? 'es-ES'));
        $allowedLocales = array_unique(array_merge(['pt-BR', 'es-ES', 'en-US'], $this->configStore->load()->enabledLocales));
        if (!in_array($locale, $allowedLocales, true) || strlen($locale) > 16) {
            $this->setFlash('multilang_error', 'Idioma (locale) inválido. Utilize pt-BR, es-ES ou en-US.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }
        $title = trim((string)($request->request['title'] ?? ''));
        $subtitle = trim((string)($request->request['subtitle'] ?? ''));
        $description = trim((string)($request->request['description'] ?? ''));

        if ($entityId === '' || $title === '') {
            $this->setFlash('multilang_error', 'Informe o ID do item e o título traduzido.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }

        $this->translationRepo->save($entityType, $entityId, $locale, $title, $subtitle, $description);
        $this->setFlash('multilang_success', "Tradução salva para {$entityType} #{$entityId} ({$locale}).");

        return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
    }

    public function deleteTranslation(Request $request, mixed $id = 0): Response
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->isValidCsrf($request)) {
            $this->setFlash('multilang_error', 'Token CSRF inválido.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
        }
        $numId = (int)$id;
        if ($numId > 0) {
            $this->translationRepo->delete($numId);
            $this->setFlash('multilang_success', 'Tradução removida do cache.');
        }
        return new Response('', 302, ['Location' => $baseUrl . '/admin/multilang']);
    }

    private function isValidCsrf(Request $request): bool
    {
        $submitted = (string)($request->request['csrf_token'] ?? '');
        $expected = $this->session->getCsrfToken();
        return $submitted !== '' && $expected !== '' && hash_equals($expected, $submitted);
    }

    private function setFlash(string $key, string $message): void
    {
        if (method_exists($this->session, 'set')) {
            $this->session->set($key, $message);
        }
    }

    private function pullFlash(string $key): ?string
    {
        if (!method_exists($this->session, 'get')) {
            return null;
        }
        $val = $this->session->get($key);
        if (method_exists($this->session, 'remove')) {
            $this->session->remove($key);
        }
        return is_string($val) && $val !== '' ? $val : null;
    }
}
