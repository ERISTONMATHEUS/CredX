<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Financeiro e Fluxo de Caixa (Ledger)</h1>
        <div class="text-muted small">Livro razão auditável com separação contábil entre capital, principal, juros, encargos e despesas.</div>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newFinanceEntryModal">
        <i class="bi bi-plus-lg me-1"></i>Nova Movimentação
    </button>
</div>

<!-- Separação Contábil Rigorosa -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4 col-lg-3">
        <div class="xp-kpi-card xp-kpi-green h-100">
            <div class="xp-kpi-label">Saldo Atual em Caixa</div>
            <div class="xp-kpi-value mt-1"><?= e(money_from_cents((int) $summary['cash_balance_cents'])) ?></div>
            <div class="small text-muted mt-1">Exclusivo do livro razão</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Principal Emprestado</div>
            <div class="xp-mini-stat-value text-primary"><?= e(money_from_cents((int) $summary['disbursed_cents'])) ?></div>
            <div class="small text-muted mt-1">Recuperado: <?= e(money_from_cents((int) $summary['principal_recovered_cents'])) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Juros Recebidos (Realizado)</div>
            <div class="xp-mini-stat-value text-success"><?= e(money_from_cents((int) $summary['interest_received_cents'])) ?></div>
            <div class="small text-muted mt-1">Previstos em aberto: <?= e(money_from_cents((int) $expectedInterest)) ?></div>
        </div>
    </div>
    <div class="col-12 col-md-12 col-lg-3">
        <div class="xp-mini-stat">
            <div class="xp-mini-stat-label">Resultado Realizado (Lucro/Prej.)</div>
            <div class="xp-mini-stat-value <?= $summary['realized_result_cents'] >= 0 ? 'text-success' : 'text-danger' ?>">
                <?= e(money_from_cents((int) $summary['realized_result_cents'])) ?>
            </div>
            <div class="small text-muted mt-1">
                Encargos: <?= e(money_from_cents((int) $summary['charges_received_cents'])) ?> | Desp.: <?= e(money_from_cents((int) $summary['expenses_cents'])) ?>
            </div>
        </div>
    </div>
</div>

<!-- Filtros -->
<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/finance')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Categoria</label>
                <select name="category" class="form-select">
                    <option value="all" <?= $category === 'all' ? 'selected' : '' ?>>Todas as categorias</option>
                    <option value="initial_capital" <?= $category === 'initial_capital' ? 'selected' : '' ?>>Capital Inicial</option>
                    <option value="capital_injection" <?= $category === 'capital_injection' ? 'selected' : '' ?>>Aporte de Capital</option>
                    <option value="capital_withdrawal" <?= $category === 'capital_withdrawal' ? 'selected' : '' ?>>Retirada de Capital</option>
                    <option value="loan_disbursement" <?= $category === 'loan_disbursement' ? 'selected' : '' ?>>Liberação de Empréstimo</option>
                    <option value="principal_receipt" <?= $category === 'principal_receipt' ? 'selected' : '' ?>>Recebimento de Principal</option>
                    <option value="interest_receipt" <?= $category === 'interest_receipt' ? 'selected' : '' ?>>Recebimento de Juros</option>
                    <option value="fine_receipt" <?= $category === 'fine_receipt' ? 'selected' : '' ?>>Recebimento de Multas</option>
                    <option value="mora_receipt" <?= $category === 'mora_receipt' ? 'selected' : '' ?>>Recebimento de Mora</option>
                    <option value="operational_expense" <?= $category === 'operational_expense' ? 'selected' : '' ?>>Despesa Operacional</option>
                    <option value="authorized_adjustment" <?= $category === 'authorized_adjustment' ? 'selected' : '' ?>>Ajuste Autorizado</option>
                    <option value="reversal" <?= $category === 'reversal' ? 'selected' : '' ?>>Estornos</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Direção</label>
                <select name="direction" class="form-select">
                    <option value="all" <?= $direction === 'all' ? 'selected' : '' ?>>Entradas e Saídas</option>
                    <option value="in" <?= $direction === 'in' ? 'selected' : '' ?>>Somente Entradas</option>
                    <option value="out" <?= $direction === 'out' ? 'selected' : '' ?>>Somente Saídas</option>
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
            <div class="col-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-fill"><i class="bi bi-funnel me-1"></i>Filtrar</button>
                <a href="<?= e(url('/finance')) ?>" class="btn btn-light border">Limpar</a>
            </div>
        </form>
    </div>
</div>

