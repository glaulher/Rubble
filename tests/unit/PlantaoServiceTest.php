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

    public function testResolveCompetenciaRangeCalculatesCycle16To15(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $dec = $service->resolveCompetenciaRange('2026-12');
        $this->assertSame('2026-11-16', $dec['inicio']);
        $this->assertSame('2026-12-15', $dec['fim']);

        $jan = $service->resolveCompetenciaRange('2026-01');
        $this->assertSame('2025-12-16', $jan['inicio']);
        $this->assertSame('2026-01-15', $jan['fim']);
    }

    public function testResolveCompetenciaRangeThrowsForInvalidFormat(): void
    {
        $service = new PlantaoService($this->createMockRepo());

        $this->expectException(InvalidArgumentException::class);
        $service->resolveCompetenciaRange('2026-13');
    }

    public function testGetControleDeduplicatesSobreavisoDaysAndAppliesManualOverrides(): void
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
                'he_calculada_min' => 150,
                'total_horas_manual_min' => null,
                'total_sobreaviso_manual' => null,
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
                'he_calculada_min' => 60,
                'total_horas_manual_min' => 240,
                'total_sobreaviso_manual' => '5.00',
                'lancado' => 1,
                'data_lancamento' => '2026-12-16',
                'data_prevista_pagamento' => '2026-12-30',
                'observacao' => 'Ajustado conforme folha',
                'updated_by' => 'admin',
            ],
        ]);

        // Colaborador 1 possui:
        // - anotacao: 2026-11-23
        // - escala clima: 2026-11-23 a 2026-11-25 (3 dias: 23, 24, 25) + escala parcial 2026-12-14 a 2026-12-21 (no ciclo 2026-12 conta apenas 14 e 15)
        // - especial: 2026-11-24
        // Dias distintos esperados no ciclo 2026-11-16..2026-12-15: 23, 24, 25, 14, 15 = 5 dias
        $repo->method('listSobreavisoAnotacaoDias')->willReturn([
            ['colaborador_id' => 1, 'data' => '2026-11-23'],
        ]);
        $repo->method('listEscalasColaboradoresInRange')->willReturn([
            ['colaborador_id' => 1, 'data_inicio' => '2026-11-23', 'data_fim' => '2026-11-25'],
            ['colaborador_id' => 1, 'data_inicio' => '2026-12-14', 'data_fim' => '2026-12-21'],
        ]);
        $repo->method('listPlantaoEspecialColaboradoresInRange')->willReturn([
            ['colaborador_id' => 1, 'data' => '2026-11-24'],
        ]);
        $repo->method('listCentrosDeCustoOptions')->willReturn(['3010', '3020']);

        $service = new PlantaoService($repo);
        $result = $service->getControle('2026-12', []);

        $this->assertSame('2026-12', $result['competencia']);
        $this->assertSame('2026-11-16', $result['periodo']['inicio']);
        $this->assertSame('2026-12-15', $result['periodo']['fim']);
        $this->assertSame(['3010', '3020'], $result['centros_de_custo']);

        $rows = $result['dados'];
        $this->assertCount(2, $rows);

        $this->assertSame('02:30', $rows[0]['he_calculada_fmt']);
        $this->assertSame(150, $rows[0]['total_horas_efetivo_min']);
        $this->assertSame('02:30', $rows[0]['total_horas_efetivo_fmt']);
        $this->assertSame(5, $rows[0]['sobreaviso_calculado']);
        $this->assertSame(5.0, $rows[0]['sobreaviso_efetivo']);
        $this->assertFalse($rows[0]['lancado']);

        $this->assertSame('01:00', $rows[1]['he_calculada_fmt']);
        $this->assertSame(240, $rows[1]['total_horas_efetivo_min']);
        $this->assertSame('04:00', $rows[1]['total_horas_efetivo_fmt']);
        $this->assertSame(0, $rows[1]['sobreaviso_calculado']);
        $this->assertSame(5.0, $rows[1]['sobreaviso_efetivo']);
        $this->assertTrue($rows[1]['lancado']);

        $this->assertSame(2, $result['kpis']['total_colaboradores']);
        $this->assertSame(1, $result['kpis']['pendentes']);
        $this->assertSame(1, $result['kpis']['lancados']);
        $this->assertSame(390, $result['kpis']['he_total_min']);
        $this->assertSame('06:30', $result['kpis']['he_total']);
        $this->assertSame(10.0, $result['kpis']['sobreaviso_total']);
    }

    public function testSaveControleLancamentoNormalizesAndBackfillsEmptyCc(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('upsertControleLancamento')
            ->with($this->callback(function (array $data): bool {
                return $data['colaborador_id'] === 7
                    && $data['competencia'] === '2026-12'
                    && $data['cc'] === '3010'
                    && $data['total_horas_manual_min'] === 225
                    && $data['total_sobreaviso_manual'] === 4.5
                    && $data['lancado'] === 1
                    && $data['data_lancamento'] === '2026-12-16'
                    && $data['data_prevista_pagamento'] === '2026-12-30'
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
            'total_sobreaviso_manual' => '4.5',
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
}
