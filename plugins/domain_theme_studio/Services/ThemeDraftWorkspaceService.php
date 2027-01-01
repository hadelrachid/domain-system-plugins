<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Services;

use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeDraftWorkspaceInterface;
use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeSecurityGuardInterface;
use InvalidArgumentException;
use RuntimeException;

/**
 * Gerencia o workspace isolado de rascunhos de temas dentro de `<root>/themes/<slug>/`.
 * Nunca permite editar, sobrescrever ou ativar o tema que está em produção.
 */
final class ThemeDraftWorkspaceService implements ThemeDraftWorkspaceInterface
{
    private string $rootDir;
    private string $themesDir;
    private string $auditLogFile;

    /** @var callable|null */
    private $activeThemeResolver;

    public function __construct(
        private readonly ThemeSecurityGuardInterface $guard,
        ?string $rootDir = null,
        ?callable $activeThemeResolver = null
    ) {
        $this->rootDir = rtrim(str_replace('\\', '/', $rootDir ?? (defined('DOMAIN_SYSTEM_ROOT') ? (string)DOMAIN_SYSTEM_ROOT : dirname(__DIR__, 4))), '/');
        $this->themesDir = $this->rootDir . '/themes';
        $this->auditLogFile = $this->rootDir . '/storage/mcp_theme_audit.jsonl';
        $this->activeThemeResolver = $activeThemeResolver;
    }

    public function getActiveThemeSlug(): string
    {
        if ($this->activeThemeResolver !== null) {
            return strtolower(trim((string)($this->activeThemeResolver)()));
        }

        // 1. Consulta EnvSiteState / .env se disponível
        $envFile = $this->rootDir . '/.env';
        if (is_file($envFile)) {
            $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $line = trim($line);
                if (str_starts_with($line, 'ACTIVE_THEME=')) {
                    $val = trim(substr($line, strlen('ACTIVE_THEME=')), " \t\n\r\0\x0B\"'");
                    if ($val !== '') {
                        return strtolower($val);
                    }
                }
            }
        }

