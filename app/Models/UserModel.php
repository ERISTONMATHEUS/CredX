<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;

final class UserModel
{
    public static function all(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query(
            'SELECT id, name, email, role, status, failed_login_attempts, locked_until, last_login_at, last_login_ip, created_at
             FROM users ORDER BY id ASC'
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, name, email, role, status, last_login_at, created_at, SHA2(password_hash, 256) AS password_mark FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => mb_strtolower(trim($email), 'UTF-8')]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(string $name, string $email, string $password, string $role = 'admin'): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :hash, :role, "active")'
        );
        $stmt->execute([
            'name'  => trim($name),
            'email' => mb_strtolower(trim($email), 'UTF-8'),
            'hash'  => password_hash($password, PASSWORD_DEFAULT),
            'role'  => $role,
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function updateStatusAndRole(int $id, string $name, string $role, string $status): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET name = :name, role = :role, status = :status WHERE id = :id');
        $stmt->execute([
            'name'   => trim($name),
            'role'   => $role,
            'status' => $status,
            'id'     => $id,
        ]);
    }

    public static function updatePassword(int $id, string $newPassword): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET password_hash = :hash, failed_login_attempts = 0, locked_until = NULL WHERE id = :id');
        $stmt->execute([
            'hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id'   => $id,
        ]);
    }
}
