<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Renegociar Contrato <?= e($loan['loan_code']) ?></h1>
        <div class="text-muted small">Cliente: <?= e($loan['client_name']) ?> &bull; O histórico e pagamentos anteriores serão integralmente preservados.</div>
    </div>
    <a href="<?= e(url('/loans/' . $loan['id'])) ?>" class="btn btn-outline-secondary btn-sm">Voltar</a>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="xp-card">
            <div class="xp-card-header fw-bold">Composição da Dívida Atual</div>
            <div class="xp-card-body small">
                <dl class="row mb-0">
                    <dt class="col-7 text-muted">Parcelas em aberto</dt><dd class="col-5 text-end"><?= (int) $debt['open_installments_count'] ?></dd>
                    <dt class="col-7 text-muted">Principal pendente</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $debt['outstanding_principal_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Juros pendentes</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $debt['accrued_interest_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Multas apuradas</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $debt['accrued_fine_cents'])) ?></dd>
                    <dt class="col-7 text-muted">Juros de mora</dt><dd class="col-5 text-end"><?= e(money_from_cents((int) $debt['accrued_mora_cents'])) ?></dd>
                </dl>
                <hr>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold">Dívida Bruta Atual</span>
                    <span class="fs-5 fw-bold text-danger" id="grossDebtVal" data-cents="<?= (int) $debt['gross_debt_cents'] ?>">
                        <?= e(money_from_cents((int) $debt['gross_debt_cents'])) ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="xp-card">
            <div class="xp-card-header fw-bold">Novas Condições da Renegociação</div>
            <div class="xp-card-body">
                <form method="post" action="<?= e(url('/loans/' . $loan['id'] . '/renegotiate')) ?>" data-confirm="Confirmar renegociação e gerar novo contrato vinculado?" data-loading>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Desconto Concedido (R$)</label>
                            <input type="text" name="discount_amount" id="rn_discount" data-mask="money" class="form-control" value="0,00">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small fw-semibold">Entrada à Vista (R$)</label>
                            <input type="text" name="entry_amount" id="rn_entry" data-mask="money" class="form-control" value="0,00">
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label small fw-semibold">Meio da Entrada</label>
                            <select name="entry_payment_method" class="form-select">
                                <option value="pix">PIX</option>
                                <option value="cash">Dinheiro</option>
                                <option value="bank_transfer">Transferência</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <div class="alert alert-info py-2 small mb-0">
                                Novo Principal Renegociado estimado: <strong id="rnNewPrincipal"><?= e(money_from_cents((int) $debt['gross_debt_cents'])) ?></strong>
                            </div>
                        </div>

                        <div class="col-6">
                            <label class="form-label small fw-semibold">Nova Modalidade</label>
                            <select name="calculation_mode" class="form-select">
                                <option value="price">Tabela Price</option>
                                <option value="simple">Juros Simples</option>
                                <option value="sac">Sistema SAC</option>
                                <option value="custom">Personalizado</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Nova Taxa (% / período)</label>
                            <input type="number" step="0.0001" min="0" name="interest_rate" class="form-control" value="<?= e((string) $loan['interest_rate']) ?>" required>
                        </div>

                        <div class="col-4">
                            <label class="form-label small fw-semibold">Novas Parcelas</label>
                            <input type="number" min="1" max="360" name="installments_count" class="form-control" value="<?= (int) $loan['installments_count'] ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Periodicidade</label>
                            <select name="periodicity" class="form-select">
                                <option value="monthly" <?= $loan['periodicity'] === 'monthly' ? 'selected' : '' ?>>Mensal</option>
                                <option value="biweekly" <?= $loan['periodicity'] === 'biweekly' ? 'selected' : '' ?>>Quinzenal</option>
                                <option value="weekly" <?= $loan['periodicity'] === 'weekly' ? 'selected' : '' ?>>Semanal</option>
                                <option value="custom" <?= $loan['periodicity'] === 'custom' ? 'selected' : '' ?>>Personalizada</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">1º Vencimento</label>
                            <input type="date" name="first_due_date" class="form-control" value="<?= date('Y-m-d', strtotime('+1 month')) ?>" required>
                        </div>

                        <input type="hidden" name="custom_days" value="<?= (int) ($loan['custom_days'] ?? 30) ?>">
                        <input type="hidden" name="late_fee_rate" value="<?= e((string) $loan['late_fee_rate']) ?>">
                        <input type="hidden" name="daily_late_interest_rate" value="<?= e((string) $loan['daily_late_interest_rate']) ?>">
                        <input type="hidden" name="early_payoff_discount_rate" value="<?= e((string) $loan['early_payoff_discount_rate']) ?>">
                        <input type="hidden" name="payment_allocation_order" value="<?= e((string) $loan['payment_allocation_order']) ?>">

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Justificativa da Renegociação *</label>
                            <textarea name="justification" rows="2" class="form-control" minlength="5" required placeholder="Descreva o acordo realizado com o cliente..."></textarea>
                        </div>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-warning fw-semibold">Confirmar Renegociação</button>
                        <a href="<?= e(url('/loans/' . $loan['id'])) ?>" class="btn btn-light border">Cancelar</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$extraScripts = <<<HTML
<script>
(() => {
    const grossCents = Number(document.getElementById('grossDebtVal').dataset.cents || 0);
    const discEl = document.getElementById('rn_discount');
    const entEl = document.getElementById('rn_entry');
    const outEl = document.getElementById('rnNewPrincipal');
    const parseBrlCents = (val) => {
        const s = String(val || '0').replace(/[^\d,.-]/g, '').replace(/\./g, '').replace(',', '.');
        const n = parseFloat(s);
        return Number.isNaN(n) ? 0 : Math.round(n * 100);
    };
    const update = () => {
        const res = Math.max(0, grossCents - parseBrlCents(discEl.value) - parseBrlCents(entEl.value));
        outEl.textContent = 'R$ ' + (res / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 });
    };
    discEl.addEventListener('input', update);
    entEl.addEventListener('input', update);
})();
</script>
HTML;
?>
