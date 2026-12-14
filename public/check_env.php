<?php
declare(strict_types=1);

/**
 * CredX — Verificador de Compatibilidade ProFreeHost / Hospedagem Compartilhada
 * Acesse via navegador somente durante a instalação.
 * Por segurança, desabilita-se automaticamente quando security.enable_install_check = false em config/env.php.
 */

$envFile = dirname(__DIR__) . '/config/env.php';
$env = is_file($envFile) ? require $envFile : [];
$enabled = (bool) ($env['security']['enable_install_check'] ?? !is_file($envFile));

if (!$enabled) {
    http_response_code(403);
    exit('Verificador de ambiente desativado em produção. Defina security.enable_install_check = true em config/env.php se precisar reabilitar temporariamente.');
}

$phpOk = version_compare(PHP_VERSION, '8.1.0', '>=');
$extensions = ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'json', 'iconv'];
$extStatus = [];
foreach ($extensions as $ext) {
    $extStatus[$ext] = extension_loaded($ext);
}

$storageWritable = is_writable(dirname(__DIR__) . '/storage/logs') || @mkdir(dirname(__DIR__) . '/storage/logs', 0750, true);
$dbVersion = null;
$dbError = null;

if (is_file($envFile)) {
    try {
        $dbCfg = require dirname(__DIR__) . '/config/database.php';
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $dbCfg['host'], $dbCfg['port'], $dbCfg['database'], $dbCfg['charset']);
        $pdo = new PDO($dsn, $dbCfg['username'], $dbCfg['password'], $dbCfg['options']);
        $dbVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    } catch (Throwable $e) {
        $dbError = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Diagnóstico de Ambiente — CredX</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light p-4">
<div class="container" style="max-width: 720px;">
    <div class="card shadow-sm border-0">
        <div class="card-body p-4">
            <h1 class="h4 fw-bold text-primary mb-1">CredX — Verificação de Servidor (ProFreeHost)</h1>
            <p class="text-muted small mb-4">Confira abaixo as versões reais de PHP, MySQL e permissões disponíveis nesta conta antes de iniciar.</p>

            <ul class="list-group mb-4">
                <li class="list-group-item d-flex justify-content-between">
                    <span>Versão do PHP (recomendado &ge; 8.2)</span>
                    <strong class="<?= $phpOk ? 'text-success' : 'text-danger' ?>"><?= htmlspecialchars(PHP_VERSION) ?></strong>
                </li>
                <?php foreach ($extStatus as $ext => $ok): ?>
                <li class="list-group-item d-flex justify-content-between">
                    <span>Extensão <code><?= htmlspecialchars($ext) ?></code></span>
                    <strong class="<?= $ok ? 'text-success' : 'text-danger' ?>"><?= $ok ? 'Ativa' : 'Ausente' ?></strong>
                </li>
                <?php endforeach; ?>
                <li class="list-group-item d-flex justify-content-between">
                    <span>Permissão de escrita em <code>/storage</code></span>
                    <strong class="<?= $storageWritable ? 'text-success' : 'text-danger' ?>"><?= $storageWritable ? 'OK' : 'Sem permissão' ?></strong>
                </li>
                <li class="list-group-item d-flex justify-content-between">
                    <span>Conexão MySQL / MariaDB</span>
                    <?php if ($dbVersion !== null): ?>
                        <strong class="text-success">Conectado (<?= htmlspecialchars($dbVersion) ?>)</strong>
                    <?php elseif (!is_file($envFile)): ?>
                        <span class="text-warning fw-semibold">config/env.php ainda não criado</span>
                    <?php else: ?>
                        <strong class="text-danger">Falha: <?= htmlspecialchars((string) $dbError) ?></strong>
                    <?php endif; ?>
                </li>
            </ul>

            <div class="alert alert-warning small mb-0">
                <strong>Segurança:</strong> Após concluir os testes, certifique-se de que <code>security.enable_install_check</code> esteja definido como <code>false</code> em <code>config/env.php</code> (ou remova este arquivo).
            </div>
        </div>
    </div>
</div>
</body>
</html>
