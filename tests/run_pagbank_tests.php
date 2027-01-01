<?php
declare(strict_types=1);

/** Testes do leitor PagBank, sem banco: php tests/run_pagbank_tests.php */
require __DIR__ . '/pagbank_bootstrap.php';

use App\Services\PagBank\PagBankEmailParser as P;
use App\Services\PagBank\PaymentNotificationValidator as V;

$passed = $failed = 0;
$eq = static function (mixed $expected, mixed $actual, string $label) use (&$failed, &$passed): void {
    $ok = $expected === $actual;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $label . ($ok ? '' : "\n   esperado " . var_export($expected, true) . "\n   obtido   " . var_export($actual, true)) . "\n";
};

// 1. Amostra .eml com a estrutura real e dados fictícios: todos os campos, pelas duas versões
$sample = EmlReader::read(__DIR__ . '/fixtures/pagbank_pix_ficticio.eml');
$expected = [
    'payment_status' => 'approved', 'status_text' => 'Aprovada', 'payer_name' => "Maria Conceição d'Ávila",
    'pagbank_identifier' => 'PAG175aa000000aa000a00a0000000a000a0', 'external_id' => '0ABC1D2E3F4051627384950A1B2C3D4E',
    'payer_document' => '***.000.111-**', 'buyer_email' => 'maria.teste@example.com', 'payer_bank' => 'BANCO FICTÍCIO IP LTDA.',
    'product' => 'CRX-000125', 'quantity' => 1, 'crx_code' => 'CRX-000125',
    'amount_cents' => 15000, 'fee_cents' => 149, 'net_cents' => 14851, 'warnings' => [],
    'sender_email' => 'informe@mkt.pagbank.com.br', 'subject' => 'Notificação de pagamento aprovado com Pix',
];
foreach (['texto' => ['html' => ''], 'HTML' => ['text' => '']] as $kind => $change) {
    $r = P::parse($change + $sample);
    foreach ($expected as $key => $value) {
        $eq($value, $r[$key], ".eml ({$kind}): {$key}");
    }
}
$eq('<amostra-ficticia-1@example.local>', $sample['rfc_message_id'], '.eml: Message-ID');
$eq('2026-12-31 20:30:00', P::toLocalDateTime($sample['received_at']), '.eml: data de recebimento');

// 2. Variações de formatação do texto
$t = str_replace("\r\n", "\n", $sample['text']);
$subtotal = "Subtotal1 itensR\$\u{00A0} 150,00";
$vary = static fn (string $text): array => array_intersect_key(P::parse(['text' => $text, 'html' => ''] + $sample), $expected);
$base = $vary($t);
$eq($base, $vary((string) preg_replace('/\n+/', ' ', $t)), 'Tudo em uma linha só');
$eq($base, $vary((string) preg_replace('/^(\p{L}[^\n:]{1,20}):(?!\/)/mu', "*\$1:*\n\n", $t)), 'Rótulo em negrito e valor na linha seguinte');
$eq($base, $vary(str_replace(["\u{00A0} ", "\n"], ['   ', "\r\n"], $t)), 'Espaços especiais e quebras do Windows');
$eq($base, $vary((string) preg_replace('/^(Status|Pagador|Código|Identificador):(.+)$/mu', '$1 :   $2', $t)), 'Espaço antes dos dois-pontos');
$eq($base, $vary(str_replace("ProdutoValor\n", "Produto\nQuantidade\nValor\n--------\n", $t)), 'Tabela com coluna Quantidade');
$lines = preg_split('/\n/', $t);
$at = (int) array_search('Status:Aprovada', $lines, true);
$block = array_slice($lines, $at, 7);
array_splice($lines, $at, 7, array_reverse($block));
$eq($base, $vary(implode("\n", $lines)), 'Campos em outra ordem');
if (class_exists(Normalizer::class)) {
    $eq($base, $vary((string) Normalizer::normalize($t, Normalizer::FORM_D)), 'Acentos decompostos');
}
$eq($base, $vary(str_replace(['Subtotal1 itensR$', 'TarifaR$', 'LíquidoR$', 'ProdutoValor'], ['Subtotal 1 itens R$', 'Tarifa: R$', 'Líquido: R$', 'Produto Valor'], $t)), 'Rótulos separados dos valores');
$eq(12, $vary(str_replace(['Subtotal1', '1un.'], ['Subtotal12', '12un.'], $t))['quantity'], 'Quantidade com dois dígitos');
$eq('CRX-000125 Parcela 3 de 10', $vary(str_replace('CRX-000125', 'CRX-000125 Parcela 3 de 10', $t))['product'], 'Nome de produto com números');
$r = P::parse(['text' => str_replace($subtotal, '', $t)] + $sample);
$eq(15000, $r['amount_cents'], 'Campo ausente no texto é completado pelo HTML');
foreach (['1.234,56' => 123456, '1,234.56' => 123456, '1234,56' => 123456, '0,05' => 5, '12.345.678,90' => 1234567890] as $v => $cents) {
    $eq($cents, $vary(str_replace('150,00', $v, $t))['amount_cents'], "Valor {$v}");
}
$eq('***.456.789-**', $vary(str_replace('***.000.111-**', '123.456.789-09', $t))['payer_document'], 'CPF completo é mascarado');

