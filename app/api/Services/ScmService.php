<?php

namespace App\Api\Services;

use App\Api\Repositories\ScmRepository;
use App\Api\Repositories\PvRepository;

class ScmService
{
    public const DEFAULT_EXCLUDED_STATUSES = ['SCM em aberto'];

    private const STATUS_MAP = [
        'GERADO'     => 'SCM aprovado',
        'NEGADO'     => 'SCM negado',
        'CONFERIDO'  => 'SCM verificado',
        'VERIFICADO' => 'SCM verificado',
        'VALIDADO'   => 'SCM validado',
        'EXECUTADO'  => 'SCM enviado',
        'ABERTO'     => 'SCM em aberto',
        'EM ABERTO'  => 'SCM em aberto',
    ];

    private ScmRepository $repository;
    private PreventiveCycleService $preventiveCycleService;
    private ?PvRepository $pvRepository = null;

    private const PV_SYNC_STATUSES = ['SCM aprovado', 'SCM negado', 'SCM enviado'];

    public function __construct(
        ?ScmRepository $repository = null,
        ?PreventiveCycleService $preventiveCycleService = null,
        ?PvRepository $pvRepository = null
    ) {
        $this->repository = $repository ?? new ScmRepository();
        $this->preventiveCycleService = $preventiveCycleService ?? new PreventiveCycleService();
        $this->pvRepository = $pvRepository;
    }

    private function getPvRepository(): PvRepository
    {
        if ($this->pvRepository === null) {
            $this->pvRepository = new PvRepository();
        }
        return $this->pvRepository;
    }

    public function listAll(int $limit, int $offset, string $search = '', ?string $dateFrom = null, ?string $dateTo = null, array $segments = [], ?string $status = null, array $sites = [], ?string $ciclo = null): array
    {
        $excludeStatuses = ($status === null || $status === '') ? self::DEFAULT_EXCLUDED_STATUSES : [];
        $items = $this->repository->listAll($limit, $offset, $search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses);
        return [
            'items'       => $items,
            'total'       => $this->repository->count($search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses),
            'total_valor' => $this->repository->getTotalValue($search, $dateFrom, $dateTo, $segments, $status, $sites, $ciclo, $excludeStatuses),
        ];
    }

    public function segments(): array
    {
        return $this->repository->segments();
    }

    public function sites(): array
    {
        return $this->repository->sites();
    }

    public function cycles(): array
    {
        return $this->repository->cycles();
    }

    public function getById(int $id): ?array
    {
        return $this->repository->getById($id);
    }

