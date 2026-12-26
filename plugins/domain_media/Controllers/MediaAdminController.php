<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_media\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_media\Contracts\MediaCacheServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaConfigStoreInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaGarbageCollectorInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaHostPolicyInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaIngestionServiceInterface;
use DomainSystem\Plugins\domain_media\Contracts\MediaUrlIndexInterface;
use DomainSystem\Plugins\domain_media\Services\MediaConfigStore;

/**
 * Controlador Administrativo do DomainMedia (`/admin/media`).
 * Proteção CSRF exercida globalmente pelo CsrfMiddleware do Core OS; token obtido via SessionManagerInterface::getCsrfToken().
 */
final class MediaAdminController
{
    /** @var callable(): array<int, array{url: string, product_id?: string}>|null */
    private $catalogUrlCollector;

    /**
     * @param ?callable(): array<int, array{url: string, product_id?: string}> $catalogUrlCollector
     */
    public function __construct(
        private readonly MediaConfigStoreInterface $configStore,
        private readonly MediaCacheServiceInterface $cacheService,
        private readonly MediaUrlIndexInterface $urlIndex,
        private readonly MediaHostPolicyInterface $hostPolicy,
        private readonly SessionManagerInterface $session,
        private readonly ?MediaIngestionServiceInterface $ingestionService = null,
        ?callable $catalogUrlCollector = null
    ) {
        $this->catalogUrlCollector = $catalogUrlCollector;
    }

    public function index(Request $request): ResponseInterface
    {
        $config = $this->configStore->load();
        $stats = $this->cacheService->getStats();
        $mappedCount = $this->urlIndex->countEntries();
        $allowedHosts = $this->hostPolicy->getAllowedHosts();
        $ingestionStats = $this->ingestionService !== null
            ? $this->ingestionService->getIngestionStats()
            : ['total' => 0, 'ready' => 0, 'pending' => 0, 'processing' => 0, 'failed' => 0, 'source_expired' => 0, 'permanent_files' => 0, 'permanent_mb' => 0.0];

        $flashSuccess = (string)($this->session->get('domain_media_flash_success') ?? '');
        $flashError = (string)($this->session->get('domain_media_flash_error') ?? '');
        $this->session->remove('domain_media_flash_success');
        $this->session->remove('domain_media_flash_error');

        $csrfToken = $this->session->getCsrfToken();

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $viewFile = dirname(__DIR__) . '/views/admin/index.php';

        ob_start();
        require $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html, true);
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
            sprintf('Cache temporário limpo (%d arquivo(s) removido(s)). Arquivos permanentes do catálogo preservados.', $removed)
        );
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }

    public function runIngestBatch(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $wantsJson = strtolower(trim((string)$request->input('format', ''))) === 'json';
        $batchSize = max(1, min(20, (int)$request->input('limit', $wantsJson ? 10 : 20)));

        if ($this->ingestionService === null) {
            if ($wantsJson) {
                return new Response(
                    json_encode(['success' => false, 'error' => 'Serviço de ingestão indisponível (banco de dados não conectado).'], JSON_UNESCAPED_UNICODE),
                    503,
                    ['Content-Type' => 'application/json; charset=utf-8']
                );
            }
            $this->session->set('domain_media_flash_error', 'Serviço de ingestão indisponível (banco de dados não conectado).');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
        }

        $res = $this->ingestionService->processBatch($batchSize);
        if ($wantsJson) {
            $stats = $this->ingestionService->getIngestionStats();
            return new Response(
                json_encode([
                    'success' => true,
                    'batch'   => $res,
                    'stats'   => $stats,
                ], JSON_UNESCAPED_UNICODE),
                200,
                ['Content-Type' => 'application/json; charset=utf-8']
            );
        }

        $this->session->set(
            'domain_media_flash_success',
            sprintf(
                'Lote de ingestão concluído: %d processada(s), %d pronta(s) em WebP estático, %d reaproveitada(s), %d falha(s).',
                $res['processed'],
                $res['ready'],
                $res['skipped'],
                $res['failed']
            )
        );
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }

    public function syncCatalogAndIngest(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if ($this->ingestionService === null) {
            $this->session->set('domain_media_flash_error', 'Serviço de ingestão indisponível.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
        }

        $enqueued = 0;
        if ($this->catalogUrlCollector !== null) {
            $items = ($this->catalogUrlCollector)();
            foreach ($items as $entry) {
                $url = is_array($entry) ? (string)($entry['url'] ?? '') : (is_string($entry) ? $entry : '');
                $pid = is_array($entry) ? (string)($entry['product_id'] ?? '') : '';
                if ($url !== '' && $this->ingestionService->enqueue($url, $pid) !== '') {
                    $enqueued++;
                }
            }
        }

        $res = $this->ingestionService->processBatch(20);
        $this->session->set(
            'domain_media_flash_success',
            sprintf(
                'Catálogo sincronizado: %d URL(s) mapeada(s) e primeiro lote processado (%d pronta(s) em WebP estático, %d falha(s)).',
                $enqueued,
                $res['ready'],
                $res['failed']
            )
        );
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }

    public function pruneOrphans(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->ingestionService instanceof MediaGarbageCollectorInterface) {
            $this->session->set('domain_media_flash_error', 'Serviço de limpeza de mídias órfãs indisponível.');
            return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
        }

        $activeUrls = [];
        if ($this->catalogUrlCollector !== null) {
            foreach (($this->catalogUrlCollector)() as $entry) {
                $url = is_array($entry) ? (string)($entry['url'] ?? '') : (is_string($entry) ? $entry : '');
                if (trim($url) !== '') {
                    $activeUrls[] = trim($url);
                }
            }
        }

        if ($activeUrls === []) {
            $removedLocks = $this->ingestionService->pruneStaleLocks(86400);
            $this->session->set(
                'domain_media_flash_success',
                sprintf('Nenhuma URL ativa retornada pelo catálogo (limpeza de imagens abortada por segurança). %d arquivo(s) .lock antigo(s) limpo(s).', $removedLocks)
            );
            return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
        }

        $res = $this->ingestionService->pruneOrphans($activeUrls);
        $this->session->set(
            'domain_media_flash_success',
            sprintf(
                '🧹 Limpeza concluída: %d mídia(s) órfã(s) removida(s), %d arquivo(s) WebP excluído(s) (%.2f MB liberados) e %d lock(s) antigo(s) limpo(s).',
                $res['removed_assets'],
                $res['removed_files'],
                $res['freed_mb'],
                $res['removed_locks']
            )
        );
        return new Response('', 302, ['Location' => $baseUrl . '/admin/media']);
    }
}
