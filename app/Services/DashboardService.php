<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\Database;

/**
 * Serviço de Indicadores do Dashboard com total independência entre Em Caixa, A Receber e Em Atraso.
 */
final class DashboardService
{
    /**
     * @return array<string, mixed>
     */
    public static function getMetrics(): array
    {
        $pdo = Database::getConnection();
        $today = date('Y-m-d');

        // 1. EM CAIXA (Verde): exclusivamente movimentações realizadas no ledger
        $accounting = LedgerService::getAccountingSummary();
        $inCashCents = $accounting['cash_balance_cents'];

        // 2 & 3. A RECEBER (Amarelo) e EM ATRASO (Vermelho) calculados sem duplicidade
        $openInstallments = $pdo->query(
            "SELECT i.*, l.loan_code, l.late_fee_rate, l.daily_late_interest_rate, l.client_id,
                    c.full_name AS client_name
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE l.status = 'active'
               AND i.status IN ('pending', 'overdue', 'partial')
             ORDER BY i.due_date ASC"
        )->fetchAll();

        $toReceiveCents = 0;
        $overdueCents = 0;
        $overdueCount = 0;
        $upcomingList = [];
        $overdueList = [];
        $expectedInterestCents = 0;

        foreach ($openInstallments as $inst) {
            $charges = FinancialCalculatorService::calculateInstallmentCharges($inst, $inst, $today);
            $expectedInterestCents += (int) $charges['remaining_interest_cents'];

            if ($charges['is_overdue']) {
                $overdueCents += (int) $charges['total_updated_due_cents'];
                $overdueCount++;
                $inst['charges'] = $charges;
                $overdueList[] = $inst;
            } else {
                $toReceiveCents += (int) $charges['base_remaining_cents'];
                $inst['charges'] = $charges;
                if (count($upcomingList) < 8) {
                    $upcomingList[] = $inst;
                }
            }
        }

        // Totais operacionais
        $loanStats = $pdo->query(
            "SELECT
                COALESCE(SUM(CASE WHEN status IN ('active', 'paid_off', 'renegotiated') THEN approved_amount_cents ELSE 0 END), 0) AS total_lent_cents,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_loans_count,
                SUM(CASE WHEN status = 'paid_off' THEN 1 ELSE 0 END) AS finished_loans_count
             FROM loans"
        )->fetch() ?: [];

        $clientsCount = (int) $pdo->query("SELECT COUNT(*) FROM clients WHERE deleted_at IS NULL")->fetchColumn();

        // Resumo de empréstimos ativos
        $activeLoans = $pdo->query(
            "SELECT l.*, c.full_name AS client_name,
                    (SELECT COUNT(*) FROM loan_installments i WHERE i.loan_id = l.id AND i.status = 'paid') AS paid_installments_count,
                    (SELECT MIN(i.due_date) FROM loan_installments i WHERE i.loan_id = l.id AND i.status IN ('pending', 'overdue', 'partial')) AS next_due_date
             FROM loans l
             INNER JOIN clients c ON c.id = l.client_id
             WHERE l.status = 'active'
             ORDER BY l.id DESC
             LIMIT 8"
        )->fetchAll();

        // Atividades recentes
        $recentTransactions = $pdo->query(
            "SELECT * FROM financial_transactions ORDER BY id DESC LIMIT 10"
        )->fetchAll();

        // Dados de gráficos: últimos 6 meses de recebimentos e evolução financeira
        $monthlySeries = self::getMonthlyChartSeries(6);

        return [
            'cards' => [
                'in_cash_cents'             => $inCashCents,
                'to_receive_cents'          => $toReceiveCents,
                'overdue_cents'             => $overdueCents,
                'overdue_count'             => $overdueCount,
                'total_lent_cents'          => (int) ($loanStats['total_lent_cents'] ?? 0),
                'interest_received_cents'   => $accounting['interest_received_cents'],
                'charges_received_cents'    => $accounting['charges_received_cents'],
                'principal_recovered_cents' => $accounting['principal_recovered_cents'],
                'expenses_cents'            => $accounting['expenses_cents'],
                'financial_result_cents'    => $accounting['realized_result_cents'],
                'expected_interest_cents'   => $expectedInterestCents,
                'active_loans_count'        => (int) ($loanStats['active_loans_count'] ?? 0),
                'finished_loans_count'      => (int) ($loanStats['finished_loans_count'] ?? 0),
                'clients_count'             => $clientsCount,
            ],
            'upcoming_installments' => $upcomingList,
            'overdue_installments'  => array_slice($overdueList, 0, 8),
            'active_loans'          => $activeLoans,
            'recent_transactions'   => $recentTransactions,
            'charts'                => $monthlySeries,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function getMonthlyChartSeries(int $months = 6): array
    {
        $pdo = Database::getConnection();
        $labels = [];
        $principalData = [];
        $interestData = [];
        $disbursedData = [];
        $netResultData = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("-{$i} months"));
            $label = date('m/Y', strtotime($ym . '-01'));
            $labels[] = $label;

            $stmt = $pdo->prepare(
                "SELECT
                    COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'principal_receipt'
                        THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS prin,
                    COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) IN ('interest_receipt', 'fine_receipt', 'mora_receipt')
                        THEN (CASE WHEN ft.direction = 'in' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS intr,
                    COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'loan_disbursement'
                        THEN (CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS disb,
                    COALESCE(SUM(CASE WHEN COALESCE(orig.category, ft.category) = 'operational_expense'
                        THEN (CASE WHEN ft.direction = 'out' THEN ft.amount_cents ELSE -ft.amount_cents END) ELSE 0 END), 0) AS exp
                 FROM financial_transactions ft
                 LEFT JOIN financial_transactions orig ON orig.id = ft.related_transaction_id
                 WHERE DATE_FORMAT(ft.occurred_at, '%Y-%m') = :ym"
            );
            $stmt->execute(['ym' => $ym]);
            $row = $stmt->fetch() ?: [];

            $p = round(((int) ($row['prin'] ?? 0)) / 100, 2);
            $j = round(((int) ($row['intr'] ?? 0)) / 100, 2);
            $d = round(((int) ($row['disb'] ?? 0)) / 100, 2);
            $e = round(((int) ($row['exp'] ?? 0)) / 100, 2);

            $principalData[] = $p;
            $interestData[] = $j;
            $disbursedData[] = $d;
            $netResultData[] = round($j - $e, 2);
        }

        return [
            'labels'    => $labels,
            'principal' => $principalData,
            'interest'  => $interestData,
            'disbursed' => $disbursedData,
            'result'    => $netResultData,
        ];
    }
}
