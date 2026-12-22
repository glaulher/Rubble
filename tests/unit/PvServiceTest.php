<?php

namespace Tests\Unit;

use App\Api\Entities\Pv;
use App\Api\Entities\PvItem;
use App\Api\Repositories\PvRepository;
use App\Api\Services\PvService;
use App\Api\Services\TicketService;
use PHPUnit\Framework\TestCase;

class PvServiceTest extends TestCase
{
    private function createMockRepo(): PvRepository
    {
        return $this->createMock(PvRepository::class);
    }

    private function createService(?PvRepository $repo = null, ?TicketService $ticketService = null): PvService
    {
        return new PvService(
            $repo ?? $this->createMock(PvRepository::class),
            $ticketService ?? $this->createMock(TicketService::class)
        );
    }

    // --- calculateItemTotalValue ---

    public function testCalculateItemTotalValueWithLpu(): void
    {
        $service = $this->createService();
        $item = ['quantidade' => '3', 'valor' => '100.50', 'fatura' => 'lpu'];
        $this->assertSame(301.5, $service->calculateItemTotalValue($item));
    }

    public function testCalculateItemTotalValueWithFlpu(): void
    {
        $service = $this->createService();
        $item = ['quantidade' => '2', 'valor_flpu' => '200', 'bdi' => '40', 'fatura' => 'flpu'];
        $this->assertSame(560.0, $service->calculateItemTotalValue($item));
    }

    public function testCalculateItemTotalValueWithFlpuNoBdi(): void
    {
        $service = $this->createService();
        $item = ['quantidade' => '2', 'valor_flpu' => '200', 'fatura' => 'flpu'];
        $this->assertSame(400.0, $service->calculateItemTotalValue($item));
    }

    public function testCalculateItemTotalValueDefaultsToQuantityOne(): void
    {
        $service = $this->createService();
        $item = ['valor' => '50', 'fatura' => 'lpu'];
        $this->assertSame(50.0, $service->calculateItemTotalValue($item));
    }

    public function testCalculateItemTotalValueDefaultsToLpu(): void
    {
        $service = $this->createService();
        $item = ['quantidade' => '4', 'valor' => '25'];
        $this->assertSame(100.0, $service->calculateItemTotalValue($item));
    }

    // --- generateNumberPv ---

    public function testGenerateNumberPvReturnsPrefixedSequence(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('26150');

        $service = $this->createService($repo);
        $result = $service->generateNumberPv();

        $this->assertStringStartsWith('26', $result);
        $this->assertSame('260151', $result);
    }

    public function testGenerateNumberPvHandlesNullMax(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn(null);

        $service = $this->createService($repo);
        $result = $service->generateNumberPv();

        $this->assertStringStartsWith('26', $result);
        $this->assertSame('260145', $result);
    }

    public function testGenerateNumberPvAppliesMinimumFloor(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('26001');

        $service = $this->createService($repo);
        $result = $service->generateNumberPv();

        $this->assertSame('260145', $result);
    }

    public function testGenerateNumberPvKeepsSequenceAboveFloor(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260150');

        $service = $this->createService($repo);
        $result = $service->generateNumberPv();

        $this->assertSame('260151', $result);
    }

    // --- listAll ---

