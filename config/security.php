<?php
declare(strict_types=1);

require_once __DIR__ . '/load_env.php';
$env = credx_env();
$secEnv = $env['security'] ?? [];

return [
    'session_name'       => (string) ($secEnv['session_name'] ?? 'CREDX_SESSID'),
    'session_lifetime'   => (int) ($secEnv['session_lifetime'] ?? 7200),
    'max_login_attempts' => (int) ($secEnv['max_login_attempts'] ?? 5),
    'lockout_minutes'    => (int) ($secEnv['lockout_minutes'] ?? 15),
    'setup_key'          => (string) ($secEnv['setup_key'] ?? ''),
    'csrf_token_name'    => '_csrf_token',
    'password_algo'      => PASSWORD_DEFAULT,
    'roles'              => [
        'admin'    => 'Administrador',
        'manager'  => 'Gerente',
        'operator' => 'Operador',
        'viewer'   => 'Visualizador',
    ],
];
