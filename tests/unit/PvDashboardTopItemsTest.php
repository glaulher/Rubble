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

    private function insertTestScm(
        string $scmCode,
        ?string $dataValidacao,
        ?string $dataExecucao,
        ?string $data
    ): int {
        $stmt = $this->conn->prepare(
            "INSERT INTO scm (scm, data, data_execucao, data_validacao, site) VALUES (?, ?, ?, ?, 'TESTLOC_SCM')"
        );
        $stmt->bind_param('ssss', $scmCode, $data, $dataExecucao, $dataValidacao);
        $stmt->execute();
        $id = (int) $stmt->insert_id;
        $stmt->close();
        return $id;
    }

    private function insertTestScmItem(int $scmId, string $servico, float $subtotal, string $status): void
    {
        $stmt = $this->conn->prepare(
            "INSERT INTO scm_items (scm_id, servico, unidade, valor, qtde_execucao, subtotal_execucao, status)
             VALUES (?, ?, 'UN', ?, 1.000, ?, ?)"
        );
        $stmt->bind_param('isdds', $scmId, $servico, $subtotal, $subtotal, $status);
        $stmt->execute();
        $stmt->close();
    }

    private function insertTestPvItemWithScm(
        int $pvId,
        string $lpuOrigem,
        string $descricaoLpu,
        string $descricao,
        float $quantidade,
        float $valorTotal,
        string $scmCode,
        string $status = 'SCM aprovado'
    ): void {
        $stmt = $this->conn->prepare(
            "INSERT INTO pv_item (pv_id, lpu_origem, descricao_lpu, descricao, quantidade, valor_total, fatura, scm, status)
             VALUES (?, ?, ?, ?, ?, ?, 'lpu', ?, ?)"
        );
        $stmt->bind_param('isssddss', $pvId, $lpuOrigem, $descricaoLpu, $descricao, $quantidade, $valorTotal, $scmCode, $status);
        $stmt->execute();
        $stmt->close();
    }

    public function testScmLinkedStatusSummaryAvoidsJoinMultiplicationAndFiltersByEffectiveScmDate(): void
    {
        $equipId = $this->insertTestEquipment('TESTLOC_SCM', 'SELF SCM 01');
        // PV created in May 2099, SCM validated in December 2099
        $pvId = $this->insertTestPv('999820', 'TESTLOC_SCM', '2099-05-10', $equipId);

        $scm1 = $this->insertTestScm('TSTSCM01', '2099-12-10', '2099-11-20', '2099-11-01');
        $this->insertTestScmItem($scm1, 'SERVICO APROVADO', 1000.00, 'SCM aprovado');
        $this->insertTestScmItem($scm1, 'SERVICO VALIDADO', 600.00, 'SCM validado');
        $this->insertTestScmItem($scm1, 'SERVICO VERIFICADO', 400.00, 'SCM verificado');
        $this->insertTestScmItem($scm1, 'SERVICO NEGADO', 250.00, 'SCM negado');
        $this->insertTestScmItem($scm1, 'SERVICO EM ABERTO', 9000.00, 'SCM em aberto');

        // Two pv_item rows referencing TSTSCM01 — must NOT multiply subtotal_execucao by 2!
        $this->insertTestPvItemWithScm($pvId, 'lpu_material_clima', 'FILTRO SCM DEC', 'Desc 1', 3, 600.00, 'TSTSCM01', 'SCM aprovado');
        $this->insertTestPvItemWithScm($pvId, 'lpu_servico_clima', 'INSTALACAO SCM DEC', 'Desc 2', 1, 1050.00, 'TSTSCM01', 'SCM aprovado');

        // Second linked SCM using fallback to data_execucao (data_validacao is null) in Dec 2099
        $scm2 = $this->insertTestScm('TSTSCM02', null, '2099-12-20', '2099-10-05');
        $this->insertTestScmItem($scm2, 'SERVICO ENVIADO', 750.00, 'SCM enviado');
        $this->insertTestPvItemWithScm($pvId, 'lpu_servico_clima', 'LIMPEZA SCM DEC', 'Desc 3', 1, 750.00, 'TSTSCM02', 'SCM enviado');

        // Unlinked SCM in Dec 2099 (must be ignored)
        $scmUnlinked = $this->insertTestScm('TSTSCM99', '2099-12-15', null, '2099-12-01');
        $this->insertTestScmItem($scmUnlinked, 'SEM PV', 5000.00, 'SCM aprovado');

        // Linked SCM in Nov 2099 (must be ignored for Dec filter)
        $scmNov = $this->insertTestScm('TSTSCM03', '2099-11-15', null, '2099-11-01');
        $this->insertTestScmItem($scmNov, 'NOVEMBRO', 3000.00, 'SCM aprovado');
        $this->insertTestPvItemWithScm($pvId, 'lpu_material_clima', 'FILTRO NOV', 'Desc Nov', 2, 3000.00, 'TSTSCM03', 'SCM aprovado');

        $summary = $this->repo->scmLinkedStatusSummary('2099-12-01', '2099-12-31', 'TESTLOC_SCM');

        $byStatus = [];
        foreach ($summary['byStatus'] as $row) {
            $byStatus[$row['status']] = $row;
        }

        $this->assertEqualsWithDelta(1000.00, (float) $byStatus['scm aprovado']['total_value'], 0.01);
        $this->assertSame(1, (int) $byStatus['scm aprovado']['scm_count']);
        $this->assertSame(1, (int) $byStatus['scm aprovado']['pv_count']);

        $this->assertEqualsWithDelta(600.00, (float) $byStatus['scm validado']['total_value'], 0.01);
        $this->assertEqualsWithDelta(400.00, (float) $byStatus['scm verificado']['total_value'], 0.01);
        $this->assertEqualsWithDelta(750.00, (float) $byStatus['scm enviado']['total_value'], 0.01);
        $this->assertEqualsWithDelta(250.00, (float) $byStatus['scm negado']['total_value'], 0.01);

        $this->assertEqualsWithDelta(3000.00, (float) $summary['totals']['total_value'], 0.01);
        $this->assertSame(2, (int) $summary['totals']['scm_count']);
        $this->assertSame(1, (int) $summary['totals']['pv_count']);

        // When filtering charts/table by dateMode='scm' in Dec 2099, the May PV's Dec-validated items must appear!
        $materials = $this->repo->topMaterials('2099-12-01', '2099-12-31', 'TESTLOC_SCM', ['lpu_material_clima'], 'SCM aprovado', 'scm');
        $this->assertCount(1, $materials);
        $this->assertSame('FILTRO SCM DEC', $materials[0]['descricao_lpu']);

        $services = $this->repo->topServices('2099-12-01', '2099-12-31', 'TESTLOC_SCM', ['lpu_servico_clima'], 'SCM aprovado', 'scm');
        $this->assertCount(1, $services);
        $this->assertSame('INSTALACAO SCM DEC', $services[0]['descricao_lpu']);

        $locItems = $this->repo->listApprovedLocationItems('2099-12-01', '2099-12-31', 'TESTLOC_SCM', 'SCM aprovado', 'scm');
        $this->assertCount(2, $locItems);

        $eqItems = $this->repo->listEquipmentItems('2099-12-01', '2099-12-31', 'TESTLOC_SCM', 'SCM aprovado', 'scm');
        $this->assertCount(2, $eqItems);

        $tableItems = $this->repo->listApprovedDashboardItems('2099-12-01', '2099-12-31', 'TESTLOC_SCM', 'SCM aprovado', 'scm');
        $this->assertCount(2, $tableItems);

        // Card details query in SCM mode must return the PV, site, both linked SCM numbers, and exact total
        $service = new \App\Api\Services\PvDashboardService($this->repo);
        $details = $service->getCardDetails('total_scm', '2099-12-01', '2099-12-31', 'TESTLOC_SCM', 'scm');
        $this->assertCount(1, $details);
        $this->assertSame('999820', $details[0]['numero_pv']);
        $this->assertSame('TESTLOC_SCM', $details[0]['local']);
        $this->assertSame('TSTSCM01, TSTSCM02', $details[0]['scm']);
        $this->assertEqualsWithDelta(3000.00, (float) $details[0]['valor_total'], 0.01);

        // Fornecimento PV must extract canonical site from item description in both card-details modes
        $fornPvId = $this->insertTestPv('999821', 'Fornecimento', '2099-12-05');
        $fornScmId = $this->insertTestScm('TSTSCM04', '2099-12-18', null, '2099-12-05');
        $this->insertTestScmItem($fornScmId, 'FILTRO G4', 550.00, 'SCM aprovado');
        $this->insertTestPvItemWithScm($fornPvId, 'lpu_material_clima', 'FILTRO G4', '460x460 - RJORMS - Self 01', 5, 550.00, 'TSTSCM04', 'SCM aprovado');

        $funnelForn = $service->getCardDetails('scm_aprovado', '2099-12-01', '2099-12-31', null, 'pv');
        $fornRowPv = array_values(array_filter($funnelForn, static fn ($r) => $r['numero_pv'] === '999821'));
        $this->assertCount(1, $fornRowPv);
        $this->assertSame('RJORMS', $fornRowPv[0]['local']);

        $scmForn = $service->getCardDetails('scm_aprovado', '2099-12-01', '2099-12-31', null, 'scm');
        $fornRowScm = array_values(array_filter($scmForn, static fn ($r) => $r['numero_pv'] === '999821'));
        $this->assertCount(1, $fornRowScm);
        $this->assertSame('RJORMS', $fornRowScm[0]['local']);
    }
}
