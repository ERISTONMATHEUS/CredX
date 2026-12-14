<?php
[$statusLabel, $statusBadge] = loan_status_label((string) $loan['status']);
$totalContracted = array_sum(array_map(fn($r) => (int) $r['original_amount_cents'], $installments));
$totalPaid = array_sum(array_map(fn($r) => (int) $r['paid_total_cents'], $installments));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h4 fw-bold mb-0"><?= e($loan['loan_code']) ?></h1>
            <span class="badge bg-<?= e($statusBadge) ?>"><?= e($statusLabel) ?></span>
        </div>
        <div class="text-muted small">
            Cliente: <a href="<?= e(url('/clients/' . $loan['client_id'])) ?>" class="fw-semibold"><?= e($loan['client_name']) ?></a> (CPF <?= e(format_cpf($loan['client_cpf'])) ?>)
            <?php if (!empty($loan['parent_loan_code'])): ?>
                &bull; Origem renegociada: <a href="<?= e(url('/loans/' . $loan['parent_loan_id'])) ?>"><?= e($loan['parent_loan_code']) ?></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($loan['status'] === 'draft'): ?>
            <form method="post" action="<?= e(url('/loans/' . $loan['id'] . '/approve')) ?>" data-confirm="Aprovar este empréstimo e gerar as parcelas?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-info text-white btn-sm"><i class="bi bi-check2-square me-1"></i>Aprovar &amp; Gerar Parcelas</button>
            </form>
        <?php endif; ?>

        <?php if ($loan['status'] === 'approved'): ?>
            <form method="post" action="<?= e(url('/loans/' . $loan['id'] . '/formalize')) ?>" data-confirm="Gerar contrato e registrar formalização?">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-file-earmark-check me-1"></i>Gerar Contrato &amp; Formalizar</button>
            </form>
        <?php endif; ?>

        <?php if ($loan['status'] === 'formalized'): ?>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#disburseModal">
                <i class="bi bi-cash-stack me-1"></i>Registrar Liberação do Dinheiro
            </button>
        <?php endif; ?>

        <?php if ($loan['status'] === 'active'): ?>
            <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#earlyPayoffModal">
                <i class="bi bi-lightning-charge me-1"></i>Quitação Antecipada
            </button>
            <a href="<?= e(url('/loans/' . $loan['id'] . '/renegotiate')) ?>" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-arrow-left-right me-1"></i>Renegociar
            </a>
        <?php endif; ?>

        <?php if (in_array($loan['status'], ['approved', 'formalized', 'active'], true)): ?>
            <form method="post" action="<?= e(url('/loans/' . $loan['id'] . '/contract')) ?>">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-primary btn-sm"><i class="bi bi-file-pdf me-1"></i>Gerar Contrato PDF</button>
            </form>
        <?php endif; ?>

        <?php if (in_array($loan['status'], ['draft', 'approved', 'formalized'], true)): ?>
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#cancelLoanModal">Cancelar</button>
        <?php endif; ?>
    </div>
</div>

