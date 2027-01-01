<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Serviço de Renegociação de Empréstimos.
 * Preserva 100% do histórico de parcelas/pagamentos anteriores e cria vínculo rastreável.
 */
final class RenegotiationService
{
    /**
     * Calcula a dívida atual consolidada de um empréstimo ativo para simulação de renegociação.
     *
     * @return array<string, int|array>
     */
    public static function calculateCurrentDebt(array $loan, array $installments, ?string $referenceDate = null): array
    {
        $refDate = $referenceDate ?? date('Y-m-d');
        $principal = 0;
        $interest = 0;
        $fine = 0;
        $mora = 0;
        $openCount = 0;

        foreach ($installments as $inst) {
            if (in_array((string) $inst['status'], ['paid', 'renegotiated', 'cancelled'], true)) {
                continue;
            }
            $ch = FinancialCalculatorService::calculateInstallmentCharges($inst, $loan, $refDate);
            if ($ch['total_updated_due_cents'] <= 0) {
                continue;
            }
            $openCount++;
            $principal += (int) $ch['remaining_principal_cents'];
            $interest += (int) $ch['remaining_interest_cents'];
            $fine += (int) $ch['remaining_fine_cents'];
            $mora += (int) $ch['remaining_mora_cents'];
        }

        return [
            'open_installments_count'     => $openCount,
            'outstanding_principal_cents' => $principal,
            'accrued_interest_cents'      => $interest,
            'accrued_fine_cents'          => $fine,
            'accrued_mora_cents'          => $mora,
            'gross_debt_cents'            => $principal + $interest + $fine + $mora,
        ];
    }

