<?php
$reportTypes = [
    'active_loans'          => 'Empréstimos Ativos',
    'finished_loans'        => 'Empréstimos Finalizados',
    'lent_amounts'          => 'Valores Emprestados',
    'received_amounts'      => 'Valores Recebidos',
    'interest_received'     => 'Juros e Encargos Recebidos',
    'upcoming_installments' => 'Parcelas a Vencer',
    'overdue_installments'  => 'Parcelas Atrasadas',
    'defaulting_clients'    => 'Clientes Inadimplentes',
    'cashflow'              => 'Fluxo de Caixa',
    'financial_result'      => 'Resultado Financeiro',
    'renegotiations'        => 'Histórico de Renegociações',
];
$exportBase = url('/reports?type=' . urlencode($type) . '&start_date=' . urlencode($startDate) . '&end_date=' . urlencode($endDate));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Relatórios Gerenciais</h1>
        <div class="text-muted small">Consultas por período com exportação direta para PDF e CSV.</div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e($exportBase . '&export=csv') ?>" class="btn btn-outline-success btn-sm"><i class="bi bi-filetype-csv me-1"></i>Exportar CSV</a>
        <a href="<?= e($exportBase . '&export=pdf') ?>" target="_blank" class="btn btn-primary btn-sm"><i class="bi bi-file-pdf me-1"></i>Exportar PDF</a>
    </div>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/reports')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Relatório</label>
                <select name="type" class="form-select">
                    <?php foreach ($reportTypes as $k => $lbl): ?>
                        <option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Data Inicial</label>
                <input type="date" name="start_date" class="form-control" value="<?= e($startDate) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Data Final</label>
                <input type="date" name="end_date" class="form-control" value="<?= e($endDate) ?>">
            </div>
            <div class="col-12 col-md-3 d-grid">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-play-fill me-1"></i>Gerar Relatório</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="xp-card-header">
        <div>
            <div class="fw-bold"><?= e($report['title']) ?></div>
            <div class="small text-muted">Período: <?= e($report['period']) ?></div>
        </div>
        <span class="badge bg-primary-subtle text-primary"><?= count($report['rows']) ?> registros</span>
    </div>
    <div class="table-responsive">
        <?php if (empty($report['rows'])): ?>
            <div class="xp-empty-state"><i class="bi bi-bar-chart"></i>Nenhum registro encontrado para este relatório no período selecionado.</div>
        <?php else: ?>
            <table class="table table-striped table-hover mb-0 small">
                <thead>
                    <tr>
                        <?php foreach ($report['headers'] as $h): ?>
                            <th><?= e($h) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['rows'] as $row): ?>
                        <tr>
                            <?php foreach ($row as $cell): ?>
                                <td><?= e($cell) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="xp-card-body border-top bg-light fw-semibold small">
        <?= e($report['summary']) ?>
    </div>
</div>
