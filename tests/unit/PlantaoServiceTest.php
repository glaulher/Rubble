<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PlantaoRepository;
use App\Api\Services\PlantaoService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PlantaoServiceTest extends TestCase
{
    private function createMockRepo(): PlantaoRepository
    {
        return $this->createMock(PlantaoRepository::class);
    }

    public function testResolveCompetenciaRangeAndSelectableCycles(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $dec = $service->resolveCompetenciaRange('2026-12');
        $this->assertSame('2026-11-16', $dec['inicio']);
        $this->assertSame('2026-12-15', $dec['fim']);

        $jan = $service->resolveCompetenciaRange('2026-01');
        $this->assertSame('2025-12-16', $jan['inicio']);
        $this->assertSame('2026-01-15', $jan['fim']);

        $fullMonth = $service->resolveCycleRange('2024-02', '01_31');
        $this->assertSame('2024-02-01', $fullMonth['inicio']);
        $this->assertSame('2024-02-29', $fullMonth['fim']);
        $this->assertSame('01_31', $fullMonth['tipo_ciclo']);

        $cycle2120 = $service->resolveCycleRange('2026-12', '21_20');
        $this->assertSame('2026-11-21', $cycle2120['inicio']);
        $this->assertSame('2026-12-20', $cycle2120['fim']);

        $custom = $service->resolveCycleRange('2026-12', 'custom', '2026-12-01', '2026-12-10');
        $this->assertSame('2026-12-01', $custom['inicio']);
        $this->assertSame('2026-12-10', $custom['fim']);
        $this->assertSame('custom', $custom['tipo_ciclo']);
    }

    public function testResolveCompetenciaRangeThrowsForInvalidFormatOrCustomRange(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $this->expectException(InvalidArgumentException::class);
        $service->resolveCycleRange('2026-12', 'custom', '2026-12-15', '2026-12-10');
    }

    public function testGetControleComputesSobreavisoInHoursWithCalloutDeductionAndCarryOver(): void
    {
        $repo = $this->createMockRepo();

        $repo->method('listControleByCompetencia')->willReturn([
            [
                'colaborador_id' => 1,
                'matricula' => '000101',
                'nome' => 'José Agnaldo',
                'cc' => '3010',
                'cc_cadastro' => '3010',
                'cc_lancamento' => null,
                'funcao' => 'Técnico Clima',
                'turno' => 'Comercial',
                'he_calculada_min' => 180,
                'total_horas_manual_min' => null,
                'total_sobreaviso_manual' => null,
                'total_sobreaviso_manual_min' => null,
                'carry_over_sobreaviso' => 0,
                'carry_over_sobreaviso_min' => 0,
                'carry_over_he' => 0,
                'carry_over_he_min' => 0,
                'prev_carry_over_sobreaviso' => 1,
                'prev_carry_over_sobreaviso_min' => 1200, // 20:00 do ciclo anterior
                'prev_carry_over_he' => 1,
                'prev_carry_over_he_min' => 60, // 01:00 de H.E. do ciclo anterior
                'lancado' => 0,
                'data_lancamento' => null,
                'data_prevista_pagamento' => null,
                'observacao' => null,
                'updated_by' => null,
            ],
            [
                'colaborador_id' => 2,
                'matricula' => '000102',
                'nome' => 'Raphael Silva',
                'cc' => '3020',
                'cc_cadastro' => '3020',
                'cc_lancamento' => '3020',
                'funcao' => 'Técnico Chiller',
                'turno' => 'Comercial',
                'he_calculada_min' => 0,
                'total_horas_manual_min' => null,
                'total_sobreaviso_manual' => null,
                'total_sobreaviso_manual_min' => 1200, // Ajustado manualmente para 20:00
                'carry_over_sobreaviso' => 1,
                'carry_over_sobreaviso_min' => 1200, // 20:00 deixadas para o próximo ciclo
                'carry_over_he' => 0,
                'carry_over_he_min' => 0,
                'prev_carry_over_sobreaviso' => 0,
                'prev_carry_over_sobreaviso_min' => 0,
                'prev_carry_over_he' => 0,
                'prev_carry_over_he_min' => 0,
                'lancado' => 1,
                'data_lancamento' => '2026-12-16',
                'data_prevista_pagamento' => '2026-12-30',
                'observacao' => 'Deixado 20h para próximo ciclo',
                'updated_by' => 'admin',
            ],
        ]);

        // Colaborador 1:
        // - 2026-11-23 (Segunda, dia útil = 960 min) em anotacao e escala (deduplicado), acionado com 180 min -> 780 min (13:00) sobreaviso
        // - 2026-11-28 (Sábado = 1440 min) em escala, 0 min acionamento -> 1440 min (24:00) sobreaviso
        // - 2026-12-08 (Terça) plantão especial 17:49 a 23:59 = 370 min (06:10), 0 acionamento -> 370 min
        // Total sobreaviso período = 780 + 1440 + 370 = 2590 min (43:10) + 1200 min anterior = 3790 min (63:10)
        // Total HE período = 180 min + 60 min anterior = 240 min (04:00)
        // Colaborador 2:
        // - 2026-12-07 (Segunda = 960) + 2026-12-12 (Sábado = 1440) = 2400 min (40:00) automático -> efetivo manual = 1200 min (20:00)
        $repo->method('listSobreavisoAnotacaoDias')->willReturn([
            ['colaborador_id' => 1, 'data' => '2026-11-23'],
        ]);
        $repo->method('listEscalasColaboradoresInRange')->willReturn([
            ['colaborador_id' => 1, 'data_inicio' => '2026-11-23', 'data_fim' => '2026-11-23'],
            ['colaborador_id' => 1, 'data_inicio' => '2026-11-28', 'data_fim' => '2026-11-28'],
            ['colaborador_id' => 2, 'data_inicio' => '2026-12-07', 'data_fim' => '2026-12-07'],
            ['colaborador_id' => 2, 'data_inicio' => '2026-12-12', 'data_fim' => '2026-12-12'],
        ]);
        $repo->method('listPlantaoEspecialColaboradoresInRange')->willReturn([
            ['colaborador_id' => 1, 'data' => '2026-12-08', 'horario_inicio' => '17:49:00', 'horario_fim' => '23:59:00'],
        ]);
        $repo->method('listHePorDiaInRange')->willReturn([
            ['colaborador_id' => 1, 'data' => '2026-11-23', 'he_min' => 180],
        ]);
        $repo->method('listCentrosDeCustoOptions')->willReturn(['3010', '3020']);

        $service = new PlantaoService($repo);
        $result = $service->getControle('2026-12', []);

        $rows = $result['dados'];
        $this->assertCount(2, $rows);

        $this->assertSame('03:00', $rows[0]['he_periodo_fmt']);
        $this->assertSame('01:00', $rows[0]['he_anterior_fmt']);
        $this->assertSame('04:00', $rows[0]['he_calculada_fmt']);
        $this->assertSame('04:00', $rows[0]['total_horas_efetivo_fmt']);

        $this->assertSame(2590, $rows[0]['sobreaviso_periodo_min']);
        $this->assertSame(1200, $rows[0]['sobreaviso_anterior_min']);
        $this->assertSame(3790, $rows[0]['sobreaviso_calculado_min']);
        $this->assertSame('63:10', $rows[0]['sobreaviso_calculado_fmt']);
        $this->assertSame('63:10', $rows[0]['sobreaviso_efetivo_fmt']);

        $this->assertSame(2400, $rows[1]['sobreaviso_calculado_min']);
        $this->assertSame('40:00', $rows[1]['sobreaviso_calculado_fmt']);
        $this->assertSame(1200, $rows[1]['sobreaviso_efetivo_min']);
        $this->assertSame('20:00', $rows[1]['sobreaviso_efetivo_fmt']);
        $this->assertTrue($rows[1]['carry_over_sobreaviso']);
        $this->assertSame('20:00', $rows[1]['carry_over_sobreaviso_fmt']);

        $this->assertSame(240, $result['kpis']['he_total_min']);
        $this->assertSame('04:00', $result['kpis']['he_total']);
        $this->assertSame(4990, $result['kpis']['sobreaviso_total_min']);
        $this->assertSame('83:10', $result['kpis']['sobreaviso_total_fmt']);
    }

    public function testSaveControleLancamentoNormalizesSobreavisoHorasCarryOverAndBackfillsEmptyCc(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('upsertControleLancamento')
            ->with($this->callback(function (array $data): bool {
                return $data['colaborador_id'] === 7
                    && $data['competencia'] === '2026-12'
                    && $data['cc'] === '3010'
                    && $data['total_horas_manual_min'] === 225
                    && $data['total_sobreaviso_manual_min'] === 1200
                    && $data['carry_over_sobreaviso'] === 1
                    && $data['carry_over_sobreaviso_min'] === 1200
                    && $data['carry_over_he'] === 1
                    && $data['carry_over_he_min'] === 90
                    && $data['lancado'] === 1
                    && $data['updated_by'] === 'coordenador1';
            }))
            ->willReturn(true);

        $repo->expects($this->once())
            ->method('fillColaboradorCcIfEmpty')
            ->with(7, '3010');

        $service = new PlantaoService($repo);
        $saved = $service->saveControleLancamento([
            'colaborador_id' => 7,
            'competencia' => '2026-12',
            'cc' => '3010',
            'total_horas_manual' => '03:45',
            'total_sobreaviso_manual' => '20:00',
            'carry_over_sobreaviso' => true,
            'carry_over_sobreaviso_horas' => '20:00',
            'carry_over_he' => true,
            'carry_over_he_horas' => '01:30',
            'lancado' => true,
            'data_lancamento' => '2026-12-16',
            'data_prevista_pagamento' => '2026-12-30',
            'observacao' => 'Fechado',
        ], 'coordenador1');

        $this->assertTrue($saved);
    }

    public function testSaveControleLancamentoRejectsInvalidDate(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $this->expectException(InvalidArgumentException::class);
        $service->saveControleLancamento([
            'colaborador_id' => 7,
            'competencia' => '2026-12',
            'data_lancamento' => '16/12/2026',
        ], 'admin');
    }

    public function testDeleteControleLinhaDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('hideControleCompetencia')
            ->with(7, '2026-12', 'admin')
            ->willReturn(true);

        $service = new PlantaoService($repo);
        $this->assertTrue($service->deleteControleLinha(7, '2026-12', 'admin'));
    }

    public function testSaveEscalaAutoComputesPeriodoLabelAndValidatesRange(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('saveEscala')
            ->with(
                $this->callback(function (array $data): bool {
                    return $data['tipo'] === 'chiller'
                        && $data['periodo_label'] === 'Sexta - Segunda'
                        && $data['data_inicio'] === '2026-11-27'
                        && $data['data_fim'] === '2026-11-30'
                        && $data['colaboradores_texto'] === 'Leander / Roberto'
                        && $data['contato_equipe'] === '11 97615-7803';
                }),
                [10, 11]
            )
            ->willReturn(42);

        $service = new PlantaoService($repo);
        $id = $service->saveEscala([
            'tipo' => 'chiller',
            'data_inicio' => '2026-11-27',
            'data_fim' => '2026-11-30',
            'colaboradores_texto' => 'Leander / Roberto',
            'contato_equipe' => '11 97615-7803',
            'colaborador_ids' => ['10', '11', '10'],
        ], 1);

        $this->assertSame(42, $id);
    }

    public function testSaveEscalaThrowsWhenEndDateBeforeStartDate(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $this->expectException(InvalidArgumentException::class);
        $service->saveEscala([
            'tipo' => 'clima',
            'data_inicio' => '2026-11-30',
            'data_fim' => '2026-11-23',
            'colaboradores_texto' => 'José / Vinícius',
        ], 1);
    }

    public function testSavePlantaoEspecialValidatesAndSaves(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('savePlantaoEspecial')
            ->with($this->callback(function (array $data): bool {
                return $data['data'] === '2026-12-24'
                    && $data['horario_inicio'] === '17:49:00'
                    && $data['horario_fim'] === '23:59:00'
                    && $data['colaborador_id'] === 5
                    && $data['colaborador_nome'] === 'Raphael';
            }))
            ->willReturn(15);

        $service = new PlantaoService($repo);
        $id = $service->savePlantaoEspecial([
            'data' => '2026-12-24',
            'horario_inicio' => '17:49',
            'horario_fim' => '23:59',
            'colaborador_id' => 5,
            'colaborador_nome' => 'Raphael',
        ], 1);

        $this->assertSame(15, $id);
    }

    public function testMatchColaboradorIdsFromTextMatchesAccentsCaseAndDistinguishesSimilarNames(): void
    {
        $service = new PlantaoService($this->createMockRepo());
        $colaboradores = [
            ['id' => 1, 'nome' => 'JOSE AGNALDO DA SILVA'],
            ['id' => 2, 'nome' => 'VINICIUS PEREIRA'],
            ['id' => 3, 'nome' => 'MAURO OLIVEIRA'],
            ['id' => 4, 'nome' => 'MAURO BATISTA SANTOS'],
            ['id' => 5, 'nome' => 'FABIO LANDIM'],
            ['id' => 6, 'nome' => 'RAPHAEL COSTA'],
        ];

        $this->assertSame([1, 2], $service->matchColaboradorIdsFromText('José Agnaldo / Vinícius', $colaboradores));
        $this->assertSame([4, 5], $service->matchColaboradorIdsFromText('Mauro Batista / Landim', $colaboradores));
        $this->assertSame([3], $service->matchColaboradorIdsFromText('Mauro Oliveira', $colaboradores));
        $this->assertSame([6], $service->matchColaboradorIdsFromText('Raphael', $colaboradores));
    }

    public function testGetControleResolvesUnlinkedEscalaAndEspecialByNameRetroactively(): void
    {
        $repo = $this->createMockRepo();

        $repo->method('listControleByCompetencia')->willReturn([
            [
                'colaborador_id' => 1,
                'matricula' => '101',
                'nome' => 'JOSE AGNALDO DA SILVA',
                'cc' => '3010',
                'cc_cadastro' => '3010',
                'cc_lancamento' => null,
                'funcao' => 'Técnico',
                'turno' => 'Comercial',
                'he_calculada_min' => 0,
                'total_horas_manual_min' => null,
                'total_sobreaviso_manual_min' => null,
                'carry_over_sobreaviso' => 0,
                'carry_over_sobreaviso_min' => 0,
                'carry_over_he' => 0,
                'carry_over_he_min' => 0,
                'prev_carry_over_sobreaviso' => 0,
                'prev_carry_over_sobreaviso_min' => 0,
                'prev_carry_over_he' => 0,
                'prev_carry_over_he_min' => 0,
                'lancado' => 0,
            ],
        ]);
        $repo->method('listSobreavisoAnotacaoDias')->willReturn([]);
        $repo->method('listEscalasColaboradoresInRange')->willReturn([]);
        $repo->method('listEscalas')->willReturn([
            [
                'id' => 77,
                'tipo' => 'clima',
                'data_inicio' => '2026-11-23', // Segunda (16:00)
                'data_fim' => '2026-11-23',
                'colaboradores_texto' => 'José Agnaldo / Vinícius',
                'colaborador_ids' => [], // Sem vínculo manual marcado!
            ],
        ]);
        $repo->method('listPlantaoEspecialColaboradoresInRange')->willReturn([]);
        $repo->method('listPlantaoEspecial')->willReturn([]);
        $repo->method('listHePorDiaInRange')->willReturn([]);
        $repo->method('listCentrosDeCustoOptions')->willReturn(['3010']);

        $service = new PlantaoService($repo);
        $result = $service->getControle('2026-12', []);

        $this->assertSame(960, $result['dados'][0]['sobreaviso_calculado_min']);
        $this->assertSame('16:00', $result['dados'][0]['sobreaviso_calculado_fmt']);
    }

    public function testImportEscalasBatchAutoLinksAndSkipsDuplicates(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('listColaboradoresOptions')->willReturn([
            ['id' => 1, 'nome' => 'JOSE AGNALDO'],
            ['id' => 2, 'nome' => 'VINICIUS SANTOS'],
            ['id' => 6, 'nome' => 'RAPHAEL'],
        ]);
        $repo->method('findEscalaDuplicate')->willReturnOnConsecutiveCalls(false, true);
        $repo->method('findPlantaoEspecialDuplicate')->willReturn(false);

        $repo->expects($this->once())
            ->method('saveEscala')
            ->with($this->anything(), [1, 2])
            ->willReturn(100);
        $repo->expects($this->once())
            ->method('savePlantaoEspecial')
            ->with($this->callback(fn (array $d): bool => $d['colaborador_id'] === 6))
            ->willReturn(200);

        $service = new PlantaoService($repo);
        $res = $service->importEscalasBatch([
            'clima' => [
                [
                    'tipo' => 'clima',
                    'periodo_label' => 'Segunda - Segunda',
                    'data_inicio' => '2026-11-23',
                    'data_fim' => '2026-11-30',
                    'colaboradores_texto' => 'José Agnaldo / Vinícius',
                    'contato_equipe' => '11 99429-9597',
                ],
                [
                    'tipo' => 'clima',
                    'periodo_label' => 'Segunda - Segunda',
                    'data_inicio' => '2026-11-30',
                    'data_fim' => '2026-12-07',
                    'colaboradores_texto' => 'Duplicada',
                    'contato_equipe' => '11 99999-9999',
                ],
            ],
            'especial' => [
                [
                    'data' => '2026-12-24',
                    'horario_inicio' => '17:49',
                    'horario_fim' => '23:59',
                    'colaborador_nome' => 'Raphael',
                ],
            ],
            'chiller' => [],
        ], 1);

        $this->assertSame(1, $res['escalas_inseridas']);
        $this->assertSame(1, $res['escalas_ignoradas']);
        $this->assertSame(1, $res['especiais_inseridos']);
    }
}
