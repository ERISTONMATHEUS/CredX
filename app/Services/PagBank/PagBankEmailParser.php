<?php
declare(strict_types=1);

namespace App\Services\PagBank;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Lê a notificação "pagamento aprovado com Pix" do PagBank.
 *
 * Usa o texto simples e completa com o HTML somente o que faltar. Cada campo é localizado pelo rótulo.
 * Se o PagBank mudar um rótulo, basta acrescentar a variação nas constantes abaixo.
 * Não consulta o banco e não decide nada: campo ausente volta como null.
 */
final class PagBankEmailParser
{
    /** Rótulos com dois-pontos. Os mais longos vêm antes ("Banco Pagador" contém "Pagador"). */
    private const LABELS = [
        'payer_bank'         => 'Banco\s+(?:do\s+)?Pagador',
        'buyer_email'        => 'E-?mail\s+do\s+(?:comprador|pagador)',
        'payer_document'     => 'CPF\s*\/\s*CNPJ|CPF|CNPJ',
        'pagbank_identifier' => 'Identificador(?:\s+da\s+transação)?',
        'external_id'        => 'Código(?:\s+da\s+transação)?',
        'payer_name'         => '(?:Nome\s+do\s+)?Pagador',
        'status_text'        => 'Status',
    ];

    private const MONEY_LABELS = [
        'amount_cents' => 'Subtotal(?:\s*\(?\d{1,4}\s*ite(?:m|ns)\)?)?',
        'fee_cents'    => '(?:Valor\s+da\s+)?Tarifa',
        'net_cents'    => 'Total\s+líquido',
    ];

    private const MONEY = '(-?)\s*R\$\s*(-?)\s*(\d{1,3}(?:\.\d{3})+,\d{2}|\d+,\d{2}|\d{1,3}(?:,\d{3})+\.\d{2}|\d+\.\d{2})(?![\d,.]*\d)';

    /**
     * @param array{from?: string, subject?: string, text?: string, html?: string} $message
     * @return array<string, mixed>
     */
    public static function parse(array $message): array
    {
        [$senderName, $senderEmail] = self::parseSender((string) ($message['from'] ?? ''));
        $fields = self::extract(self::clean((string) ($message['text'] ?? '')));
        if (in_array(null, $fields, true) && trim((string) ($message['html'] ?? '')) !== '') {
            foreach (self::extract(self::htmlToText((string) $message['html'])) as $key => $value) {
                $fields[$key] ??= $value;
            }
        }

        $warnings = [];
        if ($fields['crx_ambiguous']) {
            $warnings[] = 'O produto traz mais de um código CRX.';
        }
        // O valor aparece na frase inicial e no Subtotal: precisam concordar
        if ($fields['amount_cents'] !== null && $fields['headline_cents'] !== null && $fields['amount_cents'] !== $fields['headline_cents']) {
            $warnings[] = 'O Subtotal difere do valor citado no início do e-mail (' . money_from_cents($fields['headline_cents']) . ').';
            $fields['amount_cents'] = null;
        } else {
            $fields['amount_cents'] ??= $fields['headline_cents'];
        }
        if ($fields['amount_cents'] !== null && $fields['fee_cents'] !== null && $fields['net_cents'] !== null
            && $fields['amount_cents'] - $fields['fee_cents'] !== $fields['net_cents']) {
            $warnings[] = 'Subtotal menos tarifa não corresponde ao total líquido.';
        }
        unset($fields['headline_cents'], $fields['crx_ambiguous']);

        return [
            'sender_name'    => $senderName,
            'sender_email'   => $senderEmail,
            'subject'        => self::clean((string) ($message['subject'] ?? '')),
            'payment_status' => self::status($fields['status_text']),
            'warnings'       => $warnings,
        ] + $fields;
    }

