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

    public const SEARCH_MIN_CHARS = 3;
    public const SEARCH_LIMIT = 10;

    /**
     * Busca rápida por nome, CPF ou número do contrato, para campos de seleção. Devolve um item além do limite quando há mais.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function quickSearch(string $term): array
    {
        $term = trim($term);
        $compact = preg_replace('/[^\p{L}\p{N}]+/u', '', $term) ?? '';
        if (mb_strlen($term, 'UTF-8') < self::SEARCH_MIN_CHARS || $compact === '') {
            return [];
        }
        $like = static fn (string $v): string => '%' . addcslashes($v, '\\%_') . '%';

        // Nome: todas as palavras, em qualquer ordem
        $names = [];
        $params = ['ct1' => $like($compact), 'ct2' => $like($compact)];
        foreach (array_slice(preg_split('/\s+/u', $term) ?: [], 0, 6) as $i => $word) {
            $names[] = "c.full_name LIKE :n{$i}";
            $params["n{$i}"] = $like($word);
        }
        $where = '(' . implode(' AND ', $names) . ')';

        // CPF: só quando o texto tem apenas números e pontuação
        $order = '';
        if (preg_match('/^[\d.\-\s]+$/', $term)) {
            $where .= ' OR c.cpf LIKE :cpf';
            $order = 'c.cpf LIKE :cpf_start DESC, ';
            $params['cpf'] = $like($compact);
            $params['cpf_start'] = $compact . '%';
        }

        $contract = "FROM loans l WHERE l.client_id = c.id AND REPLACE(l.loan_code, '-', '') LIKE";
        $stmt = Database::getConnection()->prepare(
            "SELECT c.id, c.full_name, c.cpf, c.is_demo,
                    (SELECT l.loan_code {$contract} :ct1 ORDER BY l.id DESC LIMIT 1) AS loan_code
             FROM clients c
             WHERE c.deleted_at IS NULL AND ({$where} OR EXISTS (SELECT 1 {$contract} :ct2))
             ORDER BY {$order}c.full_name, c.id LIMIT " . (self::SEARCH_LIMIT + 1)
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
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
