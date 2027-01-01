<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\PagBank\EmailProcessingLog;
use App\Services\PagBank\PagBankEmailReader;

/** Endpoint que recebe os e-mails enviados pelo Google Apps Script. Autenticado por assinatura HMAC. */
final class PagBankWebhookController
{
    public function receive(): void
    {
        try {
            $this->handle();
        } catch (\Throwable $e) {
            app_log('error', 'Leitor PagBank: ' . $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            json_response(['error' => 'Erro interno.'], 500);
        }
    }

    private function handle(): never
    {
        if (!PagBankEmailReader::isReady()) {
            json_response(['error' => 'Leitor desativado.'], 503);
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        if (!$https && app_config('env') !== 'local') {
            json_response(['error' => 'HTTPS obrigatório.'], 403);
        }
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > PagBankEmailReader::MAX_BODY_BYTES) {
            json_response(['error' => 'Conteúdo muito grande.'], 413);
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, PagBankEmailReader::MAX_BODY_BYTES + 1);
        $nonce = (string) ($_SERVER['HTTP_X_CREDX_NONCE'] ?? '');
        if (!PagBankEmailReader::signatureValid(
            (string) ($_SERVER['HTTP_X_CREDX_TIMESTAMP'] ?? ''),
            $nonce,
            (string) ($_SERVER['HTTP_X_CREDX_SIGNATURE'] ?? ''),
            $raw
        )) {
            EmailProcessingLog::writeLimited('auth_failed', 'Requisição recusada: assinatura inválida ou expirada. IP ' . client_ip());
            json_response(['error' => 'Não autorizado.'], 401);
        }
        [$code, $response] = PagBankEmailReader::receiveBatch($raw, $nonce);
        json_response($response, $code);
    }
}
