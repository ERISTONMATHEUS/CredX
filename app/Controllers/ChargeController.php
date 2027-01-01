<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\ChargeService;

final class ChargeController extends BaseController
{
    public function index(): void
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        $this->render('charges/index', [
            'pageTitle' => 'Cobranças — CredX',
            'charges'   => ChargeService::latest($search),
            'search'    => $search,
        ]);
    }

    public function store(): void
    {
        $installmentId = (int) ($_POST['installment_id'] ?? 0);
        $this->run(static fn () => ChargeService::create($installmentId, (int) current_user_id()),
            'Cobrança criada. No PagBank, use o número do contrato (CRX) como nome do produto do link.', '/charges', '/installments/' . $installmentId);
    }

    public function link(string $id): void
    {
        $this->run(static fn () => ChargeService::setLink((int) $id, trim((string) ($_POST['payment_link'] ?? ''))), 'Link salvo.', '/charges');
    }

    public function cancel(string $id): void
    {
        $this->run(static fn () => ChargeService::cancel((int) $id), 'Cobrança cancelada.', '/charges');
    }

    private function run(callable $action, string $success, string $redirect, ?string $onError = null): never
    {
        try {
            $action();
            flash('success', $success);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            if ($e instanceof \PDOException) {
                throw $e;
            }
            flash('danger', $e->getMessage());
            redirect($onError ?? $redirect);
        }
        redirect($redirect);
    }
}
