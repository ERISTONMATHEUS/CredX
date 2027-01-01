<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use App\Helpers\Database;
use App\Services\AuditService;
use App\Services\PaymentService;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Conciliação assistida: só grava com a confirmação de um administrador, usando o PaymentService existente.
 * A futura confirmação automática deve chamar confirm() apenas quando validation.auto_eligible for verdadeiro.
 */
final class PaymentReconciliationService
{
    /** @return array{notification: array<string, mixed>, extracted: array<string, mixed>, charge: array<string, mixed>|null, validation: array<string, mixed>, closed: bool}|null */
    public static function review(int $id, bool $lock = false): ?array
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT n.*, u.name AS reviewer_name, p.payment_code, p.status AS payment_status
             FROM email_notifications n
             LEFT JOIN users u ON u.id = n.reviewed_by
             LEFT JOIN payments p ON p.id = n.payment_id
             WHERE n.id = :id'
        );
        if ($lock) {
            Database::getConnection()->prepare('SELECT id FROM email_notifications WHERE id = :id FOR UPDATE')->execute(['id' => $id]);
        }
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $parsed = json_decode((string) $row['extracted_json'], true) ?: [];
        $closed = $row['status'] === 'CONCILIADO' || $row['reviewed_at'] !== null;
        $stored = json_decode((string) $row['validation_json'], true) ?: [];
        // A situação da cobrança pode ter mudado desde a leitura: avalia de novo agora
        $now = isset($parsed['payment_status']) ? PagBankEmailReader::evaluate($parsed, $row, $lock) : ['charge' => null, 'validation' => $stored];
        return [
            'notification' => $row,
            'extracted'    => $parsed,
            'charge'       => $now['charge'],
            'validation'   => ($closed ? $stored : $now['validation']) + ['checks' => [], 'can_confirm' => false, 'needs_acknowledgement' => false],
            'closed'       => $closed,
        ];
    }

    public static function confirm(int $id, int $userId, bool $acknowledged, string $note): int
    {
        try {
            return Database::transaction(static function (PDO $pdo) use ($id, $userId, $acknowledged, $note): int {
                $review = self::review($id, true);
                if (!$review) {
                    throw new RuntimeException('Mensagem não encontrada.');
                }
                $row = $review['notification'];
                $validation = $review['validation'];
                if ($review['closed']) {
                    throw new RuntimeException('Esta notificação já foi concluída.');
                }
                if (!$validation['can_confirm']) {
                    throw new RuntimeException('A mensagem não atende aos critérios obrigatórios para confirmação.');
                }
                if ($validation['needs_acknowledgement'] && (!$acknowledged || mb_strlen($note, 'UTF-8') < 5)) {
                    throw new RuntimeException('Há divergência. Marque a ciência e escreva uma justificativa.');
                }

                $extracted = $review['extracted'];
                $charge = $review['charge'];
                $paymentId = PaymentService::registerInstallmentPayment(
                    (int) $charge['installment_id'],
                    (int) $extracted['amount_cents'],
                    'pix',
                    (string) $row['received_at'],
                    (string) $extracted['external_id'],
                    trim("PagBank {$charge['charge_code']} (e-mail #{$id}). {$note}"),
                    $userId
                );

                // Condição no próprio UPDATE: duas confirmações simultâneas da mesma cobrança não passam
                $settle = $pdo->prepare("UPDATE charges SET status = 'paid', payment_id = :pid WHERE id = :id AND status = 'pending'");
                $settle->execute(['pid' => $paymentId, 'id' => $charge['charge_id']]);
                if ($settle->rowCount() !== 1) {
                    throw new RuntimeException('Esta cobrança acabou de ser paga ou cancelada.');
                }
                $pdo->prepare(
                    "UPDATE email_notifications SET status = 'CONCILIADO', status_reason = 'Confirmado pelo administrador', charge_id = :cid,
                            confirmed_external_id = :eid, confirmed_identifier = :pbi, payment_id = :pid,
                            validation_json = :val, reviewed_by = :uid, reviewed_at = NOW(), review_note = :note WHERE id = :id"
                )->execute([
                    'cid'  => $charge['charge_id'],
                    'eid'  => $extracted['external_id'],
                    'pbi'  => $extracted['pagbank_identifier'],
                    'pid'  => $paymentId,
                    'val'  => json_encode($validation, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'uid'  => $userId,
                    'note' => $note !== '' ? mb_substr($note, 0, 500, 'UTF-8') : null,
                    'id'   => $id,
                ]);
                EmailProcessingLog::write('info', 'CONCILIADO', "Pagamento #{$paymentId} registrado", $id);
                AuditService::log('pagbank_payment_confirmed', 'payment', $paymentId,
                    "Conciliação PagBank {$charge['charge_code']} confirmada pelo e-mail #{$id}", null,
                    ['notification_id' => $id, 'external_id' => $extracted['external_id'] ?? null, 'amount_cents' => $extracted['amount_cents'], 'fee_cents' => $extracted['fee_cents'], 'net_cents' => $extracted['net_cents'], 'divergence' => $validation['needs_acknowledgement']],
                    $userId);
                return $paymentId;
            });
        } catch (PDOException $e) {
            if (PagBankEmailReader::isDuplicateKey($e)) {
                throw new RuntimeException('Esta transação já foi utilizada em outro pagamento.');
            }
            throw $e;
        }
    }

    /** Análise manual: associa o identificador PagBank da notificação a uma cobrança em aberto e avalia de novo. */
    public static function associate(int $id, int $chargeId, int $userId): string
    {
        try {
            return Database::transaction(static function (PDO $pdo) use ($id, $chargeId, $userId): string {
                $review = self::review($id, true);
                if (!$review || $review['closed'] || $review['notification']['status'] !== 'AGUARDANDO_IDENTIFICACAO') {
                    throw new RuntimeException('Esta notificação não está aguardando identificação.');
                }
                // Se o e-mail traz o número do contrato, só valem as cobranças desse contrato
                $options = array_column(ChargeMatcher::openCharges($review['extracted']['crx_code'] ?? null), null, 'id');
                if (!isset($options[$chargeId])) {
                    throw new RuntimeException('Escolha uma cobrança em aberto da lista.');
                }
                $code = $options[$chargeId]['charge_code'] . ', parcela ' . $options[$chargeId]['installment_number'];
                $stmt = $pdo->prepare("UPDATE charges SET pagbank_identifier = :i WHERE id = :c AND status = 'pending' AND pagbank_identifier IS NULL");
                $stmt->execute(['i' => $review['extracted']['pagbank_identifier'], 'c' => $chargeId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('Esta cobrança acabou de ser paga, cancelada ou associada.');
                }
                AuditService::log('pagbank_charge_associated', 'charge', $chargeId, "Notificação #{$id} associada manualmente a {$code}", null, ['notification_id' => $id], $userId);
                return PagBankEmailReader::reassess($id);
            });
        } catch (PDOException $e) {
            if (PagBankEmailReader::isDuplicateKey($e)) {
                throw new RuntimeException('Este identificador já está associado a outra cobrança.');
            }
            throw $e;
        }
    }

    public static function reject(int $id, int $userId, string $note): void
    {
        if (mb_strlen($note, 'UTF-8') < 5) {
            throw new RuntimeException('Informe o motivo da rejeição (mínimo 5 caracteres).');
        }
        $stmt = Database::getConnection()->prepare(
            "UPDATE email_notifications SET status = 'IGNORADO', status_reason = 'Rejeitado pelo administrador', reviewed_by = :uid, reviewed_at = NOW(), review_note = :note
             WHERE id = :id AND status <> 'CONCILIADO' AND reviewed_at IS NULL"
        );
        $stmt->execute(['uid' => $userId, 'note' => mb_substr($note, 0, 500, 'UTF-8'), 'id' => $id]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('Esta notificação já foi concluída ou não existe.');
        }
        EmailProcessingLog::write('info', 'IGNORADO', 'Rejeitado: ' . $note, $id);
        AuditService::log('pagbank_email_rejected', 'email_notification', $id, "Notificação PagBank #{$id} rejeitada", null, ['reason' => $note], $userId);
    }
}
