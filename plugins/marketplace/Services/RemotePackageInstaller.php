<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\marketplace\Services;

use DomainSystem\Core\Utils\Archive\ExtractorFactory;
use DomainSystem\Plugins\marketplace\Contracts\PackageInstallerInterface;
use DomainSystem\Plugins\marketplace\DTO\InstallResult;
use DomainSystem\Plugins\marketplace\DTO\MarketplaceItem;
use Throwable;

/**
 * Motor Zero-Trust de instalação e atualização remota de Plugins e Temas (SRP).
 * Aplica: Allowlist HTTPS anti-SSRF, validação estrita SHA-256, limite de tamanho,
 * extração ZipSlip-safe em staging, validação de manifesto e swap atômico com rollback.
 */
class RemotePackageInstaller implements PackageInstallerInterface
{
    public const MAX_PACKAGE_BYTES = 52428800; // 50 MB

    /** @var array<int, string> */
    private const ALLOWED_EXACT_HOSTS = [
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
        'raw.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ];

    /** @var callable|null */
    private $downloader;

    public function __construct(
        private readonly string $basePath,
        ?callable $downloader = null
    ) {
        $this->downloader = $downloader;
    }

    public function install(MarketplaceItem $item, string $targetBaseDir, string $type = 'plugin'): InstallResult
    {
        $slug = trim($item->slug);
        $pkgType = $type === 'theme' ? 'theme' : 'plugin';

        // 1. Sanitização estrita de slug (impede Path Traversal)
        if (!preg_match('/^[a-z0-9_-]{2,64}$/', $slug)) {
            return new InstallResult(false, $slug, $pkgType, '', 'Slug de pacote inválido ou inseguro.');
        }

        // 2. Bloqueio de Ring 0 (Core)
        if ($item->isCoreProtected()) {
            return new InstallResult(false, $slug, $pkgType, '', 'Componentes Ring 0 (Core) são protegidos e atualizados apenas pelo núcleo do OS.');
        }

        $normalizedTargetBase = rtrim(str_replace('\\', '/', $targetBaseDir), '/');
        $targetPath = $normalizedTargetBase . '/' . $slug;

        if ($pkgType === 'plugin' && is_file($targetPath . '/plugin.json')) {
            $localMeta = json_decode((string)@file_get_contents($targetPath . '/plugin.json'), true);
            if (is_array($localMeta) && !empty($localMeta['core'])) {
                return new InstallResult(false, $slug, $pkgType, '', 'Plugin local marcado como Core (Ring 0) não pode ser sobrescrito pela loja.');
            }
        }

        // 3. Allowlist HTTPS (anti-SSRF)
        if (!$this->isAllowedDownloadUrl($item->downloadUrl)) {
            return new InstallResult(false, $slug, $pkgType, '', 'URL de download bloqueada pela política de segurança (apenas HTTPS oficial do GitHub).');
        }

        // 4. SHA-256 obrigatório (64 caracteres hexadecimais)
        $expectedSha = strtolower(trim($item->sha256));
        if (!preg_match('/^[a-f0-9]{64}$/', $expectedSha)) {
            return new InstallResult(false, $slug, $pkgType, '', 'Checksum SHA-256 ausente ou inválido no catálogo. Instalação abortada por segurança.');
        }

        $tempRoot = rtrim(str_replace('\\', '/', $this->basePath), '/') . '/temp/marketplace';
        if (!is_dir($tempRoot)) {
            @mkdir($tempRoot, 0775, true);
        }

        $token = bin2hex(random_bytes(5));
        $tmpZip = $tempRoot . "/pkg_{$slug}_{$token}.zip";
        $stagingDir = $tempRoot . "/stage_{$slug}_{$token}";
        $backupPath = null;
        $wasUpdate = is_dir($targetPath);

        try {
            // 5. Download do pacote .zip
            if (!$this->downloadToFile($item->downloadUrl, $tmpZip)) {
                return new InstallResult(false, $slug, $pkgType, '', 'Falha ao baixar o pacote do repositório remoto.');
            }

            $fileSize = (int)@filesize($tmpZip);
            if ($fileSize <= 0 || $fileSize > self::MAX_PACKAGE_BYTES) {
                return new InstallResult(false, $slug, $pkgType, '', 'Tamanho do pacote fora dos limites permitidos (máximo 50 MB).');
            }

            // 6. Verificação criptográfica SHA-256
            $actualSha = strtolower((string)hash_file('sha256', $tmpZip));
            if (!hash_equals($expectedSha, $actualSha)) {
                return new InstallResult(false, $slug, $pkgType, '', 'Falha na verificação de integridade SHA-256! O arquivo baixado não corresponde ao catálogo oficial.');
            }

            // 7. Extração ZipSlip-safe em diretório de staging isolado
            @mkdir($stagingDir, 0775, true);
            $extractor = ExtractorFactory::create();
            $expectedManifest = $pkgType === 'theme' ? 'theme.json' : 'plugin.json';
            $extractedFolder = $extractor->extract($tmpZip, $stagingDir, $expectedManifest);

            $packageRoot = $this->resolveExtractedRoot($stagingDir, $extractedFolder, $pkgType);
            if ($packageRoot === null) {
                $expectedFile = $pkgType === 'theme' ? 'theme.json + index.php' : 'plugin.json';
                return new InstallResult(false, $slug, $pkgType, '', "Pacote inválido: manifesto obrigatório ({$expectedFile}) não encontrado.");
            }

            // 8. Swap Atômico com Backup & Rollback automático
            if (!is_dir($normalizedTargetBase)) {
                @mkdir($normalizedTargetBase, 0775, true);
            }

            if ($wasUpdate) {
                $backupPath = $normalizedTargetBase . '/.' . $slug . '_bak_' . $token;
                if (!@rename($targetPath, $backupPath)) {
                    return new InstallResult(false, $slug, $pkgType, '', 'Não foi possível preparar o backup atômico do diretório atual.');
                }
            }

            if (!$this->moveDirectory($packageRoot, $targetPath)) {
                // Rollback imediato
                if ($backupPath !== null && is_dir($backupPath) && !is_dir($targetPath)) {
                    @rename($backupPath, $targetPath);
                }
                return new InstallResult(false, $slug, $pkgType, '', 'Falha ao mover os arquivos para o destino. O estado anterior foi restaurado.');
            }

            // Remove backup após swap confirmado
            if ($backupPath !== null && is_dir($backupPath)) {
                $this->removeDirectory($backupPath);
            }

            $actionLabel = $wasUpdate ? 'atualizado' : 'instalado';
            return new InstallResult(
                success: true,
                slug: $slug,
                type: $pkgType,
                installedVersion: $item->version,
                message: ucfirst($pkgType) . " '{$slug}' (v{$item->version}) {$actionLabel} com sucesso e integridade SHA-256 verificada!",
                wasUpdate: $wasUpdate
            );
        } catch (Throwable $e) {
            // Rollback defensivo em caso de exceção inesperada
            if ($backupPath !== null && is_dir($backupPath) && !is_dir($targetPath)) {
                @rename($backupPath, $targetPath);
            }
            return new InstallResult(false, $slug, $pkgType, '', 'Erro durante a instalação: ' . $e->getMessage());
        } finally {
            if (is_file($tmpZip)) {
                @unlink($tmpZip);
            }
            if (is_dir($stagingDir)) {
                $this->removeDirectory($stagingDir);
            }
        }
    }

    /**
     * Valida estritamente se a URL pertence à allowlist HTTPS do GitHub (anti-SSRF).
     */
    public function isAllowedDownloadUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || preg_match('/[\r\n\0]/', $trimmed)) {
            return false;
        }