    public function testListAllReturnsFormattedResponse(): void
    {
        $repo = $this->createMockRepo();
        $pv = new Pv(['id' => '1', 'numero_pv' => '26001', 'local' => 'Sala A', 'status' => 'ativo', 'equipamento_id' => '5']);

        $repo->method('listAll')->willReturn([$pv]);
        $repo->method('count')->willReturn(1);
        $repo->method('getTotalValue')->willReturn(1500.0);

        $service = $this->createService($repo);
        $result = $service->listAll();

        $this->assertArrayHasKey('items', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('total_valor', $result);
        $this->assertCount(1, $result['items']);
        $this->assertSame(1, $result['total']);
        $this->assertSame(1500.0, $result['total_valor']);
        $this->assertSame('26001', $result['items'][0]['numero_pv']);
    }

    public function testListAllWithFilters(): void
    {
        $repo = $this->createMockRepo();
        $pv = new Pv(['id' => '2', 'numero_pv' => '26002', 'local' => 'Sala B',             'status' => 'SCM aprovado', 'equipamento_id' => '10']);

        $repo->method('listAll')->willReturn([$pv]);
        $repo->method('count')->willReturn(1);
        $repo->method('getTotalValue')->willReturn(0.0);

        $service = $this->createService($repo);
        $result = $service->listAll(10, 0, 'Sala', 'scm aprovado', '2026-05');

        $this->assertCount(1, $result['items']);
        $this->assertSame('Sala B', $result['items'][0]['local']);
    }

    // --- getById ---

    public function testGetByIdReturnsArray(): void
    {
        $repo = $this->createMockRepo();
        $pv = new Pv(['id' => '1', 'numero_pv' => '26001', 'local' => 'Sala A', 'status' => 'ativo', 'equipamento_id' => '5']);

        $repo->method('getById')->willReturn($pv);

        $service = $this->createService($repo);
        $result = $service->getById(1);

        $this->assertIsArray($result);
        $this->assertSame(1, $result['id']);
    }

    public function testGetByIdReturnsNullWhenNotFound(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getById')->willReturn(null);

        $service = $this->createService($repo);
        $this->assertNull($service->getById(999));
    }

    // --- lookupLpuItem ---

    public function testLookupLpuItemReturnsData(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 150.0]);

        $service = $this->createService($repo);
        $result = $service->lookupLpuItem('lpu_material_clima', 100);

