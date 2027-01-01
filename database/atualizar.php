<?php
declare(strict_types=1);

// Atualiza o banco de um CredX já em uso. Somente pela linha de comando: php database/atualizar.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require_once $file;
    }
});
require_once dirname(__DIR__) . '/app/Helpers/functions.php';
date_default_timezone_set('America/Sao_Paulo');

try {
    $pdo = App\Helpers\Database::getConnection();
    $done = $pdo->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $pending = array_filter(glob(__DIR__ . '/migrations/*.sql') ?: [], static fn (string $f): bool => !in_array(basename($f, '.sql'), $done, true));
    if ($pending === []) {
        exit("Banco ja estava atualizado.\n");
    }
    echo 'Backup salvo em storage/backups/' . basename(App\Services\BackupService::create()) . "\n";
    foreach ($pending as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', (string) file_get_contents($file)) ?? '';
        foreach (preg_split('/;\s*(?:\R|$)/', $sql) ?: [] as $statement) {
            if (trim($statement) !== '') {
                $pdo->exec($statement);
            }
        }
        echo 'Aplicada: ' . basename($file) . "\n";
    }
    echo "Banco atualizado.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
    exit(1);
}