    /** @return array<string, mixed> */
    private static function extract(string $body): array
    {
        $fields = array_fill_keys(array_keys(self::LABELS), null);

        // Encontra todos os rótulos; o valor de cada um termina no próximo rótulo ou no fim da linha
        $alternatives = [];
        foreach (self::LABELS as $key => $regex) {
            $alternatives[] = "(?<{$key}>{$regex})";
        }
        $pattern = '/(?<![\p{L}\p{N}])(?:' . implode('|', $alternatives) . ')\s{0,3}\*{0,2}\s?:/iu';
        preg_match_all($pattern, $body, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);
        foreach ($found as $i => $match) {
            $start = $match[0][1] + strlen($match[0][0]);
            $end = $found[$i + 1][0][1] ?? strlen($body);
            $chunk = substr($body, $start, $end - $start);
            foreach (array_keys(self::LABELS) as $key) {
                if (($match[$key][0] ?? null) !== null) {
                    $fields[$key] ??= self::value($key, $chunk);
                }
            }
        }

        foreach (self::MONEY_LABELS as $key => $label) {
            // Entre o rótulo e o valor só pode haver espaço ou pontuação, nunca outro rótulo
            $fields[$key] = preg_match("/(?<!\p{L}){$label}[\s:*|]{0,40}" . self::MONEY . '/iu', $body, $m) ? self::cents($m) : null;
        }
        // Tarifa pode vir com sinal de desconto; guarda o valor absoluto
        $fields['fee_cents'] = $fields['fee_cents'] !== null ? abs($fields['fee_cents']) : null;
        $fields['headline_cents'] = preg_match('/pagamento\s+de\s*\*{0,2}\s*' . self::MONEY . '/iu', $body, $m) ? self::cents($m) : null;
        // No texto simples do PagBank os rótulos vêm colados aos valores: "Subtotal1 itensR$  5,00"
        $fields['quantity'] = preg_match('/Subtotal\s*\(?(\d{1,4})\s*ite(?:m|ns)/iu', $body, $m) ? (int) $m[1] : null;

        $fields['product'] = self::product($body);
        $codes = self::crxCodes((string) $fields['product']);
        $fields['crx_code'] = count($codes) === 1 ? $codes[0] : null;
        $fields['crx_ambiguous'] = count($codes) > 1;
        return $fields;
    }

    /** Primeira linha com conteúdo, validada conforme o campo. */
    private static function value(string $key, string $chunk): ?string
    {
        if ($key === 'payer_document') {
            return preg_match('/[\d*]{3}\.[\d*]{3}\.[\d*]{3}-[\d*]{2}|[\d*]{2}\.[\d*]{3}\.[\d*]{3}\/[\d*]{4}-[\d*]{2}/', $chunk, $m) ? self::maskDocument($m[0]) : null;
        }
        if ($key === 'buyer_email') {
            return preg_match('/[^\s<>()\[\]"*]+@[^\s<>()\[\]"*]+\.[a-z]{2,}/iu', $chunk, $m) ? mb_strtolower($m[0], 'UTF-8') : null;
        }
        if ($key === 'external_id') {
            return preg_match('/^[\s*]*([A-Z0-9][A-Z0-9\-]{15,63})(?![A-Z0-9\-])/i', $chunk, $m) ? strtoupper($m[1]) : null;
        }
        if ($key === 'pagbank_identifier') {
            return preg_match('/^[\s*]*([A-Z0-9][A-Z0-9_\-]{7,99})(?![A-Z0-9_\-])/i', $chunk, $m) ? $m[1] : null;
        }
        $line = preg_match('/^[\s*|]*([^\n]+)/u', $chunk, $m) ? trim($m[1], " \t*|") : '';
        // Em texto sem quebras de linha, o último campo encosta no cabeçalho da tabela
        $line = trim(preg_replace('/\s+Produtos?\s*(?:(?:Descrição|Quantidade|Qtd\.?)\s*){0,2}Valor\b.*$/isu', '', $line) ?? '');
        return $line !== '' ? mb_substr($line, 0, 150, 'UTF-8') : null;
    }

    /** O PagBank já envia mascarado. Se um dia vier completo, guarda só o miolo. */
    private static function maskDocument(string $doc): string
    {
        return strlen($doc) === 14 ? '***' . substr($doc, 3, 8) . '-**' : '**' . substr($doc, 2, 13) . '-**';
    }

