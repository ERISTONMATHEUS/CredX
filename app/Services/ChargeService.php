<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Cobranças com identificador único CRX, usadas na descrição/referência do link de pagamento. */
final class ChargeService
{
    public static function create(int $installmentId, int $userId): int
    {
        return Database::transaction(static function (PDO $pdo) use ($installmentId, $userId): int {
            $stmt = $pdo->prepare(
                'SELECT i.*, l.status AS loan_status, l.late_fee_rate, l.daily_late_interest_rate
                 FROM loan_installments i INNER JOIN loans l ON l.id = i.loan_id WHERE i.id = :id FOR UPDATE'
            );
            $stmt->execute(['id' => $installmentId]);
            $inst = $stmt->fetch();
            if (!$inst || $inst['loan_status'] !== 'active' || in_array($inst['status'], ['paid', 'renegotiated', 'cancelled'], true)) {
                throw new RuntimeException('Só é possível cobrar parcelas em aberto de empréstimos ativos.');
            }
            $open = $pdo->prepare("SELECT charge_code FROM charges WHERE installment_id = :id AND status = 'pending' LIMIT 1");
            $open->execute(['id' => $installmentId]);
            if ($code = $open->fetchColumn()) {
                throw new RuntimeException("Esta parcela já tem a cobrança {$code} em aberto.");
            }
            $due = (int) FinancialCalculatorService::calculateInstallmentCharges($inst, $inst)['total_updated_due_cents'];
            $pdo->prepare('INSERT INTO charges (installment_id, expected_amount_cents, created_by) VALUES (:i, :a, :u)')
                ->execute(['i' => $installmentId, 'a' => $due, 'u' => $userId]);
            $id = (int) $pdo->lastInsertId();
            $code = sprintf('CRX-%06d', $id);
            $pdo->prepare('UPDATE charges SET charge_code = :c WHERE id = :id')->execute(['c' => $code, 'id' => $id]);
            AuditService::log('charge_created', 'charge', $id, "Cobrança {$code} de " . money_from_cents($due), null, ['installment_id' => $installmentId], $userId);
            return $id;
        });
    }

    public static function setLink(int $id, string $link): void
    {
        if ($link !== '' && (!filter_var($link, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($link), 'https://') || strlen($link) > 500)) {
            throw new InvalidArgumentException('Informe um link válido, começando com https://');
        }
        $stmt = Database::getConnection()->prepare("UPDATE charges SET payment_link = :l WHERE id = :id AND status = 'pending'");
        $stmt->execute(['l' => $link !== '' ? $link : null, 'id' => $id]);
        AuditService::log('charge_link_updated', 'charge', $id, 'Link de pagamento da cobrança atualizado');
    }

    public static function cancel(int $id): void
    {
        $stmt = Database::getConnection()->prepare("UPDATE charges SET status = 'cancelled' WHERE id = :id AND status = 'pending'");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Somente cobranças em aberto podem ser canceladas.');
        }
        AuditService::log('charge_cancelled', 'charge', $id, 'Cobrança cancelada');
    }

    /** @return array<int, array<string, mixed>> */
    public static function latest(string $search = '', int $limit = 100): array
    {
        $stmt = Database::getConnection()->prepare(
            "SELECT ch.*, i.installment_number, i.status AS installment_status, l.loan_code, l.installments_count, c.full_name AS client_name,
                    p.payment_code, p.status AS payment_status
             FROM charges ch
             INNER JOIN loan_installments i ON i.id = ch.installment_id
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             LEFT JOIN payments p ON p.id = ch.payment_id
             WHERE (:q1 = '' OR ch.charge_code LIKE :q2 OR c.full_name LIKE :q3 OR l.loan_code LIKE :q4)
             ORDER BY ch.id DESC LIMIT " . max(1, $limit)
        );
        $like = '%' . $search . '%';
        $stmt->execute(['q1' => $search, 'q2' => $like, 'q3' => $like, 'q4' => $like]);
        return $stmt->fetchAll();
    }
}
