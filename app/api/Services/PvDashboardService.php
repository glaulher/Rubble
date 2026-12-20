<?php

namespace App\Api\Services;

use App\Api\Repositories\PvDashboardRepository;

class PvDashboardService
{
    public const FATURADO_STATUS = 'SCM aprovado';
    public const PREVISAO_EXCLUDE_STATUSES = ['SCM aprovado', 'Cancelado'];
    public const APPROVED_STATUS = 'SCM aprovado';
    public const EXCLUDED_TOTAL_STATUS = 'Cancelado';
    public const MATERIAL_LPU_ORIGINS = ['lpu_material_clima', 'lpu_material_chiller'];
    public const SERVICE_LPU_ORIGINS = ['lpu_servico_clima', 'lpu_servico_chiller', 'lpu_civil'];

    private PvDashboardRepository $repository;

    private const STATUS_GROUPS = [
        'scm_aprovado' => [
            'label' => 'Faturado',
            'statuses' => ['SCM aprovado'],
            'type' => 'value',
        ],
        'aguardando_liberacao' => [
            'label' => 'Aguardando Liberação',
            'statuses' => [
                'Aguardando envio',
                'E-mail de lib. aquisição/serviço',
                'E-mail de lib. compr.',
                'E-mail de aprov. serv.',
                'E-mail de aprov. serv. realizado',
            ],
            'type' => 'value',
        ],
        'liberado_execucao' => [
            'label' => 'Liberado p/ Execução',
            'statuses' => ['Aprovado aquisição/serviço', 'Aprovado serv.', 'aprovado compr.'],
            'type' => 'value',
        ],
        'scm_enviado' => [
            'label' => 'Em Análise SCM',
            'statuses' => ['SCM enviado'],
            'type' => 'value',
        ],
        'negados' => [
            'label' => 'Negados',
            'statuses' => ['SCM negado'],
            'type' => 'value',
        ],
    ];

    private const SCM_LINKED_STATUS_GROUPS = [
        'scm_aprovado' => [
            'label' => 'SCM Concluído',
            'statuses' => ['SCM aprovado', 'GERADO'],
        ],
        'scm_validado' => [
            'label' => 'SCM Validado pelo Diretor',
            'statuses' => ['SCM validado', 'VALIDADO'],
        ],
        'scm_verificado' => [
            'label' => 'SCM Conf. pela Coordenação',
            'statuses' => ['SCM verificado', 'VERIFICADO', 'CONFERIDO'],
        ],
        'scm_enviado' => [
            'label' => 'SCM em Análise',
            'statuses' => ['SCM enviado', 'EXECUTADO'],
        ],
        'scm_negado' => [
            'label' => 'Negado',
            'statuses' => ['SCM negado', 'NEGADO'],
        ],
    ];

    public function __construct(?PvDashboardRepository $repository = null)
    {
        $this->repository = $repository ?? new PvDashboardRepository();
    }