        $envVal = trim((string)(getenv('ACTIVE_THEME') ?: ''));
        return $envVal !== '' ? strtolower($envVal) : 'default';
    }

    public function listInstalledThemes(): array
    {
        $active = $this->getActiveThemeSlug();
        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $found = [];

        $scanDirs = [
            $this->themesDir,
            $this->rootDir . '/src/Plugins/flextheme/themes',
        ];

        foreach ($scanDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $themePath) {
                $slug = basename($themePath);
                if (isset($found[$slug])) {
                    continue;
                }
                $manifestPath = $themePath . '/theme.json';
                $meta = is_file($manifestPath) ? json_decode((string)@file_get_contents($manifestPath), true) : [];
                if (!is_array($meta)) {
                    $meta = [];
                }
                $isActive = (strtolower($slug) === $active);
                $isReserved = in_array(strtolower($slug), ['admin', 'default', 'system', 'core', 'cyberpunk', 'cockpit'], true);

                $found[$slug] = [
                    'slug'              => $slug,
                    'title'             => (string)($meta['title'] ?? ($meta['name'] ?? $slug)),
                    'version'           => (string)($meta['version'] ?? '1.0.0'),
                    'author'            => (string)($meta['author'] ?? 'Desconhecido'),
                    'description'       => (string)($meta['description'] ?? ''),
                    'is_active'         => $isActive,
                    'is_editable_draft' => !$isActive && !$isReserved && str_starts_with(str_replace('\\', '/', $themePath), $this->themesDir . '/'),
                    'preview_url'       => ($baseUrl !== '' ? $baseUrl : '') . '/admin/themes/preview?theme=' . rawurlencode($slug),
                ];
            }
        }

        return array_values($found);
    }

    public function createDraft(string $slug, array $metadata): array
    {
        $this->guard->assertValidSlug($slug);
        $this->assertNotActiveTheme($slug);

        $draftDir = $this->themesDir . '/' . $slug;
        foreach (['', '/assets/css', '/assets/js', '/layouts', '/partials', '/templates'] as $sub) {
            $dir = $draftDir . $sub;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                throw new RuntimeException("Não foi possível criar o diretório do tema: {$dir}");
            }
        }

        $manifest = [
            'name'        => $slug,
            'title'       => trim((string)($metadata['title'] ?? ucwords(str_replace(['_', '-'], ' ', $slug)))),
            'version'     => trim((string)($metadata['version'] ?? '1.0.0')),
            'author'      => trim((string)($metadata['author'] ?? 'DomainThemeStudio AI')),
            'description' => trim((string)($metadata['description'] ?? 'Tema responsivo criado via DomainThemeStudio (AI LEGO Builder).')),
            'studio_mode' => (string)($metadata['studio_mode'] ?? 'lego'),
            'niche'       => (string)($metadata['niche'] ?? 'general'),
            'created_at'  => date('c'),
        ];

        if (!empty($metadata['supports_store_customizer'])) {
            $manifest['settings_url'] = '/admin/store-customizer';
            $manifest['settings_plugin'] = 'store_customizer';
        }

        $json = (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->writeFile($slug, 'theme.json', $json, (string)($metadata['actor_hash'] ?? 'system'));

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        return [
            'slug'        => $slug,
            'status'      => 'draft',
            'is_active'   => false,
            'manifest'    => $manifest,
            'preview_url' => ($baseUrl !== '' ? $baseUrl : '') . '/admin/themes/preview?theme=' . rawurlencode($slug),
        ];
    }

    public function writeFile(string $slug, string $relativePath, string $content, string $actorHash = 'system'): array
    {
        $this->guard->assertValidSlug($slug);
        $this->assertNotActiveTheme($slug);
        $this->guard->validateFile($relativePath, $content);

        $draftRoot = $this->themesDir . '/' . $slug;
        if (!is_dir($draftRoot) && !@mkdir($draftRoot, 0775, true)) {
            throw new RuntimeException("Não foi possível criar o workspace do tema '{$slug}'.");
        }

        $realDraftRoot = realpath($draftRoot);
        if ($realDraftRoot === false) {
            throw new RuntimeException("Falha ao resolver caminho real do tema '{$slug}'.");
        }
        $normalizedRoot = rtrim(str_replace('\\', '/', $realDraftRoot), '/');

        // Conta limite de arquivos antes de criar novos
        $cleanRel = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        $targetPath = $normalizedRoot . '/' . $cleanRel;
        if (!is_file($targetPath)) {
            $existingCount = $this->countFilesInDirectory($normalizedRoot);
            if ($existingCount >= ThemeCodeSecurityGuard::MAX_FILES_PER_THEME) {
                throw new InvalidArgumentException(
                    'Limite máximo de ' . ThemeCodeSecurityGuard::MAX_FILES_PER_THEME . ' arquivos por tema atingido.'
                );
            }
        }

        $targetDir = dirname($targetPath);
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0775, true)) {
            throw new RuntimeException("Não foi possível criar o subdiretório '{$targetDir}'.");
        }

        // realpath() Jail: confirma que o diretório pai está estritamente dentro do tema
        $realTargetDir = realpath($targetDir);
        if ($realTargetDir === false) {
            throw new RuntimeException('Falha ao validar diretório de destino.');
        }
        $normTargetDir = rtrim(str_replace('\\', '/', $realTargetDir), '/');
        if ($normTargetDir !== $normalizedRoot && !str_starts_with($normTargetDir, $normalizedRoot . '/')) {
            throw new InvalidArgumentException('Violação de realpath() Jail: destino fora do diretório do tema.');
        }

        if (is_link($targetPath)) {
            throw new InvalidArgumentException('Symlinks não são permitidos dentro do workspace de temas.');
        }

        // Gravação atômica (.tmp + rename)
        $tmpFile = $targetPath . '.tmp.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmpFile, $content, LOCK_EX) === false) {
            throw new RuntimeException("Falha ao gravar arquivo temporário para '{$cleanRel}'.");
        }
        if (!@rename($tmpFile, $targetPath)) {
            @unlink($tmpFile);
            throw new RuntimeException("Falha ao finalizar gravação atômica de '{$cleanRel}'.");
        }

        $sha256 = hash('sha256', $content);
        $this->appendAuditLog($actorHash, $slug, $cleanRel, strlen($content), $sha256);

        return [
            'ok'     => true,
            'path'   => $cleanRel,
            'bytes'  => strlen($content),
            'sha256' => $sha256,
        ];
    }

    public function resolveDraftRoot(string $slug): ?string
    {
        $this->guard->assertValidSlug($slug);
        $candidate = $this->themesDir . '/' . $slug;
        $real = realpath($candidate);
        return ($real !== false && is_dir($real)) ? rtrim(str_replace('\\', '/', $real), '/') : null;
    }

    private function assertNotActiveTheme(string $slug): void
    {
        if (strtolower($slug) === $this->getActiveThemeSlug()) {
            throw new InvalidArgumentException(
                "Ação bloqueada: o tema '{$slug}' está ATIVO em produção. Crie ou edite um rascunho com outro slug e ative manualmente no Cockpit (/admin/themes)."
            );
        }
    }

    private function countFilesInDirectory(string $dir): int
    {
        $count = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }
        return $count;
    }

    private function appendAuditLog(string $actorHash, string $slug, string $path, int $bytes, string $sha256): void
    {
        try {
            $dir = dirname($this->auditLogFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            $entry = json_encode([
                'timestamp' => date('c'),
                'actor'     => substr($actorHash, 0, 16),
                'theme'     => $slug,
                'file'      => $path,
                'bytes'     => $bytes,
                'sha256'    => $sha256,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            @file_put_contents($this->auditLogFile, $entry . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Auditoria não bloqueia operação
        }
    }
}
