<?php $tab = 'charges'; $canWrite = (current_user()['role'] ?? '') !== 'viewer'; ?>
<h1 class="h4 fw-bold mb-1">Cobranças</h1>
<p class="text-muted small">Para criar uma cobrança, abra a parcela e toque em “Gerar cobrança”. No PagBank, use o número do contrato (CRX) como nome do produto do link, com o valor da parcela.</p>
<?php require __DIR__ . '/_tabs.php'; ?>

<form method="get" action="<?= e(url('/charges')) ?>" class="input-group mb-3" style="max-width: 460px;">
    <input type="search" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Contrato (CRX) ou cliente" aria-label="Buscar cobrança">
    <button class="btn btn-outline-primary">Buscar</button>
</form>

<?php if (!$charges): ?>
    <div class="cx-card"><div class="cx-empty-state"><i class="bi bi-receipt"></i>Nenhuma cobrança encontrada.</div></div>
<?php endif; ?>
<?php foreach ($charges as $c): ?>
    <?php
    [$label, $color] = match (true) {
        $c['status'] === 'cancelled'            => ['Cancelada', 'secondary'],
        $c['payment_status'] === 'reversed'     => ['Pagamento estornado', 'danger'],
        $c['status'] === 'paid'                 => ['Paga', 'success'],
        $c['installment_status'] === 'paid'     => ['Parcela já quitada', 'info'],
        default                                 => ['Em aberto', 'warning'],
    };
    ?>
    <div class="cx-card mb-3"><div class="cx-card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
                <strong class="fs-5 user-select-all"><?= e($c['charge_code']) ?></strong>
                <span class="badge bg-<?= e($color) ?> ms-1"><?= e($label) ?></span>
                <div><?= e($c['client_name']) ?></div>
                <a class="small" href="<?= e(url('/installments/' . $c['installment_id'])) ?>">Parcela <?= (int) $c['installment_number'] ?>/<?= (int) $c['installments_count'] ?></a>
            </div>
            <div class="text-sm-end">
                <div class="fw-bold fs-5"><?= e(money_from_cents((int) $c['expected_amount_cents'])) ?></div>
                <div class="text-muted small">Criada em <?= e(format_datetime($c['created_at'])) ?></div>
            </div>
        </div>
        <?php if ($c['status'] === 'pending' && $canWrite): ?>
            <form method="post" action="<?= e(url('/charges/' . $c['id'] . '/link')) ?>" class="input-group input-group-sm mt-3">
                <?= csrf_field() ?>
                <input type="url" name="payment_link" class="form-control" value="<?= e($c['payment_link']) ?>" placeholder="Cole aqui o link de pagamento (https://...)" aria-label="Link de pagamento">
                <button class="btn btn-outline-primary">Salvar link</button>
            </form>
            <form method="post" action="<?= e(url('/charges/' . $c['id'] . '/cancel')) ?>" class="mt-2" data-confirm="Cancelar esta cobrança? O link no PagBank precisa ser desativado separadamente.">
                <?= csrf_field() ?>
                <button class="btn btn-link btn-sm text-danger p-0">Cancelar cobrança</button>
            </form>
        <?php elseif ($c['payment_link']): ?>
            <a class="small text-break" href="<?= e($c['payment_link']) ?>" target="_blank" rel="noopener noreferrer"><?= e($c['payment_link']) ?></a>
        <?php endif; ?>
    </div></div>
<?php endforeach; ?>