    public function importBatch(array $rows): array
    {
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        $grouped = $this->groupByScm($rows);
        $affectedCycles = [];
        $pvCyclesUpdated = 0;

        foreach ($grouped as $scmCode => $group) {
            try {
                $first = $group['first'];
                $items = $group['items'];

                $itemRows = [];
                $itemStatuses = [];
                foreach ($items as $row) {
                    $rowStatusUpper = mb_strtoupper(trim($row['STATUS'] ?? ''));
                    if (str_contains($rowStatusUpper, 'ABERTO')) {
                        $rowMappedStatus = 'SCM em aberto';
                    } else {
                        $rowMappedStatus = self::STATUS_MAP[$rowStatusUpper] ?? ($row['STATUS'] ?? '');
                    }
                    if ($rowMappedStatus !== '') {
                        $itemStatuses[] = $rowMappedStatus;
                    }
                    $itemRows[] = [
                        'servico'           => trim($row['SERVIÇO'] ?? ''),
                        'unidade'           => trim($row['UNIDADE'] ?? ''),
                        'valor'             => $this->parseValue($row['VALOR'] ?? 0),
                        'qtde_execucao'     => $this->parseValue($row['QTDE_EXECUÇÃO'] ?? 0),
                        'subtotal_execucao' => $this->parseValue($row['SUBTOTAL_EXECUÇÃO'] ?? 0),
                        'status'            => $rowMappedStatus,
                    ];
                }

                $firstStatusUpper = mb_strtoupper(trim($first['STATUS'] ?? ''));
                $defaultStatus = str_contains($firstStatusUpper, 'ABERTO')
                    ? 'SCM em aberto'
                    : (self::STATUS_MAP[$firstStatusUpper] ?? ($first['STATUS'] ?? ''));
                $mappedStatus = $this->resolveParentStatus($itemStatuses, $defaultStatus);

                $site = trim($first['SITE'] ?? '');
                $equipamentoId = $this->resolveEquipmentId($site);

                $parentData = [
                    'scm'              => trim($scmCode),
                    'data'             => $this->parseDate($first['DATA'] ?? null),
                    'atividade'        => trim($first['ATIVIDADE'] ?? ''),
                    'site'             => $site,
                    'cidade'           => trim($first['CIDADE'] ?? ''),
                    'abertura'         => trim($first['ABERTURA'] ?? ''),
                    'data_execucao'    => $this->parseDate($first['DATA_EXECUÇÃO'] ?? null),
                    'data_validacao'   => $this->parseDate($first['DATA_VALIDAÇÃO'] ?? null),
                    'medicao'          => trim($first['MEDIÇÃO'] ?? ''),
                    'origem'           => trim($first['ORIGEM'] ?? ''),
                    'segmento'         => trim($first['SEGMENTO'] ?? ''),
                    'obs'              => trim($first['OBS'] ?? ''),
                    'equipamento_id'   => $equipamentoId,
                ];

                if (empty($parentData['scm'])) {
                    $skipped += count($items);
                    continue;
                }

                $existing = $this->repository->findByScmCode($parentData['scm']);
                $this->repository->upsert($parentData);

                $scmRecord = $this->repository->findByScmCode($parentData['scm']);
                $scmId = $scmRecord['id'];

                $this->repository->upsertItems($scmId, $itemRows);

                $effectiveDates = [
                    'data_validacao' => $scmRecord['data_validacao'] ?? $parentData['data_validacao'],
                    'data_execucao'  => $scmRecord['data_execucao'] ?? $parentData['data_execucao'],
                    'data'           => $scmRecord['data'] ?? $parentData['data'],
                ];
                $cycle = $this->determineCycle($effectiveDates);
                if ($cycle !== null) {
                    $pvCyclesUpdated += $this->repository->updatePvCycleByScm($parentData['scm'], $cycle);
                }

                $distinctItemStatuses = array_values(array_unique(array_filter(
                    $itemStatuses,
                    static fn (string $s): bool => $s !== ''
                )));
                $hasMixedStatuses = count($distinctItemStatuses) > 1;
                $hasSyncStatus = $hasMixedStatuses
                    ? !empty(array_intersect($distinctItemStatuses, self::PV_SYNC_STATUSES))
                    : in_array($mappedStatus, self::PV_SYNC_STATUSES, true);

                if ($hasSyncStatus) {
                    $affectedPvIds = $this->repository->findPvIdsByScmCode($parentData['scm']);
                    if ($hasMixedStatuses) {
                        $linkedPvItems = $this->repository->findPvItemsByScmCode($parentData['scm']);
                        foreach ($linkedPvItems as $pvItem) {
                            $resolved = self::resolvePvItemStatusFromScmItems($pvItem, $itemRows);
                            if ($resolved !== null && $resolved !== ($pvItem['status'] ?? '')) {
                                $this->repository->updatePvItemStatusById((int) $pvItem['id'], $resolved);
                            }
                        }
                    } else {
                        $this->repository->updatePvItemStatusByScm($parentData['scm'], $mappedStatus);
                    }

                    if (in_array('SCM aprovado', $distinctItemStatuses, true) || $mappedStatus === 'SCM aprovado') {
                        $pvRepo = $this->getPvRepository();
                        foreach ($affectedPvIds as $pvId) {
                            $worst = $pvRepo->getWorstStatus((int) $pvId);
                            if ($worst !== null && mb_strtolower(trim($worst), 'UTF-8') === 'scm aprovado') {
                                $pvRepo->syncTicketsStatusByPvId((int) $pvId, 'Concluído');
                            }
                        }
                    }
                }

                $isPreventiva = str_contains(mb_strtoupper($parentData['segmento']), 'PREVENTIVA')
                    || str_contains(mb_strtoupper($parentData['origem']), 'PREVENTIVA')
                    || str_contains(mb_strtoupper($parentData['atividade']), 'PREVENTIVA')
                    || str_contains(mb_strtoupper($parentData['atividade']), 'CHILLER');

                if ($isPreventiva && $cycle !== null) {
                    $affectedCycles[$cycle] = true;
                }

                if ($existing) {
                    $updated++;
                } else {
                    $imported++;
                }
            } catch (\Throwable $e) {
                $errors[] = "SCM {$scmCode}: " . $e->getMessage();
            }
        }

        $autoLinkedTotal = 0;
        foreach (array_keys($affectedCycles) as $cycle) {
            try {
                $res = $this->preventiveCycleService->autoLinkScms($cycle);
                $autoLinkedTotal += $res['linked'] ?? 0;
            } catch (\Throwable $e) {
                // Non-blocking for SCM import
            }
        }

        return [
            'imported'          => $imported,
            'updated'           => $updated,
            'skipped'           => $skipped,
            'errors'            => $errors,
            'auto_linked'       => $autoLinkedTotal,
            'pv_cycles_updated' => $pvCyclesUpdated,
        ];
    }