// 3. Segurança do conteúdo
$eq(null, $vary(str_replace('CRX-000125', 'Produto Teste', $t))['crx_code'], 'Sem CRX no produto');
$eq(null, $vary(str_replace(['CRX-000125', 'Pagador:Maria'], ['Teste', 'Pagador:CRX-000999 Maria'], $t))['crx_code'], 'CRX no nome do pagador é ignorado');
$eq(null, $vary(str_replace('CRX-000125', 'CRX-000125 CRX-000126', $t))['crx_code'], 'Dois códigos CRX no produto');
$eq(null, $vary(str_replace($subtotal, str_replace('150,00', '100,00', $subtotal), $t))['amount_cents'], 'Subtotal diferente da frase inicial');
$eq(1, count($vary(str_replace('148,51', '140,00', $t))['warnings']), 'Líquido incoerente gera aviso');
foreach (['Cancelada', 'Não aprovada', 'Em análise', 'Aprovada parcialmente'] as $s) {
    $eq('other', $vary(str_replace('Status:Aprovada', "Status:{$s}", $t))['payment_status'], "Status {$s} não é aprovado");
}
$blank = P::parse(['from' => '', 'subject' => '', 'text' => "\xFF\xFE lixo \x00", 'html' => '<<<table']);
$eq(['unknown', null, null, null], [$blank['payment_status'], $blank['amount_cents'], $blank['external_id'], $blank['crx_code']], 'Formato inválido não quebra nem inventa dados');

// 4. Remetente
$auth = $sample['auth_results'];
$ok = static fn (string $from, string $a): bool => V::trustSender(P::parseSender($from)[1], $a)[0];
$eq(true, $ok('PagBank <informe@mkt.pagbank.com.br>', $auth), 'Remetente oficial autenticado');
$eq(true, $ok('informe@mkt.pagbank.com.br', str_replace('header.from=mkt.', 'header.from=', $auth)), 'DMARC pelo domínio principal');
foreach ([
    'Outro endereço do mesmo domínio' => ['x@mkt.pagbank.com.br', $auth],
    'Nome exibido falso'              => ['"informe@mkt.pagbank.com.br" <a@evil.com>', $auth],
    'Domínio parecido'                => ['informe@mkt.pagbank.com.br.evil.com', $auth],
    'Sem autenticação'                => ['informe@mkt.pagbank.com.br', ''],
    'DKIM e DMARC reprovados'         => ['informe@mkt.pagbank.com.br', str_replace(['dkim=pass', 'dmarc=pass'], ['dkim=fail', 'dmarc=fail'], $auth)],
    'Cabeçalho de outro servidor'     => ['informe@mkt.pagbank.com.br', str_replace('mx.google.com', 'mx.evil.com', $auth)],
    'DKIM de outro domínio'           => ['informe@mkt.pagbank.com.br', 'mx.google.com; dkim=pass header.i=@evil.com; dmarc=fail header.from=mkt.pagbank.com.br'],
    'DKIM de domínio genérico'        => ['informe@mkt.pagbank.com.br', 'mx.google.com; dkim=pass header.i=@com.br'],
    'Injeção entre aspas'             => ['informe@mkt.pagbank.com.br', 'mx.google.com; spf=pass smtp.mailfrom="x; dmarc=pass header.from=pagbank.com.br"@evil.com; dmarc=fail header.from=mkt.pagbank.com.br'],
] as $label => [$from, $a]) {
    $eq(false, $ok($from, $a), "Recusa: {$label}");
}
$eq('DKIM pass, SPF pass, DMARC pass', V::authSummary($auth), 'Resumo de autenticação');

