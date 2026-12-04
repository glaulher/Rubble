<?php
declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Services\InventoryService;
use App\Api\Helpers\ImageStorageHelper;
use App\Api\Helpers\Response;
use App\Api\Helpers\Request;

class InventoryController
{
    private InventoryService $service;

    public function __construct(InventoryService $service)
    {
        $this->service = $service;
    }

    public function handle(string $method, array|object|null $user = null): void
    {
        $action = $_GET['action'] ?? null;

        if ($method === 'GET') {
            if ($action === 'photo') {
                $this->photo();
            } elseif ($action === 'get' || (isset($_GET['id']) && !in_array($action, ['technicians', 'cc-options', 'export-csv', 'export-xlsx'], true))) {
                $this->get();
            } elseif ($action === 'technicians') {
                $this->technicians();
            } elseif ($action === 'cc-options') {
                $this->ccOptions();
            } elseif ($action === 'export-csv') {
                $this->exportCsv();
            } elseif ($action === 'export-xlsx') {
                $this->exportXlsx();
            } else {
                $this->list();
            }
        } elseif ($method === 'POST') {
            if ($action === 'upload-photos') {
                $this->uploadPhotos();
            } elseif ($action === 'add-cc-option') {
                $this->addCcOption();
            } else {
                $this->create($user);
            }
        } elseif ($method === 'PUT') {
            $this->update();
        } elseif ($method === 'DELETE') {
            if ($action === 'delete-photo') {
                $this->deletePhoto();
            } elseif ($action === 'delete-cc-option') {
                $this->deleteCcOption();
            } else {
                $this->delete();
            }
        } else {
            Response::json(['success' => false, 'message' => 'Método não permitido.'], 405);
        }
    }

    public function list(): void
    {
        $filters = [
            'search' => $_GET['search'] ?? '',
            'status' => $_GET['status'] ?? '',
            'categoria' => $_GET['categoria'] ?? ''
        ];
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 20)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        $res = $this->service->list($filters, $limit, $offset);
        Response::json($res);
    }

    public function index(): void
    {
        $this->list();
    }

    public function get(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $res = $this->service->get($id);
        Response::json($res, $res['success'] ? 200 : 404);
    }

    public function technicians(): void
    {
        $res = $this->service->getTechnicians();
        Response::json($res);
    }

    public function ccOptions(): void
    {
        $res = $this->service->listCcOptions();
        Response::json($res);
    }

    public function addCcOption(): void
    {
        $body = Request::getBody();
        $value = (string) ($body['value'] ?? '');
        $res = $this->service->addCcOption($value);
        Response::json($res, $res['success'] ? 201 : 400);
    }

    public function deleteCcOption(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        if ($id <= 0) {
            try {
                $body = Request::getBody();
                $id = (int) ($body['id'] ?? 0);
            } catch (\Throwable) {
                $id = 0;
            }
        }
        $res = $this->service->deleteCcOption($id);
        Response::json($res, $res['success'] ? 200 : 400);
    }

    public function exportCsv(): void
    {
        $filters = [
            'search' => $_GET['search'] ?? '',
            'status' => $_GET['status'] ?? '',
            'categoria' => $_GET['categoria'] ?? ''
        ];
        $limit = max(1, min(10000, (int)($_GET['limit'] ?? 10000)));
        $res = $this->service->list($filters, $limit, 0);
        Response::json($res);
    }

    public function exportXlsx(): void
    {
        $filters = [
            'search' => $_GET['search'] ?? '',
            'status' => $_GET['status'] ?? '',
            'categoria' => $_GET['categoria'] ?? ''
        ];

        $res = $this->service->exportXlsx($filters);
        if (!($res['success'] ?? false)) {
            Response::json(
                ['success' => false, 'message' => $res['message'] ?? 'Erro ao exportar planilha Excel.'],
                (int) ($res['code'] ?? 400)
            );
            return;
        }

        $outputPath = (string) ($res['output_path'] ?? '');
        if ($outputPath === '' || !is_file($outputPath)) {
            Response::json(['success' => false, 'message' => 'Arquivo Excel não foi gerado.'], 500);
            return;
        }

        $rawSearch = trim((string) $filters['search']);
        $safeSuffix = $rawSearch !== ''
            ? '_' . preg_replace('/[^a-zA-Z0-9_-]+/', '_', $rawSearch)
            : '';
        $safeSuffix = trim($safeSuffix, '_');
        $downloadName = $safeSuffix !== '' ? 'inventario_' . $safeSuffix . '.xlsx' : 'inventario.xlsx';

        if (Response::$exitEnabled && ob_get_level()) {
            ob_end_clean();
        }

        if (!headers_sent()) {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $downloadName . '"');
            header('Content-Length: ' . (string) filesize($outputPath));
            header('Access-Control-Expose-Headers: Content-Disposition');
            header('Cache-Control: no-cache, no-store, must-revalidate');
        }

        readfile($outputPath);
        @unlink($outputPath);

        if (Response::$exitEnabled) {
            exit;
        }
    }

    public function create(array|object|null $user = null): void
    {
        $body = Request::getBody();
        $userId = null;
        if (is_array($user)) {
            $userId = isset($user['id']) ? (int)$user['id'] : (isset($user['user_id']) ? (int)$user['user_id'] : null);
        } elseif (is_object($user)) {
            $userId = isset($user->id) ? (int)$user->id : (isset($user->user_id) ? (int)$user->user_id : null);
        }
        $res = $this->service->create($body, $userId);
        Response::json($res, $res['success'] ? 201 : 400);
    }

    public function update(): void
    {
        $body = Request::getBody();
        $id = (int)($_GET['id'] ?? ($body['id'] ?? 0));
        $res = $this->service->update($id, $body);
        Response::json($res, $res['success'] ? 200 : 400);
    }

    public function delete(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            try {
                $body = Request::getBody();
                $id = (int)($body['id'] ?? 0);
            } catch (\Throwable) {
                $id = 0;
            }
        }
        $res = $this->service->delete($id);
        Response::json($res, $res['success'] ? 200 : 400);
    }

    public function uploadPhotos(): void
    {
        $id = (int) ($_POST['id'] ?? $_GET['id'] ?? 0);
        $files = ImageStorageHelper::extractUploadedFiles('fotos');
        $res = $this->service->uploadPhotos($id, $files);
        Response::json($res, $res['success'] ? 200 : 400);
    }

    public function deletePhoto(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $file = (string) ($_GET['file'] ?? '');
        if ($id <= 0 || $file === '') {
            try {
                $body = Request::getBody();
                if ($id <= 0) {
                    $id = (int) ($body['id'] ?? 0);
                }
                if ($file === '') {
                    $file = (string) ($body['file'] ?? '');
                }
            } catch (\Throwable) {
            }
        }
        $res = $this->service->deletePhoto($id, $file);
        Response::json($res, $res['success'] ? 200 : 400);
    }

    public function photo(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $file = (string) ($_GET['file'] ?? '');
        $path = $this->service->getPhotoPath($id, $file);

        if ($path === null) {
            Response::json(['success' => false, 'message' => 'Foto não encontrada.'], 404);
            return;
        }

        if (Response::$exitEnabled && ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: ' . ImageStorageHelper::getMimeTypeForPath($path));
        header('Content-Length: ' . (string) filesize($path));
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        if (Response::$exitEnabled) {
            exit;
        }
    }
}