    public function getStats(?string $periodStart = null, ?string $periodEnd = null, ?string $location = null, ?string $statusGroup = null, string $dateMode = 'pv'): array
    {
        $normalizedDateMode = $dateMode === 'scm' ? 'scm' : 'pv';

        $statusCounts = $this->repository->statusCounts($periodStart, $periodEnd, $location);
        $scmLinkedSummary = $this->repository->scmLinkedStatusSummary($periodStart, $periodEnd, $location);
        $financialByMonth = $this->repository->financialByMonth(
            $periodStart, $periodEnd, $location,
            self::FATURADO_STATUS, self::PREVISAO_EXCLUDE_STATUSES
        );
        $siteAliases = $this->repository->listEquipmentSiteAliases();
        $locationItems = $this->repository->listApprovedLocationItems(
            $periodStart, $periodEnd, $location,
            self::APPROVED_STATUS, $normalizedDateMode
        );
        $mixedScmItems = $this->repository->listMixedScmItemsForDashboard($periodStart, $periodEnd, $location, 'pv');
        $mixedScmChartItems = $normalizedDateMode === 'scm'
            ? $this->repository->listMixedScmItemsForDashboard($periodStart, $periodEnd, $location, 'scm')
            : $mixedScmItems;
        $equipmentItems = $this->repository->listEquipmentItems(
            $periodStart, $periodEnd, $location,
            self::APPROVED_STATUS, $normalizedDateMode
        );
        $approvedDashboardItems = $this->repository->listApprovedDashboardItems(
            $periodStart, $periodEnd, $location,
            self::APPROVED_STATUS, $normalizedDateMode
        );
        $scmItemsByCode = $this->loadScmItemsMap(array_merge(
            $mixedScmItems,
            $mixedScmChartItems,
            $locationItems,
            $equipmentItems,
            $approvedDashboardItems
        ));
        $locationItems = self::filterApprovedItems($locationItems, $scmItemsByCode);
        $topLocations = self::aggregateTopLocations($locationItems, $siteAliases, 10, $location);
        $topMaterials = $this->repository->topMaterials(
            $periodStart, $periodEnd, $location,
            self::MATERIAL_LPU_ORIGINS, self::APPROVED_STATUS, $normalizedDateMode
        );
        $topServices = $this->repository->topServices(
            $periodStart, $periodEnd, $location,
            self::SERVICE_LPU_ORIGINS, self::APPROVED_STATUS, $normalizedDateMode
        );
        $equipmentItems = self::filterApprovedItems($equipmentItems, $scmItemsByCode);
        $topEquipment = self::aggregateTopEquipment($equipmentItems, $siteAliases, 10, $location);
        $approvedDashboardItems = self::filterApprovedItems($approvedDashboardItems, $scmItemsByCode);
        $itemsTable = self::aggregateApprovedItemsTable($approvedDashboardItems);
        $pvByMonth = $this->repository->pvByMonth($periodStart, $periodEnd, $location);
        $locations = $this->repository->listLocations();

        $realTotalCount = $this->repository->totalPvCount($periodStart, $periodEnd, $location, self::EXCLUDED_TOTAL_STATUS);
        $realTotalValue = $this->repository->totalPvValue($periodStart, $periodEnd, $location, self::EXCLUDED_TOTAL_STATUS);

        $statusMap = [];
        foreach ($statusCounts as $s) {
            $statusMap[mb_strtolower((string) $s['status'], 'UTF-8')] = [
                'count' => (int) $s['count'],
                'value' => (float) $s['totalValue'],
            ];
        }

        if ($normalizedDateMode === 'scm') {
            $unusedMaterials = [];
            $unusedServices = [];
            $unusedStatusMap = $statusMap;
            $unusedFinancial = [];
            self::reconcileMixedScmStats($mixedScmItems, $scmItemsByCode, $statusMap, $financialByMonth, $unusedMaterials, $unusedServices);
            self::reconcileMixedScmStats($mixedScmChartItems, $scmItemsByCode, $unusedStatusMap, $unusedFinancial, $topMaterials, $topServices);
        } else {
            self::reconcileMixedScmStats($mixedScmItems, $scmItemsByCode, $statusMap, $financialByMonth, $topMaterials, $topServices);
        }

        $scmLinkedBreakdown = self::buildScmLinkedBreakdown($scmLinkedSummary);
        $scmLinkedTotalValue = (float) ($scmLinkedSummary['totals']['total_value'] ?? 0);

        $breakdown = [];

        foreach (self::STATUS_GROUPS as $key => $group) {
            $count = 0;
            $value = 0;
            foreach ($group['statuses'] as $st) {
                $lookupKey = mb_strtolower($st, 'UTF-8');
                if (isset($statusMap[$lookupKey])) {
                    $count += $statusMap[$lookupKey]['count'];
                    $value += $statusMap[$lookupKey]['value'];
                }
            }
            $breakdown[] = [
                'key' => $key,
                'label' => $group['label'],
                'value' => $value,
                'count' => $count,
                'type' => $group['type'],
            ];
        }

        $breakdown[] = [
            'key' => 'total_geral',
            'label' => 'Total Geral',
            'value' => $realTotalValue,
            'count' => $realTotalCount,
            'type' => 'value',
        ];

        $totalFaturado = 0;
        $totalPrevisao = 0;
        foreach ($breakdown as $b) {
            if ($b['key'] === 'scm_aprovado') {
                $totalFaturado += $b['value'];
            } elseif (in_array($b['key'], ['aguardando_liberacao', 'liberado_execucao', 'scm_enviado'], true)) {
                $totalPrevisao += $b['value'];
            }
        }

        return [
            'statusBreakdown' => $breakdown,
            'statusTotalPvCount' => $realTotalCount,
            'statusTotalValue' => $realTotalValue,
            'scmLinkedBreakdown' => $scmLinkedBreakdown,
            'scmLinkedTotalValue' => $scmLinkedTotalValue,
            'dateMode' => $normalizedDateMode,
            'totals' => [
                'totalPvCount' => $realTotalCount,
                'totalFaturado' => $totalFaturado,
                'totalPrevisao' => $totalPrevisao,
            ],
            'financialByMonth' => $financialByMonth,
            'topLocations' => $topLocations,
            'topMaterials' => $topMaterials,
            'topServices' => $topServices,
            'topEquipment' => $topEquipment,
            'pvByMonth' => $pvByMonth,
            'locations' => $locations,
            'itemsTable' => $itemsTable,
        ];
    }