// 4b. Número do contrato CRX-AAAAMM-DD-ID
$code = static fn (string $p) => $vary(str_replace('CRX-000125', $p, $t))['crx_code'];
foreach (['CRX-202701-01-00001', 'crx 202701 01 00001', 'CRX2027010100001', 'CRX – 202701–01–00001', 'CRX-202701-01-00001 Parcela 2 de 6'] as $p) {
    $eq('CRX-202701-01-00001', $code($p), "Contrato: {$p}");
}
foreach (['CRX-202701-01', 'CRX-202701-1-00001', 'CRX-202701-01-0001', 'CRX-202701-01-00001 CRX-202701-01-00002', 'CRX-202701'.'-01-123456789'] as $p) {
    $eq(null, $code($p), "Recusa: {$p}");
}
$eq('CRX-202701-01-00001', \App\Models\LoanModel::contractNumber(1, '2027-01-01'), 'Geração do número');
$eq('CRX-202612-28-123456', \App\Models\LoanModel::contractNumber(123456, '2026-12-28'), 'ID acima de 5 dígitos não é cortado');

// 5. Estados
$parsed = P::parse($sample) + ['auth_results' => $auth];
$charge = ['matched_by' => 'crx', 'charge_code' => 'CRX-000125', 'client_name' => 'X', 'status' => 'pending', 'loan_status' => 'active', 'installment_status' => 'pending', 'expected_amount_cents' => 15000, 'due_on_payment_cents' => 15000];
$state = static function (array $change, ?array $c, bool $used = false) use ($parsed): array {
    $v = V::validate($change + $parsed, $c, $used);
    return [$v['status'], $v['can_confirm']];
};
$eq(['AGUARDANDO_CONFIRMACAO', true], $state([], $charge), 'Integral');
$eq(['DIVERGENCIA', true], $state(['amount_cents' => 10000], $charge), 'Parcial: confirma só com ciência');
$eq(['DIVERGENCIA', false], $state(['amount_cents' => 20000], $charge), 'Acima do saldo');
$eq(['DIVERGENCIA', true], $state([], ['due_on_payment_cents' => 15300] + $charge), 'Pago com atraso: sobra encargo');
$eq(['DIVERGENCIA', false], $state([], ['status' => 'paid'] + $charge), 'Cobrança já quitada');
$eq(['DIVERGENCIA', false], $state([], ['installment_status' => 'paid'] + $charge), 'Parcela já quitada');
$eq(['DUPLICADO', false], $state([], $charge, true), 'Transação repetida');
$eq(['AGUARDANDO_IDENTIFICACAO', false], $state(['crx_code' => null], null), 'Sem cobrança');
$eq(['IGNORADO', false], $state(['payment_status' => 'other', 'status_text' => 'Cancelada'], $charge), 'Não aprovado');
$eq(['IGNORADO', false], $state(['subject' => 'Oferta PagBank'], $charge), 'Outro assunto');
$eq(['IGNORADO', false], $state(['auth_results' => ''], $charge), 'Remetente não autenticado');
$eq(['ERRO', false], $state(['external_id' => null], $charge), 'Transação sem identificação');
$eq(['ERRO', false], $state(['payment_status' => 'unknown', 'status_text' => null], $charge), 'Sem status');
$eq(false, V::validate($parsed, ['matched_by' => 'identifier'] + $charge, false)['auto_eligible'], 'Associação manual nunca é elegível a automático');

echo "\nResumo: {$passed} passaram, {$failed} falharam.\n";
exit($failed ? 1 : 0);
