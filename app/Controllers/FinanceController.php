<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use App\Services\AuditService;
use App\Services\LedgerService;
use PDO;

final class FinanceController extends BaseController
{
    public function index(): void
    {
        $pdo = Database::getConnection();
        $category = trim((string) ($_GET['category'] ?? 'all'));
        $direction = trim((string) ($_GET['direction'] ?? 'all'));
        $startDate = trim((string) ($_GET['start_date'] ?? ''));
        $endDate = trim((string) ($_GET['end_date'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 25;
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];
        if ($category !== '' && $category !== 'all') {
            $where[] = 'ft.category = :cat';
            $params['cat'] = $category;
        }
        if (in_array($direction, ['in', 'out'], true)) {
            $where[] = 'ft.direction = :dir';
            $params['dir'] = $direction;
        }
        if ($startDate !== '') {
            $where[] = 'DATE(ft.occurred_at) >= :sdate';
            $params['sdate'] = $startDate;
        }
        if ($endDate !== '') {
            $where[] = 'DATE(ft.occurred_at) <= :edate';
            $params['edate'] = $endDate;
        }

        $whereSql = implode(' AND ', $where);
        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM financial_transactions ft WHERE {$whereSql}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $sql = "
            SELECT ft.*, u.name AS user_name, l.loan_code,
                   (SELECT COUNT(*) FROM financial_transactions rev WHERE rev.related_transaction_id = ft.id AND rev.category = 'reversal') AS is_reversed
            FROM financial_transactions ft
            LEFT JOIN users u ON u.id = ft.created_by
            LEFT JOIN loans l ON l.id = ft.loan_id
            WHERE {$whereSql}
            ORDER BY ft.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $summary = LedgerService::getAccountingSummary($startDate ?: null, $endDate ?: null);

        // Juros previstos em aberto
        $expectedInterest = (int) $pdo->query(
            "SELECT COALESCE(SUM(GREATEST(0, i.interest_cents - i.paid_interest_cents - i.discount_cents)), 0)
             FROM loan_installments i
             INNER JOIN loans l ON l.id = i.loan_id
             WHERE l.status = 'active' AND i.status IN ('pending', 'overdue', 'partial')"
        )->fetchColumn();

        $this->render('finance/index', [
            'pageTitle'        => 'Financeiro e Fluxo de Caixa — CredX',
            'summary'          => $summary,
            'expectedInterest' => $expectedInterest,
            'transactions'     => $stmt->fetchAll(),
            'total'            => $total,
            'page'             => $page,
            'totalPages'       => max(1, (int) ceil($total / $perPage)),
            'category'         => $category,
            'direction'        => $direction,
            'startDate'        => $startDate,
            'endDate'          => $endDate,
        ]);
    }

    public function storeEntry(): void
    {
        $type = (string) ($_POST['entry_type'] ?? '');
        $amountCents = cents_from_input($_POST['amount'] ?? '0');
        $description = trim((string) ($_POST['description'] ?? ''));
        $justification = trim((string) ($_POST['justification'] ?? ''));
        $occurredAt = trim((string) ($_POST['occurred_at'] ?? date('Y-m-d')));
        $occurredDateTime = strlen($occurredAt) === 10 ? $occurredAt . ' ' . date('H:i:s') : $occurredAt;

        if ($amountCents <= 0 || $description === '') {
            flash('danger', 'Informe um valor positivo e uma descrição válida.');
            redirect('/finance');
        }

        try {
            if ($type === 'initial_capital' || $type === 'capital_injection') {
                LedgerService::record(
                    category: $type,
                    direction: 'in',
                    amountCents: $amountCents,
                    originLabel: trim((string) ($_POST['origin_label'] ?? 'Sócio / Administrador')) ?: 'Sócio / Administrador',
                    destinationLabel: 'Caixa CredX',
                    description: $description,
                    justification: $justification ?: 'Movimentação de capital próprio',
                    occurredAt: $occurredDateTime
                );
                AuditService::log('capital_entry', 'financial_transaction', null, "{$description}: " . money_from_cents($amountCents));
                flash('success', 'Entrada de capital registrada com sucesso.');
            } elseif ($type === 'capital_withdrawal') {
                LedgerService::record(
                    category: 'capital_withdrawal',
                    direction: 'out',
                    amountCents: $amountCents,
                    originLabel: 'Caixa CredX',
                    destinationLabel: trim((string) ($_POST['destination_label'] ?? 'Sócio / Administrador')) ?: 'Sócio / Administrador',
                    description: $description,
                    justification: $justification ?: 'Retirada de capital autorizada',
                    occurredAt: $occurredDateTime
                );
                AuditService::log('capital_withdrawal', 'financial_transaction', null, "{$description}: " . money_from_cents($amountCents));
                flash('success', 'Retirada de capital registrada no caixa.');
            } elseif ($type === 'operational_expense') {
                $expCategory = trim((string) ($_POST['expense_category'] ?? 'Operacional')) ?: 'Operacional';
                $supplier = trim((string) ($_POST['supplier'] ?? ''));
                $method = (string) ($_POST['payment_method'] ?? 'pix');

                Database::transaction(static function (PDO $pdo) use ($expCategory, $description, $amountCents, $occurredAt, $occurredDateTime, $method, $supplier, $justification): void {
                    $expCode = 'DES-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $stmt = $pdo->prepare(
                        'INSERT INTO expenses (expense_code, category, description, amount_cents, expense_date, payment_method, supplier, notes, status, created_by)
                         VALUES (:code, :cat, :desc, :amt, :dt, :method, :sup, :notes, "confirmed", :uid)'
                    );
                    $stmt->execute([
                        'code'   => $expCode,
                        'cat'    => $expCategory,
                        'desc'   => $description,
                        'amt'    => $amountCents,
                        'dt'     => substr($occurredAt, 0, 10),
                        'method' => $method,
                        'sup'    => $supplier ?: null,
                        'notes'  => $justification ?: null,
                        'uid'    => current_user_id(),
                    ]);
                    $expenseId = (int) $pdo->lastInsertId();

                    LedgerService::record(
                        category: 'operational_expense',
                        direction: 'out',
                        amountCents: $amountCents,
                        originLabel: 'Caixa CredX (' . payment_method_label($method) . ')',
                        destinationLabel: $supplier ?: $expCategory,
                        description: "Despesa [{$expCategory}] {$description} ({$expCode})",
                        justification: $justification ?: $description,
                        expenseId: $expenseId,
                        occurredAt: $occurredDateTime
                    );

                    AuditService::log('expense_recorded', 'expense', $expenseId, "Despesa {$expCode}: " . money_from_cents($amountCents));
                });

                flash('success', 'Despesa operacional registrada com sucesso.');
            } elseif ($type === 'authorized_adjustment_in' || $type === 'authorized_adjustment_out') {
                if (mb_strlen($justification, 'UTF-8') < 5) {
                    throw new \InvalidArgumentException('Ajustes autorizados exigem justificativa detalhada (mínimo 5 caracteres).');
                }
                $dir = $type === 'authorized_adjustment_in' ? 'in' : 'out';
                LedgerService::record(
                    category: 'authorized_adjustment',
                    direction: $dir,
                    amountCents: $amountCents,
                    originLabel: $dir === 'in' ? 'Ajuste Administrativo' : 'Caixa CredX',
                    destinationLabel: $dir === 'in' ? 'Caixa CredX' : 'Ajuste Administrativo',
                    description: 'Ajuste autorizado: ' . $description,
                    justification: $justification,
                    occurredAt: $occurredDateTime
                );
                AuditService::log('authorized_adjustment', 'financial_transaction', null, "Ajuste ({$dir}): {$description} - " . money_from_cents($amountCents));
                flash('success', 'Ajuste autorizado registrado no livro razão.');
            } else {
                flash('danger', 'Tipo de movimentação inválido.');
            }
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }

        redirect('/finance');
    }

    public function reverse(string $id): void
    {
        $reason = trim((string) ($_POST['justification'] ?? ''));
        try {
            LedgerService::reverseTransaction((int) $id, $reason);
            flash('success', 'Estorno registrado com sucesso no livro de movimentações.');
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect('/finance');
    }
}
