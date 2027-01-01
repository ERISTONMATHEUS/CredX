<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#2563EB">
    <title><?= e($pageTitle ?? 'CredX — Acesso Administrativo') ?></title>
    <link rel="manifest" href="<?= e(asset('manifest.json')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('assets/images/icon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/inter.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/credx.css') . '?v=' . app_config('version')) ?>">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100 p-3" style="background: linear-gradient(160deg, #F8FAFC 0%, #EFF6FF 100%);">
<div class="w-100" style="max-width: 460px;">
    <div class="text-center mb-4">
        <span class="cx-brand-logo mx-auto mb-2" style="width:52px;height:52px;font-size:1.4rem;">CX</span>
        <h1 class="h4 fw-bold text-dark mb-1">CredX</h1>
        <p class="text-muted small mb-0">ERP Financeiro para Gestão de Empréstimos</p>
    </div>

    <?php foreach (get_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
            <?= e($f['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endforeach; ?>

    <div class="cx-card p-4 shadow-sm">
        <?= $content ?>
    </div>

    <div class="text-center text-muted small mt-3">
        Acesso restrito administrativo &bull; LGPD &amp; Auditoria ativa
    </div>
</div>
<script src="<?= e(asset('assets/vendor/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('assets/js/credx.js')) ?>"></script>
</body>
</html>
