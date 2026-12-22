#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Cron CLI (a cada 2 horas): Varredura de rastreio de pedidos despachados no AliExpress
 * e disparo automático de e-mails de rastreamento para os clientes.
 *
 * Exemplo no Cron da Hostinger:
 *   0 * /2 * * * /usr/bin/php /home/USER/public_html/src/Plugins/domain_drop/bin/sync_tracking.php >> /home/USER/logs/domain_drop_tracking.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI only.\n";
    exit(1);
}

$rootDir = dirname(__DIR__, 4);
$lockDir = $rootDir . '/storage/locks';
if (!is_dir($lockDir)) {
    @mkdir($lockDir, 0775, true);
}
$lockPath = $lockDir . '/domain_drop_sync_tracking.lock';
$lockFp = @fopen($lockPath, 'c+');
if ($lockFp === false || !@flock($lockFp, LOCK_EX | LOCK_NB)) {
    echo '[' . date('Y-m-d H:i:s') . "] Outro processo sync_tracking já está em execução. Encerrando.\n";
    exit(0);
}

try {
    if (!defined('DOMAIN_SYSTEM_ROOT')) {
        define('DOMAIN_SYSTEM_ROOT', $rootDir);
    }

    $bootstrap = $rootDir . '/src/Core/bootstrap.php';
    if (!is_file($bootstrap)) {
        fwrite(STDERR, "Bootstrap não encontrado em {$bootstrap}\n");
        exit(1);
    }
    $app = require $bootstrap;
    $container = is_object($app) && method_exists($app, 'getContainer') ? $app->getContainer() : null;
    if ($container === null || !$container->has(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class)) {
        fwrite(STDERR, "TrackingContainerInterface não registrado no container.\n");
        exit(1);
    }

    /** @var \DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface $trackingContainer */
    $trackingContainer = $container->get(\DomainSystem\Plugins\domain_drop\Contracts\TrackingContainerInterface::class);
    $res = $trackingContainer->syncPendingShipments(50);

    echo '[' . date('Y-m-d H:i:s') . '] Sync Rastreio (2h): '
        . json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ERRO sync_tracking: ' . $e->getMessage() . "\n");
    exit(1);
} finally {
    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
}
