<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\analytics\Controllers;

use DomainSystem\Core\Contracts\DatabaseConnectionInterface;
use DomainSystem\Core\Http\Request;
use DomainSystem\Core\Http\Response;
use PDO;

class TrackerController
{
    private PDO $db;
    private bool $schemaEnsured = false;

    public function __construct(DatabaseConnectionInterface|PDO $connection)
    {
        $this->db = $connection instanceof DatabaseConnectionInterface
            ? $connection->getPdo()
            : $connection;
    }

    public function track(Request $request)
    {
        $json = $request->json();
        $type = trim((string)($json['type'] ?? $request->input('type', 'pageview')));
        $source = trim((string)($json['source'] ?? $request->input('source', '/')));

        if (!in_array($type, ['pageview', 'click'], true)) {
            $type = 'pageview';
        }
        $source = mb_substr($source !== '' ? $source : '/', 0, 100);

        $ip = trim((string)($request->server['REMOTE_ADDR'] ?? '0.0.0.0'));
        $ua = trim((string)($request->server['HTTP_USER_AGENT'] ?? ($request->header('User-Agent') ?? '')));

        if (self::isBot($ua, $ip)) {
            return Response::json(['status' => 'ignored_bot']);
        }

        $hash = hash('sha256', $ip . '|' . $ua . '|' . date('Y-m-d'));
        $now = date('Y-m-d H:i:s');

        try {
            $this->ensureSchema();
            $stmt = $this->db->prepare(
                'INSERT INTO analytics_events (event_type, event_source, session_hash, created_at) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$type, $source, $hash, $now]);

            return Response::json(['status' => 'ok']);
        } catch (\Throwable $e) {
            return Response::json(['error' => $e->getMessage()], 500);
        }
    }

    public static function isBot(string $userAgent, string $ip): bool
    {
        $ua = strtolower($userAgent);
        if ($ua === '') {
            return true;
        }
        foreach (['bot', 'crawler', 'spider', 'slurp', 'headless', 'curl/', 'wget/', 'python-requests', 'bytespider', 'gptbot', 'claudebot'] as $sig) {
            if (str_contains($ua, $sig)) {
                return true;
            }
        }
        if (str_starts_with(strtolower($ip), '2001:4860:')) {
            return true;
        }
        return false;
    }

    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }
        $driver = (string)$this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS analytics_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    event_type VARCHAR(50) NOT NULL,
                    event_source VARCHAR(100) NOT NULL,
                    session_hash VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL
                )'
            );
        } else {
            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS analytics_events (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    event_type VARCHAR(50) NOT NULL,
                    event_source VARCHAR(100) NOT NULL,
                    session_hash VARCHAR(64) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_analytics_type_date (event_type, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        }
        $this->schemaEnsured = true;
    }
}
