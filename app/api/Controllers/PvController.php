<?php

namespace App\Api\Controllers;

use App\Api\Services\PvService;
use App\Api\Repositories\PvRepository;
use App\Api\Helpers\Response;
use App\Api\Helpers\Request;
use App\Api\Helpers\Validator;
use App\Api\Helpers\Cache;
use App\Api\Services\AuditService;

class PvController
{
    private const ALLOWED_SORT = ['pv.id', 'pv.numero_pv', 'pv.data', 'pv.local', 'worst_status', 'itens_count', 'valor_total'];
    private const CYCLE_REGEX = '/^\d{4}-(0[1-9]|1[0-2])$/';
    private const OS_REGEX = '/^[a-zA-Z0-9]{1,20}$/';

    private PvService $service;

    public function __construct(?PvService $service = null)
    {
        $this->service = $service ?? new PvService();
    }

    /*
    |--------------------------------------------------------------------------
    | LIST
    |--------------------------------------------------------------------------
    */

    public function listAll(): void
    {
        try {

            $limit =
                (int) ($_GET['limit'] ?? 20);

            $offset =
                (int) ($_GET['offset'] ?? 0);

            $search =
                trim($_GET['search'] ?? '');

            $status =
                isset($_GET['status']) && $_GET['status'] !== ''
                    ? $_GET['status']
                    : null;

            $cycle =
                isset($_GET['ciclo']) && $_GET['ciclo'] !== ''
                    ? $_GET['ciclo']
                    : null;

            $sortBy =
                trim($_GET['sort_by'] ?? '') ?: 'pv.id';
            $sortBy = in_array($sortBy, self::ALLOWED_SORT) ? $sortBy : 'pv.id';

            $sortDir =
                trim($_GET['sort_dir'] ?? '') ?: 'DESC';
            $sortDir = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

            $data =
                $this->service->listAll(
                    $limit,
                    $offset,
                    $search,
                    $status,
                    $cycle,
                    $sortBy,
                    $sortDir
                );

            Response::json([
                'success' => true,
                'message' => 'PVs listadas com sucesso',
                'data' => $data['items'],
                'total' => $data['total'],
                'total_valor' => $data['total_valor'],
                'limit' => $limit,
                'offset' => $offset,
                '_hash' => md5(serialize($data['items'])),
            ]);

        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GET BY ID
    |--------------------------------------------------------------------------
    */

    public function getById(): void
    {
        try {

            $id = Request::get('id');
            $numeroPv = Request::get('numero_pv');

            if (!$id && !$numeroPv) {
                Response::error(
                    'ID ou número da PV obrigatório',
                    400
                );
                return;
            }

            $data = $id
                ? $this->service->getById((int) $id)
                : $this->service->getByNumberPv((string) $numeroPv);

            if (!$data) {

                Response::notFound(
                    'PV não encontrada'
                );
                return;
            }

            Response::success(
                'PV encontrada',
                $data
            );

        } catch (\Throwable $e) {

            Response::serverError($e, 400);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE
    |--------------------------------------------------------------------------
    */

    public function save(): void
    {
        try {

            $data =
                Request::body();

            Validator::required($data, [
                'local',
                'equipamento_id',
            ]);

            Validator::integer($data, 'equipamento_id');

            if (!empty($data['ciclo']) && !preg_match(self::CYCLE_REGEX, $data['ciclo'])) {
                Response::error('Formato de ciclo inválido. Use AAAA-MM (ex: 2026-06)', 400);
                return;
            }

            if (empty($data['itens']) || !is_array($data['itens'])) {
                Response::error(
                    'Adicione pelo menos um item à PV',
                    400
                );
                return;
            }

            if (empty($data['os']) || trim($data['os']) === '') {
                Response::error('Informe pelo menos uma OS', 400);
                return;
            }

            $osList = array_map('trim', explode(',', $data['os']));
            foreach ($osList as $os) {
                if ($os !== '' && !preg_match(self::OS_REGEX, $os)) {
                    Response::error("A OS '$os' tem formato inválido. Use apenas letras e números (1 a 20 caracteres)", 400);
                    return;
                }
            }

            $id =
                $this->service->save(
                    $data
                );

            $itensCount = is_array($data['items'] ?? null) ? count($data['items']) : 0;
            AuditService::logChange(
                null,
                'pv',
                "PV #{$id}",
                'create',
                "Cadastrou a PV #{$id} para o local '" . ($data['local'] ?? '') . "' com {$itensCount} itens",
                null,
                ['id' => $id, 'local' => $data['local'] ?? '', 'total_itens' => $itensCount, 'os' => $data['os'] ?? '']
            );

            Response::success(
                'PV salva com sucesso',
                ['id' => $id],
                201
            );

        } catch (\Exception $e) {

            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DUPLICATE
    |--------------------------------------------------------------------------
    */

    public function duplicate(): void
    {
        try {
            $id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

            if ($id <= 0) {
                Response::error('ID da PV inválido', 400);
                return;
            }

            $newId = $this->service->duplicate($id);

            Response::success('PV duplicada com sucesso', ['id' => $newId]);

        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    public function update(): void
    {
        try {

            $data =
                Request::body();

            Validator::required($data, [
                'id',
                'local',
                'equipamento_id',
            ]);

            Validator::integer($data, 'id');
            Validator::integer($data, 'equipamento_id');

            if (!empty($data['ciclo']) && !preg_match(self::CYCLE_REGEX, $data['ciclo'])) {
                Response::error('Formato de ciclo inválido. Use AAAA-MM (ex: 2026-06)', 400);
                return;
            }

            if (empty($data['os']) || trim($data['os']) === '') {
                Response::error('Informe pelo menos uma OS', 400);
                return;
            }

            $osList = array_map('trim', explode(',', $data['os']));
            foreach ($osList as $os) {
                if ($os !== '' && !preg_match(self::OS_REGEX, $os)) {
                    Response::error("A OS '$os' tem formato inválido. Use apenas letras e números (1 a 20 caracteres)", 400);
                    return;
                }
            }

            $this->service->update(
                $data
            );

            AuditService::logChange(
                null,
                'pv',
                "PV #{$data['id']}",
                'update',
                "Atualizou a PV #{$data['id']} (Local: " . ($data['local'] ?? '') . ")",
                null,
                ['id' => $data['id'], 'local' => $data['local'] ?? '', 'os' => $data['os'] ?? '']
            );

            Response::success(
                'PV atualizada com sucesso'
            );

        } catch (\Exception $e) {

            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE STATUS
    |--------------------------------------------------------------------------
    */

    public function updateStatus(): void
    {
        try {

            $data =
                Request::body();

            Validator::required($data, [
                'pv_id',
                'status',
            ]);

            Validator::integer(
                $data,
                'pv_id'
            );

            $this->service->updateItemsByWorstStatus(
                (int) $data['pv_id'],
                $data['status']
            );

            AuditService::logChange(
                null,
                'pv',
                "PV #{$data['pv_id']}",
                'status_change',
                "Alterou status dos itens da PV #{$data['pv_id']} para '" . $data['status'] . "'",
                null,
                ['pv_id' => (int) $data['pv_id'], 'novo_status' => $data['status']]
            );

            Response::success(
                'Status atualizado com sucesso'
            );

        } catch (\Exception $e) {

            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LIST LOCALS
    |--------------------------------------------------------------------------
    */

    public function getLocals(): void
    {
        try {

            $data =
                $this->service->listLocations();

            Response::success(
                'Locais listados com sucesso',
                $data
            );

        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SOFT DELETE
    |--------------------------------------------------------------------------
    */

    public function delete(): void
    {
        try {

            $data =
                Request::body();

            Validator::required($data, [
                'id',
            ]);

            Validator::integer(
                $data,
                'id'
            );

            $this->service->delete(
                (int) $data['id']
            );

            Cache::invalidateGroup('pv_list:');

            AuditService::logChange(
                null,
                'pv',
                "PV #{$data['id']}",
                'delete',
                "Excluiu a PV #{$data['id']}",
                null,
                ['id' => (int) $data['id']]
            );

            Response::success(
                'PV excluída com sucesso'
            );

        } catch (\Exception $e) {

            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {

            Response::serverError($e);
        }
    }

    public function deleteItem(): void
    {
        try {
            $data = Request::body();
            Validator::required($data, ['item_id']);
            Validator::integer($data, 'item_id');

            $result = $this->service->deleteItem((int) $data['item_id']);

            if (!$result['success']) {
                Response::error('Item não encontrado', 404);
                return;
            }

            Cache::invalidateGroup('pv_list:');

            AuditService::logChange(
                null,
                'pv',
                "Item #{$data['item_id']}",
                'delete',
                "Excluiu o item #{$data['item_id']} da PV #{$result['pvId']}" . ($result['autoDeletedPv'] ? ' (PV foi removida automaticamente por ficar sem itens)' : ''),
                null,
                ['item_id' => (int) $data['item_id'], 'pv_id' => $result['pvId'], 'auto_deleted_pv' => $result['autoDeletedPv']]
            );

            if ($result['autoDeletedPv']) {
                Response::success('Item excluído. PV sem itens foi removida automaticamente.', [
                    'autoDeletedPv' => true,
                    'pvId' => $result['pvId'],
                ]);
            } else {
                Response::success('Item excluído com sucesso', [
                    'autoDeletedPv' => false,
                    'pvId' => $result['pvId'],
                ]);
            }
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
        } catch (\Throwable $e) {
            Response::serverError($e);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOOKUP LPU ITEM
    |--------------------------------------------------------------------------
    */

    public function lookupItem(): void
    {
        try {

            $lpuOrigin =
                $_GET['lpu_origem'] ?? '';

            $itemNumber =
                (int) ($_GET['numero_item'] ?? 0);

            if (empty($lpuOrigin) || $itemNumber <= 0) {

                Response::error(
                    'lpu_origem e numero_item são obrigatórios',
                    400
                );
                return;
            }

            $result =
                $this->service->lookupLpuItem(
                    $lpuOrigin,
                    $itemNumber
                );

            if (!$result) {

                Response::notFound(
                    'Item não encontrado na tabela informada'
                );
                return;
            }

            Response::success(
                'Item encontrado',
                $result
            );

        } catch (\Throwable $e) {

            Response::serverError($e, 400);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SEARCH LPU ITEMS (AUTOCOMPLETE)
    |--------------------------------------------------------------------------
    */

    public function searchLpuItems(): void
    {
        try {
            $lpuOrigin = $_GET['lpu_origem'] ?? '';
            $query = trim($_GET['q'] ?? '');

            if (empty($lpuOrigin)) {
                Response::error('lpu_origem é obrigatório', 400);
                return;
            }

            if (strlen($query) < 2) {
                Response::success('Resultados', []);
                return;
            }

            $result = $this->service->searchLpuItems($lpuOrigin, $query);

            Response::success('Resultados', $result);
        } catch (\Throwable $e) {
            Response::serverError($e, 400);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SEARCH OS
    |--------------------------------------------------------------------------
    */

    public function searchOs(): void
    {
        try {
            $query = trim($_GET['q'] ?? '');

            $result = $this->service->searchTicketsByOs($query);

            Response::success('Resultados', $result);
        } catch (\Throwable $e) {
            Response::serverError($e, 400);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LIST BY IDS
    |--------------------------------------------------------------------------
    */

    public function listByIds(): void
    {
        try {
            $idsParam = $_GET['ids'] ?? '';
            if (empty($idsParam)) {
                Response::error('Parâmetro ids é obrigatório', 400);
                return;
            }

            $ids = array_map('intval', explode(',', $idsParam));
            $ids = array_filter($ids, fn($id) => $id > 0);

            if (empty($ids)) {
                Response::error('IDs inválidos', 400);
                return;
            }

            $pvsData = $this->service->getListByIds($ids);
            if (empty($pvsData)) {
                Response::error('Nenhuma PV encontrada', 404);
                return;
            }

            $result = array_map(fn($pv) => [
                'id' => (int) $pv['id'],
                'numero_pv' => $pv['numero_pv'] ?? '',
                'local' => $pv['local'] ?? '',
                'equipamento_id' => isset($pv['equipamento_id']) ? (int) $pv['equipamento_id'] : null,
                'equipamento' => $pv['equipamento'] ?? '',
                'uf' => $pv['uf'] ?? '',
                'localidade' => $pv['localidade'] ?? '',
                'local_do_endereco' => $pv['local_do_endereco'] ?? '',
                'os' => $pv['os'] ?? '',
            ], $pvsData);

            Response::success('PVs encontradas', ['pvs' => $result]);

        } catch (\Throwable $e) {
            error_log('Erro ao listar PVs por IDs: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            Response::error('Erro ao carregar PVs', 400);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VIEW OS PDF
    |--------------------------------------------------------------------------
    */

    public function viewOs(): void
    {
        try {
            $os = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['os'] ?? '');
            if (empty($os)) {
                Response::error('Número da OS não informado ou inválido', 400);
                return;
            }

            $path = PvRepository::OS_DIR . '/' . $os . '.pdf';

            if (!file_exists($path)) {
                http_response_code(404);
                header('Content-Type: text/html; charset=UTF-8');
                echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>OS não encontrada</title>'
                    . '<style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;background:#0f172a;color:#f8fafc;}'
                    . '.box{text-align:center;padding:2rem;background:#1e293b;border-radius:1rem;box-shadow:0 10px 25px rgba(0,0,0,0.3);max-width:420px;}'
                    . 'h1{font-size:1.4rem;margin-bottom:0.5rem;color:#f87171;}'
                    . 'p{color:#94a3b8;font-size:0.95rem;line-height:1.5;}</style></head>'
                    . '<body><div class="box"><h1>PDF não encontrado</h1><p>O arquivo PDF para a OS <strong>' . htmlspecialchars($os, ENT_QUOTES, 'UTF-8') . '</strong> não foi localizado no servidor.</p></div></body></html>';
                if (Response::$exitEnabled) {
                    exit;
                }
                return;
            }

            if (Response::$exitEnabled && ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $os . '.pdf"');
            header('Content-Length: ' . (string) filesize($path));
            header('Cache-Control: private, max-age=3600');
            readfile($path);
            if (Response::$exitEnabled) {
                exit;
            }
        } catch (\Throwable $e) {
            Response::serverError($e);
        }
    }
}
