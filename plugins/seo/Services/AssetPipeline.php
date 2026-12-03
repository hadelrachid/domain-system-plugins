<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\seo\Services;

use DomainSystem\Plugins\seo\Contracts\AssetMinifierInterface;
use RuntimeException;

class AssetPipeline
{
    private AssetMinifierInterface $minifier;
    private string $cacheDir;
    private string $publicUrlPath;
    /** @var list<string> */
    private array $allowedRoots;

    /** @var list<string> */
    private array $cssFiles = [];
    /** @var list<string> */
    private array $jsFiles = [];

    /**
     * @param list<string>|null $allowedRoots Diretórios autorizados para enfileiramento de assets.
     */
    public function __construct(
        AssetMinifierInterface $minifier,
        string $cacheDir,
        string $publicUrlPath,
        ?array $allowedRoots = null
    ) {
        $this->minifier = $minifier;
        $this->cacheDir = rtrim(str_replace('\\', '/', $cacheDir), '/');
        $this->publicUrlPath = rtrim(str_replace('\\', '/', $publicUrlPath), '/');

        if ($allowedRoots !== null) {
            $this->allowedRoots = $allowedRoots;
        } else {
            $projectRoot = dirname(__DIR__, 4);
            $this->allowedRoots = [
                $projectRoot . '/public',
                $projectRoot . '/themes',
                $projectRoot . '/src/Plugins',
                sys_get_temp_dir(),
            ];
        }

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0755, true);
        }
    }

    public function enqueueCss(string $absolutePath): void
    {
        $resolved = $this->resolveAllowedAsset($absolutePath, 'css');
        if ($resolved !== null && !in_array($resolved, $this->cssFiles, true)) {
            $this->cssFiles[] = $resolved;
        }
    }

    public function enqueueJs(string $absolutePath): void
    {
        $resolved = $this->resolveAllowedAsset($absolutePath, 'js');
        if ($resolved !== null && !in_array($resolved, $this->jsFiles, true)) {
            $this->jsFiles[] = $resolved;
        }
    }

    public function reset(): void
    {
        $this->cssFiles = [];
        $this->jsFiles = [];
    }

    public function renderCssTags(): string
    {
        if (empty($this->cssFiles)) {
            return '';
        }

        $hash = $this->generateHash($this->cssFiles);
        $filename = "style_min_{$hash}.css";
        $cacheFile = $this->cacheDir . '/' . $filename;

        if (!is_file($cacheFile)) {
            $combined = '';
            foreach ($this->cssFiles as $file) {
                $raw = @file_get_contents($file);
                if ($raw === false) {
                    continue;
                }
                $webDir = $this->resolveWebDirForAsset($file);
                if ($webDir !== null) {
                    $raw = $this->rebaseCssUrls($raw, $webDir);
                }
                $combined .= $raw . "\n";
            }
            $minified = $this->minifier->minifyCss($combined);
            $this->writeAtomically($cacheFile, $minified);
            $this->pruneOldBundles('style_min_*.css', 8);
        }

        return "<link rel=\"stylesheet\" href=\"{$this->publicUrlPath}/{$filename}\">\n";
    }

    public function renderJsTags(): string
    {
        if (empty($this->jsFiles)) {
            return '';
        }

        $hash = $this->generateHash($this->jsFiles);
        $filename = "script_min_{$hash}.js";
        $cacheFile = $this->cacheDir . '/' . $filename;

        if (!is_file($cacheFile)) {
            $chunks = [];
            foreach ($this->jsFiles as $file) {
                $raw = @file_get_contents($file);
                if ($raw === false) {
                    continue;
                }
                $chunks[] = $raw;
            }
            $combined = implode(";\n", $chunks);
            $minified = $this->minifier->minifyJs($combined);
            $this->writeAtomically($cacheFile, $minified);
            $this->pruneOldBundles('script_min_*.js', 8);
        }

        return "<script src=\"{$this->publicUrlPath}/{$filename}\" defer></script>\n";
    }

    /** @return list<string> */
    public function getCssFiles(): array
    {
        return $this->cssFiles;
    }

    /** @return list<string> */
    public function getJsFiles(): array
    {
        return $this->jsFiles;
    }

    /**
     * Valida que o arquivo existe, é regular, possui extensão permitida (.css/.js)
     * e reside estritamente dentro de uma das raízes autorizadas (proteção contra path traversal / exposição de segredos).
     */
    private function resolveAllowedAsset(string $path, string $expectedExt): ?string
    {
        $realPath = realpath($path);
        if ($realPath === false || !is_file($realPath)) {
            return null;
        }

        $ext = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
        if ($ext !== $expectedExt) {
            return null;
        }

        $normalizedReal = str_replace('\\', '/', $realPath);
        $isWindows = DIRECTORY_SEPARATOR === '\\';

        foreach ($this->allowedRoots as $root) {
            $realRoot = realpath($root);
            if ($realRoot === false) {
                continue;
            }
            $prefix = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
            $matched = $isWindows
                ? str_starts_with(strtolower($normalizedReal), strtolower($prefix))
                : str_starts_with($normalizedReal, $prefix);

            if ($matched) {
                return $normalizedReal;
            }
        }

        return null;
    }

    /**
     * Gravação atômica via arquivo temporário + LOCK_EX + rename (evita servir bundles corrompidos sob concorrência).
     */
    private function writeAtomically(string $target, string $content): void
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar o diretório de cache de assets.');
        }

        $tmp = $target . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
            throw new RuntimeException('Falha ao gravar o bundle temporário de assets.');
        }

        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            // Fallback seguro caso outro processo tenha publicado o mesmo hash simultaneamente
            if (!is_file($target)) {
                throw new RuntimeException('Falha ao publicar o bundle de assets.');
            }
        }
    }

    /**
     * Reescreve url(...) relativos em CSS para caminhos absolutos a partir da raiz pública antes de concatenar.
     */
    private function rebaseCssUrls(string $css, string $sourceWebDir): string
    {
        $baseDir = rtrim($sourceWebDir, '/');
        return preg_replace_callback(
            '~url\(\s*([\'"]?)([^\'")]+)\1\s*\)~i',
            static function (array $m) use ($baseDir): string {
                $u = trim($m[2]);
                if ($u === '' || preg_match('~^(?:[a-z][a-z0-9+.-]*:|//|/|#|data:)~i', $u)) {
                    return $m[0];
                }
                return 'url(' . $m[1] . $baseDir . '/' . $u . $m[1] . ')';
            },
            $css
        ) ?? $css;
    }

    private function resolveWebDirForAsset(string $normalizedAssetPath): ?string
    {
        $publicRoot = realpath(dirname(__DIR__, 4) . '/public');
        if ($publicRoot === false) {
            return null;
        }
        $prefix = rtrim(str_replace('\\', '/', $publicRoot), '/') . '/';
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $matched = $isWindows
            ? str_starts_with(strtolower($normalizedAssetPath), strtolower($prefix))
            : str_starts_with($normalizedAssetPath, $prefix);

        if (!$matched) {
            return null;
        }

        $rel = substr($normalizedAssetPath, strlen($prefix));
        $dir = str_replace('\\', '/', dirname($rel));
        if ($dir === '.' || $dir === '') {
            return '';
        }

        return '/' . trim($dir, '/');
    }

    /**
     * Mantém apenas os N bundles mais recentes por padrão, evitando acúmulo infinito no disco.
     */
    private function pruneOldBundles(string $pattern, int $keep = 8): void
    {
        $files = glob($this->cacheDir . '/' . $pattern) ?: [];
        if (count($files) <= $keep) {
            return;
        }

        usort($files, static fn (string $a, string $b): int => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));
        foreach (array_slice($files, $keep) as $old) {
            @unlink($old);
        }
    }

    /** @param list<string> $files */
    private function generateHash(array $files): string
    {
        $data = '';
        foreach ($files as $file) {
            $data .= $file . (is_file($file) ? (string)(@filemtime($file) ?: 0) : '0');
        }
        return substr(md5($data), 0, 10);
    }
}
