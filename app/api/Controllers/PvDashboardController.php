<?php

namespace App\Api\Controllers;

use App\Api\Services\PvDashboardService;
use App\Api\Helpers\Response;

class PvDashboardController
{
    private PvDashboardService $service;

    public function __construct()
    {
        $this->service = new PvDashboardService();
    }

    public function stats(): void
    {
        try {
            $periodStart = $_GET['period_start'] ?? null;
            $periodEnd = $_GET['period_end'] ?? null;
            $location = $_GET['location'] ?? null;
            $statusGroup = $_GET['status_group'] ?? null;
            $dateMode = ($_GET['date_mode'] ?? 'pv') === 'scm' ? 'scm' : 'pv';

            $data = $this->service->getStats($periodStart, $periodEnd, $location, $statusGroup, $dateMode);

            Response::json([
                'success' => true,
                ...$data,
            ]);
        } catch (\Throwable $e) {
            Response::serverError($e);
        }
    }
}
