<?php

declare(strict_types=1);

namespace App\Api\Services;

use App\Api\Helpers\ImageStorageHelper;
use App\Api\Repositories\InventoryRepository;
use App\Api\Repositories\SolicitacaoCompraRepository;

class InventoryService
{
    private InventoryRepository $repository;
    private string $imageDir;
    private string $pythonExporterPath;
    private const ALLOWED_CATEGORIES = ['veiculo', 'ferramenta', 'material', 'celular_ti', 'equipamento', 'outros'];

    public function __construct(InventoryRepository $repository, ?string $imageDir = null, ?string $pythonExporterPath = null)
    {
        $this->repository = $repository;
        $this->imageDir = $imageDir ?? SolicitacaoCompraRepository::IMAGE_DIR;
        $this->pythonExporterPath = $pythonExporterPath ?? dirname(__DIR__) . '/Python/inventory_xlsx_exporter.py';
    }

    public function list(array $filters, int $limit, int $offset): array
    {
        $items = $this->repository->list($filters, $limit, $offset);
        $total = $this->repository->count($filters);
        $totalEmPosse = $this->repository->countEmPosse();
        return [
            'success' => true,
            'data' => $items,
            'total' => $total,
            'total_em_posse' => $totalEmPosse,
        ];
    }

    public function get(int $id): array
    {
        $item = $this->repository->findById($id);
        if (!$item) {
            return ['success' => false, 'message' => 'Item de inventário não encontrado.'];
        }
        return ['success' => true, 'data' => $item->toArray()];
    }

