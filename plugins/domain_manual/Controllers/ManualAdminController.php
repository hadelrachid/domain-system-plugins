<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_manual\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\domain_manual\Contracts\ManualRepositoryInterface;
use DomainSystem\Plugins\domain_manual\DTO\ManualArticleDto;
use DomainSystem\Plugins\domain_manual\Services\InstalledPluginsCatalogService;
use DomainSystem\Plugins\domain_manual\Services\ManualBlockRenderer;
use Throwable;

final class ManualAdminController
{
    public function __construct(
        private readonly ManualRepositoryInterface $repository,
        private readonly InstalledPluginsCatalogService $pluginsCatalog,
        private readonly SessionManagerInterface $session
    ) {
    }

    public function index(Request $request): ResponseInterface
    {
        $this->repository->seedDefaultsIfEmpty();

        $allArticles = $this->repository->findAll();
        $installedPlugins = $this->pluginsCatalog->listInstalledPlugins();

        $coreArticles = [];
        $pluginArticlesBySlug = [];
        $articlesBySlug = [];

        foreach ($allArticles as $article) {
            $articlesBySlug[$article->slug] = $article;
            if ($article->category === 'core') {
                $coreArticles[] = $article;
            } else {
                $key = $article->pluginSlug !== '' ? $article->pluginSlug : $article->slug;
                $pluginArticlesBySlug[$key] = $article;
            }
        }

        $requestedDoc = ManualArticleDto::normalizeSlug((string)$request->input('doc', ''));
        $activeArticle = null;
        $selectedMissingPlugin = null;

        if ($requestedDoc !== '') {
            if (isset($articlesBySlug[$requestedDoc])) {
                $activeArticle = $articlesBySlug[$requestedDoc];
            } elseif (isset($pluginArticlesBySlug[$requestedDoc])) {
                $activeArticle = $pluginArticlesBySlug[$requestedDoc];
            } elseif (isset($installedPlugins[$requestedDoc])) {
                $selectedMissingPlugin = $installedPlugins[$requestedDoc];
            }
        }

        if ($activeArticle === null && $selectedMissingPlugin === null) {
            $activeArticle = $coreArticles[0] ?? ($allArticles[0] ?? null);
        }

        $renderedHtml = $activeArticle !== null
            ? ManualBlockRenderer::renderBlocks($activeArticle->blocks, $activeArticle->slug, $this->baseUrl())
            : '';

        $flashSuccess = (string)($this->session->get('domain_manual_flash_success') ?? '');
        $flashError = (string)($this->session->get('domain_manual_flash_error') ?? '');
        $this->session->remove('domain_manual_flash_success');
        $this->session->remove('domain_manual_flash_error');

        $csrfToken = $this->session->getCsrfToken();
        $baseUrl = $this->baseUrl();

        $viewFile = dirname(__DIR__) . '/views/admin/index.php';
        ob_start();
        require $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html);
    }

    public function edit(Request $request): ResponseInterface
    {
        $this->repository->seedDefaultsIfEmpty();

        $installedPlugins = $this->pluginsCatalog->listInstalledPlugins();
        $docSlug = ManualArticleDto::normalizeSlug((string)$request->input('doc', ''));
        $pluginParam = ManualArticleDto::normalizeSlug((string)$request->input('plugin', ''));
        $categoryParam = (string)$request->input('category', 'plugin');
        if (!in_array($categoryParam, ['core', 'plugin'], true)) {
            $categoryParam = 'plugin';
        }

        $article = $docSlug !== '' ? $this->repository->findBySlug($docSlug) : null;
        if ($article === null && $pluginParam !== '') {
            $article = $this->repository->findByPluginSlug($pluginParam);
        }

        $isNew = ($article === null);
        if ($article === null) {
            if ($pluginParam !== '' && isset($installedPlugins[$pluginParam])) {
                $p = $installedPlugins[$pluginParam];
                $article = ManualArticleDto::fromRow([
                    'slug'        => $p['manual_slug'],
                    'plugin_slug' => $p['slug'],
                    'category'    => 'plugin',
                    'title'       => $p['title'],
                    'subtitle'    => $p['description'],
                    'icon'        => $p['icon'],
                    'admin_url'   => $p['admin_url'],
                    'blocks_json' => [
                        [
                            'type'    => 'markdown',
                            'heading' => 'Visão Geral',
                            'content' => $p['description'] !== '' ? $p['description'] : 'Descreva aqui para que serve este plugin e como configurá-lo passo a passo.',
                        ],
                    ],
                    'status'      => 'published',
                    'sort_order'  => 50,
                ]);
            } else {
                $article = ManualArticleDto::fromRow([
                    'slug'        => $docSlug,
                    'plugin_slug' => $pluginParam,
                    'category'    => $categoryParam,
                    'title'       => '',
                    'subtitle'    => '',
                    'icon'        => $categoryParam === 'core' ? '🖥️' : '📘',
                    'admin_url'   => '',
                    'blocks_json' => [
                        [
                            'type'    => 'markdown',
                            'heading' => 'Introdução',
                            'content' => '',
                        ],
                    ],
                    'status'      => 'published',
                    'sort_order'  => 50,
                ]);
            }
        }

        $flashError = (string)($this->session->get('domain_manual_flash_error') ?? '');
        $this->session->remove('domain_manual_flash_error');

        $csrfToken = $this->session->getCsrfToken();
        $baseUrl = $this->baseUrl();

        $viewFile = dirname(__DIR__) . '/views/admin/edit.php';
        ob_start();
        require $viewFile;
        $html = (string)ob_get_clean();

        return new ViewResponse($html);
    }

    public function save(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->verifyCsrf($request)) {
            $this->session->set('domain_manual_flash_error', 'Token de segurança expirado. Recarregue a página.');
            return Response::redirect($baseUrl . '/admin/manuals');
        }

        $title = trim((string)$request->input('title', ''));
        $rawSlug = trim((string)$request->input('slug', ''));
        $slug = ManualArticleDto::normalizeSlug($rawSlug !== '' ? $rawSlug : $title);
        if ($title === '' || $slug === '') {
            $this->session->set('domain_manual_flash_error', 'Informe pelo menos um título válido para o manual.');
            return Response::redirect($baseUrl . '/admin/manuals/edit');
        }

        $blocksRaw = (string)$request->input('blocks_json', '[]');
        $decodedBlocks = json_decode($blocksRaw, true);
        $blocks = is_array($decodedBlocks) ? ManualArticleDto::sanitizeBlocks($decodedBlocks) : [];

        $article = ManualArticleDto::fromRow([
            'slug'        => $slug,
            'plugin_slug' => (string)$request->input('plugin_slug', ''),
            'category'    => (string)$request->input('category', 'plugin'),
            'title'       => $title,
            'subtitle'    => (string)$request->input('subtitle', ''),
            'icon'        => (string)$request->input('icon', '📘'),
            'admin_url'   => (string)$request->input('admin_url', ''),
            'blocks_json' => $blocks,
            'status'      => (string)$request->input('status', 'published'),
            'sort_order'  => (int)$request->input('sort_order', 50),
        ]);

        try {
            $saved = $this->repository->save($article);
            $this->session->set('domain_manual_flash_success', '✅ Manual "' . $saved->title . '" salvo com sucesso!');
            return Response::redirect($baseUrl . '/admin/manuals?doc=' . urlencode($saved->slug));
        } catch (Throwable $e) {
            $this->session->set('domain_manual_flash_error', 'Erro ao salvar manual: ' . $e->getMessage());
            return Response::redirect($baseUrl . '/admin/manuals/edit?doc=' . urlencode($slug));
        }
    }

    public function delete(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->verifyCsrf($request)) {
            $this->session->set('domain_manual_flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/manuals');
        }

        $slug = ManualArticleDto::normalizeSlug((string)$request->input('slug', ''));
        if ($slug !== '' && $this->repository->deleteBySlug($slug)) {
            $this->session->set('domain_manual_flash_success', '🗑️ Manual removido com sucesso.');
        } else {
            $this->session->set('domain_manual_flash_error', 'Manual não encontrado para exclusão.');
        }

        return Response::redirect($baseUrl . '/admin/manuals');
    }

    public function export(Request $request): ResponseInterface
    {
        $this->repository->seedDefaultsIfEmpty();
        $payload = [
            'format'      => 'domain_manual_bundle',
            'version'     => '1.0',
            'exported_at' => date('c'),
            'articles'    => $this->repository->exportAll(),
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        return new Response($json, 200, [
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="domain-manuals-' . date('Ymd-His') . '.json"',
        ]);
    }

    public function import(Request $request): ResponseInterface
    {
        $baseUrl = $this->baseUrl();
        if (!$this->verifyCsrf($request)) {
            $this->session->set('domain_manual_flash_error', 'Token de segurança inválido.');
            return Response::redirect($baseUrl . '/admin/manuals');
        }

        $file = $request->file('import_json');
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->session->set('domain_manual_flash_error', 'Selecione um arquivo JSON válido para importar.');
            return Response::redirect($baseUrl . '/admin/manuals');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $raw = ($tmpPath !== '' && is_file($tmpPath)) ? (string)file_get_contents($tmpPath) : '';
        $decoded = json_decode($raw, true);
        $items = is_array($decoded['articles'] ?? null) ? $decoded['articles'] : (is_array($decoded) ? $decoded : []);

        $count = $this->repository->importBatch($items);
        $this->session->set('domain_manual_flash_success', "✅ {$count} manual(is) importado(s)/atualizado(s) com sucesso!");
        return Response::redirect($baseUrl . '/admin/manuals');
    }

    public function uploadImage(Request $request): ResponseInterface
    {
        if (!$this->verifyCsrf($request)) {
            return new JsonResponse(['ok' => false, 'error' => 'Token CSRF inválido.'], 403);
        }

        $file = $request->file('image');
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return new JsonResponse(['ok' => false, 'error' => 'Nenhuma imagem válida enviada.'], 400);
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > 4 * 1024 * 1024) {
            return new JsonResponse(['ok' => false, 'error' => 'A imagem deve ter no máximo 4 MB.'], 400);
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpPath);
        $allowed = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];
        if (!isset($allowed[$mime])) {
            return new JsonResponse(['ok' => false, 'error' => 'Formato não permitido. Use PNG, JPG, WebP ou GIF.'], 400);
        }

        $rootDir = defined('DOMAIN_SYSTEM_ROOT') ? DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4);
        $uploadDir = rtrim($rootDir, '/\\') . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'manuals';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $filename = 'manual_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        $destPath = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destPath) && !copy($tmpPath, $destPath)) {
            return new JsonResponse(['ok' => false, 'error' => 'Falha ao salvar imagem no servidor.'], 500);
        }

        return new JsonResponse([
            'ok'  => true,
            'url' => '/uploads/manuals/' . $filename,
        ]);
    }

    private function verifyCsrf(Request $request): bool
    {
        $token = (string)$request->input('csrf_token', '');
        if ($token === '') {
            $token = (string)($request->header('X-CSRF-Token') ?? '');
        }
        $expected = $this->session->getCsrfToken();
        return $token !== '' && $expected !== '' && hash_equals($expected, $token);
    }

    private function baseUrl(): string
    {
        return defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
    }
}
