<?php

namespace App\Api\Services;

use App\Api\Repositories\PvRepository;
use App\Api\Entities\Pv;
use App\Api\Entities\PvItem;

class PvService
{
    private const YEAR_START_OFFSETS = [
        '26' => 145, // 2026: skip 001-144 (pre-existing PVs before system deployment)
    ];

    private const UNIT_MIN_ONE = [
        'CONJUNTO', 'CV', 'DIARIA', 'HH', 'HORA', 'KIT', 'LOCAÇÃO MENSAL',
        'MENSAL', 'PAR', 'PÇ', 'PEÇA', 'PONTO', 'PROJETO', 'SACO', 'SERV.',
        'TR', 'UN.', 'UNIDADE', 'UNIT.',
    ];

    public const LPU_TABLES = [
        'civil_lpu', 'material_clima_lpu', 'material_chiller_lpu',
        'servico_clima_lpu', 'servico_chiller_lpu',
    ];

    public const LPU_ORIGIN_MAP = [
        'lpu_material_clima'   => 'material_clima_lpu',
        'lpu_material_chiller' => 'material_chiller_lpu',
        'lpu_civil'            => 'civil_lpu',
        'lpu_servico_clima'    => 'servico_clima_lpu',
        'lpu_servico_chiller'  => 'servico_chiller_lpu',
    ];

    private const STATUS_PRIORITY = [
        'SCM negado' => 1,
        'Aguardando envio' => 2,
        'Aprovado serv.' => 3,
        'E-mail de lib. aquisição/serviço' => 4,
        'Aprovado aquisição/serviço' => 5,
        'E-mail de aprov. serv. realizado' => 6,
        'SCM enviado' => 7,
        'SCM aprovado' => 8,
        'Cancelado' => 9,
    ];

    private const DEFAULT_ITEM_STATUS = 'Aguardando envio';

    private PvRepository $repository;
    private TicketService $ticketService;

    public function __construct(?PvRepository $repository = null, ?TicketService $ticketService = null)
    {
        $this->repository = $repository ?? new PvRepository();
        $this->ticketService = $ticketService ?? new TicketService();
    }

    public function listAll(int $limit = 20, int $offset = 0, string $search = '', ?string $status = null, ?string $cycle = null, string $sortBy = 'pv.id', string $sortDir = 'DESC'): array
    {
        $statusPrioritySql = $this->buildStatusPrioritySql();
        $items = $this->repository->listAll($limit, $offset, $search, $status, $cycle, $sortBy, $sortDir, $statusPrioritySql);
        $formattedItems = array_map(fn (Pv $p) => $this->formatListRow($p), $items);
        $totalValor = $this->repository->getTotalValue($search, $status, $cycle);

        $candidates = $this->repository->getMixedScmCandidateItems($search, $status, $cycle);
        if (!empty($candidates)) {
            $resolvedCandidates = $this->applyScmItemStatuses($candidates);
            $resolvedDeniedByPv = [];
            foreach ($resolvedCandidates as $candidate) {
                $stLower = mb_strtolower(trim((string) ($candidate['status'] ?? '')), 'UTF-8');
                if ($stLower === 'scm negado' || $stLower === 'cancelado') {
                    $totalValor -= (float) ($candidate['valor_total'] ?? 0);
                    if ($stLower === 'scm negado') {
                        $pid = (int) ($candidate['pv_id'] ?? 0);
                        $resolvedDeniedByPv[$pid] = ($resolvedDeniedByPv[$pid] ?? 0) + 1;
                    }
                }
            }
            $totalValor = max(0.0, $totalValor);
            foreach ($formattedItems as &$row) {
                $pid = (int) ($row['id'] ?? 0);
                if (!isset($resolvedDeniedByPv[$pid])) {
                    continue;
                }
                $totalDenied = (int) ($row['denied_count'] ?? 0) + $resolvedDeniedByPv[$pid];
                $totalItens = (int) ($row['itens_count'] ?? 0);
                $row['denied_count'] = $totalDenied;

                if ($totalItens > 0 && $totalDenied >= $totalItens) {
                    $row['active_status'] = null;
                } elseif (empty($row['active_status'])) {
                    $worstLower = mb_strtolower(trim((string) ($row['worst_status'] ?? '')), 'UTF-8');
                    $row['active_status'] = ($worstLower !== '' && $worstLower !== 'scm negado' && $worstLower !== 'cancelado')
                        ? $row['worst_status']
                        : null;
                }

                $row['worst_status'] = 'SCM negado';
            }
            unset($row);
        }

        return [
            'items' => $formattedItems,
            'total' => $this->repository->count($search, $status, $cycle),
            'total_valor' => $totalValor,
        ];
    }

