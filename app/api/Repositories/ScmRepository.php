<?php

namespace App\Api\Repositories;

class ScmRepository extends BaseRepository
{
    public function listAll(int $limit, int $offset, string $search = '', ?string $dateFrom = null, ?string $dateTo = null, array $segments = [], ?string $status = null, array $sites = [], ?string $ciclo = null, array $excludeStatuses = []): array
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses);

        $sql = "SELECT s.*, 
                       (SELECT si_res.status FROM scm_items si_res
                        WHERE si_res.scm_id = s.id AND si_res.status IS NOT NULL AND si_res.status != ''
                        ORDER BY FIELD(si_res.status, 'SCM aprovado', 'SCM validado', 'SCM verificado', 'SCM enviado', 'SCM em aberto', 'SCM negado'), si_res.id ASC
                        LIMIT 1) as status,
                       e.equipamento, e.capacidade, e.local, e.localidade, e.mercado,
                       pv.numero_pv,
                       (SELECT COALESCE(SUM(si.subtotal_execucao), 0) FROM scm_items si WHERE si.scm_id = s.id) as total_valor
                FROM scm s
                LEFT JOIN equipamentos e ON e.id = s.equipamento_id
                LEFT JOIN pv_item pi ON pi.scm = s.scm
                LEFT JOIN pv ON pv.id = pi.pv_id
                {$where}
                GROUP BY s.id
                ORDER BY s.scm DESC
                LIMIT ? OFFSET ?";

        $types .= 'ii';
        $params[] = $limit;
        $params[] = $offset;

        $stmt = $this->safePrepare($sql);
        if ($types) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
        return $items;
    }

    public function count(string $search = '', ?string $dateFrom = null, ?string $dateTo = null, array $segments = [], ?string $status = null, array $sites = [], ?string $ciclo = null, array $excludeStatuses = []): int
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses);

        $sql = "SELECT COUNT(*) as total FROM scm s
                LEFT JOIN equipamentos e ON e.id = s.equipamento_id
                {$where}";

        $stmt = $this->safePrepare($sql);
        if ($types) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return (int) $stmt->get_result()->fetch_assoc()['total'];
    }

    public function getTotalValue(string $search = '', ?string $dateFrom = null, ?string $dateTo = null, array $segments = [], ?string $status = null, array $sites = [], ?string $ciclo = null, array $excludeStatuses = []): float
    {
        [$where, $types, $params] = $this->buildFilterClause($search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses);

        $itemStatusJoin = ($status !== null && $status !== '')
            ? " AND si.status = ?"
            : "";

        $sql = "SELECT COALESCE(SUM(si.subtotal_execucao), 0) as total_valor 
                FROM scm s
                LEFT JOIN scm_items si ON si.scm_id = s.id{$itemStatusJoin}
                LEFT JOIN equipamentos e ON e.id = s.equipamento_id
                {$where}";

        $stmt = $this->safePrepare($sql);
        if ($itemStatusJoin !== '') {
            $stmt->bind_param('s' . $types, $status, ...$params);
        } elseif ($types) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return (float) $stmt->get_result()->fetch_assoc()['total_valor'];
    }

    public function getById(int $id): ?array
    {
        $sql = "SELECT s.*, 
                       (SELECT si_res.status FROM scm_items si_res
                        WHERE si_res.scm_id = s.id AND si_res.status IS NOT NULL AND si_res.status != ''
                        ORDER BY FIELD(si_res.status, 'SCM aprovado', 'SCM validado', 'SCM verificado', 'SCM enviado', 'SCM em aberto', 'SCM negado'), si_res.id ASC
                        LIMIT 1) as status,
                       e.equipamento, e.capacidade, e.local, e.localidade, e.mercado
                FROM scm s
                LEFT JOIN equipamentos e ON e.id = s.equipamento_id
                WHERE s.id = ?";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows === 0) return null;

        $scm = $result->fetch_assoc();
        $scm['items'] = $this->getItems($id);
        return $scm;
    }

    public function getItems(int $scmId): array
    {
        $sql = "SELECT * FROM scm_items WHERE scm_id = ? ORDER BY id ASC";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $scmId);
        $stmt->execute();
        $result = $stmt->get_result();
        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
        return $items;
    }

    public function findByScmCode(string $scm): ?array
    {
        $sql = "SELECT * FROM scm WHERE scm = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('s', $scm);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->num_rows > 0 ? $result->fetch_assoc() : null;
    }

    public function upsert(array $data): bool
    {
        $sql = "INSERT INTO scm (scm, data, atividade, site, cidade, abertura,
                    data_execucao, data_validacao, medicao, origem, segmento, obs, equipamento_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    data = COALESCE(VALUES(data), data),
                    atividade = VALUES(atividade),
                    site = VALUES(site),
                    cidade = VALUES(cidade),
                    abertura = VALUES(abertura),
                    data_execucao = COALESCE(VALUES(data_execucao), data_execucao),
                    data_validacao = COALESCE(VALUES(data_validacao), data_validacao),
                    medicao = VALUES(medicao),
                    origem = VALUES(origem),
                    segmento = VALUES(segmento),
                    obs = VALUES(obs),
                    equipamento_id = VALUES(equipamento_id)";

        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('ssssssssssssi',
            $data['scm'], $data['data'], $data['atividade'], $data['site'],
            $data['cidade'], $data['abertura'],
            $data['data_execucao'], $data['data_validacao'], $data['medicao'],
            $data['origem'], $data['segmento'], $data['obs'], $data['equipamento_id']
        );
        return $stmt->execute();
    }

    public function upsertItems(int $scmId, array $items): bool
    {
        $this->beginTransaction();
        try {
            $sqlDelete = "DELETE FROM scm_items WHERE scm_id = ?";
            $stmtDelete = $this->safePrepare($sqlDelete);
            $stmtDelete->bind_param('i', $scmId);
            $stmtDelete->execute();

            if (empty($items)) {
                $this->commit();
                return true;
            }

            $sql = "INSERT INTO scm_items (scm_id, servico, unidade, valor, qtde_execucao, subtotal_execucao, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $this->safePrepare($sql);

            foreach ($items as $item) {
                $servico = $item['servico'];
                $unidade = $item['unidade'];
                $valor = $item['valor'];
                $qtde = $item['qtde_execucao'];
                $subtotal = $item['subtotal_execucao'];
                $status = $item['status'] ?? null;
                $stmt->bind_param('issddds', $scmId, $servico, $unidade, $valor, $qtde, $subtotal, $status);
                if (!$stmt->execute()) {
                    $this->rollback();
                    return false;
                }
            }
            $this->commit();
            return true;
        } catch (\Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function findEquipmentByLocalScm(string $localScm): ?array
    {
        $sql = "SELECT id FROM equipamentos WHERE local_scm = ? LIMIT 1";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('s', $localScm);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->num_rows > 0 ? $result->fetch_assoc() : null;
    }

    public function findEquipmentByEnderecoLike(string $site): ?array
    {
        $sql = "SELECT e.id FROM equipamentos e
                JOIN enderecos en ON en.id = e.endereco_id
                WHERE en.local_do_endereco LIKE ?
                LIMIT 1";
        $stmt = $this->safePrepare($sql);
        $like = "%{$site}%";
        $stmt->bind_param('s', $like);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->num_rows > 0 ? $result->fetch_assoc() : null;
    }

    public function segments(): array
    {
        $sql = "SELECT DISTINCT segmento FROM scm
                WHERE segmento IS NOT NULL AND segmento != ''
                ORDER BY segmento";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $segments = [];
        while ($row = $result->fetch_assoc()) {
            $segments[] = $row['segmento'];
        }
        return $segments;
    }

    public function sites(): array
    {
        $sql = "SELECT DISTINCT site FROM scm
                WHERE site IS NOT NULL AND site != ''
                ORDER BY site";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $sites = [];
        while ($row = $result->fetch_assoc()) {
            $sites[] = $row['site'];
        }
        return $sites;
    }

    public function cycles(): array
    {
        $sql = "SELECT DISTINCT DATE_FORMAT(COALESCE(data_validacao, data_execucao, data), '%Y-%m') AS ciclo
                FROM scm
                WHERE COALESCE(data_validacao, data_execucao, data) IS NOT NULL
                ORDER BY ciclo DESC";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $cycles = [];
        while ($row = $result->fetch_assoc()) {
            $cycles[] = $row['ciclo'];
        }
        return $cycles;
    }

    public function updatePvItemStatusByScm(string $scmCode, string $status): int
    {
        $sql = "UPDATE pv_item SET status = ? WHERE scm = ? AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelado'";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('ss', $status, $scmCode);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    public function findPvItemsByScmCode(string $scmCode): array
    {
        $sql = "SELECT pi.id, pi.pv_id, pv.numero_pv, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao,
                       pi.fatura, pi.quantidade, pi.valor, pi.valor_flpu, pi.bdi, pi.valor_total, pi.scm, pi.status
                FROM pv_item pi
                JOIN pv ON pv.id = pi.pv_id
                WHERE pi.scm = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('s', $scmCode);
        $stmt->execute();
        $result = $stmt->get_result();
        $items = [];
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
        return $items;
    }

    public function updatePvItemValuesById(int $itemId, float $quantidade, float $valor, ?float $valorFlpu, float $valorTotal): bool
    {
        $sql = "UPDATE pv_item
                SET quantidade = ?, valor = ?, valor_flpu = ?, valor_total = ?
                WHERE id = ? AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelado'";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('ddddi', $quantidade, $valor, $valorFlpu, $valorTotal, $itemId);
        return $stmt->execute();
    }

    /**
     * @return string[]
     */
    public function findLinkedScmCodesWithApprovedItems(): array
    {
        $sql = "SELECT DISTINCT s.scm
                FROM scm s
                JOIN scm_items si ON si.scm_id = s.id
                WHERE LOWER(TRIM(COALESCE(si.status, ''))) = 'scm aprovado'
                  AND EXISTS (
                      SELECT 1 FROM pv_item pi
                      WHERE pi.scm = s.scm AND pi.scm IS NOT NULL AND pi.scm != ''
                  )
                ORDER BY s.scm ASC";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $codes = [];
        while ($row = $result->fetch_assoc()) {
            $code = trim((string) ($row['scm'] ?? ''));
            if ($code !== '') {
                $codes[] = $code;
            }
        }
        return $codes;
    }

    public function updatePvItemStatusById(int $itemId, string $status): bool
    {
        $sql = "UPDATE pv_item SET status = ? WHERE id = ? AND LOWER(TRIM(COALESCE(status, ''))) != 'cancelado'";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('si', $status, $itemId);
        return $stmt->execute();
    }

    public function updatePvCycleByScm(string $scmCode, string $cycle): int
    {
        $sql = "UPDATE pv p
                JOIN pv_item pi ON pi.pv_id = p.id
                SET p.ciclo = ?
                WHERE pi.scm = ? AND (p.ciclo IS NULL OR p.ciclo != ?)";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('sss', $cycle, $scmCode, $cycle);
        $stmt->execute();
        return $stmt->affected_rows;
    }

    public function findPvIdsByScmCode(string $scmCode): array
    {
        $sql = "SELECT DISTINCT pv_id FROM pv_item WHERE scm = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('s', $scmCode);
        $stmt->execute();
        $result = $stmt->get_result();
        $pvIds = [];
        while ($row = $result->fetch_assoc()) {
            $pvIds[] = (int) $row['pv_id'];
        }
        return $pvIds;
    }

    public function delete(int $id): bool
    {
        $sql = "DELETE FROM scm WHERE id = ?";
        $stmt = $this->safePrepare($sql);
        $stmt->bind_param('i', $id);
        return $stmt->execute();
    }

    private function buildFilterClause(string $search, ?string $dateFrom = null, ?string $dateTo = null, array $segments = [], ?string $status = null, array $sites = [], ?string $ciclo = null, array $excludeStatuses = []): array
    {
        $conditions = [];
        $types = '';
        $params = [];

        if ($search !== '') {
            $conditions[] = "(s.scm LIKE ? OR s.site LIKE ? OR s.cidade LIKE ?
                OR s.atividade LIKE ? OR s.obs LIKE ?
                OR s.origem LIKE ? OR s.segmento LIKE ? OR e.mercado LIKE ?)";
            $like = "%{$search}%";
            $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like, $like]);
            $types .= str_repeat('s', 8);
        }

        if ($dateFrom !== null && $dateFrom !== '') {
            $conditions[] = 's.data >= ?';
            $params[] = $dateFrom;
            $types .= 's';
        }

        if ($dateTo !== null && $dateTo !== '') {
            $conditions[] = 's.data <= ?';
            $params[] = $dateTo;
            $types .= 's';
        }

        if (!empty($segments)) {
            $placeholders = implode(',', array_fill(0, count($segments), '?'));
            $conditions[] = "s.segmento IN ({$placeholders})";
            $params = array_merge($params, array_values($segments));
            $types .= str_repeat('s', count($segments));
        }

        if (!empty($sites)) {
            $placeholders = implode(',', array_fill(0, count($sites), '?'));
            $conditions[] = "s.site IN ({$placeholders})";
            $params = array_merge($params, array_values($sites));
            $types .= str_repeat('s', count($sites));
        }

        if ($status !== null && $status !== '') {
            $conditions[] = 'EXISTS (SELECT 1 FROM scm_items si_flt WHERE si_flt.scm_id = s.id AND si_flt.status = ?)';
            $params[] = $status;
            $types .= 's';
        }

        if ($ciclo !== null && $ciclo !== '') {
            $conditions[] = 'COALESCE(s.data_validacao, s.data_execucao, s.data) >= ? AND COALESCE(s.data_validacao, s.data_execucao, s.data) < ?';
            $params[] = $ciclo . '-01';
            $nextMonth = date('Y-m-d', strtotime($ciclo . '-01 +1 month'));
            $params[] = $nextMonth;
            $types .= 'ss';
        }

        if (!empty($excludeStatuses)) {
            $placeholders = implode(',', array_fill(0, count($excludeStatuses), '?'));
            $conditions[] = "EXISTS (SELECT 1 FROM scm_items si_ex WHERE si_ex.scm_id = s.id AND si_ex.status NOT IN ({$placeholders}))";
            $params = array_merge($params, array_values($excludeStatuses));
            $types .= str_repeat('s', count($excludeStatuses));
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$where, $types, $params];
    }
}
