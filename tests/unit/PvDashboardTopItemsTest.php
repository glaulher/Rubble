<?php

namespace Tests\Unit;

use App\Api\Repositories\PvDashboardRepository;
use App\Config\Database;
use mysqli;
use PHPUnit\Framework\TestCase;

class PvDashboardTopItemsTest extends TestCase
{
    private mysqli $conn;
    private PvDashboardRepository $repo;

    protected function setUp(): void
    {
        $this->conn = Database::connect();
        $this->conn->begin_transaction();
        $this->repo = new PvDashboardRepository();
    }

    protected function tearDown(): void
    {
        $this->conn->rollback();
    }

    private function insertTestPv(string $numeroPv, string $local, string $data, ?int $equipamentoId = null): int
    {
        if ($equipamentoId === null) {
            $stmt = $this->conn->prepare("INSERT INTO pv (numero_pv, data, ciclo, local) VALUES (?, ?, '2026-12', ?)");
            $stmt->bind_param('sss', $numeroPv, $data, $local);
        } else {
            $stmt = $this->conn->prepare("INSERT INTO pv (numero_pv, data, ciclo, local, equipamento_id) VALUES (?, ?, '2026-12', ?, ?)");
            $stmt->bind_param('sssi', $numeroPv, $data, $local, $equipamentoId);
        }
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function insertTestEquipment(string $local, string $equipamento): int
    {
        $stmt = $this->conn->prepare("INSERT INTO equipamentos (local, equipamento) VALUES (?, ?)");
        $stmt->bind_param('ss', $local, $equipamento);
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function insertTestPvItem(
        int $pvId,
        string $lpuOrigem,
        string $descricaoLpu,
        string $descricao,
        float $quantidade,
        float $valorTotal,
        string $status = 'SCM aprovado'
    ): void {
        $stmt = $this->conn->prepare(
            "INSERT INTO pv_item (pv_id, lpu_origem, descricao_lpu, descricao, quantidade, valor_total, fatura, status)
             VALUES (?, ?, ?, ?, ?, ?, 'lpu', ?)"
        );
        $stmt->bind_param('isssdds', $pvId, $lpuOrigem, $descricaoLpu, $descricao, $quantidade, $valorTotal, $status);
        $stmt->execute();
        $stmt->close();
    }

    public function testTopMaterialsAggregatesByDescricaoLpuWithFallbackAndOrdersDescending(): void
    {
        $pv1 = $this->insertTestPv('999801', 'TESTLOC_TOP', '2099-01-10');
        $pv2 = $this->insertTestPv('999802', 'Fornecimento', '2099-01-15');

        // Same descricao_lpu across different Fornecimento/especificacao descriptions must aggregate together
        $this->insertTestPvItem($pv1, 'lpu_material_clima', 'FILTRO TESTE G4', '460x460 - RJOEN - Self 01', 10, 1000.00, 'SCM aprovado');
        $this->insertTestPvItem($pv2, 'lpu_material_clima', 'FILTRO TESTE G4', '460x460 - MESQDTC - Self 02', 20, 2000.00, 'SCM aprovado');

        // High quantity, low value item must rank ahead of lower quantity, higher value item
        $this->insertTestPvItem($pv1, 'lpu_material_clima', 'PARAFUSO TESTE', 'Parafuso', 100, 50.00, 'SCM aprovado');

        // Empty descricao_lpu must fallback to descricao
        $this->insertTestPvItem($pv1, 'lpu_material_chiller', '   ', 'VALVULA AVULSA TESTE', 5, 5000.00, 'SCM aprovado');

        // Non-SCM aprovado items must be excluded
        $this->insertTestPvItem($pv1, 'lpu_material_clima', 'ITEM PENDENTE TESTE', 'Desc', 999, 99999.00, 'Aguardando envio');
        $this->insertTestPvItem($pv1, 'lpu_material_clima', 'ITEM NEGADO TESTE', 'Desc', 888, 88888.00, 'SCM negado');

        // Both empty must be ignored
        $this->insertTestPvItem($pv1, 'lpu_material_clima', '', '   ', 99, 99999.00, 'SCM aprovado');

        $rows = $this->repo->topMaterials('2099-01-01', '2099-01-31');

        $this->assertCount(3, $rows);
        $this->assertSame('PARAFUSO TESTE', $rows[0]['descricao_lpu']);
        $this->assertEquals(100.0, (float) $rows[0]['quantidade']);
        $this->assertEquals(50.0, (float) $rows[0]['valorTotal']);

        $this->assertSame('FILTRO TESTE G4', $rows[1]['descricao_lpu']);
        $this->assertEquals(30.0, (float) $rows[1]['quantidade']);
        $this->assertEquals(3000.0, (float) $rows[1]['valorTotal']);

        $this->assertSame('VALVULA AVULSA TESTE', $rows[2]['descricao_lpu']);
        $this->assertEquals(5.0, (float) $rows[2]['quantidade']);
        $this->assertEquals(5000.0, (float) $rows[2]['valorTotal']);
    }

    public function testTopServicesAggregatesByDescricaoLpuEvenWithLocationFilter(): void
    {
        $pv1 = $this->insertTestPv('999803', 'TESTLOC_SRV', '2099-02-10');

        $this->insertTestPvItem($pv1, 'lpu_servico_clima', 'REPARO MOTOR TESTE', 'Self 01 - setor norte', 2, 4000.00, 'SCM aprovado');
        $this->insertTestPvItem($pv1, 'lpu_civil', 'REPARO MOTOR TESTE', 'Self 02 - setor sul', 3, 6000.00, 'SCM aprovado');
        $this->insertTestPvItem($pv1, 'lpu_servico_chiller', '', 'LIMPEZA QUIMICA AVULSA', 1, 2500.00, 'SCM aprovado');
        $this->insertTestPvItem($pv1, 'lpu_servico_clima', 'SERVICO CANCELADO', 'Desc', 10, 50000.00, 'Cancelado');
        $this->insertTestPvItem($pv1, 'lpu_civil', 'GAS NAO APROVADO', 'Desc', 50, 40000.00, 'Aguardando envio');

        $rows = $this->repo->topServices('2099-02-01', '2099-02-28', 'TESTLOC_SRV');

        $this->assertCount(2, $rows);
        $this->assertSame('REPARO MOTOR TESTE', $rows[0]['descricao_lpu']);
        $this->assertEquals(5.0, (float) $rows[0]['quantidade']);
        $this->assertEquals(10000.0, (float) $rows[0]['valorTotal']);

        $this->assertSame('LIMPEZA QUIMICA AVULSA', $rows[1]['descricao_lpu']);
        $this->assertEquals(1.0, (float) $rows[1]['quantidade']);
        $this->assertEquals(2500.0, (float) $rows[1]['valorTotal']);
    }

    public function testListEquipmentItemsOnlyIncludesScmAprovado(): void
    {
        $equipId = $this->insertTestEquipment('TESTLOC_EQ', 'SELF TESTE 01');
        $pvId = $this->insertTestPv('999804', 'TESTLOC_EQ', '2099-03-10', $equipId);

        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'ITEM APROVADO', 'Desc A', 1, 1500.00, 'SCM aprovado');
        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'ITEM NEGADO', 'Desc B', 1, 3000.00, 'SCM negado');
        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'ITEM PENDENTE', 'Desc C', 1, 5000.00, 'Aguardando envio');
        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'ITEM CANCELADO', 'Desc D', 1, 2000.00, 'Cancelado');

        $rows = $this->repo->listEquipmentItems('2099-03-01', '2099-03-31', 'TESTLOC_EQ');

        $this->assertCount(1, $rows);
        $this->assertEquals(1500.0, (float) $rows[0]['valor_total']);
        $this->assertSame('SCM aprovado', $rows[0]['status']);
    }

    public function testListApprovedDashboardItemsOnlyReturnsScmAprovadoRows(): void
    {
        $pvId = $this->insertTestPv('999805', 'TESTLOC_TBL', '2099-04-10');

        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'FILTRO APROVADO', 'Desc A', 4, 400.00, 'SCM aprovado');
        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'FILTRO NEGADO', 'Desc B', 2, 200.00, 'SCM negado');
        $this->insertTestPvItem($pvId, 'lpu_material_clima', 'FILTRO PENDENTE', 'Desc C', 3, 300.00, 'Aguardando envio');

        $rows = $this->repo->listApprovedDashboardItems('2099-04-01', '2099-04-30', 'TESTLOC_TBL');

        $this->assertCount(1, $rows);
        $this->assertSame('FILTRO APROVADO', $rows[0]['descricao_lpu']);
        $this->assertSame('SCM aprovado', $rows[0]['status']);
    }

    public function testTotalPvCountAndValueExcludeCanceladoWhenRequested(): void
    {
        $pvActive = $this->insertTestPv('999806', 'TESTLOC_TOT', '2099-05-10');
        $pvCancelled = $this->insertTestPv('999807', 'TESTLOC_TOT', '2099-05-12');

        $this->insertTestPvItem($pvActive, 'lpu_material_clima', 'FILTRO ATIVO', 'Desc A', 2, 1200.00, 'SCM aprovado');
        $this->insertTestPvItem($pvCancelled, 'lpu_material_clima', 'FILTRO CANCELADO', 'Desc B', 5, 5000.00, 'Cancelado');

        $count = $this->repo->totalPvCount('2099-05-01', '2099-05-31', 'TESTLOC_TOT', 'Cancelado');
        $value = $this->repo->totalPvValue('2099-05-01', '2099-05-31', 'TESTLOC_TOT', 'Cancelado');

        $this->assertSame(1, $count);
        $this->assertEqualsWithDelta(1200.00, $value, 0.01);
    }
}
