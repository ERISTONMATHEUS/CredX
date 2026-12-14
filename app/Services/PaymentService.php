<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Serviço de Recebimentos, Pagamentos Parciais, Quitação Antecipada e Estornos.
 */
final class PaymentService
{
    /**
     * Registra pagamento total ou parcial de uma parcela.
     */
    public static function registerInstallmentPayment(
        int $installmentId,
        int $amountCents,
        string $paymentMethod = 'pix',
        ?string $paymentDate = null,
        ?string $referenceCode = null,
        ?string $notes = null,
        ?int $userId = null
    ): int {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('O valor recebido deve ser maior que zero.');
        }

        $paymentDateTime = $paymentDate ? (strlen($paymentDate) === 10 ? $paymentDate . ' ' . date('H:i:s') : $paymentDate) : date('Y-m-d H:i:s');
        $refDateOnly = substr($paymentDateTime, 0, 10);
        $actorId = $userId ?? current_user_id();

        return Database::transaction(static function (PDO $pdo) use (
            $installmentId,
            $amountCents,
            $paymentMethod,
            $paymentDateTime,
            $refDateOnly,
            $referenceCode,
            $notes,
            $actorId
        ): int {
            $instStmt = $pdo->prepare('SELECT * FROM loan_installments WHERE id = :id LIMIT 1 FOR UPDATE');
            $instStmt->execute(['id' => $installmentId]);
            $inst = $instStmt->fetch();
            if (!$inst) {
                throw new InvalidArgumentException('Parcela não encontrada.');
            }
            if (in_array($inst['status'], ['paid', 'renegotiated', 'cancelled'], true)) {
                throw new RuntimeException('Esta parcela não aceita novos recebimentos (situação atual: ' . $inst['status'] . ').');
            }

            $loanStmt = $pdo->prepare('SELECT l.*, c.full_name AS client_name FROM loans l INNER JOIN clients c ON c.id = l.client_id WHERE l.id = :id LIMIT 1 FOR UPDATE');
            $loanStmt->execute(['id' => $inst['loan_id']]);
            $loan = $loanStmt->fetch();
            if (!$loan || $loan['status'] !== 'active') {
                throw new RuntimeException('Somente empréstimos ativos podem receber pagamentos.');
            }

            $charges = FinancialCalculatorService::calculateInstallmentCharges($inst, $loan, $refDateOnly);
            $allocated = FinancialCalculatorService::allocatePayment(
                $amountCents,
                $charges,
                (string) $loan['payment_allocation_order']
            );

            $isFullSettlement = ($amountCents >= (int) $charges['total_updated_due_cents']);
            $paymentType = $isFullSettlement ? 'installment' : 'partial';
            $paymentCode = 'PAG-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $memory = [
                'reference_date' => $refDateOnly,
                'charges_before' => $charges,
                'allocation_order' => $loan['payment_allocation_order'],
                'allocated' => $allocated,
            ];

            $payStmt = $pdo->prepare(
                'INSERT INTO payments (
                    payment_code, loan_id, installment_id, client_id, payment_type, amount_cents,
                    allocated_fine_cents, allocated_mora_cents, allocated_interest_cents, allocated_principal_cents,
                    discount_cents, payment_method, payment_date, reference_code, notes, calculation_memory_json, status, created_by
                ) VALUES (
                    :code, :loan_id, :inst_id, :client_id, :ptype, :amount,
                    :fine, :mora, :interest, :principal,
                    0, :method, :pdate, :ref, :notes, :memory, "confirmed", :created_by
                )'
            );
            $payStmt->execute([
                'code'       => $paymentCode,
                'loan_id'    => $loan['id'],
                'inst_id'    => $inst['id'],
                'client_id'  => $loan['client_id'],
                'ptype'      => $paymentType,
                'amount'     => $amountCents,
                'fine'       => $allocated['fine'],
                'mora'       => $allocated['mora'],
                'interest'   => $allocated['interest'],
                'principal'  => $allocated['principal'],
                'method'     => $paymentMethod,
                'pdate'      => $paymentDateTime,
                'ref'        => $referenceCode,
                'notes'      => $notes,
                'memory'     => json_encode($memory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_by' => $actorId,
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            $newPaidPrincipal = (int) $inst['paid_principal_cents'] + $allocated['principal'];
            $newPaidInterest = (int) $inst['paid_interest_cents'] + $allocated['interest'];
            $newPaidFine = (int) $inst['paid_fine_cents'] + $allocated['fine'];
            $newPaidMora = (int) $inst['paid_mora_cents'] + $allocated['mora'];
            $newPaidTotal = (int) $inst['paid_total_cents'] + $amountCents;

            $remainingAfter = (int) $charges['total_updated_due_cents'] - $amountCents;
            $newStatus = $remainingAfter <= 0 ? 'paid' : 'partial';
            $paidAt = $newStatus === 'paid' ? $paymentDateTime : null;

            $updInst = $pdo->prepare(
                'UPDATE loan_installments SET
                    paid_principal_cents = :pp,
                    paid_interest_cents = :pi,
                    paid_fine_cents = :pf,
                    paid_mora_cents = :pm,
                    paid_total_cents = :pt,
                    status = :status,
                    paid_at = COALESCE(:paid_at, paid_at)
                 WHERE id = :id'
            );
            $updInst->execute([
                'pp'      => $newPaidPrincipal,
                'pi'      => $newPaidInterest,
                'pf'      => $newPaidFine,
                'pm'      => $newPaidMora,
                'pt'      => $newPaidTotal,
                'status'  => $newStatus,
                'paid_at' => $paidAt,
                'id'      => $inst['id'],
            ]);

            $origin = $loan['client_name'] . ' (' . $loan['loan_code'] . ')';
            $instLabel = 'Parcela ' . $inst['installment_number'] . '/' . $loan['installments_count'];

            // Registra cada componente separadamente no Livro Razão (Ledger)
            $ledgerMap = [
                'principal_receipt' => [$allocated['principal'], "Recebimento de principal - {$instLabel} ({$paymentCode})"],
                'interest_receipt'  => [$allocated['interest'],  "Recebimento de juros - {$instLabel} ({$paymentCode})"],
                'fine_receipt'      => [$allocated['fine'],      "Recebimento de multa - {$instLabel} ({$paymentCode})"],
                'mora_receipt'      => [$allocated['mora'],      "Recebimento de juros de mora - {$instLabel} ({$paymentCode})"],
            ];

            foreach ($ledgerMap as $cat => [$val, $desc]) {
                if ($val > 0) {
                    LedgerService::record(
                        category: $cat,
                        direction: 'in',
                        amountCents: $val,
                        originLabel: $origin,
                        destinationLabel: 'Caixa CredX (' . payment_method_label($paymentMethod) . ')',
                        description: $desc,
                        justification: $notes,
                        loanId: (int) $loan['id'],
                        installmentId: (int) $inst['id'],
                        paymentId: $paymentId,
                        occurredAt: $paymentDateTime,
                        userId: $actorId
                    );
                }
            }

            // Verifica se todas as parcelas do empréstimo foram quitadas
            $openCountStmt = $pdo->prepare(
                "SELECT COUNT(*) FROM loan_installments WHERE loan_id = :loan_id AND status NOT IN ('paid', 'renegotiated', 'cancelled')"
            );
            $openCountStmt->execute(['loan_id' => $loan['id']]);
            if ((int) $openCountStmt->fetchColumn() === 0) {
                $pdo->prepare("UPDATE loans SET status = 'paid_off', paid_off_at = :dt WHERE id = :id")
                    ->execute(['dt' => $paymentDateTime, 'id' => $loan['id']]);
            }

            AuditService::log(
                'payment_registered',
                'payment',
                $paymentId,
                "Recebimento {$paymentCode} de " . money_from_cents($amountCents) . " na {$instLabel} do contrato {$loan['loan_code']}",
                ['installment_status_before' => $inst['status']],
                ['payment_code' => $paymentCode, 'allocated' => $allocated, 'installment_status_after' => $newStatus],
                $actorId
            );

            return $paymentId;
        });
    }

