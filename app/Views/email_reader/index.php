<?php $tab = 'emails'; $labels = \App\Controllers\EmailReaderController::STATUS; ?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="h4 fw-bold mb-1">Leitor de E-mails</h1>
        <p class="text-muted small">Notificações do PagBank. Nenhum pagamento entra no caixa sem a confirmação do administrador.</p>
    </div>
</div>
<?php require dirname(__DIR__) . '/charges/_tabs.php'; ?>

<?php if (!$ready): ?>
    <div class="alert alert-warning">O recebimento está desativado. Configure <code>pagbank_email</code> em <code>config/env.php</code>.</div>
<?php elseif (!$usesFetch && (!$stats['last_poll'] || strtotime($stats['last_poll']) < time() - 1800)): ?>
    <div class="alert alert-warning">O Gmail não faz contato há mais de 30 minutos. Confira o acionador no Google Apps Script.</div>
<?php endif; ?>

<?php if ($canFetch): ?>
    <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        <button type="button" class="btn btn-primary" id="fetch-emails" data-ticket="<?= e(url('/charges/emails/fetch-ticket')) ?>" data-import="<?= e(url('/charges/emails/import')) ?>">
            <i class="bi bi-envelope-arrow-down me-1"></i>Buscar e-mails agora
        </button>
        <span id="fetch-status" class="small" role="status">Com esta página aberta, a busca se repete a cada 5 minutos.</span>
    </div>
    <script>
    // Com esta página aberta, consulta sozinho a cada 5 minutos
    const INTERVAL = 5 * 60 * 1000;
    const KEY = 'credx-last-fetch';
    const remember = () => { try { sessionStorage.setItem(KEY, Date.now()); } catch (e) {} };
    const lastFetch = () => { try { return Number(sessionStorage.getItem(KEY)) || 0; } catch (e) { return Date.now(); } };
    setInterval(() => { if (Date.now() - lastFetch() >= INTERVAL) document.getElementById('fetch-emails').click(); }, 30000);
    document.getElementById('fetch-emails').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const background = !event.isTrusted;
        const status = document.getElementById('fetch-status');
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const post = async (url, fields) => {
            const body = new FormData();
            Object.entries({ ...fields, _csrf_token: token }).forEach(([k, v]) => body.append(k, v));
            const response = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', ...(background ? { 'X-CredX-Background': '1' } : {}) } });
            const data = await response.json();
            if (data.error) throw new Error(data.error);
            return data;
        };
        button.disabled = true;
        remember();
        status.textContent = 'Consultando o Gmail...';
        try {
            let { url } = await post(button.dataset.ticket, {});
            let found = 0;
            for (let round = 0; url && round < 10; round++) {
                let batch;
                try {
                    batch = await (await fetch(url, { credentials: 'omit' })).json();
                } catch (e) {
                    throw new Error('O Google não respondeu como esperado. Confira se o app da Web está publicado para “Qualquer pessoa”.');
                }
                if (batch.error) throw new Error(batch.error);
                const result = await post(button.dataset.import, batch);
                found += result.results.filter((r) => r.ok && !['JA_PROCESSADO', 'INVALIDO'].includes(r.status)).length;
                url = result.next_url;
            }
            status.textContent = found ? found + (found === 1 ? ' notificação nova.' : ' notificações novas.') : 'Nenhuma notificação nova.';
            if (found) setTimeout(() => location.reload(), 900);
        } catch (e) {
            status.textContent = e.message;
        }
        button.disabled = false;
    });
    </script>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach ([
        ['E-mails identificados', (int) $stats['total']],
        ['Conciliados', (int) $stats['reconciled']],
        ['Pendentes', (int) $stats['pending']],
        ['Divergências', (int) $stats['divergent']],
        ['Última leitura', format_datetime($stats['last_poll'])],
    ] as [$label, $value]): ?>
        <div class="col-6 col-lg"><div class="cx-card h-100"><div class="cx-card-body">
            <div class="text-muted small"><?= e($label) ?></div><div class="fw-bold fs-5"><?= e($value) ?></div>
        </div></div></div>
    <?php endforeach; ?>
</div>

<form method="get" action="<?= e(url('/charges/emails')) ?>" class="input-group mb-3" style="max-width: 420px;">
    <select name="status" class="form-select" aria-label="Situação">
        <option value="">Todas as situações</option>
        <?php foreach ($labels as $key => [$name]): ?>
            <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($name) ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-outline-primary">Filtrar</button>
</form>

<div class="cx-card mb-4">
    <?php if (!$items): ?>
        <div class="cx-empty-state"><i class="bi bi-envelope"></i>Nenhuma notificação encontrada.</div>
    <?php endif; ?>
    <?php foreach ($items as $n): [$name, $color] = $labels[$n['status']]; ?>
        <a href="<?= e(url('/charges/emails/' . $n['id'])) ?>" class="d-block p-3 border-bottom text-decoration-none text-body">
            <div class="d-flex justify-content-between gap-3">
                <div style="min-width: 0;">
                    <div class="fw-semibold text-truncate"><?= e($n['subject'] ?: '(sem assunto)') ?></div>
                    <div class="small text-muted text-truncate"><?= e($n['sender_email'] ?: 'Remetente ausente') ?></div>
                    <div class="small"><?= e($n['crx_code'] ?? 'Sem número de contrato') ?><?= $n['client_name'] ? ' — ' . e($n['client_name']) : '' ?></div>
                </div>
                <div class="text-end flex-shrink-0">
                    <div class="fw-bold"><?= $n['amount_cents'] !== null ? e(money_from_cents((int) $n['amount_cents'])) : '—' ?></div>
                    <div class="small text-muted"><?= e(format_datetime($n['received_at'])) ?></div>
                </div>
            </div>
            <span class="badge bg-<?= e($color) ?> mt-1"><?= e($name) ?></span>
            <?php if (!in_array($n['status'], ['CONCILIADO', 'AGUARDANDO_CONFIRMACAO'], true) && $n['status_reason'] !== ''): ?>
                <span class="small text-muted"><?= e($n['status_reason']) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>
<?php if ($page > 1 || $hasNext): ?>
    <nav class="d-flex justify-content-between mb-4">
        <?php if ($page > 1): ?><a href="<?= e(url('/charges/emails') . '?' . http_build_query(['status' => $status, 'page' => $page - 1])) ?>">Mais recentes</a><?php else: ?><span></span><?php endif; ?>
        <?php if ($hasNext): ?><a href="<?= e(url('/charges/emails') . '?' . http_build_query(['status' => $status, 'page' => $page + 1])) ?>">Mais antigas</a><?php endif; ?>
    </nav>
<?php endif; ?>

<?php if ($problems): ?>
    <h2 class="h6 fw-bold">Últimos erros e recusas</h2>
    <?php foreach ($problems as $log): ?>
        <div class="small border-bottom py-2"><span class="text-muted"><?= e(format_datetime($log['created_at'])) ?></span> — <?= e($log['details']) ?></div>
    <?php endforeach; ?>
<?php endif; ?>
