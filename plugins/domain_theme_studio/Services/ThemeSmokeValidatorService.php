<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Services;

use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeSecurityGuardInterface;
use Throwable;

/**
 * Valida estruturalmente, estaticamente e por smoke render isolado um tema em rascunho.
 */
final class ThemeSmokeValidatorService
{
    /** @var list<string> */
    private const REQUIRED_FILES = [
        'theme.json',
        'layouts/main.php',
        'partials/header.php',
        'partials/footer.php',
        'templates/home.php',
    ];

    public function __construct(
        private readonly ThemeDraftWorkspaceInterface $workspace,
        private readonly ThemeSecurityGuardInterface $guard
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function validate(string $slug): array
    {
        $root = $this->workspace->resolveDraftRoot($slug);
        if ($root === null) {
            return [
                'valid'  => false,
                'slug'   => $slug,
                'errors' => ["Tema '{$slug}' não encontrado em themes/{$slug}."],
            ];
        }

        $errors = [];
        $checks = [
            'structure'      => 'pass',
            'security_guard' => 'pass',
            'php_syntax'     => 'pass',
            'responsive_css' => 'pass',
            'smoke_render'   => 'pass',
        ];

        // 1. Estrutura obrigatória
        foreach (self::REQUIRED_FILES as $req) {
            if (!is_file($root . '/' . $req)) {
                $checks['structure'] = 'fail';
                $errors[] = "Arquivo obrigatório ausente: {$req}";
            }
        }

        // 2. Revalidação de segurança + sintaxe PHP + busca por CSS responsivo
        $hasMediaQuery = false;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $abs = str_replace('\\', '/', $file->getPathname());
            $rel = ltrim(substr($abs, strlen($root)), '/');
            $content = (string)@file_get_contents($abs);

            try {
                $this->guard->validateFile($rel, $content);
            } catch (Throwable $e) {
                $checks['security_guard'] = 'fail';
                $errors[] = "Segurança ({$rel}): " . $e->getMessage();
            }

            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
            if ($ext === 'css' && preg_match('/@media\s*\(/i', $content)) {
                $hasMediaQuery = true;
            }
            if ($ext === 'php') {
                // Validação léxica básica (garante abertura/fechamento válidos sem depender de shell_exec)
                try {
                    token_get_all($content, TOKEN_PARSE);
                } catch (\ParseError $pe) {
                    $checks['php_syntax'] = 'fail';
                    $errors[] = "Erro de sintaxe PHP em {$rel}: " . $pe->getMessage();
                }
            }
        }

        if (!$hasMediaQuery) {
            $checks['responsive_css'] = 'fail';
            $errors[] = 'Nenhum breakpoint responsivo (@media) encontrado nos arquivos CSS do tema.';
        }

        // 3. Smoke Render isolado (somente se estrutura, segurança e sintaxe passaram)
        if ($checks['structure'] === 'pass' && $checks['security_guard'] === 'pass' && $checks['php_syntax'] === 'pass') {
            try {
                $rendered = $this->runIsolatedSmokeRender($root);
                if (trim($rendered) === '' || !str_contains($rendered, '<html')) {
                    $checks['smoke_render'] = 'fail';
                    $errors[] = 'Smoke render retornou HTML vazio ou sem tag <html>.';
                }
            } catch (Throwable $e) {
                $checks['smoke_render'] = 'fail';
                $errors[] = 'Erro ao renderizar tema em sandbox: ' . $e->getMessage();
            }
        } else {
            $checks['smoke_render'] = 'skipped';
        }

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $valid = ($errors === []);

        return [
            'valid'       => $valid,
            'slug'        => $slug,
            'checks'      => $checks,
            'errors'      => $errors,
            'preview_url' => ($baseUrl !== '' ? $baseUrl : '') . '/admin/themes/preview?theme=' . rawurlencode($slug),
            'next_step'   => $valid
                ? 'Abra a URL de preview no navegador (Desktop e Mobile). Se aprovar, ative o tema manualmente no Cockpit (/admin/themes).'
                : 'Corrija os erros reportados e execute theme_validate_and_preview novamente.',
        ];
    }

    private function runIsolatedSmokeRender(string $themeRoot): string
    {
        $render = static function (string $root): string {
            $baseUrl = '';
            $title = 'Preview DomainThemeStudio';
            $layoutData = ['brand' => ['store_name' => 'Preview Store']];
            $homeData = [
                'products'   => [
                    ['title' => 'Produto Demo', 'slug' => 'produto-demo', 'sale_price_brl' => 99.90, 'main_image_url' => ''],
                ],
                'blog_posts' => [
                    ['title' => 'Artigo Demo', 'slug' => 'artigo-demo', 'excerpt' => 'Resumo demonstrativo.'],
                ],
            ];
            $seo = null;

            $level = ob_get_level();
            ob_start();
            try {
                include $root . '/templates/home.php';
                $content = (string)ob_get_clean();

                ob_start();
                include $root . '/layouts/main.php';
                return (string)ob_get_clean();
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
            }
        };

        return $render($themeRoot);
    }
}