    public static function extractCycleFromDates(array $data): ?string
    {
        $dateStr = $data['data_validacao'] ?? $data['data_execucao'] ?? $data['data'] ?? null;
        if (!empty($dateStr) && preg_match('/^(\d{4}-\d{2})/', $dateStr, $m)) {
            return $m[1];
        }
        return null;
    }

    public function determineCycle(array $data): ?string
    {
        return self::extractCycleFromDates($data);
    }

    public function resolveParentStatus(array $itemStatuses, string $defaultStatus): string
    {
        if (empty($itemStatuses)) {
            return $defaultStatus;
        }
        $priorityOrder = ['SCM aprovado', 'SCM validado', 'SCM verificado', 'SCM enviado', 'SCM em aberto', 'SCM negado'];
        foreach ($priorityOrder as $pStatus) {
            if (in_array($pStatus, $itemStatuses, true)) {
                return $pStatus;
            }
        }
        return $itemStatuses[0] ?? $defaultStatus;
    }

    /**
     * Resolve the effective PV status for a single pv_item from its linked scm_items rows.
     *
     * @param array<string, mixed> $pvItem
     * @param array<int, array<string, mixed>> $scmItems
     */
    public static function resolvePvItemStatusFromScmItems(array $pvItem, array $scmItems): ?string
    {
        if (empty($scmItems)) {
            return null;
        }
        if (mb_strtolower(trim((string) ($pvItem['status'] ?? '')), 'UTF-8') === 'cancelado') {
            return null;
        }

        $validStatuses = [];
        foreach ($scmItems as $row) {
            $st = trim((string) ($row['status'] ?? ''));
            if ($st !== '') {
                $validStatuses[] = $st;
            }
        }
        $uniqueStatuses = array_values(array_unique($validStatuses));
        if ($uniqueStatuses === []) {
            return null;
        }

        if (count($uniqueStatuses) === 1) {
            return in_array($uniqueStatuses[0], self::PV_SYNC_STATUSES, true) ? $uniqueStatuses[0] : null;
        }

        $matched = self::matchScmItemByNumber($pvItem, $scmItems)
            ?? self::matchScmItemByDescriptionOrTotal($pvItem, $scmItems);

        if ($matched === null) {
            return null;
        }

        $status = trim((string) ($matched['status'] ?? ''));
        return in_array($status, self::PV_SYNC_STATUSES, true) ? $status : null;
    }

    /**
     * Resolve strict 1:1 monetary/quantity updates from approved scm_items rows onto pv_item rows.
     *
     * @param array<int, array<string, mixed>> $pvItems
     * @param array<int, array<string, mixed>> $scmItems
     * @return array<int, array<string, mixed>>
     */
    public static function resolvePvItemValueUpdates(array $pvItems, array $scmItems): array
    {
        $activePvItems = array_values(array_filter(
            $pvItems,
            static fn (array $item): bool => mb_strtolower(trim((string) ($item['status'] ?? '')), 'UTF-8') !== 'cancelado'
        ));
        $indexedScmItems = array_values($scmItems);
        $pvCount = count($activePvItems);
        $scmCount = count($indexedScmItems);

        if ($pvCount === 0 || $scmCount === 0 || $pvCount !== $scmCount) {
            return [];
        }

        $pairs = [];
        if ($pvCount === 1) {
            $pairs[] = [$activePvItems[0], $indexedScmItems[0]];
        } else {
            $buckets = [];
            foreach ($activePvItems as $pvItem) {
                $matched = self::matchScmItemByNumber($pvItem, $indexedScmItems)
                    ?? self::matchScmItemByDescriptionOrTotal($pvItem, $indexedScmItems);
                if ($matched === null) {
                    continue;
                }
                $matchedIdx = array_search($matched, $indexedScmItems, true);
                if ($matchedIdx === false) {
                    continue;
                }
                $buckets[$matchedIdx][] = $pvItem;
            }
            foreach ($buckets as $scmIdx => $matchedPvItems) {
                if (count($matchedPvItems) === 1) {
                    $pairs[] = [$matchedPvItems[0], $indexedScmItems[$scmIdx]];
                }
            }
        }

        $updates = [];
        foreach ($pairs as [$pvItem, $scmItem]) {
            if (mb_strtolower(trim((string) ($scmItem['status'] ?? '')), 'UTF-8') !== 'scm aprovado') {
                continue;
            }

            $oldQty = (float) ($pvItem['quantidade'] ?? 0);
            $scmQty = (float) ($scmItem['qtde_execucao'] ?? 0);
            $newQty = $scmQty > 0 ? round($scmQty, 2) : round($oldQty, 2);
            $newTotal = round((float) ($scmItem['subtotal_execucao'] ?? 0), 2);
            $oldTotal = round((float) ($pvItem['valor_total'] ?? 0), 2);

            if (abs($newTotal - $oldTotal) < 0.005) {
                continue;
            }

            $oldValor = round((float) ($pvItem['valor'] ?? 0), 2);

            $fatura = mb_strtolower(trim((string) ($pvItem['fatura'] ?? 'lpu')), 'UTF-8');
            if ($fatura === 'flpu') {
                $bdi = (float) ($pvItem['bdi'] ?? 0);
                $denom = (1.0 + ($bdi / 100.0)) * ($newQty > 0 ? $newQty : 1.0);
                $newValorFlpu = $denom > 0 ? round($newTotal / $denom, 2) : $newTotal;
                $newValor = $oldValor;
            } else {
                $scmUnit = (float) ($scmItem['valor'] ?? 0);
                $unitMatchesTotal = $scmUnit > 0 && $newQty > 0 && abs(($scmUnit * $newQty) - $newTotal) <= 0.05;
                $newValor = $unitMatchesTotal
                    ? round($scmUnit, 2)
                    : ($newQty > 0 ? round($newTotal / $newQty, 2) : $oldValor);
                $newValorFlpu = null;
            }

            $updates[] = [
                'id' => (int) $pvItem['id'],
                'numero_pv' => (string) ($pvItem['numero_pv'] ?? ''),
                'quantidade' => $newQty,
                'valor' => $newValor,
                'valor_flpu' => $newValorFlpu,
                'valor_total' => $newTotal,
                'old_quantidade' => $oldQty,
                'old_valor_total' => $oldTotal,
                'new_valor_total' => $newTotal,
            ];
        }

        return $updates;
    }

