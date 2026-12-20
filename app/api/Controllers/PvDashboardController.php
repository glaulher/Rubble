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

    public function cardDetails(): void
    {
        try {
            $cardKey = trim((string) ($_GET['card_key'] ?? ''));
            $periodStart = $_GET['period_start'] ?? null;
            $periodEnd = $_GET['period_end'] ?? null;
            $location = $_GET['location'] ?? null;
            $dateMode = ($_GET['date_mode'] ?? 'pv') === 'scm' ? 'scm' : 'pv';

            if ($cardKey === '') {
                Response::error('Parâmetro card_key obrigatório.', 400);
                return;
            }

            $items = $this->service->getCardDetails($cardKey, $periodStart, $periodEnd, $location, $dateMode);

            Response::json([
                'success' => true,
                'items' => $items,
            ]);
        } catch (\InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
        }
    }
}
