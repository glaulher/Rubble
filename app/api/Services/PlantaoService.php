<?php

declare(strict_types=1);

namespace App\Api\Services;

use App\Api\Repositories\PlantaoRepository;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;

class PlantaoService
{
    private const WEEKDAYS_PT = [
        0 => 'Domingo',
        1 => 'Segunda',
        2 => 'Terça',
        3 => 'Quarta',
        4 => 'Quinta',
        5 => 'Sexta',
        6 => 'Sábado',
    ];

    private PlantaoRepository $repository;

    public function __construct(?PlantaoRepository $repository = null)
    {
        $this->repository = $repository ?? new PlantaoRepository();
    }

    public function resolveCompetenciaRange(string $competencia): array
    {
        $competencia = trim($competencia);
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $competencia)) {
            throw new InvalidArgumentException('Competência inválida. Utilize o formato AAAA-MM.');
        }

        $fimDate = DateTimeImmutable::createFromFormat('Y-m-d', $competencia . '-15');
        if (!$fimDate) {
            throw new InvalidArgumentException('Competência inválida. Utilize o formato AAAA-MM.');
        }

        $inicioDate = $fimDate->modify('-1 month')->setDate(
            (int) $fimDate->modify('-1 month')->format('Y'),
            (int) $fimDate->modify('-1 month')->format('m'),
            16
        );

        return [
            'inicio' => $inicioDate->format('Y-m-d'),
            'fim' => $fimDate->format('Y-m-d'),
        ];
    }

    public function computeDistinctSobreavisoDaysByColaborador(
        string $dataInicio,
        string $dataFim,
        array $anotacoes,
        array $escalas,
        array $especiais
    ): array {
        $daysByColaborador = [];

        foreach ($anotacoes as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $day = (string) ($row['data'] ?? '');
            if ($colabId > 0 && $day >= $dataInicio && $day <= $dataFim) {
                $daysByColaborador[$colabId][$day] = true;
            }
        }

        foreach ($especiais as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $day = (string) ($row['data'] ?? '');
            if ($colabId > 0 && $day >= $dataInicio && $day <= $dataFim) {
                $daysByColaborador[$colabId][$day] = true;
            }
        }

        foreach ($escalas as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $rawStart = (string) ($row['data_inicio'] ?? '');
            $rawEnd = (string) ($row['data_fim'] ?? '');
            if ($colabId <= 0 || $rawStart === '' || $rawEnd === '') {
                continue;
            }

            $clampedStart = max($dataInicio, $rawStart);
            $clampedEnd = min($dataFim, $rawEnd);
            if ($clampedEnd < $clampedStart) {
                continue;
            }

            $cursor = new DateTimeImmutable($clampedStart);
            $end = new DateTimeImmutable($clampedEnd);
            $oneDay = new DateInterval('P1D');
            while ($cursor <= $end) {
                $daysByColaborador[$colabId][$cursor->format('Y-m-d')] = true;
                $cursor = $cursor->add($oneDay);
            }
        }

        $counts = [];
        foreach ($daysByColaborador as $colabId => $daySet) {
            $counts[(int) $colabId] = count($daySet);
        }

        return $counts;
    }

    public function getControle(string $competencia, array $filters = []): array
    {
        $range = $this->resolveCompetenciaRange($competencia);
        $rows = $this->repository->listControleByCompetencia(
            $competencia,
            $range['inicio'],
            $range['fim'],
            $filters
        );

        $anotacoes = $this->repository->listSobreavisoAnotacaoDias($range['inicio'], $range['fim']);
        $escalas = $this->repository->listEscalasColaboradoresInRange($range['inicio'], $range['fim']);
        $especiais = $this->repository->listPlantaoEspecialColaboradoresInRange($range['inicio'], $range['fim']);

        $sobreavisoCounts = $this->computeDistinctSobreavisoDaysByColaborador(
            $range['inicio'],
            $range['fim'],
            $anotacoes,
            $escalas,
            $especiais
        );

        $totalColaboradores = 0;
        $pendentes = 0;
        $lancados = 0;
        $heTotalMin = 0;
        $sobreavisoTotal = 0.0;
        $dados = [];

        foreach ($rows as $row) {
            $colabId = (int) $row['colaborador_id'];
            $heCalculadaMin = (int) ($row['he_calculada_min'] ?? 0);
            $manualMin = $row['total_horas_manual_min'] !== null ? (int) $row['total_horas_manual_min'] : null;
            $heEfetivoMin = $manualMin ?? $heCalculadaMin;

            $sobreavisoCalc = (int) ($sobreavisoCounts[$colabId] ?? 0);
            $manualSobreaviso = $row['total_sobreaviso_manual'] !== null ? (float) $row['total_sobreaviso_manual'] : null;
            $sobreavisoEfetivo = $manualSobreaviso ?? (float) $sobreavisoCalc;

            $isLancado = ((int) ($row['lancado'] ?? 0)) === 1;

            $totalColaboradores++;
            if ($isLancado) {
                $lancados++;
            } else {
                $pendentes++;
            }
            $heTotalMin += $heEfetivoMin;
            $sobreavisoTotal += $sobreavisoEfetivo;

            $dados[] = [
                'colaborador_id' => $colabId,
                'matricula' => (string) $row['matricula'],
                'nome' => (string) $row['nome'],
                'cc' => $row['cc'] !== null ? (string) $row['cc'] : null,
                'cc_cadastro' => $row['cc_cadastro'] !== null ? (string) $row['cc_cadastro'] : null,
                'funcao' => $row['funcao'] !== null ? (string) $row['funcao'] : null,
                'turno' => $row['turno'] !== null ? (string) $row['turno'] : null,
                'he_calculada_min' => $heCalculadaMin,
                'he_calculada_fmt' => $this->formatMinutes($heCalculadaMin),
                'total_horas_manual_min' => $manualMin,
                'total_horas_manual_fmt' => $manualMin !== null ? $this->formatMinutes($manualMin) : null,
                'total_horas_efetivo_min' => $heEfetivoMin,
                'total_horas_efetivo_fmt' => $this->formatMinutes($heEfetivoMin),
                'sobreaviso_calculado' => $sobreavisoCalc,
                'total_sobreaviso_manual' => $manualSobreaviso,
                'sobreaviso_efetivo' => $sobreavisoEfetivo,
                'lancado' => $isLancado,
                'data_lancamento' => $row['data_lancamento'] ?? null,
                'data_prevista_pagamento' => $row['data_prevista_pagamento'] ?? null,
                'observacao' => $row['observacao'] ?? null,
                'updated_by' => $row['updated_by'] ?? null,
            ];
        }

        return [
            'competencia' => $competencia,
            'periodo' => $range,
            'kpis' => [
                'total_colaboradores' => $totalColaboradores,
                'pendentes' => $pendentes,
                'lancados' => $lancados,
                'he_total_min' => $heTotalMin,
                'he_total' => $this->formatMinutes($heTotalMin),
                'sobreaviso_total' => round($sobreavisoTotal, 2),
            ],
            'centros_de_custo' => $this->repository->listCentrosDeCustoOptions(),
            'dados' => $dados,
        ];
    }

    public function saveControleLancamento(array $payload, ?string $username = null): bool
    {
        $colaboradorId = (int) ($payload['colaborador_id'] ?? 0);
        if ($colaboradorId <= 0) {
            throw new InvalidArgumentException('Colaborador é obrigatório.');
        }

        $competencia = trim((string) ($payload['competencia'] ?? ''));
        $this->resolveCompetenciaRange($competencia);

        $cc = $this->normalizeOptionalString($payload['cc'] ?? null, 100, 'Centro de Custo');

        $manualMin = null;
        if (isset($payload['total_horas_manual_min']) && $payload['total_horas_manual_min'] !== '' && $payload['total_horas_manual_min'] !== null) {
            $manualMin = (int) $payload['total_horas_manual_min'];
            if ($manualMin < 0) {
                throw new InvalidArgumentException('Total de horas manual não pode ser negativo.');
            }
        } elseif (isset($payload['total_horas_manual']) && trim((string) $payload['total_horas_manual']) !== '') {
            $manualStr = trim((string) $payload['total_horas_manual']);
            if (!preg_match('/^\d{1,4}:[0-5]\d$/', $manualStr)) {
                throw new InvalidArgumentException('Total de horas manual inválido. Utilize o formato HH:MM.');
            }
            $manualMin = $this->parseHoursToMinutes($manualStr);
        }

        $manualSobreaviso = null;
        if (isset($payload['total_sobreaviso_manual']) && trim((string) $payload['total_sobreaviso_manual']) !== '') {
            if (!is_numeric($payload['total_sobreaviso_manual'])) {
                throw new InvalidArgumentException('Total de sobreaviso manual inválido.');
            }
            $manualSobreaviso = round((float) $payload['total_sobreaviso_manual'], 2);
            if ($manualSobreaviso < 0) {
                throw new InvalidArgumentException('Total de sobreaviso manual não pode ser negativo.');
            }
        }

        $lancado = filter_var($payload['lancado'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $dataLancamento = $this->normalizeOptionalDate($payload['data_lancamento'] ?? null, 'Data do lançamento');
        $dataPrevistaPagamento = $this->normalizeOptionalDate(
            $payload['data_prevista_pagamento'] ?? null,
            'Data prevista de pagamento'
        );
        $observacao = $this->normalizeOptionalString($payload['observacao'] ?? null, 2000, 'Observação');

        $saved = $this->repository->upsertControleLancamento([
            'colaborador_id' => $colaboradorId,
            'competencia' => $competencia,
            'cc' => $cc,
            'total_horas_manual_min' => $manualMin,
            'total_sobreaviso_manual' => $manualSobreaviso,
            'lancado' => $lancado,
            'data_lancamento' => $dataLancamento,
            'data_prevista_pagamento' => $dataPrevistaPagamento,
            'observacao' => $observacao,
            'updated_by' => $username,
        ]);

        if ($saved && $cc !== null) {
            $this->repository->fillColaboradorCcIfEmpty($colaboradorId, $cc);
        }

        return $saved;
    }

    public function getOptions(): array
    {
        return [
            'colaboradores' => $this->repository->listColaboradoresOptions(),
            'equipes' => $this->repository->listEquipesOptions(),
            'centros_de_custo' => $this->repository->listCentrosDeCustoOptions(),
        ];
    }

    public function getEscalas(array $filters = []): array
    {
        $dataInicio = $this->normalizeOptionalDate($filters['data_inicio'] ?? null, 'Data início');
        $dataFim = $this->normalizeOptionalDate($filters['data_fim'] ?? null, 'Data fim');

        return [
            'clima' => $this->repository->listEscalas('clima', $dataInicio, $dataFim),
            'especial' => $this->repository->listPlantaoEspecial($dataInicio, $dataFim),
            'chiller' => $this->repository->listEscalas('chiller', $dataInicio, $dataFim),
        ];
    }

    public function saveEscala(array $payload, ?int $userId = null): int
    {
        $normalized = $this->validateEscalaPayload($payload);
        $normalized['created_by'] = $userId;
        $colaboradorIds = $this->normalizeColaboradorIds($payload['colaborador_ids'] ?? []);

        return $this->repository->saveEscala($normalized, $colaboradorIds);
    }

    public function updateEscala(int $id, array $payload): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID da escala é obrigatório.');
        }

        $normalized = $this->validateEscalaPayload($payload);
        $colaboradorIds = $this->normalizeColaboradorIds($payload['colaborador_ids'] ?? []);

        return $this->repository->updateEscala($id, $normalized, $colaboradorIds);
    }

    public function deleteEscala(int $id): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID da escala é obrigatório.');
        }

        return $this->repository->deleteEscala($id);
    }

    public function savePlantaoEspecial(array $payload, ?int $userId = null): int
    {
        $normalized = $this->validatePlantaoEspecialPayload($payload);
        $normalized['created_by'] = $userId;

        return $this->repository->savePlantaoEspecial($normalized);
    }

    public function updatePlantaoEspecial(int $id, array $payload): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID do plantão especial é obrigatório.');
        }

        $normalized = $this->validatePlantaoEspecialPayload($payload);

        return $this->repository->updatePlantaoEspecial($id, $normalized);
    }

    public function deletePlantaoEspecial(int $id): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID do plantão especial é obrigatório.');
        }

        return $this->repository->deletePlantaoEspecial($id);
    }

    public function computePeriodoLabel(string $dataInicio, string $dataFim): string
    {
        $start = new DateTimeImmutable($dataInicio);
        $end = new DateTimeImmutable($dataFim);
        $startWeekday = self::WEEKDAYS_PT[(int) $start->format('w')] ?? '';
        $endWeekday = self::WEEKDAYS_PT[(int) $end->format('w')] ?? '';

        return "{$startWeekday} - {$endWeekday}";
    }

    private function validateEscalaPayload(array $payload): array
    {
        $tipo = trim((string) ($payload['tipo'] ?? ''));
        if (!in_array($tipo, ['clima', 'chiller'], true)) {
            throw new InvalidArgumentException('Tipo de escala inválido. Utilize "clima" ou "chiller".');
        }

        $dataInicio = $this->normalizeOptionalDate($payload['data_inicio'] ?? null, 'Data início');
        $dataFim = $this->normalizeOptionalDate($payload['data_fim'] ?? null, 'Data fim');
        if ($dataInicio === null || $dataFim === null) {
            throw new InvalidArgumentException('Datas de início e fim são obrigatórias.');
        }
        if ($dataFim < $dataInicio) {
            throw new InvalidArgumentException('Data fim não pode ser anterior à data início.');
        }

        $colaboradoresTexto = trim((string) ($payload['colaboradores_texto'] ?? ''));
        if ($colaboradoresTexto === '') {
            throw new InvalidArgumentException('Colaboradores da dupla são obrigatórios.');
        }
        if (mb_strlen($colaboradoresTexto) > 255) {
            throw new InvalidArgumentException('Colaboradores não pode exceder 255 caracteres.');
        }

        $periodoLabel = $this->normalizeOptionalString($payload['periodo_label'] ?? null, 60, 'Período');
        if ($periodoLabel === null) {
            $periodoLabel = $this->computePeriodoLabel($dataInicio, $dataFim);
        }

        $equipeId = isset($payload['equipe_id']) && (int) $payload['equipe_id'] > 0
            ? (int) $payload['equipe_id']
            : null;

        $contatoEquipe = $this->normalizeOptionalString($payload['contato_equipe'] ?? null, 50, 'Contato da equipe');

        return [
            'tipo' => $tipo,
            'periodo_label' => $periodoLabel,
            'data_inicio' => $dataInicio,
            'data_fim' => $dataFim,
            'equipe_id' => $equipeId,
            'colaboradores_texto' => $colaboradoresTexto,
            'contato_equipe' => $contatoEquipe,
        ];
    }

    private function validatePlantaoEspecialPayload(array $payload): array
    {
        $dataIso = $this->normalizeOptionalDate($payload['data'] ?? null, 'Data');
        if ($dataIso === null) {
            throw new InvalidArgumentException('Data do plantão especial é obrigatória.');
        }

        $horarioInicio = $this->normalizeTime($payload['horario_inicio'] ?? null, 'Horário início');
        $horarioFim = $this->normalizeTime($payload['horario_fim'] ?? null, 'Horário fim');

        $colaboradorId = isset($payload['colaborador_id']) && (int) $payload['colaborador_id'] > 0
            ? (int) $payload['colaborador_id']
            : null;
        $colaboradorNome = trim((string) ($payload['colaborador_nome'] ?? ''));
        if ($colaboradorNome === '') {
            throw new InvalidArgumentException('Nome do colaborador é obrigatório.');
        }
        if (mb_strlen($colaboradorNome) > 150) {
            throw new InvalidArgumentException('Nome do colaborador não pode exceder 150 caracteres.');
        }

        $observacao = $this->normalizeOptionalString($payload['observacao'] ?? null, 255, 'Observação');

        return [
            'data' => $dataIso,
            'horario_inicio' => $horarioInicio,
            'horario_fim' => $horarioFim,
            'colaborador_id' => $colaboradorId,
            'colaborador_nome' => $colaboradorNome,
            'observacao' => $observacao,
        ];
    }

    private function normalizeColaboradorIds(mixed $ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));
    }

    private function normalizeOptionalDate(mixed $value, string $fieldLabel): ?string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $str, $m)) {
            throw new InvalidArgumentException("{$fieldLabel} inválida. Utilize o formato AAAA-MM-DD.");
        }

        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException("{$fieldLabel} inválida.");
        }

        return $str;
    }

    private function normalizeTime(mixed $value, string $fieldLabel): string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            throw new InvalidArgumentException("{$fieldLabel} é obrigatório.");
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $str)) {
            return $str . ':00';
        }

        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d):([0-5]\d)$/', $str)) {
            return $str;
        }

        throw new InvalidArgumentException("{$fieldLabel} inválido. Utilize o formato HH:MM.");
    }

    private function normalizeOptionalString(mixed $value, int $maxLength, string $fieldLabel): ?string
    {
        $str = trim((string) ($value ?? ''));
        if ($str === '') {
            return null;
        }

        if (mb_strlen($str) > $maxLength) {
            throw new InvalidArgumentException("{$fieldLabel} não pode exceder {$maxLength} caracteres.");
        }

        return $str;
    }

    private function formatMinutes(int $minutes): string
    {
        $negative = $minutes < 0;
        $abs = abs($minutes);
        $formatted = sprintf('%02d:%02d', intdiv($abs, 60), $abs % 60);

        return $negative ? '-' . $formatted : $formatted;
    }

    private function parseHoursToMinutes(string $hhmm): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $hhmm));

        return ($hours * 60) + $minutes;
    }
}
