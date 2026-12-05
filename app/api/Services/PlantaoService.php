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
    private string $pythonExporterPath;

    public function __construct(?PlantaoRepository $repository = null, ?string $pythonExporterPath = null)
    {
        $this->repository = $repository ?? new PlantaoRepository();
        $this->pythonExporterPath = $pythonExporterPath ?? dirname(__DIR__) . '/Python/plantao_xlsx_exporter.py';
    }

    public function resolveCompetenciaRange(string $competencia): array
    {
        return $this->resolveCycleRange($competencia, '16_15');
    }

    public function resolveCycleRange(
        string $competencia,
        string $tipoCiclo = '16_15',
        ?string $customInicio = null,
        ?string $customFim = null
    ): array {
        $competencia = trim($competencia);
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $competencia)) {
            throw new InvalidArgumentException('Competência inválida. Utilize o formato AAAA-MM.');
        }

        $tipoCiclo = trim($tipoCiclo) !== '' ? trim($tipoCiclo) : '16_15';
        $baseMonth = DateTimeImmutable::createFromFormat('Y-m-d', $competencia . '-01');
        if (!$baseMonth) {
            throw new InvalidArgumentException('Competência inválida. Utilize o formato AAAA-MM.');
        }

        if ($tipoCiclo === 'custom') {
            $inicio = $this->normalizeOptionalDate($customInicio, 'Data início');
            $fim = $this->normalizeOptionalDate($customFim, 'Data fim');
            if ($inicio === null || $fim === null) {
                throw new InvalidArgumentException('Informe data início e data fim para o ciclo personalizado.');
            }
            if ($fim < $inicio) {
                throw new InvalidArgumentException('Data fim não pode ser anterior à data início.');
            }
            return [
                'inicio' => $inicio,
                'fim' => $fim,
                'tipo_ciclo' => 'custom',
            ];
        }

        if ($tipoCiclo === '01_31') {
            return [
                'inicio' => $baseMonth->format('Y-m-01'),
                'fim' => $baseMonth->format('Y-m-t'),
                'tipo_ciclo' => '01_31',
            ];
        }

        $prevMonth = $baseMonth->modify('-1 month');
        if ($tipoCiclo === '21_20') {
            return [
                'inicio' => $prevMonth->format('Y-m-21'),
                'fim' => $baseMonth->format('Y-m-20'),
                'tipo_ciclo' => '21_20',
            ];
        }

        if ($tipoCiclo !== '16_15') {
            throw new InvalidArgumentException('Tipo de ciclo inválido.');
        }

        return [
            'inicio' => $prevMonth->format('Y-m-16'),
            'fim' => $baseMonth->format('Y-m-15'),
            'tipo_ciclo' => '16_15',
        ];
    }

    public function resolvePreviousCompetencia(string $competencia): string
    {
        $baseMonth = DateTimeImmutable::createFromFormat('Y-m-d', trim($competencia) . '-01');
        if (!$baseMonth) {
            throw new InvalidArgumentException('Competência inválida.');
        }

        return $baseMonth->modify('-1 month')->format('Y-m');
    }

    public function computeSobreavisoMinutesByColaborador(
        string $dataInicio,
        string $dataFim,
        array $anotacoes,
        array $escalas,
        array $especiais,
        array $heRegistros
    ): array {
        $heByColabDay = [];
        foreach ($heRegistros as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $day = (string) ($row['data'] ?? '');
            $min = max(0, (int) ($row['he_min'] ?? 0));
            if ($colabId > 0 && $day >= $dataInicio && $day <= $dataFim) {
                $heByColabDay[$colabId][$day] = ($heByColabDay[$colabId][$day] ?? 0) + $min;
            }
        }

        $fullDaysByColab = [];
        foreach ($anotacoes as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $day = (string) ($row['data'] ?? '');
            if ($colabId > 0 && $day >= $dataInicio && $day <= $dataFim) {
                $fullDaysByColab[$colabId][$day] = true;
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
                $fullDaysByColab[$colabId][$cursor->format('Y-m-d')] = true;
                $cursor = $cursor->add($oneDay);
            }
        }

        $especialByColabDay = [];
        foreach ($especiais as $row) {
            $colabId = (int) ($row['colaborador_id'] ?? 0);
            $day = (string) ($row['data'] ?? '');
            if ($colabId <= 0 || $day < $dataInicio || $day > $dataFim) {
                continue;
            }
            $durMin = $this->calculateEspecialDurationMinutes(
                (string) ($row['horario_inicio'] ?? ''),
                (string) ($row['horario_fim'] ?? '')
            );
            $especialByColabDay[$colabId][$day] = ($especialByColabDay[$colabId][$day] ?? 0) + $durMin;
        }

        $allColabIds = array_unique(array_merge(array_keys($fullDaysByColab), array_keys($especialByColabDay)));
        $totals = [];

        foreach ($allColabIds as $colabId) {
            $days = array_unique(array_merge(
                array_keys($fullDaysByColab[$colabId] ?? []),
                array_keys($especialByColabDay[$colabId] ?? [])
            ));

            $sumMin = 0;
            foreach ($days as $day) {
                if (isset($fullDaysByColab[$colabId][$day])) {
                    $weekday = (int) (new DateTimeImmutable($day))->format('N');
                    $baseMin = ($weekday >= 6) ? 1440 : 960;
                } else {
                    $baseMin = (int) ($especialByColabDay[$colabId][$day] ?? 0);
                }
                $heDoDia = (int) ($heByColabDay[$colabId][$day] ?? 0);
                $sumMin += max(0, $baseMin - $heDoDia);
            }
            $totals[(int) $colabId] = $sumMin;
        }

        return $totals;
    }

    public function getControle(string $competencia, array $filters = []): array
    {
        $tipoCiclo = (string) ($filters['tipo_ciclo'] ?? '16_15');
        $customInicio = isset($filters['data_inicio']) ? (string) $filters['data_inicio'] : null;
        $customFim = isset($filters['data_fim']) ? (string) $filters['data_fim'] : null;

        $range = $this->resolveCycleRange($competencia, $tipoCiclo, $customInicio, $customFim);
        $previousCompetencia = $this->resolvePreviousCompetencia($competencia);

        $rows = $this->repository->listControleByCompetencia(
            $competencia,
            $previousCompetencia,
            $range['inicio'],
            $range['fim'],
            $filters
        );

        $anotacoes = $this->repository->listSobreavisoAnotacaoDias($range['inicio'], $range['fim']);
        $escalasLinks = $this->repository->listEscalasColaboradoresInRange($range['inicio'], $range['fim']);
        $especiaisLinked = $this->repository->listPlantaoEspecialColaboradoresInRange($range['inicio'], $range['fim']);
        $heRegistros = $this->repository->listHePorDiaInRange($range['inicio'], $range['fim']);

        $allEscalas = $this->repository->listEscalas(null, $range['inicio'], $range['fim']);
        $allEspeciais = $this->repository->listPlantaoEspecial($range['inicio'], $range['fim']);
        $needNameMatch = false;
        foreach ($allEscalas as $e) {
            if (empty($e['colaborador_ids'])) {
                $needNameMatch = true;
                break;
            }
        }
        if (!$needNameMatch) {
            foreach ($allEspeciais as $esp) {
                if (empty($esp['colaborador_id'])) {
                    $needNameMatch = true;
                    break;
                }
            }
        }

        $colaboradores = $needNameMatch ? $this->repository->listColaboradoresOptions() : [];
        if ($colaboradores === [] && $needNameMatch) {
            foreach ($rows as $r) {
                $colaboradores[] = ['id' => (int) $r['colaborador_id'], 'nome' => (string) $r['nome']];
            }
        }

        $escalas = $escalasLinks;
        foreach ($allEscalas as $e) {
            $ids = !empty($e['colaborador_ids'])
                ? array_map('intval', $e['colaborador_ids'])
                : $this->matchColaboradorIdsFromText((string) ($e['colaboradores_texto'] ?? ''), $colaboradores);
            foreach ($ids as $cid) {
                $escalas[] = [
                    'colaborador_id' => $cid,
                    'data_inicio' => $e['data_inicio'],
                    'data_fim' => $e['data_fim'],
                ];
            }
        }

        $especiais = $especiaisLinked;
        foreach ($allEspeciais as $esp) {
            $cid = !empty($esp['colaborador_id']) ? (int) $esp['colaborador_id'] : null;
            if ($cid === null) {
                $matched = $this->matchColaboradorIdsFromText((string) ($esp['colaborador_nome'] ?? ''), $colaboradores);
                $cid = $matched[0] ?? null;
            }
            if ($cid !== null) {
                $especiais[] = [
                    'colaborador_id' => $cid,
                    'data' => $esp['data'],
                    'horario_inicio' => $esp['horario_inicio'],
                    'horario_fim' => $esp['horario_fim'],
                ];
            }
        }

        $sobreavisoMinByColab = $this->computeSobreavisoMinutesByColaborador(
            $range['inicio'],
            $range['fim'],
            $anotacoes,
            $escalas,
            $especiais,
            $heRegistros
        );

        $totalColaboradores = 0;
        $pendentes = 0;
        $lancados = 0;
        $heTotalMin = 0;
        $sobreavisoTotalMin = 0;
        $dados = [];

        foreach ($rows as $row) {
            $colabId = (int) $row['colaborador_id'];

            $hePeriodoMin = max(0, (int) ($row['he_calculada_min'] ?? 0));
            $heAnteriorMin = ((int) ($row['prev_carry_over_he'] ?? 0) === 1)
                ? max(0, (int) ($row['prev_carry_over_he_min'] ?? 0))
                : 0;
            $heCalculadaTotalMin = $hePeriodoMin + $heAnteriorMin;
            $manualHeMin = $row['total_horas_manual_min'] !== null ? (int) $row['total_horas_manual_min'] : null;
            $heEfetivoMin = $manualHeMin ?? $heCalculadaTotalMin;

            $sobreavisoPeriodoMin = (int) ($sobreavisoMinByColab[$colabId] ?? 0);
            $sobreavisoAnteriorMin = ((int) ($row['prev_carry_over_sobreaviso'] ?? 0) === 1)
                ? max(0, (int) ($row['prev_carry_over_sobreaviso_min'] ?? 0))
                : 0;
            $sobreavisoCalcTotalMin = $sobreavisoPeriodoMin + $sobreavisoAnteriorMin;
            $manualSobreavisoMin = $row['total_sobreaviso_manual_min'] !== null
                ? (int) $row['total_sobreaviso_manual_min']
                : null;
            $sobreavisoEfetivoMin = $manualSobreavisoMin ?? $sobreavisoCalcTotalMin;

            $carrySobreaviso = ((int) ($row['carry_over_sobreaviso'] ?? 0)) === 1;
            $carrySobreavisoMin = max(0, (int) ($row['carry_over_sobreaviso_min'] ?? 0));
            $carryHe = ((int) ($row['carry_over_he'] ?? 0)) === 1;
            $carryHeMin = max(0, (int) ($row['carry_over_he_min'] ?? 0));

            $isLancado = ((int) ($row['lancado'] ?? 0)) === 1;

            $totalColaboradores++;
            if ($isLancado) {
                $lancados++;
            } else {
                $pendentes++;
            }
            $heTotalMin += $heEfetivoMin;
            $sobreavisoTotalMin += $sobreavisoEfetivoMin;

            $dados[] = [
                'colaborador_id' => $colabId,
                'matricula' => (string) $row['matricula'],
                'nome' => (string) $row['nome'],
                'cc' => $row['cc'] !== null ? (string) $row['cc'] : null,
                'cc_cadastro' => $row['cc_cadastro'] !== null ? (string) $row['cc_cadastro'] : null,
                'funcao' => $row['funcao'] !== null ? (string) $row['funcao'] : null,
                'turno' => $row['turno'] !== null ? (string) $row['turno'] : null,
                'he_periodo_min' => $hePeriodoMin,
                'he_periodo_fmt' => $this->formatMinutes($hePeriodoMin),
                'he_anterior_min' => $heAnteriorMin,
                'he_anterior_fmt' => $this->formatMinutes($heAnteriorMin),
                'he_calculada_min' => $heCalculadaTotalMin,
                'he_calculada_fmt' => $this->formatMinutes($heCalculadaTotalMin),
                'total_horas_manual_min' => $manualHeMin,
                'total_horas_manual_fmt' => $manualHeMin !== null ? $this->formatMinutes($manualHeMin) : null,
                'total_horas_efetivo_min' => $heEfetivoMin,
                'total_horas_efetivo_fmt' => $this->formatMinutes($heEfetivoMin),
                'sobreaviso_periodo_min' => $sobreavisoPeriodoMin,
                'sobreaviso_periodo_fmt' => $this->formatMinutes($sobreavisoPeriodoMin),
                'sobreaviso_anterior_min' => $sobreavisoAnteriorMin,
                'sobreaviso_anterior_fmt' => $this->formatMinutes($sobreavisoAnteriorMin),
                'sobreaviso_calculado_min' => $sobreavisoCalcTotalMin,
                'sobreaviso_calculado_fmt' => $this->formatMinutes($sobreavisoCalcTotalMin),
                'total_sobreaviso_manual_min' => $manualSobreavisoMin,
                'total_sobreaviso_manual_fmt' => $manualSobreavisoMin !== null ? $this->formatMinutes($manualSobreavisoMin) : null,
                'sobreaviso_efetivo_min' => $sobreavisoEfetivoMin,
                'sobreaviso_efetivo_fmt' => $this->formatMinutes($sobreavisoEfetivoMin),
                'carry_over_sobreaviso' => $carrySobreaviso,
                'carry_over_sobreaviso_min' => $carrySobreavisoMin,
                'carry_over_sobreaviso_fmt' => $this->formatMinutes($carrySobreavisoMin),
                'carry_over_he' => $carryHe,
                'carry_over_he_min' => $carryHeMin,
                'carry_over_he_fmt' => $this->formatMinutes($carryHeMin),
                'lancado' => $isLancado,
                'data_lancamento' => $row['data_lancamento'] ?? null,
                'data_prevista_pagamento' => $row['data_prevista_pagamento'] ?? null,
                'observacao' => $row['observacao'] ?? null,
                'updated_by' => $row['updated_by'] ?? null,
            ];
        }

        return [
            'competencia' => $competencia,
            'tipo_ciclo' => $range['tipo_ciclo'],
            'periodo' => ['inicio' => $range['inicio'], 'fim' => $range['fim']],
            'kpis' => [
                'total_colaboradores' => $totalColaboradores,
                'pendentes' => $pendentes,
                'lancados' => $lancados,
                'he_total_min' => $heTotalMin,
                'he_total' => $this->formatMinutes($heTotalMin),
                'sobreaviso_total_min' => $sobreavisoTotalMin,
                'sobreaviso_total_fmt' => $this->formatMinutes($sobreavisoTotalMin),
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

        $manualMin = $this->resolveOptionalHoursInput(
            $payload['total_horas_manual_min'] ?? null,
            $payload['total_horas_manual'] ?? null,
            'Total de horas manual'
        );

        $manualSobreavisoMin = $this->resolveOptionalHoursInput(
            $payload['total_sobreaviso_manual_min'] ?? null,
            $payload['total_sobreaviso_manual'] ?? null,
            'Total de sobreaviso manual'
        );

        $carrySobreaviso = filter_var($payload['carry_over_sobreaviso'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $carrySobreavisoMin = 0;
        if ($carrySobreaviso === 1) {
            $parsedCarry = $this->resolveOptionalHoursInput(
                $payload['carry_over_sobreaviso_min'] ?? null,
                $payload['carry_over_sobreaviso_horas'] ?? null,
                'Horas de sobreaviso para o próximo ciclo'
            );
            $carrySobreavisoMin = $parsedCarry ?? 0;
        }

        $carryHe = filter_var($payload['carry_over_he'] ?? false, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $carryHeMin = 0;
        if ($carryHe === 1) {
            $parsedCarryHe = $this->resolveOptionalHoursInput(
                $payload['carry_over_he_min'] ?? null,
                $payload['carry_over_he_horas'] ?? null,
                'Horas extras para o próximo ciclo'
            );
            $carryHeMin = $parsedCarryHe ?? 0;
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
            'total_sobreaviso_manual_min' => $manualSobreavisoMin,
            'carry_over_sobreaviso' => $carrySobreaviso,
            'carry_over_sobreaviso_min' => $carrySobreavisoMin,
            'carry_over_he' => $carryHe,
            'carry_over_he_min' => $carryHeMin,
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

    public function deleteControleLinha(int $colaboradorId, string $competencia, ?string $username = null): bool
    {
        if ($colaboradorId <= 0) {
            throw new InvalidArgumentException('Colaborador é obrigatório.');
        }

        $competencia = trim($competencia);
        $this->resolveCompetenciaRange($competencia);

        return $this->repository->hideControleCompetencia($colaboradorId, $competencia, $username);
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
        if ($colaboradorIds === []) {
            $colaboradorIds = $this->matchColaboradorIdsFromText(
                $normalized['colaboradores_texto'],
                $this->repository->listColaboradoresOptions()
            );
        }

        return $this->repository->saveEscala($normalized, $colaboradorIds);
    }

    public function updateEscala(int $id, array $payload): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID da escala é obrigatório.');
        }

        $normalized = $this->validateEscalaPayload($payload);
        $colaboradorIds = $this->normalizeColaboradorIds($payload['colaborador_ids'] ?? []);
        if ($colaboradorIds === []) {
            $colaboradorIds = $this->matchColaboradorIdsFromText(
                $normalized['colaboradores_texto'],
                $this->repository->listColaboradoresOptions()
            );
        }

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
        if ($normalized['colaborador_id'] === null) {
            $matched = $this->matchColaboradorIdsFromText(
                $normalized['colaborador_nome'],
                $this->repository->listColaboradoresOptions()
            );
            $normalized['colaborador_id'] = $matched[0] ?? null;
        }

        return $this->repository->savePlantaoEspecial($normalized);
    }

    public function updatePlantaoEspecial(int $id, array $payload): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('ID do plantão especial é obrigatório.');
        }

        $normalized = $this->validatePlantaoEspecialPayload($payload);
        if ($normalized['colaborador_id'] === null) {
            $matched = $this->matchColaboradorIdsFromText(
                $normalized['colaborador_nome'],
                $this->repository->listColaboradoresOptions()
            );
            $normalized['colaborador_id'] = $matched[0] ?? null;
        }

        return $this->repository->updatePlantaoEspecial($id, $normalized);
    }

    public function importEscalasBatch(array $payload, ?int $userId = null): array
    {
        $colaboradores = $this->repository->listColaboradoresOptions();
        $escalasInseridas = 0;
        $escalasIgnoradas = 0;
        $especiaisInseridos = 0;
        $especiaisIgnorados = 0;

        foreach (['clima', 'chiller'] as $defaultTipo) {
            $items = is_array($payload[$defaultTipo] ?? null) ? $payload[$defaultTipo] : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $item['tipo'] = $item['tipo'] ?? $defaultTipo;
                $normalized = $this->validateEscalaPayload($item);
                $normalized['created_by'] = $userId;

                if ($this->repository->findEscalaDuplicate(
                    $normalized['tipo'],
                    $normalized['data_inicio'],
                    $normalized['data_fim'],
                    $normalized['colaboradores_texto']
                )) {
                    $escalasIgnoradas++;
                    continue;
                }

                $colaboradorIds = $this->normalizeColaboradorIds($item['colaborador_ids'] ?? []);
                if ($colaboradorIds === []) {
                    $colaboradorIds = $this->matchColaboradorIdsFromText(
                        $normalized['colaboradores_texto'],
                        $colaboradores
                    );
                }

                $this->repository->saveEscala($normalized, $colaboradorIds);
                $escalasInseridas++;
            }
        }

        $especialItems = is_array($payload['especial'] ?? null) ? $payload['especial'] : [];
        foreach ($especialItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $normalized = $this->validatePlantaoEspecialPayload($item);
            $normalized['created_by'] = $userId;

            if ($this->repository->findPlantaoEspecialDuplicate(
                $normalized['data'],
                $normalized['horario_inicio'],
                $normalized['horario_fim'],
                $normalized['colaborador_nome']
            )) {
                $especiaisIgnorados++;
                continue;
            }

            if ($normalized['colaborador_id'] === null) {
                $matched = $this->matchColaboradorIdsFromText($normalized['colaborador_nome'], $colaboradores);
                $normalized['colaborador_id'] = $matched[0] ?? null;
            }

            $this->repository->savePlantaoEspecial($normalized);
            $especiaisInseridos++;
        }

        return [
            'escalas_inseridas' => $escalasInseridas,
            'escalas_ignoradas' => $escalasIgnoradas,
            'especiais_inseridos' => $especiaisInseridos,
            'especiais_ignorados' => $especiaisIgnorados,
        ];
    }

    public function exportEscalasXlsx(array $filters = []): array
    {
        $escalas = $this->getEscalas($filters);
        if (empty($escalas['clima']) && empty($escalas['especial']) && empty($escalas['chiller'])) {
            return [
                'success' => false,
                'message' => 'Nenhuma escala encontrada para exportar.',
                'code' => 404,
            ];
        }

        if (!is_file($this->pythonExporterPath) || !is_readable($this->pythonExporterPath)) {
            return [
                'success' => false,
                'message' => 'Exportador Excel não encontrado no servidor.',
                'code' => 500,
            ];
        }

        $tempDir = sys_get_temp_dir() . '/rubble_plantao_export';
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }

        $token = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
        $inputJsonPath = $tempDir . '/plantao_' . $token . '.json';
        $outputXlsxPath = $tempDir . '/escala_plantao_' . $token . '.xlsx';

        try {
            $jsonPayload = json_encode($escalas, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (file_put_contents($inputJsonPath, $jsonPayload) === false) {
                return [
                    'success' => false,
                    'message' => 'Falha ao preparar dados para exportação.',
                    'code' => 500,
                ];
            }

            $cmd = sprintf(
                'python3 %s --input %s --output %s 2>&1',
                escapeshellarg($this->pythonExporterPath),
                escapeshellarg($inputJsonPath),
                escapeshellarg($outputXlsxPath)
            );
            $outputLines = [];
            $returnCode = 0;
            exec($cmd, $outputLines, $returnCode);

            if ($returnCode !== 0 || !is_file($outputXlsxPath)) {
                return [
                    'success' => false,
                    'message' => 'Falha ao gerar planilha Excel: ' . implode(' ', $outputLines),
                    'code' => 500,
                ];
            }

            return [
                'success' => true,
                'output_path' => $outputXlsxPath,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Erro ao exportar planilha Excel.',
                'code' => 500,
            ];
        } finally {
            @unlink($inputJsonPath);
        }
    }

    public function matchColaboradorIdsFromText(string $text, array $colaboradores): array
    {
        $rawText = trim($text);
        if ($rawText === '' || $colaboradores === []) {
            return [];
        }

        $indexed = [];
        foreach ($colaboradores as $c) {
            $id = (int) ($c['id'] ?? $c['colaborador_id'] ?? 0);
            $nomeNorm = $this->normalizePersonName((string) ($c['nome'] ?? ''));
            if ($id > 0 && $nomeNorm !== '') {
                $indexed[] = [
                    'id' => $id,
                    'nome' => $nomeNorm,
                    'words' => array_values(array_filter(explode(' ', $nomeNorm))),
                ];
            }
        }

        $segments = preg_split('/\s*[\/,+&]+\s*|\s+-\s+|\s+e\s+/iu', $rawText) ?: [];
        $matchedIds = [];

        foreach ($segments as $segment) {
            $segNorm = $this->normalizePersonName($segment);
            if ($segNorm === '' || mb_strlen($segNorm) < 2) {
                continue;
            }

            $segWords = array_values(array_filter(explode(' ', $segNorm)));
            $bestScore = 0;
            $bestId = null;

            foreach ($indexed as $cand) {
                $score = 0;
                if ($cand['nome'] === $segNorm) {
                    $score = 100;
                } elseif (count($segWords) >= 2 && $this->allWordsInList($segWords, $cand['words'])) {
                    $score = 70 + count($segWords);
                } elseif (count($segWords) === 1 && in_array($segWords[0], $cand['words'], true)) {
                    $score = ($cand['words'][0] === $segWords[0]) ? 55 : 50;
                }

                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestId = $cand['id'];
                }
            }

            if ($bestId !== null) {
                $matchedIds[] = $bestId;
            }
        }

        return array_values(array_unique($matchedIds));
    }

    private function allWordsInList(array $needleWords, array $haystackWords): bool
    {
        foreach ($needleWords as $w) {
            if (!in_array($w, $haystackWords, true)) {
                return false;
            }
        }
        return true;
    }

    private function normalizePersonName(string $name): string
    {
        $map = [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ã' => 'a', 'Ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Õ' => 'o', 'Ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
            'ç' => 'c', 'Ç' => 'c',
        ];
        $plain = strtolower(strtr(trim($name), $map));
        return preg_replace('/\s+/', ' ', $plain) ?? '';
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

    private function resolveOptionalHoursInput(mixed $rawMin, mixed $rawHhmm, string $fieldLabel): ?int
    {
        if ($rawMin !== null && $rawMin !== '') {
            $min = (int) $rawMin;
            if ($min < 0) {
                throw new InvalidArgumentException("{$fieldLabel} não pode ser negativo.");
            }
            return $min;
        }

        $str = trim((string) ($rawHhmm ?? ''));
        if ($str === '') {
            return null;
        }

        if (!preg_match('/^\d{1,4}:[0-5]\d$/', $str)) {
            throw new InvalidArgumentException("{$fieldLabel} inválido. Utilize o formato HH:MM.");
        }

        return $this->parseHoursToMinutes($str);
    }

    private function calculateEspecialDurationMinutes(string $inicio, string $fim): int
    {
        if (!preg_match('/^(\d{2}):(\d{2})/', trim($inicio), $mIni) || !preg_match('/^(\d{2}):(\d{2})/', trim($fim), $mFim)) {
            return 0;
        }
        $startMin = ((int) $mIni[1] * 60) + (int) $mIni[2];
        $endMin = ((int) $mFim[1] * 60) + (int) $mFim[2];
        if ($endMin <= $startMin) {
            return (1440 - $startMin) + $endMin;
        }
        return $endMin - $startMin;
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
