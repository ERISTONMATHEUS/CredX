<?php
declare(strict_types=1);

$envFile = __DIR__ . '/env.php';
$env = is_file($envFile) ? require $envFile : [];

if (!is_array($env)) {
    $env = [];
}

$appEnv = $env['app'] ?? [];

return [
    'name'        => $appEnv['name'] ?? 'CredX',
    'version'     => '1.0.0',
    'env'         => $appEnv['env'] ?? 'production',
    'debug'       => (bool) ($appEnv['debug'] ?? false),
    'url'         => rtrim((string) ($appEnv['url'] ?? ''), '/'),
    'timezone'    => $appEnv['timezone'] ?? 'America/Sao_Paulo',
    'force_https' => (bool) ($appEnv['force_https'] ?? false),
    'paths'       => [
        'root'     => dirname(__DIR__),
        'app'      => dirname(__DIR__) . '/app',
        'config'   => __DIR__,
        'database' => dirname(__DIR__) . '/database',
        'public'   => dirname(__DIR__) . '/public',
        'storage'  => dirname(__DIR__) . '/storage',
        'logs'     => dirname(__DIR__) . '/storage/logs',
        'contracts'=> dirname(__DIR__) . '/storage/contracts',
        'uploads'  => dirname(__DIR__) . '/public/uploads',
    ],
];
