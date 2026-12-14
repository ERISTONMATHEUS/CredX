<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Auditoria e Histórico de Operações</h1>
        <div class="text-muted small">Registro imutável de acessos, alterações cadastrais e eventos financeiros.</div>
    </div>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/audit')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Ação</label>
                <input type="text" name="action" class="form-control" value="<?= e($action) ?>" placeholder="Ex: payment, loan, login...">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Entidade</label>
                <select name="entity" class="form-select">
                    <option value="">Todas</option>
                    <option value="user" <?= $entity === 'user' ? 'selected' : '' ?>>Usuários / Login</option>
                    <option value="client" <?= $entity === 'client' ? 'selected' : '' ?>>Clientes</option>
                    <option value="loan" <?= $entity === 'loan' ? 'selected' : '' ?>>Empréstimos</option>
                    <option value="payment" <?= $entity === 'payment' ? 'selected' : '' ?>>Pagamentos</option>
                    <option value="financial_transaction" <?= $entity === 'financial_transaction' ? 'selected' : '' ?>>Ledger</option>
                    <option value="renegotiation" <?= $entity === 'renegotiation' ? 'selected' : '' ?>>Renegociações</option>
                    <option value="contract" <?= $entity === 'contract' ? 'selected' : '' ?>>Contratos</option>
                    <option value="settings" <?= $entity === 'settings' ? 'selected' : '' ?>>Configurações</option>
                </select>
            </div>
            <div class="col-12 col-md-3 d-grid">
                <button type="submit" class="btn btn-outline-primary">Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($logs)): ?>
            <div class="xp-empty-state"><i class="bi bi-shield-check"></i>Nenhum evento de auditoria registrado.</div>
        <?php else: ?>
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Data/Hora</th>
                        <th>Usuário</th>
                        <th>Ação</th>
                        <th>Entidade</th>
                        <th>Resumo</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="text-nowrap"><?= e(format_datetime($log['created_at'])) ?></td>
                        <td><?= e($log['user_name'] ?? 'Sistema') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= e($log['action']) ?></span></td>
                        <td><?= e($log['entity_type']) ?><?= $log['entity_id'] ? ' #' . e($log['entity_id']) : '' ?></td>
                        <td><?= e($log['summary']) ?></td>
                        <td class="text-muted"><?= e($log['ip_address'] ?? '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
