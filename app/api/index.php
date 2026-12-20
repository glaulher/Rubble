<?php

ini_set('display_errors', '0');

require_once __DIR__ . '/../../config/autoloader.php';

use App\Config\Env;
use App\Api\Middleware\{CorsMiddleware, AuthMiddleware, RateLimitMiddleware};
use App\Api\Router;
use App\Api\Helpers\{Response, Request};
use App\Api\Controllers\{
    AuthController, EquipmentController, EquipmentManagementController, EquipmentPriceController,
    TicketController, DashboardController, PvDashboardController, OsDashboardController,
    PvController, UserController, ScmController, PreventiveCycleController,
    UploadController, EmailController, ExportController, PdfAuditController,
    PlannedActivityController, PreventivaController, FilterExchangeController,
    PendingTicketsController, PreventivaDashboardController, InventoryController,
    AdminAuditController, PreditivaParseController, DiarioController, TeamController,
    TermoController, SolicitacaoCompraController, EstoqueMaterialController, EstoqueSaidaController
};
Env::load(__DIR__ . '/../../.env');

date_default_timezone_set('America/Sao_Paulo');

(new CorsMiddleware())->handle();

$route  = $_GET['route'] ?? '';
$method = Request::method();

$auth = new AuthMiddleware();
$auth->handle($route, $method);

(new RateLimitMiddleware())->handle($route, $method);

$router = new Router();

// Equipment
$router->addRoute('equipment', 'GET', function () use ($auth) {
    if (isset($_GET['action']) && $_GET['action'] === 'check-chiller') {
        (new EquipmentController())->checkChiller();
    } elseif (isset($_GET['action']) && $_GET['action'] === 'tickets-by-equipment') {
        (new EquipmentController())->ticketsByEquipment();
    } elseif (isset($_GET['action']) && $_GET['action'] === 'sum-value') {
        (new EquipmentController())->sumValue();
    } elseif (isset($_GET['action']) && $_GET['action'] === 'tickets-by-ids') {
        (new EquipmentController())->ticketsByIds();
    } else {
        (new EquipmentController())->listAll();
    }
});

// Tickets
$router->addRoute('tickets', 'GET', function () use ($auth) {
    $controller = new TicketController();
    if (isset($_GET['action']) && $_GET['action'] === 'next-emergencia-os') {
        $controller->nextEmergenciaOs();
    } elseif (isset($_GET['id'])) {
        $controller->getById();
    } else {
        $controller->listByItem();
    }
});
$router->addRoute('tickets', 'POST', function () use ($auth) {
    $controller = new TicketController();
    if (isset($_GET['action']) && $_GET['action'] === 'import') {
        $controller->import();
    } elseif (isset($_GET['action']) && $_GET['action'] === 'import-infratel') {
        $controller->importInfratel();
    } else {
        $controller->save();
    }
});
$router->addRoute('tickets', 'PUT', fn () => (new TicketController())->update());
$router->addRoute('tickets', 'DELETE', fn () => (new TicketController())->delete());

// Dashboard
$router->addRoute('dashboard', 'GET', fn () => (new DashboardController())->stats());

// PV Dashboard
$router->addRoute('pv-dashboard', 'GET', function () {
    $controller = new PvDashboardController();
    if (($_GET['action'] ?? '') === 'card-details') {
        $controller->cardDetails();
    } else {
        $controller->stats();
    }
});

// OS Dashboard (Gestão de OS KPI)
$router->addRoute('os-dashboard', 'GET', fn () => (new OsDashboardController())->stats());

// Preventiva Dashboard
$router->addRoute('preventiva-dashboard', 'GET', fn () => (new PreventivaDashboardController())->stats());

// Notifications
$router->addRoute('notify', 'GET', function () use ($auth) {
    try {
        $result = require __DIR__ . '/Cron/check_notification.php';
        Response::success($result['message'] ?? 'Notificação processada', [
            'sent' => $result['sent'] ?? 0,
        ]);
    } catch (\Throwable $e) {
        error_log("Erro na notificação: " . $e->getMessage());
        Response::error('Falha ao enviar e-mail de notificação', 500);
    }
});

