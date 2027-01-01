<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Helpers\SimplePdf;
use App\Services\FinancialCalculatorService;
use App\Services\LedgerService;

final class ReportController extends BaseController
{
    public function index(): void
    {
        $type = trim((string) ($_GET['type'] ?? 'active_loans'));
        $startDate = trim((string) ($_GET['start_date'] ?? date('Y-m-01')));
        $endDate = trim((string) ($_GET['end_date'] ?? date('Y-m-d')));
        $export = trim((string) ($_GET['export'] ?? ''));

        $report = $this->buildReport($type, $startDate, $endDate);

        if ($export === 'csv') {
            $this->exportCsv($report);
        } elseif ($export === 'pdf') {
            $this->exportPdf($report);
        }

        $this->render('reports/index', [
            'pageTitle' => 'Relatórios Gerenciais — CredX',
            'type'      => $type,
            'startDate' => $startDate,
            'endDate'   => $endDate,
            'report'    => $report,
        ]);
    }

    private function buildReport(string $type, string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $today = date('Y-m-d');

        return match ($type) {
            'finished_loans' => $this->reportLoansByStatus('paid_off', 'Empréstimos Finalizados (Quitados)', $startDate, $endDate),
            'lent_amounts'   => $this->reportLentAmounts($startDate, $endDate),
            'received_amounts' => $this->reportPayments($startDate, $endDate, false),
            'interest_received' => $this->reportPayments($startDate, $endDate, true),
            'upcoming_installments' => $this->reportInstallments('upcoming', 'Parcelas a Vencer', $startDate, $endDate, $today),
            'overdue_installments' => $this->reportInstallments('overdue', 'Parcelas Atrasadas', $startDate, $endDate, $today),
            'defaulting_clients' => $this->reportDefaultingClients($today),
            'cashflow'       => $this->reportCashflow($startDate, $endDate),
            'financial_result' => $this->reportFinancialResult($startDate, $endDate),
            'renegotiations' => $this->reportRenegotiations($startDate, $endDate),
            default          => $this->reportLoansByStatus('active', 'Empréstimos Ativos', $startDate, $endDate),
        };
    }

    /** Na tela o CPF aparece mascarado; no arquivo exportado, completo. */
    private function cpf(?string $cpf): string
    {
        return in_array(trim((string) ($_GET['export'] ?? '')), ['csv', 'pdf'], true) ? format_cpf($cpf) : mask_cpf($cpf);
    }

