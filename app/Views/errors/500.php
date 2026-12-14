<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Erro Interno | CredX</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
<div class="card border-0 shadow-sm p-4 text-center" style="max-width:460px;">
    <h1 class="h4 fw-bold text-danger mb-2">Ops! Ocorreu um erro interno</h1>
    <p class="text-muted small mb-3">Por segurança, detalhes técnicos não são exibidos em produção. Consulte o arquivo de log ou verifique a configuração do banco em <code>config/env.php</code>.</p>
    <a href="<?= e(url('/dashboard')) ?>" class="btn btn-primary">Tentar novamente</a>
</div>
</body>
</html>
