<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0"><?= e($client['full_name']) ?></h1>
        <div class="text-muted small">CPF <?= e(format_cpf($client['cpf'])) ?> &bull; Cadastrado em <?= e(format_datetime($client['created_at'])) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/clients/' . $client['id'] . '/edit')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-pencil me-1"></i>Editar</a>
        <a href="<?= e(url('/loans/create?client_id=' . $client['id'])) ?>" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i>Novo Empréstimo</a>
    </div>
</div>

<!-- Resumo Financeiro do Cliente -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Saldo Pendente Total</div>
            <div class="xp-mini-stat-value text-primary"><?= e(money_from_cents($pendingTotalCents)) ?></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="xp-mini-stat <?= $overdueCount > 0 ? 'border-danger bg-danger-subtle' : '' ?>">
            <div class="xp-mini-stat-label">Em Atraso (<?= (int) $overdueCount ?> parcelas)</div>
            <div class="xp-mini-stat-value text-danger"><?= e(money_from_cents($overdueTotalCents)) ?></div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Contratos Vinculados</div>
            <div class="xp-mini-stat-value"><?= count($loans) ?></div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-lg-5">
        <div class="xp-card h-100">
            <div class="xp-card-header fw-bold">Dados Cadastrais</div>
            <div class="xp-card-body small">
                <dl class="row mb-0">
                    <dt class="col-5 text-muted">RG</dt><dd class="col-7"><?= e($client['rg'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted">Nascimento</dt><dd class="col-7"><?= e(format_date($client['birth_date'])) ?></dd>
                    <dt class="col-5 text-muted">Telefone</dt><dd class="col-7"><?= e($client['phone'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted">WhatsApp</dt><dd class="col-7"><?= e($client['whatsapp'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted">E-mail</dt><dd class="col-7"><?= e($client['email'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted">CEP</dt><dd class="col-7"><?= e($client['cep'] ?: '—') ?></dd>
                    <dt class="col-5 text-muted">Endereço</dt>
                    <dd class="col-7"><?= e(trim(($client['address'] ?? '') . ' ' . ($client['address_number'] ?? '') . ' ' . ($client['complement'] ?? '')) ?: '—') ?></dd>
                    <dt class="col-5 text-muted">Bairro / Cidade</dt>
                    <dd class="col-7"><?= e(trim(($client['neighborhood'] ?? '') . ' - ' . ($client['city'] ?? '') . '/' . ($client['state'] ?? ''), ' -/') ?: '—') ?></dd>
                    <dt class="col-5 text-muted">Observações</dt><dd class="col-7 mb-0"><?= nl2br(e($client['notes'] ?: '—')) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="xp-card h-100">
            <div class="xp-card-header fw-bold">Empréstimos Vinculados</div>
            <div class="table-responsive">
                <?php if (empty($loans)): ?>
                    <div class="xp-empty-state"><i class="bi bi-cash-coin"></i>Nenhum empréstimo registrado para este cliente.</div>
                <?php else: ?>
                    <table class="table table-hover mb-0 small">
                        <thead><tr><th>Código</th><th>Data</th><th>Principal</th><th>Modalidade</th><th>Situação</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($loans as $ln): [$lbl, $badge] = loan_status_label($ln['status']); ?>
                            <tr>
                                <td class="fw-semibold"><?= e($ln['loan_code']) ?></td>
                                <td><?= e(format_date($ln['contract_date'])) ?></td>
                                <td><?= e(money_from_cents((int) $ln['approved_amount_cents'])) ?></td>
                                <td><?= e(calculation_mode_label($ln['calculation_mode'])) ?></td>
                                <td><span class="badge bg-<?= e($badge) ?>"><?= e($lbl) ?></span></td>
                                <td class="text-end"><a href="<?= e(url('/loans/' . $ln['id'])) ?>" class="btn btn-sm btn-outline-primary">Abrir</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="xp-card">
            <div class="xp-card-header fw-bold">Parcelas Pendentes</div>
            <div class="table-responsive">
                <?php if (empty($openInstallments)): ?>
                    <div class="xp-empty-state"><i class="bi bi-check2-circle"></i>Nenhuma parcela pendente.</div>
                <?php else: ?>
                    <table class="table table-sm mb-0 small">
                        <thead><tr><th>Contrato</th><th>Parc.</th><th>Vencimento</th><th>Status</th><th class="text-end">Atualizado</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($openInstallments as $inst): $ch = $inst['charges']; [$lbl, $bg] = installment_status_label((string) $ch['effective_status']); ?>
                            <tr>
                                <td><?= e($inst['loan_code']) ?></td>
                                <td><?= (int) $inst['installment_number'] ?></td>
                                <td><?= e(format_date($inst['due_date'])) ?></td>
                                <td><span class="badge bg-<?= e($bg) ?>"><?= e($lbl) ?></span></td>
                                <td class="text-end fw-semibold"><?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?></td>
                                <td class="text-end"><a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm btn-outline-primary">Receber</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="xp-card">
            <div class="xp-card-header fw-bold">Histórico de Pagamentos</div>
            <div class="table-responsive">
                <?php if (empty($payments)): ?>
                    <div class="xp-empty-state"><i class="bi bi-receipt"></i>Nenhum pagamento registrado ainda.</div>
                <?php else: ?>
                    <table class="table table-sm mb-0 small">
                        <thead><tr><th>Código</th><th>Data</th><th>Contrato</th><th>Meio</th><th class="text-end">Valor</th></tr></thead>
                        <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr class="<?= $p['status'] === 'reversed' ? 'text-decoration-line-through text-muted' : '' ?>">
                                <td><?= e($p['payment_code']) ?></td>
                                <td><?= e(format_datetime($p['payment_date'])) ?></td>
                                <td><?= e($p['loan_code']) ?> <?= $p['installment_number'] ? '(P.' . (int)$p['installment_number'] . ')' : '(Quitação)' ?></td>
                                <td><?= e(payment_method_label($p['payment_method'])) ?></td>
                                <td class="text-end fw-semibold"><?= e(money_from_cents((int) $p['amount_cents'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
