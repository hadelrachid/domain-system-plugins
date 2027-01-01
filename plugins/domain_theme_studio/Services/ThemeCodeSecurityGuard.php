<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_theme_studio\Services;

use DomainSystem\Plugins\domain_theme_studio\Contracts\ThemeSecurityGuardInterface;
use InvalidArgumentException;

/**
 * Guarda de Segurança Anti-RCE e Anti-XSS para temas gerados por IA (Zero-Trust).
 * - Allowlist estrita de extensões e limite de 512 KB/arquivo.
 * - PHP Token Guard via token_get_all() bloqueando execução de comandos, eval, escrita em disco,
 *   rede, PDO/mysqli direto, Reflection, backticks e superglobais sensíveis.
 * - Validação estrutural de JSON e sanitização DOMDocument (LIBXML_NONET) de SVG.
 */
final class ThemeCodeSecurityGuard implements ThemeSecurityGuardInterface
{
    public const MAX_FILE_BYTES = 524288; // 512 KB
    public const MAX_FILES_PER_THEME = 40;

    /** @var list<string> */
    private const RESERVED_SLUGS = ['admin', 'default', 'system', 'core', 'cyberpunk', 'cockpit'];

    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['php', 'css', 'js', 'json', 'svg', 'png', 'jpg', 'jpeg', 'webp'];

    /** @var array<string, true> */
    private const FORBIDDEN_PHP_FUNCTIONS = [
        'exec' => true, 'shell_exec' => true, 'system' => true, 'passthru' => true,
        'proc_open' => true, 'popen' => true, 'pcntl_exec' => true, 'pcntl_fork' => true,
        'eval' => true, 'assert' => true, 'create_function' => true, 'unserialize' => true,
        'call_user_func' => true, 'call_user_func_array' => true, 'register_shutdown_function' => true,
        'file_put_contents' => true, 'fwrite' => true, 'fputs' => true, 'fopen' => true,
        'unlink' => true, 'rmdir' => true, 'mkdir' => true, 'rename' => true, 'copy' => true,
        'chmod' => true, 'chown' => true, 'chgrp' => true, 'symlink' => true, 'link' => true,
        'move_uploaded_file' => true, 'tempnam' => true, 'tmpfile' => true,
        'curl_init' => true, 'curl_exec' => true, 'curl_multi_exec' => true,
        'fsockopen' => true, 'pfsockopen' => true, 'stream_socket_client' => true, 'stream_socket_server' => true,
        'mail' => true, 'putenv' => true, 'getenv' => true, 'ini_set' => true, 'ini_alter' => true,
        'dl' => true, 'phpinfo' => true, 'posix_kill' => true, 'posix_mkfifo' => true,
        'file_get_contents' => true, 'readfile' => true, 'scandir' => true, 'glob' => true,
        'opendir' => true, 'readdir' => true, 'highlight_file' => true, 'show_source' => true,
    ];

    /** @var array<string, true> */
    private const FORBIDDEN_PHP_CLASSES = [
        'pdo' => true, 'mysqli' => true, 'sqlite3' => true,
        'reflectionclass' => true, 'reflectionfunction' => true, 'reflectionmethod' => true,
        'splfileobject' => true, 'directoryiterator' => true, 'recursivedirectoryiterator' => true,
        'ziparchive' => true, 'phardata' => true, 'phar' => true, 'simplexmliterator' => true,
    ];

    /** @var array<string, true> */
    private const FORBIDDEN_SUPERGLOBALS = [
        '$_GET' => true, '$_POST' => true, '$_REQUEST' => true,
        '$_FILES' => true, '$_ENV' => true, '$_COOKIE' => true,
        '$_SESSION' => true, '$GLOBALS' => true,
    ];

