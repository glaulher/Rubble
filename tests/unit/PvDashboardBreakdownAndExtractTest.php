<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PvDashboardRepository;
use App\Api\Services\PvDashboardService;
use PHPUnit\Framework\TestCase;

class PvDashboardBreakdownAndExtractTest extends TestCase
{
    private const ALIASES = [
        ['local' => 'MESQDTC', 'local_scm' => 'HUB MESQUITA'],
        ['local' => 'RJORMS', 'local_scm' => 'HUB RAMOS'],
        ['local' => 'RJOBOT', 'local_scm' => 'HUB BOTAFOGO'],
        ['local' => 'RJOTIJ', 'local_scm' => 'HUB TIJUCA'],
        ['local' => 'MCEDTC', 'local_scm' => 'HUB MACAE'],
        ['local' => 'VTA OCT', 'local_scm' => 'VTA-OCT'],
        ['local' => 'VTAJM', 'local_scm' => 'VTA-JM'],
        ['local' => 'HUB BANGU - RJBGU02', 'local_scm' => 'BGU02DTC'],
        ['local' => 'HUB SANTA CRUZ - RJSCZ16', 'local_scm' => 'SCZ16DTC'],
    ];

    public function testExtractSiteFromDescriptionHandlesCodesAliasesAndMissingSites(): void
    {
        $this->assertSame('MESQDTC', PvDashboardService::extractSiteFromDescription('460X460X25mm - MESQDTC - Self 04', self::ALIASES));
        $this->assertSame('RJORMS', PvDashboardService::extractSiteFromDescription('390X510X25mm - WM01 - Container01 - RJORMS', self::ALIASES));
        $this->assertSame('VTA OCT', PvDashboardService::extractSiteFromDescription('500X400X25mm  - WM02 - VTAOCT', self::ALIASES));
        $this->assertSame('HUB BANGU - RJBGU02', PvDashboardService::extractSiteFromDescription('750X520X25mm - WM03 - BGU02DTC', self::ALIASES));
        $this->assertSame('HUB SANTA CRUZ - RJSCZ16', PvDashboardService::extractSiteFromDescription('465X470X25mm - WM01 - HUB SANTA CRUZ - RJSCZ16  - SCZ16DTC', self::ALIASES));
        $this->assertSame('RJOAM', PvDashboardService::extractSiteFromDescription('Cabo flexível, 16 mm², Azul - RJOAM', self::ALIASES));

        $this->assertNull(PvDashboardService::extractSiteFromDescription('FILTRO 462X 477X 25mm', self::ALIASES));
        $this->assertNull(PvDashboardService::extractSiteFromDescription('544X620X25mm', self::ALIASES));
        $this->assertNull(PvDashboardService::extractSiteFromDescription('FILTRO 540X760X50mm - Máquinas Trane 5TR', self::ALIASES));
        $this->assertNull(PvDashboardService::extractSiteFromDescription('', self::ALIASES));
    }

    public function testExtractEquipmentFromDescriptionHandlesMachinePatternsAndMissingMachines(): void
    {
        $this->assertSame('SELF 04', PvDashboardService::extractEquipmentFromDescription('460X460X25mm - MESQDTC - Self 04'));
        $this->assertSame('SELF 01', PvDashboardService::extractEquipmentFromDescription('850X636X25mm - Self01 - RJORMS'));
        $this->assertSame('WM 01', PvDashboardService::extractEquipmentFromDescription('390X510X25mm - WM01 - Container01 - RJORMS'));
        $this->assertSame('WM 02', PvDashboardService::extractEquipmentFromDescription('500X400X25mm  - WM02 - VTAOCT'));
        $this->assertSame('IN-ROW 01', PvDashboardService::extractEquipmentFromDescription('190X860X50mm - In-row 01 - RJOBOT'));
        $this->assertSame('STULZ 01', PvDashboardService::extractEquipmentFromDescription('755X355X50mm - Split Stulz 01 - RJOBOT'));
        $this->assertSame('ACJ 03', PvDashboardService::extractEquipmentFromDescription('VTA OCT - OCTDTC - AC - 03'));
        $this->assertSame('MÁQUINA 1', PvDashboardService::extractEquipmentFromDescription('Filtro 470X465X25mm Máquina 1 - RJOTIJ'));
        $this->assertSame('CHILLER 2', PvDashboardService::extractEquipmentFromDescription('Filtro Chiller 02 - RJOEN'));

        $this->assertNull(PvDashboardService::extractEquipmentFromDescription('544X620X25mm - MCEDTC'));
        $this->assertNull(PvDashboardService::extractEquipmentFromDescription('SERVIÇOS CONFORME OS 13685-26 - VTAJM'));
        $this->assertNull(PvDashboardService::extractEquipmentFromDescription('FILTRO 462X 477X 25mm'));
        $this->assertNull(PvDashboardService::extractEquipmentFromDescription(''));
    }

