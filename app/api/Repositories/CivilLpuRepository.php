<?php

namespace App\Api\Repositories;

class CivilLpuRepository extends BaseRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllItems(): array
    {
        $sql = 'SELECT numero_item, descricao, unidade, valor FROM civil_lpu ORDER BY numero_item ASC';
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = [
                'numero_item' => (int) $row['numero_item'],
                'descricao' => (string) ($row['descricao'] ?? ''),
                'unidade' => (string) ($row['unidade'] ?? ''),
                'valor' => (float) ($row['valor'] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, int> $oldNumberByNewNumber
     */
    public function upsertItems(array $rows, array $oldNumberByNewNumber): int
    {
        $sql = '
            INSERT INTO civil_lpu (numero_item, descricao, unidade, valor, numero_item_antigo)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                descricao = VALUES(descricao),
                unidade = VALUES(unidade),
                valor = VALUES(valor),
                numero_item_antigo = VALUES(numero_item_antigo)
        ';

        $stmt = $this->safePrepare($sql);
        $count = 0;

        foreach ($rows as $row) {
            $itemNumber = (int) $row['numero_item'];
            $description = (string) $row['descricao'];
            $unit = (string) $row['unidade'];
            $value = (float) $row['valor'];
            $oldItemNumber = $oldNumberByNewNumber[$itemNumber] ?? null;

            $stmt->bind_param('issdi', $itemNumber, $description, $unit, $value, $oldItemNumber);
            $stmt->execute();
            $count++;
        }

        return $count;
    }

    /**
     * @param int[] $activeItemNumbers
     */
    public function deleteItemsNotIn(array $activeItemNumbers): int
    {
        $numbers = array_values(array_unique(array_map('intval', $activeItemNumbers)));
        if ($numbers === []) {
            throw new \InvalidArgumentException('activeItemNumbers cannot be empty');
        }

        $placeholders = implode(',', array_fill(0, count($numbers), '?'));
        $types = str_repeat('i', count($numbers));
        $sql = "DELETE FROM civil_lpu WHERE numero_item NOT IN ({$placeholders})";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$numbers);
        $stmt->execute();

        return (int) $stmt->affected_rows;
    }
}
