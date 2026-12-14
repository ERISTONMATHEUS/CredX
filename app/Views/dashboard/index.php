<?php
$c = $metrics['cards'];
$charts = $metrics['charts'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Dashboard Financeiro</h1>
        <div class="text-muted small">Visão consolidada calculada em tempo real a partir do livro razão e parcelas.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/finance')) ?>" class="btn btn-outline-secondary btn-sm"><i class="bi bi-bank me-1"></i>Lançar no Caixa</a>
        <a href="<?= e(url('/clients/create')) ?>" class="btn btn-outline-primary btn-sm"><i class="bi bi-person-plus me-1"></i>Novo Cliente</a>
    </div>
</div>

<!-- 3 Cartões Prioritários (Desktop: 3 colunas; Mobile: Em Caixa destaque + A Receber e Em Atraso separados) -->
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-4">
        <div class="xp-kpi-card xp-kpi-green h-100">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <div class="xp-kpi-label">Em Caixa</div>
                    <div class="xp-kpi-value mt-1"><?= e(money_from_cents((int) $c['in_cash_cents'])) ?></div>
                </div>
                <span class="xp-kpi-icon"><i class="bi bi-wallet2"></i></span>
            </div>
            <div class="small text-muted">Dinheiro efetivamente disponível (entradas e saídas realizadas).</div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-lg-4">
        <div class="xp-kpi-card xp-kpi-yellow h-100">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <div class="xp-kpi-label">A Receber</div>
                    <div class="xp-kpi-value mt-1"><?= e(money_from_cents((int) $c['to_receive_cents'])) ?></div>
                </div>
                <span class="xp-kpi-icon"><i class="bi bi-hourglass-split"></i></span>
            </div>
            <div class="small text-muted">Parcelas futuras a vencer (já descontados pagamentos parciais).</div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-lg-4">
        <div class="xp-kpi-card xp-kpi-red h-100">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div>
                    <div class="xp-kpi-label">Em Atraso (<?= (int) $c['overdue_count'] ?> <?= (int) $c['overdue_count'] === 1 ? 'parcela' : 'parcelas' ?>)</div>
                    <div class="xp-kpi-value mt-1"><?= e(money_from_cents((int) $c['overdue_cents'])) ?></div>
                </div>
                <span class="xp-kpi-icon"><i class="bi bi-exclamation-triangle"></i></span>
            </div>
            <div class="small text-muted">Saldo pendente atualizado de parcelas vencidas.</div>
        </div>
    </div>
</div>

<!-- Segunda Área: Total Emprestado, Juros Recebidos e Resultado Financeiro (Desktop 3 cols, Mobile 2 cols) -->
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-4">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Total Emprestado</div>
            <div class="xp-mini-stat-value text-primary"><?= e(money_from_cents((int) $c['total_lent_cents'])) ?></div>
            <div class="small text-muted mt-1">Principal liberado</div>
        </div>
    </div>
    <div class="col-6 col-lg-4">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Juros Recebidos</div>
            <div class="xp-mini-stat-value" style="color: var(--xp-green);"><?= e(money_from_cents((int) $c['interest_received_cents'])) ?></div>
            <div class="small text-muted mt-1">+ Encargos: <?= e(money_from_cents((int) $c['charges_received_cents'])) ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-4">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Resultado Financeiro</div>
            <div class="xp-mini-stat-value <?= $c['financial_result_cents'] >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= e(money_from_cents((int) $c['financial_result_cents'])) ?>
            </div>
            <div class="small text-muted mt-1">Juros + Encargos − Despesas</div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Principal Recuperado</div>
            <div class="xp-mini-stat-value"><?= e(money_from_cents((int) $c['principal_recovered_cents'])) ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Empréstimos Ativos</div>
            <div class="xp-mini-stat-value"><?= (int) $c['active_loans_count'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Clientes Cadastrados</div>
            <div class="xp-mini-stat-value"><?= (int) $c['clients_count'] ?></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Empréstimos Finalizados</div>
            <div class="xp-mini-stat-value"><?= (int) $c['finished_loans_count'] ?></div>
        </div>
    </div>
</div>

<!-- Gráficos -->
<div class="row g-3 mb-4">
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold"><i class="bi bi-bar-chart me-2 text-primary"></i>Recebimentos Mensais (Principal vs Juros/Encargos)</span>
            </div>
            <div class="xp-card-body">
                <canvas id="chartReceipts" height="190"></canvas>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold"><i class="bi bi-graph-up-arrow me-2 text-primary"></i>Evolução Financeira (Liberações vs Resultado)</span>
            </div>
            <div class="xp-card-body">
                <canvas id="chartEvolution" height="190"></canvas>
            </div>
        </div>
    </div>
</div>

<!-- Listas Operacionais -->
<div class="row g-3 mb-4">
    <!-- Parcelas Atrasadas -->
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold text-danger"><i class="bi bi-exclamation-circle me-2"></i>Parcelas Atrasadas</span>
                <a href="<?= e(url('/installments?status=overdue')) ?>" class="btn btn-sm btn-outline-danger">Ver todas</a>
            </div>
            <div class="table-responsive">
                <?php if (empty($metrics['overdue_installments'])): ?>
                    <div class="xp-empty-state"><i class="bi bi-check-circle text-success"></i>Nenhuma parcela em atraso no momento.</div>
                <?php else: ?>
                    <table class="table table-hover mb-0 small">
                        <thead><tr><th>Cliente</th><th>Parc.</th><th>Venc.</th><th>Atraso</th><th class="text-end">Atualizado</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($metrics['overdue_installments'] as $inst): $ch = $inst['charges']; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($inst['client_name']) ?><div class="text-muted" style="font-size:0.72rem;"><?= e($inst['loan_code']) ?></div></td>
                                <td><?= (int) $inst['installment_number'] ?></td>
                                <td><?= e(format_date($inst['due_date'])) ?></td>
                                <td><span class="badge bg-danger-subtle text-danger border border-danger-subtle"><?= (int) $ch['days_overdue'] ?>d</span></td>
                                <td class="text-end fw-bold text-danger"><?= e(money_from_cents((int) $ch['total_updated_due_cents'])) ?></td>
                                <td class="text-end"><a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm btn-outline-primary">Receber</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Próximos Vencimentos -->
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold"><i class="bi bi-calendar-event me-2 text-warning"></i>Próximos Vencimentos</span>
                <a href="<?= e(url('/installments?status=upcoming')) ?>" class="btn btn-sm btn-outline-secondary">Ver todos</a>
            </div>
            <div class="table-responsive">
                <?php if (empty($metrics['upcoming_installments'])): ?>
                    <div class="xp-empty-state"><i class="bi bi-calendar-x"></i>Nenhuma parcela futura em aberto.</div>
                <?php else: ?>
                    <table class="table table-hover mb-0 small">
                        <thead><tr><th>Cliente</th><th>Parc.</th><th>Vencimento</th><th class="text-end">Saldo</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($metrics['upcoming_installments'] as $inst): $ch = $inst['charges']; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($inst['client_name']) ?><div class="text-muted" style="font-size:0.72rem;"><?= e($inst['loan_code']) ?></div></td>
                                <td><?= (int) $inst['installment_number'] ?></td>
                                <td><?= e(format_date($inst['due_date'])) ?></td>
                                <td class="text-end fw-semibold"><?= e(money_from_cents((int) $ch['base_remaining_cents'])) ?></td>
                                <td class="text-end"><a href="<?= e(url('/installments/' . $inst['id'])) ?>" class="btn btn-sm btn-outline-primary">Baixar</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Resumo de Empréstimos Ativos e Atividades Recentes -->
<div class="row g-3">
    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold"><i class="bi bi-briefcase me-2 text-primary"></i>Empréstimos Ativos</span>
                <a href="<?= e(url('/loans?status=active')) ?>" class="btn btn-sm btn-outline-secondary">Todos</a>
            </div>
            <div class="table-responsive">
                <?php if (empty($metrics['active_loans'])): ?>
                    <div class="xp-empty-state"><i class="bi bi-cash-stack"></i>Nenhum empréstimo ativo no momento.</div>
                <?php else: ?>
                    <table class="table table-hover mb-0 small">
                        <thead><tr><th>Contrato</th><th>Cliente</th><th>Progresso</th><th class="text-end">Principal</th></tr></thead>
                        <tbody>
                        <?php foreach ($metrics['active_loans'] as $ln): ?>
                            <tr>
                                <td><a href="<?= e(url('/loans/' . $ln['id'])) ?>" class="fw-semibold text-decoration-none"><?= e($ln['loan_code']) ?></a></td>
                                <td><?= e($ln['client_name']) ?></td>
                                <td><?= (int) $ln['paid_installments_count'] ?>/<?= (int) $ln['installments_count'] ?> pagas</td>
                                <td class="text-end fw-semibold"><?= e(money_from_cents((int) $ln['approved_amount_cents'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-6">
        <div class="xp-card h-100">
            <div class="xp-card-header">
                <span class="fw-bold"><i class="bi bi-clock-history me-2 text-primary"></i>Atividades Recentes no Caixa</span>
                <a href="<?= e(url('/finance')) ?>" class="btn btn-sm btn-outline-secondary">Extrato</a>
            </div>
            <div class="table-responsive">
                <?php if (empty($metrics['recent_transactions'])): ?>
                    <div class="xp-empty-state"><i class="bi bi-journal-text"></i>Nenhuma movimentação registrada ainda.</div>
                <?php else: ?>
                    <table class="table table-hover mb-0 small">
                        <thead><tr><th>Categoria</th><th>Descrição</th><th class="text-end">Valor</th></tr></thead>
                        <tbody>
                        <?php foreach ($metrics['recent_transactions'] as $tx): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= $tx['direction'] === 'in' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                        <?= e(tx_category_label($tx['category'])) ?>
                                    </span>
                                    <div class="text-muted" style="font-size:0.7rem;"><?= e(format_datetime($tx['occurred_at'])) ?></div>
                                </td>
                                <td><?= e($tx['description']) ?></td>
                                <td class="text-end fw-bold <?= $tx['direction'] === 'in' ? 'text-success' : 'text-danger' ?>">
                                    <?= $tx['direction'] === 'in' ? '+' : '-' ?><?= e(money_from_cents((int) $tx['amount_cents'])) ?>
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

<?php
$chartPayload = json_encode($charts, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
(() => {
    const data = {$chartPayload};
    const brl = (v) => 'R$ ' + Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2 });

    const ctx1 = document.getElementById('chartReceipts');
    if (ctx1 && window.Chart) {
        new Chart(ctx1, {
            type: 'bar',
            data: {
                labels: data.labels,
                datasets: [
                    { label: 'Principal Recuperado', data: data.principal, backgroundColor: '#2563EB', borderRadius: 6 },
                    { label: 'Juros e Encargos', data: data.interest, backgroundColor: '#15803D', borderRadius: 6 }
                ]
            },
            options: {
                responsive: true,
                plugins: { tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + brl(ctx.parsed.y) } } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }

    const ctx2 = document.getElementById('chartEvolution');
    if (ctx2 && window.Chart) {
        new Chart(ctx2, {
            type: 'line',
            data: {
                labels: data.labels,
                datasets: [
                    { label: 'Capital Liberado', data: data.disbursed, borderColor: '#1E3A8A', backgroundColor: 'rgba(30,58,138,0.08)', tension: 0.3, fill: true },
                    { label: 'Resultado Realizado', data: data.result, borderColor: '#15803D', backgroundColor: 'rgba(21,128,61,0.10)', tension: 0.3, fill: true }
                ]
            },
            options: {
                responsive: true,
                plugins: { tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + brl(ctx.parsed.y) } } },
                scales: { y: { beginAtZero: true } }
            }
        });
    }
})();
</script>
HTML;
?>