// Locals (autocomplete)
$router->addRoute('locals', 'GET', fn () => (new PvController())->getLocals());

// PV
$router->addRoute('pv', 'GET', function () use ($auth) {
    $controller = new PvController();
    $action = $_GET['action'] ?? null;

    if ($action === 'lookup') {
        $controller->lookupItem();
    } elseif ($action === 'search-lpu') {
        $controller->searchLpuItems();
    } elseif ($action === 'search-os') {
        $controller->searchOs();
    } elseif ($action === 'export-csv') {
        (new ExportController())->exportCsv();
    } elseif ($action === 'list-by-ids') {
        $controller->listByIds();
    } elseif ($action === 'view-os') {
        $controller->viewOs();
    } elseif (isset($_GET['id'])) {
        $controller->getById();
    } else {
        $controller->listAll();
    }
});
$router->addRoute('pv', 'POST', function () use ($auth) {
    $controller = new PvController();
    $action = $_GET['action'] ?? null;

    if ($action === 'send-email') {
        (new EmailController())->sendEmail();
    } elseif ($action === 'send-batch-email') {
        (new EmailController())->sendBatchEmail();
    } elseif ($action === 'upload') {
        (new UploadController())->uploadFile();
    } elseif ($action === 'duplicate') {
        $controller->duplicate();
    } else {
        $controller->save();
    }
});
$router->addRoute('pv', 'PUT', fn () => (new PvController())->update());
$router->addRoute('pv', 'PATCH', fn () => (new PvController())->updateStatus());
$router->addRoute('pv', 'DELETE', function () {
    $controller = new PvController();
    $action = $_GET['action'] ?? null;
    if ($action === 'delete-item') {
        $controller->deleteItem();
    } else {
        $controller->delete();
    }
});

// Auth
$router->addRoute('auth', 'POST', function () use ($auth) {
    $controller = new AuthController();
    $body = Request::body();
    $action = $body['action'] ?? '';

    if ($action === 'logout') {
        $controller->logout();
    } else {
        $controller->login();
    }
});
$router->addRoute('auth', 'GET', function () {
    $ctrl = new AuthController();
    $action = $_GET['action'] ?? '';
    if ($action === 'active-count') {
        $ctrl->activeCount();
    } else {
        $ctrl->me();
    }
});

// Config (public)
$router->addRoute('config', 'GET', function () use ($auth) {
    $siteKey = Env::get('TURNSTILE_SITE_KEY', '');
    if (Env::get('APP_DEBUG', 'false') === 'true') {
        $siteKey = '';
    }
    Response::success('', ['turnstile_site_key' => $siteKey]);
});

