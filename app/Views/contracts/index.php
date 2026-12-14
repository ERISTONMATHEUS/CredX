<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Contratos</h1>
        <div class="text-muted small">Versionamento de instrumentos contratuais em PDF e controle de assinatura.</div>
    </div>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/contracts')) ?>" class="row g-2">
            <div class="col-12 col-md-10">
                <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Buscar por código do contrato, empréstimo ou cliente...">
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary">Buscar</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($contracts)): ?>
            <div class="xp-empty-state"><i class="bi bi-file-earmark-text"></i>Nenhum contrato gerado ainda. Os contratos são gerados a partir de cada empréstimo.</div>
        <?php else: ?>
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Contrato</th>
                        <th>Empréstimo</th>
                        <th>Cliente</th>
                        <th>Versão</th>
                        <th>Assinatura</th>
                        <th>Gerado em</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($contracts as $ct): ?>
                    <tr>
                        <td class="fw-bold"><?= e($ct['contract_code']) ?></td>
                        <td><a href="<?= e(url('/loans/' . $ct['loan_id'])) ?>"><?= e($ct['loan_code']) ?></a></td>
                        <td><?= e($ct['client_name']) ?></td>
                        <td><span class="badge bg-light text-dark border">v<?= (int) $ct['version'] ?></span></td>
                        <td>
                            <?php if ($ct['signature_status'] === 'signed'): ?>
                                <span class="badge bg-success">Assinado</span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning border border-warning-subtle">Sem assinatura validada</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_datetime($ct['generated_at'])) ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('/contracts/' . $ct['id'])) ?>" class="btn btn-sm btn-outline-primary">Visualizar</a>
                            <a href="<?= e(url('/contracts/' . $ct['id'] . '/pdf')) ?>" target="_blank" class="btn btn-sm btn-primary"><i class="bi bi-file-pdf me-1"></i>PDF</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
