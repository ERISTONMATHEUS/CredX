<h2 class="h5 fw-bold mb-1">Acesso Administrativo</h2>
<p class="text-muted small mb-4">Entre com suas credenciais para gerenciar a operação.</p>

<form method="post" action="<?= e(url('/login')) ?>" data-loading>
    <?= csrf_field() ?>
    <div class="mb-3">
        <label class="form-label fw-semibold small" for="email">E-mail</label>
        <input type="email" id="email" name="email" class="form-control" value="<?= e(old('email')) ?>" required autofocus autocomplete="username">
    </div>
    <div class="mb-4">
        <label class="form-label fw-semibold small" for="password">Senha</label>
        <input type="password" id="password" name="password" class="form-control" required autocomplete="current-password">
    </div>
    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
        <i class="bi bi-lock me-1"></i>Entrar no CredX
    </button>
</form>
