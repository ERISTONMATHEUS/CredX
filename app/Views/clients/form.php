<?php
$v = static fn(string $k, string $def = ''): string => e((string) old($k, $client[$k] ?? $def));
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-0"><?= $client ? 'Editar Cliente' : 'Cadastrar Cliente' ?></h1>
        <div class="text-muted small">Dados protegidos com acesso restrito administrativo (LGPD).</div>
    </div>
    <a href="<?= e(url('/clients')) ?>" class="btn btn-outline-secondary btn-sm">Voltar</a>
</div>

<div class="xp-card">
    <div class="xp-card-body">
        <form method="post" action="<?= e($action) ?>" data-loading>
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Nome Completo *</label>
                    <input type="text" name="full_name" class="form-control" value="<?= $v('full_name') ?>" required>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">CPF *</label>
                    <input type="text" name="cpf" data-mask="cpf" class="form-control" value="<?= e(format_cpf((string) old('cpf', $client['cpf'] ?? ''))) ?>" required>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">RG (opcional)</label>
                    <input type="text" name="rg" class="form-control" value="<?= $v('rg') ?>">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">Data de Nascimento</label>
                    <input type="date" name="birth_date" class="form-control" value="<?= $v('birth_date') ?>">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">Telefone</label>
                    <input type="text" name="phone" class="form-control" value="<?= $v('phone') ?>">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">WhatsApp</label>
                    <input type="text" name="whatsapp" class="form-control" value="<?= $v('whatsapp') ?>" placeholder="Ex: 5511999999999">
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small fw-semibold">E-mail</label>
                    <input type="email" name="email" class="form-control" value="<?= $v('email') ?>">
                </div>

                <div class="col-12"><hr class="my-1"><span class="small fw-bold text-primary text-uppercase">Endereço</span></div>

                <div class="col-12 col-md-2">
                    <label class="form-label small fw-semibold">CEP</label>
                    <input type="text" name="cep" data-mask="cep" class="form-control" value="<?= $v('cep') ?>">
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label small fw-semibold">Endereço / Logradouro</label>
                    <input type="text" name="address" class="form-control" value="<?= $v('address') ?>">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold">Número</label>
                    <input type="text" name="address_number" class="form-control" value="<?= $v('address_number') ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold">Complemento</label>
                    <input type="text" name="complement" class="form-control" value="<?= $v('complement') ?>">
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold">Bairro</label>
                    <input type="text" name="neighborhood" class="form-control" value="<?= $v('neighborhood') ?>">
                </div>
                <div class="col-8 col-md-6">
                    <label class="form-label small fw-semibold">Cidade</label>
                    <input type="text" name="city" class="form-control" value="<?= $v('city') ?>">
                </div>
                <div class="col-4 col-md-2">
                    <label class="form-label small fw-semibold">UF</label>
                    <input type="text" name="state" maxlength="2" class="form-control text-uppercase" value="<?= $v('state') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Observações</label>
                    <textarea name="notes" rows="3" class="form-control"><?= $v('notes') ?></textarea>
                </div>
            </div>
            <div class="mt-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Salvar Cadastro</button>
                <a href="<?= e(url('/clients')) ?>" class="btn btn-light border">Cancelar</a>
            </div>
        </form>
    </div>
</div>
