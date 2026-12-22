<?php

namespace App\Api\Repositories;

use App\Api\Entities\Pv;
use App\Api\Entities\PvItem;

class PvRepository extends BaseRepository
{
    public const OS_DIR = __DIR__ . '/../../../OS';
    public const LAUDO_DIR = __DIR__ . '/../../../LAUDO';

    private function buildFilterClause(string $search, ?string $status, ?string $cycle): array
    {
        $conditions = [];
        $params = [];
        $types = '';

        if ($search !== '') {
            $conditions[] = "(pv.numero_pv LIKE ? OR pv.local LIKE ? OR pv.ral LIKE ? OR EXISTS (SELECT 1 FROM pv_os po JOIN registros r ON r.id = po.registro_id WHERE po.pv_id = pv.id AND r.os LIKE ?) OR EXISTS (SELECT 1 FROM pv_item pi WHERE pi.pv_id = pv.id AND pi.laudo LIKE ?) OR EXISTS (SELECT 1 FROM pv_item pi WHERE pi.pv_id = pv.id AND pi.scm LIKE ?) OR EXISTS (SELECT 1 FROM pv_item pi WHERE pi.pv_id = pv.id AND (pi.descricao_lpu LIKE ? OR pi.descricao LIKE ?)))";
            $param = "%{$search}%";
            $params = [$param, $param, $param, $param, $param, $param, $param, $param];
            $types = 'ssssssss';
        }

        if ($status !== null && $status !== '') {
            $conditions[] = "EXISTS (SELECT 1 FROM pv_item pi WHERE pi.pv_id = pv.id AND pi.status = ?)";
            $params[] = $status;
            $types .= 's';
        }

        if ($cycle !== null && $cycle !== '') {
            $conditions[] = "pv.ciclo = ?";
            $params[] = $cycle;
            $types .= 's';
        }

        $where = $conditions ? 'WHERE 1=1 AND ' . implode(' AND ', $conditions) : 'WHERE 1=1';
        return [$where, $types, $params];
    }

