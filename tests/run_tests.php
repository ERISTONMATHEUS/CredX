<?php
declare(strict_types=1);

/**
 * CredX - Suíte de Testes Unitários (execução via CLI: php tests/run_tests.php)
 */

define('CREDX_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = CREDX_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once CREDX_ROOT . '/app/Helpers/functions.php';

use App\Helpers\CpfValidator;
use App\Helpers\SimplePdf;
use App\Services\FinancialCalculatorService;

$passed = 0;
$failed = 0;

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assert_equals(mixed $expected, mixed $actual, string $label): void
{
    assert_true($expected === $actual, $label . ($expected === $actual ? '' : ' (esperado: ' . var_export($expected, true) . ', obtido: ' . var_export($actual, true) . ')'));
}

// 1. Validação de CPF
assert_true(CpfValidator::isValid('52998224725'), 'CPF válido 52998224725');
assert_true(CpfValidator::isValid('529.982.247-25'), 'CPF válido formatado');
assert_true(!CpfValidator::isValid('11111111111'), 'Rejeita CPF repetido 11111111111');
assert_true(!CpfValidator::isValid('52998224726'), 'Rejeita CPF com dígito verificador inválido');
assert_equals('529.982.247-25', CpfValidator::format('52998224725'), 'Formatação padrão de CPF');
assert_equals('***.982.247-**', mask_cpf('529.982.247-25'), 'CPF mascarado mostra só os 6 números do meio');
assert_equals('***', mask_cpf('123'), 'CPF incompleto não é exibido');

// 2. Conversão monetária segura em centavos
assert_equals(125050, cents_from_input('1.250,50'), 'Parse BRL 1.250,50 -> 125050');
assert_equals(100000, cents_from_input('1000.00'), 'Parse decimal 1000.00 -> 100000');
assert_equals(130000, cents_from_input('1.300'), 'Ponto de milhar sem centavos 1.300 -> 130000');
assert_equals(130000000, cents_from_input('1.300.000'), 'Parse 1.300.000 -> 130000000');
assert_equals(1250, cents_from_input('12.5'), 'Parse 12.5 -> 1250');
assert_equals('R$ 1.250,50', money_from_cents(125050), 'Formata 125050 -> R$ 1.250,50');

// 3. Simulações financeiras (Simple, Price, SAC, Custom)
foreach (['simple', 'price', 'sac', 'custom'] as $mode) {
    $sim = FinancialCalculatorService::simulate([
        'principal_cents'    => 100000, // R$ 1.000,00
        'interest_rate'      => 5.0,
        'calculation_mode'   => $mode,
        'installments_count' => 7, // número primo para forçar centavos residuais
        'periodicity'        => 'monthly',
        'first_due_date'     => '2026-01-31',
    ]);
    $sumPrincipal = array_sum(array_column($sim['installments'], 'principal_cents'));
    assert_equals(100000, $sumPrincipal, "Soma exata do principal ({$mode}) = 100000 centavos");
    assert_equals('2026-02-28', $sim['installments'][1]['due_date'], "Preserva fim de mês em fevereiro ({$mode})");
    assert_true($sim['total_interest_cents'] > 0, "Juros positivos calculados ({$mode})");
}

// 3b. Juros a partir do valor que se deseja receber
$byTotal = static fn (string $mode, int $principal, int $total, int $count): array => FinancialCalculatorService::simulate([
    'principal_cents' => $principal, 'target_total_cents' => $total, 'interest_rate' => 99.0, 'calculation_mode' => $mode,
    'installments_count' => $count, 'periodicity' => 'monthly', 'first_due_date' => '2027-02-01',
]);
foreach (['simple', 'price', 'sac', 'custom'] as $mode) {
    $ok = true;
    foreach ([[100000, 130000], [100000, 100000], [100000, 100001], [33333, 47777], [1000, 99999], [500000000, 712345678]] as [$p, $t]) {
        foreach ([1, 2, 3, 7, 12, 48, 360] as $n) {
            $sim = $byTotal($mode, $p, $t, $n);
            $ok = $ok && $sim['total_amount_cents'] === $t && array_sum(array_column($sim['installments'], 'principal_cents')) === $p
                && count($sim['installments']) === $n && min(array_column($sim['installments'], 'interest_cents')) >= 0;
        }
    }
    assert_true($ok, "Total a receber fecha no centavo ({$mode})");
}
assert_equals(5.0, $byTotal('simple', 100000, 130000, 6)['interest_rate'], 'R$ 1.000 para receber R$ 1.300 em 6x = 5% por período (juros simples)');
$price = FinancialCalculatorService::simulate(['principal_cents' => 100000, 'interest_rate' => 5.0, 'calculation_mode' => 'price', 'installments_count' => 6, 'periodicity' => 'monthly', 'first_due_date' => '2027-02-01']);
assert_true(abs($byTotal('price', 100000, $price['total_amount_cents'], 6)['interest_rate'] - 5.0) < 0.001, 'Price: o total volta à mesma taxa de 5%');
assert_true(!isset($price['memory']['target_total_cents']), 'Juros em %: cálculo inalterado');
foreach ([99999, 1] as $low) {
    try {
        $byTotal('price', 100000, $low, 6);
        assert_true(false, 'Recusa receber menos que o emprestado');
    } catch (InvalidArgumentException) {
        assert_true(true, 'Recusa receber menos que o emprestado');
    }
}

// 4. Encargos de atraso e alocação configurável
$loan = ['late_fee_rate' => 2.0, 'daily_late_interest_rate' => 0.1];
$inst = [
    'due_date'               => '2026-05-01',
    'principal_cents'        => 50000,
    'interest_cents'         => 10000,
    'original_amount_cents'  => 60000,
    'paid_principal_cents'   => 0,
    'paid_interest_cents'    => 0,
    'paid_fine_cents'        => 0,
    'paid_mora_cents'        => 0,
    'discount_cents'         => 0,
    'status'                 => 'pending',
];
$charges = FinancialCalculatorService::calculateInstallmentCharges($inst, $loan, '2026-05-11'); // 10 dias de atraso
assert_true($charges['is_overdue'] === true, 'Detecta atraso');
assert_equals(10, $charges['days_overdue'], 'Calcula 10 dias de atraso');
assert_equals(1200, $charges['remaining_fine_cents'], 'Multa 2% sobre R$ 600,00 = R$ 12,00');
assert_equals(600, $charges['remaining_mora_cents'], 'Mora 0,1%/dia × 10d sobre R$ 600,00 = R$ 6,00');
assert_equals(61800, $charges['total_updated_due_cents'], 'Total atualizado = R$ 618,00');

$alloc = FinancialCalculatorService::allocatePayment(5000, $charges, 'fine_mora_interest_principal');
assert_equals(1200, $alloc['fine'], 'Alocação prioritária quita multa primeiro');
assert_equals(600, $alloc['mora'], 'Alocação quita mora em seguida');
assert_equals(3200, $alloc['interest'], 'Alocação abate juros com restante');
assert_equals(0, $alloc['principal'], 'Principal permanece intacto no pagamento parcial menor');

// 5. Simulação de quitação antecipada
$quote = FinancialCalculatorService::simulateEarlyPayoff(
    ['early_payoff_discount_rate' => 50.0, 'late_fee_rate' => 0.0, 'daily_late_interest_rate' => 0.0],
    [
        array_merge($inst, ['id' => 1, 'due_date' => '2026-05-01']),
        array_merge($inst, ['id' => 2, 'due_date' => '2026-07-01']),
    ],
    50.0,
    '2026-06-01'
);
assert_equals(5000, $quote['discount_cents'], 'Desconto de 50% apenas sobre juros futuros (R$ 100,00 -> R$ 50,00)');
assert_equals(115000, $quote['payoff_total_cents'], 'Total quitação antecipada = R$ 1.150,00');

// 6. Geração de PDF puro
$pdf = new SimplePdf('Teste CredX');
$pdf->addHeaderBanner('CredX', 'Teste PDF');
$pdf->addParagraph('Contrato com acentuação: João, São Paulo, ç, ã, õ.');
$binary = $pdf->output();
assert_true(str_starts_with($binary, '%PDF-1.4') && str_ends_with($binary, '%%EOF'), 'SimplePdf gera estrutura PDF 1.4 válida');

echo "\nResumo: {$passed} passaram, {$failed} falharam.\n";
exit($failed > 0 ? 1 : 0);
