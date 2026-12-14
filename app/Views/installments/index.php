<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Parcelas e Recebimentos</h1>
        <div class="text-muted small">Acompanhamento de parcelas a vencer, vencidas, parciais e quitadas.</div>
    </div>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/installments')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Buscar (Contrato, Cliente, CPF)</label>
                <input type="text" name="q" class="form-control" value="<?= e($search) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Situação</label>
                <select name="status" class="form-select">
                    <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Em aberto</option>
                    <option value="overdue" <?= $status === 'overdue' ? 'selected' : '' ?>>Vencidas</option>
                    <option value="upcoming" <?= $status === 'upcoming' ? 'selected' : '' ?>>A vencer</option>
                    <option value="partial" <?= $status === 'partial' ? 'selected' : '' ?>>Parciais</option>
                    <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Pagas</option>
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>Todas</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Venc. Inicial</label>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Venc. Final</label>
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate) ?>">
            </div>
            <div class="col-6 col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-funnel me-1"></i>Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($result['items'])): ?>
            <div class="xp-empty-state"><i class="bi bi-calendar2-check"></i>Nenhuma parcela encontrada para os filtros selecionados.</div>
        <?php else: ?>
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Parcela</th>
                        <th>Cliente</th>
                        <th>Vencimento</th>
                        <th>Original</th>
                        <th>Recebido</th>
                        <th>Encargos</th>
                        <th>Saldo Pendente</th>
                        <th>Situação</th>
                        <th class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['items'] as $inst):
                    $ch = $inst['charges'];
                    [$stLbl, $stBg] = installment_status_label((string) $ch['effective_status']);
                    $chargesNow = (int) $ch['remaining_fine_cents'] + (int) $ch['remaining_mora_cents'];
                ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/loans/' . $inst['loan_id'])) ?>" class="fw-bold text-decoration-none"><?= e($inst['loan_code']) ?></a>
                            <div class="text-muted">Parcela <?= (int) $inst['installment_number'] ?>/<?= (int) $inst['installments_count'] ?></div>
                        </td>
                        <td>
                            <a href="<?= e(url('/clients/' . $inst['client_id'])) ?>" class="text-dark fw-semibold text-decoration-none"><?= e($inst['client_name']) ?></a>
                        </td>
                        <td>
                            <?= e(format_date($inst['due_date'])) ?>
                            <?php if ($ch['days_overdue'] > 0): ?><div class="text-danger"><?= (int) $ch['days_overdue'] ?>d atraso</div><?php endif; ?>
                        </td>
                        <td><?= e(money_from_cents((int) $inst['original_amount_cents'])) ?></td>
                        <td class="text-success"><?= e(money_from_cents((int) $inst['paid_total_cents'])) ?></td>
                        <td><?= e(money_from_cents($chargesNow)) ?></td>
                        <td class="fw-bold"><?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?></td>
                        <td><span class="badge bg-<?= e($stBg) ?>"><?= e($stLbl) ?></span></td>
                        <td class="text-end">
                            <a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm <?= $ch['total_updated_due_cents'] > 0 ? 'btn-primary' : 'btn-outline-secondary' ?>">
                                <?= $ch['total_updated_due_cents'] > 0 ? 'Receber' : 'Ver' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
