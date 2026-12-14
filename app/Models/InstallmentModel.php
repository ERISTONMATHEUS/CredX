<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Services\FinancialCalculatorService;
use PDO;

final class InstallmentModel
{
    public static function paginate(string $search = '', string $status = 'open', ?string $startDate = null, ?string $endDate = null, int $page = 1, int $perPage = 20): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $perPage);
        $where = ["l.status IN ('active', 'paid_off', 'renegotiated')"];
        $params = [];

        if ($search !== '') {
            $where[] = '(l.loan_code LIKE :q1 OR c.full_name LIKE :q2 OR c.cpf LIKE :q3)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
            $digits = only_digits($search);
            $params['q3'] = '%' . ($digits !== '' ? $digits : $search) . '%';
        }

        if ($status === 'open') {
            $where[] = "l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial')";
        } elseif ($status === 'overdue') {
            $where[] = "l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial') AND i.due_date < CURDATE()";
        } elseif ($status === 'upcoming') {
            $where[] = "l.status = 'active' AND i.status IN ('pending', 'partial') AND i.due_date >= CURDATE()";
        } elseif ($status !== 'all' && $status !== '') {
            $where[] = 'i.status = :st';
            $params['st'] = $status;
        }

        if ($startDate) {
            $where[] = 'i.due_date >= :sdate';
            $params['sdate'] = $startDate;
        }
        if ($endDate) {
            $where[] = 'i.due_date <= :edate';
            $params['edate'] = $endDate;
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE {$whereSql}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT i.*, l.loan_code, l.installments_count, l.late_fee_rate, l.daily_late_interest_rate,
                   l.payment_allocation_order, l.status AS loan_status,
                   c.id AS client_id, c.full_name AS client_name, c.cpf AS client_cpf
            FROM loan_installments i
            INNER JOIN loans l ON l.id = i.loan_id
            INNER JOIN clients c ON c.id = l.client_id
            WHERE {$whereSql}
            ORDER BY CASE WHEN i.status IN ('pending', 'overdue', 'partial') THEN 0 ELSE 1 END, i.due_date ASC, i.id ASC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['charges'] = FinancialCalculatorService::calculateInstallmentCharges($row, $row);
        }

        return [
            'items'       => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public static function forLoan(int $loanId): array
    {
        $pdo = Database::getConnection();
        $loanStmt = $pdo->prepare('SELECT * FROM loans WHERE id = :id LIMIT 1');
        $loanStmt->execute(['id' => $loanId]);
        $loan = $loanStmt->fetch();
        if (!$loan) {
            return [];
        }

        $stmt = $pdo->prepare('SELECT * FROM loan_installments WHERE loan_id = :id ORDER BY installment_number ASC');
        $stmt->execute(['id' => $loanId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['charges'] = FinancialCalculatorService::calculateInstallmentCharges($row, $loan);
        }
        return $rows;
    }

    public static function findDetailed(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT i.*, l.loan_code, l.installments_count, l.late_fee_rate, l.daily_late_interest_rate,
                    l.payment_allocation_order, l.status AS loan_status,
                    c.id AS client_id, c.full_name AS client_name, c.cpf AS client_cpf
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             INNER JOIN clients c ON c.id = l.client_id
             WHERE i.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $row['charges'] = FinancialCalculatorService::calculateInstallmentCharges($row, $row);
        return $row;
    }
}
