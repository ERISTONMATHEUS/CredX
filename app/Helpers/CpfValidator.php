<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Validação matemática oficial de CPF brasileiro (Dígitos Verificadores Módulo 11).
 */
final class CpfValidator
{
    public static function sanitize(?string $cpf): string
    {
        return preg_replace('/\D+/', '', (string) $cpf) ?? '';
    }

    public static function isValid(?string $cpf): bool
    {
        $digits = self::sanitize($cpf);

        if (strlen($digits) !== 11) {
            return false;
        }

        // Rejeita sequências repetidas conhecidas como inválidas
        if (preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            return false;
        }

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($c = 0; $c < $t; $c++) {
                $sum += (int) $digits[$c] * (($t + 1) - $c);
            }
            $remainder = ((10 * $sum) % 11) % 10;
            if ((int) $digits[$t] !== $remainder) {
                return false;
            }
        }

        return true;
    }

    public static function format(?string $cpf): string
    {
        $d = self::sanitize($cpf);
        if (strlen($d) !== 11) {
            return (string) $cpf;
        }
        return substr($d, 0, 3) . '.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-' . substr($d, 9, 2);
    }
}
