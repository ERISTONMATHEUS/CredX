<?php
$currentUri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$base = base_path();
if ($base !== '' && str_starts_with($currentUri, $base)) {
    $currentUri = substr($currentUri, strlen($base));
}
if (str_starts_with($currentUri, '/public')) {
    $currentUri = substr($currentUri, strlen('/public'));
}
$currentUri = '/' . ltrim($currentUri, '/');
$user = current_user();
$isNavActive = static fn(string $prefix): string => ($prefix === '/dashboard' && ($currentUri === '/' || $currentUri === '/dashboard'))
    || ($prefix !== '/dashboard' && str_starts_with($currentUri, $prefix)) ? 'active' : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#2563EB">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle ?? 'CredX — ERP Financeiro') ?></title>
    <link rel="manifest" href="<?= e(asset('manifest.json')) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('assets/images/icon.svg')) ?>">
    <link rel="apple-touch-icon" href="<?= e(asset('assets/images/icon-192.png')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/inter.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/credx.css') . '?v=' . app_config('version')) ?>">
</head>
<body>
<div class="cx-wrapper">
    <!-- Sidebar Desktop -->
    <aside class="cx-sidebar">
        <div class="cx-brand">
            <span class="cx-brand-logo">CX</span>
            <div>
                <div class="fw-bold text-dark lh-1">CredX</div>
                <small class="text-muted" style="font-size: 0.72rem;">ERP de Empréstimos</small>
            </div>
        </div>
        <nav class="cx-nav">
            <div class="cx-nav-section">Principal</div>
            <a class="cx-nav-link <?= $isNavActive('/dashboard') ?>" href="<?= e(url('/dashboard')) ?>">
                <i class="bi bi-speedometer2"></i><span>Dashboard</span>
            </a>

            <div class="cx-nav-section">Operação</div>
            <a class="cx-nav-link <?= $isNavActive('/clients') ?>" href="<?= e(url('/clients')) ?>">
                <i class="bi bi-people"></i><span>Clientes</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/loans') ?>" href="<?= e(url('/loans')) ?>">
                <i class="bi bi-cash-coin"></i><span>Empréstimos</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/installments') ?>" href="<?= e(url('/installments')) ?>">
                <i class="bi bi-calendar2-check"></i><span>Parcelas e Recebimentos</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/charges') ?>" href="<?= e(url('/charges')) ?>">
                <i class="bi bi-receipt"></i><span>Cobranças</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/contracts') ?>" href="<?= e(url('/contracts')) ?>">
                <i class="bi bi-file-earmark-text"></i><span>Contratos</span>
            </a>

            <div class="cx-nav-section">Gestão Financeira</div>
            <a class="cx-nav-link <?= $isNavActive('/finance') ?>" href="<?= e(url('/finance')) ?>">
                <i class="bi bi-bank"></i><span>Financeiro &amp; Caixa</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/reports') ?>" href="<?= e(url('/reports')) ?>">
                <i class="bi bi-bar-chart-line"></i><span>Relatórios</span>
            </a>

            <?php if (($user['role'] ?? '') === 'admin' || ($user['role'] ?? '') === 'manager'): ?>
            <div class="cx-nav-section">Administração</div>
            <a class="cx-nav-link <?= $isNavActive('/audit') ?>" href="<?= e(url('/audit')) ?>">
                <i class="bi bi-shield-check"></i><span>Auditoria</span>
            </a>
            <?php endif; ?>
            <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a class="cx-nav-link <?= $isNavActive('/users') ?>" href="<?= e(url('/users')) ?>">
                <i class="bi bi-person-badge"></i><span>Usuários e Permissões</span>
            </a>
            <a class="cx-nav-link <?= $isNavActive('/settings') ?>" href="<?= e(url('/settings')) ?>">
                <i class="bi bi-sliders"></i><span>Configurações</span>
            </a>
            <?php endif; ?>
        </nav>
        <div class="p-3 border-top small">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <div class="text-truncate">
                    <div class="fw-semibold text-truncate"><?= e($user['name'] ?? 'Administrador') ?></div>
                    <div class="text-muted text-truncate" style="font-size: 0.72rem;"><?= e($user['email'] ?? '') ?></div>
                </div>
            </div>
            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-secondary btn-sm w-100">
                    <i class="bi bi-box-arrow-right me-1"></i>Sair com segurança
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Area -->
    <div class="cx-main">
        <header class="cx-topbar">
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-light border d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <span class="fw-semibold text-dark d-lg-none">CredX</span>
                <form class="d-none d-md-flex align-items-center" method="get" action="<?= e(url('/clients')) ?>">
                    <div class="input-group input-group-sm" style="width: 280px;">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="q" class="form-control bg-light border-start-0" placeholder="Buscar cliente por nome ou CPF...">
                    </div>
                </form>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button id="pwa-install-btn" type="button" class="btn btn-outline-primary btn-sm d-none">
                    <i class="bi bi-download me-1"></i>Instalar App
                </button>
                <a href="<?= e(url('/loans/create')) ?>" class="btn btn-primary btn-sm">
                    <i class="bi bi-plus-lg me-1"></i><span class="d-none d-sm-inline">Novo Empréstimo</span><span class="d-sm-none">Novo</span>
                </a>
            </div>
        </header>

        <!-- Banner de atualização PWA -->
        <div id="pwa-update-banner" class="alert alert-info rounded-0 mb-0 d-none py-2 px-3 d-flex justify-content-between align-items-center">
            <span class="small"><i class="bi bi-arrow-repeat me-1"></i>Uma nova versão do CredX está disponível.</span>
            <button id="pwa-update-btn" type="button" class="btn btn-sm btn-primary">Atualizar agora</button>
        </div>

        <main class="cx-content">
            <?php foreach (get_flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show shadow-sm" role="alert">
                    <?= e($f['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                </div>
            <?php endforeach; ?>

            <?= $content ?>
        </main>
    </div>
</div>

<!-- Offcanvas Menu Mobile -->
<div class="offcanvas offcanvas-start" tabindex="-1" id="mobileSidebar">
    <div class="offcanvas-header border-bottom">
        <div class="d-flex align-items-center gap-2">
            <span class="cx-brand-logo" style="width:32px;height:32px;font-size:0.9rem;">CX</span>
            <strong class="text-dark">CredX ERP</strong>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fechar"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column justify-content-between p-3">
        <div class="d-grid gap-1">
            <a class="cx-nav-link <?= $isNavActive('/dashboard') ?>" href="<?= e(url('/dashboard')) ?>"><i class="bi bi-speedometer2"></i>Dashboard</a>
            <a class="cx-nav-link <?= $isNavActive('/clients') ?>" href="<?= e(url('/clients')) ?>"><i class="bi bi-people"></i>Clientes</a>
            <a class="cx-nav-link <?= $isNavActive('/loans') ?>" href="<?= e(url('/loans')) ?>"><i class="bi bi-cash-coin"></i>Empréstimos</a>
            <a class="cx-nav-link <?= $isNavActive('/installments') ?>" href="<?= e(url('/installments')) ?>"><i class="bi bi-calendar2-check"></i>Parcelas e Recebimentos</a>
            <a class="cx-nav-link <?= $isNavActive('/charges') ?>" href="<?= e(url('/charges')) ?>"><i class="bi bi-receipt"></i>Cobranças</a>
            <a class="cx-nav-link <?= $isNavActive('/finance') ?>" href="<?= e(url('/finance')) ?>"><i class="bi bi-bank"></i>Financeiro &amp; Caixa</a>
            <a class="cx-nav-link <?= $isNavActive('/contracts') ?>" href="<?= e(url('/contracts')) ?>"><i class="bi bi-file-earmark-text"></i>Contratos</a>
            <a class="cx-nav-link <?= $isNavActive('/reports') ?>" href="<?= e(url('/reports')) ?>"><i class="bi bi-bar-chart-line"></i>Relatórios</a>
            <?php if (($user['role'] ?? '') === 'admin' || ($user['role'] ?? '') === 'manager'): ?>
            <a class="cx-nav-link <?= $isNavActive('/audit') ?>" href="<?= e(url('/audit')) ?>"><i class="bi bi-shield-check"></i>Auditoria</a>
            <?php endif; ?>
            <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a class="cx-nav-link <?= $isNavActive('/users') ?>" href="<?= e(url('/users')) ?>"><i class="bi bi-person-badge"></i>Usuários</a>
            <a class="cx-nav-link <?= $isNavActive('/settings') ?>" href="<?= e(url('/settings')) ?>"><i class="bi bi-sliders"></i>Configurações</a>
            <?php endif; ?>
        </div>
        <div class="border-top pt-3 mt-3">
            <div class="small fw-semibold mb-2"><?= e($user['name'] ?? '') ?></div>
            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm w-100">Sair</button>
            </form>
        </div>
    </div>
</div>

<!-- Mobile Bottom Quick Nav -->
<nav class="cx-mobile-bottom-nav d-lg-none">
    <a href="<?= e(url('/dashboard')) ?>" class="<?= $isNavActive('/dashboard') ?>"><i class="bi bi-speedometer2"></i>Painel</a>
    <a href="<?= e(url('/clients')) ?>" class="<?= $isNavActive('/clients') ?>"><i class="bi bi-people"></i>Clientes</a>
    <a href="<?= e(url('/loans')) ?>" class="<?= $isNavActive('/loans') ?>"><i class="bi bi-cash-coin"></i>Empréstimos</a>
    <a href="<?= e(url('/installments')) ?>" class="<?= $isNavActive('/installments') ?>"><i class="bi bi-calendar2-check"></i>Parcelas</a>
    <a href="<?= e(url('/finance')) ?>" class="<?= $isNavActive('/finance') ?>"><i class="bi bi-bank"></i>Caixa</a>
</nav>

<script>
    window.CREDX_SW_URL = <?= json_encode(asset('service-worker.js')) ?>;
</script>
<script src="<?= e(asset('assets/vendor/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= e(asset('assets/vendor/chart.umd.js')) ?>"></script>
<script src="<?= e(asset('assets/js/credx.js') . '?v=' . app_config('version')) ?>"></script>
<?php if (!empty($extraScripts)): ?>
    <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
