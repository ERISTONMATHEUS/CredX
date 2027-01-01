<?php
declare(strict_types=1);

namespace App\Middleware;

final class SecurityHeadersMiddleware
{
    public static function apply(): void
    {
        if (headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' && app_config('env') !== 'local') {
            header('Strict-Transport-Security: max-age=15552000');
        }
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
        header(
            "Content-Security-Policy: default-src 'self'; " .
            "script-src 'self' 'unsafe-inline'; " .
            "style-src 'self' 'unsafe-inline'; " .
            "font-src 'self' data:; " .
            "img-src 'self' data: blob:; " .
            "connect-src 'self' https://script.google.com https://script.googleusercontent.com; " .
            "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self';"
        );
    }
}
