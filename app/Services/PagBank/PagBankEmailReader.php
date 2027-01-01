<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use App\Helpers\Database;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

/** Recebe mensagens de qualquer origem, interpreta, valida e guarda para conferência. Nunca registra pagamento. */
final class PagBankEmailReader
{
    public const MAX_SKEW_SECONDS = 300;
    public const MAX_BODY_BYTES = 1500000;
    public const MAX_MESSAGES = 10;
    private const MAX_REQUESTS_PER_MINUTE = 20;
    private const MAX_ATTEMPTS = 5;

    /** @return array{enabled: bool, webhook_secret: string, mailbox: string, script_url: string, allowed_senders: array<int, string>, allowed_subjects: array<int, string>} */
    public static function config(): array
    {
        require_once dirname(__DIR__, 3) . '/config/load_env.php';
        $cfg = credx_env()['pagbank_email'] ?? [];
        return [
            'enabled'         => (bool) ($cfg['enabled'] ?? false),
            'webhook_secret'  => (string) ($cfg['webhook_secret'] ?? ''),
            'mailbox'         => strtolower(trim((string) ($cfg['mailbox'] ?? ''))),
            'script_url'      => (string) ($cfg['script_url'] ?? ''),
            'allowed_senders' => (array) ($cfg['allowed_senders'] ?? PaymentNotificationValidator::DEFAULT_SENDERS),
            'allowed_subjects' => (array) ($cfg['allowed_subjects'] ?? PaymentNotificationValidator::DEFAULT_SUBJECTS),
        ];
    }

    /** Segredo com pelo menos 32 caracteres; os textos de exemplo são curtos e não passam. */
    public static function isReady(): bool
    {
        $cfg = self::config();
        return $cfg['enabled'] && strlen($cfg['webhook_secret']) >= 32;
    }