    /**
     * Reconcile existing pv_item values once across all linked approved SCM records.
     *
     * @return array{scms_checked: int, items_matched: int, items_updated: int, changes: array<int, array<string, mixed>>}
     */
    public function reconcileAllLinkedPvValues(bool $dryRun = false): array
    {
        $scmCodes = $this->repository->findLinkedScmCodesWithApprovedItems();
        $itemsMatched = 0;
        $itemsUpdated = 0;
        $changes = [];

        foreach ($scmCodes as $scmCode) {
            $scm = $this->repository->findByScmCode($scmCode);
            if ($scm === null) {
                continue;
            }
            $scmItems = $this->repository->getItems((int) $scm['id']);
            $pvItems = $this->repository->findPvItemsByScmCode($scmCode);

            $updates = self::resolvePvItemValueUpdates($pvItems, $scmItems);
            foreach ($updates as $u) {
                $itemsMatched++;
                $u['scm'] = $scmCode;
                $changes[] = $u;
                if (!$dryRun && $this->repository->updatePvItemValuesById(
                    $u['id'],
                    $u['quantidade'],
                    $u['valor'],
                    $u['valor_flpu'],
                    $u['valor_total']
                )) {
                    $itemsUpdated++;
                }
            }
        }

        return [
            'scms_checked' => count($scmCodes),
            'items_matched' => $itemsMatched,
            'items_updated' => $itemsUpdated,
            'changes' => $changes,
        ];
    }

    private static function matchScmItemByNumber(array $pvItem, array $scmItems): ?array
    {
        $itemNum = (int) ($pvItem['numero_item'] ?? 0);
        if ($itemNum <= 0) {
            return null;
        }

        $expectedPrefix = '';
        $descLpu = (string) ($pvItem['descricao_lpu'] ?? '');
        if (preg_match('/^\s*([MS])-(\d+)/i', $descLpu, $dm)) {
            $expectedPrefix = strtoupper($dm[1]);
        } elseif (($pvItem['lpu_origem'] ?? '') === 'lpu_civil') {
            $expectedPrefix = 'MS';
        }

        $exactPrefixMatches = [];
        $numberMatches = [];
        foreach ($scmItems as $row) {
            $servico = (string) ($row['servico'] ?? '');
            if (!preg_match('/^\s*(?:([MS])-)?(\d+)\s*-/i', $servico, $m)) {
                continue;
            }
            if ((int) $m[2] !== $itemNum) {
                continue;
            }
            $rowPrefix = strtoupper($m[1] ?? '');
            $numberMatches[] = $row;
            if ($expectedPrefix === 'MS' && ($rowPrefix === 'M' || $rowPrefix === 'S')) {
                $exactPrefixMatches[] = $row;
            } elseif ($expectedPrefix === $rowPrefix) {
                $exactPrefixMatches[] = $row;
            }
        }

        $candidates = !empty($exactPrefixMatches) ? $exactPrefixMatches : $numberMatches;
        return self::pickBestScmCandidate($candidates, (float) ($pvItem['valor_total'] ?? 0));
    }