    public function testAggregateTopLocationsExtractsFornecimentoSiteAndDropsUnextractablePvs(): void
    {
        $rows = [
            // Normal PV
            ['pv_id' => 1, 'local' => 'MESQDTC', 'descricao' => 'Item normal', 'valor_total' => '1000.00'],
            // Fornecimento PV with extractable site MESQDTC
            ['pv_id' => 2, 'local' => 'Fornecimento', 'descricao' => '460X460X25mm - MESQDTC - Self 04', 'valor_total' => '430.65'],
            // Fornecimento PV with extractable site RJORMS
            ['pv_id' => 3, 'local' => 'Fornecimento', 'descricao' => '850X636X25mm - Self01 - RJORMS', 'valor_total' => '287.10'],
            // Fornecimento PV WITHOUT extractable site -> must be ignored completely
            ['pv_id' => 4, 'local' => 'Fornecimento', 'descricao' => 'FILTRO 462X 477X 25mm', 'valor_total' => '9999.00'],
        ];

        $result = PvDashboardService::aggregateTopLocations($rows, self::ALIASES, 10);

        $this->assertCount(2, $result);
        $this->assertSame('MESQDTC', $result[0]['local']);
        $this->assertEqualsWithDelta(1430.65, $result[0]['totalValue'], 0.01);
        $this->assertSame(2, $result[0]['pvCount']);

        $this->assertSame('RJORMS', $result[1]['local']);
        $this->assertEqualsWithDelta(287.10, $result[1]['totalValue'], 0.01);
        $this->assertSame(1, $result[1]['pvCount']);
    }

    public function testAggregateTopEquipmentExtractsFornecimentoMachineAndDropsUnextractablePvs(): void
    {
        $rows = [
            // Normal equipment
            ['pv_id' => 1, 'pv_local' => 'MESQDTC', 'equipamento' => 'SELF 04', 'equipamento_local' => 'MESQDTC', 'descricao' => '', 'valor_total' => '1000.00'],
            // Fornecimento / N/A with extractable machine SELF 04 and site MESQDTC
            ['pv_id' => 2, 'pv_local' => 'Fornecimento', 'equipamento' => 'N/A', 'equipamento_local' => 'Fornecimento', 'descricao' => '460X460X25mm - MESQDTC - Self 04', 'valor_total' => '430.65'],
            // Fornecimento / N/A with site only (no machine) -> must be ignored
            ['pv_id' => 3, 'pv_local' => 'Fornecimento', 'equipamento' => 'N/A', 'equipamento_local' => 'Fornecimento', 'descricao' => '544X620X25mm - MCEDTC', 'valor_total' => '5000.00'],
            // Fornecimento / N/A with no site and no machine -> must be ignored
            ['pv_id' => 4, 'pv_local' => 'Fornecimento', 'equipamento' => 'N/A', 'equipamento_local' => 'Fornecimento', 'descricao' => 'FILTRO 462X 477X 25mm', 'valor_total' => '9999.00'],
        ];

        $result = PvDashboardService::aggregateTopEquipment($rows, self::ALIASES, 10);

        $this->assertCount(1, $result);
        $this->assertSame('SELF 04', $result[0]['equipamento']);
        $this->assertSame('MESQDTC', $result[0]['local']);
        $this->assertEqualsWithDelta(1430.65, $result[0]['totalValue'], 0.01);
    }

