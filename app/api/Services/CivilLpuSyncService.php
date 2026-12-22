<?php

namespace App\Api\Services;

use App\Api\Repositories\CivilLpuRepository;

class CivilLpuSyncService
{
    private const EXPECTED_REAJUSTE_RATIO = 1.1385;
    private const HEADER_NOISE_PREFIXES = ['ANEXO III - LPU'];

    private CivilLpuRepository $repository;

    public function __construct(?CivilLpuRepository $repository = null)
    {
        $this->repository = $repository ?? new CivilLpuRepository();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getCurrentItems(): array
    {
        return $this->repository->getAllItems();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseCsvFile(string $csvPath): array
    {
        if (!is_file($csvPath) || !is_readable($csvPath)) {
            throw new \RuntimeException("Arquivo CSV não encontrado ou ilegível: {$csvPath}");
        }

        $raw = file_get_contents($csvPath);
        if ($raw === false) {
            throw new \RuntimeException("Falha ao ler arquivo CSV: {$csvPath}");
        }

        return $this->parseCsvContent($raw);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseCsvContent(string $rawContent): array
    {
        $utf8 = $this->ensureUtf8($rawContent);
        $utf8 = preg_replace('/^\xEF\xBB\xBF/', '', $utf8) ?? $utf8;

        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Falha ao abrir stream em memória para CSV');
        }

        fwrite($handle, $utf8);
        rewind($handle);

        $rows = [];
        $lineNumber = 0;

        while (($cols = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $lineNumber++;
            if ($cols === [null] || count($cols) === 0) {
                continue;
            }
            if ($lineNumber === 1) {
                continue;
            }
            if (count($cols) < 5) {
                throw new \RuntimeException("Linha {$lineNumber} inválida no CSV: colunas insuficientes");
            }

            $itemRaw = trim((string) $cols[0]);
            if ($itemRaw === '' || !ctype_digit($itemRaw)) {
                throw new \RuntimeException("Linha {$lineNumber} inválida no CSV: Item '{$itemRaw}' não numérico");
            }

            $itemNumber = (int) $itemRaw;
            $code = trim((string) $cols[1]);
            $rawDescription = trim((string) $cols[2]);
            $unit = trim((string) $cols[3]);
            $price = $this->parseBrazilianCurrency((string) $cols[4]);
            $observation = $this->sanitizeObservation((string) ($cols[5] ?? ''));

            $fullDescription = $code !== '' ? "{$code}_{$rawDescription}" : $rawDescription;

            $rows[] = [
                'numero_item' => $itemNumber,
                'codigo' => $code,
                'raw_descricao' => $rawDescription,
                'descricao' => $fullDescription,
                'unidade' => $unit,
                'valor' => $price,
                'observacao' => $observation,
            ];
        }

        fclose($handle);
        return $rows;
    }

    /**
     * @param array<int, array<string, mixed>> $oldRows
     * @param array<int, array<string, mixed>> $newRows
     * @return array{mappings: array<int, array<string, mixed>>, removed_old: array<int, array<string, mixed>>}
     */
    public function buildMapping(array $oldRows, array $newRows): array
    {
        $preparedNew = [];
        foreach ($newRows as $nr) {
            $code = (string) ($nr['codigo'] ?? '');
            $rawDesc = (string) ($nr['raw_descricao'] ?? $this->stripCodePrefix((string) ($nr['descricao'] ?? '')));
            $preparedNew[(int) $nr['numero_item']] = [
                'row' => $nr,
                'prefix' => $this->extractPrefix($code !== '' ? $code : (string) ($nr['descricao'] ?? '')),
                'norm_desc' => $this->normalizeText($rawDesc),
                'norm_unit' => $this->normalizeUnit((string) ($nr['unidade'] ?? '')),
                'valor' => (float) ($nr['valor'] ?? 0),
            ];
        }

        $candidates = [];
        $oldByNumber = [];

        foreach ($oldRows as $or) {
            $oldNum = (int) $or['numero_item'];
            $oldDesc = (string) ($or['descricao'] ?? '');
            $oldPrefix = $this->extractPrefix($oldDesc);
            $oldNorm = $this->normalizeText($this->stripCodePrefix($oldDesc));
            $oldUnit = $this->normalizeUnit((string) ($or['unidade'] ?? ''));
            $oldVal = (float) ($or['valor'] ?? 0);

            $oldByNumber[$oldNum] = $or;
            $scoredForOld = [];

            foreach ($preparedNew as $newNum => $newData) {
                if ($oldPrefix !== '' && $newData['prefix'] !== '' && $oldPrefix !== $newData['prefix']) {
                    continue;
                }

                $matchType = null;
                $baseScore = 0.0;

                if ($oldNorm !== '' && $newData['norm_desc'] === $oldNorm) {
                    $matchType = 'EXACT';
                    $baseScore = 100.0;
                } elseif (strlen($oldNorm) >= 12 && str_starts_with($newData['norm_desc'], $oldNorm)) {
                    $matchType = 'PREFIX';
                    $baseScore = 60.0;
                } else {
                    continue;
                }

                $unitScore = ($oldUnit !== '' && $oldUnit === $newData['norm_unit']) ? 20.0 : 0.0;
                $ratioScore = $this->scorePriceRatio($oldVal, $newData['valor']);
                $rawScore = $baseScore + $unitScore + $ratioScore;
                $tieBreaker = -abs($newNum - $oldNum) * 0.0001;

                $scoredForOld[] = [
                    'old_num' => $oldNum,
                    'new_num' => $newNum,
                    'match_type' => $matchType,
                    'raw_score' => $rawScore,
                    'total_score' => $rawScore + $tieBreaker,
                ];
            }

            if ($scoredForOld === []) {
                continue;
            }

            usort($scoredForOld, static fn (array $a, array $b): int => $b['total_score'] <=> $a['total_score']);
            $hasTie = count($scoredForOld) > 1 && abs($scoredForOld[0]['raw_score'] - $scoredForOld[1]['raw_score']) < 0.001;

            foreach ($scoredForOld as $cand) {
                $cand['ambiguous'] = $hasTie;
                $candidates[] = $cand;
            }
        }

        usort($candidates, static fn (array $a, array $b): int => $b['total_score'] <=> $a['total_score']);

        $assignedOldToNew = [];
        $assignedNewToOld = [];

        foreach ($candidates as $cand) {
            if (isset($assignedOldToNew[$cand['old_num']]) || isset($assignedNewToOld[$cand['new_num']])) {
                continue;
            }
            $assignedOldToNew[$cand['old_num']] = $cand;
            $assignedNewToOld[$cand['new_num']] = $cand;
        }

        $mappings = [];
        foreach ($newRows as $nr) {
            $newNum = (int) $nr['numero_item'];
            $matched = $assignedNewToOld[$newNum] ?? null;
            $oldRow = $matched !== null ? ($oldByNumber[$matched['old_num']] ?? null) : null;
            $oldVal = $oldRow !== null ? (float) $oldRow['valor'] : null;
            $newVal = (float) $nr['valor'];
            $ratio = ($oldVal !== null && $oldVal > 0) ? round($newVal / $oldVal, 4) : null;

            $mappings[] = [
                'numero_item_novo' => $newNum,
                'codigo_novo' => (string) ($nr['codigo'] ?? ''),
                'descricao_nova' => (string) $nr['descricao'],
                'unidade_nova' => (string) $nr['unidade'],
                'valor_novo' => $newVal,
                'numero_item_antigo' => $matched !== null ? $matched['old_num'] : null,
                'descricao_antiga' => $oldRow !== null ? (string) $oldRow['descricao'] : '',
                'valor_antigo' => $oldVal,
                'ratio' => $ratio,
                'match_type' => $matched !== null ? $matched['match_type'] : 'NEW_ONLY',
                'ambiguous' => $matched !== null ? (bool) $matched['ambiguous'] : false,
            ];
        }

        $removedOld = [];
        foreach ($oldRows as $or) {
            $oldNum = (int) $or['numero_item'];
            if (!isset($assignedOldToNew[$oldNum])) {
                $removedOld[] = $or;
            }
        }

        return [
            'mappings' => $mappings,
            'removed_old' => $removedOld,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $mappings
     */
    public function exportMappingCsv(array $mappings, string $outputPath): void
    {
        $handle = fopen($outputPath, 'w');
        if ($handle === false) {
            throw new \RuntimeException("Não foi possível criar arquivo de mapeamento: {$outputPath}");
        }

        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'numero_item_novo',
            'codigo_novo',
            'descricao_nova',
            'unidade_nova',
            'valor_novo',
            'numero_item_antigo',
            'descricao_antiga',
            'valor_antigo',
            'ratio',
            'match_type',
            'ambiguous',
        ], ';', '"', '');

        foreach ($mappings as $row) {
            fputcsv($handle, [
                $row['numero_item_novo'],
                $row['codigo_novo'],
                $row['descricao_nova'],
                $row['unidade_nova'],
                number_format((float) $row['valor_novo'], 2, '.', ''),
                $row['numero_item_antigo'] ?? '',
                $row['descricao_antiga'] ?? '',
                $row['valor_antigo'] !== null ? number_format((float) $row['valor_antigo'], 2, '.', '') : '',
                $row['ratio'] !== null ? number_format((float) $row['ratio'], 4, '.', '') : '',
                $row['match_type'] ?? '',
                !empty($row['ambiguous']) ? '1' : '0',
            ], ';', '"', '');
        }

        fclose($handle);
    }

    /**
     * @return array<int, int>
     */
    public function loadMappingCsv(string $inputPath): array
    {
        if (!is_file($inputPath) || !is_readable($inputPath)) {
            throw new \RuntimeException("Arquivo de mapeamento não encontrado: {$inputPath}");
        }

        $raw = file_get_contents($inputPath);
        if ($raw === false) {
            throw new \RuntimeException("Falha ao ler arquivo de mapeamento: {$inputPath}");
        }

        $utf8 = preg_replace('/^\xEF\xBB\xBF/', '', $this->ensureUtf8($raw)) ?? $raw;
        $handle = fopen('php://memory', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Falha ao abrir stream para mapeamento');
        }

        fwrite($handle, $utf8);
        rewind($handle);

        $map = [];
        $line = 0;
        while (($cols = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $line++;
            if ($line === 1 || $cols === [null] || count($cols) < 6) {
                continue;
            }
            $newNumRaw = trim((string) $cols[0]);
            $oldNumRaw = trim((string) $cols[5]);
            if (ctype_digit($newNumRaw) && $oldNumRaw !== '' && ctype_digit($oldNumRaw)) {
                $map[(int) $newNumRaw] = (int) $oldNumRaw;
            }
        }

        fclose($handle);
        return $map;
    }

    /**
     * @param array<int, array<string, mixed>> $newRows
     * @param array<int, int> $oldNumberByNewNumber
     * @return array{upserted: int, deleted: int}
     */
    public function applySync(array $newRows, array $oldNumberByNewNumber): array
    {
        if ($newRows === []) {
            throw new \InvalidArgumentException('newRows cannot be empty');
        }

        $activeNumbers = array_map(static fn (array $r): int => (int) $r['numero_item'], $newRows);

        $this->repository->beginTransaction();
        try {
            $upserted = $this->repository->upsertItems($newRows, $oldNumberByNewNumber);
            $deleted = $this->repository->deleteItemsNotIn($activeNumbers);
            $this->repository->commit();

            return [
                'upserted' => $upserted,
                'deleted' => $deleted,
            ];
        } catch (\Throwable $e) {
            $this->repository->rollback();
            throw $e;
        }
    }

    private function ensureUtf8(string $content): string
    {
        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        $converted = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        return is_string($converted) ? $converted : $content;
    }

    private function parseBrazilianCurrency(string $raw): float
    {
        $clean = str_replace(['R$', ' ', "\u{00A0}"], '', trim($raw));
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);

        if ($clean === '' || !is_numeric($clean)) {
            throw new \RuntimeException("Valor monetário inválido no CSV: '{$raw}'");
        }

        return round((float) $clean, 2);
    }

    private function sanitizeObservation(string $observation): string
    {
        $trimmed = trim($observation);
        foreach (self::HEADER_NOISE_PREFIXES as $prefix) {
            if (stripos($trimmed, $prefix) === 0) {
                return '';
            }
        }
        return $trimmed;
    }

    private function extractPrefix(string $text): string
    {
        if (preg_match('/^\s*([MS])-\d+/i', $text, $m)) {
            return strtoupper($m[1]);
        }
        return '';
    }

    private function stripCodePrefix(string $text): string
    {
        return (string) preg_replace('/^\s*[MS]-\d+_/', '', $text);
    }

    private function normalizeText(string $text): string
    {
        $prepared = str_replace(["\u{00B5}", "\u{03BC}", "\u{039C}"], 'u', $text);
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $prepared);
        $lower = mb_strtolower($ascii !== false ? $ascii : $prepared, 'UTF-8');
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $lower) ?? $lower;
        return trim($clean);
    }

    private function normalizeUnit(string $unit): string
    {
        $u = mb_strtolower(trim($unit), 'UTF-8');
        return match ($u) {
            'un', 'un.', 'unit', 'unit.', 'unidade' => 'unidade',
            'l', 'lt', 'litro' => 'litro',
            'm', 'mt', 'metro' => 'metro',
            'kg', 'kilo' => 'kg',
            'h', 'hr', 'hora' => 'hora',
            default => $u,
        };
    }

    private function scorePriceRatio(float $oldVal, float $newVal): float
    {
        if ($oldVal <= 0 || $newVal <= 0) {
            return 0.0;
        }
        $diff = abs(($newVal / $oldVal) - self::EXPECTED_REAJUSTE_RATIO);
        if ($diff <= 0.02) {
            return 15.0;
        }
        if ($diff <= 0.10) {
            return 5.0;
        }
        return 0.0;
    }
}
