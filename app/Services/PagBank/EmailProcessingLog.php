<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use App\Helpers\Database;

/** Registro técnico do leitor. Nunca recebe corpo de e-mail, assinatura ou segredo. */
final class EmailProcessingLog
{
    public static function write(string $level, string $event, string $details = '', ?int $notificationId = null): void
    {
        Database::getConnection()->prepare(
            'INSERT INTO email_processing_logs (notification_id, level, event, details) VALUES (:n, :l, :e, :d)'
        )->execute(['n' => $notificationId, 'l' => $level, 'e' => $event, 'd' => mb_substr($details, 0, 500, 'UTF-8')]);
    }

    /** Evita que tentativas inválidas em massa encham o banco. */
    public static function writeLimited(string $event, string $details, int $perHour = 20): void
    {
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM email_processing_logs WHERE event = :e AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $stmt->execute(['e' => $event]);
        if ((int) $stmt->fetchColumn() < $perHour) {
            self::write('warning', $event, $details);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public static function forNotification(int $id): array
    {
        $stmt = Database::getConnection()->prepare('SELECT * FROM email_processing_logs WHERE notification_id = :id ORDER BY id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetchAll();
    }
}
