<?php
declare(strict_types=1);

// Backup diário. Executar somente pelo agendador (Cron Jobs) da hospedagem.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
define('CREDX_ROOT', dirname(__DIR__));
require CREDX_ROOT . '/app/Helpers/functions.php';
require CREDX_ROOT . '/app/Helpers/Database.php';
require CREDX_ROOT . '/app/Services/BackupService.php';
date_default_timezone_set((string) app_config('timezone', 'America/Sao_Paulo'));

try {
    echo 'Backup concluído: ' . basename(\App\Services\BackupService::create()) . PHP_EOL;
} catch (\Throwable $e) {
    app_log('error', 'Falha no backup: ' . $e->getMessage());
    fwrite(STDERR, 'Falha no backup: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
