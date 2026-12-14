<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Services\AuthService;

final class AuthMiddleware
{
    public static function requireAuth(): void
    {
        if (!AuthService::check()) {
            $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
            if (str_contains($accept, 'application/json')) {
                json_response(['error' => 'Não autenticado.'], 401);
            }
            flash('warning', 'Faça login para acessar o CredX.');
            redirect('/login');
        }

        // Atualiza última atividade e verifica expiração por inatividade
        $lifetime = (int) security_config('session_lifetime', 7200);
        $lastActivity = (int) ($_SESSION['last_activity'] ?? time());
        if ((time() - $lastActivity) > $lifetime) {
            AuthService::logout('Sessão expirada por inatividade.');
            flash('warning', 'Sua sessão expirou por inatividade. Entre novamente.');
            redirect('/login');
        }
        $_SESSION['last_activity'] = time();
    }

    public static function requireGuest(): void
    {
        if (AuthService::check()) {
            redirect('/dashboard');
        }
    }

    /**
     * @param array<int, string> $allowedRoles
     */
    public static function requireRole(array $allowedRoles): void
    {
        self::requireAuth();
        $user = current_user();
        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, $allowedRoles, true)) {
            http_response_code(403);
            flash('danger', 'Você não tem permissão para executar esta operação.');
            redirect('/dashboard');
        }
    }
}
