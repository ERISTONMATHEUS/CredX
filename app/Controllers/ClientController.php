<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\CpfValidator;
use App\Helpers\Database;
use App\Models\ClientModel;
use App\Services\AuditService;
use App\Services\FinancialCalculatorService;

final class ClientController extends BaseController
{
    public function index(): void
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        $filter = trim((string) ($_GET['filter'] ?? 'all'));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $result = ClientModel::paginate($search, $filter, $page, 15);

        $this->render('clients/index', [
            'pageTitle' => 'Clientes — CredX',
            'result'    => $result,
            'search'    => $search,
            'filter'    => $filter,
        ]);
    }

    /** Busca do campo Cliente. Usa POST para o CPF não ficar registrado em endereços e logs. */
    public function searchApi(): void
    {
        $found = ClientModel::quickSearch(is_string($_POST['q'] ?? null) ? mb_substr($_POST['q'], 0, 100, 'UTF-8') : '');
        json_response([
            'ok'      => true,
            'more'    => count($found) > ClientModel::SEARCH_LIMIT,
            'clients' => array_map(static fn (array $c): array => [
                'id'       => (int) $c['id'],
                'name'     => $c['full_name'] . (!empty($c['is_demo']) && !str_starts_with($c['full_name'], '[DEMO]') ? ' [DEMO]' : ''),
                'cpf'      => format_cpf($c['cpf']),
                'contract' => $c['loan_code'],
            ], array_slice($found, 0, ClientModel::SEARCH_LIMIT)),
        ]);
    }

    public function create(): void
    {
        $this->render('clients/form', [
            'pageTitle' => 'Novo Cliente — CredX',
            'client'    => null,
            'action'    => url('/clients/store'),
        ]);
    }

    public function store(): void
    {
        $data = $this->extractAndValidate();
        if ($data === null) {
            set_old_input($_POST);
            redirect('/clients/create');
        }

        if (ClientModel::findByCpf($data['cpf']) !== null) {
            flash('danger', 'Já existe um cliente cadastrado com o CPF ' . CpfValidator::format($data['cpf']) . '.');
            set_old_input($_POST);
            redirect('/clients/create');
        }

        $id = ClientModel::create($data);
        AuditService::log('client_created', 'client', $id, "Cliente cadastrado: {$data['full_name']} (CPF " . CpfValidator::format($data['cpf']) . ')');
        flash('success', 'Cliente cadastrado com sucesso.');
        redirect('/clients/' . $id);
    }

    public function show(string $id): void
    {
        $client = ClientModel::find((int) $id);
        if (!$client) {
            flash('danger', 'Cliente não encontrado.');
            redirect('/clients');
        }

        $pdo = Database::getConnection();

        $loansStmt = $pdo->prepare('SELECT * FROM loans WHERE client_id = :id ORDER BY id DESC');
        $loansStmt->execute(['id' => $client['id']]);
        $loans = $loansStmt->fetchAll();

        $payStmt = $pdo->prepare(
            'SELECT p.*, l.loan_code, i.installment_number
             FROM payments p
             INNER JOIN loans l ON l.id = p.loan_id
             LEFT JOIN loan_installments i ON i.id = p.installment_id
             WHERE p.client_id = :id
             ORDER BY p.payment_date DESC, p.id DESC LIMIT 30'
        );
        $payStmt->execute(['id' => $client['id']]);
        $payments = $payStmt->fetchAll();

        // Parcelas abertas / atrasadas do cliente
        $instStmt = $pdo->prepare(
            "SELECT i.*, l.loan_code, l.late_fee_rate, l.daily_late_interest_rate
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             WHERE l.client_id = :id AND l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial')
             ORDER BY i.due_date ASC"
        );
        $instStmt->execute(['id' => $client['id']]);
        $openInstallments = $instStmt->fetchAll();

        $pendingTotalCents = 0;
        $overdueTotalCents = 0;
        $overdueCount = 0;
        foreach ($openInstallments as &$inst) {
            $ch = FinancialCalculatorService::calculateInstallmentCharges($inst, $inst);
            $inst['charges'] = $ch;
            $pendingTotalCents += (int) $ch['total_updated_due_cents'];
            if ($ch['is_overdue']) {
                $overdueTotalCents += (int) $ch['total_updated_due_cents'];
                $overdueCount++;
            }
        }

        $this->render('clients/show', [
            'pageTitle'         => $client['full_name'] . ' — Clientes — CredX',
            'client'            => $client,
            'loans'             => $loans,
            'payments'          => $payments,
            'openInstallments'  => $openInstallments,
            'pendingTotalCents' => $pendingTotalCents,
            'overdueTotalCents' => $overdueTotalCents,
            'overdueCount'      => $overdueCount,
        ]);
    }

    public function edit(string $id): void
    {
        $client = ClientModel::find((int) $id);
        if (!$client) {
            flash('danger', 'Cliente não encontrado.');
            redirect('/clients');
        }

        $this->render('clients/form', [
            'pageTitle' => 'Editar Cliente — CredX',
            'client'    => $client,
            'action'    => url('/clients/' . $client['id'] . '/update'),
        ]);
    }

    public function update(string $id): void
    {
        $clientId = (int) $id;
        $existing = ClientModel::find($clientId);
        if (!$existing) {
            flash('danger', 'Cliente não encontrado.');
            redirect('/clients');
        }

        $data = $this->extractAndValidate();
        if ($data === null) {
            set_old_input($_POST);
            redirect('/clients/' . $clientId . '/edit');
        }

        if (ClientModel::findByCpf($data['cpf'], $clientId) !== null) {
            flash('danger', 'Outro cliente já utiliza o CPF informado.');
            set_old_input($_POST);
            redirect('/clients/' . $clientId . '/edit');
        }

        ClientModel::update($clientId, $data);
        AuditService::log('client_updated', 'client', $clientId, "Cadastro do cliente {$data['full_name']} atualizado", $existing, $data);
        flash('success', 'Cadastro atualizado com sucesso.');
        redirect('/clients/' . $clientId);
    }

    private function extractAndValidate(): ?array
    {
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $cpf = CpfValidator::sanitize((string) ($_POST['cpf'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $state = strtoupper(trim((string) ($_POST['state'] ?? '')));

        if (mb_strlen($fullName, 'UTF-8') < 3) {
            flash('danger', 'Informe o nome completo do cliente.');
            return null;
        }
        if (!CpfValidator::isValid($cpf)) {
            flash('danger', 'O CPF informado é inválido.');
            return null;
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'O e-mail informado é inválido.');
            return null;
        }
        if ($state !== '' && strlen($state) !== 2) {
            flash('danger', 'Informe a sigla UF com 2 letras.');
            return null;
        }

        return [
            'full_name'      => $fullName,
            'cpf'            => $cpf,
            'rg'             => trim((string) ($_POST['rg'] ?? '')),
            'birth_date'     => trim((string) ($_POST['birth_date'] ?? '')),
            'phone'          => trim((string) ($_POST['phone'] ?? '')),
            'whatsapp'       => trim((string) ($_POST['whatsapp'] ?? '')),
            'email'          => $email,
            'cep'            => trim((string) ($_POST['cep'] ?? '')),
            'address'        => trim((string) ($_POST['address'] ?? '')),
            'address_number' => trim((string) ($_POST['address_number'] ?? '')),
            'complement'     => trim((string) ($_POST['complement'] ?? '')),
            'neighborhood'   => trim((string) ($_POST['neighborhood'] ?? '')),
            'city'           => trim((string) ($_POST['city'] ?? '')),
            'state'          => $state,
            'notes'          => trim((string) ($_POST['notes'] ?? '')),
        ];
    }
}
