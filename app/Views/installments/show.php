<?php
$ch = $installment['charges'];
[$stLbl, $stBg] = installment_status_label((string) $ch['effective_status']);
$canPay = ($installment['loan_status'] === 'active') && ($ch['total_updated_due_cents'] > 0);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="d-flex align-items-center gap-2">
            <h1 class="h4 fw-bold mb-0">Parcela <?= (int) $installment['installment_number'] ?>/<?= (int) $installment['installments_count'] ?> &bull; <?= e($installment['loan_code']) ?></h1>
            <span class="badge bg-<?= e($stBg) ?>"><?= e($stLbl) ?></span>
        </div>
        <div class="text-muted small">
            Cliente: <a href="<?= e(url('/clients/' . $installment['client_id'])) ?>"><?= e($installment['client_name']) ?></a> &bull;
            Vencimento: <strong><?= e(format_date($installment['due_date'])) ?></strong>
            <?php if ($ch['days_overdue'] > 0): ?><span class="text-danger fw-semibold">(<?= (int) $ch['days_overdue'] ?> dias em atraso)</span><?php endif; ?>
        </div>
    </div>
    <div class="d-flex gap-2">
        <?php if ($canPay && (current_user()['role'] ?? '') !== 'viewer'): ?>
        <form method="post" action="<?= e(url('/charges/store')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="installment_id" value="<?= (int) $installment['id'] ?>">
            <button class="btn btn-primary btn-sm">Gerar cobrança</button>
        </form>
        <?php endif; ?>
        <a href="<?= e(url('/loans/' . $installment['loan_id'])) ?>" class="btn btn-outline-secondary btn-sm">Ir para Contrato</a>
    </div>
</div>

<div class="row g-4">
    <!-- Composição Atualizada da Parcela -->
    <div class="col-12 col-lg-5">
        <div class="cx-card mb-3">
            <div class="cx-card-header fw-bold">Composição Atualizada do Saldo</div>
            <div class="cx-card-body small">
                <dl class="row mb-0">
                    <dt class="col-7 text-muted">Valor Original</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $installment['original_amount_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Principal Pendente</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $ch['remaining_principal_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Juros Pendentes</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $ch['remaining_interest_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Multa Pendente</dt><dd class="col-5 text-end text-danger"><?= e(money_from_cents((int) $ch['remaining_fine_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Mora Pendente</dt><dd class="col-5 text-end text-danger"><?= e(money_from_cents((int) $ch['remaining_mora_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Total Já Recebido</dt><dd class="col-5 text-end text-success"><?= e(money_from_cents((int) $installment['paid_total_cents'])) ?></dd>
                </dl>
                <hr>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold">Total Atualizado a Receber</span>
                    <span class="fs-5 fw-bold text-primary"><?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?></span>
                </div>
                <div class="text-muted mt-2" style="font-size:0.75rem;">
                    Ordem de abatimento do contrato: <strong><?= e($installment['payment_allocation_order']) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Formulário de Recebimento (Total ou Parcial) -->
    <div class="col-12 col-lg-7">
        <?php if ($canPay): ?>
        <div class="cx-card mb-4">
            <div class="cx-card-header fw-bold text-primary"><i class="bi bi-cash-coin me-2"></i>Registrar Recebimento (Total ou Parcial)</div>
            <div class="cx-card-body">
                <form method="post" action="<?= e(url('/installments/' . $installment['id'] . '/pay')) ?>" data-confirm="Confirma o registro deste recebimento no caixa?" data-loading>
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect_to" value="<?= e('/installments/' . $installment['id']) ?>">
                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Valor Recebido (R$) *</label>
                            <input type="text" name="amount" data-mask="money" class="form-control fw-bold" value="<?= e(money_from_cents((int) $ch['total_updated_due_cents'], false)) ?>" required>
                            <div class="form-text">Para pagamento parcial, informe valor menor que <?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?>.</div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Data do Pagamento *</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Meio de Pagamento</label>
                            <select name="payment_method" class="form-select">
                                <option value="pix">PIX</option>
                                <option value="cash">Dinheiro</option>
                                <option value="bank_transfer">Transferência</option>
                                <option value="card">Cartão</option>
                                <option value="boleto">Boleto</option>
                                <option value="other">Outro</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-5">
                            <label class="form-label small fw-semibold">Comprovante / Referência</label>
                            <input type="text" name="reference_code" class="form-control" placeholder="ID PIX / Recibo">
                        </div>
                        <div class="col-12 col-md-7">
                            <label class="form-label small fw-semibold">Observações</label>
                            <input type="text" name="notes" class="form-control">
                        </div>
                    </div>
                    <div class="mt-3">
                        <button type="submit" class="btn btn-success fw-semibold"><i class="bi bi-check2-circle me-1"></i>Confirmar Recebimento</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <!-- Histórico de Pagamentos da Parcela -->
        <div class="cx-card">
            <div class="cx-card-header fw-bold">Pagamentos Registrados nesta Parcela</div>
            <div class="table-responsive">
                <?php if (empty($payments)): ?>
                    <div class="cx-empty-state"><i class="bi bi-receipt"></i>Nenhum pagamento lançado para esta parcela.</div>
                <?php else: ?>
                    <table class="table table-sm mb-0 small">
                        <thead><tr><th>Código</th><th>Data</th><th>Rateio (Princ / Juros / Enc.)</th><th>Responsável</th><th class="text-end">Valor</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($payments as $p): ?>
                            <tr class="<?= $p['status'] === 'reversed' ? 'text-decoration-line-through text-muted' : '' ?>">
                                <td>
                                    <strong><?= e($p['payment_code']) ?></strong>
                                    <div class="text-muted"><?= e(payment_method_label($p['payment_method'])) ?></div>
                                </td>
                                <td><?= e(format_datetime($p['payment_date'])) ?></td>
                                <td>
                                    P: <?= e(money_from_cents((int) $p['allocated_principal_cents'])) ?> |
                                    J: <?= e(money_from_cents((int) $p['allocated_interest_cents'])) ?> |
                                    E: <?= e(money_from_cents((int) $p['allocated_fine_cents'] + (int) $p['allocated_mora_cents'])) ?>
                                </td>
                                <td><?= e($p['user_name'] ?? 'Sistema') ?></td>
                                <td class="text-end fw-bold"><?= e(money_from_cents((int) $p['amount_cents'])) ?></td>
                                <td class="text-end">
                                    <?php if ($p['status'] === 'confirmed'): ?>
                                    <form method="post" action="<?= e(url('/payments/' . $p['id'] . '/reverse')) ?>" class="d-inline" data-confirm="Deseja estornar contabilmente este pagamento?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="redirect_to" value="<?= e('/installments/' . $installment['id']) ?>">
                                        <input type="hidden" name="reason" value="Estorno administrativo solicitado na parcela">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Estornar</button>
                                    </form>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Estornado</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
