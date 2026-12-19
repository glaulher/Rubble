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

    public function testGetStatsSeparatesCanceladosAndNegadosCards(): void
    {
        $repo = $this->createMock(PvDashboardRepository::class);
        $repo->method('statusCounts')->willReturn([
            ['status' => 'SCM aprovado', 'count' => 5, 'totalValue' => '50000.00'],
            ['status' => 'Cancelado', 'count' => 2, 'totalValue' => '1500.00'],
            ['status' => 'SCM negado', 'count' => 3, 'totalValue' => '900.00'],
            ['status' => 'Aprovado aquisição/serviço', 'count' => 3, 'totalValue' => '20000.00'],
            ['status' => 'Aguardando envio', 'count' => 4, 'totalValue' => '8000.00'],
        ]);
        $repo->method('financialByMonth')->willReturn([]);
        $repo->method('listApprovedLocationItems')->willReturn([]);
        $repo->method('listEquipmentItems')->willReturn([]);
        $repo->method('listEquipmentSiteAliases')->willReturn([]);
        $repo->method('topMaterials')->willReturn([]);
        $repo->method('topServices')->willReturn([]);
        $repo->method('pvByMonth')->willReturn([]);
        $repo->method('listLocations')->willReturn([]);
        $repo->method('totalPvCount')->willReturn(17);
        $repo->method('totalPvValue')->willReturn(80400.00);

        $service = new PvDashboardService($repo);
        $result = $service->getStats();

        $byKey = [];
        foreach ($result['statusBreakdown'] as $b) {
            $byKey[$b['key']] = $b;
        }

        $this->assertCount(6, $result['statusBreakdown']);
        $this->assertArrayHasKey('cancelados', $byKey);
        $this->assertArrayHasKey('negados', $byKey);
        $this->assertArrayNotHasKey('cancelados_negados', $byKey);

        $this->assertSame('Cancelados', $byKey['cancelados']['label']);
        $this->assertSame(1500.0, $byKey['cancelados']['value']);
        $this->assertSame(2, $byKey['cancelados']['count']);

        $this->assertSame('Negados', $byKey['negados']['label']);
        $this->assertSame(900.0, $byKey['negados']['value']);
        $this->assertSame(3, $byKey['negados']['count']);
    }
}
