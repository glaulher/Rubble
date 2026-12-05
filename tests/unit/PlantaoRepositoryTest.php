<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PlantaoRepository;
use App\Api\Repositories\PontoRepository;
use App\Api\Repositories\TeamRepository;
use App\Config\Database;
use PHPUnit\Framework\TestCase;

class PlantaoRepositoryTest extends TestCase
{
    private PlantaoRepository $plantaoRepo;
    private PontoRepository $pontoRepo;
    private TeamRepository $teamRepo;

    private array $createdColaboradorIds = [];
    private array $createdTeamIds = [];
    private array $createdEscalaIds = [];
    private array $createdEspecialIds = [];
    private array $createdCcValues = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->plantaoRepo = new PlantaoRepository();
        $this->pontoRepo = new PontoRepository();
        $this->teamRepo = new TeamRepository();
    }

    protected function tearDown(): void
    {
        $conn = Database::connect();

        foreach ($this->createdEscalaIds as $id) {
            $stmt = $conn->prepare('DELETE FROM plantao_escalas WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }

        foreach ($this->createdEspecialIds as $id) {
            $stmt = $conn->prepare('DELETE FROM plantao_especial WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }

        foreach ($this->createdColaboradorIds as $id) {
            $stmt = $conn->prepare('DELETE FROM ponto_colaboradores WHERE id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->close();
        }

        foreach ($this->createdTeamIds as $id) {
            $this->teamRepo->delete((int) $id);
        }

        foreach ($this->createdCcValues as $val) {
            $stmt = $conn->prepare('DELETE FROM inventario_cc_options WHERE valor = ?');
            $stmt->bind_param('s', $val);
            $stmt->execute();
            $stmt->close();
        }

        parent::tearDown();
    }

    public function testTeamRepositoryPersistsAndReturnsContato(): void
    {
        $teamName = 'Equipe Teste Plantao ' . uniqid();
        $teamId = $this->teamRepo->save([
            'nome' => $teamName,
            'tecnico' => 'Técnico A / Técnico B',
            'contato' => '11 99999-0001',
            'ativo' => 1,
        ]);
        $this->createdTeamIds[] = $teamId;

        $found = $this->teamRepo->findById($teamId);
        $this->assertNotNull($found);
        $this->assertSame('11 99999-0001', $found['contato']);

        $this->teamRepo->update($teamId, [
            'nome' => $teamName,
            'tecnico' => 'Técnico A / Técnico B',
            'contato' => '11 98888-0002',
            'ativo' => 1,
        ]);

        $updated = $this->teamRepo->findById($teamId);
        $this->assertSame('11 98888-0002', $updated['contato']);
    }

    public function testControleHeSobreavisoCarryOverAndHideFlowInDb(): void
    {
        $suffix = uniqid();
        $colabId = $this->pontoRepo->upsertColaborador([
            'matricula' => 'PLT_' . $suffix,
            'nome' => 'Colaborador Plantao ' . $suffix,
            'cc' => 'CC_PLT_' . $suffix,
            'funcao' => 'Técnico HVAC',
            'turno' => 'Comercial',
        ]);
        $this->createdColaboradorIds[] = $colabId;

        $conn = Database::connect();
        $ccOpt = 'CC_INV_' . $suffix;
        $this->createdCcValues[] = $ccOpt;
        $stmtCc = $conn->prepare('INSERT INTO inventario_cc_options (valor) VALUES (?)');
        $stmtCc->bind_param('s', $ccOpt);
        $stmtCc->execute();
        $stmtCc->close();

        // Registro dentro do ciclo 2026-12 (2026-11-16 a 2026-12-15) e fora do ciclo
        $this->pontoRepo->upsertRegistro([
            'colaborador_id' => $colabId,
            'data' => '2026-11-25',
            'he' => '02:00',
            'he_min' => 120,
        ]);
        $this->pontoRepo->upsertRegistro([
            'colaborador_id' => $colabId,
            'data' => '2026-12-20',
            'he' => '05:00',
            'he_min' => 300,
        ]);

        $ccs = $this->plantaoRepo->listCentrosDeCustoOptions();
        $this->assertContains('CC_PLT_' . $suffix, $ccs);
        $this->assertContains($ccOpt, $ccs);

        $rows = $this->plantaoRepo->listControleByCompetencia('2026-12', '2026-11', '2026-11-16', '2026-12-15', [
            'busca' => $suffix,
        ]);
        $this->assertCount(1, $rows);
        $this->assertSame(120, (int) $rows[0]['he_calculada_min']);

        // Salvar lançamento em 2026-12 com ajuste manual 20:00 e carry-over de 20:00 (1200 min)
        $ok = $this->plantaoRepo->upsertControleLancamento([
            'colaborador_id' => $colabId,
            'competencia' => '2026-12',
            'cc' => $ccOpt,
            'total_horas_manual_min' => 180,
            'total_sobreaviso_manual_min' => 1200,
            'carry_over_sobreaviso' => 1,
            'carry_over_sobreaviso_min' => 1200,
            'carry_over_he' => 1,
            'carry_over_he_min' => 60,
            'lancado' => 1,
            'data_lancamento' => '2026-12-16',
            'data_prevista_pagamento' => '2026-12-30',
            'observacao' => 'Lançado com sobra para janeiro',
            'updated_by' => 'tester',
        ]);
        $this->assertTrue($ok);

        // Próximo ciclo (2027-01) deve receber prev_carry_over_* vindo de 2026-12
        $nextRows = $this->plantaoRepo->listControleByCompetencia('2027-01', '2026-12', '2026-12-16', '2027-01-15', [
            'busca' => $suffix,
        ]);
        $this->assertCount(1, $nextRows);
        $this->assertSame(1, (int) $nextRows[0]['prev_carry_over_sobreaviso']);
        $this->assertSame(1200, (int) $nextRows[0]['prev_carry_over_sobreaviso_min']);
        $this->assertSame(1, (int) $nextRows[0]['prev_carry_over_he']);
        $this->assertSame(60, (int) $nextRows[0]['prev_carry_over_he_min']);

        // Ocultar (deletar linha apenas na competência 2026-12)
        $this->assertTrue($this->plantaoRepo->hideControleCompetencia($colabId, '2026-12', 'admin'));
        $afterHide = $this->plantaoRepo->listControleByCompetencia('2026-12', '2026-11', '2026-11-16', '2026-12-15', [
            'busca' => $suffix,
        ]);
        $this->assertCount(0, $afterHide);

        // Registro histórico em ponto_colaboradores/ponto_registros preservado para Gestão de Horas
        $this->assertNotNull($this->pontoRepo->findColaboradorByMatricula('PLT_' . $suffix));
    }

    public function testEscalaAndEspecialCrudWithLinkedColaboradores(): void
    {
        $suffix = uniqid();
        $colabId = $this->pontoRepo->upsertColaborador([
            'matricula' => 'ESC_' . $suffix,
            'nome' => 'Plantonista ' . $suffix,
            'cc' => '3010',
        ]);
        $this->createdColaboradorIds[] = $colabId;

        $escalaId = $this->plantaoRepo->saveEscala([
            'tipo' => 'clima',
            'periodo_label' => 'Segunda - Segunda',
            'data_inicio' => '2026-11-23',
            'data_fim' => '2026-11-30',
            'equipe_id' => null,
            'colaboradores_texto' => 'Plantonista ' . $suffix,
            'contato_equipe' => '11 99429-9597',
            'created_by' => null,
        ], [$colabId]);
        $this->createdEscalaIds[] = $escalaId;
        $this->assertGreaterThan(0, $escalaId);

        $linked = $this->plantaoRepo->listEscalasColaboradoresInRange('2026-11-16', '2026-12-15');
        $foundLink = array_filter($linked, fn (array $r): bool => (int) $r['colaborador_id'] === $colabId);
        $this->assertNotEmpty($foundLink);

        $escalas = $this->plantaoRepo->listEscalas('clima', '2026-11-01', '2026-12-31');
        $foundEscala = array_values(array_filter($escalas, fn (array $e): bool => (int) $e['id'] === $escalaId));
        $this->assertCount(1, $foundEscala);
        $this->assertSame([$colabId], $foundEscala[0]['colaborador_ids']);

        $especialId = $this->plantaoRepo->savePlantaoEspecial([
            'data' => '2026-12-24',
            'horario_inicio' => '17:49:00',
            'horario_fim' => '23:59:00',
            'colaborador_id' => $colabId,
            'colaborador_nome' => 'Plantonista ' . $suffix,
            'observacao' => 'Véspera Natal',
            'created_by' => null,
        ]);
        $this->createdEspecialIds[] = $especialId;

        $especiais = $this->plantaoRepo->listPlantaoEspecial('2026-12-01', '2026-12-31');
        $foundEspecial = array_values(array_filter($especiais, fn (array $e): bool => (int) $e['id'] === $especialId));
        $this->assertCount(1, $foundEspecial);
        $this->assertSame('2026-12-24', $foundEspecial[0]['data']);

        $this->assertTrue($this->plantaoRepo->findEscalaDuplicate('clima', '2026-11-23', '2026-11-30', 'Plantonista ' . $suffix));
        $this->assertFalse($this->plantaoRepo->findEscalaDuplicate('chiller', '2026-11-23', '2026-11-30', 'Plantonista ' . $suffix));
        $this->assertTrue($this->plantaoRepo->findPlantaoEspecialDuplicate('2026-12-24', '17:49:00', '23:59:00', 'Plantonista ' . $suffix));
        $this->assertFalse($this->plantaoRepo->findPlantaoEspecialDuplicate('2026-12-25', '17:49:00', '23:59:00', 'Plantonista ' . $suffix));
    }
}