    public function testGetStatsOrganizesExecutiveFunnelCardsAndExcludesCanceladosFromTotal(): void
    {
        $repo = $this->createMock(PvDashboardRepository::class);
        $repo->method('statusCounts')->willReturn([
            ['status' => 'SCM aprovado', 'count' => 5, 'totalValue' => '50000.00'],
            ['status' => 'Cancelado', 'count' => 2, 'totalValue' => '1500.00'],
            ['status' => 'SCM negado', 'count' => 3, 'totalValue' => '900.00'],
            ['status' => 'Aprovado aquisição/serviço', 'count' => 3, 'totalValue' => '20000.00'],
            ['status' => 'SCM enviado', 'count' => 2, 'totalValue' => '4500.00'],
            ['status' => 'Aguardando envio', 'count' => 4, 'totalValue' => '8000.00'],
            ['status' => 'E-mail de lib. aquisição/serviço', 'count' => 6, 'totalValue' => '12000.00'],
        ]);
        $repo->method('financialByMonth')->willReturn([]);
        $repo->method('listApprovedLocationItems')->willReturn([]);
        $repo->method('listEquipmentItems')->willReturn([]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->with(null, null, null, 'Cancelado')->willReturn(20);
        $repo->method('totalPvValue')->with(null, null, null, 'Cancelado')->willReturn(95400.00);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $byKey = [];
        foreach ($result['statusBreakdown'] as $b) {
            $byKey[$b['key']] = $b;
        }

        $this->assertCount(6, $result['statusBreakdown']);
        $this->assertSame(
            ['scm_aprovado', 'aguardando_liberacao', 'liberado_execucao', 'scm_enviado', 'negados', 'total_geral'],
            array_column($result['statusBreakdown'], 'key')
        );
        $this->assertArrayNotHasKey('cancelados', $byKey);
        $this->assertArrayNotHasKey('cancelados_negados', $byKey);

        $this->assertSame('Faturado', $byKey['scm_aprovado']['label']);
        $this->assertSame(50000.0, $byKey['scm_aprovado']['value']);
        $this->assertSame(5, $byKey['scm_aprovado']['count']);

        $this->assertSame('Aguardando Liberação', $byKey['aguardando_liberacao']['label']);
        $this->assertSame(20000.0, $byKey['aguardando_liberacao']['value']);
        $this->assertSame(10, $byKey['aguardando_liberacao']['count']);

        $this->assertSame('Liberado p/ Execução', $byKey['liberado_execucao']['label']);
        $this->assertSame(20000.0, $byKey['liberado_execucao']['value']);
        $this->assertSame(3, $byKey['liberado_execucao']['count']);

        $this->assertSame('Em Análise SCM', $byKey['scm_enviado']['label']);
        $this->assertSame(4500.0, $byKey['scm_enviado']['value']);
        $this->assertSame(2, $byKey['scm_enviado']['count']);

        $this->assertSame('Negados', $byKey['negados']['label']);
        $this->assertSame(900.0, $byKey['negados']['value']);
        $this->assertSame(3, $byKey['negados']['count']);

        $this->assertSame('Carteira Ativa', $byKey['total_geral']['label']);
        $this->assertSame(95400.0, $byKey['total_geral']['value']);
        $this->assertSame(20, $byKey['total_geral']['count']);
        $this->assertEquals(44500.0, $result['totals']['totalPrevisao']);
    }

    public function testGetStatsReconcilesStaleMixedScmDeniedItemsAcrossCardsAndCharts(): void
    {
        $repo = $this->createMock(PvDashboardRepository::class);
        $repo->method('statusCounts')->willReturn([
            ['status' => 'SCM aprovado', 'count' => 1, 'totalValue' => '798.22'],
        ]);
        $repo->method('financialByMonth')->willReturn([
            ['mes' => '2026-05', 'emitido' => '798.22', 'cobrado' => '0.00'],
            ['mes' => '2026-06', 'emitido' => '0.00', 'cobrado' => '798.22'],
        ]);
        $repo->method('listApprovedLocationItems')->willReturn([
            [
                'pv_id' => 90,
                'local' => 'MESQDTC',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 710,
                'descricao_lpu' => 'M-710_RELE DE TEMPO',
                'descricao' => null,
                'fatura' => 'lpu',
                'valor_total' => '521.06',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
            [
                'pv_id' => 90,
                'local' => 'MESQDTC',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR',
                'descricao' => null,
                'fatura' => 'lpu',
                'valor_total' => '277.16',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
        ]);
        $repo->method('listMixedScmItemsForDashboard')->willReturn([
            [
                'pv_id' => 90,
                'data' => '2026-05-18',
                'ciclo' => '2026-06',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 710,
                'descricao_lpu' => 'M-710_RELE DE TEMPO',
                'descricao' => null,
                'fatura' => 'lpu',
                'valor_total' => '521.06',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
            [
                'pv_id' => 90,
                'data' => '2026-05-18',
                'ciclo' => '2026-06',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR',
                'descricao' => null,
                'fatura' => 'lpu',
                'quantidade' => '26',
                'valor_total' => '277.16',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
        ]);
        $repo->method('getScmItemsByCodes')->with(['534856'])->willReturn([
            '534856' => [
                ['servico' => 'M-710 - rele de tempo', 'subtotal_execucao' => 521.06, 'status' => 'SCM aprovado'],
                ['servico' => 'M-203 - conector', 'subtotal_execucao' => 277.16, 'status' => 'SCM negado'],
            ],
        ]);
        $repo->method('listEquipmentItems')->willReturn([
            [
                'pv_id' => 90,
                'pv_local' => 'MESQDTC',
                'equipamento' => 'SELF SPLIT 04',
                'equipamento_local' => 'MESQDTC',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 710,
                'descricao_lpu' => 'M-710_RELE DE TEMPO',
                'descricao' => null,
                'fatura' => 'lpu',
                'valor_total' => '521.06',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
            [
                'pv_id' => 90,
                'pv_local' => 'MESQDTC',
                'equipamento' => 'SELF SPLIT 04',
                'equipamento_local' => 'MESQDTC',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR',
                'descricao' => null,
                'fatura' => 'lpu',
                'valor_total' => '277.16',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
        ]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([
            ['descricao_lpu' => 'M-203_CONECTOR', 'descricao' => '', 'quantidade' => '36', 'valorTotal' => '383.76'],
            ['descricao_lpu' => 'M-710_RELE DE TEMPO', 'descricao' => '', 'quantidade' => '2', 'valorTotal' => '521.06'],
        ]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(1);
        $repo->method('totalPvValue')->willReturn(798.22);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $byKey = [];
        foreach ($result['statusBreakdown'] as $b) {
            $byKey[$b['key']] = $b;
        }

        $this->assertEqualsWithDelta(521.06, $byKey['scm_aprovado']['value'], 0.01);
        $this->assertSame(1, $byKey['scm_aprovado']['count']);
        $this->assertEqualsWithDelta(277.16, $byKey['negados']['value'], 0.01);
        $this->assertSame(1, $byKey['negados']['count']);
        $this->assertEqualsWithDelta(521.06, $result['totals']['totalFaturado'], 0.01);

        $this->assertEqualsWithDelta(521.06, (float) $result['financialByMonth'][0]['emitido'], 0.01);
        $this->assertEqualsWithDelta(521.06, (float) $result['financialByMonth'][1]['cobrado'], 0.01);
        $this->assertEqualsWithDelta(521.06, $result['topLocations'][0]['totalValue'], 0.01);
        $this->assertEqualsWithDelta(521.06, $result['topEquipment'][0]['totalValue'], 0.01);
        $this->assertSame('M-710_RELE DE TEMPO', $result['topServices'][0]['descricao_lpu']);
        $this->assertSame('M-203_CONECTOR', $result['topServices'][1]['descricao_lpu']);
        $this->assertEqualsWithDelta(106.60, (float) $result['topServices'][1]['valorTotal'], 0.01);
        $this->assertEqualsWithDelta(10.0, (float) $result['topServices'][1]['quantidade'], 0.01);
    }

    public function testAggregateApprovedItemsTableBuildsLpuAndFlpuRowsAndExcludesMixedScmDenied(): void
    {
        $items = [
            [
                'pv_id' => 10,
                'lpu_origem' => 'lpu_material_clima',
                'numero_item' => 66,
                'descricao_lpu' => 'FILTRO DE AR G4',
                'descricao' => 'MESQDTC - Self 01',
                'fatura' => 'lpu',
                'quantidade' => '3',
                'valor' => '143.55',
                'valor_total' => '430.65',
                'scm' => '541302',
                'status' => 'SCM aprovado',
            ],
            [
                'pv_id' => 11,
                'lpu_origem' => 'lpu_material_clima',
                'numero_item' => 66,
                'descricao_lpu' => 'FILTRO DE AR G4',
                'descricao' => 'MESQDTC - Self 02',
                'fatura' => 'lpu',
                'quantidade' => '7',
                'valor' => '143.55',
                'valor_total' => '1004.85',
                'scm' => '541302',
                'status' => 'SCM aprovado',
            ],
            [
                'pv_id' => 12,
                'lpu_origem' => 'lpu_material_clima',
                'numero_item' => 336,
                'descricao_lpu' => '',
                'descricao' => 'Oleo poliester especial',
                'fatura' => 'flpu',
                'quantidade' => '2',
                'valor' => '0.00',
                'valor_total' => '838.68',
                'scm' => '541303',
                'status' => 'SCM aprovado',
            ],
        ];

        $rows = PvDashboardService::aggregateApprovedItemsTable($items);

        $this->assertCount(2, $rows);
        $this->assertSame('LPU', $rows[0]['tipo']);
        $this->assertSame('66', $rows[0]['numeroItem']);
        $this->assertSame('FILTRO DE AR G4', $rows[0]['nome']);
        $this->assertEqualsWithDelta(10.0, $rows[0]['quantidade'], 0.01);
        $this->assertEqualsWithDelta(143.55, $rows[0]['valorUnitario'], 0.01);
        $this->assertEqualsWithDelta(1435.50, $rows[0]['valorTotal'], 0.01);

        $this->assertSame('FLPU', $rows[1]['tipo']);
        $this->assertSame('', $rows[1]['numeroItem']);
        $this->assertSame('Oleo poliester especial', $rows[1]['nome']);
        $this->assertEqualsWithDelta(2.0, $rows[1]['quantidade'], 0.01);
        $this->assertEqualsWithDelta(419.34, $rows[1]['valorUnitario'], 0.01);
        $this->assertEqualsWithDelta(838.68, $rows[1]['valorTotal'], 0.01);
    }

    public function testGetStatsDecrementsApprovedPvCountWhenAllItemsOfPvResolveToNegado(): void
    {
        $repo = $this->createMock(PvDashboardRepository::class);
        $repo->method('statusCounts')->willReturn([
            ['status' => 'SCM aprovado', 'count' => 1, 'totalValue' => '277.16'],
        ]);
        $repo->method('financialByMonth')->willReturn([]);
        $repo->method('listApprovedLocationItems')->willReturn([]);
        $repo->method('listMixedScmItemsForDashboard')->willReturn([
            [
                'pv_id' => 91,
                'data' => '2026-05-18',
                'ciclo' => '2026-06',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR',
                'descricao' => null,
                'fatura' => 'lpu',
                'quantidade' => '26',
                'valor_total' => '277.16',
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
        ]);
        $repo->method('getScmItemsByCodes')->with(['534856'])->willReturn([
            '534856' => [
                ['servico' => 'M-710 - rele de tempo', 'subtotal_execucao' => 521.06, 'status' => 'SCM aprovado'],
                ['servico' => 'M-203 - conector', 'subtotal_execucao' => 277.16, 'status' => 'SCM negado'],
            ],
        ]);
        $repo->method('listEquipmentItems')->willReturn([]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([
            ['descricao_lpu' => 'M-203_CONECTOR', 'descricao' => '', 'quantidade' => '36', 'valorTotal' => '383.76'],
            ['descricao_lpu' => 'M-710_RELE DE TEMPO', 'descricao' => '', 'quantidade' => '2', 'valorTotal' => '521.06'],
        ]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(1);
        $repo->method('totalPvValue')->willReturn(277.16);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $byKey = [];
        foreach ($result['statusBreakdown'] as $b) {
            $byKey[$b['key']] = $b;
        }

        $this->assertEqualsWithDelta(0.0, $byKey['scm_aprovado']['value'], 0.01);
        $this->assertSame(0, $byKey['scm_aprovado']['count']);
        $this->assertEqualsWithDelta(277.16, $byKey['negados']['value'], 0.01);
        $this->assertSame(1, $byKey['negados']['count']);
    }
}
