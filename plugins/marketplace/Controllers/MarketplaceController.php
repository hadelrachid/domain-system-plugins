<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Controllers;

use DomainSystem\Core\Contracts\ResponseInterface;
use DomainSystem\Core\Contracts\SessionManagerInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use DomainSystem\Core\Http\Responses\JsonResponse;
use DomainSystem\Core\Http\Responses\ViewResponse;
use DomainSystem\Plugins\marketplace\Contracts\DependencyResolverInterface;
use DomainSystem\Plugins\marketplace\Contracts\PackageInstallerInterface;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;
use DomainSystem\Plugins\marketplace\Services\PluginMarketplaceCatalog;
use DomainSystem\Plugins\marketplace\Services\ThemeMarketplaceCatalog;

/**
 * Controlador Administrativo da Loja de Plugins & Loja de Temas (SRP / DIP).
 */
class MarketplaceController
{
    public function __construct(
        private readonly PluginMarketplaceCatalog $pluginCatalog,
        private readonly ThemeMarketplaceCatalog $themeCatalog,
        private readonly PackageInstallerInterface $installer,
        private readonly DependencyResolverInterface $dependencyResolver,
        private readonly string $basePath,
        private readonly ?SessionManagerInterface $session = null
    ) {}

    public function pluginsStore(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $items = $this->pluginCatalog->listItems(false);
        $installedSlugs = $this->pluginCatalog->getInstalledSlugs();

        $missingDepsBySlug = [];
        foreach ($items as $item) {
            $missing = $this->dependencyResolver->findMissingDependencies($item, $installedSlugs);
            if (!empty($missing)) {
                $missingDepsBySlug[$item->slug] = $missing;
            }
        }

        $flash = $this->session ? $this->session->getFlash() : [];

        $content = $this->renderView('admin/plugins_store', [
            'baseUrl'           => $baseUrl,
            'items'             => $items,
            'missingDepsBySlug' => $missingDepsBySlug,
            'flashMsg'          => $flash['msg'] ?? null,
            'flashType'         => $flash['type'] ?? null,
            'csrfToken'         => $this->session ? (string)$this->session->getCsrfToken() : '',
        ]);

        return new ViewResponse($content);
    }

    public function themesStore(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $items = $this->themeCatalog->listItems(false);
        $flash = $this->session ? $this->session->getFlash() : [];

        $content = $this->renderView('admin/themes_store', [
            'baseUrl'   => $baseUrl,
            'items'     => $items,
            'flashMsg'  => $flash['msg'] ?? null,
            'flashType' => $flash['type'] ?? null,
            'csrfToken' => $this->session ? (string)$this->session->getCsrfToken() : '',
        ]);

        return new ViewResponse($content);
    }

