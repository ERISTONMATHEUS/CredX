<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Novo Empréstimo &amp; Simulador Financeiro</h1>
        <div class="text-muted small">Simule juros, parcelas e memória de cálculo antes de aprovar. Saldo em caixa: <strong class="text-success"><?= e(money_from_cents((int) $cashBalanceCents)) ?></strong></div>
    </div>
    <a href="<?= e(url('/loans')) ?>" class="btn btn-outline-secondary btn-sm">Voltar</a>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="cx-card">
            <div class="cx-card-header fw-bold">Dados da Operação</div>
            <div class="cx-card-body">
                <form method="post" action="<?= e(url('/loans/store')) ?>" id="loanForm" data-loading>
                    <?= csrf_field() ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="client_search">1. Cliente *</label>
                            <input type="hidden" name="client_id" id="client_id" value="<?= $client ? (int) $client['id'] : '' ?>">
                            <div class="position-relative">
                                <input type="text" id="client_search" class="form-control" autocomplete="off" required
                                       role="combobox" aria-expanded="false" aria-controls="client_results" aria-autocomplete="list"
                                       placeholder="Digite nome, CPF ou contrato" value="<?= $client ? e($client['full_name'] . ' (' . format_cpf($client['cpf']) . ')') : '' ?>">
                                <div id="client_results" class="list-group shadow position-absolute w-100 mt-1" role="listbox" aria-label="Clientes encontrados" style="display:none; z-index:1010; max-height:300px; overflow-y:auto;"></div>
                            </div>
                            <div class="form-text" id="client_hint" aria-live="polite">A busca começa com 3 caracteres. <a href="<?= e(url('/clients/create')) ?>">Cadastrar cliente</a></div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label small fw-semibold" for="sim_principal">Valor do Empréstimo (R$) *</label>
                            <input type="text" name="approved_amount" id="sim_principal" data-mask="money" class="form-control" value="<?= e(old('approved_amount', '1.000,00')) ?>" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label small fw-semibold">Modalidade de Cálculo *</label>
                            <select name="calculation_mode" id="sim_mode" class="form-select">
                                <option value="price" <?= old('calculation_mode', 'price') === 'price' ? 'selected' : '' ?>>Tabela Price (Parcelas Fixas)</option>
                                <option value="simple" <?= old('calculation_mode') === 'simple' ? 'selected' : '' ?>>Juros Simples</option>
                                <option value="sac" <?= old('calculation_mode') === 'sac' ? 'selected' : '' ?>>Sistema SAC (Decrescente)</option>
                                <option value="custom" <?= old('calculation_mode') === 'custom' ? 'selected' : '' ?>>Cálculo Personalizado</option>
                            </select>
                        </div>
                        <?php $byTotal = old('interest_type', 'rate') === 'total'; ?>
                        <div class="col-12">
                            <span class="form-label small fw-semibold d-block">Como deseja informar os juros? *</span>
                            <div class="btn-group w-100" role="group" aria-label="Como informar os juros">
                                <input type="radio" class="btn-check" name="interest_type" id="by_rate" value="rate" <?= $byTotal ? '' : 'checked' ?>>
                                <label class="btn btn-outline-primary" for="by_rate">Juros em %</label>
                                <input type="radio" class="btn-check" name="interest_type" id="by_total" value="total" <?= $byTotal ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="by_total">Valor a receber (R$)</label>
                            </div>
                        </div>
                        <div class="col-12" id="rateWrap"<?= $byTotal ? ' style="display:none;"' : '' ?>>
                            <label class="form-label small fw-semibold" for="sim_rate" id="rateLabel">Taxa de Juros (% por período) *</label>
                            <input type="number" step="0.0001" min="0" name="interest_rate" id="sim_rate" class="form-control" value="<?= e(old('interest_rate', '5.00')) ?>">
                        </div>
                        <div class="col-12" id="totalWrap"<?= $byTotal ? '' : ' style="display:none;"' ?>>
                            <label class="form-label small fw-semibold" for="sim_total">Valor total que deseja receber (R$) *</label>
                            <input type="text" name="total_receivable" id="sim_total" data-mask="money" class="form-control" value="<?= e(old('total_receivable')) ?>" placeholder="Ex: 1.300,00">
                            <div class="form-text">Soma de todas as parcelas: o valor emprestado mais os juros.</div>
                        </div>
                        <div class="col-12" id="interestInfo" style="display:none;" aria-live="polite"></div>

                        <div class="col-4">
                            <label class="form-label small fw-semibold">Qtd. Parcelas *</label>
                            <input type="number" min="1" max="360" name="installments_count" id="sim_count" class="form-control" value="<?= e(old('installments_count', '6')) ?>" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Periodicidade</label>
                            <select name="periodicity" id="sim_periodicity" class="form-select">
                                <option value="monthly" <?= old('periodicity', 'monthly') === 'monthly' ? 'selected' : '' ?>>Mensal</option>
                                <option value="biweekly" <?= old('periodicity') === 'biweekly' ? 'selected' : '' ?>>Quinzenal (15d)</option>
                                <option value="weekly" <?= old('periodicity') === 'weekly' ? 'selected' : '' ?>>Semanal (7d)</option>
                                <option value="custom" <?= old('periodicity') === 'custom' ? 'selected' : '' ?>>Personalizada</option>
                            </select>
                        </div>
                        <div class="col-4" id="customDaysWrap" style="display:none;">
                            <label class="form-label small fw-semibold">Dias / período</label>
                            <input type="number" min="1" name="custom_days" id="sim_custom_days" class="form-control" value="<?= e(old('custom_days', '30')) ?>">
                        </div>

                        <div class="col-12" id="customInstallmentWrap" style="display:none;">
                            <label class="form-label small fw-semibold">Valor Fixo da Parcela Negociada (opcional no modo personalizado)</label>
                            <input type="text" name="custom_installment" id="sim_custom_installment" data-mask="money" class="form-control" value="<?= e(old('custom_installment', '')) ?>" placeholder="Ex: 220,00 (deixe vazio para taxa total fixa)">
                        </div>

                        <div class="col-6">
                            <label class="form-label small fw-semibold">Data da Contratação</label>
                            <input type="date" name="contract_date" class="form-control" value="<?= e(old('contract_date', date('Y-m-d'))) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Data da 1ª Parcela</label>
                            <input type="date" name="first_due_date" id="sim_first_due" class="form-control" value="<?= e(old('first_due_date', date('Y-m-d', strtotime('+1 month')))) ?>" required>
                        </div>

                        <div class="col-12"><hr class="my-1"><span class="small fw-bold text-primary text-uppercase">Encargos e Regras Contratuais (Configuráveis)</span></div>

                        <div class="col-4">
                            <label class="form-label small fw-semibold">Multa Atraso (%)</label>
                            <input type="number" step="0.0001" min="0" name="late_fee_rate" class="form-control" value="<?= e(old('late_fee_rate', $settings['default_late_fee_rate'] ?? '0.00')) ?>">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Mora ao Dia (%)</label>
                            <input type="number" step="0.0001" min="0" name="daily_late_interest_rate" class="form-control" value="<?= e(old('daily_late_interest_rate', $settings['default_daily_mora_rate'] ?? '0.00')) ?>">
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Desc. Quitação (%)</label>
                            <input type="number" step="0.0001" min="0" max="100" name="early_payoff_discount_rate" class="form-control" value="<?= e(old('early_payoff_discount_rate', $settings['default_early_payoff_discount_rate'] ?? '0.00')) ?>">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Ordem de Abatimento nos Pagamentos</label>
                            <select name="payment_allocation_order" class="form-select">
                                <option value="fine_mora_interest_principal" selected>Multa → Mora → Juros → Principal</option>
                                <option value="interest_fine_mora_principal">Juros → Multa → Mora → Principal</option>
                                <option value="principal_first">Principal → Juros → Multa → Mora</option>
                            </select>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-semibold">Observações</label>
                            <textarea name="notes" rows="2" class="form-control"><?= e(old('notes')) ?></textarea>
                        </div>

                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="approve_now" value="1" id="approveNow" checked>
                                <label class="form-check-label small fw-semibold" for="approveNow">
                                    Aprovar operação e gerar parcelas imediatamente (a liberação do dinheiro continuará exigindo formalização prévia)
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 d-flex flex-wrap gap-2">
                        <button type="button" id="btnSimulate" class="btn btn-outline-primary">
                            <i class="bi bi-calculator me-1"></i>Simular Cronograma
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check2-circle me-1"></i>Salvar Operação
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Resultado da Simulação -->
    <div class="col-12 col-lg-6">
        <div class="cx-card h-100">
            <div class="cx-card-header">
                <span class="fw-bold"><i class="bi bi-table me-2 text-primary"></i>Simulação e Memória de Cálculo</span>
            </div>
            <div class="cx-card-body" id="simResultBody">
                <div class="cx-empty-state">
                    <i class="bi bi-calculator"></i>
                    Clique em <strong>Simular Cronograma</strong> para visualizar juros, valor total e cada parcela antes de salvar.
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$simUrl = json_encode(url('/api/loans/simulate'));
$clientUrl = json_encode(url('/api/clients/search'));
$extraScripts = <<<HTML
<script>
(() => {
    const simUrl = {$simUrl};
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const modeSel = document.getElementById('sim_mode');
    const perSel = document.getElementById('sim_periodicity');
    const customDaysWrap = document.getElementById('customDaysWrap');
    const customInstWrap = document.getElementById('customInstallmentWrap');

    const toggleFields = () => {
        customDaysWrap.style.display = perSel.value === 'custom' ? 'block' : 'none';
        const byTotal = document.getElementById('by_total').checked;
        customInstWrap.style.display = modeSel.value === 'custom' && !byTotal ? 'block' : 'none';
        document.getElementById('rateWrap').style.display = byTotal ? 'none' : 'block';
        document.getElementById('totalWrap').style.display = byTotal ? 'block' : 'none';
        document.getElementById('sim_rate').required = !byTotal;
        document.getElementById('sim_total').required = byTotal;
        document.getElementById('rateLabel').textContent = modeSel.value === 'custom' ? 'Taxa de Juros (% sobre o total) *' : 'Taxa de Juros (% por período) *';
    };
    modeSel.addEventListener('change', toggleFields);
    perSel.addEventListener('change', toggleFields);
    document.querySelectorAll('[name="interest_type"]').forEach((el) => el.addEventListener('change', toggleFields));
    toggleFields();

    const info = document.getElementById('interestInfo');
    let lastRun = 0;
    const runSim = async () => {
        const run = ++lastRun;
        info.style.display = 'none';
        const body = document.getElementById('simResultBody');
        body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary"></div><div class="small text-muted mt-2">Calculando cronograma...</div></div>';
        const fd = new FormData();
        fd.append('_csrf_token', csrf);
        fd.append('principal', document.getElementById('sim_principal').value);
        fd.append('interest_type', document.getElementById('by_total').checked ? 'total' : 'rate');
        fd.append('total_receivable', document.getElementById('sim_total').value);
        fd.append('interest_rate', document.getElementById('sim_rate').value);
        fd.append('calculation_mode', modeSel.value);
        fd.append('installments_count', document.getElementById('sim_count').value);
        fd.append('periodicity', perSel.value);
        fd.append('custom_days', document.getElementById('sim_custom_days').value);
        fd.append('first_due_date', document.getElementById('sim_first_due').value);
        fd.append('custom_installment', document.getElementById('sim_custom_installment').value);

        try {
            const resp = await fetch(simUrl, { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
            const json = await resp.json();
            if (run !== lastRun) return;
            if (!json.ok) {
                body.innerHTML = '<div class="alert alert-danger mb-0">' + (json.error || 'Erro ao simular.') + '</div>';
                return;
            }
            const s = json.simulation;
            const perPeriod = s.calculation_mode !== 'custom';
            const rateText = perPeriod ? s.formatted.rate + ' por período' : s.formatted.total_rate + ' sobre o valor emprestado';
            info.innerHTML = '<div class="p-2 rounded border bg-light small">Juros calculados: <strong>' + s.formatted.total_interest + '</strong> (' + rateText + '). Total a receber: <strong>' + s.formatted.total_amount + '</strong>.</div>';
            info.style.display = 'block';
            let rowsHtml = '';
            s.installments.forEach((r) => {
                rowsHtml += '<tr>' +
                    '<td>' + r.installment_number + '</td>' +
                    '<td>' + r.due_date_br + '</td>' +
                    '<td>' + r.principal_br + '</td>' +
                    '<td>' + r.interest_br + '</td>' +
                    '<td class="fw-bold">' + r.amount_br + '</td>' +
                    '<td class="text-muted">' + r.balance_after_br + '</td>' +
                    '</tr>';
            });

            body.innerHTML =
                '<div class="row g-2 mb-3">' +
                    '<div class="col-4"><div class="p-2 bg-light rounded border text-center"><div class="small text-muted">Valor emprestado</div><div class="fw-bold">' + s.formatted.principal + '</div></div></div>' +
                    '<div class="col-4"><div class="p-2 bg-light rounded border text-center"><div class="small text-muted">Juros Totais</div><div class="fw-bold text-primary">' + s.formatted.total_interest + '</div></div></div>' +
                    '<div class="col-4"><div class="p-2 bg-light rounded border text-center"><div class="small text-muted">Total a receber</div><div class="fw-bold text-success">' + s.formatted.total_amount + '</div></div></div>' +
                '</div>' +
                '<div class="small mb-3">Taxa de juros: <strong>' + rateText + '</strong>' + (perPeriod ? ' (' + s.formatted.total_rate + ' no total)' : '') + '</div>' +
                '<div class="alert alert-light border small mb-3"><strong>Fórmula:</strong> ' + (s.memory.formula || '') + '<br><strong>Arredondamento:</strong> ' + (s.memory.rounding_rule || '') + '</div>' +
                '<div class="table-responsive" style="max-height:420px;">' +
                    '<table class="table table-sm table-striped small mb-0">' +
                        '<thead><tr><th>#</th><th>Venc.</th><th>Principal</th><th>Juros</th><th>Parcela</th><th>Saldo</th></tr></thead>' +
                        '<tbody>' + rowsHtml + '</tbody>' +
                    '</table>' +
                '</div>';
        } catch (err) {
            body.innerHTML = '<div class="alert alert-danger mb-0">Falha de comunicação com o servidor.</div>';
        }
    };

    document.getElementById('btnSimulate').addEventListener('click', runSim);

    // Recalcula ao sair de cada campo, sem precisar tocar em Simular
    document.getElementById('loanForm').addEventListener('change', (ev) => {
        if (!ev.target.matches('[id^="sim_"], [name="interest_type"]')) return;
        if (document.getElementById('by_total').checked && document.getElementById('sim_total').value.trim() === '') {
            lastRun++;
            info.style.display = 'none';
            document.getElementById('simResultBody').innerHTML = '<div class="cx-empty-state"><i class="bi bi-calculator"></i>Informe o valor que deseja receber para ver os juros e as parcelas.</div>';
            return;
        }
        runSim();
    });
})();

// Campo Cliente: busca por nome, CPF ou contrato a partir de 3 caracteres
(() => {
    const MIN = 3;
    const input = document.getElementById('client_search');
    const hidden = document.getElementById('client_id');
    const list = document.getElementById('client_results');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    let timer = 0, request = null, items = [], active = -1;

    const validate = () => input.setCustomValidity(input.value.trim() !== '' && hidden.value === '' ? 'Escolha um cliente da lista.' : '');
    const close = () => {
        list.style.display = 'none';
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const open = () => {
        list.style.display = 'block';
        input.setAttribute('aria-expanded', 'true');
    };
    const message = (text) => {
        items = [];
        list.replaceChildren();
        const el = document.createElement('div');
        el.className = 'list-group-item small text-muted';
        el.textContent = text;
        list.append(el);
        open();
    };
    const choose = (c) => {
        hidden.value = c.id;
        input.value = c.name + ' (' + c.cpf + ')';
        validate();
        close();
    };
    const highlight = (i) => {
        active = i;
        items.forEach((it, k) => {
            it.el.classList.toggle('active', k === i);
            it.el.setAttribute('aria-selected', k === i ? 'true' : 'false');
        });
        if (items[i]) {
            items[i].el.scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', items[i].el.id);
        }
    };
    const show = (json) => {
        if (!json.clients.length) {
            message('Nenhum cliente encontrado.');
            return;
        }
        list.replaceChildren();
        items = json.clients.map((c, i) => {
            const el = document.createElement('button');
            el.type = 'button';
            el.id = 'client_option_' + i;
            el.tabIndex = -1;
            el.className = 'list-group-item list-group-item-action py-2';
            el.setAttribute('role', 'option');
            const name = document.createElement('div');
            name.className = 'fw-semibold';
            name.textContent = c.name;
            const info = document.createElement('div');
            info.className = 'small';
            info.textContent = 'CPF ' + c.cpf + (c.contract ? ' | Contrato ' + c.contract : '');
            el.append(name, info);
            el.addEventListener('mousedown', (ev) => ev.preventDefault());
            el.addEventListener('click', () => choose(c));
            list.append(el);
            return { el, c };
        });
        if (json.more) {
            const el = document.createElement('div');
            el.className = 'list-group-item small text-muted';
            el.textContent = 'Há mais resultados. Continue digitando para refinar.';
            list.append(el);
        }
        active = -1;
        open();
    };
    const search = async (term) => {
        request = new AbortController();
        const mine = request;
        const fd = new FormData();
        fd.append('_csrf_token', csrf);
        fd.append('q', term);
        try {
            const resp = await fetch({$clientUrl}, { method: 'POST', body: fd, signal: mine.signal, headers: { 'Accept': 'application/json' } });
            const json = await resp.json();
            if (mine === request) json.ok ? show(json) : message(json.error || 'Não foi possível buscar.');
        } catch (err) {
            if (mine === request && err.name !== 'AbortError') message('Não foi possível buscar. Recarregue a página e tente de novo.');
        }
    };

    input.addEventListener('input', () => {
        hidden.value = '';
        validate();
        clearTimeout(timer);
        request?.abort();
        request = null;
        items = [];
        close();
        const term = input.value.trim();
        if (term.length >= MIN) timer = setTimeout(() => search(term), 250);
    });
    // Com um cliente escolhido, tocar no campo seleciona tudo para digitar outro
    ['focus', 'click'].forEach((type) => input.addEventListener(type, () => { if (hidden.value !== '') input.select(); }));
    input.addEventListener('blur', close);
    input.addEventListener('keydown', (ev) => {
        const visible = list.style.display !== 'none' && items.length > 0;
        if (ev.key === 'Enter') {
            ev.preventDefault();
            if (visible) choose(items[Math.max(active, 0)].c);
        } else if (visible && (ev.key === 'ArrowDown' || ev.key === 'ArrowUp')) {
            ev.preventDefault();
            const step = ev.key === 'ArrowDown' ? 1 : -1;
            highlight((active + step + items.length + (active < 0 && step < 0 ? 1 : 0)) % items.length);
        } else if (ev.key === 'Escape') {
            close();
        }
    });
    validate();
})();
</script>
HTML;
?>
