<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Configurações do Sistema</h1>
        <div class="text-muted small">Dados institucionais, padrões contratuais sugeridos e preparação para integrações.</div>
    </div>
</div>

<form method="post" action="<?= e(url('/settings/update')) ?>" data-loading>
    <?= csrf_field() ?>
    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="cx-card h-100">
                <div class="cx-card-header fw-bold">Dados da Operação / Credor</div>
                <div class="cx-card-body">
                    <div class="mb-3"><label class="form-label small fw-semibold">Nome / Razão Social</label><input type="text" name="company_name" class="form-control" value="<?= e($settings['company_name'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label small fw-semibold">CPF / CNPJ</label><input type="text" name="company_document" class="form-control" value="<?= e($settings['company_document'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label small fw-semibold">Cidade / UF (Foro)</label><input type="text" name="company_city" class="form-control" value="<?= e($settings['company_city'] ?? '') ?>"></div>
                    <div class="mb-3"><label class="form-label small fw-semibold">Endereço Comercial</label><input type="text" name="company_address" class="form-control" value="<?= e($settings['company_address'] ?? '') ?>"></div>
                    <div class="mb-0"><label class="form-label small fw-semibold">Telefone / Contato</label><input type="text" name="company_phone" class="form-control" value="<?= e($settings['company_phone'] ?? '') ?>"></div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="cx-card mb-4">
                <div class="cx-card-header fw-bold">Sugestões Padrão para Novos Contratos (Editáveis por Operação)</div>
                <div class="cx-card-body">
                    <div class="row g-3">
                        <div class="col-4"><label class="form-label small fw-semibold">Multa Atraso (%)</label><input type="number" step="0.0001" name="default_late_fee_rate" class="form-control" value="<?= e($settings['default_late_fee_rate'] ?? '0.0000') ?>"></div>
                        <div class="col-4"><label class="form-label small fw-semibold">Mora ao Dia (%)</label><input type="number" step="0.0001" name="default_daily_mora_rate" class="form-control" value="<?= e($settings['default_daily_mora_rate'] ?? '0.0000') ?>"></div>
                        <div class="col-4"><label class="form-label small fw-semibold">Desc. Quitação (%)</label><input type="number" step="0.0001" name="default_early_payoff_discount_rate" class="form-control" value="<?= e($settings['default_early_payoff_discount_rate'] ?? '0.0000') ?>"></div>
                    </div>
                </div>
            </div>

            <div class="cx-card">
                <div class="cx-card-header fw-bold">Expansões Futuras (WhatsApp e Assinatura Eletrônica)</div>
                <div class="cx-card-body">
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Integração WhatsApp</label>
                            <select name="whatsapp_integration_enabled" class="form-select">
                                <option value="0" <?= ($settings['whatsapp_integration_enabled'] ?? '0') === '0' ? 'selected' : '' ?>>Desativada (Manual)</option>
                                <option value="1" <?= ($settings['whatsapp_integration_enabled'] ?? '0') === '1' ? 'selected' : '' ?>>Preparada / Habilitada</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Assinatura Eletrônica</label>
                            <select name="esignature_provider" class="form-select">
                                <option value="none" <?= ($settings['esignature_provider'] ?? 'none') === 'none' ? 'selected' : '' ?>>Nenhuma (Física/PDF)</option>
                                <option value="clicksign" <?= ($settings['esignature_provider'] ?? '') === 'clicksign' ? 'selected' : '' ?>>Clicksign (Futuro)</option>
                                <option value="zapsign" <?= ($settings['esignature_provider'] ?? '') === 'zapsign' ? 'selected' : '' ?>>ZapSign (Futuro)</option>
                                <option value="d4sign" <?= ($settings['esignature_provider'] ?? '') === 'd4sign' ? 'selected' : '' ?>>D4Sign (Futuro)</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="cx-card">
                <div class="cx-card-header fw-bold">Cláusulas Padrão dos Contratos (uma por linha)</div>
                <div class="cx-card-body">
                    <textarea name="contract_default_clauses_text" rows="7" class="form-control"><?= e($clausesText) ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="mt-4">
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i>Salvar Configurações</button>
    </div>
</form>

<div class="cx-card mt-4">
    <div class="cx-card-header fw-bold">Backup dos Dados</div>
    <div class="cx-card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div class="text-muted small">Baixe uma cópia completa do banco e guarde fora do servidor. O arquivo contém dados pessoais dos clientes.</div>
        <form method="post" action="<?= e(url('/settings/backup')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-download me-1"></i>Baixar backup</button>
        </form>
    </div>
</div>
