<h2 class="h5 fw-bold mb-1">Configuração Inicial do CredX</h2>
<p class="text-muted small mb-3">Nenhum administrador encontrado. Crie o acesso principal do proprietário e defina o capital inicial (opcional).</p>

<form method="post" action="<?= e(url('/setup')) ?>" data-loading>
    <?= csrf_field() ?>
    <?php if (app_config('env') !== 'local'): ?>
    <div class="mb-3">
        <label class="form-label fw-semibold small">Chave de instalação</label>
        <input type="password" name="setup_key" class="form-control" autocomplete="off" required>
        <div class="form-text">É o valor de <code>setup_key</code> no arquivo de configuração.</div>
    </div>
    <?php endif; ?>
    <div class="mb-3">
        <label class="form-label fw-semibold small">Nome da Empresa / Operação</label>
        <input type="text" name="company_name" class="form-control" value="<?= e(old('company_name', 'CredX Gestão Financeira')) ?>" required>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold small">Nome do Administrador</label>
        <input type="text" name="name" class="form-control" value="<?= e(old('name')) ?>" required>
    </div>
    <div class="mb-3">
        <label class="form-label fw-semibold small">E-mail de Acesso</label>
        <input type="email" name="email" class="form-control" value="<?= e(old('email')) ?>" required>
    </div>
    <div class="row g-2 mb-3">
        <div class="col-6">
            <label class="form-label fw-semibold small">Senha (mín. 12)</label>
            <input type="password" name="password" class="form-control" minlength="12" required>
        </div>
        <div class="col-6">
            <label class="form-label fw-semibold small">Confirmar Senha</label>
            <input type="password" name="password_confirmation" class="form-control" minlength="12" required>
        </div>
    </div>
    <div class="mb-4">
        <label class="form-label fw-semibold small">Capital Inicial em Caixa (R$ — opcional)</label>
        <input type="text" name="initial_capital" data-mask="money" class="form-control" value="<?= e(old('initial_capital', '0,00')) ?>">
        <div class="form-text">Você poderá registrar aportes depois no módulo Financeiro.</div>
    </div>
    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-check2-circle me-1"></i>Concluir Configuração e Entrar
    </button>
</form>