    /**
     * Build card breakdown for PV-linked SCM records grouped by SCM item status.
     *
     * @param array<string, mixed> $summary
     * @return array<int, array<string, mixed>>
     */
    public static function buildScmLinkedBreakdown(array $summary): array
    {
        $byStatus = [];
        foreach ($summary['byStatus'] ?? [] as $row) {
            $key = mb_strtolower(trim((string) ($row['status'] ?? '')), 'UTF-8');
            if ($key === '') {
                continue;
            }
            $byStatus[$key] = [
                'value' => (float) ($row['total_value'] ?? 0),
                'scmCount' => (int) ($row['scm_count'] ?? 0),
                'pvCount' => (int) ($row['pv_count'] ?? 0),
            ];
        }

        $breakdown = [];
        foreach (self::SCM_LINKED_STATUS_GROUPS as $key => $group) {
            $value = 0.0;
            $scmCount = 0;
            $pvCount = 0;
            foreach ($group['statuses'] as $statusName) {
                $lookup = mb_strtolower($statusName, 'UTF-8');
                if (isset($byStatus[$lookup])) {
                    $value += $byStatus[$lookup]['value'];
                    $scmCount += $byStatus[$lookup]['scmCount'];
                    $pvCount += $byStatus[$lookup]['pvCount'];
                }
            }
            $breakdown[] = [
                'key' => $key,
                'label' => $group['label'],
                'value' => round($value, 2),
                'scmCount' => $scmCount,
                'pvCount' => $pvCount,
                'type' => 'value',
            ];
        }

        $totals = $summary['totals'] ?? [];
        $breakdown[] = [
            'key' => 'total_scm',
            'label' => 'Total postado no SCM',
            'value' => round((float) ($totals['total_value'] ?? 0), 2),
            'scmCount' => (int) ($totals['scm_count'] ?? 0),
            'pvCount' => (int) ($totals['pv_count'] ?? 0),
            'type' => 'value',
        ];

        return $breakdown;
    }

