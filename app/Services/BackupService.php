<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;
use PDO;
use RuntimeException;

/**
 * Backup completo do banco em SQL compactado (.sql.gz), sem depender do mysqldump.
 */
final class BackupService
{
    private const KEEP = 30;

    /** Gera o backup, remove os mais antigos e devolve o caminho do arquivo. */
    public static function create(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/backups';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar a pasta de backups.');
        }

        $final = $dir . '/credx-' . date('Y-m-d_His') . '-' . bin2hex(random_bytes(4)) . '.sql.gz';
        $temp = $final . '.tmp';
        $gz = gzopen($temp, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Não foi possível gravar o backup.');
        }
        $write = static function (string $text) use ($gz): void {
            if (gzwrite($gz, $text) !== strlen($text)) {
                throw new RuntimeException('Falha ao gravar o backup (disco cheio?).');
            }
        };

        $pdo = Database::getConnection();
        try {
            // Fotografia consistente: lançamentos feitos durante o backup não o deixam pela metade.
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->beginTransaction();
            $write("-- Backup CredX " . date('Y-m-d H:i:s') . "\nSET NAMES utf8mb4;\nSET time_zone = '-03:00';\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

            foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $name = '`' . str_replace('`', '``', (string) $table) . '`';
                $create = $pdo->query("SHOW CREATE TABLE {$name}")->fetch(PDO::FETCH_NUM);
                $write("DROP TABLE IF EXISTS {$name};\n{$create[1]};\n");

                $rows = $pdo->query("SELECT * FROM {$name}");
                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $values = array_map(
                        static fn (mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v),
                        array_values($row)
                    );
                    $write("INSERT INTO {$name} VALUES (" . implode(',', $values) . ");\n");
                }
                $write("\n");
            }
            $write("SET FOREIGN_KEY_CHECKS = 1;\n-- Fim do backup\n");
            $pdo->commit();
            if (!gzclose($gz) || !rename($temp, $final)) {
                throw new RuntimeException('Falha ao concluir o backup.');
            }
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            @unlink($temp);
            throw $e;
        }

        $files = glob($dir . '/credx-*.sql.gz') ?: [];
        rsort($files);
        foreach (array_slice($files, self::KEEP) as $old) {
            @unlink($old);
        }
        return $final;
    }
}