<!-- Barra de Fluxo Operacional -->
<div class="xp-card mb-4">
    <div class="xp-card-body py-3">
        <div class="row text-center small g-2">
            <div class="col-6 col-md-3">
                <div class="p-2 rounded border <?= $loan['status'] !== 'cancelled' ? 'bg-primary-subtle border-primary' : '' ?>">
                    <strong>1. Aprovação</strong><br>
                    <span class="text-muted"><?= in_array($loan['status'], ['approved', 'formalized', 'active', 'paid_off', 'renegotiated'], true) ? 'Concluída' : 'Pendente' ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded border <?= $loan['formalized_at'] ? 'bg-primary-subtle border-primary' : '' ?>">
                    <strong>2. Formalização</strong><br>
                    <span class="text-muted"><?= $loan['formalized_at'] ? format_datetime($loan['formalized_at']) : 'Aguardando' ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded border <?= $loan['disbursed_at'] ? 'bg-success-subtle border-success' : '' ?>">
                    <strong>3. Liberação</strong><br>
                    <span class="text-muted"><?= $loan['disbursed_at'] ? format_datetime($loan['disbursed_at']) : 'Bloqueada até formalizar' ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2 rounded border <?= $loan['status'] === 'paid_off' ? 'bg-dark text-white' : '' ?>">
                    <strong>4. Liquidação</strong><br>
                    <span><?= $loan['paid_off_at'] ? format_datetime($loan['paid_off_at']) : ($loan['status'] === 'renegotiated' ? 'Renegociado' : 'Em acompanhamento') ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Resumo do Contrato -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="xp-mini-stat"><div class="xp-mini-stat-label">Principal Aprovado</div><div class="xp-mini-stat-value text-primary"><?= e(money_from_cents((int) $loan['approved_amount_cents'])) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="xp-mini-stat"><div class="xp-mini-stat-label">Total Contratado</div><div class="xp-mini-stat-value"><?= e(money_from_cents($totalContracted)) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="xp-mini-stat"><div class="xp-mini-stat-label">Total Já Pago</div><div class="xp-mini-stat-value text-success"><?= e(money_from_cents($totalPaid)) ?></div></div></div>
    <div class="col-6 col-md-3"><div class="xp-mini-stat"><div class="xp-mini-stat-label">Condição / Taxa</div><div class="xp-mini-stat-value" style="font-size:1rem;"><?= e(calculation_mode_label($loan['calculation_mode'])) ?> &bull; <?= e(format_percent($loan['interest_rate'], 2)) ?></div></div></div>
</div>

<!-- Parcelas -->
<div class="xp-card mb-4">
    <div class="xp-card-header">
        <span class="fw-bold"><i class="bi bi-calendar3 me-2 text-primary"></i>Cronograma de Parcelas</span>
        <span class="small text-muted">Multa: <?= e(format_percent($loan['late_fee_rate'])) ?> | Mora/dia: <?= e(format_percent($loan['daily_late_interest_rate'], 4)) ?></span>
    </div>
    <div class="table-responsive">
        <?php if (empty($installments)): ?>
            <div class="xp-empty-state"><i class="bi bi-calendar"></i>As parcelas serão geradas após a aprovação da operação.</div>
        <?php else: ?>
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Vencimento</th>
                        <th>Original</th>
                        <th>Pago</th>
                        <th>Encargos Atual.</th>
                        <th>Saldo Atualizado</th>
                        <th>Situação</th>
                        <th class="text-end">Ação</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($installments as $inst):
                    $ch = $inst['charges'];
                    [$stLbl, $stBg] = installment_status_label((string) $ch['effective_status']);
                    $chargesNow = (int) $ch['remaining_fine_cents'] + (int) $ch['remaining_mora_cents'];
                ?>
                    <tr>
                        <td class="fw-bold"><?= (int) $inst['installment_number'] ?>/<?= (int) $loan['installments_count'] ?></td>
                        <td>
                            <?= e(format_date($inst['due_date'])) ?>
                            <?php if ($ch['days_overdue'] > 0): ?><span class="text-danger ms-1">(<?= (int) $ch['days_overdue'] ?>d)</span><?php endif; ?>
                        </td>
                        <td><?= e(money_from_cents((int) $inst['original_amount_cents'])) ?></td>
                        <td class="text-success"><?= e(money_from_cents((int) $inst['paid_total_cents'])) ?></td>
                        <td><?= e(money_from_cents($chargesNow)) ?></td>
                        <td class="fw-bold"><?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?></td>
                        <td><span class="badge bg-<?= e($stBg) ?>"><?= e($stLbl) ?></span></td>
                        <td class="text-end">
                            <?php if ($loan['status'] === 'active' && !in_array($inst['status'], ['paid', 'renegotiated', 'cancelled'], true)): ?>
                                <a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm btn-primary">Receber</a>
                            <?php else: ?>
                                <a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm btn-outline-secondary">Detalhes</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Contratos, Pagamentos e Memória de Cálculo -->
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header fw-bold">Contratos Gerados e Renegociações</div>
            <div class="xp-card-body small">
                <?php if (empty($contracts)): ?>
                    <p class="text-muted mb-2">Nenhum contrato gerado ainda.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush mb-3">
                    <?php foreach ($contracts as $ct): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                            <div>
                                <a href="<?= e(url('/contracts/' . $ct['id'])) ?>" class="fw-semibold"><?= e($ct['contract_code']) ?></a>
                                <div class="text-muted">Versão <?= (int) $ct['version'] ?> &bull; <?= e(format_datetime($ct['generated_at'])) ?></div>
                            </div>
                            <a href="<?= e(url('/contracts/' . $ct['id'] . '/pdf')) ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-pdf me-1"></i>PDF</a>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if (!empty($renegotiations)): ?>
                    <h6 class="fw-bold small text-uppercase text-muted mt-3">Histórico de Renegociações</h6>
                    <?php foreach ($renegotiations as $rn): ?>
                        <div class="p-2 bg-light rounded border mb-2">
                            <strong><?= e($rn['renegotiation_code']) ?></strong>:
                            <?= e($rn['original_loan_code']) ?> → <a href="<?= e(url('/loans/' . $rn['new_loan_id'])) ?>"><?= e($rn['new_loan_code']) ?></a>
                            <div class="text-muted">Justificativa: <?= e($rn['justification']) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header fw-bold">Memória de Cálculo e Recebimentos</div>
            <div class="xp-card-body small">
                <?php if (!empty($memory['formula'])): ?>
                    <div class="p-2 bg-light rounded border mb-3">
                        <div><strong>Fórmula:</strong> <?= e($memory['formula']) ?></div>
                        <?php if (!empty($memory['rounding_rule'])): ?><div><strong>Arredondamento:</strong> <?= e($memory['rounding_rule']) ?></div><?php endif; ?>
                        <?php foreach ($memory['steps'] ?? [] as $step): ?>
                            <div class="text-muted mt-1">&bull; <?= e($step) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <h6 class="fw-bold small text-uppercase text-muted">Pagamentos Lançados</h6>
                <?php if (empty($payments)): ?>
                    <p class="text-muted mb-0">Nenhum pagamento lançado até o momento.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                    <?php foreach ($payments as $p): ?>
                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center <?= $p['status'] === 'reversed' ? 'text-decoration-line-through text-muted' : '' ?>">
                            <div>
                                <strong><?= e($p['payment_code']) ?></strong>
                                (<?= $p['installment_number'] ? 'Parcela ' . (int) $p['installment_number'] : 'Quitação/Entrada' ?>)
                                <div class="text-muted"><?= e(format_datetime($p['payment_date'])) ?> &bull; <?= e(payment_method_label($p['payment_method'])) ?></div>
                            </div>
                            <span class="fw-bold text-success"><?= e(money_from_cents((int) $p['amount_cents'])) ?></span>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Liberação Financeira -->