    /**
     * Return PV-level detail rows for a clicked KPI card, matching the card's active date mode.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getCardDetails(
        string $cardKey,
        ?string $periodStart = null,
        ?string $periodEnd = null,
        ?string $location = null,
        string $dateMode = 'pv'
    ): array {
        $normalizedDateMode = $dateMode === 'scm' ? 'scm' : 'pv';

        if ($normalizedDateMode === 'scm') {
            $validKeys = array_merge(array_keys(self::SCM_LINKED_STATUS_GROUPS), ['total_scm']);
            if (!in_array($cardKey, $validKeys, true)) {
                throw new \InvalidArgumentException('Card inválido para o modo SCM.');
            }
            $siteAliases = $this->repository->listEquipmentSiteAliases();
            $rows = $this->repository->listScmLinkedRowsForCardDetails($periodStart, $periodEnd, $location);
            return self::aggregateScmLinkedCardDetails($rows['scmTotals'] ?? [], $rows['pvWeights'] ?? [], $cardKey, $siteAliases);
        }

        $validKeys = array_merge(array_keys(self::STATUS_GROUPS), ['total_geral']);
        if (!in_array($cardKey, $validKeys, true)) {
            throw new \InvalidArgumentException('Card inválido para o modo Funil.');
        }

        $siteAliases = $this->repository->listEquipmentSiteAliases();
        $items = $this->repository->listFunnelItemsForCardDetails($periodStart, $periodEnd, $location);
        $scmItemsByCode = $this->loadScmItemsMap($items);
        return self::aggregateFunnelCardDetails($items, $scmItemsByCode, $cardKey, $siteAliases);
    }

    /**
     * Aggregate PV funnel item rows for a clicked Funnel card, applying mixed-SCM status reconciliation.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<string, array<int, array<string, mixed>>> $scmItemsByCode
     * @param array<int, array<string, mixed>> $siteAliases
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateFunnelCardDetails(array $items, array $scmItemsByCode, string $cardKey, array $siteAliases = []): array
    {
        $excludedLower = mb_strtolower(self::EXCLUDED_TOTAL_STATUS, 'UTF-8');
        $allowedLower = [];
        if ($cardKey !== 'total_geral') {
            foreach (self::STATUS_GROUPS[$cardKey]['statuses'] ?? [] as $st) {
                $allowedLower[] = mb_strtolower($st, 'UTF-8');
            }
        }

        $grouped = [];
        foreach ($items as $item) {
            $effectiveStatus = self::resolveEffectiveFunnelStatus($item, $scmItemsByCode);
            $statusLower = mb_strtolower(trim($effectiveStatus), 'UTF-8');

            if ($cardKey === 'total_geral') {
                if ($statusLower === $excludedLower) {
                    continue;
                }
            } elseif (!in_array($statusLower, $allowedLower, true)) {
                continue;
            }

            $pvId = (int) ($item['pv_id'] ?? 0);
            if ($pvId <= 0) {
                continue;
            }
            $rawLocal = trim((string) ($item['local'] ?? ''));
            if (!isset($grouped[$pvId])) {
                $grouped[$pvId] = [
                    'pv_id' => $pvId,
                    'numero_pv' => (string) ($item['numero_pv'] ?? ''),
                    'local' => $rawLocal,
                    'extractedSites' => [],
                    'scms' => [],
                    'valor_total' => 0.0,
                ];
            }
            if (self::isFornecimentoLocal($rawLocal)) {
                $site = self::extractCandidateSite($item['descricao'] ?? null, null, $siteAliases);
                if ($site !== null) {
                    $grouped[$pvId]['extractedSites'][$site] = true;
                }
            }
            $scm = trim((string) ($item['scm'] ?? ''));
            if ($scm !== '') {
                $grouped[$pvId]['scms'][$scm] = true;
            }
            $grouped[$pvId]['valor_total'] += (float) ($item['valor_total'] ?? 0);
        }

        return self::finalizeCardDetailRows($grouped);
    }

    /**
     * Aggregate PV-level rows for a clicked SCM-mode card, allocating shared multi-PV SCMs proportionally.
     *
     * @param array<int, array<string, mixed>> $scmTotals
     * @param array<int, array<string, mixed>> $pvWeights
     * @param array<int, array<string, mixed>> $siteAliases
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateScmLinkedCardDetails(array $scmTotals, array $pvWeights, string $cardKey, array $siteAliases = []): array
    {
        $excludedStatuses = ['scm em aberto', 'em aberto', 'aberto'];
        $allowedLower = [];
        if ($cardKey !== 'total_scm') {
            foreach (self::SCM_LINKED_STATUS_GROUPS[$cardKey]['statuses'] ?? [] as $st) {
                $allowedLower[] = mb_strtolower($st, 'UTF-8');
            }
        }

        $valueByScm = [];
        foreach ($scmTotals as $row) {
            $scmCode = trim((string) ($row['scm'] ?? ''));
            $statusKey = mb_strtolower(trim((string) ($row['status_key'] ?? '')), 'UTF-8');
            if ($scmCode === '' || $statusKey === '') {
                continue;
            }
            if ($cardKey === 'total_scm') {
                if (in_array($statusKey, $excludedStatuses, true)) {
                    continue;
                }
            } elseif (!in_array($statusKey, $allowedLower, true)) {
                continue;
            }
            $valueByScm[$scmCode] = ($valueByScm[$scmCode] ?? 0.0) + (float) ($row['total_value'] ?? 0);
        }

        $pvRowsByScm = [];
        foreach ($pvWeights as $row) {
            $scmCode = trim((string) ($row['scm'] ?? ''));
            $pvId = (int) ($row['pv_id'] ?? 0);
            if ($scmCode === '' || $pvId <= 0 || !array_key_exists($scmCode, $valueByScm)) {
                continue;
            }
            if (!isset($pvRowsByScm[$scmCode][$pvId])) {
                $pvRowsByScm[$scmCode][$pvId] = [
                    'pv_id' => $pvId,
                    'numero_pv' => (string) ($row['numero_pv'] ?? ''),
                    'local' => trim((string) ($row['local'] ?? '')),
                    'extractedSites' => [],
                    'pv_weight' => 0.0,
                ];
            }
            $pvRowsByScm[$scmCode][$pvId]['pv_weight'] += max(0.0, (float) ($row['pv_weight'] ?? 0));
            if (self::isFornecimentoLocal($pvRowsByScm[$scmCode][$pvId]['local'])) {
                $site = self::extractCandidateSite($row['descricao'] ?? null, $row['scm_site'] ?? null, $siteAliases);
                if ($site !== null) {
                    $pvRowsByScm[$scmCode][$pvId]['extractedSites'][$site] = true;
                }
            }
        }

        $grouped = [];
        foreach ($pvRowsByScm as $scmCode => $pvEntries) {
            $scmTotal = (float) ($valueByScm[$scmCode] ?? 0);
            $weightSum = 0.0;
            foreach ($pvEntries as $pvEntry) {
                $weightSum += (float) $pvEntry['pv_weight'];
            }
            $rowCount = count($pvEntries);

            foreach ($pvEntries as $pvId => $pvEntry) {
                if (!isset($grouped[$pvId])) {
                    $grouped[$pvId] = [
                        'pv_id' => $pvId,
                        'numero_pv' => $pvEntry['numero_pv'],
                        'local' => $pvEntry['local'],
                        'extractedSites' => [],
                        'scms' => [],
                        'valor_total' => 0.0,
                    ];
                }
                foreach ($pvEntry['extractedSites'] as $siteName => $_) {
                    $grouped[$pvId]['extractedSites'][$siteName] = true;
                }
                $grouped[$pvId]['scms'][$scmCode] = true;
                if ($weightSum > 0) {
                    $share = $scmTotal * ((float) $pvEntry['pv_weight'] / $weightSum);
                } else {
                    $share = $rowCount > 0 ? ($scmTotal / $rowCount) : 0.0;
                }
                $grouped[$pvId]['valor_total'] += $share;
            }
        }

        return self::finalizeCardDetailRows($grouped);
    }

    private static function isFornecimentoLocal(string $local): bool
    {
        return $local === '' || strcasecmp($local, 'Fornecimento') === 0;
    }

    /**
     * @param array<int, array<string, mixed>> $siteAliases
     */
    private static function extractCandidateSite(?string $description, ?string $scmSite, array $siteAliases): ?string
    {
        $site = self::extractSiteFromDescription((string) $description, $siteAliases);
        if ($site !== null && $site !== '') {
            return $site;
        }
        $scmTrim = trim((string) $scmSite);
        if ($scmTrim !== '' && strcasecmp($scmTrim, 'Fornecimento') !== 0) {
            return self::extractSiteFromDescription($scmTrim, $siteAliases) ?? $scmTrim;
        }
        return null;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, array<int, array<string, mixed>>> $scmItemsByCode
     */
    private static function resolveEffectiveFunnelStatus(array $item, array $scmItemsByCode): string
    {
        $rawStatus = (string) ($item['status'] ?? '');
        $scm = trim((string) ($item['scm'] ?? ''));
        if ($scm === '' || empty($scmItemsByCode[$scm])) {
            return $rawStatus;
        }

        $hasDenied = false;
        foreach ($scmItemsByCode[$scm] as $scmRow) {
            if (mb_strtolower(trim((string) ($scmRow['status'] ?? '')), 'UTF-8') === 'scm negado') {
                $hasDenied = true;
                break;
            }
        }
        if (!$hasDenied) {
            return $rawStatus;
        }

        return ScmService::resolvePvItemStatusFromScmItems($item, $scmItemsByCode[$scm]) ?? $rawStatus;
    }

    /**
     * @param array<int, array<string, mixed>> $grouped
     * @return array<int, array<string, mixed>>
     */
    private static function finalizeCardDetailRows(array $grouped): array
    {
        $result = [];
        foreach ($grouped as $entry) {
            $scmCodes = array_keys($entry['scms']);
            sort($scmCodes, SORT_STRING);
            $local = $entry['local'];
            if (!empty($entry['extractedSites'])) {
                $sites = array_keys($entry['extractedSites']);
                sort($sites, SORT_STRING);
                $local = implode(', ', $sites);
            }
            $result[] = [
                'pv_id' => $entry['pv_id'],
                'numero_pv' => $entry['numero_pv'],
                'local' => $local,
                'scm' => implode(', ', $scmCodes),
                'valor_total' => round((float) $entry['valor_total'], 2),
            ];
        }

        usort($result, static function (array $a, array $b): int {
            $cmp = $b['valor_total'] <=> $a['valor_total'];
            return $cmp !== 0 ? $cmp : strcmp($b['numero_pv'], $a['numero_pv']);
        });

        return $result;
    }

    /**
     * Aggregate approved PV items for the dashboard detail table (LPU vs FLPU).
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateApprovedItemsTable(array $rows): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $tipo = strcasecmp(trim((string) ($row['fatura'] ?? '')), 'flpu') === 0 ? 'FLPU' : 'LPU';
            $rawNum = (int) ($row['numero_item'] ?? 0);
            $numeroItem = ($tipo === 'FLPU' || $rawNum <= 0) ? '' : (string) $rawNum;

            $nome = trim((string) ($row['descricao_lpu'] ?? ''));
            if ($nome === '') {
                $nome = trim((string) ($row['descricao'] ?? ''));
            }
            if ($nome === '') {
                continue;
            }

            $qty = (float) ($row['quantidade'] ?? 0);
            $total = (float) ($row['valor_total'] ?? 0);
            $unitPrice = $qty > 0 ? round($total / $qty, 2) : round((float) ($row['valor'] ?? 0), 2);

            $key = $tipo . '|' . $numeroItem . '|' . mb_strtolower($nome, 'UTF-8') . '|' . number_format($unitPrice, 2, '.', '');
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'tipo' => $tipo,
                    'numeroItem' => $numeroItem,
                    'nome' => $nome,
                    'quantidade' => 0.0,
                    'valorUnitario' => $unitPrice,
                    'valorTotal' => 0.0,
                ];
            }
            $grouped[$key]['quantidade'] += $qty;
            $grouped[$key]['valorTotal'] += $total;
        }

        $result = array_values($grouped);
        foreach ($result as &$entry) {
            $entry['quantidade'] = round($entry['quantidade'], 2);
            $entry['valorTotal'] = round($entry['valorTotal'], 2);
        }
        unset($entry);

        usort($result, static function (array $a, array $b): int {
            $cmp = $b['valorTotal'] <=> $a['valorTotal'];
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmpQty = $b['quantidade'] <=> $a['quantidade'];
            return $cmpQty !== 0 ? $cmpQty : strcasecmp($a['nome'], $b['nome']);
        });

        return $result;
    }

    /**
     * Extract canonical site name from item description using known equipment aliases and site-code patterns.
     *
     * @param array<int, array<string, mixed>> $siteAliases
     */
    public static function extractSiteFromDescription(?string $description, array $siteAliases = []): ?string
    {
        $normalized = self::normalizeSearchText((string) $description);
        if ($normalized === '') {
            return null;
        }

        $aliasMap = self::buildSiteAliasMap($siteAliases);
        foreach ($aliasMap as $aliasUpper => $canonicalLocal) {
            if (preg_match('/(?<![A-Z0-9])' . preg_quote($aliasUpper, '/') . '(?![A-Z0-9])/', $normalized)) {
                return $canonicalLocal;
            }
        }

        if (preg_match('/\b([A-Z]{2,5}\d{0,3}DTC)\b/', $normalized, $m)) {
            return $m[1];
        }

        if (preg_match('/\b((?:RJO|VTA|MCE|NRI|RSD|TNG|BGU|SGO|SEA|TRL|PTS|VVA|CPD|CPS)[A-Z0-9]{2,5})\b/', $normalized, $m)) {
            return $m[1];
        }

        if (preg_match('/(?:^|\s-\s)\s*([A-Z]{3}-[A-Z]{2})\s*$/', $normalized, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Extract normalized machine identifier from item description (e.g., SELF 04, WM 01, IN-ROW 01).
     */
    public static function extractEquipmentFromDescription(?string $description): ?string
    {
        $normalized = self::normalizeSearchText((string) $description);
        if ($normalized === '') {
            return null;
        }

        $paddedPatterns = [
            ['/\bSELF\s*-?\s*SPLIT\s*-?\s*(\d{1,2})\b/', 'SELF SPLIT'],
            ['/\bSELF\s*-?\s*CONTAINED\s*-?\s*(\d{1,2})\b/', 'SELF CONTAINED'],
            ['/\bSPLIT\s+BUILT\s+IN\s*-?\s*(\d{1,2})\b/', 'SPLIT BUILT IN'],
            ['/\b(?:SPLIT\s+)?STULZ\s*-?\s*(\d{1,2})\b/', 'STULZ'],
            ['/\bIN[\s-]*ROW\s*-?\s*(\d{1,2})\b/', 'IN-ROW'],
            ['/\bSELF\s*-?\s*(\d{1,2})\b/', 'SELF'],
            ['/\bSPLIT\s*-?\s*(\d{1,2})\b/', 'SPLIT'],
            ['/\bWM\s*-?\s*(\d{1,2})\b/', 'WM'],
            ['/\bACJ?\s*-?\s*(\d{1,2})\b/', 'ACJ'],
        ];

        foreach ($paddedPatterns as [$regex, $label]) {
            if (preg_match($regex, $normalized, $m)) {
                return $label . ' ' . str_pad((string) ((int) $m[1]), 2, '0', STR_PAD_LEFT);
            }
        }

        if (preg_match('/\bCHILLER\s*-?\s*(\d{1,2})\b/', $normalized, $m)) {
            return 'CHILLER ' . (int) $m[1];
        }

        if (preg_match('/\bMAQUINA\s*-?\s*(\d{1,2})\b/', $normalized, $m)) {
            return 'MÁQUINA ' . (int) $m[1];
        }

        return null;
    }

    /**
     * Aggregate Pareto top locations, extracting site from item description for Fornecimento PVs
     * and ignoring items where no site can be resolved.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $siteAliases
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateTopLocations(array $rows, array $siteAliases = [], int $limit = 10, ?string $locationFilter = null): array
    {
        $totals = [];
        $pvSets = [];

        foreach ($rows as $row) {
            $rawLocal = trim((string) ($row['local'] ?? ''));
            $isFornecimento = $rawLocal === '' || strcasecmp($rawLocal, 'Fornecimento') === 0;
            $site = $isFornecimento
                ? self::extractSiteFromDescription((string) ($row['descricao'] ?? ''), $siteAliases)
                : $rawLocal;

            if ($site === null || $site === '') {
                continue;
            }
            if ($locationFilter !== null && $locationFilter !== '' && strcasecmp($site, $locationFilter) !== 0) {
                continue;
            }

            $totals[$site] = ($totals[$site] ?? 0.0) + (float) ($row['valor_total'] ?? 0);
            $pvId = (int) ($row['pv_id'] ?? 0);
            if ($pvId > 0) {
                $pvSets[$site][$pvId] = true;
            }
        }

        arsort($totals);
        $result = [];
        foreach (array_slice($totals, 0, $limit, true) as $site => $value) {
            $result[] = [
                'local' => $site,
                'totalValue' => round($value, 2),
                'pvCount' => isset($pvSets[$site]) ? count($pvSets[$site]) : 0,
            ];
        }
        return $result;
    }

    /**
     * Aggregate top equipment, extracting machine and site from item description for N/A or Fornecimento PVs
     * and ignoring items where machine or site cannot be resolved.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $siteAliases
     * @return array<int, array<string, mixed>>
     */
    public static function aggregateTopEquipment(array $rows, array $siteAliases = [], int $limit = 10, ?string $locationFilter = null): array
    {
        $grouped = [];

        foreach ($rows as $row) {
            $rawLocal = trim((string) ($row['pv_local'] ?? $row['equipamento_local'] ?? ''));
            $isFornecimento = $rawLocal === '' || strcasecmp($rawLocal, 'Fornecimento') === 0;
            $site = $isFornecimento
                ? self::extractSiteFromDescription((string) ($row['descricao'] ?? ''), $siteAliases)
                : $rawLocal;

            if ($site === null || $site === '') {
                continue;
            }
            if ($locationFilter !== null && $locationFilter !== '' && strcasecmp($site, $locationFilter) !== 0) {
                continue;
            }

            $rawEquip = trim((string) ($row['equipamento'] ?? ''));
            $isNaEquip = $rawEquip === '' || strcasecmp($rawEquip, 'N/A') === 0;
            $equip = $isNaEquip
                ? self::extractEquipmentFromDescription((string) ($row['descricao'] ?? ''))
                : $rawEquip;

            if ($equip === null || $equip === '') {
                continue;
            }

            $key = $equip . '|' . $site;
            if (!isset($grouped[$key])) {
                $grouped[$key] = [
                    'equipamento' => $equip,
                    'local' => $site,
                    'totalValue' => 0.0,
                ];
            }
            $grouped[$key]['totalValue'] += (float) ($row['valor_total'] ?? 0);
        }

        usort($grouped, static fn (array $a, array $b): int => $b['totalValue'] <=> $a['totalValue']);
        $sliced = array_slice($grouped, 0, $limit);
        foreach ($sliced as &$entry) {
            $entry['totalValue'] = round($entry['totalValue'], 2);
        }
        unset($entry);
        return $sliced;
    }

    /**
     * @param array<int, array<string, mixed>> $siteAliases
     * @return array<string, string>
     */
    private static function buildSiteAliasMap(array $siteAliases): array
    {
        $map = [];
        foreach ($siteAliases as $row) {
            $canonical = trim((string) ($row['local'] ?? ''));
            if ($canonical === '' || strcasecmp($canonical, 'Fornecimento') === 0) {
                continue;
            }

            $candidates = [$canonical];
            $localScm = trim((string) ($row['local_scm'] ?? ''));
            if ($localScm !== '') {
                $candidates[] = $localScm;
            }
            if (str_contains($canonical, ' - ')) {
                foreach (explode(' - ', $canonical) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $candidates[] = $part;
                    }
                }
            }

            foreach ($candidates as $cand) {
                $norm = self::normalizeSearchText($cand);
                if ($norm !== '') {
                    $map[$norm] = $canonical;
                    $compact = str_replace([' ', '-'], '', $norm);
                    if (strlen($compact) >= 5) {
                        $map[$compact] = $canonical;
                    }
                }
            }
        }

        uksort($map, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        return $map;
    }

    private static function normalizeSearchText(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($text === '') {
            return '';
        }
        $ascii = strtr($text, [
            'Á' => 'A', 'À' => 'A', 'Ã' => 'A', 'Â' => 'A',
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
            'É' => 'E', 'Ê' => 'E', 'é' => 'e', 'ê' => 'e',
            'Í' => 'I', 'í' => 'i',
            'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'Ú' => 'U', 'Ü' => 'U', 'ú' => 'u', 'ü' => 'u',
            'Ç' => 'C', 'ç' => 'c',
        ]);
        return mb_strtoupper($ascii, 'UTF-8');
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function loadScmItemsMap(array $items): array
    {
        $codes = [];
        foreach ($items as $item) {
            $scm = trim((string) ($item['scm'] ?? ''));
            if ($scm !== '') {
                $codes[] = $scm;
            }
        }
        $codes = array_values(array_unique($codes));
        if ($codes === []) {
            return [];
        }
        return $this->repository->getScmItemsByCodes($codes);
    }

    /**
     * @param array<int, array<string, mixed>> $locationItems
     * @param array<string, array<int, array<string, mixed>>> $scmItemsByCode
     * @return array<int, array<string, mixed>>
     */
    private static function filterApprovedItems(array $items, array $scmItemsByCode): array
    {
        if (empty($scmItemsByCode)) {
            return $items;
        }
        $approvedLower = mb_strtolower(self::APPROVED_STATUS, 'UTF-8');
        $filtered = [];
        foreach ($items as $item) {
            $scm = trim((string) ($item['scm'] ?? ''));
            if ($scm !== '' && !empty($scmItemsByCode[$scm])) {
                $resolved = ScmService::resolvePvItemStatusFromScmItems($item, $scmItemsByCode[$scm]);
                if ($resolved !== null && mb_strtolower(trim($resolved), 'UTF-8') !== $approvedLower) {
                    continue;
                }
            }
            $filtered[] = $item;
        }
        return $filtered;
    }

    /**
     * Reconcile statusMap and financialByMonth when pv_item rows linked to mixed SCMs still hold stale DB status.
     *
     * @param array<int, array<string, mixed>> $mixedScmItems
     * @param array<string, array<int, array<string, mixed>>> $scmItemsByCode
     * @param array<string, array{count: int, value: float}> $statusMap
     * @param array<int, array<string, mixed>> $financialByMonth
     */
    private static function reconcileMixedScmStats(
        array $mixedScmItems,
        array $scmItemsByCode,
        array &$statusMap,
        array &$financialByMonth,
        array &$topMaterials = [],
        array &$topServices = []
    ): void {
        if (empty($mixedScmItems) || empty($scmItemsByCode)) {
            return;
        }

        $approvedLower = mb_strtolower(self::APPROVED_STATUS, 'UTF-8');
        $oldPvStatuses = [];
        $newPvStatuses = [];
        $materialOrigLower = array_map('strtolower', self::MATERIAL_LPU_ORIGINS);
        $serviceOrigLower = array_map('strtolower', self::SERVICE_LPU_ORIGINS);

        foreach ($mixedScmItems as $item) {
            $pvId = (int) ($item['pv_id'] ?? 0);
            $oldStatus = mb_strtolower(trim((string) ($item['status'] ?? '')), 'UTF-8');
            $scm = trim((string) ($item['scm'] ?? ''));

            $resolved = ($scm !== '' && !empty($scmItemsByCode[$scm]))
                ? ScmService::resolvePvItemStatusFromScmItems($item, $scmItemsByCode[$scm])
                : null;
            $newStatus = $resolved !== null ? mb_strtolower(trim($resolved), 'UTF-8') : $oldStatus;

            if ($pvId > 0) {
                if ($oldStatus !== '') {
                    $oldPvStatuses[$pvId][$oldStatus] = true;
                }
                if ($newStatus !== '') {
                    $newPvStatuses[$pvId][$newStatus] = true;
                }
            }

            if ($newStatus === $oldStatus || $oldStatus === '') {
                continue;
            }

            $val = (float) ($item['valor_total'] ?? 0);
            if (!isset($statusMap[$oldStatus])) {
                $statusMap[$oldStatus] = ['count' => 0, 'value' => 0.0];
            }
            if (!isset($statusMap[$newStatus])) {
                $statusMap[$newStatus] = ['count' => 0, 'value' => 0.0];
            }
            $statusMap[$oldStatus]['value'] = max(0.0, $statusMap[$oldStatus]['value'] - $val);
            $statusMap[$newStatus]['value'] += $val;

            if ($oldStatus === $approvedLower && $newStatus !== $approvedLower) {
                self::deductFromFinancialByMonth($financialByMonth, $item, $val);
                $qty = (float) ($item['quantidade'] ?? 0);
                $origin = strtolower(trim((string) ($item['lpu_origem'] ?? '')));
                $label = trim((string) ($item['descricao_lpu'] ?? ''));
                if ($label === '') {
                    $label = trim((string) ($item['descricao'] ?? ''));
                }
                if ($label !== '') {
                    if (in_array($origin, $materialOrigLower, true)) {
                        self::deductFromTopItems($topMaterials, $label, $qty, $val, 'quantidade');
                    } elseif (in_array($origin, $serviceOrigLower, true)) {
                        self::deductFromTopItems($topServices, $label, $qty, $val, 'valorTotal');
                    }
                }
            }
        }

        foreach ($oldPvStatuses as $pvId => $oldSet) {
            $newSet = $newPvStatuses[$pvId] ?? [];
            foreach ($oldSet as $st => $_) {
                if (!isset($newSet[$st]) && isset($statusMap[$st])) {
                    $statusMap[$st]['count'] = max(0, $statusMap[$st]['count'] - 1);
                }
            }
            foreach ($newSet as $st => $_) {
                if (!isset($oldSet[$st])) {
                    if (!isset($statusMap[$st])) {
                        $statusMap[$st] = ['count' => 0, 'value' => 0.0];
                    }
                    $statusMap[$st]['count']++;
                }
            }
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private static function deductFromTopItems(array &$items, string $label, float $qty, float $val, string $primaryKey): void
    {
        if (empty($items)) {
            return;
        }
        $target = mb_strtolower($label, 'UTF-8');
        $updated = [];
        foreach ($items as $entry) {
            $entryLabel = trim((string) ($entry['descricao_lpu'] ?? ''));
            if ($entryLabel === '') {
                $entryLabel = trim((string) ($entry['descricao'] ?? ''));
            }
            if (mb_strtolower($entryLabel, 'UTF-8') === $target) {
                $newQty = max(0.0, (float) ($entry['quantidade'] ?? 0) - $qty);
                $newVal = max(0.0, (float) ($entry['valorTotal'] ?? 0) - $val);
                if ($newQty <= 0.0 && $newVal <= 0.0) {
                    continue;
                }
                $entry['quantidade'] = round($newQty, 2);
                $entry['valorTotal'] = round($newVal, 2);
            }
            $updated[] = $entry;
        }

        $secondaryKey = $primaryKey === 'quantidade' ? 'valorTotal' : 'quantidade';
        usort($updated, static function (array $a, array $b) use ($primaryKey, $secondaryKey): int {
            $cmp = (float) ($b[$primaryKey] ?? 0) <=> (float) ($a[$primaryKey] ?? 0);
            return $cmp !== 0 ? $cmp : ((float) ($b[$secondaryKey] ?? 0) <=> (float) ($a[$secondaryKey] ?? 0));
        });
        $items = $updated;
    }

    /**
     * @param array<int, array<string, mixed>> $financialByMonth
     * @param array<string, mixed> $item
     */
    private static function deductFromFinancialByMonth(array &$financialByMonth, array $item, float $val): void
    {
        $dataStr = (string) ($item['data'] ?? '');
        $emitidoMes = strlen($dataStr) >= 7 ? substr($dataStr, 0, 7) : '';
        $cobradoMes = trim((string) ($item['ciclo'] ?? ''));

        foreach ($financialByMonth as &$row) {
            $mes = (string) ($row['mes'] ?? '');
            if ($emitidoMes !== '' && $mes === $emitidoMes && isset($row['emitido'])) {
                $row['emitido'] = max(0.0, (float) $row['emitido'] - $val);
            }
            if ($cobradoMes !== '' && $mes === $cobradoMes && isset($row['cobrado'])) {
                $row['cobrado'] = max(0.0, (float) $row['cobrado'] - $val);
            }
        }
        unset($row);
    }
}
