<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;
use DomainSystem\Plugins\domain_media\Services\MediaConfigStore;

/**
 * Controlador Administrativo do DomainMedia (`/admin/media`).
 */
final class MediaAdminController
{
    public function __construct(
        private readonly MediaConfigStore $configStore,
        private readonly MediaCacheServiceInterface $cacheService,
        private readonly MediaUrlIndexInterface $urlIndex,
        private readonly MediaHostPolicyInterface $hostPolicy,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $config = $this->configStore->load();
        $stats = $this->cacheService->getStats();
        $mappedCount = $this->urlIndex->countEntries();
        $allowedHosts = $this->hostPolicy->getAllowedHosts();

        $flashSuccess = (string)($this->session->get('domain_media_flash_success') ?? '');
        $flashError = (string)($this->session->get('domain_media_flash_error') ?? '');
        $this->session->remove('domain_media_flash_success');
        $this->session->remove('domain_media_flash_error');

        $csrfToken = (string)($this->session->get('csrf_token') ?? '');
        if ($csrfToken === '') {
            $csrfToken = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $csrfToken);
        }

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        return new ViewResponse(
            dirname(__DIR__) . '/views/admin/index.php',
            [
                'baseUrl'      => $baseUrl,
                'config'       => $config,
                'stats'        => $stats,
                'mappedCount'  => $mappedCount,
                'allowedHosts' => $allowedHosts,
                'flashSuccess' => $flashSuccess,
                'flashError'   => $flashError,
                'csrfToken'    => $csrfToken,
                'pageTitle'    => 'DomainMedia — Cache de Imagens',
            ]
        );
    }

    public function saveSettings(Request $request): ResponseInterface
    {
        $this->configStore->save([
            'enabled'      => (string)$request->input('enabled', '0') === '1',
            'max_cache_mb' => (int)$request->input('max_cache_mb', MediaConfigStore::DEFAULT_MAX_CACHE_MB),
            'ttl_days'     => (int)$request->input('ttl_days', MediaConfigStore::DEFAULT_TTL_DAYS),
            'extra_hosts'  => (string)$request->input('extra_hosts', ''),
        ]);

        $this->session->set('domain_media_flash_success', 'Configurações do DomainMedia salvas com sucesso.');
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }

    public function purgeCache(Request $request): ResponseInterface
    {
        $removed = $this->cacheService->purgeAll();
        $this->session->set(
            'domain_media_flash_success',
            sprintf('Cache de mídia limpo com sucesso (%d arquivo(s) removido(s)).', $removed)
        );
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }
}
