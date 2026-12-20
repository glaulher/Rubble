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

    private function buildLocationFilter(?string $location): array
    {
        if ($location === null || $location === '') {
            return ['', [], ''];
        }
        return ['AND pv.local = ?', [$location], 's'];
    }

    private function buildScmEffectiveDateConditions(?string $periodStart, ?string $periodEnd, bool $requireLinkedCode = false): array
    {
        $conditions = [];
        $params = [];
        $types = '';

        if ($requireLinkedCode) {
            $conditions[] = "pi.scm IS NOT NULL";
            $conditions[] = "pi.scm != ''";
        }
        if ($periodStart !== null && $periodStart !== '') {
            $conditions[] = 'COALESCE(s.data_validacao, s.data_execucao, s.data) >= ?';
            $params[] = $periodStart;
            $types .= 's';
        }
        if ($periodEnd !== null && $periodEnd !== '') {
            $conditions[] = 'COALESCE(s.data_validacao, s.data_execucao, s.data) <= ?';
            $params[] = $periodEnd;
            $types .= 's';
        }

        $clause = $conditions ? 'AND ' . implode(' AND ', $conditions) : '';
        return [$clause, $params, $types];
    }

    private function buildChartDateJoinAndFilter(?string $periodStart, ?string $periodEnd, string $dateMode = 'pv'): array
    {
        if ($dateMode === 'scm') {
            [$dateFilter, $dateParams, $dateTypes] = $this->buildScmEffectiveDateConditions($periodStart, $periodEnd, true);
            return ['JOIN scm s ON s.scm = pi.scm', $dateFilter, $dateParams, $dateTypes];
        }

        [$dateFilter, $dateParams, $dateTypes] = $this->buildFilterParamsWithoutLocation($periodStart, $periodEnd);
        return ['', $dateFilter, $dateParams, $dateTypes];
    }

    public function scmLinkedStatusSummary(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$scmDateFilter, $scmDateParams, $scmDateTypes] = $this->buildScmEffectiveDateConditions($periodStart, $periodEnd, false);
        [$pvLocFilter, $pvLocParams, $pvLocTypes] = $this->buildLocationFilter($location);

        $valueSql = "
            SELECT LOWER(TRIM(COALESCE(si.status, ''))) AS status_key,
                   COUNT(DISTINCT s.id) AS scm_count,
                   COALESCE(SUM(si.subtotal_execucao), 0) AS total_value
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            WHERE EXISTS (
                SELECT 1
                FROM pv_item pi
                JOIN pv ON pv.id = pi.pv_id
                WHERE pi.scm = s.scm
                  AND pi.scm IS NOT NULL
                  AND pi.scm != ''
                  {$pvLocFilter}
            )
            {$scmDateFilter}
            GROUP BY LOWER(TRIM(COALESCE(si.status, '')))
        ";
        $valueRows = $this->executePreparedQuery(
            $valueSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_all(MYSQLI_ASSOC);

        $pvCountSql = "
            SELECT LOWER(TRIM(COALESCE(si.status, ''))) AS status_key,
                   COUNT(DISTINCT pi.pv_id) AS pv_count
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            JOIN pv_item pi ON pi.scm = s.scm
            JOIN pv ON pv.id = pi.pv_id
            WHERE pi.scm IS NOT NULL
              AND pi.scm != ''
              {$pvLocFilter}
              {$scmDateFilter}
            GROUP BY LOWER(TRIM(COALESCE(si.status, '')))
        ";
        $pvCountRows = $this->executePreparedQuery(
            $pvCountSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_all(MYSQLI_ASSOC);

        $pvCountByStatus = [];
        foreach ($pvCountRows as $row) {
            $pvCountByStatus[(string) ($row['status_key'] ?? '')] = (int) ($row['pv_count'] ?? 0);
        }

        $byStatus = [];
        foreach ($valueRows as $row) {
            $key = (string) ($row['status_key'] ?? '');
            $byStatus[] = [
                'status' => $key,
                'scm_count' => (int) ($row['scm_count'] ?? 0),
                'pv_count' => $pvCountByStatus[$key] ?? 0,
                'total_value' => (float) ($row['total_value'] ?? 0),
            ];
        }

        $totalValueSql = "
            SELECT COUNT(DISTINCT s.id) AS scm_count,
                   COALESCE(SUM(si.subtotal_execucao), 0) AS total_value
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            WHERE EXISTS (
                SELECT 1
                FROM pv_item pi
                JOIN pv ON pv.id = pi.pv_id
                WHERE pi.scm = s.scm
                  AND pi.scm IS NOT NULL
                  AND pi.scm != ''
                  {$pvLocFilter}
            )
            AND LOWER(TRIM(COALESCE(si.status, ''))) NOT IN ('scm em aberto', 'em aberto', 'aberto')
            {$scmDateFilter}
        ";
        $totalValueRow = $this->executePreparedQuery(
            $totalValueSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_assoc() ?: [];

        $totalPvSql = "
            SELECT COUNT(DISTINCT pi.pv_id) AS pv_count
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            JOIN pv_item pi ON pi.scm = s.scm
            JOIN pv ON pv.id = pi.pv_id
            WHERE pi.scm IS NOT NULL
              AND pi.scm != ''
              AND LOWER(TRIM(COALESCE(si.status, ''))) NOT IN ('scm em aberto', 'em aberto', 'aberto')
              {$pvLocFilter}
              {$scmDateFilter}
        ";
        $totalPvRow = $this->executePreparedQuery(
            $totalPvSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_assoc() ?: [];

        return [
            'byStatus' => $byStatus,
            'totals' => [
                'scm_count' => (int) ($totalValueRow['scm_count'] ?? 0),
                'pv_count' => (int) ($totalPvRow['pv_count'] ?? 0),
                'total_value' => (float) ($totalValueRow['total_value'] ?? 0),
            ],
        ];
    }

    public function listFunnelItemsForCardDetails(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$filter, $params, $types] = $this->buildFilterParams($periodStart, $periodEnd, $location);

        $sql = "
            SELECT pv.id as pv_id, pv.numero_pv, pv.local,
                   pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura,
                   pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            WHERE 1=1 {$filter}
            ORDER BY pv.id DESC, pi.id ASC
        ";

        return $this->executePreparedQuery($sql, $params, $types)->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Fetch SCM totals per status alongside PV weights so shared multi-PV SCMs never duplicate values.
     *
     * @return array{scmTotals: array<int, array<string, mixed>>, pvWeights: array<int, array<string, mixed>>}
     */
    public function listScmLinkedRowsForCardDetails(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null): array
    {
        [$scmDateFilter, $scmDateParams, $scmDateTypes] = $this->buildScmEffectiveDateConditions($periodStart, $periodEnd, false);
        [$pvLocFilter, $pvLocParams, $pvLocTypes] = $this->buildLocationFilter($location);

        $scmTotalsSql = "
            SELECT s.scm,
                   LOWER(TRIM(COALESCE(si.status, ''))) AS status_key,
                   COALESCE(SUM(si.subtotal_execucao), 0) AS total_value
            FROM scm s
            JOIN scm_items si ON si.scm_id = s.id
            WHERE EXISTS (
                SELECT 1
                FROM pv_item pi
                JOIN pv ON pv.id = pi.pv_id
                WHERE pi.scm = s.scm
                  AND pi.scm IS NOT NULL
                  AND pi.scm != ''
                  {$pvLocFilter}
            )
            {$scmDateFilter}
            GROUP BY s.id, s.scm, LOWER(TRIM(COALESCE(si.status, '')))
        ";
        $scmTotals = $this->executePreparedQuery(
            $scmTotalsSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_all(MYSQLI_ASSOC);

        $pvWeightsSql = "
            SELECT pi.scm, pv.id AS pv_id, pv.numero_pv, pv.local,
                   COALESCE(SUM(pi.valor_total), 0) AS pv_weight
            FROM pv_item pi
            JOIN pv ON pv.id = pi.pv_id
            WHERE pi.scm IS NOT NULL
              AND pi.scm != ''
              {$pvLocFilter}
              AND EXISTS (
                  SELECT 1
                  FROM scm s
                  WHERE s.scm = pi.scm
                  {$scmDateFilter}
              )
            GROUP BY pi.scm, pv.id, pv.numero_pv, pv.local
            ORDER BY pv.id DESC
        ";
        $pvWeights = $this->executePreparedQuery(
            $pvWeightsSql,
            array_merge($pvLocParams, $scmDateParams),
            $pvLocTypes . $scmDateTypes
        )->fetch_all(MYSQLI_ASSOC);

        return [
            'scmTotals' => $scmTotals,
            'pvWeights' => $pvWeights,
        ];
    }

    public function listApprovedLocationItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado', string $dateMode = 'pv'): array
    {
        [$scmJoin, $dateFilter, $dateParams, $dateTypes] = $this->buildChartDateJoinAndFilter($periodStart, $periodEnd, $dateMode);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationOrFornecimentoFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pv.local, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            {$scmJoin}
            WHERE pi.status = ? {$dateFilter} {$locFilter}
        ";

        $allParams = array_merge([$approvedStatus], $dateParams, $locParams);
        $allTypes = 's' . $dateTypes . $locTypes;
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function listApprovedDashboardItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado', string $dateMode = 'pv'): array
    {
        [$scmJoin, $dateFilter, $dateParams, $dateTypes] = $this->buildChartDateJoinAndFilter($periodStart, $periodEnd, $dateMode);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao,
                   pi.fatura, pi.quantidade, pi.valor, pi.valor_total, pi.scm, pi.status
            FROM pv_item pi
            JOIN pv ON pv.id = pi.pv_id
            {$scmJoin}
            WHERE pi.status = ? {$dateFilter} {$locFilter}
        ";

        $allParams = array_merge([$approvedStatus], $dateParams, $locParams);
        $allTypes = 's' . $dateTypes . $locTypes;
        $result = $this->executePreparedQuery($sql, $allParams, $allTypes);
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    public function listMixedScmItemsForDashboard(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $dateMode = 'pv'): array
    {
        [$scmJoin, $dateFilter, $dateParams, $dateTypes] = $this->buildChartDateJoinAndFilter($periodStart, $periodEnd, $dateMode);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pv.data, pv.ciclo, pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.quantidade, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN pv_item pi ON pi.pv_id = pv.id
            {$scmJoin}
            WHERE EXISTS (
                SELECT 1
                FROM pv_item pi_m
                JOIN scm sm ON sm.scm = pi_m.scm
                JOIN scm_items si ON si.scm_id = sm.id
                WHERE pi_m.pv_id = pv.id
                  AND pi_m.scm IS NOT NULL
                  AND pi_m.scm != ''
                  AND si.status = 'SCM negado'
            ) {$dateFilter} {$locFilter}
        ";

        $result = $this->executePreparedQuery($sql, array_merge($dateParams, $locParams), $dateTypes . $locTypes);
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

    public function listEquipmentItems(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, string $approvedStatus = 'SCM aprovado', string $dateMode = 'pv'): array
    {
        [$scmJoin, $dateFilter, $dateParams, $dateTypes] = $this->buildChartDateJoinAndFilter($periodStart, $periodEnd, $dateMode);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationOrFornecimentoFilter($location);

        $sql = "
            SELECT pv.id as pv_id, pv.local as pv_local, e.equipamento, e.local as equipamento_local,
                   pi.lpu_origem, pi.numero_item, pi.descricao_lpu, pi.descricao, pi.fatura, pi.valor_total, pi.scm, pi.status
            FROM pv
            JOIN equipamentos e ON e.id = pv.equipamento_id
            JOIN pv_item pi ON pi.pv_id = pv.id
            {$scmJoin}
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

    public function topMaterials(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, array $lpuOrigins = ['lpu_material_clima', 'lpu_material_chiller'], string $approvedStatus = 'SCM aprovado', string $dateMode = 'pv'): array
    {
        return $this->topItemsByLpuOrigins($periodStart, $periodEnd, $location, $lpuOrigins, $approvedStatus, 'quantidade', $dateMode);
    }

    public function topServices(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, array $lpuOrigins = ['lpu_servico_clima', 'lpu_servico_chiller', 'lpu_civil'], string $approvedStatus = 'SCM aprovado', string $dateMode = 'pv'): array
    {
        return $this->topItemsByLpuOrigins($periodStart, $periodEnd, $location, $lpuOrigins, $approvedStatus, 'valorTotal', $dateMode);
    }

    private function topItemsByLpuOrigins(?string $periodStart, ?string $periodEnd, ?string $location, array $lpuOrigins, string $approvedStatus, string $orderBy, string $dateMode = 'pv'): array
    {
        if (empty($lpuOrigins)) {
            return [];
        }

        [$scmJoin, $dateFilter, $dateParams, $dateTypes] = $this->buildChartDateJoinAndFilter($periodStart, $periodEnd, $dateMode);
        [$locFilter, $locParams, $locTypes] = $this->buildLocationFilter($location);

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
            {$scmJoin}
            WHERE pi.lpu_origem IN ({$placeholders})
              AND pi.status = ?
              AND {$labelExpr} IS NOT NULL
              {$dateFilter}
              {$locFilter}
            GROUP BY {$labelExpr}
            ORDER BY {$orderClause}
            LIMIT 10
        ";

        $allParams = array_merge(array_values($lpuOrigins), [$approvedStatus], $dateParams, $locParams);
        $allTypes = str_repeat('s', count($lpuOrigins)) . 's' . $dateTypes . $locTypes;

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
