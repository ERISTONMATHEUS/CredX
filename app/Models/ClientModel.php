<?php
declare(strict_types=1);

namespace App\Models;

use App\Helpers\CpfValidator;
use App\Helpers\Database;
use PDO;

final class ClientModel
{
    public static function paginate(string $search = '', string $filter = 'all', int $page = 1, int $perPage = 15): array
    {
        $pdo = Database::getConnection();
        $offset = max(0, ($page - 1) * $perPage);

        $where = ['c.deleted_at IS NULL'];
        $params = [];

        if ($search !== '') {
            $digits = only_digits($search);
            $where[] = '(c.full_name LIKE :q_name OR c.cpf LIKE :q_cpf OR c.whatsapp LIKE :q_wa)';
            $params['q_name'] = '%' . $search . '%';
            $params['q_cpf'] = '%' . ($digits !== '' ? $digits : $search) . '%';
            $params['q_wa'] = '%' . ($digits !== '' ? $digits : $search) . '%';
        }

        if ($filter === 'overdue') {
            $where[] = "EXISTS (
                SELECT 1 FROM loan_installments i
                INNER JOIN loans l ON l.id = i.loan_id
                WHERE l.client_id = c.id AND l.status = 'active'
                  AND i.status IN ('pending', 'overdue', 'partial')
                  AND i.due_date < CURDATE()
            )";
        } elseif ($filter === 'active_loans') {
            $where[] = "EXISTS (SELECT 1 FROM loans l WHERE l.client_id = c.id AND l.status = 'active')";
        }

        $whereSql = implode(' AND ', $where);

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM clients c WHERE {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $sql = "
            SELECT c.*,
                (SELECT COUNT(*) FROM loans l WHERE l.client_id = c.id AND l.status = 'active') AS active_loans_count,
                (SELECT COUNT(*) FROM loan_installments i
                 INNER JOIN loans l ON l.id = i.loan_id
                 WHERE l.client_id = c.id AND l.status = 'active'
                   AND i.status IN ('pending', 'overdue', 'partial')
                   AND i.due_date < CURDATE()) AS overdue_installments_count
            FROM clients c
            WHERE {$whereSql}
            ORDER BY c.id DESC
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

    public static function allForSelect(): array
    {
        $pdo = Database::getConnection();
        return $pdo->query('SELECT id, full_name, cpf, is_demo FROM clients WHERE deleted_at IS NULL ORDER BY full_name ASC')->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM clients WHERE id = :id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function findByCpf(string $cpf, ?int $excludeId = null): ?array
    {
        $clean = CpfValidator::sanitize($cpf);
        $pdo = Database::getConnection();
        $sql = 'SELECT * FROM clients WHERE cpf = :cpf';
        $params = ['cpf' => $clean];
        if ($excludeId !== null) {
            $sql .= ' AND id != :exclude_id';
            $params['exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(array $data): int
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO clients (
                full_name, cpf, rg, birth_date, phone, whatsapp, email,
                cep, address, address_number, complement, neighborhood, city, state,
                notes, is_demo, created_by
            ) VALUES (
                :full_name, :cpf, :rg, :birth_date, :phone, :whatsapp, :email,
                :cep, :address, :address_number, :complement, :neighborhood, :city, :state,
                :notes, :is_demo, :created_by
            )'
        );
        $stmt->execute([
            'full_name'      => $data['full_name'],
            'cpf'            => CpfValidator::sanitize($data['cpf']),
            'rg'             => $data['rg'] ?: null,
            'birth_date'     => $data['birth_date'] ?: null,
            'phone'          => $data['phone'] ?: null,
            'whatsapp'       => $data['whatsapp'] ?: null,
            'email'          => $data['email'] ?: null,
            'cep'            => $data['cep'] ?: null,
            'address'        => $data['address'] ?: null,
            'address_number' => $data['address_number'] ?: null,
            'complement'     => $data['complement'] ?: null,
            'neighborhood'   => $data['neighborhood'] ?: null,
            'city'           => $data['city'] ?: null,
            'state'          => $data['state'] ? strtoupper((string) $data['state']) : null,
            'notes'          => $data['notes'] ?: null,
            'is_demo'        => !empty($data['is_demo']) ? 1 : 0,
            'created_by'     => current_user_id(),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $id, array $data): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE clients SET
                full_name = :full_name, cpf = :cpf, rg = :rg, birth_date = :birth_date,
                phone = :phone, whatsapp = :whatsapp, email = :email,
                cep = :cep, address = :address, address_number = :address_number,
                complement = :complement, neighborhood = :neighborhood, city = :city, state = :state,
                notes = :notes
             WHERE id = :id'
        );
        $stmt->execute([
            'full_name'      => $data['full_name'],
            'cpf'            => CpfValidator::sanitize($data['cpf']),
            'rg'             => $data['rg'] ?: null,
            'birth_date'     => $data['birth_date'] ?: null,
            'phone'          => $data['phone'] ?: null,
            'whatsapp'       => $data['whatsapp'] ?: null,
            'email'          => $data['email'] ?: null,
            'cep'            => $data['cep'] ?: null,
            'address'        => $data['address'] ?: null,
            'address_number' => $data['address_number'] ?: null,
            'complement'     => $data['complement'] ?: null,
            'neighborhood'   => $data['neighborhood'] ?: null,
            'city'           => $data['city'] ?: null,
            'state'          => $data['state'] ? strtoupper((string) $data['state']) : null,
            'notes'          => $data['notes'] ?: null,
            'id'             => $id,
        ]);
    }
}
