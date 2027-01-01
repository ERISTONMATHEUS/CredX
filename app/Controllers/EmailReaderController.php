<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Services\PagBank\ChargeMatcher;
use App\Services\PagBank\EmailProcessingLog;
use App\Services\PagBank\PagBankEmailReader;
use App\Services\PagBank\PaymentReconciliationService;

/** Painel LEITOR DE E-MAILS, dentro de Cobranças. */
final class EmailReaderController extends BaseController
{
    public const STATUS = [
        'RECEBIDO'                => ['Recebido', 'secondary'],
        'ANALISADO'               => ['Analisado', 'secondary'],
        'AGUARDANDO_IDENTIFICACAO' => ['Aguardando identificação', 'info'],
        'AGUARDANDO_CONFIRMACAO'  => ['Aguardando confirmação', 'warning'],
        'CONCILIADO'              => ['Conciliado', 'success'],
        'DIVERGENCIA'             => ['Divergência', 'danger'],
        'DUPLICADO'               => ['Duplicado', 'dark'],
        'ERRO'                    => ['Erro', 'danger'],
        'IGNORADO'                => ['Ignorado', 'secondary'],
    ];

    public function index(): void
    {
        $pdo = Database::getConnection();
        $status = (string) ($_GET['status'] ?? '');
        $status = isset(self::STATUS[$status]) ? $status : '';
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $stats = $pdo->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'CONCILIADO'), 0) AS reconciled,
                    COALESCE(SUM(status IN ('RECEBIDO', 'ANALISADO', 'AGUARDANDO_IDENTIFICACAO', 'AGUARDANDO_CONFIRMACAO', 'ERRO')), 0) AS pending,
                    COALESCE(SUM(status = 'DIVERGENCIA'), 0) AS divergent
             FROM email_notifications"
        )->fetch();
        $stats['last_poll'] = $pdo->query('SELECT MAX(created_at) FROM email_reader_requests')->fetchColumn() ?: null;

        $stmt = $pdo->prepare(
            "SELECT n.id, n.received_at, n.sender_email, n.subject, n.crx_code, n.amount_cents, n.status, n.status_reason, c.full_name AS client_name
             FROM email_notifications n
             LEFT JOIN charges ch ON ch.id = n.charge_id
             LEFT JOIN loan_installments i ON i.id = ch.installment_id
             LEFT JOIN loans l ON l.id = i.loan_id
             LEFT JOIN clients c ON c.id = l.client_id
             WHERE (:s1 = '' OR n.status = :s2)
             ORDER BY n.received_at DESC, n.id DESC LIMIT 31 OFFSET " . (($page - 1) * 30)
        );
        $stmt->execute(['s1' => $status, 's2' => $status]);
        $items = $stmt->fetchAll();

        $this->render('email_reader/index', [
            'pageTitle' => 'Leitor de E-mails — CredX',
            'stats'     => $stats,
            'items'     => array_slice($items, 0, 30),
            'hasNext'   => count($items) > 30,
            'page'      => $page,
            'status'    => $status,
            'ready'     => PagBankEmailReader::isReady(),
            'canFetch'  => (current_user()['role'] ?? '') === 'admin' && PagBankEmailReader::fetchUrl() !== null,
            'usesFetch' => PagBankEmailReader::fetchUrl() !== null,
            'problems'  => $pdo->query("SELECT * FROM email_processing_logs WHERE level <> 'info' ORDER BY id DESC LIMIT 5")->fetchAll(),
        ]);
    }

    public function show(string $id): void
    {
        $review = PaymentReconciliationService::review((int) $id);
        if (!$review) {
            flash('danger', 'Notificação não encontrada.');
            redirect('/charges/emails');
        }
        $this->render('email_reader/show', $review + [
            'pageTitle' => 'Notificação #' . (int) $id . ' — CredX',
            'isAdmin'   => (current_user()['role'] ?? '') === 'admin',
            'options'   => $review['notification']['status'] === 'AGUARDANDO_IDENTIFICACAO' ? ChargeMatcher::openCharges($review['extracted']['crx_code'] ?? null) : [],
            'logs'      => EmailProcessingLog::forNotification((int) $id),
        ]);
    }

    /** Início da busca pelo navegador: devolve o endereço assinado do Apps Script. */
    public function fetchTicket(): void
    {
        $url = PagBankEmailReader::fetchUrl();
        json_response($url !== null ? ['url' => $url] : ['error' => 'Leitor não configurado em config/env.php.'], $url !== null ? 200 : 503);
    }

    /** Recebe o lote trazido pelo navegador. Só vale com a assinatura feita pelo Apps Script. */
    public function import(): void
    {
        $value = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        $raw = $value('payload');
        if (strlen($raw) > PagBankEmailReader::MAX_BODY_BYTES
            || !PagBankEmailReader::signatureValid($value('timestamp'), $value('nonce'), $value('signature'), $raw)) {
            EmailProcessingLog::writeLimited('auth_failed', 'Lote do navegador recusado: assinatura inválida ou expirada.');
            json_response(['error' => 'Assinatura inválida. Confira se o segredo é igual no CredX e no Apps Script.'], 401);
        }
        [$code, $response] = PagBankEmailReader::receiveBatch($raw, $value('nonce'));
        if ($code === 200) {
            $done = array_values(array_filter(array_column(array_filter($response['results'], static fn (array $r): bool => $r['ok']), 'message_id')));
            // Confirma o recebimento na chamada seguinte, que traz o próximo lote
            $response['next_url'] = $done !== [] ? PagBankEmailReader::fetchUrl($done) : null;
        }
        json_response($response, $code);
    }

    public function confirm(string $id): void
    {
        $this->run((int) $id, static function () use ($id): string {
            PaymentReconciliationService::confirm((int) $id, (int) current_user_id(), !empty($_POST['acknowledge']), trim((string) ($_POST['note'] ?? '')));
            return 'Pagamento confirmado e registrado no caixa.';
        });
    }

    public function reject(string $id): void
    {
        $this->run((int) $id, static function () use ($id): string {
            PaymentReconciliationService::reject((int) $id, (int) current_user_id(), trim((string) ($_POST['note'] ?? '')));
            return 'Conciliação rejeitada. Nada foi lançado no caixa.';
        });
    }

    public function reassess(string $id): void
    {
        $this->run((int) $id, static fn (): string => 'Nova avaliação: ' . self::STATUS[PagBankEmailReader::reassess((int) $id)][0] . '.');
    }

    public function associate(string $id): void
    {
        $this->run((int) $id, static fn (): string => 'Cobrança associada. Situação: '
            . self::STATUS[PaymentReconciliationService::associate((int) $id, (int) ($_POST['charge_id'] ?? 0), (int) current_user_id())][0] . '.');
    }

    private function run(int $id, callable $action): never
    {
        try {
            flash('success', $action());
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            flash('danger', $e->getMessage());
        }
        redirect('/charges/emails/' . $id);
    }
}
