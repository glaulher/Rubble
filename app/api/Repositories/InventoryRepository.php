<?php
declare(strict_types=1);

namespace App\Api\Repositories;

use App\Api\Entities\InventoryItem;
use mysqli;

class InventoryRepository extends BaseRepository
{
    public function __construct(?mysqli $conn = null)
    {
        if ($conn !== null) {
            $this->conn = $conn;
        } else {
            parent::__construct();
        }
    }

    /**
     * Build shared WHERE clause and bind parameters for list/count queries.
     *
     * @return array{0: string, 1: array, 2: string}
     */
    private function buildListFilters(array $filters): array
    {
        $where = [];
        $params = [];
        $types = '';

        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $where[] = '(tecnico_nome LIKE ? OR cc LIKE ? OR material_nome LIKE ? OR modelo LIKE ? OR serial LIKE ?)';
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $params[] = $term;
            $types .= 'sssss';
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['em_posse', 'devolvido'], true)) {
            $where[] = 'status = ?';
            $params[] = $filters['status'];
            $types .= 's';
        }

        if (!empty($filters['categoria']) && in_array($filters['categoria'], ['veiculo', 'ferramenta', 'material', 'celular_ti', 'equipamento', 'outros'], true)) {
            $where[] = 'categoria = ?';
            $params[] = $filters['categoria'];
            $types .= 's';
        }

        $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';
        return [$whereSql, $params, $types];
    }

    public function list(array $filters = [], int $limit = 20, int $offset = 0): array
    {
        [$whereSql, $params, $types] = $this->buildListFilters($filters);
        $sql = 'SELECT * FROM inventario' . $whereSql . ' ORDER BY id DESC LIMIT ? OFFSET ?';
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = (new InventoryItem($row))->toArray();
        }
        $stmt->close();
        return $items;
    }

    public function count(array $filters = []): int
    {
        [$whereSql, $params, $types] = $this->buildListFilters($filters);
        $sql = 'SELECT COUNT(*) as total FROM inventario' . $whereSql;

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        return (int) ($row['total'] ?? 0);
    }

    public function countEmPosse(): int
    {
        $res = $this->conn->query("SELECT COUNT(*) as total FROM inventario WHERE status = 'em_posse'");
        if (!$res) {
            return 0;
        }
        $row = $res->fetch_assoc();
        return (int) ($row['total'] ?? 0);
    }

    public function findActiveBySerial(string $serial): ?InventoryItem
    {
        $serial = trim($serial);
        if ($serial === '') {
            return null;
        }
        $stmt = $this->conn->prepare("SELECT * FROM inventario WHERE serial = ? AND status = 'em_posse' ORDER BY id DESC LIMIT 1");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $serial);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ? new InventoryItem($res) : null;
    }

    public function findById(int $id): ?InventoryItem
    {
        $stmt = $this->conn->prepare('SELECT * FROM inventario WHERE id = ?');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ? new InventoryItem($res) : null;
    }

    public function create(array $data, ?int $userId): int
    {
        $stmt = $this->conn->prepare(
            'INSERT INTO inventario (categoria, tecnico_nome, cc, material_nome, modelo, serial, data_retirada, data_devolucao, status, observacoes, fotos, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$stmt) {
            return 0;
        }

        $categoria = $data['categoria'];
        $tecnico = $data['tecnico_nome'];
        $cc = isset($data['cc']) && trim((string) $data['cc']) !== '' ? trim((string) $data['cc']) : null;
        $material = $data['material_nome'];
        $modelo = $data['modelo'];
        $serial = $data['serial'];
        $retirada = $data['data_retirada'];
        $devolucao = !empty($data['data_devolucao']) ? $data['data_devolucao'] : null;
        $status = $devolucao ? 'devolvido' : 'em_posse';
        $obs = !empty($data['observacoes']) ? $data['observacoes'] : null;
        $fotosJson = (!empty($data['fotos']) && is_array($data['fotos']))
            ? json_encode(array_values($data['fotos']))
            : null;

        $stmt->bind_param('sssssssssssi', $categoria, $tecnico, $cc, $material, $modelo, $serial, $retirada, $devolucao, $status, $obs, $fotosJson, $userId);
        $stmt->execute();
        $newId = (int)$stmt->insert_id;
        $stmt->close();
        return $newId;
    }

    public function update(int $id, array $data): bool
    {
        $hasFotos = array_key_exists('fotos', $data);
        $sql = $hasFotos
            ? 'UPDATE inventario SET categoria = ?, tecnico_nome = ?, cc = ?, material_nome = ?, modelo = ?, serial = ?, data_retirada = ?, data_devolucao = ?, status = ?, observacoes = ?, fotos = ? WHERE id = ?'
            : 'UPDATE inventario SET categoria = ?, tecnico_nome = ?, cc = ?, material_nome = ?, modelo = ?, serial = ?, data_retirada = ?, data_devolucao = ?, status = ?, observacoes = ? WHERE id = ?';

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return false;
        }

        $categoria = $data['categoria'];
        $tecnico = $data['tecnico_nome'];
        $cc = isset($data['cc']) && trim((string) $data['cc']) !== '' ? trim((string) $data['cc']) : null;
        $material = $data['material_nome'];
        $modelo = $data['modelo'];
        $serial = $data['serial'];
        $retirada = $data['data_retirada'];
        $devolucao = !empty($data['data_devolucao']) ? $data['data_devolucao'] : null;
        $status = $devolucao ? 'devolvido' : 'em_posse';
        $obs = !empty($data['observacoes']) ? $data['observacoes'] : null;

        if ($hasFotos) {
            $fotosJson = (!empty($data['fotos']) && is_array($data['fotos']))
                ? json_encode(array_values($data['fotos']))
                : null;
            $stmt->bind_param('sssssssssssi', $categoria, $tecnico, $cc, $material, $modelo, $serial, $retirada, $devolucao, $status, $obs, $fotosJson, $id);
        } else {
            $stmt->bind_param('ssssssssssi', $categoria, $tecnico, $cc, $material, $modelo, $serial, $retirada, $devolucao, $status, $obs, $id);
        }

        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function updateFotos(int $id, array $fotos): bool
    {
        $stmt = $this->safePrepare('UPDATE inventario SET fotos = ? WHERE id = ?');
        $fotosJson = !empty($fotos) ? json_encode(array_values($fotos)) : null;
        $stmt->bind_param('si', $fotosJson, $id);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    public function countPhotoReferences(string $filename): int
    {
        $stmt = $this->safePrepare('SELECT COUNT(*) as total FROM inventario WHERE fotos LIKE ?');
        $like = '%' . $filename . '%';
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($res['total'] ?? 0);
    }

    public function transferAndCloneItem(int $oldId, string $novoTecnico, string $termoRef, ?int $userId = null): ?int
    {
        $oldItem = $this->findById($oldId);
        if (!$oldItem) {
            return null;
        }

        $today = date('Y-m-d');
        $antigoTecnico = $oldItem->tecnicoNome;

        // 1. Fechar linha anterior: data_devolucao = hoje, status = 'devolvido'
        $stmtClose = $this->conn->prepare(
            "UPDATE inventario 
             SET data_devolucao = ?, status = 'devolvido',
                 observacoes = CONCAT(COALESCE(observacoes, ''), '\n', ?)
             WHERE id = ?"
        );
        if (!$stmtClose) {
            return null;
        }
        $noteClose = "[Transferido para {$novoTecnico} via Termo {$termoRef} em {$today}]";
        $stmtClose->bind_param('ssi', $today, $noteClose, $oldId);
        $stmtClose->execute();
        $stmtClose->close();

        // 2. Abrir nova linha: dados clonados, novo técnico, data_retirada = hoje, status = 'em_posse'
        $stmtNew = $this->conn->prepare(
            "INSERT INTO inventario 
             (categoria, tecnico_nome, cc, material_nome, modelo, serial, data_retirada, data_devolucao, status, observacoes, fotos, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, NULL, 'em_posse', ?, ?, ?)"
        );
        if (!$stmtNew) {
            return null;
        }
        $noteNew = "[Transferência de {$antigoTecnico} via Termo {$termoRef} em {$today}]";
        $categoria = $oldItem->categoria;
        $cc = $oldItem->cc;
        $materialNome = $oldItem->materialNome;
        $modelo = $oldItem->modelo;
        $serial = $oldItem->serial;
        $fotosJson = !empty($oldItem->fotos) ? json_encode(array_values($oldItem->fotos)) : null;
        $createdBy = $userId ?? $oldItem->createdBy;

        $stmtNew->bind_param('sssssssssi', $categoria, $novoTecnico, $cc, $materialNome, $modelo, $serial, $today, $noteNew, $fotosJson, $createdBy);
        $stmtNew->execute();
        $newId = (int) $stmtNew->insert_id;
        $stmtNew->close();

        return $newId > 0 ? $newId : null;
    }

    public function transferCustody(int $id, string $novoTecnico, string $dataRetirada, string $termoRef): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE inventario 
             SET tecnico_nome = ?, data_retirada = ?, data_devolucao = NULL, status = 'em_posse',
                 observacoes = CONCAT(COALESCE(observacoes, ''), '\n', ?)
             WHERE id = ?"
        );
        if (!$stmt) {
            return false;
        }
        $note = "[Transferência via Termo {$termoRef} em {$dataRetirada}]";
        $stmt->bind_param('sssi', $novoTecnico, $dataRetirada, $note, $id);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    public function markReturned(int $id, string $dataDevolucao, ?string $obs = null): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE inventario 
             SET data_devolucao = ?, status = 'devolvido',
                 observacoes = CONCAT(COALESCE(observacoes, ''), '\n', ?)
             WHERE id = ?"
        );
        if (!$stmt) {
            return false;
        }
        $note = $obs ? "[Devolução em {$dataDevolucao}: {$obs}]" : "[Devolução registrada em {$dataDevolucao}]";
        $stmt->bind_param('ssi', $dataDevolucao, $note, $id);
        $res = $stmt->execute();
        $stmt->close();
        return $res;
    }

    public function delete(int $id): bool
    {
        $stmt = $this->conn->prepare('DELETE FROM inventario WHERE id = ?');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $id);
        $success = $stmt->execute();
        $stmt->close();
        return $success;
    }

    public function getDistinctTechnicians(): array
    {
        $sql = "SELECT DISTINCT tecnico_nome as name FROM inventario WHERE tecnico_nome != ''
                UNION
                SELECT DISTINCT responsavel as name FROM registros WHERE responsavel IS NOT NULL AND responsavel != ''
                ORDER BY name ASC LIMIT 100";
        $result = $this->conn->query($sql);
        if (!$result) {
            return [];
        }
        $list = [];
        while ($row = $result->fetch_assoc()) {
            $list[] = $row['name'];
        }
        return $list;
    }

    /**
     * List all managed Cost Center (CC) options with an in_use consistency flag.
     *
     * @return array<int, array{id: int, valor: string, in_use: bool}>
     */
    public function listCcOptions(): array
    {
        $sql = "SELECT o.id, o.valor, EXISTS(SELECT 1 FROM inventario i WHERE i.cc = o.valor) AS in_use
                FROM inventario_cc_options o
                ORDER BY o.valor ASC";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();

        $options = [];
        while ($row = $result->fetch_assoc()) {
            $options[] = [
                'id' => (int) $row['id'],
                'valor' => (string) $row['valor'],
                'in_use' => (bool) ((int) $row['in_use']),
            ];
        }
        $stmt->close();

        return $options;
    }

    public function findCcOptionById(int $id): ?array
    {
        $stmt = $this->safePrepare('SELECT id, valor FROM inventario_cc_options WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) {
            return null;
        }
        return [
            'id' => (int) $row['id'],
            'valor' => (string) $row['valor'],
        ];
    }

    public function ccOptionInUse(string $value): bool
    {
        $stmt = $this->safePrepare('SELECT COUNT(*) AS cnt FROM inventario WHERE cc = ?');
        $stmt->bind_param('s', $value);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    public function addCcOption(string $value): bool
    {
        $stmt = $this->safePrepare('INSERT IGNORE INTO inventario_cc_options (valor) VALUES (?)');
        $stmt->bind_param('s', $value);
        $stmt->execute();
        $affected = $stmt->affected_rows > 0;
        $stmt->close();
        return $affected;
    }

    public function deleteCcOption(int $id): bool
    {
        $stmt = $this->safePrepare('DELETE FROM inventario_cc_options WHERE id = ?');
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }
}
