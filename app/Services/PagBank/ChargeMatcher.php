<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use App\Helpers\Database;
use App\Services\FinancialCalculatorService;

/** Localiza a cobrança pelo código CRX, com cliente, empréstimo, parcela e saldo na data do pagamento. */
final class ChargeMatcher
{
    /**
     * Procura pela associação manual e, na falta dela, pelo número do contrato informado no produto.
     * Havendo mais de uma parcela com cobrança em aberto no contrato, não escolhe: devolve null para análise manual.
     * Nome do pagador e valor nunca são usados para localizar.
     *
     * @return array<string, mixed>|null
     */
    public static function find(?string $crxCode, ?string $identifier, string $paymentDate, bool $lock = false, ?int $chargeId = null): ?array
    {
        $pdo = Database::getConnection();
        $matchedBy = 'crx';
        if ($chargeId === null && $identifier !== null) {
            $stmt = $pdo->prepare('SELECT id FROM charges WHERE pagbank_identifier = :i AND (:c1 IS NULL OR charge_code = :c2)' . ($lock ? ' FOR UPDATE' : ''));
            $stmt->execute(['i' => $identifier, 'c1' => $crxCode, 'c2' => $crxCode]);
            if ($found = $stmt->fetchColumn()) {
                $chargeId = (int) $found;
                $matchedBy = 'identifier';
            }
        }
        if ($chargeId === null && $crxCode !== null) {
            $stmt = $pdo->prepare("SELECT id, status, pagbank_identifier FROM charges WHERE charge_code = :c ORDER BY (status = 'pending') DESC, id DESC" . ($lock ? ' FOR UPDATE' : ''));
            $stmt->execute(['c' => $crxCode]);
            $all = $stmt->fetchAll();
            $open = array_values(array_filter($all, static fn (array $c): bool => $c['status'] === 'pending' && $c['pagbank_identifier'] === null));
            if (count($open) > 1) {
                return null;
            }
            $chargeId = isset($open[0]) ? (int) $open[0]['id'] : (isset($all[0]) ? (int) $all[0]['id'] : null);
        }
        if ($chargeId === null) {
            return null;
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
             WHERE ch.id = :v"
        );
        $stmt->execute(['v' => $chargeId]);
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
     * Cobranças em aberto para a escolha manual: as do contrato informado ou, sem número, todas.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function openCharges(?string $crxCode): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT ch.id, ch.charge_code, ch.expected_amount_cents, i.installment_number, i.due_date, l.installments_count, c.full_name AS client_name
             FROM charges ch
             INNER JOIN loan_installments i ON i.id = ch.installment_id
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE ch.status = 'pending' AND ch.pagbank_identifier IS NULL AND (:c1 IS NULL OR ch.charge_code = :c2)
             ORDER BY c.full_name, ch.charge_code, i.installment_number LIMIT 300"
        );
        $stmt->execute(['c1' => $crxCode, 'c2' => $crxCode]);
        return $stmt->fetchAll();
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