    /** Conteúdo da tabela entre "Produto ... Valor" e "Subtotal", sem os valores. */
    private static function product(string $body): ?string
    {
        $sep = '[\s*|:\-_]*';
        if (!preg_match("/(?<!\p{L})Produto(?:s)?{$sep}(?:(?:Descrição|Quantidade|Qtd\.?){$sep}){0,2}Valor(?!\s+da|\p{L}){$sep}(.{1,800}?)\s*(?<!\p{L})Subtotal/isu", $body, $m)) {
            return null;
        }
        $text = preg_replace(['/' . self::MONEY . '/u', '/[\s|*]+/u'], ' ', $m[1]) ?? '';
        // A linha "1un." é a quantidade, não faz parte do nome
        $text = trim(preg_replace('/\s\d{1,4}\s?un\.?(?=\s|$)/iu', ' ', ' ' . $text) ?? '', " -_");
        return $text !== '' ? mb_substr($text, 0, 255, 'UTF-8') : null;
    }

    /** @return array<int, string> */
    private static function crxCodes(string $text): array
    {
        $sep = '\s?[-–—]?\s?';
        // Número do contrato: CRX-AAAAMM-DD-ID
        $contract = "/(?<![\p{L}\p{N}])CRX{$sep}(\d{6}){$sep}(\d{2}){$sep}(\d{5,8})(?!\d)/iu";
        preg_match_all($contract, $text, $m, PREG_SET_ORDER);
        $codes = array_map(static fn (array $c): string => "CRX-{$c[1]}-{$c[2]}-{$c[3]}", $m);
        // Cobranças criadas antes da versão 1.3.0: CRX-000125
        preg_match_all('/(?<![\p{L}\p{N}])CRX\s?[-–—]?\s?(\d{6,10})(?!\d|\s?[-–—]\s?\d)/iu', preg_replace($contract, ' ', $text) ?? '', $old);
        $codes = array_merge($codes, array_map(static fn (string $d): string => sprintf('CRX-%06d', (int) $d), $old[1]));
        return array_values(array_unique($codes));
    }

    private static function status(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text), 'UTF-8');
        return match (true) {
            preg_match('/^aprovad[oa]$/u', $text) === 1 => 'approved',
            $text === ''                               => 'unknown',
            default                                    => 'other',
        };
    }

    /** Texto para centavos, sem passar por número de ponto flutuante. @param array<int, string> $m */
    private static function cents(array $m): int
    {
        $digits = (int) preg_replace('/\D/', '', $m[3]); // sempre há duas casas decimais
        return ($m[1] === '-' || $m[2] === '-') ? -$digits : $digits;
    }

    /** @return array{0: string, 1: string} nome e endereço */
    public static function parseSender(string $from): array
    {
        $from = self::clean($from);
        // O endereço real é o último entre < >; o nome exibido pode conter outro endereço falso
        if (preg_match('/^(.*)<\s*([^<>\s]+@[^<>\s]+)\s*>\s*$/us', $from, $m)) {
            return [trim($m[1], " \"'"), strtolower($m[2])];
        }
        return ['', filter_var($from, FILTER_VALIDATE_EMAIL) ? strtolower($from) : ''];
    }

    public static function htmlToText(string $html): string
    {
        $html = preg_replace('#<!--.*?-->|<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', ' ', mb_scrub($html, 'UTF-8')) ?? '';
        $html = preg_replace('#<br\s*/?>|</(p|div|tr|table|li|h[1-6])\s*>#i', "\n", $html) ?? '';
        $html = preg_replace('#</t[dh]\s*>#i', ' ', $html) ?? '';
        return self::clean(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        if (class_exists(\Normalizer::class)) { // acentos compostos (e + ´) viram um caractere só
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }
        $text = preg_replace('/[\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{00AD}\x{034F}]/u', '', $text) ?? '';
        $text = preg_replace('/[^\S\n]+/u', ' ', str_replace(["\r\n", "\r"], "\n", $text)) ?? '';
        return trim(preg_replace('/ ?\n[ \n]*/u', "\n", $text) ?? '');
    }

    public static function toLocalDateTime(string $value): string
    {
        $tz = new DateTimeZone((string) app_config('timezone', 'America/Sao_Paulo'));
        return (new DateTimeImmutable($value, $tz))->setTimezone($tz)->format('Y-m-d H:i:s');
    }
}