    public function create(array $data, ?int $userId): array
    {
        $validation = $this->validate($data);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['message']];
        }

        if (array_key_exists('cc', $data)) {
            $data['cc'] = $this->normalizeCc($data['cc']);
        }

        $id = $this->repository->create($data, $userId);
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Erro ao salvar item de inventário no banco de dados.'];
        }

        return ['success' => true, 'message' => 'Item cadastrado com sucesso.', 'data' => ['id' => $id]];
    }

    public function update(int $id, array $data): array
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Item não encontrado para atualização.'];
        }

        $validation = $this->validate($data);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['message']];
        }

        if (array_key_exists('cc', $data)) {
            $data['cc'] = $this->normalizeCc($data['cc']);
        }

        $success = $this->repository->update($id, $data);
        if (!$success) {
            return ['success' => false, 'message' => 'Erro ao atualizar item de inventário.'];
        }

        return ['success' => true, 'message' => 'Item atualizado com sucesso.'];
    }

    public function delete(int $id): array
    {
        $existing = $this->repository->findById($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Item não encontrado para exclusão.'];
        }

        $success = $this->repository->delete($id);
        if ($success) {
            foreach ($existing->fotos as $filename) {
                $this->unlinkPhotoIfUnused($filename);
            }
            return ['success' => true, 'message' => 'Item excluído com sucesso.'];
        }

        return ['success' => false, 'message' => 'Erro ao excluir item.'];
    }

    public function uploadPhotos(int $id, array $files): array
    {
        if ($id <= 0) {
            return ['success' => false, 'message' => 'ID do item inválido.'];
        }

        $existing = $this->repository->findById($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Item de inventário não encontrado.'];
        }

        if (empty($files)) {
            return ['success' => false, 'message' => 'Nenhuma foto enviada.'];
        }

        try {
            ImageStorageHelper::validatePhotos($files, count($existing->fotos));
            $savedPaths = ImageStorageHelper::savePhotos('INV_' . $id, $files, $this->imageDir);
        } catch (\InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\RuntimeException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        $newFilenames = array_map('basename', $savedPaths);
        $merged = array_values(array_merge($existing->fotos, $newFilenames));

        $updated = $this->repository->updateFotos($id, $merged);
        if (!$updated) {
            foreach ($savedPaths as $path) {
                if (file_exists($path)) {
                    @unlink($path);
                }
            }
            return ['success' => false, 'message' => 'Erro ao vincular fotos ao item de inventário.'];
        }

        return [
            'success' => true,
            'message' => 'Fotos anexadas com sucesso.',
            'data' => ['fotos' => $merged],
        ];
    }

    public function deletePhoto(int $id, string $filename): array
    {
        $safeName = basename(trim($filename));
        if ($id <= 0 || $safeName === '' || $safeName !== trim($filename)) {
            return ['success' => false, 'message' => 'Parâmetros inválidos para remoção da foto.'];
        }

        $existing = $this->repository->findById($id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Item de inventário não encontrado.'];
        }

        if (!in_array($safeName, $existing->fotos, true)) {
            return ['success' => false, 'message' => 'Foto não encontrada neste item.'];
        }

        $remaining = array_values(array_filter(
            $existing->fotos,
            static fn (string $f) => $f !== $safeName
        ));

        if (!$this->repository->updateFotos($id, $remaining)) {
            return ['success' => false, 'message' => 'Erro ao remover foto do item.'];
        }

        $this->unlinkPhotoIfUnused($safeName);

        return [
            'success' => true,
            'message' => 'Foto removida com sucesso.',
            'data' => ['fotos' => $remaining],
        ];
    }

    public function getPhotoPath(int $id, string $filename): ?string
    {
        $safeName = basename(trim($filename));
        if ($id <= 0 || $safeName === '' || $safeName !== trim($filename)) {
            return null;
        }

        $existing = $this->repository->findById($id);
        if (!$existing || !in_array($safeName, $existing->fotos, true)) {
            return null;
        }

        $path = rtrim($this->imageDir, '/\\') . '/' . $safeName;
        return is_file($path) ? $path : null;
    }

    private function unlinkPhotoIfUnused(string $filename): void
    {
        $safeName = basename($filename);
        if ($safeName === '') {
            return;
        }
        if ($this->repository->countPhotoReferences($safeName) === 0) {
            $path = rtrim($this->imageDir, '/\\') . '/' . $safeName;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    public function getTechnicians(): array
    {
        return [
            'success' => true,
            'data' => $this->repository->getDistinctTechnicians(),
        ];
    }

    public function listCcOptions(): array
    {
        return [
            'success' => true,
            'data' => $this->repository->listCcOptions(),
        ];
    }

    public function addCcOption(string $value): array
    {
        $normalized = $this->normalizeCc($value);
        if ($normalized === null) {
            return ['success' => false, 'message' => 'Valor do centro de custo é obrigatório.'];
        }

        $this->repository->addCcOption($normalized);

        return [
            'success' => true,
            'message' => 'Centro de custo adicionado com sucesso.',
            'data' => $this->repository->listCcOptions(),
        ];
    }

    public function deleteCcOption(int $id): array
    {
        if ($id <= 0) {
            return ['success' => false, 'message' => 'ID do centro de custo inválido.'];
        }

        $option = $this->repository->findCcOptionById($id);
        if (!$option) {
            return ['success' => false, 'message' => 'Centro de custo não encontrado.'];
        }

        if ($this->repository->ccOptionInUse($option['valor'])) {
            return ['success' => false, 'message' => 'Não é possível excluir: centro de custo em uso por registros.'];
        }

        if (!$this->repository->deleteCcOption($id)) {
            return ['success' => false, 'message' => 'Erro ao excluir centro de custo.'];
        }

        return [
            'success' => true,
            'message' => 'Centro de custo excluído com sucesso.',
            'data' => $this->repository->listCcOptions(),
        ];
    }

    private function normalizeCc(mixed $raw): ?string
    {
        $trimmed = trim((string) ($raw ?? ''));
        if ($trimmed === '') {
            return null;
        }
        return mb_substr($trimmed, 0, 100, 'UTF-8');
    }

    /**
     * Resolve safe absolute paths for existing item photos inside $this->imageDir.
     *
     * @param string[] $fotos
     * @return string[]
     */
    private function resolveSafePhotoPaths(array $fotos): array
    {
        $paths = [];
        $baseDir = rtrim($this->imageDir, '/\\');
        foreach ($fotos as $filename) {
            $trimmed = trim((string) $filename);
            $safeName = basename($trimmed);
            if ($safeName === '' || $safeName !== $trimmed) {
                continue;
            }
            $fullPath = $baseDir . '/' . $safeName;
            if (is_file($fullPath)) {
                $paths[] = $fullPath;
            }
        }
        return $paths;
    }

    /**
     * Export filtered inventory items to an .xlsx file with 100x100 embedded photos.
     */
    public function exportXlsx(array $filters): array
    {
        $items = $this->repository->list($filters, 10000, 0);
        if (empty($items)) {
            return [
                'success' => false,
                'message' => 'Nenhum dado encontrado para exportar.',
                'code' => 404,
            ];
        }

        if (!is_file($this->pythonExporterPath) || !is_readable($this->pythonExporterPath)) {
            return [
                'success' => false,
                'message' => 'Exportador Excel não encontrado no servidor.',
                'code' => 500,
            ];
        }

        $tempDir = sys_get_temp_dir() . '/rubble_inventory_export';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $token = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $inputJsonPath = $tempDir . '/inventory_' . $token . '.json';
        $outputXlsxPath = $tempDir . '/inventario_' . $token . '.xlsx';

        $payloadItems = array_map(function (array $item): array {
            $fotos = is_array($item['fotos'] ?? null) ? $item['fotos'] : [];
            $item['photo_paths'] = $this->resolveSafePhotoPaths($fotos);
            return $item;
        }, $items);

        @set_time_limit(120);

        try {
            $jsonPayload = json_encode(['items' => $payloadItems], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (file_put_contents($inputJsonPath, $jsonPayload) === false) {
                return [
                    'success' => false,
                    'message' => 'Falha ao preparar dados para exportação.',
                    'code' => 500,
                ];
            }

            $cmd = sprintf(
                'python3 %s --input %s --output %s 2>&1',
                escapeshellarg($this->pythonExporterPath),
                escapeshellarg($inputJsonPath),
                escapeshellarg($outputXlsxPath)
            );

            $outputLines = [];
            $returnCode = 0;
            exec($cmd, $outputLines, $returnCode);

            if ($returnCode !== 0 || !is_file($outputXlsxPath)) {
                error_log('Inventory exportXlsx error: ' . implode("\n", $outputLines));
                if (is_file($outputXlsxPath)) {
                    @unlink($outputXlsxPath);
                }
                return [
                    'success' => false,
                    'message' => 'Erro ao gerar planilha Excel.',
                    'code' => 500,
                ];
            }

            return [
                'success' => true,
                'output_path' => $outputXlsxPath,
                'count' => count($items),
            ];
        } catch (\Throwable $e) {
            error_log('Inventory exportXlsx exception: ' . $e->getMessage());
            if (is_file($outputXlsxPath)) {
                @unlink($outputXlsxPath);
            }
            return [
                'success' => false,
                'message' => 'Erro ao gerar planilha Excel.',
                'code' => 500,
            ];
        } finally {
            if (is_file($inputJsonPath)) {
                @unlink($inputJsonPath);
            }
        }
    }

    private function validate(array $data): array
    {
        $required = ['tecnico_nome', 'material_nome', 'modelo', 'serial', 'data_retirada'];
        foreach ($required as $field) {
            if (empty(trim((string)($data[$field] ?? '')))) {
                return ['valid' => false, 'message' => "Campos obrigatórios não preenchidos: {$field}."];
            }
        }

        $cat = $data['categoria'] ?? 'ferramenta';
        if (!in_array($cat, self::ALLOWED_CATEGORIES, true)) {
            return ['valid' => false, 'message' => 'Categoria inválida informada.'];
        }

        if (!empty($data['data_devolucao'])) {
            if ($data['data_devolucao'] < $data['data_retirada']) {
                return ['valid' => false, 'message' => 'A data de devolução não pode ser anterior à data de retirada.'];
            }
        }

        return ['valid' => true, 'message' => ''];
    }
}