    private function formatListRow(Pv $pv): array
    {
        return $pv->toArray();
    }

    public function getById(int $id): ?array
    {
        $pv = $this->repository->getById($id);
        if ($pv === null) {
            return null;
        }
        $arr = $pv->toArray();
        if (!empty($arr['itens'])) {
            $arr['itens'] = $this->applyScmItemStatuses($arr['itens']);
        }
        return $arr;
    }

    public function getByNumberPv(string $numberPv): ?array
    {
        $pv = $this->repository->getByNumberPv($numberPv);
        if ($pv === null) {
            return null;
        }
        $arr = $pv->toArray();
        if (!empty($arr['itens'])) {
            $arr['itens'] = $this->applyScmItemStatuses($arr['itens']);
        }
        return $arr;
    }

    public function getByIds(array $ids): array
    {
        $pvs = $this->repository->getByIds($ids);
        $grouped = [];
        $result = [];
        foreach ($pvs as $idx => $pv) {
            $arr = $pv->toArray();
            $result[$idx] = $arr;
            if (!empty($arr['itens'])) {
                $grouped[$idx] = $arr['itens'];
            }
        }
        $resolvedGrouped = $this->applyScmItemStatusesGrouped($grouped);
        foreach ($resolvedGrouped as $idx => $items) {
            $result[$idx]['itens'] = $items;
        }
        return $result;
    }

    public function getListByIds(array $ids): array
    {
        return $this->repository->getListByIds($ids);
    }

    public function recordEmailSubject(int $pvId, string $subjectKey): void
    {
        $this->repository->updateUltimoAssunto($pvId, $subjectKey);
    }

    public function recordEmailSubjectBatch(array $pvIds, string $subjectKey): void
    {
        $this->repository->updateUltimoAssuntoBatch($pvIds, $subjectKey);
    }

    public function generateNumberPv(): string
    {
        $prefix = date('y');
        $max = $this->repository->getMaxNumberPv($prefix);

        $sequence = 0;

        if ($max !== null) {
            $seqStr = substr($max, 2);
            if (is_numeric($seqStr)) {
                $sequence = (int) $seqStr;
            }
        }

        $next = $sequence + 1;

        $offset = self::YEAR_START_OFFSETS[$prefix] ?? 0;
        if ($offset > 0 && $next < $offset) {
            $next = $offset;
        }

        return $prefix . str_pad($next, 4, '0', STR_PAD_LEFT);
    }

    public function duplicate(int $id): int
    {
        $pv = $this->repository->getById($id);

        if ($pv === null) {
            throw new \RuntimeException("PV #{$id} n\u{00e3}o encontrada");
        }

        $data = $pv->toArray();

        unset($data['id'], $data['numero_pv'], $data['created_at'], $data['updated_at']);
        unset($data['valor_total'], $data['itens_count'], $data['worst_status']);
        unset($data['os'], $data['tickets'], $data['equipamento'], $data['capacidade']);
        unset($data['localidade'], $data['local_do_endereco'], $data['uf']);

        if (isset($data['itens'])) {
            foreach ($data['itens'] as &$item) {
                unset($item['id'], $item['pv_id']);
                $item['status'] = self::DEFAULT_ITEM_STATUS;
            }
            unset($item);
        }

        return $this->save($data);
    }

    public function lookupLpuItem(string $lpuOrigin, int $itemNumber): ?array
    {
        $table = self::LPU_ORIGIN_MAP[$lpuOrigin] ?? null;

        if ($table === null) {
            return null;
        }

        return $this->repository->lookupLpuItem($table, $itemNumber, self::LPU_TABLES);
    }

    public function searchLpuItems(string $lpuOrigin, string $query): array
    {
        $table = self::LPU_ORIGIN_MAP[$lpuOrigin] ?? null;

        if ($table === null) {
            return [];
        }

        return $this->repository->searchLpuItems($table, $query, 20, self::LPU_TABLES);
    }

    public function getItemsForExport(array $pvIds): array
    {
        $grouped = $this->repository->getItemsByPvIds($pvIds);
        return $this->applyScmItemStatusesGrouped($grouped);
    }

    private function applyScmItemStatuses(array $items): array
    {
        $resolved = $this->applyScmItemStatusesGrouped([0 => $items]);
        return $resolved[0] ?? $items;
    }