    /**
     * Executa a renegociação dentro de uma transação atômica.
     */
    public static function execute(
        int $originalLoanId,
        int $discountCents,
        int $entryPaymentCents,
        string $entryPaymentMethod,
        float $newInterestRate,
        string $newMode,
        int $newInstallmentsCount,
        string $newPeriodicity,
        ?int $newCustomDays,
        string $newFirstDueDate,
        string $justification,
        float $lateFeeRate,
        float $dailyMoraRate,
        float $earlyDiscountRate,
        string $allocationOrder,
        ?int $userId = null
    ): int {
        $justification = trim($justification);
        if (mb_strlen($justification, 'UTF-8') < 5) {
            throw new InvalidArgumentException('Informe a justificativa da renegociação (mínimo 5 caracteres).');
        }

        $actorId = $userId ?? current_user_id();

        return Database::transaction(static function (PDO $pdo) use (
            $originalLoanId,
            $discountCents,
            $entryPaymentCents,
            $entryPaymentMethod,
            $newInterestRate,
            $newMode,
            $newInstallmentsCount,
            $newPeriodicity,
            $newCustomDays,
            $newFirstDueDate,
            $justification,
            $lateFeeRate,
            $dailyMoraRate,
            $earlyDiscountRate,
            $allocationOrder,
            $actorId
        ): int {
            $loanStmt = $pdo->prepare('SELECT l.*, c.full_name AS client_name FROM loans l INNER JOIN clients c ON c.id = l.client_id WHERE l.id = :id LIMIT 1 FOR UPDATE');
            $loanStmt->execute(['id' => $originalLoanId]);
            $origLoan = $loanStmt->fetch();

            if (!$origLoan || $origLoan['status'] !== 'active') {
                throw new RuntimeException('Somente empréstimos ativos podem ser renegociados.');
            }

            $instStmt = $pdo->prepare('SELECT * FROM loan_installments WHERE loan_id = :id ORDER BY installment_number ASC FOR UPDATE');
            $instStmt->execute(['id' => $originalLoanId]);
            $origInstallments = $instStmt->fetchAll();

            $debt = self::calculateCurrentDebt($origLoan, $origInstallments);
            $grossDebt = (int) $debt['gross_debt_cents'];
            if ($grossDebt <= 0) {
                throw new RuntimeException('Não há saldo devedor aberto neste contrato para renegociação.');
            }

            if ($discountCents < 0 || $discountCents >= $grossDebt) {
                throw new InvalidArgumentException('O desconto informado é inválido em relação à dívida atual.');
            }
            $netDebt = $grossDebt - $discountCents;
            if ($entryPaymentCents < 0 || $entryPaymentCents >= $netDebt) {
                throw new InvalidArgumentException('A entrada deve ser menor que o saldo líquido renegociado (para quitação total use Quitação Antecipada).');
            }

            $newPrincipalCents = $netDebt - $entryPaymentCents;

            // Simula o novo cronograma com o saldo renegociado
            $sim = FinancialCalculatorService::simulate([
                'principal_cents'    => $newPrincipalCents,
                'interest_rate'      => $newInterestRate,
                'calculation_mode'   => $newMode,
                'installments_count' => $newInstallmentsCount,
                'periodicity'        => $newPeriodicity,
                'custom_days'        => $newCustomDays,
                'first_due_date'     => $newFirstDueDate,
            ]);

            $newLoanCode = 'TMP-' . bin2hex(random_bytes(8)); // trocado pelo número definitivo assim que o ID existir
            $now = date('Y-m-d H:i:s');

            // Cria o novo contrato vinculado ao contrato original (parent_loan_id)
            $insLoan = $pdo->prepare(
                'INSERT INTO loans (
                    loan_code, client_id, parent_loan_id, requested_amount_cents, approved_amount_cents,
                    interest_rate, calculation_mode, installments_count, periodicity, custom_days,
                    contract_date, first_due_date, maturity_date, late_fee_rate, daily_late_interest_rate,
                    early_payoff_discount_rate, payment_allocation_order, status, formalized_at, formalized_by,
                    disbursed_at, disbursed_by, notes, calculation_memory_json, is_demo, created_by
                ) VALUES (
                    :code, :client_id, :parent_id, :req, :app,
                    :rate, :mode, :cnt, :per, :cdays,
                    :cdate, :fdate, :mdate, :late_fee, :daily_mora,
                    :early_disc, :alloc_order, "active", :form_at, :form_by,
                    :disb_at, :disb_by, :notes, :memory, :is_demo, :created_by
                )'
            );
            $insLoan->execute([
                'code'        => $newLoanCode,
                'client_id'   => $origLoan['client_id'],
                'parent_id'   => $originalLoanId,
                'req'         => $newPrincipalCents,
                'app'         => $newPrincipalCents,
                'rate'        => $newInterestRate,
                'mode'        => $newMode,
                'cnt'         => $newInstallmentsCount,
                'per'         => $newPeriodicity,
                'cdays'       => $newPeriodicity === 'custom' ? $newCustomDays : null,
                'cdate'       => date('Y-m-d'),
                'fdate'       => $sim['first_due_date'],
                'mdate'       => $sim['maturity_date'],
                'late_fee'    => $lateFeeRate,
                'daily_mora'  => $dailyMoraRate,
                'early_disc'  => $earlyDiscountRate,
                'alloc_order' => $allocationOrder,
                'form_at'     => $now,
                'form_by'     => $actorId,
                'disb_at'     => $now,
                'disb_by'     => $actorId,
                'notes'       => "Renegociação do contrato {$origLoan['loan_code']}. Justificativa: {$justification}",
                'memory'      => json_encode($sim['memory'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'is_demo'     => (int) $origLoan['is_demo'],
                'created_by'  => $actorId,
            ]);
            $newLoanId = (int) $pdo->lastInsertId();
            $newLoanCode = \App\Models\LoanModel::assignContractNumber($pdo, $newLoanId, date('Y-m-d'));

            // Insere novas parcelas
            $insInst = $pdo->prepare(
                'INSERT INTO loan_installments (loan_id, installment_number, due_date, principal_cents, interest_cents, original_amount_cents, status)
                 VALUES (:loan_id, :num, :due, :prin, :intr, :orig, "pending")'
            );
            foreach ($sim['installments'] as $row) {
                $insInst->execute([
                    'loan_id' => $newLoanId,
                    'num'     => $row['installment_number'],
                    'due'     => $row['due_date'],
                    'prin'    => $row['principal_cents'],
                    'intr'    => $row['interest_cents'],
                    'orig'    => $row['amount_cents'],
                ]);
            }

            // Preserva parcelas pagas do contrato antigo; marca apenas as abertas como 'renegotiated'
            $pdo->prepare(
                "UPDATE loan_installments
                 SET status = 'renegotiated', renegotiated_at = :now
                 WHERE loan_id = :id AND status IN ('pending', 'overdue', 'partial')"
            )->execute(['now' => $now, 'id' => $originalLoanId]);

            $pdo->prepare("UPDATE loans SET status = 'renegotiated' WHERE id = :id")
                ->execute(['id' => $originalLoanId]);

            $renegCode = 'REN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $renegMemory = [
                'original_debt' => $debt,
                'discount_cents' => $discountCents,
                'entry_payment_cents' => $entryPaymentCents,
                'new_schedule_summary' => $sim['memory']['summary'] ?? [],
            ];

            $insReneg = $pdo->prepare(
                'INSERT INTO renegotiations (
                    renegotiation_code, original_loan_id, new_loan_id, client_id,
                    outstanding_principal_cents, accrued_interest_cents, accrued_fine_cents, accrued_mora_cents,
                    discount_cents, total_debt_cents, entry_payment_cents, new_principal_cents,
                    new_interest_rate, new_calculation_mode, new_installments_count, new_periodicity,
                    new_first_due_date, justification, calculation_memory_json, created_by
                ) VALUES (
                    :code, :orig_id, :new_id, :client_id,
                    :op, :ai, :af, :am,
                    :disc, :tdebt, :entry, :nprin,
                    :nrate, :nmode, :ncnt, :nper,
                    :nfdate, :just, :mem, :uid
                )'
            );
            $insReneg->execute([
                'code'      => $renegCode,
                'orig_id'   => $originalLoanId,
                'new_id'    => $newLoanId,
                'client_id' => $origLoan['client_id'],
                'op'        => $debt['outstanding_principal_cents'],
                'ai'        => $debt['accrued_interest_cents'],
                'af'        => $debt['accrued_fine_cents'],
                'am'        => $debt['accrued_mora_cents'],
                'disc'      => $discountCents,
                'tdebt'     => $netDebt,
                'entry'     => $entryPaymentCents,
                'nprin'     => $newPrincipalCents,
                'nrate'     => $newInterestRate,
                'nmode'     => $newMode,
                'ncnt'      => $newInstallmentsCount,
                'nper'      => $newPeriodicity,
                'nfdate'    => $newFirstDueDate,
                'just'      => $justification,
                'mem'       => json_encode($renegMemory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'uid'       => $actorId,
            ]);
            $renegId = (int) $pdo->lastInsertId();

            // Se houve pagamento de entrada na renegociação, registra entrada real no Ledger
            if ($entryPaymentCents > 0) {
                $payCode = 'PAG-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $pdo->prepare(
                    'INSERT INTO payments (
                        payment_code, loan_id, installment_id, client_id, payment_type, amount_cents,
                        allocated_fine_cents, allocated_mora_cents, allocated_interest_cents, allocated_principal_cents,
                        discount_cents, payment_method, payment_date, notes, status, created_by
                    ) VALUES (
                        :code, :loan_id, NULL, :client_id, "renegotiation_entry", :amount,
                        0, 0, 0, :principal, 0, :method, :pdate, :notes, "confirmed", :uid
                    )'
                )->execute([
                    'code'      => $payCode,
                    'loan_id'   => $originalLoanId,
                    'client_id' => $origLoan['client_id'],
                    'amount'    => $entryPaymentCents,
                    'principal' => $entryPaymentCents,
                    'method'    => $entryPaymentMethod,
                    'pdate'     => $now,
                    'notes'     => "Entrada da renegociação {$renegCode}",
                    'uid'       => $actorId,
                ]);
                $entryPayId = (int) $pdo->lastInsertId();

                LedgerService::record(
                    category: 'principal_receipt',
                    direction: 'in',
                    amountCents: $entryPaymentCents,
                    originLabel: $origLoan['client_name'] . ' (' . $origLoan['loan_code'] . ')',
                    destinationLabel: 'Caixa CredX (' . payment_method_label($entryPaymentMethod) . ')',
                    description: "Entrada de renegociação {$renegCode} ({$payCode})",
                    justification: $justification,
                    loanId: $originalLoanId,
                    paymentId: $entryPayId,
                    renegotiationId: $renegId,
                    occurredAt: $now,
                    userId: $actorId
                );
            }

            AuditService::log(
                'loan_renegotiated',
                'renegotiation',
                $renegId,
                "Contrato {$origLoan['loan_code']} renegociado para novo contrato {$newLoanCode}",
                ['original_loan_id' => $originalLoanId, 'gross_debt_cents' => $grossDebt],
                ['new_loan_id' => $newLoanId, 'new_loan_code' => $newLoanCode, 'new_principal_cents' => $newPrincipalCents],
                $actorId
            );

            return $newLoanId;
        });
    }
}
