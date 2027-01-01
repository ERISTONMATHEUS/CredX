<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;

/**
 * Serviço de Autenticação, Controle de Sessão e Proteção contra Força Bruta.
 */
final class AuthService
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name((string) security_config('session_name', 'CREDX_SESSID'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => base_path() !== '' ? base_path() . '/' : '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }

    public static function check(): bool
    {
        return !empty($_SESSION['auth_user']['id']);
    }

    public static function hasAnyUser(): bool
    {
        $pdo = Database::getConnection();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        return $count > 0;
    }

    /**
     * @return array{success: bool, error?: string}
     */
    public static function attemptLogin(string $email, string $password): array
    {
        $email = mb_strtolower(trim($email), 'UTF-8');
        $ip = client_ip();
        $maxAttempts = (int) security_config('max_login_attempts', 5);
        $lockoutMinutes = (int) security_config('lockout_minutes', 15);
        $pdo = Database::getConnection();

        // Verifica bloqueio por IP nas tentativas recentes
        $ipStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND success = 0 AND attempted_at >= DATE_SUB(NOW(), INTERVAL :mins MINUTE)'
        );
        $ipStmt->bindValue(':ip', $ip);
        $ipStmt->bindValue(':mins', $lockoutMinutes, \PDO::PARAM_INT);
        $ipStmt->execute();
        if ((int) $ipStmt->fetchColumn() >= ($maxAttempts * 2)) {
            app_log('warning', 'Bloqueio temporário de login por excesso de tentativas do IP', ['ip' => $ip]);
            return ['success' => false, 'error' => "Muitas tentativas falhas deste IP. Aguarde {$lockoutMinutes} minutos."];
        }

        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if ($user && !empty($user['locked_until']) && strtotime((string) $user['locked_until']) > time()) {
            return ['success' => false, 'error' => 'Conta temporariamente bloqueada por excesso de tentativas. Tente novamente mais tarde.'];
        }

        if (!$user || $user['status'] !== 'active' || !password_verify($password, (string) $user['password_hash'])) {
            self::recordAttempt($email, $ip, false);

            if ($user) {
                $attempts = (int) $user['failed_login_attempts'] + 1;
                $lockedUntil = $attempts >= $maxAttempts
                    ? date('Y-m-d H:i:s', time() + ($lockoutMinutes * 60))
                    : null;

                $upd = $pdo->prepare('UPDATE users SET failed_login_attempts = :att, locked_until = :lock WHERE id = :id');
                $upd->execute([
                    'att'  => $attempts,
                    'lock' => $lockedUntil,
                    'id'   => $user['id'],
                ]);
            }

            AuditService::log('login_failed', 'user', $user['id'] ?? null, "Tentativa de login falha para {$email}", null, ['ip' => $ip], $user['id'] ?? null);
            return ['success' => false, 'error' => 'E-mail ou senha inválidos.'];
        }

        // Rehash transparente caso algoritmo padrão evolua
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')->execute([
                'hash' => $newHash,
                'id'   => $user['id'],
            ]);
        }

        // Reseta contagem de falhas e registra último acesso
        $pdo->prepare(
            'UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = NOW(), last_login_ip = :ip WHERE id = :id'
        )->execute([
            'ip' => $ip,
            'id' => $user['id'],
        ]);

        self::recordAttempt($email, $ip, true);

        // Regenera ID de sessão após autenticação bem-sucedida
        session_regenerate_id(true);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['last_activity'] = time();
        $_SESSION['password_mark'] = (string) (\App\Models\UserModel::find((int) $user['id'])['password_mark'] ?? '');
        $_SESSION['auth_user'] = [
            'id'    => (int) $user['id'],
            'name'  => (string) $user['name'],
            'email' => (string) $user['email'],
            'role'  => (string) $user['role'],
        ];

        AuditService::log('login_success', 'user', $user['id'], "Login realizado por {$user['email']}", null, ['ip' => $ip], (int) $user['id']);
        return ['success' => true];
    }

    public static function logout(string $reason = 'Logout manual'): void
    {
        $userId = current_user_id();
        if ($userId !== null) {
            AuditService::log('logout', 'user', $userId, $reason, null, null, $userId);
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    private static function recordAttempt(string $email, string $ip, bool $success): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (email, ip_address, user_agent, success) VALUES (:email, :ip, :ua, :success)'
        );
        $stmt->execute([
            'email'   => $email,
            'ip'      => $ip,
            'ua'      => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'success' => $success ? 1 : 0,
        ]);
    }
}
