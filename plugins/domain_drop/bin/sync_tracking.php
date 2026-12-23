#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Wrapper compatível para o ponto de entrada único oficial `bin/sync_tracking.php`.
 *
 * Mantém um único bootstrap e um único lock global (`storage/locks/domain_drop_tracking_sync.lock`)
 * para evitar execução simultânea duplicada na Hostinger.
 */
// Exemplo recomendado no Cron da Hostinger (a cada 6 horas):
//   0 */6 * * * /usr/bin/php /home/USER/public_html/bin/sync_tracking.php --limit=50 >> /home/USER/logs/domain_drop_tracking.log 2>&1

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI only.\n";
    exit(1);
}

$canonicalScript = dirname(__DIR__, 4) . '/bin/sync_tracking.php';
if (!is_file($canonicalScript)) {
    fwrite(STDERR, "Script canônico não encontrado em {$canonicalScript}\n");
    exit(1);
}

require $canonicalScript;
