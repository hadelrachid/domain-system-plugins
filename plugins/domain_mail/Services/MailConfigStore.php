<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_mail\Services;

use DomainSystem\Plugins\domain_mail\Contracts\MailConfigStoreInterface;

/**
 * Persistência atômica e criptografada (AES-256-GCM) das credenciais SMTP em `config/plugins/domain_mail.json`.
 */
final class MailConfigStore implements MailConfigStoreInterface
{
    private string $configPath;

    public function __construct(?string $configPath = null)
    {
        if ($configPath !== null && trim($configPath) !== '') {
            $this->configPath = $configPath;
        } else {
            $root = defined('DOMAIN_SYSTEM_ROOT') ? rtrim((string)DOMAIN_SYSTEM_ROOT, '/\\') : dirname(__DIR__, 4);
            $this->configPath = $root . '/config/plugins/domain_mail.json';
        }
    }

    public function loadForView(): array
    {
        $raw = $this->readRaw();
        $passRaw = trim((string)($raw['smtp_pass'] ?? ''));

        return [
            'enabled'           => ($raw['enabled'] ?? true) !== false,
            'provider'          => (string)($raw['provider'] ?? 'hostinger'),
            'smtp_host'         => (string)($raw['smtp_host'] ?? ''),
            'smtp_port'         => (int)($raw['smtp_port'] ?? 465),
            'smtp_encryption'   => (string)($raw['smtp_encryption'] ?? 'ssl'),
            'smtp_user'         => (string)($raw['smtp_user'] ?? ''),
            'has_password'      => $passRaw !== '',
            'mail_from_name'    => (string)($raw['mail_from_name'] ?? 'RachidD Store'),
            'mail_from_address' => (string)($raw['mail_from_address'] ?? ''),
            'updated_at'        => is_string($raw['updated_at'] ?? null) ? $raw['updated_at'] : null,
        ];
    }

    public function save(array $input): array
    {
        $existing = $this->readRaw();

        $enabled = !isset($input['enabled']) || in_array(strtolower(trim((string)$input['enabled'])), ['1', 'true', 'on', 'yes'], true);
        $provider = preg_replace('/[^a-z0-9_\-]/', '', strtolower(trim((string)($input['provider'] ?? 'hostinger')))) ?: 'hostinger';
        $host = trim((string)($input['smtp_host'] ?? ''));
        $port = (int)($input['smtp_port'] ?? 465);
        if ($port < 1 || $port > 65535) {
            $port = 465;
        }
        $encryption = strtolower(trim((string)($input['smtp_encryption'] ?? ($port === 465 ? 'ssl' : 'tls'))));
        if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            $encryption = $port === 465 ? 'ssl' : 'tls';
        }
        $user = trim((string)($input['smtp_user'] ?? ''));
        $newPass = trim((string)($input['smtp_pass'] ?? ''));
        $storedPass = $newPass !== ''
            ? $this->encryptSecret($newPass)
            : (string)($existing['smtp_pass'] ?? '');

        $fromName = trim((string)($input['mail_from_name'] ?? ''));
        if ($fromName === '') {
            $fromName = 'RachidD Store';
        }
        $fromAddress = trim((string)($input['mail_from_address'] ?? ''));
        if ($fromAddress === '') {
            $fromAddress = $user;
        }

        $data = [
            'enabled'           => $enabled,
            'provider'          => $provider,
            'smtp_host'         => $host,
            'smtp_port'         => $port,
            'smtp_encryption'   => $encryption,
            'smtp_user'         => $user,
            'smtp_pass'         => $storedPass,
            'mail_from_name'    => $fromName,
            'mail_from_address' => $fromAddress,
            'updated_at'        => gmdate('c'),
        ];

        $dir = dirname($this->configPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (is_string($encoded)) {
            $tmp = $this->configPath . '.tmp.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $encoded, LOCK_EX) !== false) {
                @chmod($tmp, 0600);
                if (!@rename($tmp, $this->configPath)) {
                    @unlink($tmp);
                    @file_put_contents($this->configPath, $encoded, LOCK_EX);
                }
                @chmod($this->configPath, 0600);
            }
        }

        return $this->loadForView();
    }

    public function isConfigured(): bool
    {
        $raw = $this->readRaw();
        return (($raw['enabled'] ?? true) !== false)
            && trim((string)($raw['smtp_host'] ?? '')) !== ''
            && trim((string)($raw['smtp_user'] ?? '')) !== ''
            && trim((string)($raw['smtp_pass'] ?? '')) !== '';
    }

    public function encryptSecret(string $plain): string
    {
        $trimmed = trim($plain);
        if ($trimmed === '') {
            return '';
        }
        if (str_starts_with($trimmed, 'enc:v1:')) {
            return $trimmed;
        }
        if (!function_exists('openssl_encrypt')) {
            return $trimmed;
        }
        $appKey = (string)(getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? 'domain-system-fallback-mail-key'));
        $key = hash('sha256', $appKey, true);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = @openssl_encrypt($trimmed, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        if (!is_string($cipher) || strlen($tag) !== 16) {
            return $trimmed;
        }
        return 'enc:v1:' . base64_encode($iv . $tag . $cipher);
    }

    /**
     * @return array<string, mixed>
     */
    private function readRaw(): array
    {
        if (!is_file($this->configPath)) {
            return [];
        }
        $decoded = @json_decode((string)@file_get_contents($this->configPath), true);
        return is_array($decoded) ? $decoded : [];
    }
}
