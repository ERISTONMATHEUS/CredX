<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Services\ContractService;

final class ContractController extends BaseController
{
    public function index(): void
    {
        $pdo = Database::getConnection();
        $search = trim((string) ($_GET['q'] ?? ''));
        $where = '1=1';
        $params = [];
        if ($search !== '') {
            $where = '(ct.contract_code LIKE :q1 OR l.loan_code LIKE :q2 OR cl.full_name LIKE :q3)';
            $params = ['q1' => "%{$search}%", 'q2' => "%{$search}%", 'q3' => "%{$search}%"];
        }

        $stmt = $pdo->prepare(
            "SELECT ct.*, l.loan_code, l.approved_amount_cents, l.status AS loan_status,
                    cl.full_name AS client_name, cl.cpf AS client_cpf
             FROM contracts ct
             INNER JOIN loans l ON l.id = ct.loan_id
             INNER JOIN clients cl ON cl.id = ct.client_id
             WHERE {$where}
             ORDER BY ct.id DESC LIMIT 100"
        );
        $stmt->execute($params);

        $this->render('contracts/index', [
            'pageTitle' => 'Contratos — CredX',
            'contracts' => $stmt->fetchAll(),
            'search'    => $search,
        ]);
    }

    public function show(string $id): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT ct.*, l.loan_code, l.status AS loan_status, cl.full_name AS client_name
             FROM contracts ct
             INNER JOIN loans l ON l.id = ct.loan_id
             INNER JOIN clients cl ON cl.id = ct.client_id
             WHERE ct.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => (int) $id]);
        $contract = $stmt->fetch();

        if (!$contract) {
            flash('danger', 'Contrato não encontrado.');
            redirect('/contracts');
        }

        $this->render('contracts/show', [
            'pageTitle' => $contract['contract_code'] . ' — Contratos — CredX',
            'contract'  => $contract,
            'clauses'   => json_decode((string) $contract['clauses_json'], true) ?: [],
        ]);
    }

    public function downloadPdf(string $id): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM contracts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => (int) $id]);
        $contract = $stmt->fetch();

        if (!$contract) {
            flash('danger', 'Contrato não encontrado.');
            redirect('/contracts');
        }

        $pdfDir = (string) app_config('paths.contracts', dirname(__DIR__, 2) . '/storage/contracts');
        $safeFile = basename((string) $contract['pdf_path']);
        $fullPath = $pdfDir . '/' . $safeFile;

        if ($safeFile === '' || !is_file($fullPath)) {
            // Regera caso o arquivo físico tenha sido removido
            $newId = ContractService::generateForLoan((int) $contract['loan_id'], json_decode((string) $contract['clauses_json'], true) ?: null);
            $stmt->execute(['id' => $newId]);
            $contract = $stmt->fetch();
            $safeFile = basename((string) $contract['pdf_path']);
            $fullPath = $pdfDir . '/' . $safeFile;
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $safeFile . '"');
        header('Content-Length: ' . filesize($fullPath));
        header('Cache-Control: private, max-age=0, must-revalidate');
        readfile($fullPath);
        exit;
    }

    public function regenerate(string $loanId): void
    {
        $rawClauses = trim((string) ($_POST['clauses_text'] ?? ''));
        $clauses = null;
        if ($rawClauses !== '') {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rawClauses) ?: [])));
            if ($lines !== []) {
                $clauses = $lines;
            }
        }

        try {
            $contractId = ContractService::generateForLoan((int) $loanId, $clauses);
            flash('success', 'Nova versão de contrato gerada e salva em PDF.');
            redirect('/contracts/' . $contractId);
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('/loans/' . (int) $loanId);
        }
    }
}