    public function assertValidSlug(string $slug): void
    {
        $clean = trim($slug);
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{2,47}$/', $clean)) {
            throw new InvalidArgumentException(
                "Slug de tema inválido ('{$slug}'). Use 3 a 48 caracteres minúsculos (a-z, 0-9, _ ou -)."
            );
        }
        if (in_array(strtolower($clean), self::RESERVED_SLUGS, true)) {
            throw new InvalidArgumentException("O slug '{$clean}' é reservado pelo núcleo do DomainSystem OS.");
        }
    }

    public function validateFile(string $relativePath, string $content): void
    {
        $normalized = str_replace('\\', '/', trim($relativePath));
        $normalized = ltrim($normalized, '/');

        if ($normalized === '' || str_contains($normalized, '..') || str_contains($normalized, "\0")) {
            throw new InvalidArgumentException('Caminho relativo inválido ou tentativa de Path Traversal bloqueada.');
        }

        if (!preg_match('#^[a-zA-Z0-9._/-]{1,180}$#', $normalized)) {
            throw new InvalidArgumentException("Caminho contém caracteres não permitidos: '{$normalized}'.");
        }

        // Bloqueia arquivos ocultos (.htaccess, .env, .user.ini)
        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '' || str_starts_with($segment, '.')) {
                throw new InvalidArgumentException("Arquivos ou diretórios ocultos são bloqueados: '{$normalized}'.");
            }
        }

        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            throw new InvalidArgumentException(
                "Extensão '.{$ext}' não permitida. Permitidas: " . implode(', ', self::ALLOWED_EXTENSIONS) . '.'
            );
        }

        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('Arquivo excede o limite máximo de 512 KB.');
        }

        if ($ext === 'php') {
            $this->inspectPhpTokens($content);
        } elseif ($ext === 'json') {
            $decoded = json_decode($content, true);
            if (!is_array($decoded)) {
                throw new InvalidArgumentException('JSON inválido: ' . json_last_error_msg());
            }
        } elseif ($ext === 'svg') {
            $this->inspectSvg($content);
        }
    }

    public function sanitizeCustomHtml(string $html): string
    {
        // Remove qualquer tag PHP, <script>, <iframe>, <object>, <embed>, <form>
        $clean = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/i', '', $html) ?? '';
        $clean = preg_replace('#<(script|iframe|object|embed|applet|meta|link|base)\b[^>]*>[\s\S]*?</\1>#i', '', $clean) ?? '';
        $clean = preg_replace('#<(script|iframe|object|embed|applet|meta|link|base)\b[^>]*/?>#i', '', $clean) ?? '';
        // Remove atributos on* (onclick, onerror, onload...) e URLs javascript:
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? '';
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $clean) ?? '';
        return trim($clean);
    }

    private function inspectPhpTokens(string $code): void
    {
        if (str_contains($code, '`')) {
            // Checa token real de execução backtick abaixo (evita falso positivo em strings CSS/JS dentro de HTML)
        }

        $tokens = @token_get_all($code);
        if (!is_array($tokens)) {
            throw new InvalidArgumentException('Falha ao tokenizar código PHP.');
        }

        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];

            if (is_string($tok)) {
                if ($tok === '`') {
                    throw new InvalidArgumentException('Bloqueado pelo PHP Token Guard: operador backtick (`...`) proibido.');
                }
                continue;
            }

            $id = (int)$tok[0];
            $text = (string)$tok[1];
            $lower = strtolower($text);

            // Bloqueia eval()
            if ($id === T_EVAL) {
                throw new InvalidArgumentException('Bloqueado pelo PHP Token Guard: eval() é estritamente proibido.');
            }

            // Bloqueia superglobais perigosas
            if ($id === T_VARIABLE && isset(self::FORBIDDEN_SUPERGLOBALS[$text])) {
                throw new InvalidArgumentException("Bloqueado pelo PHP Token Guard: acesso direto à superglobal {$text} é proibido em temas.");
            }

            // Bloqueia chamadas de função proibidas ou funções variáveis ($fn())
            if ($id === T_STRING || $id === T_NAME_FULLY_QUALIFIED || $id === T_NAME_QUALIFIED) {
                $baseName = ltrim($lower, '\\');
                if (str_contains($baseName, '\\')) {
                    $parts = explode('\\', $baseName);
                    $shortName = end($parts) ?: $baseName;
                } else {
                    $shortName = $baseName;
                }

                if (isset(self::FORBIDDEN_PHP_CLASSES[$shortName])) {
                    throw new InvalidArgumentException("Bloqueado pelo PHP Token Guard: uso direto da classe '{$text}' é proibido em temas (use os dados injetados via contratos).");
                }

                if (isset(self::FORBIDDEN_PHP_FUNCTIONS[$shortName])) {
                    // Verifica se é seguido de '(' (chamada de função)
                    $next = $this->nextSignificantToken($tokens, $i + 1);
                    if ($next === '(') {
                        throw new InvalidArgumentException("Bloqueado pelo PHP Token Guard: função '{$text}()' é proibida em temas.");
                    }
                }
            }

            // Bloqueia chamada dinâmica por variável ($func(...))
            if ($id === T_VARIABLE) {
                $next = $this->nextSignificantToken($tokens, $i + 1);
                if ($next === '(') {
                    throw new InvalidArgumentException("Bloqueado pelo PHP Token Guard: chamada dinâmica de função '{$text}()' é proibida.");
                }
            }
        }
    }

    /**
     * @param array<int, mixed> $tokens
     */
    private function nextSignificantToken(array $tokens, int $start): mixed
    {
        $count = count($tokens);
        for ($j = $start; $j < $count; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $t;
        }
        return null;
    }

    private function inspectSvg(string $svg): void
    {
        if (preg_match('/<\s*script\b/i', $svg) || preg_match('/\bon[a-z]+\s*=/i', $svg) || preg_match('/javascript\s*:/i', $svg)) {
            throw new InvalidArgumentException('Bloqueado pelo SVG Sanitizer: scripts ou event handlers inline detectados.');
        }

        if (class_exists(\DOMDocument::class)) {
            $prev = libxml_use_internal_errors(true);
            $dom = new \DOMDocument();
            $loaded = $dom->loadXML($svg, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            if (!$loaded || strtolower((string)$dom->documentElement?->localName) !== 'svg') {
                throw new InvalidArgumentException('SVG inválido: elemento raiz <svg> ausente ou XML malformado.');
            }
        }
    }
}
