<?php
declare(strict_types=1);

require_once __DIR__ . '/load_env.php';
$env = credx_env();
$dbEnv = $env['db'] ?? [];

return [
    'driver'   => 'mysql',
    'host'     => (string) ($dbEnv['host'] ?? '127.0.0.1'),
    'port'     => (int) ($dbEnv['port'] ?? 3306),
    'database' => (string) ($dbEnv['database'] ?? 'credx'),
    'username' => (string) ($dbEnv['username'] ?? 'root'),
    'password' => (string) ($dbEnv['password'] ?? ''),
    'charset'  => (string) ($dbEnv['charset'] ?? 'utf8mb4'),
    'options'  => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ],
];
