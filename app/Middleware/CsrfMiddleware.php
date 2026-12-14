<?php
declare(strict_types=1);

namespace App\Middleware;

final class CsrfMiddleware
{
    public static function verify(): void
    {
        $token = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!verify_csrf(is_string($token) ? $token : null)) {
            $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
            if (str_contains($accept, 'application/json') || str_starts_with((string) ($_SERVER['REQUEST_URI'] ?? ''), '/api/')) {
                json_response(['error' => 'Token de segurança CSRF inválido ou expirado. Recarregue a página.'], 419);
            }
            flash('danger', 'Sua sessão de formulário expirou. Tente novamente.');
            redirect('/login');
        }
    }
}
