<?php

namespace App\Api\Repositories;

use RuntimeException;

class PvDashboardRepository extends BaseRepository
{
    private function executePreparedQuery(string $sql, array $params, string $types): \mysqli_result
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Erro na preparação: ' . $this->conn->error);
        }
        if ($params) {
            $stmt->bind_param($types, ...$params);
        }
        if (!$stmt->execute()) {
            throw new RuntimeException('Erro na execução: ' . $stmt->error);
        }
        $result = $stmt->get_result();
        $stmt->close();
        return $result;
    }

    private function buildFilterParams(?string $periodStart, ?string $periodEnd, ?string $location): array
    {
        $conditions = [];
        $params = [];
        $types = '';

        if ($periodStart !== null && $periodStart !== '') {
            $conditions[] = 'pv.data >= ?';
            $params[] = $periodStart;
            $types .= 's';
        }
        if ($periodEnd !== null && $periodEnd !== '') {
            $conditions[] = 'pv.data <= ?';
            $params[] = $periodEnd;
            $types .= 's';
        }
        if ($location !== null && $location !== '') {
            $conditions[] = 'pv.local = ?';
            $params[] = $location;
            $types .= 's';
        }

        $clause = $conditions ? 'AND ' . implode(' AND ', $conditions) : '';
        return [$clause, $params, $types];
    }

    public function statusCounts(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        $sql = "
            SELECT pi.status, COUNT(DISTINCT pv.id) as count, COALESCE(SUM(pi.valor_total), 0) as totalValue
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE 1=1 {$filter}
            GROUP BY pi.status
            ORDER BY totalValue DESC
        ";
        $result = $this->executePreparedQuery($sql, $params, $types);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function financialByMonth(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $faturadoStatus = 'SCM aprovado', array $previsaoExcludeStatuses = ['SCM aprovado', 'Cancelado']): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);

        $sql = "
            SELECT mes,
                COALESCE(SUM(emitido), 0) as emitido,
                COALESCE(SUM(cobrado), 0) as cobrado
            FROM (
                SELECT DATE_FORMAT(pv.data, '%Y-%m') as mes,
                    pi.valor_total as emitido,
                    0 as cobrado
                FROM pv
                JOIN pv_item pi ON pi.pv_id = pv.id
                WHERE pi.status = ?
                  AND pv.data IS NOT NULL {$filter}

                UNION ALL

                SELECT pv.ciclo as mes,
                    0 as emitido,
                    pi.valor_total as cobrado
                FROM pv
                JOIN pv_item pi ON pi.pv_id = pv.id
                WHERE pi.status = ?
                  AND pv.ciclo IS NOT NULL
                  AND pv.ciclo != '' {$filter}
            ) t
            GROUP BY mes
            ORDER BY mes ASC
        ";

        $allParams = array_merge([$faturadoStatus], $params, [$faturadoStatus], $params);
        $allTypes = 's' . $types . 's' . $types;

        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    private function buildFilterParamsWithoutLocation(?string $periodStart, ?string $periodEnd): array
    {
        $conditions = [];
        $params = [];
        $types = '';

        if ($periodStart !== null && $periodStart !== '') {
            $conditions[] = 'pv.data >= ?';
            $params[] = $periodStart;
            $types .= 's';
        }
        if ($periodEnd !== null && $periodEnd !== '') {
            $conditions[] = 'pv.data <= ?';
            $params[] = $periodEnd;
            $types .= 's';
        }

        $clause = $conditions ? 'AND ' . implode(' AND ', $conditions) : '';
        return [$clause, $params, $types];
    }

    private function buildLocationOrFornecimentoFilter(?string $location): array
    {
        if ($location === null || $location === '') {
            return ['', [], ''];
        }
        return ["AND (pv.local = ? OR pv.local = 'Fornecimento')", [$location], 's'];
    }

    public function listEquipmentSiteAliases(): array
    {
        $sql = "SELECT DISTINCT local, local_scm
                FROM equipamentos
                WHERE local IS NOT NULL AND local != '' AND local != 'Fornecimento'";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function listApprovedLocationItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado'): array
    {
        [$dateFilter, $dateParams, $dateTypes] = $this->buildFilterParamsWithoutLocation($periodStart, $periodEnd);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationOrFornecimentoFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pv.local, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE pi.status = ? {$dateFilter} {$locFilter}
        ";

        $allParams = array_merge([$approvedStatus], $dateParams, $locParams);
        $allTypes = 's' . $dateTypes . $locTypes;
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function listApprovedDashboardItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado'): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);

        $sql = "
            SELECT pv.id as pv_id, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao,
                   pi.fatura, pi.quantidade, pi.valor, pi.valor_total, pi.scm, pi.status
            FROM pv_item pi
            JOIN pv ON pv.id = pi.pv_id
            WHERE pi.status = ? {$filter}
        ";

        $allParams = array_merge([$approvedStatus], $params);
        $allTypes = 's' . $types;
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function listMixedScmItemsForDashboard(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);

        $sql = "
            SELECT pv.id as pv_id, pv.data, pv.ciclo, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.quantidade, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE EXISTS (
                SELECT 1
                FROM pv_item pi_m
                JOIN scm s ON s.scm = pi_m.scm
                JOIN scm_items si ON si.scm_id = s.id
                WHERE pi_m.pv_id = pv.id
                  AND pi_m.scm IS NOT NULL
                  AND pi_m.scm != ''
                  AND si.status = 'SCM negado'
            ) {$filter}
        ";

        $result = $this->executePreparedQuery($sql, $params, $types);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function getScmItemsByCodes(array $scmCodes): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', $scmCodes), static fn($code) => $code !== '')));
        if (empty($codes)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($codes), '?'));
        $sql = "
            SELECT s.scm, si.servico, si.subtotal_execucao, si.status
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            WHERE s.scm IN ({$placeholders})
            ORDER BY si.id ASC
        ";

        $stmt = $this->safePrepare($sql);
        $types = str_repeat('s', count($codes));
        $stmt->bind_param($types, ...$codes);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $grouped = [];
        foreach ($rows as $row) {
            $code = trim((string)($row['scm'] ?? ''));
            if ($code === '') {
                continue;
            }
            $grouped[$code][] = [
                'servico' => $row['servico'] ?? '',
                'subtotal_execucao' => $row['subtotal_execucao'] ?? 0,
                'status' => $row['status'] ?? '',
            ];
        }

        return $grouped;
    }

    public function listEquipmentItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado'): array
    {
        [$dateFilter, $dateParams, $dateTypes] = $this->buildFilterParamsWithoutLocation($periodStart, $periodEnd);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationOrFornecimentoFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pv.local as pv_local, e.equipamento, e.local as equipamento_local,
                   pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN equipamentos e ON e.id = pv.equipamento_id
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE pi.status = ? {$dateFilter} {$locFilter}
        ";

        $allParams = array_merge([$approvedStatus], $dateParams, $locParams);
        $allTypes = 's' . $dateTypes . $locTypes;
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function topLocations(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado'): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        $approvedStatus = addslashes($approvedStatus);

        $sql = "
            SELECT pv.local, COALESCE(SUM(pi.valor_total), 0) as totalValue, COUNT(DISTINCT pv.id) as pvCount
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE EXISTS (SELECT 1 FROM pv_item pi2 WHERE pi2.pv_id = pv.id AND pi2.status = '{$approvedStatus}') {$filter}
            GROUP BY pv.local
            ORDER BY totalValue DESC
            LIMIT 10
        ";
        $result = $this->executePreparedQuery($sql, $params, $types);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function topMaterials(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, array $lpuOrigins = ['lpu_material_clima', 'lpu_material_chiller'], string $approvedStatus = 'SCM aprovado'): array
    {
        return $this->topItemsByLpuOrigins($periodStart, $periodEnd, $location, $lpuOrigins, $approvedStatus, 'quantidade');
    }

    public function topServices(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, array $lpuOrigins = ['lpu_servico_clima', 'lpu_servico_chiller', 'lpu_civil'], string $approvedStatus = 'SCM aprovado'): array
    {
        return $this->topItemsByLpuOrigins($periodStart, $periodEnd, $location, $lpuOrigins, $approvedStatus, 'valorTotal');
    }

    private function topItemsByLpuOrigins(?string $periodStart, ?string $periodEnd, ?string $location, array $lpuOrigins, string $approvedStatus, string $orderBy): array
    {
        if (empty($lpuOrigins)) {
            return [];
        }

        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);

        $placeholders = implode(',', array_fill(0, count($lpuOrigins), '?'));
        $labelExpr = "COALESCE(NULLIF(TRIM(pi.descricao_lpu), ''), NULLIF(TRIM(pi.descricao), ''))";
        $orderClause = $orderBy === 'quantidade'
            ? 'quantidade DESC, valorTotal DESC'
            : 'valorTotal DESC, quantidade DESC';
        $sql = "
            SELECT {$labelExpr} as descricao_lpu, '' as descricao,
                   COALESCE(SUM(pi.quantidade), 0) as quantidade,
                   COALESCE(SUM(pi.valor_total), 0) as valorTotal
            FROM pv_item pi
            JOIN pv ON pv.id = pi.pv_id
            WHERE pi.lpu_origem IN ({$placeholders})
              AND pi.status = ?
              AND {$labelExpr} IS NOT NULL
              {$filter}
            GROUP BY {$labelExpr}
            ORDER BY {$orderClause}
            LIMIT 10
        ";

        $allParams = array_merge(array_values($lpuOrigins), [$approvedStatus], $params);
        $allTypes = str_repeat('s', count($lpuOrigins)) . 's' . $types;

        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function topEquipment(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        $sql = "
            SELECT e.equipamento, e.local, COALESCE(SUM(pi.valor_total), 0) as totalValue
            FROM pv
            JOIN equipamentos e ON e.id = pv.equipamento_id
            LEFT JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE 1=1 {$filter}
            GROUP BY e.id, e.equipamento, e.local
            ORDER BY totalValue DESC
            LIMIT 10
        ";
        $result = $this->executePreparedQuery($sql, $params, $types);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function pvByMonth(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        $sql = "
            SELECT DATE_FORMAT(pv.data, '%Y-%m') as mes, COUNT(*) as total
            FROM pv
            WHERE pv.data IS NOT NULL {$filter}
            GROUP BY DATE_FORMAT(pv.data, '%Y-%m')
            ORDER BY mes ASC
        ";
        $result = $this->executePreparedQuery($sql, $params, $types);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function totalPvCount(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, ?string $excludeStatus = null): int
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        if ($excludeStatus !== null && $excludeStatus !== '') {
            $sql = "
                SELECT COUNT(*) as total
                FROM pv
                WHERE EXISTS (
                    SELECT 1 FROM pv_item pi_act
                    WHERE pi_act.pv_id = pv.id AND pi_act.status != ?
                ) {$filter}
            ";
            $allParams = array_merge([$excludeStatus], $params);
            $allTypes = 's' . $types;
        } else {
            $sql = "SELECT COUNT(*) as total FROM pv WHERE 1=1 {$filter}";
            $allParams = $params;
            $allTypes = $types;
        }
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        $row = $result->fetch_assoc();
        return (int) ($row['total'] ?? 0);
    }

    public function totalPvValue(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, ?string $excludeStatus = null): float
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);
        if ($excludeStatus !== null && $excludeStatus !== '') {
            $sql = "
                SELECT COALESCE(SUM(pi.valor_total), 0) as total
                FROM pv
                JOIN pv_item pi ON pi.pv_id = pv.id
                WHERE pi.status != ? {$filter}
            ";
            $allParams = array_merge([$excludeStatus], $params);
            $allTypes = 's' . $types;
        } else {
            $sql = "
                SELECT COALESCE(SUM(pi.valor_total), 0) as total
                FROM pv
                JOIN pv_item pi ON pi.pv_id = pv.id
                WHERE 1=1 {$filter}
            ";
            $allParams = $params;
            $allTypes = $types;
        }
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        $row = $result->fetch_assoc();
        return (float) ($row['total'] ?? 0);
    }

    public function listLocations(): array
    {
        $sql = "SELECT DISTINCT local FROM pv ORDER BY local";
        $stmt = $this->safePrepare($sql);
        $stmt->execute();
        $result = $stmt->get_result();
        $locals = [];
        while ($row = $result->fetch_assoc()) {
            $locals[] = $row['local'];
        }
        return $locals;
    }
}
