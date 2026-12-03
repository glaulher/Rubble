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
    private const ALLOWED_CATEGORIES = ['veiculo', 'ferramenta', 'material', 'celular_ti', 'equipamento', 'outros'];

    public function __construct(InventoryRepository $repository, ?string $imageDir = null)
    {
        $this->repository = $repository;
        $this->imageDir = $imageDir ?? SolicitacaoCompraRepository::IMAGE_DIR;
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
