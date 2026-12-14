<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Database;
use PDO;

final class AuditController extends BaseController
{
    public function index(): void
    {
        $pdo = Database::getConnection();
        $action = trim((string) ($_GET['action'] ?? ''));
        $entity = trim((string) ($_GET['entity'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 30;
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];
        if ($action !== '') {
            $where[] = 'a.action LIKE :act';
            $params['act'] = '%' . $action . '%';
        }
        if ($entity !== '') {
            $where[] = 'a.entity_type = :ent';
            $params['ent'] = $entity;
        }
        $whereSql = implode(' AND ', $where);

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM audit_logs a WHERE {$whereSql}");
        $cntStmt->execute($params);
        $total = (int) $cntStmt->fetchColumn();

        $stmt = $pdo->prepare(
            "SELECT a.*, u.name AS user_name, u.email AS user_email
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE {$whereSql}
             ORDER BY a.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $this->render('audit/index', [
            'pageTitle'  => 'Auditoria e Histórico — CredX',
            'logs'       => $stmt->fetchAll(),
            'total'      => $total,
            'page'       => $page,
            'totalPages' => max(1, (int) ceil($total / $perPage)),
            'action'     => $action,
            'entity'     => $entity,
        ]);
    }
}
