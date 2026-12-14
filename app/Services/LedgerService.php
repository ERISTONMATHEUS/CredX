<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Livro Razão Imutável (Ledger) do CredX.
 * Nenhuma tela altera o saldo diretamente: toda alteração financeira deriva de uma movimentação registrada aqui.
 */
final class LedgerService
{
    public static function getCurrentCashBalanceCents(?PDO $pdo = null): int
    {
        $pdo ??= Database::getConnection();
        $val = $pdo->query(
            "SELECT COALESCE(SUM(CASE WHEN direction = 'in' THEN amount_cents ELSE -amount_cents END), 0)
             FROM financial_transactions"
        )->fetchColumn();
        return (int) $val;
    }

    /**
     * Registra uma movimentação financeira imutável dentro de transação MySQL.
     */
    public static function record(
        string $category,
        string $direction,
        int $amountCents,
        string $originLabel,
        string $destinationLabel,
        string $description,
        ?string $justification = null,
        ?int $loanId = null,
        ?int $installmentId = null,
        ?int $paymentId = null,
        ?int $expenseId = null,
        ?int $renegotiationId = null,
        ?int $relatedTransactionId = null,
        ?string $occurredAt = null,
        ?int $userId = null,
        bool $allowNegativeBalance = false
    ): int {
        if ($amountCents <= 0) {
            throw new InvalidArgumentException('O valor da movimentação financeira deve ser maior que zero.');
        }
        if (!in_array($direction, ['in', 'out'], true)) {
            throw new InvalidArgumentException('Direção financeira inválida.');
        }

        return Database::transaction(static function (PDO $pdo) use (
            $category,
            $direction,
            $amountCents,
            $originLabel,
            $destinationLabel,
            $description,
            $justification,
            $loanId,
            $installmentId,
            $paymentId,
            $expenseId,
            $renegotiationId,
            $relatedTransactionId,
            $occurredAt,
            $userId,
            $allowNegativeBalance
        ): int {
            // Bloqueia a última movimentação para serializar o cálculo de saldo em concorrência
            $pdo->query('SELECT id FROM financial_transactions ORDER BY id DESC LIMIT 1 FOR UPDATE')->fetch();

            $currentBalance = self::getCurrentCashBalanceCents($pdo);
            $newBalance = $direction === 'in'
                ? $currentBalance + $amountCents
                : $currentBalance - $amountCents;

            if (!$allowNegativeBalance && $direction === 'out' && $newBalance < 0) {
                throw new RuntimeException(
                    sprintf(
                        'Saldo em caixa insuficiente para esta saída. Disponível: %s | Solicitado: %s. Registre um aporte de capital antes de continuar.',
                        money_from_cents($currentBalance),
                        money_from_cents($amountCents)
                    )
                );
            }

            $txCode = 'MOV-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $pdo->prepare(
                'INSERT INTO financial_transactions (
                    tx_code, category, direction, amount_cents, balance_after_cents,
                    loan_id, installment_id, payment_id, expense_id, renegotiation_id, related_transaction_id,
                    origin_label, destination_label, description, justification, occurred_at, created_by
                ) VALUES (
                    :tx_code, :category, :direction, :amount_cents, :balance_after,
                    :loan_id, :installment_id, :payment_id, :expense_id, :renegotiation_id, :related_id,
                    :origin, :destination, :description, :justification, :occurred_at, :created_by
                )'
            );

            $stmt->execute([
                'tx_code'          => $txCode,
                'category'         => $category,
                'direction'        => $direction,
                'amount_cents'     => $amountCents,
                'balance_after'    => $newBalance,
                'loan_id'          => $loanId,
                'installment_id'   => $installmentId,
                'payment_id'       => $paymentId,
                'expense_id'       => $expenseId,
                'renegotiation_id' => $renegotiationId,
                'related_id'       => $relatedTransactionId,
                'origin'           => mb_substr($originLabel, 0, 150, 'UTF-8'),
                'destination'      => mb_substr($destinationLabel, 0, 150, 'UTF-8'),
                'description'      => mb_substr($description, 0, 255, 'UTF-8'),
                'justification'    => $justification,
                'occurred_at'      => $occurredAt ?? date('Y-m-d H:i:s'),
                'created_by'       => $userId ?? current_user_id(),
            ]);

            return (int) $pdo->lastInsertId();
        });
    }

    /**
     * Realiza estorno contábil gerando lançamento inverso vinculado ao original.
     */
    public static function reverseTransaction(int $transactionId, string $justification, ?int $userId = null): int
    {
        $justification = trim($justification);
        if (mb_strlen($justification, 'UTF-8') < 5) {
            throw new InvalidArgumentException('Informe uma justificativa clara (mínimo 5 caracteres) para realizar o estorno.');
        }

        return Database::transaction(static function (PDO $pdo) use ($transactionId, $justification, $userId): int {
            $stmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $transactionId]);
            $tx = $stmt->fetch();

            if (!$tx) {
                throw new InvalidArgumentException('Movimentação não encontrada.');
            }
            if ($tx['category'] === 'reversal') {
                throw new InvalidArgumentException('Não é permitido estornar um registro que já é um estorno.');
            }

            $chk = $pdo->prepare("SELECT COUNT(*) FROM financial_transactions WHERE related_transaction_id = :id AND category = 'reversal'");
            $chk->execute(['id' => $transactionId]);
            if ((int) $chk->fetchColumn() > 0) {
                throw new InvalidArgumentException('Esta movimentação já foi estornada anteriormente.');
            }

            $reverseDirection = $tx['direction'] === 'in' ? 'out' : 'in';

            $revId = self::record(
                category: 'reversal',
                direction: $reverseDirection,
                amountCents: (int) $tx['amount_cents'],
                originLabel: (string) $tx['destination_label'],
                destinationLabel: (string) $tx['origin_label'],
                description: 'Estorno de ' . $tx['tx_code'] . ': ' . $tx['description'],
                justification: $justification,
                loanId: $tx['loan_id'] !== null ? (int) $tx['loan_id'] : null,
                installmentId: $tx['installment_id'] !== null ? (int) $tx['installment_id'] : null,
                paymentId: $tx['payment_id'] !== null ? (int) $tx['payment_id'] : null,
                expenseId: $tx['expense_id'] !== null ? (int) $tx['expense_id'] : null,
                renegotiationId: $tx['renegotiation_id'] !== null ? (int) $tx['renegotiation_id'] : null,
                relatedTransactionId: (int) $tx['id'],
                userId: $userId,
                allowNegativeBalance: true
            );

            AuditService::log(
                'ledger_reversal',
                'financial_transaction',
                $transactionId,
                "Estorno da movimentação {$tx['tx_code']}",
                ['original_tx' => $tx],
                ['reversal_tx_id' => $revId, 'justification' => $justification],
                $userId
            );

            return $revId;
        });
    }

    /**
     * Resumo contábil separado rigorosamente entre Principal, Juros, Encargos e Despesas.
     *
     * @return array<string, int>
     */
    public static function getAccountingSummary(?string $startDate = null, ?string $endDate = null): array
    {
        $pdo = Database::getConnection();
        $where = '1=1';
        $params = [];

        if ($startDate !== null && $startDate !== '') {
            $where .= ' AND DATE(ft.occurred_at) >= :start_date';
            $params['start_date'] = $startDate;
        }
        if ($endDate !== null && $endDate !== '') {
            $where .= ' AND DATE(ft.occurred_at) <= :end_date';
            $params['end_date'] = $endDate;
        }

        // Soma direta por categoria + dedução de estornos vinculados à categoria original
        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE 0 END), 0) AS total_in_cents,
                COALESCE(SUM(CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE 0 END), 0) AS total_out_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) IN ('initial_capital', 'capital_injection')
                    THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS capital_contributed_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'capital_withdrawal'
                    THEN (CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS capital_withdrawn_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'loan_disbursement'
                    THEN (CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS disbursed_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'principal_receipt'
                    THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS principal_recovered_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'interest_receipt'
                    THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS interest_received_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'fine_receipt'
                    THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS fines_received_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'mora_receipt'
                    THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS mora_received_cents,
                COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'operational_expense'
                    THEN (CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS expenses_cents
            FROM financial_transactions ft
            LEFT JOIN financial_transactions orig ON orig.id = ft.related_transaction_id
            WHERE {$where}
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch() ?: [];

        $interest = (int) ($row['interest_received_cents'] ?? 0);
        $fines = (int) ($row['fines_received_cents'] ?? 0);
        $mora = (int) ($row['mora_received_cents'] ?? 0);
        $expenses = (int) ($row['expenses_cents'] ?? 0);
        $charges = $fines + $mora;
        $realizedProfit = $interest + $charges - $expenses;

        return [
            'cash_balance_cents'        => self::getCurrentCashBalanceCents($pdo),
            'total_in_cents'            => (int) ($row['total_in_cents'] ?? 0),
            'total_out_cents'           => (int) ($row['total_out_cents'] ?? 0),
            'capital_contributed_cents' => (int) ($row['capital_contributed_cents'] ?? 0),
            'capital_withdrawn_cents'   => (int) ($row['capital_withdrawn_cents'] ?? 0),
            'disbursed_cents'           => (int) ($row['disbursed_cents'] ?? 0),
            'principal_recovered_cents' => (int) ($row['principal_recovered_cents'] ?? 0),
            'interest_received_cents'   => $interest,
            'fines_received_cents'      => $fines,
            'mora_received_cents'       => $mora,
            'charges_received_cents'    => $charges,
            'expenses_cents'            => $expenses,
            'realized_result_cents'     => $realizedProfit,
        ];
    }
}
