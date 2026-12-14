<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0"><?= e($contract['contract_code']) ?> (Versão <?= (int) $contract['version'] ?>)</h1>
        <div class="text-muted small">Operação: <a href="<?= e(url('/loans/' . $contract['loan_id'])) ?>"><?= e($contract['loan_code']) ?></a> &bull; Cliente: <?= e($contract['client_name']) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('/contracts/' . $contract['id'] . '/pdf')) ?>" target="_blank" class="btn btn-primary btn-sm"><i class="bi bi-file-pdf me-1"></i>Baixar / Abrir PDF</a>
        <a href="<?= e(url('/contracts')) ?>" class="btn btn-outline-secondary btn-sm">Voltar</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="xp-card">
            <div class="xp-card-body">
                <?= $contract['rendered_html'] ?>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="xp-card mb-3">
            <div class="xp-card-header fw-bold">Status de Assinatura Eletrônica</div>
            <div class="xp-card-body small">
                <p class="mb-2">
                    Situação atual:
                    <?php if ($contract['signature_status'] === 'signed'): ?>
                        <span class="badge bg-success">Assinatura Confirmada</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning border">Não Assinado</span>
                    <?php endif; ?>
                </p>
                <p class="text-muted mb-0">
                    Arquitetura preparada para integração futura com provedores de assinatura eletrônica. Nenhum contrato é marcado como assinado sem confirmação válida.
                </p>
            </div>
        </div>

        <div class="xp-card">
            <div class="xp-card-header fw-bold">Gerar Nova Versão com Cláusulas Editadas</div>
            <div class="xp-card-body">
                <form method="post" action="<?= e(url('/loans/' . $contract['loan_id'] . '/contracts/regenerate')) ?>" data-loading>
                    <?= csrf_field() ?>
                    <label class="form-label small fw-semibold">Cláusulas (uma por linha)</label>
                    <textarea name="clauses_text" rows="8" class="form-control form-control-sm mb-3"><?= e(implode("\n", $clauses)) ?></textarea>
                    <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                        <i class="bi bi-plus-circle me-1"></i>Gerar Nova Versão (v<?= (int) $contract['version'] + 1 ?>)
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
