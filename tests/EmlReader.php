<?php
declare(strict_types=1);

/** Leitor mínimo de .eml, usado só nos testes (em produção o Gmail entrega o conteúdo já decodificado). */
final class EmlReader
{
    /** @return array<string, string> mesmo formato enviado pelo Apps Script */
    public static function read(string $file): array
    {
        $raw = str_replace("\r\n", "\n", (string) file_get_contents($file));
        [$headers, $body] = self::split($raw);
        $parts = ['text' => '', 'html' => ''];
        self::walk($headers, $body, $parts);
        $decode = static fn (string $h): string => (string) iconv_mime_decode($h, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
        return [
            'message_id'     => 'eml-' . substr(hash('sha256', $raw), 0, 16),
            'rfc_message_id' => trim($headers['message-id'] ?? ''),
            'from'           => $decode($headers['from'] ?? ''),
            'subject'        => $decode($headers['subject'] ?? ''),
            'received_at'    => date('c', (int) strtotime(preg_replace('/\s*\(.*\)$/', '', $headers['date'] ?? 'now') ?? 'now')),
            'auth_results'   => $headers['authentication-results'] ?? '',
        ] + $parts;
    }

    /** @return array{0: array<string, string>, 1: string} só o primeiro de cada cabeçalho */
    private static function split(string $raw): array
    {
        [$head, $body] = array_pad(explode("\n\n", $raw, 2), 2, '');
        $headers = [];
        foreach (explode("\n", preg_replace('/\n[ \t]+/', ' ', $head) ?? '') as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $headers[strtolower(trim($name))] ??= trim($value);
        }
        return [$headers, $body];
    }

    private static function walk(array $headers, string $body, array &$parts): void
    {
        $type = $headers['content-type'] ?? 'text/plain';
        if (preg_match('/^multipart\/.*?boundary="?([^";]+)"?/is', $type, $m)) {
            foreach (array_slice(explode('--' . $m[1], $body), 1) as $part) {
                if (!str_starts_with($part, '--')) {
                    [$h, $b] = self::split(ltrim($part, "\n"));
                    self::walk($h, $b, $parts);
                }
            }
            return;
        }
        $body = match (strtolower($headers['content-transfer-encoding'] ?? '')) {
            'base64'           => (string) base64_decode($body),
            'quoted-printable' => quoted_printable_decode($body),
            default            => $body,
        };
        $charset = preg_match('/charset="?([\w\-]+)/i', $type, $m) ? $m[1] : 'UTF-8';
        $body = (string) mb_convert_encoding($body, 'UTF-8', $charset);
        $key = stripos($type, 'text/html') === 0 ? 'html' : (stripos($type, 'text/plain') === 0 ? 'text' : null);
        if ($key !== null && $parts[$key] === '') {
            $parts[$key] = $body;
        }
    }
}
