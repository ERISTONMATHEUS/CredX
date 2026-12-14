<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\DashboardService;

final class DashboardController extends BaseController
{
    public function index(): void
    {
        $metrics = DashboardService::getMetrics();

        $this->render('dashboard/index', [
            'pageTitle' => 'Dashboard — CredX',
            'metrics'   => $metrics,
        ]);
    }
}
