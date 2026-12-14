<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0">Clientes</h1>
        <div class="text-muted small">Cadastro completo, busca por nome/CPF e acompanhamento de pendências.</div>
    </div>
    <a href="<?= e(url('/clients/create')) ?>" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Novo Cliente</a>
</div>

<div class="xp-card mb-4">
    <div class="xp-card-body">
        <form method="get" action="<?= e(url('/clients')) ?>" class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
                <label class="form-label small fw-semibold">Pesquisar por Nome, CPF ou WhatsApp</label>
                <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Digite o nome ou CPF...">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Filtrar Situação</label>
                <select name="filter" class="form-select">
                    <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>Todos os clientes</option>
                    <option value="active_loans" <?= $filter === 'active_loans' ? 'selected' : '' ?>>Com empréstimos ativos</option>
                    <option value="overdue" <?= $filter === 'overdue' ? 'selected' : '' ?>>Com parcelas em atraso</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-grid">
                <button type="submit" class="btn btn-outline-primary"><i class="bi bi-search me-1"></i>Filtrar</button>
            </div>
        </form>
    </div>
</div>

<div class="xp-card">
    <div class="table-responsive">
        <?php if (empty($result['items'])): ?>
            <div class="xp-empty-state">
                <i class="bi bi-people"></i>
                Nenhum cliente encontrado para os filtros atuais.
            </div>
        <?php else: ?>
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Cliente</th>
                        <th>CPF</th>
                        <th>Contato</th>
                        <th>Cidade/UF</th>
                        <th>Ativos</th>
                        <th>Situação</th>
                        <th class="text-end">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($result['items'] as $cl): ?>
                    <tr>
                        <td>
                            <a href="<?= e(url('/clients/' . $cl['id'])) ?>" class="fw-semibold text-decoration-none text-dark">
                                <?= e($cl['full_name']) ?>
                            </a>
                            <?php if (!empty($cl['is_demo'])): ?>
                                <span class="badge bg-info-subtle text-info ms-1">DEMO</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(format_cpf($cl['cpf'])) ?></td>
                        <td class="small">
                            <?= e($cl['whatsapp'] ?: $cl['phone'] ?: '—') ?>
                            <?php if (!empty($cl['email'])): ?><div class="text-muted"><?= e($cl['email']) ?></div><?php endif; ?>
                        </td>
                        <td class="small"><?= e(trim(($cl['city'] ?? '') . '/' . ($cl['state'] ?? ''), '/') ?: '—') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= (int) $cl['active_loans_count'] ?></span></td>
                        <td>
                            <?php if ((int) $cl['overdue_installments_count'] > 0): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                    <?= (int) $cl['overdue_installments_count'] ?> em atraso
                                </span>
                            <?php elseif ((int) $cl['active_loans_count'] > 0): ?>
                                <span class="badge bg-success-subtle text-success">Em dia</span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary">Sem operação ativa</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= e(url('/clients/' . $cl['id'])) ?>" class="btn btn-sm btn-outline-primary">Ficha</a>
                            <a href="<?= e(url('/clients/' . $cl['id'] . '/edit')) ?>" class="btn btn-sm btn-outline-secondary">Editar</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <?php if ($result['total_pages'] > 1): ?>
    <div class="xp-card-body border-top d-flex justify-content-between align-items-center small">
        <span>Total: <?= (int) $result['total'] ?> clientes</span>
        <nav>
            <ul class="pagination pagination-sm mb-0">
                <?php for ($p = 1; $p <= $result['total_pages']; $p++): ?>
                <li class="page-item <?= $p === $result['page'] ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(url('/clients?q=' . urlencode($search) . '&filter=' . urlencode($filter) . '&page=' . $p)) ?>"><?= $p ?></a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>
