<?php
declare(strict_types=1);

/**
 * CredX - Exemplo de Configuração de Ambiente
 * Copie este arquivo para config/env.php e preencha com as credenciais do seu servidor.
 * NUNCA envie config/env.php para repositórios públicos.
 */

return [
    'app' => [
        'name'      => 'CredX',
        'env'       => 'production', // 'local' ou 'production'
        'debug'     => false,        // SEMPRE false em produção
        'url'       => '',           // Opcional. Deixe vazio para detecção automática (ex: 'https://seudominio.com')
        'timezone'  => 'America/Sao_Paulo',
        'force_https' => false,      // Mude para true APENAS depois de ativar o certificado SSL (HTTPS) no domínio
    ],
    'db' => [
        'host'      => 'sqlXXX.epizy.com', // No ProFreeHost, verifique o MySQL Hostname no painel
        'port'      => 3306,
        'database'  => 'if0_xxxxxxxx_xplus',
        'username'  => 'if0_xxxxxxxx',
        'password'  => 'SUA_SENHA_AQUI',
        'charset'   => 'utf8mb4',
    ],
    'security' => [
        'session_name'         => 'CREDX_SESSID',
        'session_lifetime'     => 7200, // 2 horas de inatividade
        'max_login_attempts'   => 5,
        'lockout_minutes'      => 15,
        'enable_install_check' => false, // Mantenha false após instalar
    ],
];