// Users
$router->addRoute('users', 'GET', function () use ($auth) {
    $ctrl = new UserController($auth->getUser());
    if (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('users', 'POST', function () use ($auth) {
    (new UserController($auth->getUser()))->save();
});
$router->addRoute('users', 'PUT', function () use ($auth) {
    (new UserController($auth->getUser()))->update();
});
$router->addRoute('users', 'DELETE', function () use ($auth) {
    (new UserController($auth->getUser()))->delete();
});

// Equipment Management
$router->addRoute('equipment-management', 'GET', function () use ($auth) {
    $ctrl = new EquipmentManagementController();
    if (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('equipment-management', 'POST', fn () => (new EquipmentManagementController())->save());
$router->addRoute('equipment-management', 'PUT', fn () => (new EquipmentManagementController())->update());
$router->addRoute('equipment-management', 'DELETE', fn () => (new EquipmentManagementController())->delete());

// Equipment Prices
$router->addRoute('equipment-prices', 'GET', function () use ($auth) {
    $ctrl = new EquipmentPriceController();
    if (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('equipment-prices', 'POST', fn () => (new EquipmentPriceController())->save());
$router->addRoute('equipment-prices', 'PUT', fn () => (new EquipmentPriceController())->update());
$router->addRoute('equipment-prices', 'DELETE', fn () => (new EquipmentPriceController())->delete());

// Preventive Cycle
$router->addRoute('preventive-cycle', 'GET', function () use ($auth) {
    $ctrl = new PreventiveCycleController();
    $action = $_GET['action'] ?? null;

    if ($action === 'summary') {
        $ctrl->summary();
    } elseif ($action === 'validate-scm') {
        $ctrl->validateScm();
    } elseif ($action === 'scm-status-count') {
        $ctrl->scmStatusCount();
    } elseif ($action === 'list-ids') {
        $ctrl->listIds();
    } elseif ($action === 'auto-link-scm') {
        $ctrl->autoLinkScm();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('preventive-cycle', 'POST', function () use ($auth) {
    $ctrl = new PreventiveCycleController();
    $action = $_GET['action'] ?? null;
    if ($action === 'auto-link-scm') {
        $ctrl->autoLinkScm();
    } else {
        $ctrl->save();
    }
});

// SCM
$router->addRoute('scm', 'GET', function () {
    $ctrl = new ScmController();
    $action = $_GET['action'] ?? null;

    if ($action === 'getById') {
        $ctrl->getById();
    } elseif ($action === 'segments') {
        $ctrl->segments();
    } elseif ($action === 'sites') {
        $ctrl->sites();
    } elseif ($action === 'cycles') {
        $ctrl->listCycles();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('scm', 'POST', function () {
    (new ScmController())->import();
});
$router->addRoute('scm', 'DELETE', function () {
    (new ScmController())->delete();
});

// SC (Solicitação de Compra)
$router->addRoute('sc', 'GET', function () {
    $ctrl = new SolicitacaoCompraController();

    if (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('sc', 'POST', function () {
    $ctrl = new SolicitacaoCompraController();
    $action = $_GET['action'] ?? null;

    if ($action === 'send-email') {
        $ctrl->sendEmail();
    } elseif ($action === 'send-batch-email') {
        $ctrl->sendBatchEmail();
    } else {
        $ctrl->save();
    }
});
$router->addRoute('sc', 'PUT', fn () => (new SolicitacaoCompraController())->update());
$router->addRoute('sc', 'PATCH', fn () => (new SolicitacaoCompraController())->updateField());
$router->addRoute('sc', 'DELETE', fn () => (new SolicitacaoCompraController())->delete());

// Estoque de Materiais
$router->addRoute('estoque', 'GET', function () {
    $ctrl = new EstoqueMaterialController();
    $action = $_GET['action'] ?? null;

    if ($action === 'totals') {
        $ctrl->getTotals();
    } elseif ($action === 'pv-items') {
        $ctrl->getPvItems();
    } elseif ($action === 'export-csv') {
        $ctrl->exportCsv();
    } elseif (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('estoque', 'POST', fn () => (new EstoqueMaterialController())->save());
$router->addRoute('estoque', 'PUT', fn () => (new EstoqueMaterialController())->update());
$router->addRoute('estoque', 'PATCH', fn () => (new EstoqueMaterialController())->updateField());
$router->addRoute('estoque', 'DELETE', fn () => (new EstoqueMaterialController())->delete());

// Saídas de Estoque (Baixas independentes)
$router->addRoute('estoque-saidas', 'GET', function () {
    $ctrl = new EstoqueSaidaController();
    $action = $_GET['action'] ?? null;

    if ($action === 'totals') {
        $ctrl->getTotals();
    } elseif ($action === 'pv-items') {
        $ctrl->getPvItems();
    } elseif ($action === 'by-material') {
        $ctrl->getByMaterialId();
    } elseif ($action === 'export-csv' || $action === 'csv') {
        $ctrl->exportCsv();
    } elseif (isset($_GET['id'])) {
        $ctrl->getById();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('estoque-saidas', 'POST', fn () => (new EstoqueSaidaController())->save());
$router->addRoute('estoque-saidas', 'PUT', fn () => (new EstoqueSaidaController())->update());
$router->addRoute('estoque-saidas', 'DELETE', fn () => (new EstoqueSaidaController())->delete());

// Teams
$router->addRoute('teams', 'GET', fn () => (new TeamController())->listAll());
$router->addRoute('teams', 'POST', fn () => (new TeamController())->save());
$router->addRoute('teams', 'PUT', fn () => (new TeamController())->update());
$router->addRoute('teams', 'DELETE', fn () => (new TeamController())->delete());
// Backward compatibility alias for equipes
$router->addRoute('equipes', 'GET', fn () => (new TeamController())->listAll());
$router->addRoute('equipes', 'POST', fn () => (new TeamController())->save());
$router->addRoute('equipes', 'PUT', fn () => (new TeamController())->update());
$router->addRoute('equipes', 'DELETE', fn () => (new TeamController())->delete());

// Planned Activities
$router->addRoute('planned-activities', 'GET', function () use ($auth) {
    $ctrl = new PlannedActivityController();
    $action = $_GET['action'] ?? '';
    if ($action === 'export-csv') {
        $ctrl->exportCsv();
    } elseif ($action === 'teams-status') {
        $ctrl->teamsStatus();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('planned-activities', 'POST', function () use ($auth) {
    $ctrl = new PlannedActivityController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'duplicate') {
        $ctrl->duplicate();
    } elseif ($action === 'reorder') {
        $ctrl->reorder();
    } elseif ($action === 'move-date') {
        $ctrl->moveDate();
    } elseif ($action === 'extend-sla') {
        $ctrl->extendSla();
    } elseif ($action === 'set-sla') {
        $ctrl->setSla();
    } else {
        $ctrl->plan();
    }
});
$router->addRoute('planned-activities', 'PUT', function () use ($auth) {
    $ctrl = new PlannedActivityController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'update-obs') {
        $ctrl->updateObs();
    } elseif ($action === 'update-status') {
        $ctrl->updateCorretivaStatus();
    } else {
        $ctrl->updateTeam();
    }
});
$router->addRoute('planned-activities', 'DELETE', function () use ($auth) {
    (new PlannedActivityController($auth->getUser()))->delete();
});

// Pending Tickets (Gestão de OS)
$router->addRoute('pending-tickets', 'GET', function () {
    $ctrl = new PendingTicketsController();
    $action = $_GET['action'] ?? '';
    if ($action === 'options') {
        $ctrl->listOptions();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('pending-tickets', 'POST', function () {
    $ctrl = new PendingTicketsController();
    $body = Request::body();
    $action = $body['action'] ?? $_GET['action'] ?? '';
    if ($action === 'add-option') {
        $ctrl->addOption();
    } else {
        Response::error('Ação não encontrada', 404);
    }
});
$router->addRoute('pending-tickets', 'DELETE', function () {
    $ctrl = new PendingTicketsController();
    $body = Request::body();
    $action = $body['action'] ?? $_GET['action'] ?? '';
    if ($action === 'delete-option') {
        $ctrl->deleteOption();
    } else {
        Response::error('Ação não encontrada', 404);
    }
});
$router->addRoute('pending-tickets', 'PATCH', function () {
    (new PendingTicketsController())->updateField();
});

// Troca de Filtros
$router->addRoute('filter-exchanges', 'GET', function () {
    (new FilterExchangeController())->listAll();
});
$router->addRoute('filter-exchanges', 'POST', function () {
    (new FilterExchangeController())->create();
});
$router->addRoute('filter-exchanges', 'PATCH', function () use ($auth) {
    (new FilterExchangeController(null, $auth->getUser()))->updateField();
});
$router->addRoute('filter-exchanges', 'DELETE', function () use ($auth) {
    (new FilterExchangeController(null, $auth->getUser()))->delete();
});

// Diário de Atividades
$router->addRoute('diario', 'GET', function () use ($auth) {
    $ctrl = new DiarioController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'lookup-os') {
        $ctrl->lookupOs();
    } else {
        $ctrl->listAll();
    }
});
$router->addRoute('diario', 'POST', function () use ($auth) {
    $ctrl = new DiarioController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'generate-daily') {
        $ctrl->generateDaily();
    } else {
        $ctrl->create();
    }
});
$router->addRoute('diario', 'PUT', function () use ($auth) {
    $ctrl = new DiarioController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'append-obs') {
        $ctrl->appendObs();
    } elseif ($action === 'change-status') {
        $ctrl->changeStatus();
    } else {
        $ctrl->updateField();
    }
});
$router->addRoute('diario', 'PATCH', function () use ($auth) {
    $ctrl = new DiarioController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'append-obs') {
        $ctrl->appendObs();
    } elseif ($action === 'change-status') {
        $ctrl->changeStatus();
    } else {
        $ctrl->updateField();
    }
});
$router->addRoute('diario', 'DELETE', function () use ($auth) {
    (new DiarioController($auth->getUser()))->delete();
});

// Preventiva
$router->addRoute('preventiva', 'POST', function () use ($auth) {
    $ctrl = new PreventivaController($auth->getUser());
    $action = $_GET['action'] ?? '';
    if ($action === 'update-status') {
        $ctrl->updateStatus();
    } elseif ($action === 'update-qtd') {
        $ctrl->updateQtd();
    } elseif ($action === 'import') {
        $ctrl->import();
    } else {
        $ctrl->plan();
    }
});
$router->addRoute('preventiva', 'DELETE', function () use ($auth) {
    (new PreventivaController($auth->getUser()))->delete();
});

// PDF Audit
$router->addRoute('pdf-audit', 'POST', function () use ($auth) {
    $ctrl = new PdfAuditController();
    $action = $_GET['action'] ?? '';

    if ($action === 'set-reference') {
        $ctrl->setReference();
    } elseif ($action === 'audit') {
        $ctrl->audit();
    } elseif ($action === 'clear-reference') {
        $ctrl->clearReference();
    } else {
        Response::error('Ação não encontrada', 404);
    }
});
$router->addRoute('pdf-audit', 'GET', function () use ($auth) {
    $ctrl = new PdfAuditController();
    $action = $_GET['action'] ?? '';

    if ($action === 'health') {
        $ctrl->health();
    } elseif ($action === 'get-reference') {
        $ctrl->getReference();
    } else {
        Response::error('Ação não encontrada', 404);
    }
});

// Inventory
$router->addRoute('inventory', 'GET', function () use ($auth) {
    $repo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\InventoryService($repo);
    $controller = new InventoryController($service);
    $controller->handle('GET', $auth->getUser());
})->addRoute('inventory', 'POST', function () use ($auth) {
    $repo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\InventoryService($repo);
    $controller = new InventoryController($service);
    $controller->handle('POST', $auth->getUser());
})->addRoute('inventory', 'PUT', function () use ($auth) {
    $repo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\InventoryService($repo);
    $controller = new InventoryController($service);
    $controller->handle('PUT', $auth->getUser());
})->addRoute('inventory', 'DELETE', function () use ($auth) {
    $repo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\InventoryService($repo);
    $controller = new InventoryController($service);
    $controller->handle('DELETE', $auth->getUser());
});

// Termos de Responsabilidade e Assinatura Digital
$router->addRoute('termo', 'GET', function () use ($auth) {
    $repo = new \App\Api\Repositories\TermoRepository();
    $invRepo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\TermoService($repo, $invRepo);
    $controller = new TermoController($service);
    $controller->handle('GET', $auth->getUser());
})->addRoute('termo', 'POST', function () use ($auth) {
    $repo = new \App\Api\Repositories\TermoRepository();
    $invRepo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\TermoService($repo, $invRepo);
    $controller = new TermoController($service);
    $controller->handle('POST', $auth->getUser());
})->addRoute('termo', 'DELETE', function () use ($auth) {
    $repo = new \App\Api\Repositories\TermoRepository();
    $invRepo = new \App\Api\Repositories\InventoryRepository();
    $service = new \App\Api\Services\TermoService($repo, $invRepo);
    $controller = new TermoController($service);
    $controller->handle('DELETE', $auth->getUser());
});

// Admin Audit & Access Control
$router->addRoute('admin-audit', 'GET', function () use ($auth) {
    $ctrl = new AdminAuditController($auth->getUser());
    $action = $_GET['action'] ?? 'audit-logs';

    if ($action === 'stats') {
        $ctrl->stats();
    } elseif ($action === 'audit-logs') {
        $ctrl->auditLogs();
    } elseif ($action === 'access-logs') {
        $ctrl->accessLogs();
    } elseif ($action === 'active-sessions') {
        $ctrl->activeSessions();
    } elseif ($action === 'detail') {
        $ctrl->detail();
    } else {
        Response::error('Ação não encontrada', 404);
    }
});

// Preditiva Parse (Infratel CLIMA -> Preditiva Parse)
$router->addRoute('preditiva-parse', 'POST', function () {
    (new \App\Api\Controllers\PreditivaParseController())->parse();
});

// Gestão de Horas e Ponto
$router->addRoute('horas', 'GET', function () {
    $action = $_GET['action'] ?? 'banco';
    $controller = new \App\Api\Controllers\PontoController();
    if ($action === 'banco') {
        $controller->getBancoHoras();
    } elseif ($action === 'extrato') {
        $controller->getExtrato();
    } elseif ($action === 'he-simplificada') {
        $controller->getHorasExtrasSimplificadas();
    } elseif ($action === 'filtros') {
        $controller->getFilterOptions();
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
})->addRoute('horas', 'POST', function () {
    $action = $_GET['action'] ?? '';
    $controller = new \App\Api\Controllers\PontoController();
    if ($action === 'anotacao-he') {
        $controller->saveAnotacaoHe();
    } elseif ($action === 'anotacao-bh') {
        $controller->saveAnotacaoBh();
    } elseif ($action === 'upload-pdfs') {
        $controller->uploadPdfs();
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
});

// Plantão & Controle de H.E. / Sobreaviso
$router->addRoute('plantao', 'GET', function () {
    $action = $_GET['action'] ?? 'controle';
    $controller = new \App\Api\Controllers\PlantaoController();
    if ($action === 'controle') {
        $controller->getControle();
    } elseif ($action === 'escalas') {
        $controller->getEscalas();
    } elseif ($action === 'export-escalas-xlsx') {
        $controller->exportEscalasXlsx();
    } elseif ($action === 'opcoes') {
        $controller->getOptions();
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
})->addRoute('plantao', 'POST', function () use ($auth) {
    $action = $_GET['action'] ?? '';
    $controller = new \App\Api\Controllers\PlantaoController();
    if ($action === 'controle') {
        $controller->saveControle(null, $auth->getUser());
    } elseif ($action === 'escala') {
        $controller->saveEscala(null, $auth->getUser());
    } elseif ($action === 'especial') {
        $controller->saveEspecial(null, $auth->getUser());
    } elseif ($action === 'importar-escalas') {
        $controller->importEscalas(null, $auth->getUser());
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
})->addRoute('plantao', 'PUT', function () use ($auth) {
    $action = $_GET['action'] ?? '';
    $controller = new \App\Api\Controllers\PlantaoController();
    if ($action === 'controle') {
        $controller->saveControle(null, $auth->getUser());
    } elseif ($action === 'escala') {
        $controller->updateEscala();
    } elseif ($action === 'especial') {
        $controller->updateEspecial();
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
})->addRoute('plantao', 'DELETE', function () use ($auth) {
    $action = $_GET['action'] ?? '';
    $controller = new \App\Api\Controllers\PlantaoController();
    if ($action === 'controle') {
        $controller->deleteControle(null, $auth->getUser());
    } elseif ($action === 'escala') {
        $controller->deleteEscala();
    } elseif ($action === 'especial') {
        $controller->deleteEspecial();
    } else {
        \App\Api\Helpers\Response::error('Ação não encontrada', 404);
    }
});

// Dispatch
try {
    $router->dispatch($route, $method);
} catch (\Throwable $e) {
    http_response_code(500);
    $message = Env::get('APP_DEBUG', 'false') === 'true'
        ? $e->getMessage()
        : 'Erro interno do servidor';
    echo json_encode([
        'success' => false,
        'message' => $message
    ]);
}