        $scheme = strtolower((string)parse_url($trimmed, PHP_URL_SCHEME));
        $host = strtolower((string)parse_url($trimmed, PHP_URL_HOST));

        if ($scheme !== 'https' || $host === '') {
            return false;
        }

        if (in_array($host, self::ALLOWED_EXACT_HOSTS, true)) {
            return true;
        }

        return str_ends_with($host, '.githubusercontent.com');
    }

    private function resolveExtractedRoot(string $stagingDir, string $extractedFolder, string $pkgType): ?string
    {
        $candidates = [];
        if ($extractedFolder !== '' && $extractedFolder !== '.') {
            $candidates[] = $stagingDir . '/' . trim($extractedFolder, '/\\');
        }
        $candidates[] = $stagingDir;

        foreach ($candidates as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            if ($pkgType === 'theme') {
                if (is_file($dir . '/theme.json') && is_file($dir . '/index.php')) {
                    $meta = json_decode((string)@file_get_contents($dir . '/theme.json'), true);
                    if (is_array($meta)) {
                        return $dir;
                    }
                }
            } else {
                if (is_file($dir . '/plugin.json')) {
                    $meta = json_decode((string)@file_get_contents($dir . '/plugin.json'), true);
                    if (is_array($meta) && !empty($meta['version'])) {
                        return $dir;
                    }
                }
            }
        }

        return null;
    }

    private function downloadToFile(string $url, string $destPath): bool
    {
        if ($this->downloader !== null) {
            return (bool)($this->downloader)($url, $destPath);
        }

        if (function_exists('curl_init')) {
            $fp = @fopen($destPath, 'wb');
            if ($fp === false) {
                return false;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE           => $fp,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => 60,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_USERAGENT      => 'DomainSystem-Marketplace-Installer/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $ok = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            fclose($fp);

            return $ok === true && $httpCode === 200 && is_file($destPath) && filesize($destPath) > 0;
        }

        $ctx = stream_context_create([
            'http' => [
                'method'     => 'GET',
                'timeout'    => 60,
                'user_agent' => 'DomainSystem-Marketplace-Installer/1.0',
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $bytes = @file_get_contents($url, false, $ctx);
        if (!is_string($bytes) || $bytes === '') {
            return false;
        }

        return @file_put_contents($destPath, $bytes, LOCK_EX) !== false;
    }

    private function moveDirectory(string $source, string $target): bool
    {
        if (@rename($source, $target)) {
            return true;
        }

        // Fallback cross-device: cópia recursiva
        if (!$this->copyDirectory($source, $target)) {
            $this->removeDirectory($target);
            return false;
        }

        return true;
    }

    private function copyDirectory(string $source, string $target): bool
    {
        if (!is_dir($target) && !@mkdir($target, 0775, true)) {
            return false;
        }

        foreach (scandir($source) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $src = $source . '/' . $entry;
            $dst = $target . '/' . $entry;
            if (is_dir($src) && !is_link($src)) {
                if (!$this->copyDirectory($src, $dst)) {
                    return false;
                }
            } elseif (is_file($src)) {
                if (!@copy($src, $dst)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