    private function reportLoansByStatus(string $status, string $title, string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT l.*, c.full_name, c.cpf
             FROM loans l INNER JOIN clients c ON c.id = l.client_id
             WHERE l.status = :st AND l.contract_date BETWEEN :sd AND :ed
             ORDER BY l.contract_date DESC, l.id DESC'
        );
        $stmt->execute(['st' => $status, 'sd' => $startDate, 'ed' => $endDate]);
        $rows = [];
        $sum = 0;
        foreach ($stmt->fetchAll() as $r) {
            $sum += (int) $r['approved_amount_cents'];
            $rows[] = [
                $r['loan_code'],
                $r['full_name'],
                $this->cpf($r['cpf']),
                format_date($r['contract_date']),
                calculation_mode_label($r['calculation_mode']),
                (string) $r['installments_count'] . 'x',
                money_from_cents((int) $r['approved_amount_cents']),
            ];
        }
        return [
            'title'   => $title,
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Contrato', 'Cliente', 'CPF', 'Data', 'Modalidade', 'Parcelas', 'Principal'],
            'widths'  => [72, 130, 82, 58, 70, 38, 61],
            'rows'    => $rows,
            'summary' => 'Total de contratos: ' . count($rows) . ' | Principal somado: ' . money_from_cents($sum),
        ];
    }

    private function reportLentAmounts(string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT l.*, c.full_name
             FROM loans l INNER JOIN clients c ON c.id = l.client_id
             WHERE l.disbursed_at IS NOT NULL AND DATE(l.disbursed_at) BETWEEN :sd AND :ed
             ORDER BY l.disbursed_at DESC"
        );
        $stmt->execute(['sd' => $startDate, 'ed' => $endDate]);
        $rows = [];
        $sum = 0;
        foreach ($stmt->fetchAll() as $r) {
            $sum += (int) $r['approved_amount_cents'];
            $rows[] = [
                $r['loan_code'],
                $r['full_name'],
                format_datetime($r['disbursed_at']),
                loan_status_label($r['status'])[0],
                format_percent($r['interest_rate'], 2),
                money_from_cents((int) $r['approved_amount_cents']),
            ];
        }
        return [
            'title'   => 'Valores Emprestados (Liberações)',
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Contrato', 'Cliente', 'Liberação', 'Situação', 'Taxa', 'Valor Liberado'],
            'widths'  => [80, 145, 85, 65, 55, 81],
            'rows'    => $rows,
            'summary' => 'Operações liberadas: ' . count($rows) . ' | Total liberado: ' . money_from_cents($sum),
        ];
    }

    private function reportPayments(string $startDate, string $endDate, bool $onlyInterest): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT p.*, l.loan_code, c.full_name
             FROM payments p
             INNER JOIN loans l ON l.id = p.loan_id
             INNER JOIN clients c ON c.id = p.client_id
             WHERE p.status = 'confirmed' AND DATE(p.payment_date) BETWEEN :sd AND :ed
             ORDER BY p.payment_date DESC"
        );
        $stmt->execute(['sd' => $startDate, 'ed' => $endDate]);
        $rows = [];
        $sumTotal = 0;
        $sumInterest = 0;
        $sumCharges = 0;
        foreach ($stmt->fetchAll() as $r) {
            $int = (int) $r['allocated_interest_cents'];
            $chg = (int) $r['allocated_fine_cents'] + (int) $r['allocated_mora_cents'];
            if ($onlyInterest && ($int + $chg) === 0) {
                continue;
            }
            $sumTotal += (int) $r['amount_cents'];
            $sumInterest += $int;
            $sumCharges += $chg;
            $rows[] = [
                $r['payment_code'],
                $r['loan_code'],
                $r['full_name'],
                format_datetime($r['payment_date']),
                money_from_cents((int) $r['allocated_principal_cents']),
                money_from_cents($int),
                money_from_cents($chg),
                money_from_cents((int) $r['amount_cents']),
            ];
        }
        return [
            'title'   => $onlyInterest ? 'Juros e Encargos Recebidos' : 'Valores Recebidos no Período',
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Código', 'Contrato', 'Cliente', 'Data', 'Principal', 'Juros', 'Encargos', 'Total'],
            'widths'  => [68, 62, 102, 68, 53, 52, 52, 54],
            'rows'    => $rows,
            'summary' => sprintf(
                'Recebimentos: %d | Total: %s | Juros: %s | Encargos: %s',
                count($rows),
                money_from_cents($sumTotal),
                money_from_cents($sumInterest),
                money_from_cents($sumCharges)
            ),
        ];
    }

    private function reportInstallments(string $kind, string $title, string $startDate, string $endDate, string $today): array
    {
        $pdo = Database::getConnection();
        $cond = $kind === 'overdue'
            ? "l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial') AND i.due_date < :today"
            : "l.status = 'active' AND i.status IN ('pending', 'partial') AND i.due_date >= :today AND i.due_date BETWEEN :sd AND :ed";
        $params = ['today' => $today];
        if ($kind !== 'overdue') {
            $params['sd'] = $startDate;
            $params['ed'] = $endDate;
        }

        $stmt = $pdo->prepare(
            "SELECT i.*, l.loan_code, l.installments_count, l.late_fee_rate, l.daily_late_interest_rate, c.full_name
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE {$cond}
             ORDER BY i.due_date ASC"
        );
        $stmt->execute($params);
        $rows = [];
        $sumDue = 0;
        foreach ($stmt->fetchAll() as $r) {
            $ch = FinancialCalculatorService::calculateInstallmentCharges($r, $r, $today);
            $dueNow = (int) $ch['total_updated_due_cents'];
            $sumDue += $dueNow;
            $rows[] = [
                $r['loan_code'],
                $r['full_name'],
                $r['installment_number'] . '/' . $r['installments_count'],
                format_date($r['due_date']),
                (string) $ch['days_overdue'] . 'd',
                money_from_cents((int) $ch['base_remaining_cents']),
                money_from_cents((int) $ch['remaining_fine_cents'] + (int) $ch['remaining_mora_cents']),
                money_from_cents($dueNow),
            ];
        }
        return [
            'title'   => $title,
            'period'  => $kind === 'overdue' ? 'Posição em ' . format_date($today) : format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Contrato', 'Cliente', 'Parc.', 'Vencimento', 'Atraso', 'Base Pend.', 'Encargos', 'Atualizado'],
            'widths'  => [68, 125, 36, 62, 36, 60, 56, 68],
            'rows'    => $rows,
            'summary' => 'Quantidade: ' . count($rows) . ' parcelas | Total pendente atualizado: ' . money_from_cents($sumDue),
        ];
    }

    private function reportDefaultingClients(string $today): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT i.*, l.loan_code, l.late_fee_rate, l.daily_late_interest_rate,
                    c.id AS cid, c.full_name, c.cpf, c.whatsapp, c.phone
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial') AND i.due_date < :today
             ORDER BY c.full_name ASC, i.due_date ASC"
        );
        $stmt->execute(['today' => $today]);

        $byClient = [];
        foreach ($stmt->fetchAll() as $r) {
            $cid = (int) $r['cid'];
            $ch = FinancialCalculatorService::calculateInstallmentCharges($r, $r, $today);
            if (!isset($byClient[$cid])) {
                $byClient[$cid] = [
                    'name'     => $r['full_name'],
                    'cpf'      => $this->cpf($r['cpf']),
                    'contact'  => $r['whatsapp'] ?: $r['phone'] ?: '—',
                    'count'    => 0,
                    'max_days' => 0,
                    'total'    => 0,
                ];
            }
            $byClient[$cid]['count']++;
            $byClient[$cid]['max_days'] = max($byClient[$cid]['max_days'], (int) $ch['days_overdue']);
            $byClient[$cid]['total'] += (int) $ch['total_updated_due_cents'];
        }

        $rows = [];
        $grand = 0;
        foreach ($byClient as $c) {
            $grand += $c['total'];
            $rows[] = [
                $c['name'],
                $c['cpf'],
                $c['contact'],
                (string) $c['count'],
                $c['max_days'] . ' dias',
                money_from_cents($c['total']),
            ];
        }
        return [
            'title'   => 'Clientes Inadimplentes',
            'period'  => 'Posição em ' . format_date($today),
            'headers' => ['Cliente', 'CPF', 'Contato', 'Parc. Atras.', 'Maior Atraso', 'Saldo Atualizado'],
            'widths'  => [145, 85, 85, 55, 62, 79],
            'rows'    => $rows,
            'summary' => 'Clientes inadimplentes: ' . count($rows) . ' | Soma total em atraso: ' . money_from_cents($grand),
        ];
    }

    private function reportCashflow(string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT * FROM financial_transactions
             WHERE DATE(occurred_at) BETWEEN :sd AND :ed
             ORDER BY id DESC"
        );
        $stmt->execute(['sd' => $startDate, 'ed' => $endDate]);
        $rows = [];
        $inSum = 0;
        $outSum = 0;
        foreach ($stmt->fetchAll() as $r) {
            if ($r['direction'] === 'in') {
                $inSum += (int) $r['amount_cents'];
            } else {
                $outSum += (int) $r['amount_cents'];
            }
            $rows[] = [
                $r['tx_code'],
                format_datetime($r['occurred_at']),
                tx_category_label($r['category']),
                $r['direction'] === 'in' ? 'Entrada' : 'Saída',
                $r['description'],
                money_from_cents((int) $r['amount_cents']),
                money_from_cents((int) $r['balance_after_cents']),
            ];
        }
        return [
            'title'   => 'Fluxo de Caixa Detalhado (Ledger)',
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Código', 'Data/Hora', 'Categoria', 'Tipo', 'Descrição', 'Valor', 'Saldo'],
            'widths'  => [68, 68, 80, 40, 135, 58, 62],
            'rows'    => $rows,
            'summary' => sprintf('Entradas: %s | Saídas: %s | Saldo líquido período: %s', money_from_cents($inSum), money_from_cents($outSum), money_from_cents($inSum - $outSum)),
        ];
    }

    private function reportFinancialResult(string $startDate, string $endDate): array
    {
        $acc = LedgerService::getAccountingSummary($startDate, $endDate);
        $rows = [
            ['Capital Integralizado / Aportes', 'Entrada Patrimonial', money_from_cents($acc['capital_contributed_cents'])],
            ['Retiradas de Capital', 'Saída Patrimonial', money_from_cents($acc['capital_withdrawn_cents'])],
            ['Principal Emprestado (Liberações)', 'Investimento Operacional', money_from_cents($acc['disbursed_cents'])],
            ['Principal Recuperado', 'Retorno de Capital (não é lucro)', money_from_cents($acc['principal_recovered_cents'])],
            ['Juros Efetivamente Recebidos', 'Receita Realizada', money_from_cents($acc['interest_received_cents'])],
            ['Multas Recebidas', 'Receita Realizada', money_from_cents($acc['fines_received_cents'])],
            ['Juros de Mora Recebidos', 'Receita Realizada', money_from_cents($acc['mora_received_cents'])],
            ['Despesas Operacionais', 'Despesa Realizada', money_from_cents($acc['expenses_cents'])],
            ['RESULTADO FINANCEIRO REALIZADO (Juros + Encargos - Despesas)', 'Lucro / Prejuízo Realizado', money_from_cents($acc['realized_result_cents'])],
        ];
        return [
            'title'   => 'Demonstração de Resultado Financeiro (Regime de Caixa Realizado)',
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Rubrica Contábil', 'Natureza', 'Valor no Período'],
            'widths'  => [240, 155, 116],
            'rows'    => $rows,
            'summary' => 'Saldo disponível atual em caixa: ' . money_from_cents($acc['cash_balance_cents']),
        ];
    }

    private function reportRenegotiations(string $startDate, string $endDate): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT r.*, ol.loan_code AS old_code, nl.loan_code AS new_code, c.full_name
             FROM renegotiations r
             INNER JOIN loans ol ON ol.id = r.original_loan_id
             INNER JOIN loans nl ON nl.id = r.new_loan_id
             INNER JOIN clients c ON c.id = r.client_id
             WHERE DATE(r.created_at) BETWEEN :sd AND :ed
             ORDER BY r.id DESC'
        );
        $stmt->execute(['sd' => $startDate, 'ed' => $endDate]);
        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $rows[] = [
                $r['renegotiation_code'],
                format_date($r['created_at']),
                $r['full_name'],
                $r['old_code'] . ' -> ' . $r['new_code'],
                money_from_cents((int) $r['total_debt_cents']),
                money_from_cents((int) $r['entry_payment_cents']),
                money_from_cents((int) $r['new_principal_cents']),
            ];
        }
        return [
            'title'   => 'Histórico de Renegociações',
            'period'  => format_date($startDate) . ' a ' . format_date($endDate),
            'headers' => ['Código', 'Data', 'Cliente', 'Origem -> Destino', 'Dívida Líq.', 'Entrada', 'Novo Princ.'],
            'widths'  => [68, 56, 120, 95, 58, 56, 58],
            'rows'    => $rows,
            'summary' => 'Total de renegociações no período: ' . count($rows),
        ];
    }

    private function exportCsv(array $report): never
    {
        $filename = 'credx-relatorio-' . date('Ymd-His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        // BOM UTF-8 para abrir com acentuação correta no Excel
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, [$report['title'], $report['period']], ';');
        fputcsv($out, $report['headers'], ';');
        foreach ($report['rows'] as $row) {
            fputcsv($out, $row, ';');
        }
        fputcsv($out, [$report['summary']], ';');
        fclose($out);
        exit;
    }

    private function exportPdf(array $report): never
    {
        $pdf = new SimplePdf($report['title']);
        $pdf->addHeaderBanner('CredX ERP Financeiro', $report['title'] . ' | Periodo: ' . $report['period']);
        $pdf->addTable($report['headers'], $report['rows'], $report['widths'], 8.0);
        $pdf->addParagraph($report['summary'], 9.5, true);

        $binary = $pdf->output();
        $filename = 'credx-relatorio-' . date('Ymd-His') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($binary));
        echo $binary;
        exit;
    }
}