    private static function matchScmItemByDescriptionOrTotal(array $pvItem, array $scmItems): ?array
    {
        $pvDesc = self::normalizeMatchText((string) ($pvItem['descricao'] ?? ''));
        $pvDescLpu = self::normalizeMatchText((string) ($pvItem['descricao_lpu'] ?? ''));
        $pvTotal = (float) ($pvItem['valor_total'] ?? 0);

        $bestScore = 0;
        $bestCandidates = [];
        foreach ($scmItems as $row) {
            $servicoClean = self::normalizeMatchText(
                (string) preg_replace('/^\s*SPOT\s*-\s*ITEM\s*SPOT\s*/i', '', (string) ($row['servico'] ?? ''))
            );
            $score = 0;
            if ($servicoClean !== '' && (
                ($pvDesc !== '' && (str_contains($servicoClean, $pvDesc) || str_contains($pvDesc, $servicoClean))) ||
                ($pvDescLpu !== '' && (str_contains($servicoClean, $pvDescLpu) || str_contains($pvDescLpu, $servicoClean)))
            )) {
                $score += 2;
            }
            if ($pvTotal > 0 && abs((float) ($row['subtotal_execucao'] ?? 0) - $pvTotal) < 0.05) {
                $score += 1;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCandidates = [$row];
            } elseif ($score > 0 && $score === $bestScore) {
                $bestCandidates[] = $row;
            }
        }

        return $bestScore > 0 ? self::pickBestScmCandidate($bestCandidates, $pvTotal) : null;
    }

    private static function pickBestScmCandidate(array $candidates, float $targetTotal): ?array
    {
        if (empty($candidates)) {
            return null;
        }
        $statuses = array_values(array_unique(array_filter(
            array_map(static fn ($c) => trim((string) ($c['status'] ?? '')), $candidates),
            static fn ($s) => $s !== ''
        )));
        if (count($statuses) <= 1) {
            return $candidates[0];
        }

        usort($candidates, static function (array $a, array $b) use ($targetTotal): int {
            $diffA = abs((float) ($a['subtotal_execucao'] ?? 0) - $targetTotal);
            $diffB = abs((float) ($b['subtotal_execucao'] ?? 0) - $targetTotal);
            return $diffA <=> $diffB;
        });
        return $candidates[0];
    }

    private static function normalizeMatchText(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        return (string) preg_replace('/\s+/', ' ', $text);
    }

    private function groupByScm(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $scmCode = trim($row['SCM'] ?? '');
            if (empty($scmCode)) continue;

            if (!isset($grouped[$scmCode])) {
                $grouped[$scmCode] = [
                    'first' => $row,
                    'items' => [],
                ];
            }
            $grouped[$scmCode]['items'][] = $row;
        }
        return $grouped;
    }

    public function resolveEquipmentId(string $site): ?int
    {
        $eq = $this->repository->findEquipmentByLocalScm($site);
        if ($eq !== null) {
            return (int) $eq['id'];
        }
        $eq = $this->repository->findEquipmentByEnderecoLike($site);
        if ($eq !== null) {
            return (int) $eq['id'];
        }
        return null;
    }

    public function delete(int $id): bool
    {
        return $this->repository->delete($id);
    }

    private const DATE_FORMATS = [
        'd/m/Y H:i:s',
        'd/m/Y H:i',
        'd/m/Y',
        'Y-m-d H:i:s',
        'Y-m-d H:i',
        'Y-m-d',
        'Y-m-d\TH:i:s',
    ];

    private function parseDate(?string $dateStr): ?string
    {
        if (empty($dateStr)) return null;
        $dateStr = trim($dateStr);
        foreach (self::DATE_FORMATS as $format) {
            $parsed = \DateTime::createFromFormat($format, $dateStr);
            if ($parsed !== false) {
                return $parsed->format('Y-m-d');
            }
        }
        return null;
    }

    private function parseValue($value): float
    {
        if (is_numeric($value)) return (float) $value;
        $cleaned = preg_replace('/[R$\s]/', '', trim($value));
        $cleaned = str_replace(['.', ','], ['', '.'], $cleaned);
        return is_numeric($cleaned) ? (float) $cleaned : 0.0;
    }
}
