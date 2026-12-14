<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;

/**
 * Serviço de Auditoria Imutável (registra alterações de dados, segurança e operações financeiras).
 */
final class AuditService
{
    public static function log(
        string $action,
        string $entityType,
        string|int|null $entityId,
        string $summary,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null
    ): void {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, summary, old_values_json, new_values_json, ip_address, user_agent)
                 VALUES (:user_id, :action, :entity_type, :entity_id, :summary, :old_values, :new_values, :ip, :ua)'
            );
            $stmt->execute([
                'user_id'     => $userId ?? current_user_id(),
                'action'      => substr($action, 0, 80),
                'entity_type' => substr($entityType, 0, 80),
                'entity_id'   => $entityId !== null ? (string) $entityId : null,
                'summary'     => mb_substr($summary, 0, 255, 'UTF-8'),
                'old_values'  => $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'new_values'  => $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'ip'          => client_ip(),
                'ua'          => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]);
        } catch (\Throwable $e) {
            app_log('error', 'Falha ao gravar audit_logs: ' . $e->getMessage());
        }
    }
}
