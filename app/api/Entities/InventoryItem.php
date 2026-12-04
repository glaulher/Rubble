<?php

declare(strict_types=1);

namespace App\Api\Entities;

class InventoryItem
{
    public ?int $id;
    public string $categoria;
    public string $tecnicoNome;
    public ?string $cc;
    public string $materialNome;
    public string $modelo;
    public string $serial;
    public string $dataRetirada;
    public ?string $dataDevolucao;
    public string $status;
    public ?string $observacoes;
    /** @var string[] */
    public array $fotos;
    public ?int $createdBy;
    public ?string $createdAt;
    public ?string $updatedAt;

    public function __construct(array $data)
    {
        $this->id = isset($data['id']) ? (int) $data['id'] : null;
        $this->categoria = (string) ($data['categoria'] ?? 'ferramenta');
        $this->tecnicoNome = trim((string) ($data['tecnico_nome'] ?? ''));
        $rawCc = trim((string) ($data['cc'] ?? ''));
        $this->cc = $rawCc !== '' ? $rawCc : null;
        $this->materialNome = trim((string) ($data['material_nome'] ?? ''));
        $this->modelo = trim((string) ($data['modelo'] ?? ''));
        $this->serial = trim((string) ($data['serial'] ?? ''));
        $this->dataRetirada = (string) ($data['data_retirada'] ?? '');
        $this->dataDevolucao = !empty($data['data_devolucao']) ? (string) $data['data_devolucao'] : null;
        $this->status = (string) ($data['status'] ?? ($this->dataDevolucao ? 'devolvido' : 'em_posse'));
        $this->observacoes = !empty($data['observacoes']) ? trim((string) $data['observacoes']) : null;
        $this->fotos = self::parseFotos($data['fotos'] ?? null);
        $this->createdBy = isset($data['created_by']) ? (int) $data['created_by'] : null;
        $this->createdAt = isset($data['created_at']) && $data['created_at'] !== null ? (string) $data['created_at'] : null;
        $this->updatedAt = isset($data['updated_at']) && $data['updated_at'] !== null ? (string) $data['updated_at'] : null;
    }

    /**
     * @return string[]
     */
    private static function parseFotos(mixed $raw): array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_filter(
            array_map(static fn ($f) => is_string($f) ? trim($f) : '', $raw),
            static fn (string $f) => $f !== ''
        ));
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'categoria' => $this->categoria,
            'tecnico_nome' => $this->tecnicoNome,
            'cc' => $this->cc,
            'material_nome' => $this->materialNome,
            'modelo' => $this->modelo,
            'serial' => $this->serial,
            'data_retirada' => $this->dataRetirada,
            'data_devolucao' => $this->dataDevolucao,
            'status' => $this->status,
            'observacoes' => $this->observacoes,
            'fotos' => $this->fotos,
            'created_by' => $this->createdBy,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
