<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Models\InstallmentModel;
use App\Services\PaymentService;

final class InstallmentController extends BaseController
{
    public function index(): void
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        $status = trim((string) ($_GET['status'] ?? 'open'));
        $startDate = trim((string) ($_GET['start_date'] ?? ''));
        $endDate = trim((string) ($_GET['end_date'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $result = InstallmentModel::paginate($search, $status, $startDate ?: null, $endDate ?: null, $page, 20);

        $this->render('installments/index', [
            'pageTitle' => 'Parcelas e Recebimentos — CredX',
            'result'    => $result,
            'search'    => $search,
            'status'    => $status,
            'startDate' => $startDate,
            'endDate'   => $endDate,
        ]);
    }

    public function show(string $id): void
    {
        $inst = InstallmentModel::findDetailed((int) $id);
        if (!$inst) {
            flash('danger', 'Parcela não encontrada.');
            redirect('/installments');
        }

        $pdo = Database::getConnection();
        $payStmt = $pdo->prepare(
            'SELECT p.*, u.name AS user_name
             FROM payments p
             LEFT JOIN users u ON u.id = p.created_by
             WHERE p.installment_id = :id ORDER BY p.id DESC'
        );
        $payStmt->execute(['id' => $inst['id']]);
        $payments = $payStmt->fetchAll();

        $this->render('installments/show', [
            'pageTitle'   => 'Parcela ' . $inst['installment_number'] . ' — ' . $inst['loan_code'] . ' — CredX',
            'installment' => $inst,
            'payments'    => $payments,
        ]);
    }

    public function pay(string $id): void
    {
        $instId = (int) $id;
        $amountCents = cents_from_input($_POST['amount'] ?? '0');
        $method = (string) ($_POST['payment_method'] ?? 'pix');
        $paymentDate = trim((string) ($_POST['payment_date'] ?? date('Y-m-d')));
        $referenceCode = trim((string) ($_POST['reference_code'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        try {
            PaymentService::registerInstallmentPayment(
                $instId,
                $amountCents,
                $method,
                $paymentDate,
                $referenceCode ?: null,
                $notes ?: null
            );
            flash('success', 'Recebimento de ' . money_from_cents($amountCents) . ' registrado no livro de movimentações.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }

        $redirectTo = internal_path($_POST['redirect_to'] ?? null, '/installments/' . $instId);
        redirect($redirectTo);
    }

    public function reversePayment(string $paymentId): void
    {
        $pid = (int) $paymentId;
        $reason = trim((string) ($_POST['reason'] ?? ''));
        $redirectTo = internal_path($_POST['redirect_to'] ?? null, '/installments');

        try {
            PaymentService::reversePayment($pid, $reason);
            flash('success', 'Pagamento estornado contabilmente com sucesso.');
        } catch (\Throwable $e) {
            flash('danger', safe_error($e));
        }

        redirect($redirectTo);
    }
}