    private function applyScmItemStatusesGrouped(array $grouped): array
    {
        if (empty($grouped)) {
            return $grouped;
        }

        $scmCodes = [];
        foreach ($grouped as $items) {
            foreach ($items as $item) {
                if (mb_strtolower(trim((string) ($item['status'] ?? '')), 'UTF-8') === 'cancelado') {
                    continue;
                }
                $scm = trim((string) ($item['scm'] ?? ''));
                if ($scm !== '') {
                    $scmCodes[] = $scm;
                }
            }
        }
        $scmCodes = array_values(array_unique($scmCodes));
        if ($scmCodes === []) {
            return $grouped;
        }

        $scmItemsByCode = $this->repository->getScmItemsByCodes($scmCodes);
        if (empty($scmItemsByCode)) {
            return $grouped;
        }

        foreach ($grouped as &$items) {
            foreach ($items as &$item) {
                $scm = trim((string) ($item['scm'] ?? ''));
                if ($scm === '' || empty($scmItemsByCode[$scm])) {
                    continue;
                }
                $resolved = ScmService::resolvePvItemStatusFromScmItems($item, $scmItemsByCode[$scm]);
                if ($resolved !== null) {
                    $item['status'] = $resolved;
                }
            }
            unset($item);
        }
        unset($items);

        return $grouped;
    }

    public function calculateItemTotalValue(array $item): float
    {
        $quantity = (float) ($item['quantidade'] ?? 1);
        $fatura = $item['fatura'] ?? 'lpu';

        if ($fatura === 'flpu') {
            $flpuValue = (float) ($item['valor_flpu'] ?? 0);
            $bdi = (float) ($item['bdi'] ?? 0);
            return ($flpuValue * (1 + $bdi / 100)) * $quantity;
        }

        $value = (float) ($item['valor'] ?? 0);
        return $value * $quantity;
    }

    private function getFornecimentoId(): int
    {
        static $id = null;

        if ($id === null) {
            $id = $this->repository->getEquipmentIdByName('Fornecimento') ?? 0;
        }

        return $id;
    }

    private function resolveCycleFromLinkedScms(array $items): ?string
    {
        $scmCodes = [];
        foreach ($items as $item) {
            $code = trim((string) ($item['scm'] ?? ''));
            if ($code !== '') {
                $scmCodes[] = $code;
            }
        }
        $scmCodes = array_values(array_unique($scmCodes));
        if ($scmCodes === []) {
            return null;
        }

        $scmRows = $this->repository->findScmDatesByCodes($scmCodes);
        foreach ($scmRows as $row) {
            $cycle = ScmService::extractCycleFromDates($row);
            if ($cycle !== null) {
                return $cycle;
            }
        }

        return null;
    }

    public function save(array $data): int
    {
        $this->validateLpuItems($data['itens'] ?? []);

        $scmCycle = $this->resolveCycleFromLinkedScms($data['itens'] ?? []);
        if ($scmCycle !== null) {
            $data['ciclo'] = $scmCycle;
        }

        if (!isset($data['numero_pv']) || empty($data['numero_pv'])) {
            $data['numero_pv'] = $this->generateNumberPv();
        }

        if (empty($data['equipamento_id'])) {
            $data['equipamento_id'] = $this->getFornecimentoId();
        }

        $this->repository->beginTransaction();
        try {
            $pvId = $this->repository->save($data);

            if (!empty($data['itens']) && is_array($data['itens'])) {
                foreach ($data['itens'] as $item) {
                    $item['pv_id'] = $pvId;
                    $item['status'] = $item['status'] ?? self::DEFAULT_ITEM_STATUS;
                    $item['filtro_data'] = self::sanitizeFilterData($item['filtro_data'] ?? null);
                    $item['valor_total'] = $this->calculateItemTotalValue($item);
                    $this->repository->saveItem($item);
                }
            }

            if (!empty($data['itens'])) {
                $worstStatus = $this->repository->getWorstStatus($pvId);
                $data['ticket_ids'] = $this->resolveOsToTicketIds(
                    $data['os'] ?? '',
                    $data['data'] ?? null,
                    isset($data['equipamento_id']) ? (int) $data['equipamento_id'] : null,
                    $worstStatus
                );
            }

            if (!empty($data['ticket_ids'])) {
                $this->repository->saveOsLinks($pvId, $data['ticket_ids']);
            }

            if (isset($worstStatus) && mb_strtolower(trim($worstStatus), 'UTF-8') === 'scm aprovado') {
                $this->repository->syncTicketsStatusByPvId($pvId, 'Concluído');
            }

            $this->repository->commit();
            return $pvId;
        } catch (\Throwable $e) {
            $this->repository->rollback();
            throw $e;
        }
    }

