<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Motor de Cálculo Financeiro do CredX.
 * Todos os cálculos monetários operam em centavos inteiros (BIGINT) com arredondamento HALF_UP.
 */
final class FinancialCalculatorService
{
    /**
     * Simula um cronograma de empréstimo para qualquer modalidade suportada.
     *
     * @param array{
     *   principal_cents: int,
     *   interest_rate: float,
     *   calculation_mode: string,
     *   installments_count: int,
     *   periodicity: string,
     *   custom_days?: int|null,
     *   first_due_date: string,
     *   custom_installment_cents?: int|null,
     *   target_total_cents?: int|null,
     *   custom_schedule?: array<int, array{due_date: string, principal_cents: int, interest_cents: int}>|null
     * } $params
     * @return array<string, mixed>
     */
    public static function simulate(array $params): array
    {
        $principal = (int) ($params['principal_cents'] ?? 0);
        $ratePercent = (float) ($params['interest_rate'] ?? 0.0);
        $mode = (string) ($params['calculation_mode'] ?? 'price');
        $count = (int) ($params['installments_count'] ?? 1);
        $periodicity = (string) ($params['periodicity'] ?? 'monthly');
        $customDays = isset($params['custom_days']) ? (int) $params['custom_days'] : 30;
        $firstDueDateStr = (string) ($params['first_due_date'] ?? date('Y-m-d', strtotime('+1 month')));

        if ($principal <= 0) {
            throw new InvalidArgumentException('O valor principal deve ser maior que zero.');
        }
        if ($count < 1 || $count > 360) {
            throw new InvalidArgumentException('A quantidade de parcelas deve estar entre 1 e 360.');
        }
        if ($ratePercent < 0) {
            throw new InvalidArgumentException('A taxa de juros não pode ser negativa.');
        }

        $firstDueDate = new DateTimeImmutable($firstDueDateStr);
        $target = (int) ($params['target_total_cents'] ?? 0);
        if ($target > 0) {
            // O usuário informou quanto quer receber: a taxa é descoberta aqui e o total fecha no centavo
            $exactRate = self::rateForTotal($principal, $target, $mode, $count) * 100.0;
            $ratePercent = round($exactRate, 4);
            if ($ratePercent > 9999.9999) {
                throw new InvalidArgumentException('O valor a receber resulta em uma taxa alta demais. Confira os valores.');
            }
        }
        $rate = ($target > 0 ? $exactRate : $ratePercent) / 100.0;
        $dates = self::generateDueDates($firstDueDate, $count, $periodicity, $customDays);
        $installments = [];
        $memory = [
            'mode'             => $mode,
            'principal_cents'  => $principal,
            'rate_percent'     => $ratePercent,
            'rate_decimal'     => $rate,
            'installments'     => $count,
            'periodicity'      => $periodicity,
            'custom_days'      => $periodicity === 'custom' ? $customDays : null,
            'rounding_rule'    => 'PHP_ROUND_HALF_UP (última parcela absorve diferença de arredondamento)',
            'steps'            => [],
        ];

        if ($mode === 'simple') {
            $installments = self::calculateSimple($principal, $rate, $count, $dates, $memory);
        } elseif ($mode === 'price') {
            $installments = self::calculatePrice($principal, $rate, $count, $dates, $memory);
        } elseif ($mode === 'sac') {
            $installments = self::calculateSac($principal, $rate, $count, $dates, $memory);
        } elseif ($mode === 'custom') {
            $customSchedule = $params['custom_schedule'] ?? null;
            $customInstallmentCents = $target <= 0 && isset($params['custom_installment_cents']) ? (int) $params['custom_installment_cents'] : null;
            $installments = self::calculateCustom($principal, $rate, $count, $dates, $customInstallmentCents, $customSchedule, $memory);
            if ($customInstallmentCents) {
                $memory['custom_installment_cents'] = $customInstallmentCents;
            }
        } else {
            throw new InvalidArgumentException('Modalidade de cálculo inválida.');
        }

        if ($target > 0) {
            $installments = self::closeOnTotal($installments, $target);
            $memory['target_total_cents'] = $target;
            array_unshift($memory['steps'], sprintf(
                'Total a receber informado: %s. Juros de %s, equivalentes a %s%% por período.',
                money_from_cents($target),
                money_from_cents($target - $principal),
                number_format($ratePercent, 4, ',', '.')
            ));
        }

        $totalPrincipal = 0;
        $totalInterest = 0;
        $totalAmount = 0;
        foreach ($installments as $row) {
            $totalPrincipal += $row['principal_cents'];
            $totalInterest += $row['interest_cents'];
            $totalAmount += $row['amount_cents'];
        }

        $maturityDate = $installments[count($installments) - 1]['due_date'];
        $memory['summary'] = [
            'total_principal_cents' => $totalPrincipal,
            'total_interest_cents'  => $totalInterest,
            'total_amount_cents'    => $totalAmount,
            'effective_cost_pct'    => $principal > 0 ? round(($totalInterest / $principal) * 100, 4) : 0.0,
        ];

        return [
            'principal_cents'       => $totalPrincipal,
            'interest_rate'         => $ratePercent,
            'calculation_mode'      => $mode,
            'installments_count'    => count($installments),
            'periodicity'           => $periodicity,
            'custom_days'           => $periodicity === 'custom' ? $customDays : null,
            'first_due_date'        => $installments[0]['due_date'],
            'maturity_date'         => $maturityDate,
            'total_interest_cents'  => $totalInterest,
            'total_amount_cents'    => $totalAmount,
            'installments'          => $installments,
            'memory'                => $memory,
        ];
    }

