<?php
declare(strict_types=1);

$envFile = __DIR__ . '/env.php';
$env = is_file($envFile) ? require $envFile : [];
$dbEnv = $env['db'] ?? [];

return [
    'driver'   => 'mysql',
    'host'     => (string) ($dbEnv['host'] ?? '127.0.0.1'),
    'port'     => (int) ($dbEnv['port'] ?? 3306),
    'database' => (string) ($dbEnv['database'] ?? 'xplus'),
    'username' => (string) ($dbEnv['username'] ?? 'root'),
    'password' => (string) ($dbEnv['password'] ?? ''),
    'charset'  => (string) ($dbEnv['charset'] ?? 'utf8mb4'),
    'options'  => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ],
];
