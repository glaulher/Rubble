<?php

declare(strict_types=1);

namespace App\Api\Controllers;

use App\Api\Helpers\Request;
use App\Api\Helpers\Response;
use App\Api\Services\PlantaoService;

class PlantaoController
{
    private PlantaoService $service;

    public function __construct(?PlantaoService $service = null)
    {
        $this->service = $service ?? new PlantaoService();
    }

    public function getControle(): void
    {
        try {
            $competencia = isset($_GET['competencia']) && trim((string) $_GET['competencia']) !== ''
                ? trim((string) $_GET['competencia'])
                : date('Y-m');

            $filters = [
                'tipo_ciclo' => isset($_GET['tipo_ciclo']) && trim((string) $_GET['tipo_ciclo']) !== ''
                    ? trim((string) $_GET['tipo_ciclo'])
                    : '16_15',
                'data_inicio' => isset($_GET['data_inicio']) && trim((string) $_GET['data_inicio']) !== ''
                    ? trim((string) $_GET['data_inicio'])
                    : null,
                'data_fim' => isset($_GET['data_fim']) && trim((string) $_GET['data_fim']) !== ''
                    ? trim((string) $_GET['data_fim'])
                    : null,
                'cc' => isset($_GET['cc']) && trim((string) $_GET['cc']) !== '' ? trim((string) $_GET['cc']) : null,
                'status_lancamento' => isset($_GET['status_lancamento']) && trim((string) $_GET['status_lancamento']) !== ''
                    ? trim((string) $_GET['status_lancamento'])
                    : null,
                'busca' => isset($_GET['busca']) && trim((string) $_GET['busca']) !== '' ? trim((string) $_GET['busca']) : null,
            ];

            $result = $this->service->getControle($competencia, $filters);
            Response::json(array_merge(['success' => true], $result));
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function saveControle(?array $bodyOverride = null, mixed $authUser = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $username = $this->extractUsername($authUser);
            $this->service->saveControleLancamento($body, $username);
            Response::json([
                'success' => true,
                'message' => 'Controle atualizado com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function deleteControle(?array $bodyOverride = null, mixed $authUser = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $colaboradorId = (int) ($_GET['colaborador_id'] ?? $body['colaborador_id'] ?? 0);
            $competencia = trim((string) ($_GET['competencia'] ?? $body['competencia'] ?? ''));
            $username = $this->extractUsername($authUser);

            $this->service->deleteControleLinha($colaboradorId, $competencia, $username);
            Response::json([
                'success' => true,
                'message' => 'Registro removido deste ciclo.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function getOptions(): void
    {
        try {
            $options = $this->service->getOptions();
            Response::json(array_merge(['success' => true], $options));
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function getEscalas(): void
    {
        try {
            $filters = [
                'data_inicio' => isset($_GET['data_inicio']) && trim((string) $_GET['data_inicio']) !== ''
                    ? trim((string) $_GET['data_inicio'])
                    : null,
                'data_fim' => isset($_GET['data_fim']) && trim((string) $_GET['data_fim']) !== ''
                    ? trim((string) $_GET['data_fim'])
                    : null,
            ];

            $result = $this->service->getEscalas($filters);
            Response::json(array_merge(['success' => true], $result));
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function exportEscalasXlsx(): void
    {
        try {
            $filters = [
                'data_inicio' => isset($_GET['data_inicio']) && trim((string) $_GET['data_inicio']) !== ''
                    ? trim((string) $_GET['data_inicio'])
                    : null,
                'data_fim' => isset($_GET['data_fim']) && trim((string) $_GET['data_fim']) !== ''
                    ? trim((string) $_GET['data_fim'])
                    : null,
            ];

            $res = $this->service->exportEscalasXlsx($filters);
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

            $downloadName = 'escala_plantao_' . date('Ymd_His') . '.xlsx';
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
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function saveEscala(?array $bodyOverride = null, mixed $authUser = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $userId = $this->extractUserId($authUser);
            $id = $this->service->saveEscala($body, $userId);
            Response::json([
                'success' => true,
                'id' => $id,
                'message' => 'Escala salva com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function importEscalas(?array $bodyOverride = null, mixed $authUser = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $userId = $this->extractUserId($authUser);
            $summary = $this->service->importEscalasBatch($body, $userId);
            Response::json(array_merge([
                'success' => true,
                'message' => 'Escalas importadas com sucesso.',
            ], $summary));
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function updateEscala(?array $bodyOverride = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $id = (int) ($_GET['id'] ?? $body['id'] ?? 0);
            $this->service->updateEscala($id, $body);
            Response::json([
                'success' => true,
                'id' => $id,
                'message' => 'Escala atualizada com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function deleteEscala(?array $bodyOverride = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $id = (int) ($_GET['id'] ?? $body['id'] ?? 0);
            $this->service->deleteEscala($id);
            Response::json([
                'success' => true,
                'message' => 'Escala removida com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function saveEspecial(?array $bodyOverride = null, mixed $authUser = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $userId = $this->extractUserId($authUser);
            $id = $this->service->savePlantaoEspecial($body, $userId);
            Response::json([
                'success' => true,
                'id' => $id,
                'message' => 'Plantão especial salvo com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function updateEspecial(?array $bodyOverride = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $id = (int) ($_GET['id'] ?? $body['id'] ?? 0);
            $this->service->updatePlantaoEspecial($id, $body);
            Response::json([
                'success' => true,
                'id' => $id,
                'message' => 'Plantão especial atualizado com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    public function deleteEspecial(?array $bodyOverride = null): void
    {
        try {
            $body = $bodyOverride ?? Request::body();
            $id = (int) ($_GET['id'] ?? $body['id'] ?? 0);
            $this->service->deletePlantaoEspecial($id);
            Response::json([
                'success' => true,
                'message' => 'Plantão especial removido com sucesso.',
            ]);
            return;
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 400);
            return;
        } catch (\Throwable $e) {
            Response::serverError($e);
            return;
        }
    }

    private function extractUsername(mixed $authUser): ?string
    {
        if (is_object($authUser)) {
            $val = $authUser->username ?? $authUser->nome ?? null;
            return $val !== null ? (string) $val : null;
        }
        if (is_array($authUser)) {
            $val = $authUser['username'] ?? $authUser['nome'] ?? null;
            return $val !== null ? (string) $val : null;
        }

        return null;
    }

    private function extractUserId(mixed $authUser): ?int
    {
        $raw = null;
        if (is_object($authUser)) {
            $raw = $authUser->user_id ?? $authUser->id ?? null;
        } elseif (is_array($authUser)) {
            $raw = $authUser['user_id'] ?? $authUser['id'] ?? null;
        }

        return $raw !== null && (int) $raw > 0 ? (int) $raw : null;
    }
}