    /** Taxa por período (decimal) que leva o principal ao total desejado, em cada modalidade. */
    private static function rateForTotal(int $principal, int $total, string $mode, int $count): float
    {
        if ($total < $principal) {
            throw new InvalidArgumentException('O valor a receber não pode ser menor que o valor do empréstimo.');
        }
        $ratio = ($total - $principal) / $principal;
        if ($mode !== 'price' || $ratio <= 0.0) {
            return match ($mode) {
                'simple' => $ratio / $count,
                'sac'    => 2.0 * $ratio / ($count + 1),
                default  => $ratio,
            };
        }
        // Price não tem fórmula direta para a taxa: aproxima por bisseção
        $low = 0.0;
        $high = $total / ($principal * $count);
        for ($k = 0; $k < 200; $k++) {
            $mid = ($low + $high) / 2.0;
            $factor = $mid / -expm1(-$count * log1p($mid));
            if ($factor * $count * $principal < $total) {
                $low = $mid;
            } else {
                $high = $mid;
            }
            if ($high - $low < 1e-14) {
                break;
            }
        }
        return ($low + $high) / 2.0;
    }

    /**
     * Os arredondamentos podem deixar alguns centavos de diferença: ajusta os juros a partir da última parcela.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function closeOnTotal(array $rows, int $total): array
    {
        $diff = $total - array_sum(array_column($rows, 'amount_cents'));
        for ($i = count($rows) - 1; $i >= 0 && $diff !== 0; $i--) {
            $change = max($diff, -$rows[$i]['interest_cents']);
            $rows[$i]['interest_cents'] += $change;
            $rows[$i]['amount_cents'] += $change;
            $diff -= $change;
        }
        return $rows;
    }

    /**
     * @param array<int, string> $dates
     * @param array<string, mixed> $memory
     * @return array<int, array<string, mixed>>
     */
    private static function calculateSimple(int $principal, float $rate, int $count, array $dates, array &$memory): array
    {
        $basePrincipalPerInstallment = intdiv($principal, $count);
        $principalRemainder = $principal - ($basePrincipalPerInstallment * $count);
        $interestPerInstallment = (int) round($principal * $rate, 0, PHP_ROUND_HALF_UP);

        $memory['formula'] = 'Juros por período = Principal × i; Amortização = Principal / n';
        $memory['steps'][] = sprintf(
            'Principal %s dividido em %d parcelas (base %s, ajuste final +%s centavos). Juros por período: %s.',
            money_from_cents($principal),
            $count,
            money_from_cents($basePrincipalPerInstallment),
            (string) $principalRemainder,
            money_from_cents($interestPerInstallment)
        );

        $rows = [];
        $balance = $principal;
        for ($i = 0; $i < $count; $i++) {
            $p = $basePrincipalPerInstallment + ($i === $count - 1 ? $principalRemainder : 0);
            $j = $interestPerInstallment;
            $balance -= $p;
            $rows[] = [
                'installment_number'  => $i + 1,
                'due_date'            => $dates[$i],
                'principal_cents'     => $p,
                'interest_cents'      => $j,
                'amount_cents'        => $p + $j,
                'balance_after_cents' => max(0, $balance),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, string> $dates
     * @param array<string, mixed> $memory
     * @return array<int, array<string, mixed>>
     */
    private static function calculatePrice(int $principal, float $rate, int $count, array $dates, array &$memory): array
    {
        $memory['formula'] = 'PMT = P × [i / (1 - (1 + i)^(-n))]';

        if ($rate <= 0.0) {
            return self::calculateSimple($principal, 0.0, $count, $dates, $memory);
        }

        $factor = $rate / (1.0 - pow(1.0 + $rate, -$count));
        $pmtCents = (int) round($principal * $factor, 0, PHP_ROUND_HALF_UP);

        $memory['steps'][] = sprintf(
            'Prestação fixa estimada (PMT): %s para taxa %.4f%% em %d períodos.',
            money_from_cents($pmtCents),
            $rate * 100,
            $count
        );

        $rows = [];
        $balance = $principal;
        for ($i = 0; $i < $count; $i++) {
            $interest = (int) round($balance * $rate, 0, PHP_ROUND_HALF_UP);
            if ($i === $count - 1) {
                $amortization = $balance;
                $amount = $amortization + $interest;
            } else {
                $amortization = $pmtCents - $interest;
                if ($amortization < 0) {
                    $amortization = 0;
                }
                if ($amortization > $balance) {
                    $amortization = $balance;
                }
                $amount = $amortization + $interest;
            }
            $balance -= $amortization;
            $rows[] = [
                'installment_number'  => $i + 1,
                'due_date'            => $dates[$i],
                'principal_cents'     => $amortization,
                'interest_cents'      => $interest,
                'amount_cents'        => $amount,
                'balance_after_cents' => max(0, $balance),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, string> $dates
     * @param array<string, mixed> $memory
     * @return array<int, array<string, mixed>>
     */
    private static function calculateSac(int $principal, float $rate, int $count, array $dates, array &$memory): array
    {
        $memory['formula'] = 'Amortização constante A = P / n; Juros_k = Saldo_{k-1} × i; Parcela_k = A + Juros_k';
        $baseAmort = intdiv($principal, $count);
        $remainder = $principal - ($baseAmort * $count);

        $memory['steps'][] = sprintf(
            'Amortização constante base: %s (última parcela ajusta +%d centavos). Juros decrescentes sobre saldo devedor.',
            money_from_cents($baseAmort),
            $remainder
        );

        $rows = [];
        $balance = $principal;
        for ($i = 0; $i < $count; $i++) {
            $amortization = $baseAmort + ($i === $count - 1 ? $remainder : 0);
            $interest = (int) round($balance * $rate, 0, PHP_ROUND_HALF_UP);
            $balance -= $amortization;
            $rows[] = [
                'installment_number'  => $i + 1,
                'due_date'            => $dates[$i],
                'principal_cents'     => $amortization,
                'interest_cents'      => $interest,
                'amount_cents'        => $amortization + $interest,
                'balance_after_cents' => max(0, $balance),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, string> $dates
     * @param array<int, array<string, mixed>>|null $customSchedule
     * @param array<string, mixed> $memory
     * @return array<int, array<string, mixed>>
     */
    private static function calculateCustom(
        int $principal,
        float $rate,
        int $count,
        array $dates,
        ?int $customInstallmentCents,
        ?array $customSchedule,
        array &$memory
    ): array {
        if (is_array($customSchedule) && count($customSchedule) > 0) {
            $memory['formula'] = 'Cronograma personalizado definido manualmente na operação';
            $rows = [];
            $sumPrincipal = 0;
            $balance = $principal;
            foreach (array_values($customSchedule) as $idx => $item) {
                $p = max(0, (int) ($item['principal_cents'] ?? 0));
                $j = max(0, (int) ($item['interest_cents'] ?? 0));
                $sumPrincipal += $p;
                $balance -= $p;
                $rows[] = [
                    'installment_number'  => $idx + 1,
                    'due_date'            => (string) ($item['due_date'] ?? $dates[$idx] ?? $dates[0]),
                    'principal_cents'     => $p,
                    'interest_cents'      => $j,
                    'amount_cents'        => $p + $j,
                    'balance_after_cents' => max(0, $balance),
                ];
            }
            if ($sumPrincipal !== $principal) {
                throw new InvalidArgumentException(
                    sprintf(
                        'No cálculo personalizado, a soma do principal das parcelas (%s) deve igualar o principal aprovado (%s).',
                        money_from_cents($sumPrincipal),
                        money_from_cents($principal)
                    )
                );
            }
            return $rows;
        }

        if ($customInstallmentCents !== null && $customInstallmentCents > 0) {
            $totalReturn = $customInstallmentCents * $count;
            if ($totalReturn < $principal) {
                throw new InvalidArgumentException('O valor total das parcelas personalizadas não pode ser menor que o principal aprovado.');
            }
            $totalInterest = $totalReturn - $principal;
            $memory['formula'] = 'Parcela fixa negociada = ' . money_from_cents($customInstallmentCents) . '; Juros totais = (Parcela × n) - Principal';
            $memory['steps'][] = sprintf(
                'Total contratado %s - Principal %s = Juros totais %s.',
                money_from_cents($totalReturn),
                money_from_cents($principal),
                money_from_cents($totalInterest)
            );

            $basePrincipal = intdiv($principal, $count);
            $pRem = $principal - ($basePrincipal * $count);
            $rows = [];
            $balance = $principal;
            for ($i = 0; $i < $count; $i++) {
                $p = $basePrincipal + ($i === $count - 1 ? $pRem : 0);
                $j = $customInstallmentCents - $p;
                if ($j < 0) {
                    $p = $customInstallmentCents;
                    $j = 0;
                }
                $balance -= $p;
                $rows[] = [
                    'installment_number'  => $i + 1,
                    'due_date'            => $dates[$i],
                    'principal_cents'     => $p,
                    'interest_cents'      => $j,
                    'amount_cents'        => $p + $j,
                    'balance_after_cents' => max(0, $balance),
                ];
            }
            return $rows;
        }

        // Fallback do modo personalizado: juros total percentual fixo sobre o principal (independente do número de parcelas)
        $totalInterest = (int) round($principal * $rate, 0, PHP_ROUND_HALF_UP);
        $memory['formula'] = 'Taxa total fixa sobre o capital = P × taxa_total / n';
        $memory['steps'][] = sprintf(
            'Juros totais fixos de %.2f%% sobre %s = %s divididos em %d parcelas.',
            $rate * 100,
            money_from_cents($principal),
            money_from_cents($totalInterest),
            $count
        );

        $baseP = intdiv($principal, $count);
        $remP = $principal - ($baseP * $count);
        $baseJ = intdiv($totalInterest, $count);
        $remJ = $totalInterest - ($baseJ * $count);
        $rows = [];
        $balance = $principal;
        for ($i = 0; $i < $count; $i++) {
            $p = $baseP + ($i === $count - 1 ? $remP : 0);
            $j = $baseJ + ($i === $count - 1 ? $remJ : 0);
            $balance -= $p;
            $rows[] = [
                'installment_number'  => $i + 1,
                'due_date'            => $dates[$i],
                'principal_cents'     => $p,
                'interest_cents'      => $j,
                'amount_cents'        => $p + $j,
                'balance_after_cents' => max(0, $balance),
            ];
        }
        return $rows;
    }

    /**
     * Calcula encargos atualizados e saldos pendentes de uma parcela em determinada data.
     *
     * @return array<string, int|string|bool>
     */
    public static function calculateInstallmentCharges(array $installment, array $loan, ?string $referenceDate = null): array
    {
        $refDate = new DateTimeImmutable($referenceDate ?? date('Y-m-d'));
        $dueDate = new DateTimeImmutable((string) $installment['due_date']);
        $status = (string) $installment['status'];

        $origPrincipal = (int) $installment['principal_cents'];
        $origInterest = (int) $installment['interest_cents'];
        $origTotal = (int) $installment['original_amount_cents'];

        $paidPrincipal = (int) $installment['paid_principal_cents'];
        $paidInterest = (int) $installment['paid_interest_cents'];
        $paidFine = (int) $installment['paid_fine_cents'];
        $paidMora = (int) $installment['paid_mora_cents'];
        $discount = (int) ($installment['discount_cents'] ?? 0);

        if (in_array($status, ['paid', 'renegotiated', 'cancelled'], true)) {
            return [
                'is_overdue'                 => false,
                'days_overdue'               => 0,
                'remaining_principal_cents'  => 0,
                'remaining_interest_cents'   => 0,
                'base_remaining_cents'       => 0,
                'accrued_fine_cents'         => $paidFine,
                'remaining_fine_cents'       => 0,
                'accrued_mora_cents'         => $paidMora,
                'remaining_mora_cents'       => 0,
                'total_updated_due_cents'    => 0,
                'effective_status'           => $status,
            ];
        }

        $remPrincipal = max(0, $origPrincipal - $paidPrincipal);
        $remInterest = max(0, $origInterest - $paidInterest - $discount);
        $baseRemaining = $remPrincipal + $remInterest;

        $isOverdue = $dueDate < $refDate && $baseRemaining > 0;
        $daysOverdue = $isOverdue ? (int) $dueDate->diff($refDate)->days : 0;

        $lateFeeRate = (float) ($loan['late_fee_rate'] ?? 0.0);
        $dailyMoraRate = (float) ($loan['daily_late_interest_rate'] ?? 0.0);

        $accruedFine = 0;
        $accruedMora = 0;
        if ($isOverdue && $daysOverdue > 0) {
            if ($lateFeeRate > 0) {
                $accruedFine = (int) round($baseRemaining * ($lateFeeRate / 100.0), 0, PHP_ROUND_HALF_UP);
            }
            if ($dailyMoraRate > 0) {
                $accruedMora = (int) round($baseRemaining * ($dailyMoraRate / 100.0) * $daysOverdue, 0, PHP_ROUND_HALF_UP);
            }
        }

        $accruedFine = max($accruedFine, $paidFine);
        $accruedMora = max($accruedMora, $paidMora);

        $remFine = max(0, $accruedFine - $paidFine);
        $remMora = max(0, $accruedMora - $paidMora);
        $totalUpdatedDue = $baseRemaining + $remFine + $remMora;

        $effectiveStatus = $status;
        if ($totalUpdatedDue <= 0) {
            $effectiveStatus = 'paid';
        } elseif ($isOverdue && $status !== 'partial') {
            $effectiveStatus = 'overdue';
        }

        return [
            'is_overdue'                 => $isOverdue,
            'days_overdue'               => $daysOverdue,
            'remaining_principal_cents'  => $remPrincipal,
            'remaining_interest_cents'   => $remInterest,
            'base_remaining_cents'       => $baseRemaining,
            'accrued_fine_cents'         => $accruedFine,
            'remaining_fine_cents'       => $remFine,
            'accrued_mora_cents'         => $accruedMora,
            'remaining_mora_cents'       => $remMora,
            'total_updated_due_cents'    => $totalUpdatedDue,
            'effective_status'           => $effectiveStatus,
        ];
    }

    /**
     * Distribui um pagamento conforme a ordem contratual configurada.
     *
     * @return array{fine: int, mora: int, interest: int, principal: int, total: int}
     */
    public static function allocatePayment(int $amountCents, array $charges, string $order = 'fine_mora_interest_principal'): array
    {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('O valor do pagamento deve ser maior que zero.');
        }

        $totalDue = (int) $charges['total_updated_due_cents'];
        if ($amountCents > $totalDue) {
            throw new InvalidArgumentException(
                sprintf(
                    'O valor informado (%s) excede o saldo atualizado da parcela (%s).',
                    money_from_cents($amountCents),
                    money_from_cents($totalDue)
                )
            );
        }

        $buckets = match ($order) {
            'interest_fine_mora_principal' => ['interest', 'fine', 'mora', 'principal'],
            'principal_first'              => ['principal', 'interest', 'fine', 'mora'],
            default                        => ['fine', 'mora', 'interest', 'principal'],
        };

        $available = [
            'fine'      => (int) $charges['remaining_fine_cents'],
            'mora'      => (int) $charges['remaining_mora_cents'],
            'interest'  => (int) $charges['remaining_interest_cents'],
            'principal' => (int) $charges['remaining_principal_cents'],
        ];

        $allocated = ['fine' => 0, 'mora' => 0, 'interest' => 0, 'principal' => 0];
        $remainingToAllocate = $amountCents;

        foreach ($buckets as $bucket) {
            if ($remainingToAllocate <= 0) {
                break;
            }
            $take = min($remainingToAllocate, $available[$bucket]);
            $allocated[$bucket] = $take;
            $remainingToAllocate -= $take;
        }

        $allocated['total'] = $allocated['fine'] + $allocated['mora'] + $allocated['interest'] + $allocated['principal'];
        return $allocated;
    }

    /**
     * Simula quitação antecipada de todo o empréstimo sem alterar dados no banco.
     *
     * @return array<string, mixed>
     */
    public static function simulateEarlyPayoff(
        array $loan,
        array $installments,
        ?float $discountRateOnFutureInterest = null,
        ?string $referenceDate = null
    ): array {
        $refDateStr = $referenceDate ?? date('Y-m-d');
        $discountPct = $discountRateOnFutureInterest ?? (float) ($loan['early_payoff_discount_rate'] ?? 0.0);
        if ($discountPct < 0 || $discountPct > 100) {
            throw new InvalidArgumentException('O percentual de desconto deve estar entre 0% e 100%.');
        }

        $remPrincipalTotal = 0;
        $earnedOrOverdueInterest = 0;
        $futureInterest = 0;
        $remFineTotal = 0;
        $remMoraTotal = 0;
        $openInstallmentIds = [];

        foreach ($installments as $inst) {
            if (in_array((string) $inst['status'], ['paid', 'renegotiated', 'cancelled'], true)) {
                continue;
            }
            $charges = self::calculateInstallmentCharges($inst, $loan, $refDateStr);
            if ($charges['total_updated_due_cents'] <= 0) {
                continue;
            }

            $openInstallmentIds[] = (int) $inst['id'];
            $remPrincipalTotal += (int) $charges['remaining_principal_cents'];
            $remFineTotal += (int) $charges['remaining_fine_cents'];
            $remMoraTotal += (int) $charges['remaining_mora_cents'];

            if ((string) $inst['due_date'] <= $refDateStr) {
                $earnedOrOverdueInterest += (int) $charges['remaining_interest_cents'];
            } else {
                $futureInterest += (int) $charges['remaining_interest_cents'];
            }
        }

        $discountCents = (int) round($futureInterest * ($discountPct / 100.0), 0, PHP_ROUND_HALF_UP);
        $payableFutureInterest = max(0, $futureInterest - $discountCents);
        $totalPayableInterest = $earnedOrOverdueInterest + $payableFutureInterest;
        $payoffTotal = $remPrincipalTotal + $totalPayableInterest + $remFineTotal + $remMoraTotal;

        $memory = [
            'reference_date'               => $refDateStr,
            'open_installments_count'      => count($openInstallmentIds),
            'remaining_principal_cents'    => $remPrincipalTotal,
            'earned_overdue_interest_cents'=> $earnedOrOverdueInterest,
            'future_interest_cents'        => $futureInterest,
            'discount_rate_pct'            => $discountPct,
            'discount_cents'               => $discountCents,
            'payable_future_interest_cents'=> $payableFutureInterest,
            'fine_cents'                   => $remFineTotal,
            'mora_cents'                   => $remMoraTotal,
            'payoff_total_cents'           => $payoffTotal,
        ];

        return [
            'open_installment_ids'          => $openInstallmentIds,
            'remaining_principal_cents'     => $remPrincipalTotal,
            'earned_overdue_interest_cents' => $earnedOrOverdueInterest,
            'future_interest_cents'         => $futureInterest,
            'discount_rate_pct'             => $discountPct,
            'discount_cents'                => $discountCents,
            'payable_interest_cents'        => $totalPayableInterest,
            'fine_cents'                    => $remFineTotal,
            'mora_cents'                    => $remMoraTotal,
            'payoff_total_cents'            => $payoffTotal,
            'memory'                        => $memory,
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function generateDueDates(DateTimeImmutable $firstDueDate, int $count, string $periodicity, int $customDays = 30): array
    {
        $dates = [];
        $baseDay = (int) $firstDueDate->format('d');

        for ($i = 0; $i < $count; $i++) {
            if ($i === 0) {
                $dates[] = $firstDueDate->format('Y-m-d');
                continue;
            }

            if ($periodicity === 'weekly') {
                $dates[] = $firstDueDate->modify('+' . ($i * 7) . ' days')->format('Y-m-d');
            } elseif ($periodicity === 'biweekly') {
                $dates[] = $firstDueDate->modify('+' . ($i * 15) . ' days')->format('Y-m-d');
            } elseif ($periodicity === 'custom') {
                $step = max(1, $customDays);
                $dates[] = $firstDueDate->modify('+' . ($i * $step) . ' days')->format('Y-m-d');
            } else {
                // Mensal preservando o dia original ou último dia do mês (evita salto de 31/01 -> 03/03)
                $targetMonthStart = $firstDueDate->modify('first day of +' . $i . ' month');
                $daysInTargetMonth = (int) $targetMonthStart->format('t');
                $day = min($baseDay, $daysInTargetMonth);
                $dates[] = $targetMonthStart->setDate(
                    (int) $targetMonthStart->format('Y'),
                    (int) $targetMonthStart->format('m'),
                    $day
                )->format('Y-m-d');
            }
        }

        return $dates;
    }
}
