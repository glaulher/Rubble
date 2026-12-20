<?php

use PHPUnit\Framework\TestCase;
use App\Api\Repositories\PvDashboardRepository;
use App\Api\Services\PvDashboardService;

class PvDashboardServiceTest extends TestCase
{
    private function createMockRepo(): PvDashboardRepository
    {
        return $this->createMock(PvDashboardRepository::class);
    }

    public function testGetStatsPassesConstantsToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('statusCounts')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);

        $repo->expects($this->once())
            ->method('totalPvCount')
            ->with(null, null, null, PvDashboardService::EXCLUDED_TOTAL_STATUS)
            ->willReturn(0);

        $repo->expects($this->once())
            ->method('totalPvValue')
            ->with(null, null, null, PvDashboardService::EXCLUDED_TOTAL_STATUS)
            ->willReturn(0.0);

        $repo->expects($this->once())
            ->method('financialByMonth')
            ->with(null, null, null, PvDashboardService::FATURADO_STATUS, PvDashboardService::PREVISAO_EXCLUDE_STATUSES)
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listApprovedLocationItems')
            ->with(null, null, null, PvDashboardService::APPROVED_STATUS, 'pv')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listApprovedDashboardItems')
            ->with(null, null, null, PvDashboardService::APPROVED_STATUS, 'pv')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listEquipmentItems')
            ->with(null, null, null, PvDashboardService::APPROVED_STATUS, 'pv')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listEquipmentSiteAliases')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('topMaterials')
            ->with(null, null, null, PvDashboardService::MATERIAL_LPU_ORIGINS, PvDashboardService::APPROVED_STATUS, 'pv')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('topServices')
            ->with(null, null, null, PvDashboardService::SERVICE_LPU_ORIGINS, PvDashboardService::APPROVED_STATUS, 'pv')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('scmLinkedStatusSummary')
            ->with(null, null, null)
            ->willReturn(['byStatus' => [], 'totals' => ['scm_count' => 0, 'pv_count' => 0, 'total_value' => 0.0]]);

        $service = new PvDashboardService($repo);
        $service->getStats();
    }

    public function testGetStatsReturnsExpectedStructure(): void
    {
        $repo = $this->createMockRepo();

        $repo->method('statusCounts')->willReturn([
            ['status' => 'scm aprovado', 'count' => 5, 'totalValue' => '50000.00'],
            ['status' => 'aprovado aquisição/serviço', 'count' => 3, 'totalValue' => '20000.00'],
        ]);
        $repo->method('financialByMonth')->willReturn([
            ['mes' => '2026-01', 'faturado' => '30000.00', 'previsao' => '10000.00'],
        ]);
        $repo->method('listApprovedLocationItems')->willReturn([
            ['pv_id' => 1, 'local' => 'RJOEN', 'descricao' => '', 'valor_total' => '25000.00'],
        ]);
        $repo->method('topMaterials')->willReturn([
            ['descricao_lpu' => 'Parafuso', 'descricao' => '', 'quantidade' => '10', 'valorTotal' => '500.00'],
        ]);
        $repo->method('topServices')->willReturn([
            ['descricao_lpu' => 'Manutenção', 'descricao' => '', 'quantidade' => '2', 'valorTotal' => '3000.00'],
        ]);
        $repo->method('listEquipmentItems')->willReturn([
            ['pv_id' => 2, 'pv_local' => 'RSDDTC', 'equipamento' => 'WM 01', 'equipamento_local' => 'RSDDTC', 'descricao' => '', 'valor_total' => '15000.00'],
        ]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([
            ['mes' => '2026-01', 'total' => 8],
        ]);
        $repo->method('listLocations')->willReturn(['RJOEN', 'RSDDTC']);
        $repo->method('totalPvCount')->willReturn(8);
        $repo->method('totalPvValue')->willReturn(70000.00);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $this->assertArrayHasKey('statusBreakdown', $result);
        $this->assertArrayHasKey('statusTotalPvCount', $result);
        $this->assertArrayHasKey('financialByMonth', $result);
        $this->assertArrayHasKey('topLocations', $result);
        $this->assertArrayHasKey('topMaterials', $result);
        $this->assertArrayHasKey('topServices', $result);
        $this->assertArrayHasKey('topEquipment', $result);
        $this->assertArrayHasKey('pvByMonth', $result);
        $this->assertArrayHasKey('locations', $result);
        $this->assertArrayHasKey('itemsTable', $result);
        $this->assertArrayHasKey('totals', $result);
        $this->assertEquals(8, $result['totals']['totalPvCount']);
        $this->assertEquals(50000.00, $result['totals']['totalFaturado']);
        $this->assertEquals(20000.00, $result['totals']['totalPrevisao']);
        $this->assertCount(6, $result['statusBreakdown']);
        $this->assertSame(
            ['scm_aprovado', 'aguardando_liberacao', 'liberado_execucao', 'scm_enviado', 'negados', 'total_geral'],
            array_column($result['statusBreakdown'], 'key')
        );
    }

    public function testGetStatsGrouping(): void
    {
        $repo = $this->createMockRepo();

        $repo->method('statusCounts')->willReturn([
            ['status' => 'scm aprovado', 'count' => 5, 'totalValue' => '50000.00'],
            ['status' => 'cancelado', 'count' => 2, 'totalValue' => '1200.00'],
            ['status' => 'scm negado', 'count' => 1, 'totalValue' => '350.00'],
            ['status' => 'scm enviado', 'count' => 2, 'totalValue' => '4500.00'],
            ['status' => 'aprovado aquisição/serviço', 'count' => 3, 'totalValue' => '20000.00'],
            ['status' => 'aguardando envio', 'count' => 4, 'totalValue' => '8000.00'],
        ]);
        $repo->method('financialByMonth')->willReturn([]);
        $repo->method('listApprovedLocationItems')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([]);
        $repo->method('listEquipmentItems')->willReturn([]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(15);
        $repo->method('totalPvValue')->willReturn(82850.00);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $breakdown = $result['statusBreakdown'];

        $scmAprovado = $breakdown[0];
        $this->assertEquals('scm_aprovado', $scmAprovado['key']);
        $this->assertEquals(50000.00, $scmAprovado['value']);
        $this->assertEquals(5, $scmAprovado['count']);

        $aguardando = $breakdown[1];
        $this->assertEquals('aguardando_liberacao', $aguardando['key']);
        $this->assertEquals(8000.00, $aguardando['value']);
        $this->assertEquals(4, $aguardando['count']);
        $this->assertEquals('value', $aguardando['type']);

        $liberado = $breakdown[2];
        $this->assertEquals('liberado_execucao', $liberado['key']);
        $this->assertEquals(20000.00, $liberado['value']);
        $this->assertEquals(3, $liberado['count']);

        $scmEnviado = $breakdown[3];
        $this->assertEquals('scm_enviado', $scmEnviado['key']);
        $this->assertEquals(4500.00, $scmEnviado['value']);
        $this->assertEquals(2, $scmEnviado['count']);

        $negados = $breakdown[4];
        $this->assertEquals('negados', $negados['key']);
        $this->assertEquals(350.00, $negados['value']);
        $this->assertEquals(1, $negados['count']);
        $this->assertEquals('value', $negados['type']);

        $totalGeral = $breakdown[5];
        $this->assertEquals('total_geral', $totalGeral['key']);
        $this->assertEquals(82850.00, $totalGeral['value']);
        $this->assertEquals(15, $totalGeral['count']);

        $this->assertEquals(50000.00, $result['totals']['totalFaturado']);
        $this->assertEquals(32500.00, $result['totals']['totalPrevisao']);
        $this->assertEquals(15, $result['totals']['totalPvCount']);
    }

    public function testIgnoresScmEnviado(): void
    {
        $repo = $this->createMockRepo();

        $repo->method('statusCounts')->willReturn([
            ['status' => 'scm enviado', 'count' => 3, 'totalValue' => '10000.00'],
            ['status' => 'scm aprovado', 'count' => 2, 'totalValue' => '30000.00'],
        ]);
        $repo->method('financialByMonth')->willReturn([]);
        $repo->method('listApprovedLocationItems')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([]);
        $repo->method('listEquipmentItems')->willReturn([]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(5);
        $repo->method('totalPvValue')->willReturn(40000.00);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $this->assertEquals(5, $result['totals']['totalPvCount']);
        $this->assertEquals(30000.00, $result['totals']['totalFaturado']);
    }

    public function testGetStatsBuildsScmLinkedBreakdownAndPropagatesDateMode(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('statusCounts')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(0);
        $repo->method('totalPvValue')->willReturn(0.0);
        $repo->method('listMixedScmItemsForDashboard')->willReturn([]);

        $repo->expects($this->once())
            ->method('financialByMonth')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::FATURADO_STATUS, PvDashboardService::PREVISAO_EXCLUDE_STATUSES)
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listApprovedLocationItems')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::APPROVED_STATUS, 'scm')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listApprovedDashboardItems')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::APPROVED_STATUS, 'scm')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('listEquipmentItems')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::APPROVED_STATUS, 'scm')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('topMaterials')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::MATERIAL_LPU_ORIGINS, PvDashboardService::APPROVED_STATUS, 'scm')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('topServices')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC', PvDashboardService::SERVICE_LPU_ORIGINS, PvDashboardService::APPROVED_STATUS, 'scm')
            ->willReturn([]);

        $repo->expects($this->once())
            ->method('scmLinkedStatusSummary')
            ->with('2026-12-01', '2026-12-31', 'MESQDTC')
            ->willReturn([
                'byStatus' => [
                    ['status' => 'SCM aprovado', 'scm_count' => 4, 'pv_count' => 3, 'total_value' => '15000.00'],
                    ['status' => 'SCM validado', 'scm_count' => 3, 'pv_count' => 2, 'total_value' => '4200.00'],
                    ['status' => 'SCM verificado', 'scm_count' => 2, 'pv_count' => 2, 'total_value' => '3500.00'],
                    ['status' => 'SCM enviado', 'scm_count' => 1, 'pv_count' => 1, 'total_value' => '2000.00'],
                    ['status' => 'SCM negado', 'scm_count' => 1, 'pv_count' => 1, 'total_value' => '500.00'],
                    ['status' => 'SCM em aberto', 'scm_count' => 9, 'pv_count' => 9, 'total_value' => '99999.00'],
                ],
                'totals' => [
                    'scm_count' => 11,
                    'pv_count' => 7,
                    'total_value' => 25200.00,
                ],
            ]);

        $service = new PvDashboardService($repo);
        $result = $service->getStats('2026-12-01', '2026-12-31', 'MESQDTC', null, 'scm');

        $this->assertSame('scm', $result['dateMode']);
        $this->assertEquals(25200.00, $result['scmLinkedTotalValue']);
        $this->assertCount(6, $result['scmLinkedBreakdown']);
        $this->assertSame(
            ['scm_aprovado', 'scm_validado', 'scm_verificado', 'scm_enviado', 'scm_negado', 'total_scm'],
            array_column($result['scmLinkedBreakdown'], 'key')
        );

        $byKey = [];
        foreach ($result['scmLinkedBreakdown'] as $card) {
            $byKey[$card['key']] = $card;
        }

        $this->assertSame('SCM Concluído', $byKey['scm_aprovado']['label']);
        $this->assertEquals(15000.00, $byKey['scm_aprovado']['value']);
        $this->assertSame(4, $byKey['scm_aprovado']['scmCount']);
        $this->assertSame(3, $byKey['scm_aprovado']['pvCount']);

        $this->assertSame('SCM Validado pelo Diretor', $byKey['scm_validado']['label']);
        $this->assertEquals(4200.00, $byKey['scm_validado']['value']);
        $this->assertSame(3, $byKey['scm_validado']['scmCount']);
        $this->assertSame(2, $byKey['scm_validado']['pvCount']);

        $this->assertSame('SCM Conf. pela Coordenação', $byKey['scm_verificado']['label']);
        $this->assertEquals(3500.00, $byKey['scm_verificado']['value']);
        $this->assertSame(2, $byKey['scm_verificado']['scmCount']);

        $this->assertSame('SCM em Análise', $byKey['scm_enviado']['label']);
        $this->assertEquals(2000.00, $byKey['scm_enviado']['value']);

        $this->assertSame('Negado', $byKey['scm_negado']['label']);
        $this->assertEquals(500.00, $byKey['scm_negado']['value']);

        $this->assertSame('Total postado no SCM', $byKey['total_scm']['label']);
        $this->assertEquals(25200.00, $byKey['total_scm']['value']);
        $this->assertSame(11, $byKey['total_scm']['scmCount']);
        $this->assertSame(7, $byKey['total_scm']['pvCount']);
    }

    public function testGetCardDetailsReturnsGroupedPvRowsForFunnelAndScmModes(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('listFunnelItemsForCardDetails')->willReturn([
            [
                'pv_id' => 10,
                'numero_pv' => '260055',
                'local' => 'RJDQC91',
                'lpu_origem' => 'lpu_material_chiller',
                'numero_item' => 154,
                'descricao_lpu' => 'PLACA',
                'descricao' => 'PLACA',
                'fatura' => 'lpu',
                'scm' => '519069',
                'status' => 'SCM aprovado',
                'valor_total' => '6721.43',
            ],
            [
                'pv_id' => 11,
                'numero_pv' => '260095',
                'local' => 'MESQDTC',
                'lpu_origem' => 'lpu_material_clima',
                'numero_item' => 49,
                'descricao_lpu' => 'CONTATOR',
                'descricao' => '',
                'fatura' => 'lpu',
                'scm' => '534847',
                'status' => 'SCM aprovado',
                'valor_total' => '1000.00',
            ],
            [
                'pv_id' => 11,
                'numero_pv' => '260095',
                'local' => 'MESQDTC',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 710,
                'descricao_lpu' => 'RELE',
                'descricao' => '',
                'fatura' => 'lpu',
                'scm' => '534856',
                'status' => 'SCM aprovado',
                'valor_total' => '500.00',
            ],
            [
                'pv_id' => 12,
                'numero_pv' => '260100',
                'local' => 'RJOEN',
                'lpu_origem' => '',
                'numero_item' => 0,
                'descricao_lpu' => '',
                'descricao' => 'Sem SCM ainda',
                'fatura' => 'flpu',
                'scm' => '',
                'status' => 'Aguardando envio',
                'valor_total' => '300.00',
            ],
        ]);
        $repo->method('getScmItemsByCodes')->willReturn([]);

        $service = new PvDashboardService($repo);

        $approvedRows = $service->getCardDetails('scm_aprovado', null, null, null, 'pv');
        $this->assertCount(2, $approvedRows);
        $this->assertSame('260055', $approvedRows[0]['numero_pv']);
        $this->assertSame('RJDQC91', $approvedRows[0]['local']);
        $this->assertSame('519069', $approvedRows[0]['scm']);
        $this->assertEquals(6721.43, $approvedRows[0]['valor_total']);

        $this->assertSame('260095', $approvedRows[1]['numero_pv']);
        $this->assertSame('534847, 534856', $approvedRows[1]['scm']);
        $this->assertEquals(1500.00, $approvedRows[1]['valor_total']);

        $waitingRows = $service->getCardDetails('aguardando_liberacao', null, null, null, 'pv');
        $this->assertCount(1, $waitingRows);
        $this->assertSame('260100', $waitingRows[0]['numero_pv']);
        $this->assertSame('', $waitingRows[0]['scm']);
        $this->assertEquals(300.00, $waitingRows[0]['valor_total']);

        // SCM mode with shared multi-PV SCM (529689 shared across 260056 and 260057) must NOT duplicate totals
        $repo->method('listScmLinkedRowsForCardDetails')->willReturn([
            'scmTotals' => [
                ['scm' => '529689', 'status_key' => 'scm aprovado', 'total_value' => '3000.00'],
                ['scm' => '534847', 'status_key' => 'scm aprovado', 'total_value' => '1200.00'],
                ['scm' => '534847', 'status_key' => 'scm em aberto', 'total_value' => '9999.00'],
            ],
            'pvWeights' => [
                ['scm' => '529689', 'pv_id' => 20, 'numero_pv' => '260056', 'local' => 'Fornecimento', 'pv_weight' => '1000.00'],
                ['scm' => '529689', 'pv_id' => 21, 'numero_pv' => '260057', 'local' => 'Fornecimento', 'pv_weight' => '2000.00'],
                ['scm' => '534847', 'pv_id' => 11, 'numero_pv' => '260095', 'local' => 'MESQDTC', 'pv_weight' => '1200.00'],
            ],
        ]);

        $scmApprovedRows = $service->getCardDetails('scm_aprovado', '2026-12-01', '2026-12-31', null, 'scm');
        $this->assertCount(3, $scmApprovedRows);
        $sum = array_sum(array_column($scmApprovedRows, 'valor_total'));
        $this->assertEqualsWithDelta(4200.00, $sum, 0.01);

        $this->assertSame('260057', $scmApprovedRows[0]['numero_pv']);
        $this->assertSame('529689', $scmApprovedRows[0]['scm']);
        $this->assertEquals(2000.00, $scmApprovedRows[0]['valor_total']);

        $this->expectException(\InvalidArgumentException::class);
        $service->getCardDetails('invalid_card_key', null, null, null, 'pv');
    }

    public function testGetCardDetailsExtractsSiteNameForFornecimentoInBothModes(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('listEquipmentSiteAliases')->willReturn([
            ['local' => 'MESQDTC', 'local_scm' => 'MESQUITA'],
            ['local' => 'HUB BANGU - RJBGU02', 'local_scm' => 'BGU02'],
        ]);
        $repo->method('getScmItemsByCodes')->willReturn([]);
        $repo->method('listFunnelItemsForCardDetails')->willReturn([
            [
                'pv_id' => 30,
                'numero_pv' => '260333',
                'local' => 'Fornecimento',
                'lpu_origem' => 'lpu_material_clima',
                'numero_item' => 66,
                'descricao_lpu' => 'FILTRO G4',
                'descricao' => '750X520X25mm - MESQUITA - WM01',
                'fatura' => 'lpu',
                'scm' => '541150',
                'status' => 'SCM aprovado',
                'valor_total' => '900.00',
            ],
            [
                'pv_id' => 31,
                'numero_pv' => '260337',
                'local' => 'Fornecimento',
                'lpu_origem' => '',
                'numero_item' => 0,
                'descricao_lpu' => '',
                'descricao' => '30870 / ACJ SPRINGER MIDEA 20K',
                'fatura' => 'flpu',
                'scm' => '',
                'status' => 'SCM aprovado',
                'valor_total' => '500.00',
            ],
        ]);
        $repo->method('listScmLinkedRowsForCardDetails')->willReturn([
            'scmTotals' => [
                ['scm' => '541150', 'status_key' => 'scm aprovado', 'total_value' => '900.00'],
                ['scm' => '541151', 'status_key' => 'scm aprovado', 'total_value' => '400.00'],
            ],
            'pvWeights' => [
                ['scm' => '541150', 'pv_id' => 30, 'numero_pv' => '260333', 'local' => 'Fornecimento', 'descricao' => '750X520X25mm - MESQUITA - WM01', 'scm_site' => 'MESQDTC', 'pv_weight' => '900.00'],
                ['scm' => '541151', 'pv_id' => 32, 'numero_pv' => '260338', 'local' => 'Fornecimento', 'descricao' => 'FILTRO GENERICO', 'scm_site' => 'BGU02', 'pv_weight' => '400.00'],
            ],
        ]);

        $service = new PvDashboardService($repo);

        $funnelRows = $service->getCardDetails('scm_aprovado', null, null, null, 'pv');
        $this->assertSame('MESQDTC', $funnelRows[0]['local']);
        $this->assertSame('Fornecimento', $funnelRows[1]['local']);

        $scmRows = $service->getCardDetails('scm_aprovado', null, null, null, 'scm');
        $this->assertSame('MESQDTC', $scmRows[0]['local']);
        $this->assertSame('HUB BANGU - RJBGU02', $scmRows[1]['local']);
    }
}
