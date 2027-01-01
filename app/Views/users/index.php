<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Usuários e Permissões</h1>
        <div class="text-muted small">Módulo preparado para expansão futura de equipe com perfis de acesso.</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="cx-card">
            <div class="cx-card-header fw-bold">Usuários Cadastrados</div>
            <div class="table-responsive">
                <table class="table table-hover mb-0 small">
                    <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Status</th><th>Último Login</th><th class="text-end">Editar</th></tr></thead>
                    <tbody>
                    <?php foreach ($users as $u): ?>
                        <tr>
                            <td class="fw-semibold"><?= e($u['name']) ?></td>
                            <td><?= e($u['email']) ?></td>
                            <td><span class="badge bg-primary-subtle text-primary"><?= e($roles[$u['role']] ?? $u['role']) ?></span></td>
                            <td><span class="badge <?= $u['status'] === 'active' ? 'bg-success' : 'bg-secondary' ?>"><?= $u['status'] === 'active' ? 'Ativo' : 'Inativo' ?></span></td>
                            <td><?= e(format_datetime($u['last_login_at'])) ?></td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editUser<?= (int) $u['id'] ?>">Gerenciar</button>
                                <div class="modal fade text-start" id="editUser<?= (int) $u['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form class="modal-content" method="post" action="<?= e(url('/users/' . $u['id'] . '/update')) ?>">
                                            <?= csrf_field() ?>
                                            <div class="modal-header"><h5 class="modal-title fw-bold">Editar Usuário</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                            <div class="modal-body">
                                                <div class="mb-2"><label class="form-label small fw-semibold">Nome</label><input type="text" name="name" class="form-control" value="<?= e($u['name']) ?>" required></div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-semibold">Perfil</label>
                                                    <select name="role" class="form-select">
                                                        <?php foreach ($roles as $rk => $rl): ?>
                                                            <option value="<?= e($rk) ?>" <?= $u['role'] === $rk ? 'selected' : '' ?>><?= e($rl) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                                <div class="mb-2">
                                                    <label class="form-label small fw-semibold">Status</label>
                                                    <select name="status" class="form-select">
                                                        <option value="active" <?= $u['status'] === 'active' ? 'selected' : '' ?>>Ativo</option>
                                                        <option value="inactive" <?= $u['status'] === 'inactive' ? 'selected' : '' ?>>Inativo</option>
                                                    </select>
                                                </div>
                                                <div class="mb-0"><label class="form-label small fw-semibold">Nova Senha (deixe vazio para manter)</label><input type="password" name="new_password" minlength="12" class="form-control"></div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                                                <button type="submit" class="btn btn-primary">Salvar</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="cx-card">
            <div class="cx-card-header fw-bold">Adicionar Novo Usuário</div>
            <div class="cx-card-body">
                <form method="post" action="<?= e(url('/users/store')) ?>" data-loading>
                    <?= csrf_field() ?>
                    <div class="mb-2"><label class="form-label small fw-semibold">Nome *</label><input type="text" name="name" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">E-mail *</label><input type="email" name="email" class="form-control" required></div>
                    <div class="mb-2"><label class="form-label small fw-semibold">Senha (mín. 12) *</label><input type="password" name="password" minlength="12" class="form-control" required></div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Perfil</label>
                        <select name="role" class="form-select">
                            <?php foreach ($roles as $rk => $rl): ?>
                                <option value="<?= e($rk) ?>"><?= e($rl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Criar Usuário</button>
                </form>
            </div>
        </div>
    </div>
</div>