    public function update(array $data): bool
    {
        $existingItems = !empty($data['id'])
            ? $this->repository->getItemsByPvId((int) $data['id'])
            : [];
        $this->validateLpuItems($data['itens'] ?? [], $existingItems);

        $scmCycle = $this->resolveCycleFromLinkedScms($data['itens'] ?? []);
        if ($scmCycle !== null) {
            $data['ciclo'] = $scmCycle;
        }

        if (empty($data['equipamento_id'])) {
            $data['equipamento_id'] = $this->getFornecimentoId();
        }

        $this->repository->beginTransaction();
        try {
            $result = $this->repository->update($data);

            if (isset($data['itens']) && is_array($data['itens'])) {
                $this->repository->deleteItemsByPvId((int) $data['id']);

                foreach ($data['itens'] as $item) {
                    $item['pv_id'] = (int) $data['id'];
                    $item['status'] = $item['status'] ?? self::DEFAULT_ITEM_STATUS;
                    $item['filtro_data'] = self::sanitizeFilterData($item['filtro_data'] ?? null);
                    $item['valor_total'] = $this->calculateItemTotalValue($item);
                    $this->repository->saveItem($item);
                }
            }

            $worstStatus = $this->repository->getWorstStatus((int) $data['id']);
            $data['ticket_ids'] = $this->resolveOsToTicketIds(
                $data['os'] ?? '',
                $data['data'] ?? null,
                isset($data['equipamento_id']) ? (int) $data['equipamento_id'] : null,
                $worstStatus
            );

            $this->repository->deleteOsLinks((int) $data['id']);
            if (!empty($data['ticket_ids'])) {
                $this->repository->saveOsLinks((int) $data['id'], $data['ticket_ids']);
            }

            if ($worstStatus !== null && mb_strtolower(trim($worstStatus), 'UTF-8') === 'scm aprovado') {
                $this->repository->syncTicketsStatusByPvId((int) $data['id'], 'Concluído');
            }

            $this->repository->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->repository->rollback();
            throw $e;
        }
    }

    public function searchTicketsByOs(string $query): array
    {
        return $this->repository->searchTicketsByOs($query);
    }

    public function updateItemsByWorstStatus(int $pvId, string $status): bool
    {
        $updated = $this->repository->updateItemsByWorstStatus($pvId, $status);
        if ($updated && mb_strtolower(trim($status), 'UTF-8') === 'scm aprovado') {
            $worstStatus = $this->repository->getWorstStatus($pvId);
            if ($worstStatus !== null && mb_strtolower(trim($worstStatus), 'UTF-8') === 'scm aprovado') {
                $this->repository->syncTicketsStatusByPvId($pvId, 'Concluído');
            }
        }
        return $updated;
    }

    public function updateItemsByWorstStatusBatch(array $ids, string $status): bool
    {
        $allOk = true;
        foreach ($ids as $id) {
            if (!$this->updateItemsByWorstStatus((int) $id, $status)) {
                $allOk = false;
            }
        }
        return $allOk;
    }

    public function listLocations(): array
    {
        return $this->repository->listLocations();
    }

    public function delete(int $id): bool
    {
        return $this->repository->delete($id);
    }

    public function deleteItem(int $itemId): array
    {
        $pvId = $this->repository->getItemPvId($itemId);
        if ($pvId === null) {
            return ['success' => false, 'autoDeletedPv' => false];
        }

        $this->repository->deleteItem($itemId);
        $remaining = $this->repository->countItemsByPvId($pvId);

        if ($remaining === 0) {
            $this->repository->deleteOsLinks($pvId);
            $this->repository->delete($pvId);
            return [
                'success' => true,
                'autoDeletedPv' => true,
                'pvId' => $pvId,
                'remainingCount' => 0,
            ];
        }

        return [
            'success' => true,
            'autoDeletedPv' => false,
            'pvId' => $pvId,
            'remainingCount' => $remaining,
        ];
    }

