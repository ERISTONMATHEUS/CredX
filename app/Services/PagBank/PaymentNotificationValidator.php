<?php
declare(strict_types=1);

namespace App\Services\PagBank;

/**
 * Confere uma notificação contra a cobrança e define o estado de processamento.
 * Cada item diz se passou e se impede a confirmação.
 */
final class PaymentNotificationValidator
{
    public const DEFAULT_SENDERS = ['informe@mkt.pagbank.com.br'];
    public const DEFAULT_SUBJECTS = ['Notificação de pagamento aprovado com Pix'];

    /**
     * @param array<string, mixed> $n campos do PagBankEmailParser + auth_results + received_at
     * @param array<string, mixed>|null $charge resultado de ChargeMatcher
     * @return array{checks: array<int, array{key: string, label: string, ok: bool, blocking: bool, detail: string}>, can_confirm: bool, needs_acknowledgement: bool, auto_eligible: bool, status: string, reason: string}
     */
    public static function validate(array $n, ?array $charge, bool $transactionUsed): array
    {
        $checks = [];
        $add = static function (string $key, string $label, bool $ok, bool $blocking, string $detail) use (&$checks): bool {
            $checks[] = compact('key', 'label', 'ok', 'blocking', 'detail');
            return $ok;
        };

        [$trusted, $trustDetail] = self::trustSender((string) $n['sender_email'], (string) ($n['auth_results'] ?? ''));
        $add('sender', 'Remetente autêntico', $trusted, true, $trustDetail);
        $subjectOk = $add('subject', 'Assunto esperado', self::subjectExpected((string) $n['subject']), true, (string) $n['subject'] ?: 'Sem assunto');
        $approved = $add('approved', 'Status aprovado', $n['payment_status'] === 'approved', true, ($n['status_text'] ?? null) ?: 'Status não encontrado');

        $hasId = !empty($n['external_id']) && !empty($n['pagbank_identifier']);
        $add('transaction', 'Transação identificada', $hasId, true, $hasId ? (string) $n['external_id'] : 'Faltam o Código ou o Identificador do PagBank');
        $unused = $add('unused', 'Transação ainda não utilizada', !$transactionUsed, true, $transactionUsed ? 'Já registrada em outra notificação ou pagamento' : 'Sem registro anterior');

        $how = $charge === null ? '' : ($charge['matched_by'] === 'crx' ? 'pelo código ' : 'pela associação manual com ') . $charge['charge_code']
            . (isset($charge['installment_number']) ? ', parcela ' . (int) $charge['installment_number'] : '');
        $add('charge', 'Cobrança localizada', $charge !== null, true, $charge ? $charge['client_name'] . ', ' . $how
            : match (true) {
                empty($n['crx_code'])           => 'O produto não traz o número do contrato (CRX)',
                ($n['open_charges'] ?? 0) > 1   => "O contrato {$n['crx_code']} tem {$n['open_charges']} cobranças em aberto. Escolha a parcela",
                default                         => "Nenhuma cobrança do contrato {$n['crx_code']} no CredX",
            });

        $amount = isset($n['amount_cents']) ? (int) $n['amount_cents'] : null;
        $amountOk = $add('amount', 'Valor bruto identificado', $amount !== null && $amount > 0, true, $amount !== null ? money_from_cents($amount) : 'Valor ausente ou contraditório');

        $open = false;
        $divergence = '';
        if ($charge) {
            $open = $charge['status'] === 'pending' && $charge['loan_status'] === 'active'
                && !in_array($charge['installment_status'], ['paid', 'renegotiated', 'cancelled'], true);
            $openDetail = match (true) {
                $open                           => 'Em aberto',
                $charge['status'] === 'paid'    => 'Cobrança já quitada: pagamento em dobro, ou falta gerar a cobrança da próxima parcela',
                $charge['status'] === 'cancelled' => 'Cobrança cancelada',
                default                         => 'A parcela não aceita recebimentos (já quitada, renegociada ou cancelada)',
            };
            $add('open', 'Cobrança e parcela em aberto', $open, true, $openDetail);
            if (!$open) {
                $divergence = $openDetail;
            } elseif ($amountOk) {
                $expected = (int) $charge['expected_amount_cents'];
                $due = (int) $charge['due_on_payment_cents'];
                if (!$add('matches', 'Valor igual ao esperado', $amount === $expected, false, 'Esperado ' . money_from_cents($expected))) {
                    $divergence = ($amount < $expected ? 'Pagamento parcial: ' : 'Valor acima do esperado: ') . money_from_cents($amount) . ' de ' . money_from_cents($expected);
                }
                if (!$add('not_over', 'Valor não ultrapassa o saldo da parcela', $amount <= $due, true, 'Saldo na data do pagamento: ' . money_from_cents($due))) {
                    $divergence = 'Valor acima do saldo da parcela (' . money_from_cents($due) . ')';
                }
                if ($amount === $expected && $amount < $due) {
                    $add('settles', 'Valor quita a parcela', false, false, 'Restarão ' . money_from_cents($due - $amount) . ' em aberto');
                    $divergence = 'O valor não cobre os encargos até a data do pagamento';
                }
            }
        }
        $warnings = (array) ($n['warnings'] ?? []);
        $add('consistent', 'Valores do e-mail coerentes', $warnings === [], false, $warnings === [] ? 'Subtotal, tarifa e líquido conferem' : implode(' ', $warnings));

        $failed = array_filter($checks, static fn (array $c): bool => !$c['ok']);
        $blocked = array_filter($failed, static fn (array $c): bool => $c['blocking']);

        [$status, $reason] = match (true) {
            !$trusted            => ['IGNORADO', 'Remetente não autorizado: ' . $trustDetail],
            !$subjectOk          => ['IGNORADO', 'Assunto diferente do esperado'],
            !$approved && $n['payment_status'] !== 'unknown' => ['IGNORADO', 'Status não aprovado: ' . $n['status_text']],
            !$approved || !$hasId || !$amountOk => ['ERRO', 'Campos obrigatórios não encontrados. O modelo do e-mail pode ter mudado'],
            !$unused             => ['DUPLICADO', 'Transação já registrada'],
            $charge === null     => ['AGUARDANDO_IDENTIFICACAO', self::detail($checks, 'charge')],
            $divergence !== ''   => ['DIVERGENCIA', $divergence],
            $failed !== []       => ['DIVERGENCIA', implode(' ', $warnings)],
            default              => ['AGUARDANDO_CONFIRMACAO', 'Todos os critérios atendidos'],
        };

        return [
            'checks'                => $checks,
            'can_confirm'           => $blocked === [],
            'needs_acknowledgement' => $blocked === [] && $failed !== [],
            // Critério já calculado para a futura confirmação automática. Nada o utiliza para gravar.
            'auto_eligible'         => $failed === [] && ($charge['matched_by'] ?? '') === 'crx',
            'status'                => $status,
            'reason'                => $reason,
        ];
    }