<div class="modal fade" id="disburseModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="post" action="<?= e(url('/loans/' . $loan['id'] . '/disburse')) ?>" data-loading>
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Registrar Liberação do Dinheiro</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small">
                    Saldo atual em caixa: <strong><?= e(money_from_cents((int) $cashBalanceCents)) ?></strong><br>
                    Valor a liberar: <strong><?= e(money_from_cents((int) $loan['approved_amount_cents'])) ?></strong>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Data da Liberação</label>
                    <input type="date" name="disbursement_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Observação da Transferência / Liberação</label>
                    <input type="text" name="notes" class="form-control" placeholder="Ex: PIX enviado para titular">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success">Confirmar Liberação no Caixa</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Quitação Antecipada (Simulação antes da Confirmação) -->
<?php if ($loan['status'] === 'active' && $earlyQuote !== null): ?>
<div class="modal fade" id="earlyPayoffModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="post" action="<?= e(url('/loans/' . $loan['id'] . '/early-payoff')) ?>" data-confirm="Confirma a quitação antecipada definitiva deste contrato?" data-loading>
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Simulação e Quitação Antecipada</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">
                    <strong>Atenção:</strong> Alterar os campos abaixo apenas simula o valor. O empréstimo só será finalizado após clicar em <strong>Confirmar Quitação Antecipada</strong>.
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Desconto s/ Juros Futuros (%)</label>
                        <input type="number" step="0.01" min="0" max="100" id="ep_discount" name="discount_rate" class="form-control" value="<?= e((string) $loan['early_payoff_discount_rate']) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data da Quitação</label>
                        <input type="date" id="ep_date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="button" id="btnEpSim" class="btn btn-outline-primary w-100"><i class="bi bi-calculator me-1"></i>Simular Valor</button>
                    </div>
                </div>
                <div id="epSummaryBox" class="p-3 bg-light rounded border small mb-3">
                    <div class="row g-2">
                        <div class="col-6">Principal Aberto: <strong><?= e(money_from_cents((int) $earlyQuote['remaining_principal_cents'])) ?></strong></div>
                        <div class="col-6">Juros a Pagar: <strong><?= e(money_from_cents((int) $earlyQuote['payable_interest_cents'])) ?></strong></div>
                        <div class="col-6">Desconto Aplicado: <strong class="text-success">-<?= e(money_from_cents((int) $earlyQuote['discount_cents'])) ?></strong></div>
                        <div class="col-6">Multa + Mora: <strong><?= e(money_from_cents((int) $earlyQuote['fine_cents'] + (int) $earlyQuote['mora_cents'])) ?></strong></div>
                    </div>
                    <hr class="my-2">
                    <div class="fs-5 fw-bold text-success">Valor Total para Quitação: <?= e(money_from_cents((int) $earlyQuote['payoff_total_cents'])) ?></div>
                </div>
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Meio de Pagamento</label>
                        <select name="payment_method" class="form-select">
                            <option value="pix">PIX</option>
                            <option value="bank_transfer">Transferência</option>
                            <option value="cash">Dinheiro</option>
                            <option value="card">Cartão</option>
                            <option value="other">Outro</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Comprovante / Ref.</label>
                        <input type="text" name="reference_code" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Observações</label>
                        <input type="text" name="notes" class="form-control">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Fechar (Só Simulei)</button>
                <button type="submit" class="btn btn-success">Confirmar Quitação Antecipada</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Cancelar Empréstimo -->
