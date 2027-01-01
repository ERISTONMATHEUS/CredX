<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\Database;
use App\Services\AuditService;
use App\Services\ContractService;
use App\Services\FinancialCalculatorService;
use App\Services\LedgerService;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class LoanModel
{
    public static function paginate(string $search = '', string $status = 'all', int $page = 1, int $perPage = 15): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $perPage);
        $where = ['1=1'];
        $params = [];

        if ($search !== '') {
            $where[] = '(l.loan_code LIKE :q1 OR c.full_name LIKE :q2 OR c.cpf LIKE :q3)';
            $params['q1'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
            $digits = only_digits($search);
            $params['q3'] = '%' . ($digits !== '' ? $digits : $search) . '%';
        }

        if ($status !== 'all' && $status !== '') {
            $where[] = 'l.status = :status';
            $params['status'] = $status;
        }

        $whereSql = implode(' AND ', $where);
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM loans l INNER JOIN clients c ON c.id = l.client_id WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT l.*, c.full_name AS client_name, c.cpf AS client_cpf,
                   (SELECT COUNT(*) FROM loan_installments i WHERE i.loan_id = l.id AND i.status = 'paid') AS paid_count,
                   (SELECT COALESCE(SUM(i.original_amount_cents), 0) FROM loan_installments i WHERE i.loan_id = l.id) AS total_contracted_cents,
                   (SELECT COALESCE(SUM(i.paid_total_cents), 0) FROM loan_installments i WHERE i.loan_id = l.id) AS total_paid_cents
            FROM loans l
            INNER JOIN clients c ON c.id = l.client_id
            WHERE {$whereSql}
            ORDER BY l.id DESC
            LIMIT :limit OFFSET :offset
        ";
        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items'       => $stmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    public static function findDetailed(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT l.*, c.full_name AS client_name, c.cpf AS client_cpf, c.whatsapp AS client_whatsapp,
                    c.phone AS client_phone, c.email AS client_email,
                    p.loan_code AS parent_loan_code
             FROM loans l
             INNER JOIN clients c ON c.id = l.client_id
             LEFT JOIN loans p ON p.id = l.parent_loan_id
             WHERE l.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $loan = $stmt->fetch();
        return $loan ?: null;
    }

    public static function createWithSimulation(array $data): int
    {
        $sim = FinancialCalculatorService::simulate([
            'principal_cents'          => $data['approved_amount_cents'],
            'interest_rate'            => $data['interest_rate'],
            'calculation_mode'         => $data['calculation_mode'],
            'installments_count'       => $data['installments_count'],
            'periodicity'              => $data['periodicity'],
            'custom_days'              => $data['custom_days'],
            'first_due_date'           => $data['first_due_date'],
            'custom_installment_cents' => $data['custom_installment_cents'] ?? null,
            'target_total_cents'       => $data['target_total_cents'] ?? null,
        ]);

        return Database::transaction(static function (PDO $pdo) use ($data, $sim): int {
            $actorId = current_user_id();

            // Grava a simulação vinculada para rastreabilidade
            $simStmt = $pdo->prepare(
                'INSERT INTO loan_simulations (
                    client_id, principal_cents, interest_rate, calculation_mode, installments_count,
                    periodicity, custom_days, first_due_date, total_interest_cents, total_amount_cents,
                    calculation_memory_json, created_by
                ) VALUES (
                    :client_id, :principal, :rate, :mode, :cnt,
                    :per, :cdays, :fdate, :tint, :tamt, :mem, :uid
                )'
            );
            $simStmt->execute([
                'client_id' => $data['client_id'],
                'principal' => $sim['principal_cents'],
                'rate'      => $sim['interest_rate'],
                'mode'      => $sim['calculation_mode'],
                'cnt'       => $sim['installments_count'],
                'per'       => $sim['periodicity'],
                'cdays'     => $sim['custom_days'],
                'fdate'     => $sim['first_due_date'],
                'tint'      => $sim['total_interest_cents'],
                'tamt'      => $sim['total_amount_cents'],
                'mem'       => json_encode($sim['memory'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'uid'       => $actorId,
            ]);
            $simId = (int) $pdo->lastInsertId();

            $loanCode = 'TMP-' . bin2hex(random_bytes(8)); // trocado pelo número definitivo assim que o ID existir
            $initialStatus = !empty($data['approve_now']) ? 'approved' : 'draft';

            $ins = $pdo->prepare(
                'INSERT INTO loans (
                    loan_code, client_id, simulation_id, requested_amount_cents, approved_amount_cents,
                    interest_rate, calculation_mode, installments_count, periodicity, custom_days,
                    contract_date, first_due_date, maturity_date, late_fee_rate, daily_late_interest_rate,
                    early_payoff_discount_rate, payment_allocation_order, status, notes, calculation_memory_json, created_by
                ) VALUES (
                    :code, :client_id, :sim_id, :req, :app,
                    :rate, :mode, :cnt, :per, :cdays,
                    :cdate, :fdate, :mdate, :late_fee, :daily_mora,
                    :early_disc, :alloc_order, :status, :notes, :mem, :uid
                )'
            );
            $ins->execute([
                'code'        => $loanCode,
                'client_id'   => $data['client_id'],
                'sim_id'      => $simId,
                'req'         => $data['requested_amount_cents'],
                'app'         => $data['approved_amount_cents'],
                'rate'        => $sim['interest_rate'],
                'mode'        => $data['calculation_mode'],
                'cnt'         => $data['installments_count'],
                'per'         => $data['periodicity'],
                'cdays'       => $data['periodicity'] === 'custom' ? $data['custom_days'] : null,
                'cdate'       => $data['contract_date'],
                'fdate'       => $sim['first_due_date'],
                'mdate'       => $sim['maturity_date'],
                'late_fee'    => $data['late_fee_rate'],
                'daily_mora'  => $data['daily_late_interest_rate'],
                'early_disc'  => $data['early_payoff_discount_rate'],
                'alloc_order' => $data['payment_allocation_order'],
                'status'      => $initialStatus,
                'notes'       => $data['notes'] ?: null,
                'mem'         => json_encode($sim['memory'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'uid'         => $actorId,
            ]);
            $loanId = (int) $pdo->lastInsertId();
            $loanCode = self::assignContractNumber($pdo, $loanId, (string) $data['contract_date']);

            // Se já foi aprovado na criação, gera as parcelas imediatamente
            if ($initialStatus === 'approved') {
                self::insertInstallmentsFromSim($pdo, $loanId, $sim['installments']);
            }

            AuditService::log(
                'loan_created',
                'loan',
                $loanId,
                "Empréstimo {$loanCode} criado ({$initialStatus}) no valor de " . money_from_cents((int) $data['approved_amount_cents']),
                null,
                ['loan_code' => $loanCode, 'status' => $initialStatus],
                $actorId
            );

            return $loanId;
        });
    }

    /** Número do contrato: CRX-AAAAMM-DD-ID, com a data do contrato e o ID em 5 dígitos. */
    public static function contractNumber(int $loanId, string $contractDate): string
    {
        return sprintf('CRX-%s-%05d', (new \DateTimeImmutable($contractDate))->format('Ym-d'), $loanId);
    }

    public static function assignContractNumber(PDO $pdo, int $loanId, string $contractDate): string
    {
        $code = self::contractNumber($loanId, $contractDate);
        $pdo->prepare('UPDATE loans SET loan_code = :c WHERE id = :id')->execute(['c' => $code, 'id' => $loanId]);
        return $code;
    }

    public static function approve(int $loanId): void
    {
        Database::transaction(static function (PDO $pdo) use ($loanId): void {
            $stmt = $pdo->prepare('SELECT * FROM loans WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $loanId]);
            $loan = $stmt->fetch();
            if (!$loan) {
                throw new InvalidArgumentException('Empréstimo não encontrado.');
            }
            if ($loan['status'] !== 'draft') {
                throw new RuntimeException('Somente empréstimos em rascunho podem ser aprovados.');
            }

            $chk = $pdo->prepare('SELECT COUNT(*) FROM loan_installments WHERE loan_id = :id');
            $chk->execute(['id' => $loanId]);
            if ((int) $chk->fetchColumn() === 0) {
                // Mantém o que foi combinado no rascunho: total a receber ou parcela negociada
                $memory = json_decode((string) $loan['calculation_memory_json'], true) ?: [];
                $sim = FinancialCalculatorService::simulate([
                    'custom_installment_cents' => $memory['custom_installment_cents'] ?? null,
                    'target_total_cents' => $memory['target_total_cents'] ?? null,
                    'principal_cents'    => (int) $loan['approved_amount_cents'],
                    'interest_rate'      => (float) $loan['interest_rate'],
                    'calculation_mode'   => (string) $loan['calculation_mode'],
                    'installments_count' => (int) $loan['installments_count'],
                    'periodicity'        => (string) $loan['periodicity'],
                    'custom_days'        => $loan['custom_days'] !== null ? (int) $loan['custom_days'] : null,
                    'first_due_date'     => (string) $loan['first_due_date'],
                ]);
                self::insertInstallmentsFromSim($pdo, $loanId, $sim['installments']);
            }

            $pdo->prepare("UPDATE loans SET status = 'approved' WHERE id = :id")->execute(['id' => $loanId]);
            AuditService::log('loan_approved', 'loan', $loanId, "Empréstimo {$loan['loan_code']} aprovado e parcelas geradas");
        });
    }

    public static function formalize(int $loanId): void
    {
        Database::transaction(static function (PDO $pdo) use ($loanId): void {
            $stmt = $pdo->prepare('SELECT * FROM loans WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $loanId]);
            $loan = $stmt->fetch();
            if (!$loan) {
                throw new InvalidArgumentException('Empréstimo não encontrado.');
            }
            if ($loan['status'] !== 'approved') {
                throw new RuntimeException('O empréstimo precisa estar aprovado antes de ser formalizado.');
            }

            // Garante que existe ao menos um contrato gerado para este empréstimo
            $ctrChk = $pdo->prepare('SELECT COUNT(*) FROM contracts WHERE loan_id = :id');
            $ctrChk->execute(['id' => $loanId]);
            if ((int) $ctrChk->fetchColumn() === 0) {
                ContractService::generateForLoan($loanId);
            }

            $pdo->prepare("UPDATE loans SET status = 'formalized', formalized_at = NOW(), formalized_by = :uid WHERE id = :id")
                ->execute(['uid' => current_user_id(), 'id' => $loanId]);

            AuditService::log('loan_formalized', 'loan', $loanId, "Empréstimo {$loan['loan_code']} formalizado");
        });
    }

    public static function disburse(int $loanId, ?string $disbursementDate = null, ?string $notes = null): void
    {
        $dt = $disbursementDate ? (strlen($disbursementDate) === 10 ? $disbursementDate . ' ' . date('H:i:s') : $disbursementDate) : date('Y-m-d H:i:s');

        Database::transaction(static function (PDO $pdo) use ($loanId, $dt, $notes): void {
            $stmt = $pdo->prepare(
                'SELECT l.*, c.full_name AS client_name
                 FROM loans l INNER JOIN clients c ON c.id = l.client_id
                 WHERE l.id = :id LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['id' => $loanId]);
            $loan = $stmt->fetch();

            if (!$loan) {
                throw new InvalidArgumentException('Empréstimo não encontrado.');
            }
            // Regra de ouro: nunca registrar liberação financeira antes da aprovação e formalização
            if ($loan['status'] !== 'formalized') {
                throw new RuntimeException('A liberação financeira só pode ser registrada após aprovação e formalização do contrato.');
            }
            if ($loan['disbursed_at'] !== null) {
                throw new RuntimeException('A liberação financeira deste contrato já foi registrada.');
            }

            $amountCents = (int) $loan['approved_amount_cents'];

            LedgerService::record(
                category: 'loan_disbursement',
                direction: 'out',
                amountCents: $amountCents,
                originLabel: 'Caixa CredX',
                destinationLabel: $loan['client_name'] . ' (' . $loan['loan_code'] . ')',
                description: "Liberação de empréstimo {$loan['loan_code']} para {$loan['client_name']}",
                justification: $notes ?: 'Liberação de capital aprovado e formalizado',
                loanId: $loanId,
                occurredAt: $dt
            );

            $pdo->prepare("UPDATE loans SET status = 'active', disbursed_at = :dt, disbursed_by = :uid WHERE id = :id")
                ->execute(['dt' => $dt, 'uid' => current_user_id(), 'id' => $loanId]);

            AuditService::log(
                'loan_disbursed',
                'loan',
                $loanId,
                "Liberação financeira de " . money_from_cents($amountCents) . " no contrato {$loan['loan_code']}"
            );
        });
    }

    public static function cancel(int $loanId, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason, 'UTF-8') < 5) {
            throw new InvalidArgumentException('Informe o motivo do cancelamento (mínimo 5 caracteres).');
        }

        Database::transaction(static function (PDO $pdo) use ($loanId, $reason): void {
            $stmt = $pdo->prepare('SELECT * FROM loans WHERE id = :id LIMIT 1 FOR UPDATE');
            $stmt->execute(['id' => $loanId]);
            $loan = $stmt->fetch();
            if (!$loan) {
                throw new InvalidArgumentException('Empréstimo não encontrado.');
            }
            if (in_array($loan['status'], ['active', 'paid_off', 'renegotiated', 'cancelled'], true)) {
                throw new RuntimeException('Não é possível cancelar um empréstimo que já teve liberação financeira ou foi encerrado.');
            }

            $pdo->prepare("UPDATE loan_installments SET status = 'cancelled' WHERE loan_id = :id")
                ->execute(['id' => $loanId]);
            $pdo->prepare("UPDATE loans SET status = 'cancelled', notes = CONCAT(COALESCE(notes, ''), :note) WHERE id = :id")
                ->execute(['note' => "\n[Cancelado]: " . $reason, 'id' => $loanId]);

            AuditService::log('loan_cancelled', 'loan', $loanId, "Empréstimo {$loan['loan_code']} cancelado: {$reason}");
        });
    }

    private static function insertInstallmentsFromSim(PDO $pdo, int $loanId, array $rows): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO loan_installments (loan_id, installment_number, due_date, principal_cents, interest_cents, original_amount_cents, status)
             VALUES (:loan_id, :num, :due, :prin, :intr, :orig, "pending")'
        );
        foreach ($rows as $row) {
            $stmt->execute([
                'loan_id' => $loanId,
                'num'     => $row['installment_number'],
                'due'     => $row['due_date'],
                'prin'    => $row['principal_cents'],
                'intr'    => $row['interest_cents'],
                'orig'    => $row['amount_cents'],
            ]);
        }
    }
}
