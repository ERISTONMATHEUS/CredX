<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Empréstimos</h1>
        <div class="text-muted small">Gestão completa de propostas, contratos formalizados, ativos e quitados.</div>
    </div>
    <a href="<?= e(url('/loans/create')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Simular &amp; Novo Empréstimo</a>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/loans')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">Buscar por Código, Cliente ou CPF</label>
                <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="EMP-..., nome ou CPF">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Situação</label>
                <select name="status" class="form-select">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Todas</option>
                    <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Rascunho</option>
                    <option value="approved" <?= $status === 'approved' ? 'selected' : '' ?>>Aprovado</option>
                    <option value="formalized" <?= $status === 'formalized' ? 'selected' : '' ?>>Formalizado</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Ativo</option>
                    <option value="paid_off" <?= $status === 'paid_off' ? 'selected' : '' ?>>Quitado</option>
                    <option value="renegotiated" <?= $status === 'renegotiated' ? 'selected' : '' ?>>Renegociado</option>
                    <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelado</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search me-1"></i>Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($result['items'])): ?>
            <div class="xp-empty-state"><i class="bi bi-cash-coin"></i>Nenhum empréstimo encontrado.</div>
        <?php else: ?>
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Contrato</th>
                        <th>Cliente</th>
                        <th>Principal</th>
                        <th>Modalidade / Taxa</th>
                        <th>Parcelas</th>
                        <th>Situação</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['items'] as $ln): [$lbl, $badge] = loan_status_label($ln['status']); ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/loans/' . $ln['id'])) ?>" class="fw-bold text-decoration-none"><?= e($ln['loan_code']) ?></a>
                            <div class="text-muted" style="font-size:0.72rem;"><?= e(format_date($ln['contract_date'])) ?></div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($ln['client_name']) ?></div>
                            <div class="text-muted small"><?= e(format_cpf($ln['client_cpf'])) ?></div>
                        </td>
                        <td class="fw-semibold"><?= e(money_from_cents((int) $ln['approved_amount_cents'])) ?></td>
                        <td class="small">
                            <?= e(calculation_mode_label($ln['calculation_mode'])) ?>
                            <div class="text-muted"><?= e(format_percent($ln['interest_rate'], 2)) ?> / período</div>
                        </td>
                        <td class="small"><?= (int) $ln['paid_count'] ?>/<?= (int) $ln['installments_count'] ?> pagas</td>
                        <td><span class="badge bg-<?= e($badge) ?>"><?= e($lbl) ?></span></td>
                        <td class="text-end">
                            <a href="<?= e(url('/loans/' . $ln['id'])) ?>" class="btn btn-sm btn-outline-primary">Gerenciar</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
