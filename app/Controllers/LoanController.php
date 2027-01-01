<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Models\ClientModel;
use App\Models\InstallmentModel;
use App\Models\LoanModel;
use App\Models\SettingModel;
use App\Services\ContractService;
use App\Services\FinancialCalculatorService;
use App\Services\LedgerService;
use App\Services\PaymentService;
use App\Services\RenegotiationService;

final class LoanController extends BaseController
{
    public function index(): void
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? 'all'));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $result = LoanModel::paginate($search, $status, $page, 15);

        $this->render('loans/index', [
            'pageTitle' => 'Empréstimos — CredX',
            'result'    => $result,
            'search'    => $search,
            'status'    => $status,
        ]);
    }

    public function create(): void
    {
        $clients = ClientModel::allForSelect();
        $settings = SettingModel::all();
        $preClientId = (int) ($_GET['client_id'] ?? 0);

        $this->render('loans/create', [
            'pageTitle'       => 'Novo Empréstimo & Simulador — CredX',
            'clients'         => $clients,
            'settings'        => $settings,
            'preClientId'     => $preClientId,
            'cashBalanceCents'=> LedgerService::getCurrentCashBalanceCents(),
        ]);
    }

    public function simulateApi(): void
    {
        try {
            $principalCents = cents_from_input($_POST['principal'] ?? $_POST['approved_amount'] ?? '0');
            $rate = (float) str_replace(',', '.', (string) ($_POST['interest_rate'] ?? '0'));
            $mode = (string) ($_POST['calculation_mode'] ?? 'price');
            $count = (int) ($_POST['installments_count'] ?? 1);
            $periodicity = (string) ($_POST['periodicity'] ?? 'monthly');
            $customDays = (int) ($_POST['custom_days'] ?? 30);
            $firstDueDate = (string) ($_POST['first_due_date'] ?? date('Y-m-d', strtotime('+1 month')));
            $customInstallment = cents_from_input($_POST['custom_installment'] ?? '0');

            $sim = FinancialCalculatorService::simulate([
                'target_total_cents'       => self::targetTotal(),
                'principal_cents'          => $principalCents,
                'interest_rate'            => $rate,
                'calculation_mode'         => $mode,
                'installments_count'       => $count,
                'periodicity'              => $periodicity,
                'custom_days'              => $customDays,
                'first_due_date'           => $firstDueDate,
                'custom_installment_cents' => $customInstallment > 0 ? $customInstallment : null,
            ]);

            $sim['formatted'] = [
                'principal'      => money_from_cents((int) $sim['principal_cents']),
                'total_interest' => money_from_cents((int) $sim['total_interest_cents']),
                'total_amount'   => money_from_cents((int) $sim['total_amount_cents']),
                'rate'           => number_format((float) $sim['interest_rate'], 2, ',', '.') . '%',
                'total_rate'     => number_format((float) $sim['memory']['summary']['effective_cost_pct'], 2, ',', '.') . '%',
                'first_due_date' => format_date((string) $sim['first_due_date']),
                'maturity_date'  => format_date((string) $sim['maturity_date']),
            ];

            foreach ($sim['installments'] as &$row) {
                $row['due_date_br'] = format_date((string) $row['due_date']);
                $row['principal_br'] = money_from_cents((int) $row['principal_cents']);
                $row['interest_br'] = money_from_cents((int) $row['interest_cents']);
                $row['amount_br'] = money_from_cents((int) $row['amount_cents']);
                $row['balance_after_br'] = money_from_cents((int) $row['balance_after_cents']);
            }

            json_response(['ok' => true, 'simulation' => $sim]);
        } catch (\Throwable $e) {
            json_response(['ok' => false, 'error' => safe_error($e)], 422);
        }
    }

    /** Total que o usuário quer receber, ou null quando os juros foram informados em %. */
    private static function targetTotal(): ?int
    {
        if (($_POST['interest_type'] ?? 'rate') !== 'total') {
            return null;
        }
        $total = cents_from_input($_POST['total_receivable'] ?? '0');
        if ($total <= 0) {
            throw new \InvalidArgumentException('Informe o valor total que deseja receber.');
        }
        return $total;
    }

    public function store(): void
    {
        set_old_input($_POST);

        $clientId = (int) ($_POST['client_id'] ?? 0);
        $approvedCents = cents_from_input($_POST['approved_amount'] ?? '0');

        if ($clientId <= 0 || ClientModel::find($clientId) === null) {
            flash('danger', 'Selecione um cliente válido.');
            redirect('/loans/create');
        }
        if ($approvedCents <= 0) {
            flash('danger', 'Informe o valor do empréstimo maior que zero.');
            redirect('/loans/create');
        }

        try {
            $loanId = LoanModel::createWithSimulation([
                'client_id'                  => $clientId,
                'requested_amount_cents'     => $approvedCents,
                'approved_amount_cents'      => $approvedCents,
                'interest_rate'              => (float) str_replace(',', '.', (string) ($_POST['interest_rate'] ?? '0')),
                'calculation_mode'           => (string) ($_POST['calculation_mode'] ?? 'price'),
                'installments_count'         => (int) ($_POST['installments_count'] ?? 1),
                'periodicity'                => (string) ($_POST['periodicity'] ?? 'monthly'),
                'custom_days'                => (int) ($_POST['custom_days'] ?? 30),
                'contract_date'              => (string) ($_POST['contract_date'] ?? date('Y-m-d')),
                'first_due_date'             => (string) ($_POST['first_due_date'] ?? date('Y-m-d', strtotime('+1 month'))),
                'custom_installment_cents'   => cents_from_input($_POST['custom_installment'] ?? '0') ?: null,
                'target_total_cents'         => self::targetTotal(),
                'late_fee_rate'              => (float) str_replace(',', '.', (string) ($_POST['late_fee_rate'] ?? '0')),
                'daily_late_interest_rate'   => (float) str_replace(',', '.', (string) ($_POST['daily_late_interest_rate'] ?? '0')),
                'early_payoff_discount_rate' => (float) str_replace(',', '.', (string) ($_POST['early_payoff_discount_rate'] ?? '0')),
                'payment_allocation_order'   => (string) ($_POST['payment_allocation_order'] ?? 'fine_mora_interest_principal'),
                'approve_now'                => !empty($_POST['approve_now']),
                'notes'                      => trim((string) ($_POST['notes'] ?? '')),
            ]);

            flash('success', 'Operação registrada com sucesso! Siga as etapas de formalização e liberação.');
            redirect('/loans/' . $loanId);
        } catch (\Throwable $e) {
            flash('danger', 'Erro ao registrar empréstimo: ' . safe_error($e));
            redirect('/loans/create');
        }
    }

    public function show(string $id): void
    {
        $loanId = (int) $id;
        $loan = LoanModel::findDetailed($loanId);
        if (!$loan) {
            flash('danger', 'Empréstimo não encontrado.');
            redirect('/loans');
        }

        $pdo = Database::getConnection();
        $installments = InstallmentModel::forLoan($loanId);

        $payStmt = $pdo->prepare(
            'SELECT p.*, i.installment_number
             FROM payments p
             LEFT JOIN loan_installments i ON i.id = p.installment_id
             WHERE p.loan_id = :id ORDER BY p.id DESC'
        );
        $payStmt->execute(['id' => $loanId]);
        $payments = $payStmt->fetchAll();

        $ctrStmt = $pdo->prepare('SELECT * FROM contracts WHERE loan_id = :id ORDER BY version DESC');
        $ctrStmt->execute(['id' => $loanId]);
        $contracts = $ctrStmt->fetchAll();

        $renegStmt = $pdo->prepare(
            'SELECT r.*, nl.loan_code AS new_loan_code, ol.loan_code AS original_loan_code
             FROM renegotiations r
             INNER JOIN loans nl ON nl.id = r.new_loan_id
             INNER JOIN loans ol ON ol.id = r.original_loan_id
             WHERE r.original_loan_id = :id1 OR r.new_loan_id = :id2 ORDER BY r.id DESC'
        );
        $renegStmt->execute(['id1' => $loanId, 'id2' => $loanId]);
        $renegotiations = $renegStmt->fetchAll();

        $earlyQuote = null;
        if ($loan['status'] === 'active') {
            $earlyQuote = FinancialCalculatorService::simulateEarlyPayoff($loan, $installments);
        }

        $this->render('loans/show', [
            'pageTitle'        => $loan['loan_code'] . ' — Empréstimos — CredX',
            'loan'             => $loan,
            'installments'     => $installments,
            'payments'         => $payments,
            'contracts'        => $contracts,
            'renegotiations'   => $renegotiations,
            'earlyQuote'       => $earlyQuote,
            'cashBalanceCents' => LedgerService::getCurrentCashBalanceCents(),
            'memory'           => json_decode((string) ($loan['calculation_memory_json'] ?? '{}'), true) ?: [],
        ]);
    }

    public function approve(string $id): void
    {
        try {
            LoanModel::approve((int) $id);
            flash('success', 'Empréstimo aprovado e parcelas geradas.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }
        redirect('/loans/' . (int) $id);
    }

    public function formalize(string $id): void
    {
        try {
            LoanModel::formalize((int) $id);
            flash('success', 'Contrato gerado e operação formalizada! Agora você pode registrar a liberação do dinheiro.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }
        redirect('/loans/' . (int) $id);
    }

    public function disburse(string $id): void
    {
        try {
            LoanModel::disburse(
                (int) $id,
                trim((string) ($_POST['disbursement_date'] ?? '')),
                trim((string) ($_POST['notes'] ?? ''))
            );
            flash('success', 'Liberação financeira registrada no caixa e contrato ativado.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }
        redirect('/loans/' . (int) $id);
    }

    public function generateContract(string $id): void
    {
        try {
            $contractId = ContractService::generateForLoan((int) $id);
            flash('success', 'Nova versão de contrato gerada com sucesso.');
            redirect('/contracts/' . $contractId);
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
            redirect('/loans/' . (int) $id);
        }
    }

    public function earlyPayoffSimulate(string $id): void
    {
        $loan = LoanModel::findDetailed((int) $id);
        if (!$loan || $loan['status'] !== 'active') {
            json_response(['ok' => false, 'error' => 'Empréstimo não está ativo.'], 422);
        }
        $discountRate = isset($_POST['discount_rate'])
            ? (float) str_replace(',', '.', (string) $_POST['discount_rate'])
            : (float) $loan['early_payoff_discount_rate'];
        $refDate = trim((string) ($_POST['payment_date'] ?? date('Y-m-d')));

        try {
            $installments = InstallmentModel::forLoan((int) $id);
            $quote = FinancialCalculatorService::simulateEarlyPayoff($loan, $installments, $discountRate, $refDate);
            $quote['formatted'] = [
                'remaining_principal' => money_from_cents((int) $quote['remaining_principal_cents']),
                'payable_interest'    => money_from_cents((int) $quote['payable_interest_cents']),
                'future_interest'     => money_from_cents((int) $quote['future_interest_cents']),
                'discount'            => money_from_cents((int) $quote['discount_cents']),
                'fine'                => money_from_cents((int) $quote['fine_cents']),
                'mora'                => money_from_cents((int) $quote['mora_cents']),
                'payoff_total'        => money_from_cents((int) $quote['payoff_total_cents']),
            ];
            json_response(['ok' => true, 'quote' => $quote]);
        } catch (\Throwable $e) {
            json_response(['ok' => false, 'error' => safe_error($e)], 422);
        }
    }

    public function earlyPayoffConfirm(string $id): void
    {
        try {
            $discountRate = (float) str_replace(',', '.', (string) ($_POST['discount_rate'] ?? '0'));
            $method = (string) ($_POST['payment_method'] ?? 'pix');
            $paymentDate = trim((string) ($_POST['payment_date'] ?? date('Y-m-d')));
            $refCode = trim((string) ($_POST['reference_code'] ?? ''));
            $notes = trim((string) ($_POST['notes'] ?? ''));

            PaymentService::executeEarlyPayoff((int) $id, $discountRate, $method, $paymentDate, $refCode, $notes);
            flash('success', 'Quitação antecipada confirmada e empréstimo finalizado com sucesso.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }
        redirect('/loans/' . (int) $id);
    }

    public function renegotiateForm(string $id): void
    {
        $loan = LoanModel::findDetailed((int) $id);
        if (!$loan || $loan['status'] !== 'active') {
            flash('danger', 'Somente empréstimos ativos podem ser renegociados.');
            redirect('/loans/' . (int) $id);
        }

        $installments = InstallmentModel::forLoan((int) $id);
        $debt = RenegotiationService::calculateCurrentDebt($loan, $installments);

        $this->render('loans/renegotiate', [
            'pageTitle' => 'Renegociação ' . $loan['loan_code'] . ' — CredX',
            'loan'      => $loan,
            'debt'      => $debt,
        ]);
    }

    public function renegotiateStore(string $id): void
    {
        try {
            $newLoanId = RenegotiationService::execute(
                originalLoanId: (int) $id,
                discountCents: cents_from_input($_POST['discount_amount'] ?? '0'),
                entryPaymentCents: cents_from_input($_POST['entry_amount'] ?? '0'),
                entryPaymentMethod: (string) ($_POST['entry_payment_method'] ?? 'pix'),
                newInterestRate: (float) str_replace(',', '.', (string) ($_POST['interest_rate'] ?? '0')),
                newMode: (string) ($_POST['calculation_mode'] ?? 'price'),
                newInstallmentsCount: (int) ($_POST['installments_count'] ?? 1),
                newPeriodicity: (string) ($_POST['periodicity'] ?? 'monthly'),
                newCustomDays: (int) ($_POST['custom_days'] ?? 30),
                newFirstDueDate: (string) ($_POST['first_due_date'] ?? date('Y-m-d', strtotime('+1 month'))),
                justification: (string) ($_POST['justification'] ?? ''),
                lateFeeRate: (float) str_replace(',', '.', (string) ($_POST['late_fee_rate'] ?? '0')),
                dailyMoraRate: (float) str_replace(',', '.', (string) ($_POST['daily_late_interest_rate'] ?? '0')),
                earlyDiscountRate: (float) str_replace(',', '.', (string) ($_POST['early_payoff_discount_rate'] ?? '0')),
                allocationOrder: (string) ($_POST['payment_allocation_order'] ?? 'fine_mora_interest_principal')
            );
            flash('success', 'Renegociação concluída! Histórico anterior preservado e novo contrato ativado.');
            redirect('/loans/' . $newLoanId);
        } catch (\Throwable $e) {
            flash('danger', 'Erro na renegociação: ' . safe_error($e));
            redirect('/loans/' . (int) $id . '/renegotiate');
        }
    }

    public function cancel(string $id): void
    {
        try {
            LoanModel::cancel((int) $id, (string) ($_POST['reason'] ?? ''));
            flash('success', 'Empréstimo cancelado.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }
        redirect('/loans/' . (int) $id);
    }
}
