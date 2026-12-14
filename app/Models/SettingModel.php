<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;

final class SettingModel
{
    public static function all(): array
    {
        $pdo = Database::getConnection();
        $rows = $pdo->query('SELECT setting_key, setting_value, setting_group, description FROM settings ORDER BY setting_group, setting_key')->fetchAll();
        $map = [];
        foreach ($rows as $row) {
            $map[$row['setting_key']] = $row['setting_value'];
        }
        return $map;
    }

    public static function allDetailed(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT * FROM settings ORDER BY setting_group, setting_key')->fetchAll();
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $val = $stmt->fetchColumn();
        return $val !== false ? $val : $default;
    }

    public static function set(string $key, ?string $value, ?int $userId = null): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value, updated_by)
             VALUES (:k, :v, :u)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        $stmt->execute([
            'k' => $key,
            'v' => $value,
            'u' => $userId ?? current_user_id(),
        ]);
    }
}