    public static function signatureValid(string $timestamp, string $nonce, string $signature, string $rawBody): bool
    {
        if (!self::isReady() || !preg_match('/^\d{10}$/', $timestamp)
            || !preg_match('/^[a-f0-9\-]{36}$/', $nonce) || !preg_match('/^[a-f0-9]{64}$/', $signature)) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . "\n" . $nonce . "\n" . $rawBody, self::config()['webhook_secret']);
        return hash_equals($expected, $signature) && abs(time() - (int) $timestamp) <= self::MAX_SKEW_SECONDS;
    }

    /** Endereço assinado, válido por 5 minutos, para o navegador do administrador buscar e-mails no Apps Script. */
    public static function fetchUrl(array $acknowledgedIds = []): ?string
    {
        $url = self::config()['script_url'];
        if (!self::isReady() || !preg_match('#^https://script\.google\.com/macros/s/[\w\-]+/exec$#', $url)) {
            return null;
        }
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(16));
        $ack = implode(',', $acknowledgedIds);
        $sig = hash_hmac('sha256', "fetch\n{$ts}\n{$nonce}\n{$ack}", self::config()['webhook_secret']);
        return $url . '?' . http_build_query(['ts' => $ts, 'nonce' => $nonce, 'ack' => $ack, 'sig' => $sig]);
    }

    /**
     * Processa um lote cuja assinatura já foi conferida, venha do envio direto ou do navegador.
     *
     * @return array{0: int, 1: array<string, mixed>} código HTTP e resposta
     */
    public static function receiveBatch(string $raw, string $nonce): array
    {
        if (self::rateLimited()) {
            return [429, ['error' => 'Muitas requisições. Aguarde um minuto.']];
        }
        $data = json_decode($raw, true);
        $messages = is_array($data) ? ($data['messages'] ?? null) : null;
        if (!is_array($messages) || !array_is_list($messages) || count($messages) > self::MAX_MESSAGES) {
            return [422, ['error' => 'Formato inválido.']];
        }
        $mailbox = self::config()['mailbox'];
        if ($mailbox !== '' && strtolower((string) ($data['mailbox'] ?? '')) !== $mailbox) {
            EmailProcessingLog::writeLimited('wrong_mailbox', 'Requisição de uma caixa de e-mail não autorizada.');
            return [403, ['error' => 'A caixa de e-mail não é a configurada em mailbox.']];
        }
        if (!self::registerRequest($nonce, count($messages))) {
            return [409, ['error' => 'Requisição repetida.']];
        }

        $results = [];
        foreach ($messages as $message) {
            $id = is_array($message) && is_string($message['message_id'] ?? null) ? $message['message_id'] : '';
            try {
                // ok = análise concluída. Só então o Apps Script deixa de reenviar a mensagem.
                $results[] = ['message_id' => $id] + self::ingest((array) $message, 'apps_script');
            } catch (InvalidArgumentException $e) {
                // Erro definitivo na própria mensagem: reenviar não resolve
                EmailProcessingLog::write('error', 'invalid_message', $e->getMessage() . ' Mensagem ' . $id);
                $results[] = ['message_id' => $id, 'ok' => true, 'status' => 'INVALIDO'];
            } catch (\Throwable $e) {
                app_log('error', 'Leitor PagBank: ' . $e->getMessage(), ['message_id' => $id]);
                EmailProcessingLog::write('error', 'processing_failed', 'Falha ao processar a mensagem ' . $id . '. Detalhes no log do sistema.');
                $results[] = ['message_id' => $id, 'ok' => false, 'status' => 'ERRO'];
            }
        }
        return [200, ['ok' => true, 'results' => $results]];
    }

    /** Aceita cada requisição uma única vez. Devolve false se repetida. */
    public static function registerRequest(string $nonce, int $messages): bool
    {
        $pdo = Database::getConnection();
        $pdo->exec('DELETE FROM email_reader_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
        try {
            $pdo->prepare('INSERT INTO email_reader_requests (nonce, messages_count) VALUES (:n, :c)')
                ->execute(['n' => $nonce, 'c' => $messages]);
        } catch (PDOException $e) {
            if (self::isDuplicateKey($e)) {
                return false;
            }
            throw $e;
        }
        return true;
    }

    public static function rateLimited(): bool
    {
        $count = Database::getConnection()
            ->query('SELECT COUNT(*) FROM email_reader_requests WHERE created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)')
            ->fetchColumn();
        return (int) $count >= self::MAX_REQUESTS_PER_MINUTE;
    }

    /**
     * Guarda a mensagem como RECEBIDO e em seguida analisa. Se a análise falhar, fica em ERRO e é tentada de novo.
     *
     * @param array<string, mixed> $message formato descrito em EmailSourceInterface
     * @return array{ok: bool, status: string}
     */
    public static function ingest(array $message, string $source): array
    {
        foreach (['message_id', 'rfc_message_id', 'from', 'subject', 'received_at', 'auth_results', 'html', 'text'] as $key) {
            if (isset($message[$key]) && !is_string($message[$key])) {
                throw new InvalidArgumentException("Campo inválido: {$key}");
            }
        }
        $messageId = trim((string) ($message['message_id'] ?? ''));
        if (!preg_match('/^[\x21-\x7E]{6,190}$/', $messageId)) {
            throw new InvalidArgumentException('Identificador da mensagem ausente ou inválido.');
        }
        $rfcId = trim((string) ($message['rfc_message_id'] ?? ''));
        $rfcId = preg_match('/^[\x21-\x7E]{3,250}$/', $rfcId) ? $rfcId : null;
        if (empty($message['received_at'])) {
            throw new InvalidArgumentException('Data de recebimento ausente.');
        }
        try {
            $receivedAt = PagBankEmailParser::toLocalDateTime((string) $message['received_at']);
        } catch (\Exception) {
            throw new InvalidArgumentException('Data de recebimento inválida.');
        }

        $pdo = Database::getConnection();
        $find = $pdo->prepare('SELECT id, status, attempts FROM email_notifications WHERE message_id = :m OR rfc_message_id = :r ORDER BY id LIMIT 1');
        $find->execute(['m' => $messageId, 'r' => $rfcId]);
        $existing = $find->fetch();
        if ($existing) {
            $unfinished = in_array($existing['status'], ['RECEBIDO', 'ANALISADO', 'ERRO'], true) && (int) $existing['attempts'] < self::MAX_ATTEMPTS;
            if (!$unfinished) {
                return ['ok' => true, 'status' => 'JA_PROCESSADO'];
            }
            $id = (int) $existing['id'];
            $pdo->prepare('UPDATE email_notifications SET attempts = attempts + 1 WHERE id = :id')->execute(['id' => $id]);
        } else {
            try {
                $pdo->prepare(
                    "INSERT INTO email_notifications (message_id, rfc_message_id, source, auth_results, received_at, extracted_json, validation_json, status)
                     VALUES (:m, :r, :s, :a, :rec, '{}', '{}', 'RECEBIDO')"
                )->execute([
                    'm'   => $messageId,
                    'r'   => $rfcId,
                    's'   => $source,
                    'a'   => mb_substr(mb_scrub((string) ($message['auth_results'] ?? ''), 'UTF-8'), 0, 8000, 'UTF-8'),
                    'rec' => $receivedAt,
                ]);
            } catch (PDOException $e) {
                if (self::isDuplicateKey($e)) { // duas entregas simultâneas: a outra cuida da análise
                    return ['ok' => false, 'status' => 'EM_PROCESSAMENTO'];
                }
                throw $e;
            }
            $id = (int) $pdo->lastInsertId();
            EmailProcessingLog::write('info', 'RECEBIDO', '', $id);
        }

        try {
            $parsed = PagBankEmailParser::parse($message);
            $status = self::analyseAndStore($id, $parsed);
        } catch (\Throwable $e) {
            app_log('error', 'Leitor PagBank: ' . $e->getMessage(), ['notification' => $id]);
            $pdo->prepare("UPDATE email_notifications SET status = 'ERRO', status_reason = 'Falha interna na análise' WHERE id = :id AND status <> 'CONCILIADO'")
                ->execute(['id' => $id]);
            EmailProcessingLog::write('error', 'ERRO', 'Falha interna na análise. Detalhes no log do sistema.', $id);
            $status = 'ERRO';
        }
        return ['ok' => $status !== 'ERRO', 'status' => $status];
    }

    /** Grava os dados extraídos (ANALISADO) e, na mesma transação, o estado que resulta da validação. */
    private static function analyseAndStore(int $id, ?array $parsed): string
    {
        return Database::transaction(static function (PDO $pdo) use ($id, $parsed): string {
            $stmt = $pdo->prepare('SELECT * FROM email_notifications WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            if (!$row || $row['status'] === 'CONCILIADO' || $row['reviewed_at'] !== null) {
                throw new RuntimeException('Esta notificação já foi concluída.');
            }
            $parsed ??= json_decode((string) $row['extracted_json'], true) ?: [];
            if (!isset($parsed['payment_status'])) {
                throw new RuntimeException('Não há dados extraídos para avaliar.');
            }
            EmailProcessingLog::write('info', 'ANALISADO', '', $id);
            $analysis = self::evaluate($parsed, $row);
            $v = $analysis['validation'];
            $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;
            $pdo->prepare(
                'UPDATE email_notifications SET sender_email = :se, sender_name = :sn, subject = :subj, extracted_json = :ext,
                        crx_code = :crx, external_id = :eid, pagbank_identifier = :pid, amount_cents = :amt, fee_cents = :fee, net_cents = :net,
                        charge_id = :cid, status = :st, status_reason = :why, validation_json = :val, processed_at = NOW()
                 WHERE id = :id'
            )->execute([
                'se'   => mb_substr($parsed['sender_email'], 0, 190, 'UTF-8'),
                'sn'   => mb_substr($parsed['sender_name'], 0, 190, 'UTF-8'),
                'subj' => mb_substr($parsed['subject'], 0, 255, 'UTF-8'),
                'ext'  => json_encode($parsed, $flags),
                'crx'  => $parsed['crx_code'],
                'eid'  => $parsed['external_id'],
                'pid'  => $parsed['pagbank_identifier'],
                'amt'  => $parsed['amount_cents'],
                'fee'  => $parsed['fee_cents'],
                'net'  => $parsed['net_cents'],
                'cid'  => $analysis['charge']['charge_id'] ?? null,
                'st'   => $v['status'],
                'why'  => mb_substr($v['reason'], 0, 255, 'UTF-8'),
                'val'  => json_encode($v, $flags),
                'id'   => $id,
            ]);
            EmailProcessingLog::write($v['status'] === 'ERRO' ? 'error' : 'info', $v['status'], $v['reason'], $id);
            return $v['status'];
        });
    }

    /** Avalia de novo com os dados já extraídos, por exemplo depois de criar a cobrança que faltava. */
    public static function reassess(int $id): string
    {
        return self::analyseAndStore($id, null);
    }

    /**
     * @param array<string, mixed> $parsed
     * @param array<string, mixed> $row linha de email_notifications
     * @return array{charge: array<string, mixed>|null, validation: array<string, mixed>}
     */
    public static function evaluate(array $parsed, array $row, bool $lock = false): array
    {
        $receivedAt = (string) $row['received_at'];
        $charge = ChargeMatcher::find($parsed['crx_code'] ?? null, $parsed['pagbank_identifier'] ?? null, $receivedAt, $lock,
            ($row['status'] ?? '') === 'CONCILIADO' && !empty($row['charge_id']) ? (int) $row['charge_id'] : null);
        $several = $charge === null && !empty($parsed['crx_code']) ? count(ChargeMatcher::openCharges($parsed['crx_code'])) : 0;
        $used = ChargeMatcher::transactionUsed($parsed['external_id'] ?? null, $parsed['pagbank_identifier'] ?? null, (int) $row['id']);
        return [
            'charge'     => $charge,
            'validation' => PaymentNotificationValidator::validate($parsed + ['auth_results' => (string) $row['auth_results'], 'open_charges' => $several], $charge, $used),
        ];
    }

    public static function isDuplicateKey(PDOException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062;
    }
}
