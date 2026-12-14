<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 — Página não encontrada | CredX</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
</head>
<body class="bg-light d-flex align-items-center justify-content-center min-vh-100 p-3">
<div class="card border-0 shadow-sm p-4 text-center" style="max-width:440px;">
    <h1 class="display-5 fw-bold text-primary">404</h1>
    <h2 class="h5 fw-bold mb-2">Página não encontrada</h2>
    <p class="text-muted small mb-3">O endereço solicitado não existe ou foi movido.</p>
    <a href="<?= e(url('/dashboard')) ?>" class="btn btn-primary">Voltar ao Dashboard</a>
</div>
</body>
</html>
