<?php
declare(strict_types=1);

/**
 * CredX - Funções Auxiliares Globais
 */

function app_config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__, 2) . '/config/app.php';
    }
    if ($key === null) {
        return $config;
    }
    $parts = explode('.', $key);
    $val = $config;
    foreach ($parts as $part) {
        if (!is_array($val) || !array_key_exists($part, $val)) {
            return $default;
        }
        $val = $val[$part];
    }
    return $val;
}

function security_config(?string $key = null, mixed $default = null): mixed
{
    static $sec = null;
    if ($sec === null) {
        $sec = require dirname(__DIR__, 2) . '/config/security.php';
    }
    if ($key === null) {
        return $sec;
    }
    return $sec[$key] ?? $default;
}

/**
 * Escapa texto para exibição segura em HTML (Proteção XSS).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Detecta o caminho base da aplicação (compatível com raiz, subpasta ou /public).
 */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $configured = (string) app_config('url', '');
    if ($configured !== '') {
        $parsed = parse_url($configured, PHP_URL_PATH);
        $base = rtrim((string) ($parsed ?? ''), '/');
        return $base;
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($scriptName), '/');

    // Se a requisição passou pelo rewrite da raiz para /public/index.php, remove /public da URL pública
    $requestUri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (str_ends_with($dir, '/public') && !str_contains($requestUri, '/public/')) {
        $dir = substr($dir, 0, -strlen('/public'));
    }

    $base = $dir === '/' ? '' : $dir;
    return $base;
}

function url(string $path = ''): string
{
    $base = base_path();
    $clean = '/' . ltrim($path, '/');
    if ($path === '' || $path === '/') {
        return $base !== '' ? $base . '/' : '/';
    }
    return $base . $clean;
}

function asset(string $path): string
{
    $base = base_path();
    $clean = ltrim($path, '/');
    // Se a URL base não termina em /public e o document root aponta para a raiz do projeto, garante /public/assets
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $requestUri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (str_ends_with($scriptName, '/public/index.php') && !str_contains($requestUri, '/public/')) {
        return $base . '/public/' . $clean;
    }
    return $base . '/' . $clean;
}

function redirect(string $path): never
{
    $target = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
        ? $path
        : url($path);
    header('Location: ' . $target, true, 302);
    exit;
}

/** Mensagem segura para a tela: erros de banco vão para o log, nunca para o usuário. */
function safe_error(\Throwable $e): string
{
    for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
        if ($cause instanceof \PDOException || $cause instanceof \Error) {
            app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
            return 'Erro interno. A operação não foi concluída.';
        }
    }
    return $e->getMessage();
}

/** Aceita apenas caminhos internos, para um formulário nunca levar a outro site. */
function internal_path(mixed $path, string $default): string
{
    return is_string($path) && preg_match('#^/(?![/\\\\])[^\\\\\x00-\x1F]*$#', $path) ? $path : $default;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['_csrf_token'], $token);
}

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);
    return is_array($flashes) ? $flashes : [];
}

function set_old_input(array $data): void
{
    unset($data['setup_key'], $data['password'], $data['password_confirmation'], $data['_csrf_token']);
    $_SESSION['_old_input'] = $data;
}

function old(string $key, mixed $default = ''): mixed
{
    return $_SESSION['_old_input'][$key] ?? $default;
}

function clear_old_input(): void
{
    unset($_SESSION['_old_input']);
}

/**
 * Formata valor inteiro em centavos para moeda BRL (R$ 1.234,56).
 */
function money_from_cents(int $cents, bool $withSymbol = true): string
{
    $negative = $cents < 0;
    $abs = abs($cents);
    $reais = intdiv($abs, 100);
    $rem = $abs % 100;
    $formatted = number_format($reais, 0, ',', '.') . ',' . str_pad((string) $rem, 2, '0', STR_PAD_LEFT);
    $prefix = $withSymbol ? 'R$ ' : '';
    return ($negative ? '-' : '') . $prefix . $formatted;
}

/**
 * Converte string monetária brasileira ("1.250,50" ou "1250.50") para centavos inteiros.
 * Evita erros de ponto flutuante manipulando dígitos textualmente.
 */
