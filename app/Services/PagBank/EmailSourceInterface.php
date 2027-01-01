<?php
declare(strict_types=1);

namespace App\Services\PagBank;

/**
 * Origem de e-mails. Hoje as mensagens chegam pelo Google Apps Script (endpoint HTTP).
 * Uma futura leitura direta por IMAP implementa esta interface e entrega cada item
 * a PagBankEmailReader::ingest(), sem mudar o restante do fluxo.
 *
 * Formato de cada mensagem: message_id, rfc_message_id (cabeçalho Message-ID), from, subject, received_at (ISO 8601),
 * auth_results (cabeçalho Authentication-Results do servidor), html e text.
 */
interface EmailSourceInterface
{
    /** @return iterable<array<string, string>> */
    public function fetchNewMessages(): iterable;
}
