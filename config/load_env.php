<?php
declare(strict_types=1);

/**
 * Lê as credenciais. Preferência: credx-env.php UM NÍVEL ACIMA da pasta do sistema, fora da área
 * publicada na internet. Alternativa: config/env.php, protegido por .htaccess.
 */
if (!function_exists('credx_env_file')) {
    function credx_env_file(): ?string
    {
        foreach ([dirname(__DIR__, 2) . '/credx-env.php', __DIR__ . '/env.php'] as $file) {
            if (@is_file($file)) {
                return $file;
            }
        }
        return null;
    }

    function credx_env(): array
    {
        $file = credx_env_file();
        $env = $file !== null ? require $file : [];
        return is_array($env) ? $env : [];
    }
}