    public function count(string $search = '', ?string $status = null, ?string $cycle = null): int
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $status, $cycle);

        $sql = "
            SELECT COUNT(DISTINCT pv.id) as total
            FROM pv
            {$where}
        ";

        $stmt = $this->safePrepare($sql);

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        return (int) $result->fetch_assoc()['total'];
    }

    public function listAll(int $limit = 20, int $offset = 0, string $search = '', ?string $status = null, ?string $cycle = null, string $sortBy = 'pv.id', string $sortDir = 'DESC', string $statusPrioritySql = ''): array
    {
        $allowedSort = ['pv.numero_pv', 'pv.data', 'pv.local', 'worst_status', 'itens_count', 'valor_total'];
        $sortBy = in_array($sortBy, $allowedSort) ? $sortBy : 'pv.id';
        $sortDir = strtoupper($sortDir) === 'ASC' ? 'ASC' : 'DESC';

        [$where, $filterTypes, $filterParams] = $this->buildFilterClause($search, $status, $cycle);

        if (empty($statusPrioritySql)) {
            $statusPrioritySql = "CASE pv_item.status
                WHEN 'SCM negado' THEN 1
                WHEN 'Aguardando envio' THEN 2
                WHEN 'Aprovado serv.' THEN 3
                WHEN 'E-mail de lib. aquisição/serviço' THEN 4
                WHEN 'Aprovado aquisição/serviço' THEN 5
                WHEN 'E-mail de aprov. serv. realizado' THEN 6
                WHEN 'SCM enviado' THEN 7
                WHEN 'SCM aprovado' THEN 8
                WHEN 'Cancelado' THEN 9
                ELSE 99
            END";
        }

        $sql = "
            WITH os_agg AS (
                SELECT po.pv_id, GROUP_CONCAT(r.os ORDER BY r.id SEPARATOR ', ') AS os_numbers
                FROM pv_os po
                JOIN registros r ON r.id = po.registro_id
                GROUP BY po.pv_id
            ),
            status_agg AS (
                SELECT pv_id,
                    SUBSTRING_INDEX(
                        GROUP_CONCAT(status ORDER BY {$statusPrioritySql}),
                        ',', 1
                    ) AS worst_status,
                    SUM(CASE WHEN LOWER(TRIM(COALESCE(status, ''))) = 'scm negado' THEN 1 ELSE 0 END) AS denied_count,
                    SUBSTRING_INDEX(
                        GROUP_CONCAT(
                            CASE WHEN LOWER(TRIM(COALESCE(status, ''))) NOT IN ('scm negado', 'cancelado') THEN status END
                            ORDER BY {$statusPrioritySql}
                        ),
                        ',', 1
                    ) AS active_status
                FROM pv_item
                GROUP BY pv_id
            )
            SELECT pv.*,
                e.equipamento, e.capacidade, e.localidade, en.uf, en.local_do_endereco,
                COALESCE(SUM(pi.valor_total), 0) as valor_total,
                COUNT(pi.id) as itens_count,
                COALESCE(os_agg.os_numbers, '') as `os`,
                status_agg.worst_status,
                COALESCE(status_agg.denied_count, 0) as denied_count,
                status_agg.active_status
            FROM pv
            LEFT JOIN pv_item pi ON pi.pv_id = pv.id
            LEFT JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN enderecos en ON en.id = e.endereco_id
            LEFT JOIN os_agg ON os_agg.pv_id = pv.id
            LEFT JOIN status_agg ON status_agg.pv_id = pv.id
            {$where}
            GROUP BY pv.id
            ORDER BY {$sortBy} {$sortDir}
            LIMIT ? OFFSET ?
        ";

        $params = array_merge($filterParams, [$limit, $offset]);
        $types = $filterTypes . 'ii';

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = new Pv($row);
        }

        return $items;
    }

    public function getTotalValue(string $search = '', ?string $status = null, ?string $cycle = null): float
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $status, $cycle);

        $sql = "
            SELECT COALESCE(SUM(
                CASE
                    WHEN LOWER(TRIM(COALESCE(pi.status, ''))) NOT IN ('scm negado', 'cancelado')
                    THEN pi.valor_total
                    ELSE 0
                END
            ), 0) as total_valor
            FROM pv
            LEFT JOIN pv_item pi ON pi.pv_id = pv.id
            {$where}
        ";

        $stmt = $this->safePrepare($sql);

        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        return (float) $result->fetch_assoc()['total_valor'];
    }

    public function getById(int $id): ?Pv
    {
        $sql = "
            SELECT pv.*, e.equipamento, e.capacidade, e.localidade, en.uf, en.local_do_endereco
            FROM pv
            LEFT JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN enderecos en ON en.id = e.endereco_id
            WHERE pv.id = ?
            LIMIT 1
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if (!$row) {
            return null;
        }

        $pv = new Pv($row);
        $pv->items = $this->getItemsByPvId($id);
        $pv->tickets = $this->loadOsLinks($id);

        return $pv;
    }

    public function getByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        $sql = "
            SELECT pv.*, e.equipamento, e.capacidade, e.localidade, en.uf, en.local_do_endereco
            FROM pv
            LEFT JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN enderecos en ON en.id = e.endereco_id
            WHERE pv.id IN ($placeholders)
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $result = $stmt->get_result();

        $pvs = [];
        $pvMap = [];
        while ($row = $result->fetch_assoc()) {
            $pv = new Pv($row);
            $pvId = (int) $row['id'];
            $pvMap[$pvId] = $pv;
            $pvs[] = $pv;
        }

        if (empty($pvs)) {
            return [];
        }

        // Load items in batch
        $allItems = $this->getItemsByPvIds(array_keys($pvMap));
        foreach ($pvMap as $pvId => $pv) {
            $pv->items = array_map(
                fn(array $itemData) => new PvItem($itemData),
                $allItems[$pvId] ?? []
            );
        }

        // Load tickets in batch
        $allTickets = $this->loadOsLinksBatch(array_keys($pvMap));
        foreach ($pvMap as $pvId => $pv) {
            $pv->tickets = $allTickets[$pvId] ?? [];
        }

        return $pvs;
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE ULTIMO ASSUNTO EMAIL
    |--------------------------------------------------------------------------
    */

    /**
     * Grava (ou sobrescreve) o assunto do último e-mail enviado para uma PV.
     * Chamado após envio bem-sucedido de e-mail individual ou em lote.
     *
     * @param int    $pvId       ID da PV
     * @param string $subjectKey 'materiais' | 'servicos' | 'contratacao'
     */
    public function updateUltimoAssunto(int $pvId, string $subjectKey): void
    {
        $sql = 'UPDATE pv SET ultimo_assunto_email = ? WHERE id = ?';
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('si', $subjectKey, $pvId);
        $stmt->execute();
    }

    /**
     * Idem para múltiplas PVs de uma vez (envio em lote).
     *
     * @param int[]  $pvIds
     * @param string $subjectKey
     */
    public function updateUltimoAssuntoBatch(array $pvIds, string $subjectKey): void
    {
        if (empty($pvIds)) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($pvIds), '?'));
        $types        = 's' . str_repeat('i', count($pvIds));
        $params       = array_merge([$subjectKey], $pvIds);

        $sql  = "UPDATE pv SET ultimo_assunto_email = ? WHERE id IN ({$placeholders})";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
    }

    public function getByNumberPv(string $numberPv): ?Pv
    {
        $sql = "
            SELECT pv.*, e.equipamento, e.capacidade, e.localidade, en.uf, en.local_do_endereco
            FROM pv
            LEFT JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN enderecos en ON en.id = e.endereco_id
            WHERE pv.numero_pv = ?
            LIMIT 1
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('s', $numberPv);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        if (!$row) {
            return null;
        }

        $pv = new Pv($row);
        $pv->items = $this->getItemsByPvId((int) $row['id']);
        $pv->tickets = $this->loadOsLinks((int) $row['id']);

        return $pv;
    }

    public function getItemsByPvId(int $pvId): array
    {
        $sql = "
            SELECT pi.*,
                   CASE
                       WHEN pi.lpu_origem = 'lpu_civil'
                        AND ABS(COALESCE(pi.valor, 0) - COALESCE(cl.valor, 0)) < 0.01
                       THEN cl.numero_item_antigo
                       ELSE NULL
                   END AS numero_item_antigo
            FROM pv_item pi
            LEFT JOIN civil_lpu cl
                ON pi.lpu_origem = 'lpu_civil'
               AND cl.numero_item = pi.numero_item
            WHERE pi.pv_id = ?
            ORDER BY pi.id ASC
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $pvId);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = new PvItem($row);
        }

        return $items;
    }

    public function getItemsByPvIds(array $pvIds): array
    {
        if (empty($pvIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($pvIds), '?'));
        $types = str_repeat('i', count($pvIds));

        $sql = "
            SELECT pi.*, pv.numero_pv,
                   CASE
                       WHEN pi.lpu_origem = 'lpu_civil'
                        AND ABS(COALESCE(pi.valor, 0) - COALESCE(cl.valor, 0)) < 0.01
                       THEN cl.numero_item_antigo
                       ELSE NULL
                   END AS numero_item_antigo
            FROM pv_item pi
            JOIN pv ON pv.id = pi.pv_id
            LEFT JOIN civil_lpu cl
                ON pi.lpu_origem = 'lpu_civil'
               AND cl.numero_item = pi.numero_item
            WHERE pi.pv_id IN ($placeholders)
            ORDER BY pi.pv_id, pi.id
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$pvIds);
        $stmt->execute();
        $result = $stmt->get_result();

        $grouped = [];
        while ($row = $result->fetch_assoc()) {
            $pid = (int) $row['pv_id'];
            $grouped[$pid][] = (new PvItem($row))->toArray();
        }

        return $grouped;
    }

    public function getMaxNumberPv(string $yearPrefix): ?string
    {
        $sql = "
            SELECT MAX(numero_pv) as max_num
            FROM pv
            WHERE numero_pv LIKE ?
        ";

        $stmt = $this->safePrepare($sql);
        $param = "{$yearPrefix}%";
        $stmt->bind_param('s', $param);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        return $row['max_num'] ?? null;
    }

    public function lookupLpuItem(string $table, int $itemNumber, array $allowedTables = []): ?array
    {
        if (!empty($allowedTables) && !in_array($table, $allowedTables, true)) {
            return null;
        }

        $extraSelect = $table === 'civil_lpu' ? ', numero_item_antigo' : '';
        $sql = "
            SELECT descricao, valor, unidade{$extraSelect}
            FROM {$table}
            WHERE numero_item = ?
            LIMIT 1
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $itemNumber);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        return $row ?: null;
    }

    public function save(array $data): int
    {
        $sql = "
            INSERT INTO pv (
                numero_pv, `data`, ciclo, local, ral,
                equipamento_id
            ) VALUES (?, ?, ?, ?, ?, ?)
        ";

        $stmt = $this->safePrepare($sql);
        $vNumberPv = $data['numero_pv'];
        $vDate = $data['data'] ?? null;
        $vCycle = $data['ciclo'] ?? null;
        $vLocation = $data['local'];
        $vRal = $data['ral'] ?? null;
        $vEquipmentId = (int) $data['equipamento_id'];
        $stmt->bind_param(
            'sssssi',
            $vNumberPv,
            $vDate,
            $vCycle,
            $vLocation,
            $vRal,
            $vEquipmentId
        );
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    public function saveItem(array $data): int
    {
        $sql = "
            INSERT INTO pv_item (
                pv_id, lpu_origem, descricao_lpu, descricao, numero_item,
                quantidade, valor, valor_total, bdi, valor_flpu,
                fatura, scm, laudo, status, orcamento, filtro_data
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ";

        $stmt = $this->safePrepare($sql);
        $filtroData = $data['filtro_data'] ?? null;
        $status = $data['status'];
        $orcamento = $data['orcamento'] ?? null;
        $stmt->bind_param(
            'isssidddddssssss',
            $data['pv_id'],
            $data['lpu_origem'],
            $data['descricao_lpu'],
            $data['descricao'],
            $data['numero_item'],
            $data['quantidade'],
            $data['valor'],
            $data['valor_total'],
            $data['bdi'],
            $data['valor_flpu'],
            $data['fatura'],
            $data['scm'],
            $data['laudo'],
            $status,
            $orcamento,
            $filtroData
        );
        $stmt->execute();

        return (int) $this->conn->insert_id;
    }

    public function deleteItemsByPvId(int $pvId): bool
    {
        $sql = "DELETE FROM pv_item WHERE pv_id = ?";
        $stmt = $this->safePrepare($sql);
        return $stmt->bind_param('i', $pvId) && $stmt->execute();
    }

    public function getItemPvId(int $itemId): ?int
    {
        $sql = "SELECT pv_id FROM pv_item WHERE id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $itemId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row ? (int) $row['pv_id'] : null;
    }

    public function deleteItem(int $itemId): bool
    {
        $sql = "DELETE FROM pv_item WHERE id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $itemId);
        return $stmt->execute();
    }

    public function countItemsByPvId(int $pvId): int
    {
        $sql = "SELECT COUNT(*) FROM pv_item WHERE pv_id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $pvId);
        $stmt->execute();
        return (int) $stmt->get_result()->fetch_row()[0];
    }

    public function update(array $data): bool
    {
        $sql = "
            UPDATE pv
            SET `data` = ?, ciclo = ?, local = ?, ral = ?,
                equipamento_id = ?
            WHERE id = ?
        ";

        $stmt = $this->safePrepare($sql);
        $vDate = $data['data'] ?? null;
        $vCycle = $data['ciclo'] ?? null;
        $vLocation = $data['local'];
        $vRal = $data['ral'] ?? null;
        $vEquipmentId = (int) $data['equipamento_id'];
        $vId = $data['id'];
        return $stmt->bind_param(
            'ssssii',
            $vDate,
            $vCycle,
            $vLocation,
            $vRal,
            $vEquipmentId,
            $vId
        ) && $stmt->execute();
    }

    public function updateItemsByWorstStatus(int $pvId, string $newStatus): bool
    {
        $worstStatus = $this->getWorstStatus($pvId);
        if ($worstStatus === null) {
            return false;
        }

        $sql = "UPDATE pv_item SET status = ? WHERE pv_id = ? AND status = ?";
        $stmt = $this->safePrepare($sql);
        return $stmt->bind_param('sis', $newStatus, $pvId, $worstStatus) && $stmt->execute();
    }

    public function getWorstStatus(int $pvId, string $fieldOrder = ''): ?string
    {
        if (empty($fieldOrder)) {
            $fieldOrder = "'SCM negado', 'Aguardando envio', 'Aprovado serv.', 'E-mail de lib. aquisição/serviço', 'Aprovado aquisição/serviço', 'E-mail de aprov. serv. realizado', 'SCM enviado', 'SCM aprovado', 'Cancelado'";
        }

        $sql = "
            SELECT status FROM pv_item
            WHERE pv_id = ?
            ORDER BY FIELD(status, {$fieldOrder})
            LIMIT 1
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $pvId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        return $row['status'] ?? null;
    }

    public function updateItemsStatusByPvId(int $pvId, string $status): bool
    {
        $sql = "UPDATE pv_item SET status = ? WHERE pv_id = ?";
        $stmt = $this->safePrepare($sql);
        return $stmt->bind_param('si', $status, $pvId) && $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $sql = "DELETE FROM pv WHERE id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $id);
        return $stmt->execute();
    }

    public function searchLpuItems(string $table, string $query, int $limit = 20, array $allowedTables = []): array
    {
        if (!empty($allowedTables) && !in_array($table, $allowedTables, true)) {
            return [];
        }

        $extraSelect = $table === 'civil_lpu' ? ', numero_item_antigo' : '';
        $sql = "
            SELECT numero_item, descricao, valor, unidade{$extraSelect}
            FROM {$table}
            WHERE descricao LIKE ?
            ORDER BY numero_item
            LIMIT ?
        ";

        $stmt = $this->safePrepare($sql);
        $param = "%{$query}%";
        $stmt->bind_param('si', $param, $limit);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }

        return $items;
    }

    public function listLocations(): array
    {
        $sql = "SELECT DISTINCT local FROM equipamentos ORDER BY local";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $locals = [];
        while ($row = $result->fetch_assoc()) {
            $locals[] = $row['local'];
        }
        return $locals;
    }

    public function saveOsLinks(int $pvId, array $ticketIds): void
    {
        $sql = "INSERT IGNORE INTO pv_os (pv_id, registro_id) VALUES (?, ?)";
        $stmt = $this->safePrepare($sql);

        foreach ($ticketIds as $ticketId) {
            $ticketId = (int) $ticketId;
            if ($ticketId <= 0) continue;
            $stmt->bind_param('ii', $pvId, $ticketId);
            $stmt->execute();
        }
    }

    public function deleteOsLinks(int $pvId): void
    {
        $sql = "DELETE FROM pv_os WHERE pv_id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $pvId);
        $stmt->execute();
    }

    public function loadOsLinks(int $pvId): array
    {
        $sql = "
            SELECT r.*
            FROM pv_os po
            JOIN registros r ON r.id = po.registro_id
            WHERE po.pv_id = ?
            ORDER BY r.id
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $pvId);
        $stmt->execute();
        $result = $stmt->get_result();

        $tickets = [];
        while ($row = $result->fetch_assoc()) {
            $tickets[] = $row;
        }

        return $tickets;
    }

    public function loadOsLinksBatch(array $pvIds): array
    {
        if (empty($pvIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($pvIds), '?'));
        $types = str_repeat('i', count($pvIds));

        $sql = "
            SELECT po.pv_id, r.*
            FROM pv_os po
            JOIN registros r ON r.id = po.registro_id
            WHERE po.pv_id IN ($placeholders)
            ORDER BY po.pv_id, r.id
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$pvIds);
        $stmt->execute();
        $result = $stmt->get_result();

        $grouped = [];
        while ($row = $result->fetch_assoc()) {
            $pid = (int) $row['pv_id'];
            $grouped[$pid][] = $row;
        }

        return $grouped;
    }

    public function lookupTicketByOsAndEquip(string $osNumber, ?int $equipamentoId = null): ?array
    {
        $sql = "
            SELECT id, os
            FROM registros
            WHERE os = ? AND (equipamento_id = ? OR ? IS NULL)
            LIMIT 1
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('sii', $osNumber, $equipamentoId, $equipamentoId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();

        return $row ?: null;
    }

    public function searchTicketsByOs(string $query, int $limit = 20): array
    {
        $sql = "
            SELECT r.id, r.os, r.data, r.equipamento_id, COALESCE(e.equipamento, '') AS equipamento_nome, COALESCE(e.local, '') AS equipamento_local
            FROM registros r
            LEFT JOIN equipamentos e ON e.id = r.equipamento_id
            WHERE r.os LIKE ?
            ORDER BY r.id DESC
            LIMIT ?
        ";

        $stmt = $this->safePrepare($sql);
        $param = "%{$query}%";
        $stmt->bind_param('si', $param, $limit);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }

        return $items;
    }

    public function getEquipmentIdByName(string $name): ?int
    {
        $stmt = $this->safePrepare(
            "SELECT id FROM equipamentos WHERE equipamento = ? LIMIT 1"
        );
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        return $row ? (int) $row['id'] : null;
    }

    public function syncTicketsStatusByPvId(int $pvId, string $status = 'Concluído'): int
    {
        $sql = "
            UPDATE registros r
            JOIN pv_os po ON po.registro_id = r.id
            SET r.status = ?,
                r.data_concluido = COALESCE(r.data_concluido, CURRENT_DATE())
            WHERE po.pv_id = ?
        ";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('si', $status, $pvId);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    public function syncTicketStatusById(int $ticketId, string $status = 'Concluído'): bool
    {
        $sql = "
            UPDATE registros
            SET status = ?,
                data_concluido = COALESCE(data_concluido, CURRENT_DATE())
            WHERE id = ?
        ";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('si', $status, $ticketId);
        return $stmt->execute();
    }

    public function syncAllApprovedPvTickets(): int
    {
        $sql = "
            UPDATE registros r
            JOIN pv_os po ON po.registro_id = r.id
            JOIN (
                SELECT pi.pv_id
                FROM pv_item pi
                GROUP BY pi.pv_id
                HAVING COUNT(CASE WHEN pi.status NOT IN ('SCM aprovado', 'Cancelado') THEN 1 END) = 0
                   AND COUNT(CASE WHEN pi.status = 'SCM aprovado' THEN 1 END) > 0
            ) pv_app ON pv_app.pv_id = po.pv_id
            SET r.status = 'Concluído',
                r.data_concluido = COALESCE(r.data_concluido, CURRENT_DATE())
            WHERE r.status != 'Concluído' AND r.status != 'concluido'
        ";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    public function getListByIds(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));

        $sql = "
            SELECT pv.id, pv.numero_pv, pv.local, pv.equipamento_id, e.equipamento, e.localidade, en.uf, en.local_do_endereco,
                   (SELECT GROUP_CONCAT(r.os ORDER BY r.id SEPARATOR ', ')
                    FROM pv_os po JOIN registros r ON r.id = po.registro_id WHERE po.pv_id = pv.id) as `os`
            FROM pv
            LEFT JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN enderecos en ON en.id = e.endereco_id
            WHERE pv.id IN ($placeholders)
        ";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$ids);
        $stmt->execute();
        $result = $stmt->get_result();

        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }

        return $items;
    }

    /**
     * Fetch SCM date columns ordered by most recent effective date for cycle sync.
     *
     * @param string[] $scmCodes
     * @return array<int, array<string, ?string>>
     */
    public function findScmDatesByCodes(array $scmCodes): array
    {
        $codes = array_values(array_unique(array_filter(
            array_map(static fn ($c) => trim((string) $c), $scmCodes),
            static fn (string $c) => $c !== ''
        )));
        if ($codes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $types = str_repeat('s', count($codes));
        $sql = "SELECT scm, data_validacao, data_execucao, `data`
                FROM scm
                WHERE scm IN ({$placeholders})
                ORDER BY COALESCE(data_validacao, data_execucao, `data`) DESC, id DESC";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$codes);
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Fetch scm_items rows grouped by scm code for per-item status resolution.
     *
     * @param string[] $scmCodes
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getScmItemsByCodes(array $scmCodes): array
    {
        $codes = array_values(array_unique(array_filter(
            array_map(static fn ($c) => trim((string) $c), $scmCodes),
            static fn (string $c) => $c !== ''
        )));
        if ($codes === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $types = str_repeat('s', count($codes));
        $sql = "SELECT s.scm, si.servico, si.subtotal_execucao, si.status
                FROM scm s
                JOIN scm_items si ON si.scm_id = s.id
                WHERE s.scm IN ({$placeholders})
                ORDER BY si.id ASC";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param($types, ...$codes);
        $stmt->execute();
        $result = $stmt->get_result();

        $grouped = [];
        while ($row = $result->fetch_assoc()) {
            $grouped[$row['scm']][] = $row;
        }
        return $grouped;
    }

    /**
     * Fetch pv_item rows matching active filters whose linked SCM contains denied items.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getMixedScmCandidateItems(string $search = '', ?string $status = null, ?string $cycle = null): array
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $status, $cycle);

        $sql = "SELECT pi.id, pi.pv_id, pi.lpu_origem, pi.numero_item, pi.descricao_lpu,
                       pi.descricao, pi.fatura, pi.valor_total, pi.scm, pi.status
                FROM pv
                JOIN pv_item pi ON pi.pv_id = pv.id
                {$where}
                  AND pi.scm IS NOT NULL
                  AND pi.scm != ''
                  AND LOWER(TRIM(COALESCE(pi.status, ''))) NOT IN ('scm negado', 'cancelado')
                  AND EXISTS (
                      SELECT 1
                      FROM scm s
                      JOIN scm_items si ON si.scm_id = s.id
                      WHERE s.scm = pi.scm AND si.status = 'SCM negado'
                  )";

        $stmt = $this->safePrepare($sql);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();

        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }
}