    /** @param array<int, array<string, mixed>> $checks */
    private static function detail(array $checks, string $key): string
    {
        return (string) (array_column($checks, 'detail', 'key')[$key] ?? '');
    }

    public static function subjectExpected(string $subject): bool
    {
        $norm = static fn (string $s): string => rtrim(mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s) ?? ''), 'UTF-8'), '.!');
        return in_array($norm($subject), array_map($norm, PagBankEmailReader::config()['allowed_subjects']), true);
    }

    /**
     * Nome exibido e endereço podem ser falsificados. Exige o endereço exato e a verificação do próprio
     * Gmail: DMARC aprovado ou DKIM do mesmo domínio. SPF sozinho não basta, pois não cobre o remetente visível.
     *
     * @return array{0: bool, 1: string}
     */
    public static function trustSender(string $email, string $authResults): array
    {
        $allowed = array_map('strtolower', PagBankEmailReader::config()['allowed_senders']);
        if (!in_array($email, $allowed, true)) {
            return [false, ($email ?: 'endereço ausente') . ' não é o remetente do PagBank'];
        }
        $domain = substr((string) strrchr($email, '@'), 1);
        $results = strtolower(preg_replace('/\s+/', ' ', $authResults) ?? '');
        if (!preg_match('/^(authentication-results:\s*)?mx\.google\.com\s*;/', $results)) {
            return [false, 'sem comprovação de autenticidade do Gmail'];
        }
        // Trechos entre aspas ou parênteses podem conter texto escolhido pelo remetente
        $results = preg_replace(['/"(?:[^"\\\\]|\\\\.)*"/', '/\([^()]*\)/'], '', $results) ?? '';
        $aligned = static fn (string $d): bool => substr_count($d, '.') >= 2 && ($domain === $d || str_ends_with($domain, '.' . $d));
        foreach (explode(';', $results) as $part) {
            $part = trim($part);
            if (preg_match('/^dmarc=pass\b.*\bheader\.from=([a-z0-9.\-]+)/', $part, $m) && $aligned($m[1])) {
                return [true, "{$email} (DMARC aprovado)"];
            }
            if (preg_match('/^dkim=pass\b.*\bheader\.(?:i=\S*@|d=)([a-z0-9.\-]+)/', $part, $m) && $aligned($m[1])) {
                return [true, "{$email} (DKIM aprovado)"];
            }
        }
        return [false, 'a autenticação do e-mail falhou'];
    }

    /** Resumo de SPF, DKIM e DMARC para consulta. */
    public static function authSummary(string $authResults): string
    {
        $clean = preg_replace(['/"(?:[^"\\\\]|\\\\.)*"/', '/\([^()]*\)/'], '', strtolower($authResults)) ?? '';
        preg_match_all('/(?:^|;)\s*(spf|dkim|dmarc)=(\w+)/', $clean, $m, PREG_SET_ORDER);
        return implode(', ', array_unique(array_map(static fn (array $r): string => strtoupper($r[1]) . ' ' . $r[2], $m))) ?: 'Não informado';
    }
}
