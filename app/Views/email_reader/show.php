<?php
$n = $notification;
$tab = 'emails';
[$stName, $stColor] = \App\Controllers\EmailReaderController::STATUS[$n['status']];
$money = static fn (string $key): ?string => isset($extracted[$key]) ? money_from_cents((int) $extracted[$key]) : null;
$groups = [
    'Pagamento' => [
        'Status no PagBank' => $extracted['status_text'] ?? null,
        'Valor bruto (subtotal)' => $money('amount_cents'),
        'Tarifa' => $money('fee_cents'),
        'Total líquido' => $money('net_cents'),
        'Produto' => $extracted['product'] ?? null,
        'Quantidade' => isset($extracted['quantity']) ? (string) $extracted['quantity'] : null,
        'Número do contrato' => $extracted['crx_code'] ?? null,
        'Identificador' => $extracted['pagbank_identifier'] ?? null,
        'Código da transação' => $extracted['external_id'] ?? null,
    ],
    'Pagador' => [
        'Nome' => $extracted['payer_name'] ?? null,
        'CPF/CNPJ' => $extracted['payer_document'] ?? null,
        'E-mail' => $extracted['buyer_email'] ?? null,
        'Banco' => $extracted['payer_bank'] ?? null,
    ],
    'E-mail' => [
        'Remetente' => $n['sender_email'],
        'Autenticação' => \App\Services\PagBank\PaymentNotificationValidator::authSummary((string) $n['auth_results']),
        'Recebido em' => format_datetime($n['received_at']),
        'Analisado em' => format_datetime($n['processed_at']),
        'Message-ID' => $n['rfc_message_id'] ?: $n['message_id'],
    ],
];
?>
<a href="<?= e(url('/charges/emails')) ?>" class="small">Voltar ao leitor</a>
<h1 class="h4 fw-bold mt-1 mb-1 text-break"><?= e($n['subject'] ?: '(sem assunto)') ?></h1>
<span class="badge bg-<?= e($stColor) ?> mb-2"><?= e($stName) ?></span>
<p class="text-muted small mb-4"><?= e($n['status_reason']) ?></p>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="cx-card mb-4">
            <div class="cx-card-header fw-bold">Cobrança correspondente</div>
            <div class="cx-card-body">
                <?php if ($charge): ?>
                    <div class="fw-bold"><?= e($charge['client_name']) ?></div>
                    <div class="mb-3"><a href="<?= e(url('/installments/' . $charge['installment_id'])) ?>"><?= e($charge['loan_code']) ?> — parcela <?= (int) $charge['installment_number'] ?>/<?= (int) $charge['installments_count'] ?></a>, vencimento <?= e(format_date($charge['due_date'])) ?></div>
                    <div class="row text-center g-2">
                        <div class="col-4"><div class="small text-muted">Esperado</div><strong><?= e(money_from_cents((int) $charge['expected_amount_cents'])) ?></strong></div>
                        <div class="col-4"><div class="small text-muted">Recebido</div><strong><?= e($money('amount_cents') ?? '—') ?></strong></div>
                        <div class="col-4"><div class="small text-muted"><?= $closed ? 'Saldo atual' : 'Saldo na data' ?></div><strong><?= e(money_from_cents((int) $charge['due_on_payment_cents'])) ?></strong></div>
                    </div>
                <?php else: ?>
                    <span class="text-muted">Nenhuma cobrança localizada.</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="cx-card mb-4">
            <div class="cx-card-header fw-bold">Conferência</div>
            <ul class="list-group list-group-flush">
                <?php foreach ($validation['checks'] as $c): ?>
                    <li class="list-group-item d-flex gap-2">
                        <i class="bi <?= $c['ok'] ? 'bi-check-circle-fill text-success' : ($c['blocking'] ? 'bi-x-circle-fill text-danger' : 'bi-exclamation-triangle-fill text-warning') ?>"></i>
                        <div style="min-width: 0;"><div class="fw-semibold small"><?= e($c['label']) ?><span class="visually-hidden"><?= $c['ok'] ? ': correto' : ': não atendido' ?></span></div><div class="small text-muted text-break"><?= e($c['detail']) ?></div></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <?php if ($closed): ?>
            <div class="alert alert-light border">
                <?= $n['status'] === 'CONCILIADO' ? 'Confirmado' : 'Rejeitado' ?> por <?= e($n['reviewer_name'] ?? 'usuário removido') ?> em <?= e(format_datetime($n['reviewed_at'])) ?>.
                <?php if ($n['payment_code']): ?>Pagamento <strong><?= e($n['payment_code']) ?></strong><?= $n['payment_status'] === 'reversed' ? ' (estornado depois)' : '' ?>.<?php endif; ?>
                <?php if ($n['review_note']): ?><div class="mt-1"><?= e($n['review_note']) ?></div><?php endif; ?>
            </div>
        <?php elseif ($isAdmin): ?>
            <div class="cx-card mb-4"><div class="cx-card-body">
                <?php if ($validation['can_confirm']): ?>
                    <p class="small">Será registrado o valor bruto.<?= ($extracted['fee_cents'] ?? 0) > 0 ? ' A tarifa de ' . e($money('fee_cents')) . ' não é lançada: registre-a como despesa no Financeiro, se for o caso.' : '' ?> Confira também no extrato do PagBank.</p>
                    <form method="post" action="<?= e(url('/charges/emails/' . $n['id'] . '/confirm')) ?>" data-confirm="Registrar este pagamento no caixa?">
                        <?= csrf_field() ?>
                        <?php if ($validation['needs_acknowledgement']): ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="acknowledge" value="1" id="ack" required>
                                <label class="form-check-label" for="ack">Estou ciente da divergência e quero registrar somente o valor recebido.</label>
                            </div>
                            <label class="form-label small" for="note">Justificativa</label>
                            <input class="form-control mb-3" name="note" id="note" minlength="5" maxlength="500" required>
                        <?php endif; ?>
                        <button class="btn btn-success w-100">Confirmar pagamento de <?= e($money('amount_cents')) ?></button>
                    </form>
                    <hr>
                <?php elseif ($n['status'] === 'AGUARDANDO_IDENTIFICACAO' && $options): ?>
                    <label class="form-label small" for="charge_id">De qual cobrança é este pagamento? Confira no extrato do PagBank antes de escolher.</label>
                    <form method="post" action="<?= e(url('/charges/emails/' . $n['id'] . '/associate')) ?>" class="mb-3">
                        <?= csrf_field() ?>
                        <select class="form-select mb-2" name="charge_id" id="charge_id" required>
                            <option value="">Escolha a cobrança</option>
                            <?php foreach ($options as $o): ?>
                                <option value="<?= (int) $o['id'] ?>"><?= e($o['client_name']) ?>, parcela <?= (int) $o['installment_number'] ?>/<?= (int) $o['installments_count'] ?>, <?= e(money_from_cents((int) $o['expected_amount_cents'])) ?>, vence <?= e(format_date($o['due_date'])) ?> (<?= e($o['charge_code']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary w-100">Associar</button>
                    </form>
                <?php elseif ($n['status'] === 'AGUARDANDO_IDENTIFICACAO'): ?>
                    <p class="small text-muted">Não há cobrança em aberto para associar. Abra a parcela, toque em “Gerar cobrança” e depois em “Avaliar novamente”.</p>
                <?php else: ?>
                    <p class="small text-muted">Itens obrigatórios não foram atendidos, então esta notificação não pode gerar pagamento.</p>
                <?php endif; ?>
                <form method="post" action="<?= e(url('/charges/emails/' . $n['id'] . '/reassess')) ?>" class="mb-3">
                    <?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm">Avaliar novamente</button>
                </form>
                <form method="post" action="<?= e(url('/charges/emails/' . $n['id'] . '/reject')) ?>" class="input-group input-group-sm">
                    <?= csrf_field() ?>
                    <input class="form-control" name="note" minlength="5" maxlength="500" required placeholder="Motivo para rejeitar" aria-label="Motivo para rejeitar">
                    <button class="btn btn-outline-danger">Rejeitar</button>
                </form>
            </div></div>
        <?php endif; ?>
    </div>

    <div class="col-12 col-lg-6">
        <div class="cx-card mb-4">
            <div class="cx-card-header fw-bold">Dados extraídos</div>
            <div class="cx-card-body">
                <?php foreach ($groups as $title => $fields): ?>
                    <div class="fw-semibold mb-2"><?= e($title) ?></div>
                    <dl class="row small mb-3">
                        <?php foreach ($fields as $label => $value): ?>
                            <dt class="col-5 text-muted fw-normal"><?= e($label) ?></dt>
                            <dd class="col-7 text-break mb-1"><?= e($value !== null && $value !== '' ? $value : 'Não encontrado') ?></dd>
                        <?php endforeach; ?>
                    </dl>
                <?php endforeach; ?>
                <p class="small text-muted mb-0">O texto completo do e-mail não é guardado. Ele continua no Gmail.</p>
            </div>
        </div>
        <div class="cx-card">
            <div class="cx-card-header fw-bold">Histórico do processamento</div>
            <div class="cx-card-body small">
                <?php foreach ($logs as $log): ?>
                    <div><span class="text-muted"><?= e(format_datetime($log['created_at'])) ?></span> <?= e(\App\Controllers\EmailReaderController::STATUS[$log['event']][0] ?? $log['event']) ?><?= $log['details'] !== '' ? ': ' . e($log['details']) : '' ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
