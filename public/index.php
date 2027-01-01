<?php
declare(strict_types=1);

/**
 * CredX ERP Financeiro — Front Controller (public/index.php)
 */

define('CREDX_ROOT', dirname(__DIR__));

// Autoloader PSR-4 leve (sem necessidade de Composer no servidor compartilhado)
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = CREDX_ROOT . '/app/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once CREDX_ROOT . '/app/Helpers/functions.php';

require_once CREDX_ROOT . '/config/load_env.php';
if (credx_env_file() === null) {
    http_response_code(503);
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalação Pendente — CredX</title></head><body style="font-family:sans-serif;background:#F8FAFC;color:#1E293B;padding:2rem;"><div style="max-width:560px;margin:2rem auto;background:#fff;border:1px solid #E2E8F0;border-radius:14px;padding:1.75rem;"><h1 style="margin-top:0;color:#1E3A8A;font-size:1.3rem;">CredX — Configuração do Banco Pendente</h1><p>O arquivo <code>config/env.php</code> ainda não foi criado.</p><ol style="line-height:1.7;"><li>Copie <code>config/env.example.php</code> para <code>config/env.php</code>.</li><li>Preencha <strong>host</strong>, <strong>database</strong>, <strong>username</strong> e <strong>password</strong> do MySQL da hospedagem.</li><li>Importe <code>database/install.sql</code> no phpMyAdmin.</li><li>Recarregue esta página para acessar o assistente <code>/setup</code>.</li></ol></div></body></html>';
    exit;
}

date_default_timezone_set((string) app_config('timezone', 'America/Sao_Paulo'));

if (app_config('debug', false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_STRICT);
}

// Força HTTPS em produção (ignora localhost / 127.0.0.1)
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$isLocal = str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (app_config('force_https', true) && !$isLocal && !$isHttps && $host !== '') {
    $target = 'https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/');
    header('Location: ' . $target, true, 301);
    exit;
}

\App\Middleware\SecurityHeadersMiddleware::apply();
\App\Services\AuthService::startSession();

set_exception_handler(static function (\Throwable $e): void {
    app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
    http_response_code(500);
    if (app_config('debug', false)) {
        echo '<pre style="font-family:monospace;padding:20px;background:#fef2f2;color:#991b1b;">' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
        return;
    }
    $view = CREDX_ROOT . '/app/Views/errors/500.php';
    if (is_file($view)) {
        require $view;
    } else {
        echo 'Erro interno no servidor. Verifique os logs em storage/logs.';
    }
});

// Resolve URI relativa removendo o base_path() para funcionar em subpasta (ex.: http://localhost/credx)
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$base = base_path();
if ($base !== '' && str_starts_with($requestPath, $base)) {
    $requestPath = substr($requestPath, strlen($base));
}
if (str_starts_with($requestPath, '/public')) {
    $requestPath = substr($requestPath, strlen('/public'));
}
$requestPath = '/' . ltrim($requestPath, '/');

$router = new \App\Helpers\Router();
$registerRoutes = require CREDX_ROOT . '/routes/web.php';
$registerRoutes($router);

$router->dispatch((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'), $requestPath);