    /**
     * Sanitiza filtro_data antes de persistir (anti stored XSS).
     * Campos numericos viram float (payload vira 0.0); tamanho vira string
     * sem marcadores HTML, max 64 chars; JSON invalido vira null.
     */
    public static function sanitizeFilterData(?string $filtroData): ?string
    {
        if ($filtroData === null || $filtroData === '') {
            return null;
        }

        $decoded = json_decode($filtroData, true);
        if (!is_array($decoded)) {
            return null;
        }

        $tamanho = preg_replace('/[<>"\']/', '', (string) ($decoded['tamanho'] ?? ''));

        return json_encode([
            'tamanho' => substr($tamanho, 0, 64),
            'qtd_pecas' => (float) ($decoded['qtd_pecas'] ?? 0),
            'area_placa' => (float) ($decoded['area_placa'] ?? 0),
            'area_plana_total' => (float) ($decoded['area_plana_total'] ?? 0),
            'qtd_cobrar' => (float) ($decoded['qtd_cobrar'] ?? 0),
        ], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @param array<int, PvItem> $existingItems
     */
    private function validateLpuItems(array $items, array $existingItems = []): void
    {
        foreach ($items as $i => $item) {
            if (($item['fatura'] ?? '') !== 'lpu') {
                continue;
            }

            $lpuOrigin = $item['lpu_origem'] ?? '';
            $itemNumber = $item['numero_item'] ?? null;

            if (empty($lpuOrigin)) {
                throw new \RuntimeException("LPU Origem obrigat\u{00f3}ria para o item #" . ($i + 1));
            }

            if (empty($itemNumber) || (int) $itemNumber <= 0) {
                throw new \RuntimeException("N\u{00ba} Item obrigat\u{00f3}rio para o item #" . ($i + 1));
            }

            $found = $this->lookupLpuItem($lpuOrigin, (int) $itemNumber);

            if ($found === null) {
                if ($this->isPreservedLegacyItem($item, $existingItems)) {
                    continue;
                }
                throw new \RuntimeException(
                    "Item LPU n\u{00e3}o encontrado: {$lpuOrigin} / {$itemNumber}"
                );
            }

            $quantity = (float) ($item['quantidade'] ?? 0);
            $unidade = mb_strtoupper(trim($found['unidade'] ?? ''), 'UTF-8');

            if (in_array($unidade, self::UNIT_MIN_ONE, true) && $quantity != (int) $quantity) {
                throw new \RuntimeException(
                    "Quantidade deve ser n\u{00f3}mero inteiro para unidade '{$found['unidade']}' (item #" . ($i + 1) . ")"
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $item
     * @param array<int, PvItem> $existingItems
     */
    private function isPreservedLegacyItem(array $item, array $existingItems): bool
    {
        $origin = (string) ($item['lpu_origem'] ?? '');
        $number = (int) ($item['numero_item'] ?? 0);
        $value = (float) ($item['valor'] ?? 0);

        foreach ($existingItems as $existing) {
            if (!$existing instanceof PvItem) {
                continue;
            }
            if (
                $existing->lpuOrigin === $origin
                && (int) $existing->itemNumber === $number
                && abs((float) ($existing->value ?? 0) - $value) < 0.01
            ) {
                return true;
            }
        }

        return false;
    }

    private function resolveOsToTicketIds(string $os, ?string $pvDate, ?int $equipamentoId = null, ?string $pvStatus = null): array
    {
        $osList = array_map('trim', explode(',', $os));
        $osList = array_filter($osList, fn($v) => $v !== '');
        if (empty($osList)) {
            return [];
        }

        $ticketIds = [];

        $registroStatus = 'Pendente';
        $registroObs = 'Necessario atualizar, salvamento automatico para lancamento de pv.';
        $dataConclusao = null;
        $pvStatusLower = $pvStatus ? mb_strtolower(trim($pvStatus), 'UTF-8') : '';
        if ($pvStatusLower === 'scm aprovado' || $pvStatusLower === 'scm enviado') {
            $registroStatus = "Conclu" . "\xc3\xad" . "do";
            $dataConclusao = date('Y-m-d');
        }

        foreach ($osList as $osNumber) {
            $found = $this->repository->lookupTicketByOsAndEquip($osNumber, $equipamentoId);

            if ($found) {
                $ticketIds[] = (int) $found['id'];
                if ($registroStatus === 'Concluído' || $registroStatus === "Conclu\xc3\xaddo") {
                    $this->repository->syncTicketStatusById((int) $found['id'], 'Concluído');
                }
                continue;
            }

            $ticketData = [
                'equipamento_id' => $equipamentoId,
                'os' => $osNumber,
                'data' => $pvDate,
                'equipe' => 'A definir',
                'status' => $registroStatus,
                'data_concluido' => $dataConclusao,
                'material' => 'Sim',
                'obs' => $registroObs,
            ];

            $ticketIds[] = $this->ticketService->save($ticketData);
        }

        return $ticketIds;
    }

    private function buildStatusPrioritySql(): string
    {
        $parts = [];
        foreach (self::STATUS_PRIORITY as $status => $weight) {
            $parts[] = "WHEN '" . addslashes($status) . "' THEN {$weight}";
        }
        return 'CASE pv_item.status ' . implode(' ', $parts) . ' ELSE 99 END';
    }

}