function cents_from_input(string|int|float|null $input): int
{
    if ($input === null || $input === '') {
        return 0;
    }
    if (is_int($input)) {
        return $input * 100;
    }
    $raw = trim((string) $input);
    $raw = str_replace(['R$', ' ', "\u{00A0}"], '', $raw);
    if ($raw === '') {
        return 0;
    }

    $negative = str_starts_with($raw, '-');
    $raw = ltrim($raw, '+-');

    // Formato brasileiro com vírgula decimal: 1.234,56 -> 1234.56
    if (str_contains($raw, ',')) {
        $raw = str_replace('.', '', $raw);
        $raw = str_replace(',', '.', $raw);
    } elseif (is_string($input) && preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
        // Ponto de milhar sem centavos: 1.300 -> 1300
        $raw = str_replace('.', '', $raw);
    }

    if (!preg_match('/^\d+(\.\d+)?$/', $raw)) {
        return 0;
    }

    $parts = explode('.', $raw, 2);
    $intPart = (int) $parts[0];
    $decPart = $parts[1] ?? '00';
    $decPadded = str_pad(substr($decPart, 0, 3), 3, '0', STR_PAD_RIGHT);
    $twoDigits = (int) substr($decPadded, 0, 2);
    $thirdDigit = (int) substr($decPadded, 2, 1);

    $cents = ($intPart * 100) + $twoDigits + ($thirdDigit >= 5 ? 1 : 0);
    return $negative ? -$cents : $cents;
}

function only_digits(?string $value): string
{
    return preg_replace('/\D+/', '', (string) ($value ?? '')) ?? '';
}

function format_cpf(?string $cpf): string
{
    return \App\Helpers\CpfValidator::format($cpf);
}

/** CPF para exibição nas telas, como nos comprovantes: só os 6 números do meio (***.982.247-**). */
function mask_cpf(?string $cpf): string
{
    $digits = only_digits($cpf);
    return strlen($digits) === 11 ? '***.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3) . '-**' : '***';
}

function format_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts !== false ? date('d/m/Y', $ts) : (string) $date;
}

function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts !== false ? date('d/m/Y H:i', $ts) : (string) $datetime;
}

function format_percent(string|float|int $rate, int $decimals = 2): string
{
    return number_format((float) $rate, $decimals, ',', '.') . '%';
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function current_user(): ?array
{
    return $_SESSION['auth_user'] ?? null;
}

function current_user_id(): ?int
{
    $user = current_user();
    return isset($user['id']) ? (int) $user['id'] : null;
}

function app_log(string $level, string $message, array $context = []): void
{
    $logDir = (string) app_config('paths.logs', dirname(__DIR__, 2) . '/storage/logs');
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0750, true);
    }
    $line = sprintf(
        "[%s] [%s] %s %s\n",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message,
        $context !== [] ? json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
    );
    @file_put_contents($logDir . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
}

function loan_status_label(string $status): array
{
    return match ($status) {
        'draft'        => ['Rascunho', 'secondary'],
        'approved'     => ['Aprovado', 'info'],
        'formalized'   => ['Formalizado', 'primary'],
        'active'       => ['Ativo', 'success'],
        'renegotiated' => ['Renegociado', 'warning'],
        'paid_off'     => ['Quitado', 'dark'],
        'cancelled'    => ['Cancelado', 'danger'],
        default        => [$status, 'secondary'],
    };
}

function installment_status_label(string $status): array
{
    return match ($status) {
        'pending'      => ['A vencer', 'warning'],
        'overdue'      => ['Vencida', 'danger'],
        'partial'      => ['Parcial', 'info'],
        'paid'         => ['Paga', 'success'],
        'renegotiated' => ['Renegociada', 'secondary'],
        'cancelled'    => ['Cancelada', 'dark'],
        default        => [$status, 'secondary'],
    };
}

function calculation_mode_label(string $mode): string
{
    return match ($mode) {
        'simple' => 'Juros Simples',
        'price'  => 'Tabela Price',
        'sac'    => 'Sistema SAC',
        'custom' => 'Cálculo Personalizado',
        default  => $mode,
    };
}

function periodicity_label(string $periodicity, ?int $customDays = null): string
{
    return match ($periodicity) {
        'weekly'   => 'Semanal (7 dias)',
        'biweekly' => 'Quinzenal (15 dias)',
        'monthly'  => 'Mensal',
        'custom'   => 'Personalizada (' . ($customDays ?? 30) . ' dias)',
        default    => $periodicity,
    };
}

function payment_method_label(string $method): string
{
    return match ($method) {
        'pix'           => 'PIX',
        'cash'          => 'Dinheiro',
        'bank_transfer' => 'Transferência Bancária',
        'card'          => 'Cartão',
        'boleto'        => 'Boleto',
        'other'         => 'Outro',
        default         => $method,
    };
}

function tx_category_label(string $category): string
{
    return match ($category) {
        'initial_capital'     => 'Capital Inicial',
        'capital_injection'   => 'Aporte de Capital',
        'capital_withdrawal'  => 'Retirada de Capital',
        'loan_disbursement'   => 'Liberação de Empréstimo',
        'principal_receipt'   => 'Recebimento de Principal',
        'interest_receipt'    => 'Recebimento de Juros',
        'fine_receipt'        => 'Recebimento de Multas',
        'mora_receipt'        => 'Recebimento de Juros de Mora',
        'operational_expense' => 'Despesa Operacional',
        'authorized_adjustment' => 'Ajuste Autorizado',
        'reversal'            => 'Estorno',
        default               => $category,
    };
}
