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
        'host'      => 'localhost', // confira o endereço do MySQL no painel da hospedagem
        'port'      => 3306,
        'database'  => 'NOME_DO_BANCO',
        'username'  => 'USUARIO_DO_BANCO',
        'password'  => 'SUA_SENHA_AQUI',
        'charset'   => 'utf8mb4',
    ],
    'security' => [
        'setup_key'            => '', // mínimo 16 caracteres; exigida só para criar o primeiro administrador
        'session_name'         => 'CREDX_SESSID',
        'session_lifetime'     => 7200, // 2 horas de inatividade
        'max_login_attempts'   => 5,
        'lockout_minutes'      => 15,
    ],
    // Leitor de e-mails do PagBank (passo a passo em integrations/pagbank-email/LEIA-ME.txt)
    'pagbank_email' => [
        'enabled'         => false,
        'webhook_secret'  => '', // mínimo 32 caracteres aleatórios; igual ao CREDX_SECRET do Apps Script
        'mailbox'         => '', // Gmail exclusivo das notificações
        'script_url'      => '', // endereço /exec do app da Web do Apps Script (botão Buscar e-mails)
        // 'allowed_senders'  => ['informe@mkt.pagbank.com.br'],               // mude só se o PagBank mudar
        // 'allowed_subjects' => ['Notificação de pagamento aprovado com Pix'], // mude só se o PagBank mudar
    ],
];
