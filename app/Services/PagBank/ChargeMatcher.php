<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use App\Helpers\Database;
use App\Services\FinancialCalculatorService;

/** Localiza a cobrança pelo código CRX, com cliente, empréstimo, parcela e saldo na data do pagamento. */
final class ChargeMatcher
{
    /**
     * Procura pelo código CRX do produto e, na falta dele, pelo identificador PagBank já associado à cobrança.
     * Nome do pagador e valor nunca são usados para localizar.
     *
     * @return array<string, mixed>|null
     */
    public static function find(?string $crxCode, ?string $identifier, string $paymentDate, bool $lock = false): ?array
    {
        if ($crxCode === null && $identifier === null) {
            return null;
        }
        [$column, $value, $matchedBy] = $crxCode !== null ? ['charge_code', $crxCode, 'crx'] : ['pagbank_identifier', $identifier, 'identifier'];
        $pdo = Database::getConnection();
        if ($lock) {
            $pdo->prepare("SELECT id FROM charges WHERE {$column} = :v FOR UPDATE")->execute(['v' => $value]);
        }
        $stmt = $pdo->prepare(
            "SELECT ch.id AS charge_id, ch.charge_code, ch.expected_amount_cents, ch.payment_link, ch.status,
                    i.*, i.id AS installment_id, i.status AS installment_status, ch.status AS charge_status,
                    l.loan_code, l.installments_count, l.late_fee_rate, l.daily_late_interest_rate, l.status AS loan_status,
                    c.id AS client_id, c.full_name AS client_name
             FROM charges ch
             INNER JOIN loan_installments i ON i.id = ch.installment_id
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE ch.{$column} = :v"
        );
        $stmt->execute(['v' => $value]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $installment = $row;
        $installment['id'] = $row['installment_id'];
        $installment['status'] = $row['installment_status'];
        $due = FinancialCalculatorService::calculateInstallmentCharges($installment, $row, substr($paymentDate, 0, 10));
        $row['due_on_payment_cents'] = (int) $due['total_updated_due_cents'];
        $row['status'] = $row['charge_status'];
        $row['matched_by'] = $matchedBy;
        return $row;
    }

    /**
     * A transação já virou pagamento, ou já chegou em outra notificação anterior?
     */
    public static function transactionUsed(?string $externalId, ?string $identifier, int $notificationId): bool
    {
        $externalId = (string) $externalId;
        $identifier = (string) $identifier;
        if ($externalId === '' && $identifier === '') {
            return false;
        }
        $stmt = Database::getConnection()->prepare(
            "SELECT (SELECT COUNT(*) FROM email_notifications
                     WHERE ((:e1 <> '' AND external_id = :e2) OR (:i1 <> '' AND pagbank_identifier = :i2))
                       AND id <> :n1 AND (status = 'CONCILIADO' OR (id < :n2 AND status NOT IN ('IGNORADO', 'ERRO'))))
                  + (SELECT COUNT(*) FROM payments
                     WHERE status = 'confirmed' AND ((:e3 <> '' AND reference_code = :e4) OR (:i3 <> '' AND reference_code = :i4)))"
        );
        $stmt->execute([
            'e1' => $externalId, 'e2' => $externalId, 'e3' => $externalId, 'e4' => $externalId,
            'i1' => $identifier, 'i2' => $identifier, 'i3' => $identifier, 'i4' => $identifier,
            'n1' => $notificationId, 'n2' => $notificationId,
        ]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