<div class="modal fade" id="cancelLoanModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="post" action="<?= e(url('/loans/' . $loan['id'] . '/cancel')) ?>">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title fw-bold">Cancelar Empréstimo</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">Motivo do Cancelamento *</label>
                <textarea name="reason" class="form-control" rows="3" required minlength="5"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Voltar</button>
                <button type="submit" class="btn btn-danger">Confirmar Cancelamento</button>
            </div>
        </form>
    </div>
</div>

<?php
$epSimUrl = json_encode(url('/api/loans/' . $loan['id'] . '/early-payoff-simulate'));
$extraScripts = <<<HTML
<script>
(() => {
    const btn = document.getElementById('btnEpSim');
    if (!btn) return;
    const epUrl = {$epSimUrl};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    btn.addEventListener('click', async () => {
        const fd = new FormData();
        fd.append('_csrf_token', csrf);
        fd.append('discount_rate', document.getElementById('ep_discount').value);
        fd.append('payment_date', document.getElementById('ep_date').value);
        const box = document.getElementById('epSummaryBox');
        box.innerHTML = '<div class="text-muted">Simulando...</div>';
        const resp = await fetch(epUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
        const json = await resp.json();
        if (!json.ok) {
            box.innerHTML = '<div class="text-danger">' + (json.error || 'Erro') + '</div>';
            return;
        }
        const f = json.quote.formatted;
        const charges = (json.quote.fine_cents + json.quote.mora_cents) / 100;
        const chargesBr = 'R$ ' + charges.toLocaleString('pt-BR', { minimumFractionDigits: 2 });
        box.innerHTML =
            '<div class="row g-2">' +
                '<div class="col-6">Principal Aberto: <strong>' + f.remaining_principal + '</strong></div>' +
                '<div class="col-6">Juros a Pagar: <strong>' + f.payable_interest + '</strong></div>' +
                '<div class="col-6">Desconto Aplicado: <strong class="text-success">-' + f.discount + '</strong></div>' +
                '<div class="col-6">Multa + Mora: <strong>' + chargesBr + '</strong></div>' +
            '</div>' +
            '<hr class="my-2">' +
            '<div class="fs-5 fw-bold text-success">Valor Total para Quitação: ' + f.payoff_total + '</div>';
    });
})();
</script>
HTML;
?>