        $this->assertIsArray($result);
        $this->assertSame('Teste', $result['descricao']);
    }

    public function testLookupLpuItemReturnsNullForInvalidOrigin(): void
    {
        $repo = $this->createMockRepo();

        $service = $this->createService($repo);
        $result = $service->lookupLpuItem('invalid_origin', 100);

        $this->assertNull($result);
    }

    // --- searchLpuItems ---

    public function testSearchLpuItemsReturnsResults(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('searchLpuItems')->willReturn([
            ['numero_item' => 100, 'descricao' => 'Item A', 'valor' => 50.0],
        ]);

        $service = $this->createService($repo);
        $result = $service->searchLpuItems('lpu_material_clima', 'Item');

        $this->assertCount(1, $result);
    }

    public function testSearchLpuItemsReturnsEmptyForInvalidOrigin(): void
    {
        $service = $this->createService();
        $result = $service->searchLpuItems('invalid', 'test');
        $this->assertSame([], $result);
    }

    // --- save ---

    public function testSaveGeneratesNumberAndSavesItems(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260010');
        $repo->method('save')->willReturn(42);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 50.0]);

        $data = [
            'numero_pv' => '',
            'local' => 'Sala A',
            'status' => 'ativo',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 2, 'valor' => 50],
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->save($data);

        $this->assertSame(42, $result);
    }

    public function testSaveResolvesOsByEquipamentoId(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260010');
        $repo->method('save')->willReturn(42);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 50.0]);

        $repo->expects($this->once())
            ->method('lookupTicketByOsAndEquip')
            ->with('2233345', 5);

        $ticketService = $this->createMock(\App\Api\Services\TicketService::class);
        $ticketService->method('save')->willReturn(99);

        $service = $this->createService($repo, $ticketService);

        $data = [
            'local' => 'Sala A',
            'equipamento_id' => '5',
            'os' => '2233345',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 50],
            ],
        ];

        $service->save($data);
    }

    public function testSaveReusesExistingTicketByOsAndEquip(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260010');
        $repo->method('save')->willReturn(42);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 50.0]);

        $repo->expects($this->once())
            ->method('lookupTicketByOsAndEquip')
            ->with('2233345', 5)
            ->willReturn(['id' => 99, 'os' => '2233345']);

        $service = $this->createService($repo);

        $data = [
            'local' => 'Sala A',
            'equipamento_id' => '5',
            'os' => '2233345',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 50],
            ],
        ];

        $result = $service->save($data);

        $this->assertSame(42, $result);
    }

    public function testUpdateResolvesOsByEquipamentoId(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('update')->willReturn(true);
        $repo->method('deleteItemsByPvId')->willReturn(true);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 100.0]);

        $repo->expects($this->once())
            ->method('lookupTicketByOsAndEquip')
            ->with('2233345', 5);

        $ticketService = $this->createMock(\App\Api\Services\TicketService::class);
        $ticketService->method('save')->willReturn(99);

        $service = $this->createService($repo, $ticketService);

        $data = [
            'id' => '1',
            'local' => 'Sala A',
            'equipamento_id' => '5',
            'os' => '2233345',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 100],
            ],
        ];

        $service->update($data);
    }

    public function testSaveThrowsForInvalidLpuItem(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260010');
        $repo->method('lookupLpuItem')->willReturn(null);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Item LPU não encontrado');

        $data = [
            'local' => 'Sala A',
            'status' => 'ativo',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 999, 'quantidade' => 1, 'valor' => 50],
            ],
        ];

        $service = $this->createService($repo);
        $service->save($data);
    }

    public function testSaveUsesProvidedNumberPv(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('save')->willReturn(43);

        $data = [
            'numero_pv' => '26100',
            'local' => 'Sala B',
            'status' => 'ativo',
            'equipamento_id' => '5',
        ];

        $service = $this->createService($repo);
        $result = $service->save($data);

        $this->assertSame(43, $result);
    }

    // --- update ---

    public function testUpdateDeletesAndReplacesItems(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('update')->willReturn(true);
        $repo->method('deleteItemsByPvId')->willReturn(true);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Teste', 'valor' => 100.0]);

        $data = [
            'id' => '1',
            'local' => 'Sala A',
            'status' => 'SCM aprovado',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 100],
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->update($data);

        $this->assertTrue($result);
    }

    public function testUpdateThrowsForInvalidLpuItem(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('lookupLpuItem')->willReturn(null);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Item LPU não encontrado');

        $data = [
            'id' => '1',
            'local' => 'Sala A',
            'status' => 'SCM aprovado',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 999, 'quantidade' => 1, 'valor' => 50],
            ],
        ];

        $service = $this->createService($repo);
        $service->update($data);
    }

    // --- updateItemsByWorstStatus ---

    public function testUpdateItemsByWorstStatusDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('updateItemsByWorstStatus')->willReturn(true);

        $service = $this->createService($repo);
        $this->assertTrue($service->updateItemsByWorstStatus(1, 'cancelado'));
    }

    // --- listLocations ---

    public function testListLocationsDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('listLocations')->willReturn(['Sala A', 'Sala B']);

        $service = $this->createService($repo);
        $result = $service->listLocations();

        $this->assertCount(2, $result);
        $this->assertContains('Sala A', $result);
    }

    // --- duplicate ---

    public function testDuplicateCreatesNewPvFromSource(): void
    {
        $repo = $this->createMockRepo();

        $sourcePv = new Pv([
            'id' => '42',
            'numero_pv' => '260100',
            'local' => 'Sala A',
            'equipamento_id' => '5',
            'data' => '2026-07-30',
            'ciclo' => '2026-07',
            'ral' => 'ABC123',
            'worst_status' => 'Aguardando envio',
            'valor_total' => '100.00',
            'itens_count' => '1',
        ]);
        $sourceItem = new PvItem([
            'lpu_origem' => 'lpu_material_clima',
            'numero_item' => 100,
            'descricao_lpu' => 'Desc LPU',
            'descricao' => 'Desc livre',
            'quantidade' => 2,
            'valor' => 50.0,
            'valor_total' => 100.0,
            'fatura' => 'lpu',
            'status' => 'SCM aprovado',
        ]);
        $sourcePv->items = [$sourceItem];

        $repo->method('getById')->with(42)->willReturn($sourcePv);
        $repo->method('getMaxNumberPv')->willReturn('260150');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Desc LPU', 'valor' => 50.0, 'unidade' => 'UN']);
        $repo->method('save')->willReturn(43);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->method('saveOsLinks');

        $service = $this->createService($repo);
        $newId = $service->duplicate(42);

        $this->assertSame(43, $newId);
    }

    public function testDuplicateResetsItemStatus(): void
    {
        $repo = $this->createMockRepo();

        $sourcePv = new Pv([
            'id' => '42',
            'numero_pv' => '260100',
            'local' => 'Sala A',
            'equipamento_id' => '5',
        ]);
        $sourceItem = new PvItem([
            'lpu_origem' => 'lpu_material_clima',
            'numero_item' => 100,
            'descricao_lpu' => 'Desc LPU',
            'descricao' => 'Desc livre',
            'quantidade' => 2,
            'valor' => 50.0,
            'valor_total' => 100.0,
            'fatura' => 'lpu',
            'status' => 'SCM aprovado',
        ]);
        $sourcePv->items = [$sourceItem];

        $repo->method('getById')->with(42)->willReturn($sourcePv);
        $repo->method('getMaxNumberPv')->willReturn('260150');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Desc LPU', 'valor' => 50.0, 'unidade' => 'UN']);

        $repo->method('save')->willReturn(43);
        $repo->method('saveItem')->willReturnCallback(function ($item) {
            $this->assertSame('Aguardando envio', $item['status']);
            return 1;
        });
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->method('saveOsLinks');

        $service = $this->createService($repo);
        $service->duplicate(42);
    }

    public function testDuplicateThrowsWhenNotFound(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getById')->with(999)->willReturn(null);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('não encontrada');

        $service = $this->createService($repo);
        $service->duplicate(999);
    }

    // --- delete ---

    public function testDeleteDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('delete')->willReturn(true);

        $service = $this->createService($repo);
        $this->assertTrue($service->delete(1));
    }

    // --- getItemsForExport ---

    public function testGetItemsForExportDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getItemsByPvIds')->willReturn([1 => [['id' => 1]]]);

        $service = $this->createService($repo);
        $result = $service->getItemsForExport([1]);

        $this->assertArrayHasKey(1, $result);
    }

    // --- SCM cycle sync ---

    public function testSaveOverridesPvCycleFromLinkedScmDates(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260150');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Desc', 'valor' => 50.0, 'unidade' => 'UN']);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->expects($this->once())
            ->method('findScmDatesByCodes')
            ->with(['550001'])
            ->willReturn([
                ['scm' => '550001', 'data_validacao' => '2026-11-10', 'data_execucao' => '2026-10-05', 'data' => '2026-09-01'],
            ]);

        $savedPayload = null;
        $repo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (array $d) use (&$savedPayload): int {
                $savedPayload = $d;
                return 99;
            });

        $data = [
            'local' => 'Sala A',
            'ciclo' => '2026-01', // manual cycle must be overwritten by SCM date
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 50, 'scm' => '550001'],
            ],
        ];

        $service = $this->createService($repo);
        $id = $service->save($data);

        $this->assertSame(99, $id);
        $this->assertSame('2026-11', $savedPayload['ciclo']);
    }

    public function testUpdateOverridesPvCycleFromLinkedScmFallbackDate(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Desc', 'valor' => 50.0, 'unidade' => 'UN']);
        $repo->method('deleteItemsByPvId')->willReturn(true);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->expects($this->once())
            ->method('findScmDatesByCodes')
            ->with(['550002'])
            ->willReturn([
                ['scm' => '550002', 'data_validacao' => null, 'data_execucao' => '2026-10-18', 'data' => '2026-09-01'],
            ]);

        $updatedPayload = null;
        $repo->expects($this->once())
            ->method('update')
            ->willReturnCallback(function (array $d) use (&$updatedPayload): bool {
                $updatedPayload = $d;
                return true;
            });

        $data = [
            'id' => '7',
            'local' => 'Sala B',
            'ciclo' => '2026-03',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 50, 'scm' => '550002'],
            ],
        ];

        $service = $this->createService($repo);
        $ok = $service->update($data);

        $this->assertTrue($ok);
        $this->assertSame('2026-10', $updatedPayload['ciclo']);
    }

    public function testSavePreservesProvidedCycleWhenLinkedScmHasNoDates(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getMaxNumberPv')->willReturn('260150');
        $repo->method('lookupLpuItem')->willReturn(['descricao' => 'Desc', 'valor' => 50.0, 'unidade' => 'UN']);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('Aguardando envio');
        $repo->expects($this->once())
            ->method('findScmDatesByCodes')
            ->with(['550003'])
            ->willReturn([
                ['scm' => '550003', 'data_validacao' => null, 'data_execucao' => null, 'data' => null],
            ]);

        $savedPayload = null;
        $repo->expects($this->once())
            ->method('save')
            ->willReturnCallback(function (array $d) use (&$savedPayload): int {
                $savedPayload = $d;
                return 100;
            });

        $data = [
            'local' => 'Sala C',
            'ciclo' => '2026-05',
            'equipamento_id' => '5',
            'itens' => [
                ['fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 100, 'quantidade' => 1, 'valor' => 50, 'scm' => '550003'],
            ],
        ];

        $service = $this->createService($repo);
        $service->save($data);

        $this->assertSame('2026-05', $savedPayload['ciclo']);
    }

    public function testLookupLpuItemReturnsOldItemNumberForCivilLpu(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('lookupLpuItem')
            ->with('civil_lpu', 705, PvService::LPU_TABLES)
            ->willReturn([
                'descricao' => 'M-705_rele de tempo 0,6 a 6 minutos 127/220v',
                'valor' => 296.61,
                'unidade' => 'Unidade',
                'numero_item_antigo' => 710,
            ]);

        $service = $this->createService($repo);
        $result = $service->lookupLpuItem('lpu_civil', 705);

        $this->assertNotNull($result);
        $this->assertSame(710, $result['numero_item_antigo']);
    }

    public function testUpdateAllowsUnchangedLegacyLpuItemMissingFromCurrentCatalog(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('lookupLpuItem')->willReturn(null);
        $repo->method('getItemsByPvId')->with(7)->willReturn([
            new PvItem([
                'id' => 11,
                'pv_id' => 7,
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 2406,
                'descricao_lpu' => 'S-2406_ELETROMECÂNICO SOBREAVISO Téc.I',
                'valor' => 19.25,
                'quantidade' => 2,
                'fatura' => 'lpu',
            ]),
        ]);
        $repo->method('update')->willReturn(true);
        $repo->method('deleteItemsByPvId')->willReturn(true);
        $repo->method('saveItem')->willReturn(1);
        $repo->method('getWorstStatus')->willReturn('SCM aprovado');

        $service = $this->createService($repo);
        $ok = $service->update([
            'id' => '7',
            'local' => 'Sala B',
            'equipamento_id' => '5',
            'itens' => [
                [
                    'fatura' => 'lpu',
                    'lpu_origem' => 'lpu_civil',
                    'numero_item' => 2406,
                    'descricao_lpu' => 'S-2406_ELETROMECÂNICO SOBREAVISO Téc.I',
                    'quantidade' => 2,
                    'valor' => 19.25,
                    'status' => 'SCM aprovado',
                ],
            ],
        ]);

        $this->assertTrue($ok);
    }

    public function testUpdateRejectsNewOrChangedLpuItemMissingFromCurrentCatalog(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('lookupLpuItem')->willReturn(null);
        $repo->method('getItemsByPvId')->with(7)->willReturn([
            new PvItem([
                'id' => 11,
                'pv_id' => 7,
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 2406,
                'valor' => 19.25,
                'fatura' => 'lpu',
            ]),
        ]);

        $service = $this->createService($repo);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Item LPU não encontrado');

        $service->update([
            'id' => '7',
            'local' => 'Sala B',
            'equipamento_id' => '5',
            'itens' => [
                [
                    'fatura' => 'lpu',
                    'lpu_origem' => 'lpu_civil',
                    'numero_item' => 9999,
                    'quantidade' => 1,
                    'valor' => 10.0,
                ],
            ],
        ]);
    }
}