<!-- Tabela Ledger -->
<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($transactions)): ?>
            <div class="xp-empty-state"><i class="bi bi-journal-text"></i>Nenhuma movimentação encontrada. Comece registrando o Capital Inicial.</div>
        <?php else: ?>
            <table class="table table-hover mb-0 small">
                <thead>
                    <tr>
                        <th>Código / Data</th>
                        <th>Categoria</th>
                        <th>Origem → Destino</th>
                        <th>Descrição</th>
                        <th class="text-end">Valor</th>
                        <th class="text-end">Saldo Após</th>
                        <th class="text-end">Estorno</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($transactions as $tx): ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($tx['tx_code']) ?></div>
                            <div class="text-muted"><?= e(format_datetime($tx['occurred_at'])) ?></div>
                        </td>
                        <td>
                            <span class="badge <?= $tx['direction'] === 'in' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                <?= e(tx_category_label($tx['category'])) ?>
                            </span>
                        </td>
                        <td>
                            <div><?= e($tx['origin_label']) ?></div>
                            <div class="text-muted">→ <?= e($tx['destination_label']) ?></div>
                        </td>
                        <td>
                            <?= e($tx['description']) ?>
                            <?php if (!empty($tx['justification'])): ?><div class="text-muted" style="font-size:0.72rem;">Just.: <?= e($tx['justification']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-end fw-bold <?= $tx['direction'] === 'in' ? 'text-success' : 'text-danger' ?>">
                            <?= $tx['direction'] === 'in' ? '+' : '-' ?><?= e(money_from_cents((int) $tx['amount_cents'])) ?>
                        </td>
                        <td class="text-end fw-semibold"><?= e(money_from_cents((int) $tx['balance_after_cents'])) ?></td>
                        <td class="text-end">
                            <?php if ($tx['category'] !== 'reversal' && (int) $tx['is_reversed'] === 0 && empty($tx['payment_id'])): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#revModal<?= (int) $tx['id'] ?>">Estornar</button>
                                <div class="modal fade text-start" id="revModal<?= (int) $tx['id'] ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <form class="modal-content" method="post" action="<?= e(url('/finance/reverse/' . $tx['id'])) ?>">
                                            <?= csrf_field() ?>
                                            <div class="modal-header"><h5 class="modal-title fw-bold">Estornar <?= e($tx['tx_code']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                            <div class="modal-body">
                                                <p class="small text-muted">Um lançamento inverso será gravado no livro razão mantendo o histórico original íntegro.</p>
                                                <label class="form-label small fw-semibold">Justificativa Obrigatória *</label>
                                                <textarea name="justification" class="form-control" rows="3" minlength="5" required></textarea>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                                                <button type="submit" class="btn btn-danger">Confirmar Estorno</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            <?php elseif ((int) $tx['is_reversed'] > 0): ?>
                                <span class="badge bg-secondary">Estornado</span>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Modal Nova Movimentação -->
<div class="modal fade" id="newFinanceEntryModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form class="modal-content" method="post" action="<?= e(url('/finance/entry')) ?>" data-loading>
            <?= csrf_field() ?>
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Registrar Movimentação no Livro Razão</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tipo de Movimentação *</label>
                        <select name="entry_type" id="fin_entry_type" class="form-select" required>
                            <option value="initial_capital">Capital Inicial (Entrada)</option>
                            <option value="capital_injection">Aporte de Capital (Entrada)</option>
                            <option value="operational_expense">Despesa Operacional (Saída)</option>
                            <option value="capital_withdrawal">Retirada de Capital (Saída)</option>
                            <option value="authorized_adjustment_in">Ajuste Autorizado (+ Entrada)</option>
                            <option value="authorized_adjustment_out">Ajuste Autorizado (- Saída)</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Valor (R$) *</label>
                        <input type="text" name="amount" data-mask="money" class="form-control fw-bold" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Data *</label>
                        <input type="date" name="occurred_at" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Descrição *</label>
                        <input type="text" name="description" class="form-control" required placeholder="Ex: Aporte de capital próprio / Taxa bancária">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Categoria Despesa</label>
                        <input type="text" name="expense_category" class="form-control" value="Operacional">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Meio Pagamento</label>
                        <select name="payment_method" class="form-select">
                            <option value="pix">PIX</option>
                            <option value="bank_transfer">Transferência</option>
                            <option value="cash">Dinheiro</option>
                            <option value="other">Outro</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Justificativa / Origem / Destino</label>
                        <textarea name="justification" rows="2" class="form-control" placeholder="Obrigatório para ajustes autorizados"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Confirmar Lançamento</button>
            </div>
        </form>
    </div>
</div>