    /**
     * Executa quitação antecipada confirmada de um empréstimo ativo.
     */
    public static function executeEarlyPayoff(
        int $loanId,
        float $discountRateOnFutureInterest,
        string $paymentMethod = 'pix',
        ?string $paymentDate = null,
        ?string $referenceCode = null,
        ?string $notes = null,
        ?int $userId = null
    ): int {
        $paymentDateTime = $paymentDate ? (strlen($paymentDate) === 10 ? $paymentDate . ' ' . date('H:i:s') : $paymentDate) : date('Y-m-d H:i:s');
        $refDateOnly = substr($paymentDateTime, 0, 10);
        $actorId = $userId ?? current_user_id();

        return Database::transaction(static function (PDO $pdo) use (
            $loanId,
            $discountRateOnFutureInterest,
            $paymentMethod,
            $paymentDateTime,
            $refDateOnly,
            $referenceCode,
            $notes,
            $actorId
        ): int {
            $loanStmt = $pdo->prepare('SELECT l.*, c.full_name AS client_name FROM loans l INNER JOIN clients c ON c.id = l.client_id WHERE l.id = :id LIMIT 1 FOR UPDATE');
            $loanStmt->execute(['id' => $loanId]);
            $loan = $loanStmt->fetch();

            if (!$loan || $loan['status'] !== 'active') {
                throw new RuntimeException('A quitação antecipada só pode ser confirmada em empréstimos ativos.');
            }

            $instStmt = $pdo->prepare('SELECT * FROM loan_installments WHERE loan_id = :loan_id ORDER BY installment_number ASC FOR UPDATE');
            $instStmt->execute(['loan_id' => $loanId]);
            $installments = $instStmt->fetchAll();

            $quote = FinancialCalculatorService::simulateEarlyPayoff($loan, $installments, $discountRateOnFutureInterest, $refDateOnly);
            if ($quote['payoff_total_cents'] <= 0 || empty($quote['open_installment_ids'])) {
                throw new RuntimeException('Não há saldo devedor aberto para quitação neste empréstimo.');
            }

            $paymentCode = 'QUI-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

            $payStmt = $pdo->prepare(
                'INSERT INTO payments (
                    payment_code, loan_id, installment_id, client_id, payment_type, amount_cents,
                    allocated_fine_cents, allocated_mora_cents, allocated_interest_cents, allocated_principal_cents,
                    discount_cents, payment_method, payment_date, reference_code, notes, calculation_memory_json, status, created_by
                ) VALUES (
                    :code, :loan_id, NULL, :client_id, "early_payoff", :amount,
                    :fine, :mora, :interest, :principal,
                    :discount, :method, :pdate, :ref, :notes, :memory, "confirmed", :created_by
                )'
            );
            $payStmt->execute([
                'code'       => $paymentCode,
                'loan_id'    => $loanId,
                'client_id'  => $loan['client_id'],
                'amount'     => $quote['payoff_total_cents'],
                'fine'       => $quote['fine_cents'],
                'mora'       => $quote['mora_cents'],
                'interest'   => $quote['payable_interest_cents'],
                'principal'  => $quote['remaining_principal_cents'],
                'discount'   => $quote['discount_cents'],
                'method'     => $paymentMethod,
                'pdate'      => $paymentDateTime,
                'ref'        => $referenceCode,
                'notes'      => $notes ?? 'Quitação antecipada confirmada',
                'memory'     => json_encode($quote['memory'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_by' => $actorId,
            ]);
            $paymentId = (int) $pdo->lastInsertId();

            // Liquida todas as parcelas abertas registrando exatamente o valor quitado + desconto proporcional
            $discountLeft = (int) $quote['discount_cents'];
            $futureInstIds = [];
            foreach ($installments as $inst) {
                if (!in_array((int) $inst['id'], $quote['open_installment_ids'], true)) {
                    continue;
                }
                if ((string) $inst['due_date'] > $refDateOnly) {
                    $futureInstIds[] = (int) $inst['id'];
                }
            }
            $lastFutureId = !empty($futureInstIds) ? end($futureInstIds) : null;

            foreach ($installments as $inst) {
                $iid = (int) $inst['id'];
                if (!in_array($iid, $quote['open_installment_ids'], true)) {
                    continue;
                }
                $ch = FinancialCalculatorService::calculateInstallmentCharges($inst, $loan, $refDateOnly);
                $remInt = (int) $ch['remaining_interest_cents'];
                $instDiscount = 0;
                if ((string) $inst['due_date'] > $refDateOnly && $discountLeft > 0) {
                    if ($iid === $lastFutureId) {
                        $instDiscount = min($remInt, $discountLeft);
                    } else {
                        $instDiscount = min($remInt, (int) round($remInt * ($discountRateOnFutureInterest / 100.0), 0, PHP_ROUND_HALF_UP), $discountLeft);
                    }
                    $discountLeft -= $instDiscount;
                }

                $paidIntNow = max(0, $remInt - $instDiscount);
                $paidPrinNow = (int) $ch['remaining_principal_cents'];
                $paidFineNow = (int) $ch['remaining_fine_cents'];
                $paidMoraNow = (int) $ch['remaining_mora_cents'];
                $paidTotNow = $paidPrinNow + $paidIntNow + $paidFineNow + $paidMoraNow;

                $pdo->prepare(
                    'UPDATE loan_installments SET
                        paid_principal_cents = paid_principal_cents + :pp,
                        paid_interest_cents = paid_interest_cents + :pi,
                        paid_fine_cents = paid_fine_cents + :pf,
                        paid_mora_cents = paid_mora_cents + :pm,
                        paid_total_cents = paid_total_cents + :pt,
                        discount_cents = discount_cents + :disc,
                        status = "paid",
                        paid_at = :paid_at,
                        notes = CONCAT(COALESCE(notes, ""), :note)
                     WHERE id = :id'
                )->execute([
                    'pp'      => $paidPrinNow,
                    'pi'      => $paidIntNow,
                    'pf'      => $paidFineNow,
                    'pm'      => $paidMoraNow,
                    'pt'      => $paidTotNow,
                    'disc'    => $instDiscount,
                    'paid_at' => $paymentDateTime,
                    'note'    => " [Quitada antecipadamente via {$paymentCode}]",
                    'id'      => $iid,
                ]);
            }

            $origin = $loan['client_name'] . ' (' . $loan['loan_code'] . ')';
            $ledgerMap = [
                'principal_receipt' => [$quote['remaining_principal_cents'], "Quitação antecipada (Principal) - {$loan['loan_code']} ({$paymentCode})"],
                'interest_receipt'  => [$quote['payable_interest_cents'],    "Quitação antecipada (Juros) - {$loan['loan_code']} ({$paymentCode})"],
                'fine_receipt'      => [$quote['fine_cents'],                "Quitação antecipada (Multas) - {$loan['loan_code']} ({$paymentCode})"],
                'mora_receipt'      => [$quote['mora_cents'],                "Quitação antecipada (Mora) - {$loan['loan_code']} ({$paymentCode})"],
            ];
            foreach ($ledgerMap as $cat => [$val, $desc]) {
                if ($val > 0) {
                    LedgerService::record(
                        category: $cat,
                        direction: 'in',
                        amountCents: $val,
                        originLabel: $origin,
                        destinationLabel: 'Caixa CredX (' . payment_method_label($paymentMethod) . ')',
                        description: $desc,
                        justification: $notes ?? 'Quitação antecipada',
                        loanId: $loanId,
                        paymentId: $paymentId,
                        occurredAt: $paymentDateTime,
                        userId: $actorId
                    );
                }
            }

            $pdo->prepare("UPDATE loans SET status = 'paid_off', paid_off_at = :dt WHERE id = :id")
                ->execute(['dt' => $paymentDateTime, 'id' => $loanId]);

            AuditService::log(
                'early_payoff_confirmed',
                'loan',
                $loanId,
                "Quitação antecipada {$paymentCode} de " . money_from_cents((int) $quote['payoff_total_cents']) . " para {$loan['loan_code']}",
                ['status' => 'active'],
                ['payment_code' => $paymentCode, 'quote' => $quote['memory']],
                $actorId
            );

            return $paymentId;
        });
    }

    /**
     * Estorna um recebimento confirmado de parcela (não apaga registros, gera estorno no ledger).
     */
    public static function reversePayment(int $paymentId, string $reason, ?int $userId = null): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new InvalidArgumentException('Informe uma justificativa (mínimo 5 caracteres) para estornar o pagamento.');
        }