    public function installPlugin(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl . '/admin/plugins/store', 'Token CSRF inválido ou expirado.', 403);
        }

        $slug = trim((string)$request->input('slug', ''));
        $installDeps = (bool)$request->input('with_dependencies', true);

        if ($slug === '' || !preg_match('/^[a-z0-9_-]{2,64}$/', $slug)) {
            return $this->respondError($request, $baseUrl . '/admin/plugins/store', 'Slug de plugin inválido.', 422);
        }

        $allItems = $this->pluginCatalog->listItems(false);
        $catalogBySlug = [];
        foreach ($allItems as $it) {
            $catalogBySlug[$it->slug] = $it;
        }

        if (!isset($catalogBySlug[$slug])) {
            return $this->respondError($request, $baseUrl . '/admin/plugins/store', "Plugin '{$slug}' não encontrado no catálogo oficial.", 404);
        }

        $installedSlugs = $this->pluginCatalog->getInstalledSlugs();
        $installQueue = $installDeps
            ? $this->dependencyResolver->resolveInstallOrder($slug, $catalogBySlug, $installedSlugs)
            : [$slug];

        $pluginsBaseDir = rtrim(str_replace('\\', '/', $this->basePath), '/') . '/src/Plugins';
        $installedMessages = [];

        foreach ($installQueue as $targetSlug) {
            $targetItem = $catalogBySlug[$targetSlug] ?? null;
            if (!$targetItem instanceof MarketplaceItem) {
                continue;
            }
            $res = $this->installer->install($targetItem, $pluginsBaseDir, 'plugin');
            if (!$res->success) {
                return $this->respondError($request, $baseUrl . '/admin/plugins/store', $res->message, 422);
            }
            $installedMessages[] = $res->message;
        }

        $this->pluginCatalog->clearCache();
        $summaryMsg = implode(' | ', $installedMessages) . ' Acesse Módulos (Plugins) para ativar com segurança sob o Disjuntor.';

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success'   => true,
                'installed' => $installQueue,
                'message'   => $summaryMsg,
            ]);
        }

        if ($this->session) {
            $this->session->setFlash('success', $summaryMsg);
        }
        return Response::redirect($baseUrl . '/admin/plugins/store');
    }

    public function installTheme(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';

        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl . '/admin/themes/store', 'Token CSRF inválido ou expirado.', 403);
        }

        $slug = trim((string)$request->input('slug', ''));
        if ($slug === '' || !preg_match('/^[a-z0-9_-]{2,64}$/', $slug)) {
            return $this->respondError($request, $baseUrl . '/admin/themes/store', 'Slug de tema inválido.', 422);
        }

        $item = $this->themeCatalog->findBySlug($slug, false);
        if ($item === null) {
            return $this->respondError($request, $baseUrl . '/admin/themes/store', "Tema '{$slug}' não encontrado no catálogo oficial.", 404);
        }

        $root = rtrim(str_replace('\\', '/', $this->basePath), '/');
        $rootThemesDir = $root . '/themes';
        $flexThemesDir = $root . '/src/Plugins/flextheme/themes';
        $hasRootCopy = is_dir($rootThemesDir . '/' . $slug);
        $hasFlexCopy = is_dir($flexThemesDir . '/' . $slug);

        // Prioriza o diretório canônico já existente em /themes (lido primeiro pelo ThemeUpdateChecker)
        if ($hasRootCopy) {
            $targetDir = $rootThemesDir;
        } elseif ($hasFlexCopy || is_dir($flexThemesDir)) {
            $targetDir = $flexThemesDir;
        } else {
            $targetDir = $rootThemesDir;
        }

        $res = $this->installer->install($item, $targetDir, 'theme');
        if (!$res->success) {
            return $this->respondError($request, $baseUrl . '/admin/themes/store', $res->message, 422);
        }

        // Se existir uma segunda cópia (ex: /themes/{slug} e /src/Plugins/flextheme/themes/{slug}), sincroniza ambas
        $primaryPath = $targetDir . '/' . $slug;
        $secondaryPath = ($targetDir === $rootThemesDir)
            ? ($flexThemesDir . '/' . $slug)
            : ($rootThemesDir . '/' . $slug);
        if (is_dir($primaryPath) && is_dir($secondaryPath)) {
            $this->syncDirectoryCopy($primaryPath, $secondaryPath);
        }

        $this->themeCatalog->clearCache();
        $message = $res->message . ' Acesse Aparência > Temas para pré-visualizar ou ativar.';

        if ($this->isAjax($request)) {
            return new JsonResponse([
                'success' => true,
                'slug'    => $slug,
                'version' => $res->installedVersion,
                'message' => $message,
            ]);
        }

        if ($this->session) {
            $this->session->setFlash('success', $message);
        }
        return Response::redirect($baseUrl . '/admin/themes/store');
    }

    public function refreshPlugins(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl . '/admin/plugins/store', 'Token CSRF inválido ou expirado.', 403);
        }

        $items = $this->pluginCatalog->listItems(true);
        $msg = 'Catálogo oficial de plugins sincronizado (' . count($items) . ' pacote(s) disponível(is)).';

        if ($this->isAjax($request)) {
            return new JsonResponse(['success' => true, 'count' => count($items), 'message' => $msg]);
        }
        if ($this->session) {
            $this->session->setFlash('success', $msg);
        }
        return Response::redirect($baseUrl . '/admin/plugins/store');
    }

    public function refreshThemes(Request $request): ResponseInterface
    {
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        if (!$this->validateCsrf($request)) {
            return $this->respondError($request, $baseUrl . '/admin/themes/store', 'Token CSRF inválido ou expirado.', 403);
        }

        $items = $this->themeCatalog->listItems(true);
        $msg = 'Catálogo oficial de temas sincronizado (' . count($items) . ' tema(s) disponível(is)).';

        if ($this->isAjax($request)) {
            return new JsonResponse(['success' => true, 'count' => count($items), 'message' => $msg]);
        }
        if ($this->session) {
            $this->session->setFlash('success', $msg);
        }
        return Response::redirect($baseUrl . '/admin/themes/store');
    }

    private function validateCsrf(Request $request): bool
    {
        if ($this->session === null) {
            return true;
        }
        $expected = (string)$this->session->getCsrfToken();
        if ($expected === '') {
            return false;
        }
        $provided = (string)$request->input('csrf_token', '');
        if ($provided === '') {
            $provided = (string)$request->header('X-CSRF-Token');
        }
        return $provided !== '' && hash_equals($expected, $provided);
    }

    private function respondError(Request $request, string $redirectUrl, string $message, int $status): ResponseInterface
    {
        if ($this->isAjax($request)) {
            return new JsonResponse(['success' => false, 'message' => $message], $status);
        }
        if ($this->session) {
            $this->session->setFlash('error', $message);
        }
        return Response::redirect($redirectUrl);
    }

    private function isAjax(Request $request): bool
    {
        return str_contains(strtolower((string)$request->header('Accept')), 'application/json')
            || str_contains(strtolower((string)$request->header('X-Requested-With')), 'xmlhttprequest');
    }

    private function renderView(string $viewName, array $data = []): string
    {
        $viewFile = dirname(__DIR__) . '/views/' . ltrim($viewName, '/\\') . '.php';
        if (!is_file($viewFile)) {
            return "<div style='padding:24px;color:#fff;'><h1>DomainMarketplace</h1><p>View {$viewName} não encontrada.</p></div>";
        }
        ob_start();
        extract($data, EXTR_SKIP);
        include $viewFile;
        return (string)ob_get_clean();
    }

    private function syncDirectoryCopy(string $srcDir, string $dstDir): void
    {
        if (!is_dir($srcDir)) {
            return;
        }
        $this->deleteDirectory($dstDir);
        @mkdir($dstDir, 0775, true);
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($srcDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relPath = substr($item->getPathname(), strlen($srcDir) + 1);
            $dest = $dstDir . DIRECTORY_SEPARATOR . $relPath;
            if ($item->isDir()) {
                if (!is_dir($dest)) {
                    @mkdir($dest, 0775, true);
                }
            } else {
                @copy($item->getPathname(), $dest);
            }
        }
    }

    private function deleteDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
