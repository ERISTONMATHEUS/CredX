<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Models\UserModel;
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

        // Confere no banco a cada acesso: desativação e troca de perfil valem na hora
        $fresh = UserModel::find((int) current_user_id());
        if (!$fresh || $fresh['status'] !== 'active') {
            AuthService::logout('Conta desativada.');
            AuthService::startSession();
            flash('danger', 'Sua conta foi desativada. Fale com o administrador.');
            redirect('/login');
        }
        if (!hash_equals((string) $fresh['password_mark'], (string) ($_SESSION['password_mark'] ?? ''))) {
            AuthService::logout('Sessão encerrada: senha alterada.');
            AuthService::startSession();
            flash('warning', 'Sua senha foi alterada. Entre novamente.');
            redirect('/login');
        }
        $_SESSION['auth_user']['role'] = (string) $fresh['role'];
        $_SESSION['auth_user']['name'] = (string) $fresh['name'];

        // Atualiza última atividade e verifica expiração por inatividade
        $lifetime = (int) security_config('session_lifetime', 7200);
        $lastActivity = (int) ($_SESSION['last_activity'] ?? time());
        if ((time() - $lastActivity) > $lifetime) {
            AuthService::logout('Sessão expirada por inatividade.');
            flash('warning', 'Sua sessão expirou por inatividade. Entre novamente.');
            redirect('/login');
        }
        // Buscas automáticas da página não contam como atividade: a sessão parada continua expirando
        if (empty($_SERVER['HTTP_X_CREDX_BACKGROUND'])) {
            $_SESSION['last_activity'] = time();
        }
    }

    /** Visualizador apenas consulta: nenhuma gravação é permitida. */
    public static function requireWriter(): void
    {
        if ((current_user()['role'] ?? '') !== 'viewer') {
            return;
        }
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            json_response(['error' => 'Seu perfil permite apenas consulta.'], 403);
        }
        flash('danger', 'Seu perfil permite apenas consulta.');
        redirect('/dashboard');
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