        $actorId = $userId ?? current_user_id();

        Database::transaction(static function (PDO $pdo) use ($paymentId, $reason, $actorId): void {
            $stmt = $pdo->prepare('SELECT * FROM payments WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $paymentId]);
            $payment = $stmt->fetch();

            if (!$payment) {
                throw new InvalidArgumentException('Pagamento não encontrado.');
            }
            if ($payment['status'] === 'reversed') {
                throw new RuntimeException('Este pagamento já foi estornado.');
            }
            if ($payment['payment_type'] === 'early_payoff') {
                throw new RuntimeException('Estorno de quitação antecipada deve ser tratado via ajuste administrativo detalhado para preservar rateio entre parcelas.');
            }

            // Estorna todas as movimentações financeiras vinculadas a este pagamento
            $txStmt = $pdo->prepare("SELECT id FROM financial_transactions WHERE payment_id = :pid AND category != 'reversal'");
            $txStmt->execute(['pid' => $paymentId]);
            foreach ($txStmt->fetchAll() as $txRow) {
                LedgerService::reverseTransaction((int) $txRow['id'], 'Estorno de pagamento ' . $payment['payment_code'] . ': ' . $reason, $actorId);
            }

            if ($payment['installment_id'] !== null) {
                $instStmt = $pdo->prepare('SELECT * FROM loan_installments WHERE id = :id LIMIT 1 FOR UPDATE');
                $instStmt->execute(['id' => $payment['installment_id']]);
                $inst = $instStmt->fetch();
                if ($inst) {
                    $newPP = max(0, (int) $inst['paid_principal_cents'] - (int) $payment['allocated_principal_cents']);
                    $newPI = max(0, (int) $inst['paid_interest_cents'] - (int) $payment['allocated_interest_cents']);
                    $newPF = max(0, (int) $inst['paid_fine_cents'] - (int) $payment['allocated_fine_cents']);
                    $newPM = max(0, (int) $inst['paid_mora_cents'] - (int) $payment['allocated_mora_cents']);
                    $newPT = max(0, (int) $inst['paid_total_cents'] - (int) $payment['amount_cents']);

                    $isOverdue = (string) $inst['due_date'] < date('Y-m-d');
                    $restoredStatus = $newPT > 0 ? 'partial' : ($isOverdue ? 'overdue' : 'pending');

                    $pdo->prepare(
                        'UPDATE loan_installments SET
                            paid_principal_cents = :pp, paid_interest_cents = :pi,
                            paid_fine_cents = :pf, paid_mora_cents = :pm,
                            paid_total_cents = :pt, status = :st, paid_at = NULL
                         WHERE id = :id'
                    )->execute([
                        'pp' => $newPP,
                        'pi' => $newPI,
                        'pf' => $newPF,
                        'pm' => $newPM,
                        'pt' => $newPT,
                        'st' => $restoredStatus,
                        'id' => $inst['id'],
                    ]);
                }
            }

            // Reabre o empréstimo caso tivesse sido marcado como quitado
            $pdo->prepare("UPDATE loans SET status = 'active', paid_off_at = NULL WHERE id = :id AND status = 'paid_off'")
                ->execute(['id' => $payment['loan_id']]);

            $pdo->prepare("UPDATE payments SET status = 'reversed', reversed_at = NOW(), reversed_by = :uid, reversal_reason = :reason WHERE id = :id")
                ->execute(['uid' => $actorId, 'reason' => $reason, 'id' => $paymentId]);

            AuditService::log(
                'payment_reversed',
                'payment',
                $paymentId,
                "Pagamento {$payment['payment_code']} estornado",
                ['status' => 'confirmed', 'amount_cents' => (int) $payment['amount_cents']],
                ['status' => 'reversed', 'reason' => $reason],
                $actorId
            );
        });
    }
}
