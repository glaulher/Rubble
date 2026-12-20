<?php

namespace Tests\Unit;

use App\Api\Repositories\ScmRepository;
use App\Api\Services\ScmService;
use PHPUnit\Framework\TestCase;

class ScmServiceTest extends TestCase
{
    private function createMockRepo(): ScmRepository
    {
        return $this->createMock(ScmRepository::class);
    }

    private function createService(?ScmRepository $repo = null): ScmService
    {
        return new ScmService(
            $repo ?? $this->createMockRepo()
        );
    }

    // --- listAll ---

    public function testListAllDelegatesToRepositoryWithDefaultExcludedStatuses(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('listAll')
            ->with(20, 0, '', null, null, [], null, [], null, ['SCM em aberto'])
            ->willReturn([
                ['id' => 1, 'scm' => '522386', 'status' => 'SCM aprovado'],
            ]);
        $repo->expects($this->once())
            ->method('count')
            ->with('', null, null, [], null, [], null, ['SCM em aberto'])
            ->willReturn(1);
        $repo->expects($this->once())
            ->method('getTotalValue')
            ->with('', null, null, [], null, [], null, ['SCM em aberto'])
            ->willReturn(5000.0);

        $service = $this->createService($repo);
        $result = $service->listAll(20, 0);

        $this->assertArrayHasKey('items', $result);
        $this->assertArrayHasKey('total', $result);
        $this->assertArrayHasKey('total_valor', $result);
        $this->assertCount(1, $result['items']);
        $this->assertSame(1, $result['total']);
        $this->assertSame(5000.0, $result['total_valor']);
    }

    public function testListAllIncludesScmEmAbertoWhenExplicitlyFiltered(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('listAll')
            ->with(20, 0, '', null, null, [], 'SCM em aberto', [], null, [])
            ->willReturn([
                ['id' => 2, 'scm' => '599999', 'status' => 'SCM em aberto'],
            ]);
        $repo->expects($this->once())
            ->method('count')
            ->with('', null, null, [], 'SCM em aberto', [], null, [])
            ->willReturn(1);
        $repo->expects($this->once())
            ->method('getTotalValue')
            ->with('', null, null, [], 'SCM em aberto', [], null, [])
            ->willReturn(2500.0);

        $service = $this->createService($repo);
        $result = $service->listAll(20, 0, '', null, null, [], 'SCM em aberto');

        $this->assertSame(1, $result['total']);
        $this->assertSame('SCM em aberto', $result['items'][0]['status']);
    }

    public function testListAllWithFilters(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('listAll')->willReturn([]);
        $repo->method('count')->willReturn(0);
        $repo->method('getTotalValue')->willReturn(0.0);

        $service = $this->createService($repo);
        $result = $service->listAll(20, 0, 'RSD', '2026-01-01', '2026-12-31', ['Residencial'], 'SCM aprovado');

        $this->assertSame(0, $result['total']);
    }

    // --- getById ---

    public function testGetByIdReturnsArray(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getById')->willReturn([
            'id' => 1,
            'scm' => '522386',
            'status' => 'SCM aprovado',
            'items' => [],
        ]);

        $service = $this->createService($repo);
        $result = $service->getById(1);

        $this->assertIsArray($result);
        $this->assertSame(1, $result['id']);
        $this->assertSame('522386', $result['scm']);
    }

    public function testGetByIdReturnsNullWhenNotFound(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('getById')->willReturn(null);

        $service = $this->createService($repo);
        $this->assertNull($service->getById(999));
    }

    // --- delete ---

    public function testDeleteDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('delete')
            ->with(1)
            ->willReturn(true);

        $service = $this->createService($repo);
        $this->assertTrue($service->delete(1));
    }

    public function testDeleteReturnsFalseWhenNotFound(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('delete')->willReturn(false);

        $service = $this->createService($repo);
        $this->assertFalse($service->delete(999));
    }

    // --- segments ---

    public function testSegmentsDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('segments')
            ->willReturn(['Residencial', 'Empresarial']);

        $service = $this->createService($repo);
        $result = $service->segments();

        $this->assertCount(2, $result);
        $this->assertContains('Residencial', $result);
    }

    // --- sites ---

    public function testSitesDelegatesToRepository(): void
    {
        $repo = $this->createMockRepo();
        $repo->expects($this->once())
            ->method('sites')
            ->willReturn(['RSD', 'BGI', 'MCEBC']);

        $service = $this->createService($repo);
        $result = $service->sites();

        $this->assertCount(3, $result);
        $this->assertContains('RSD', $result);
    }

    // --- resolveEquipmentId ---

    public function testResolveEquipmentIdReturnsExactMatch(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')
            ->with('RSD')
            ->willReturn(['id' => 5]);
        $repo->expects($this->never())
            ->method('findEquipmentByEnderecoLike');

        $service = $this->createService($repo);
        $result = $service->resolveEquipmentId('RSD');

        $this->assertSame(5, $result);
    }

    public function testResolveEquipmentIdFallsBackToFuzzy(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')
            ->with('RSD')
            ->willReturn(null);
        $repo->method('findEquipmentByEnderecoLike')
            ->with('RSD')
            ->willReturn(['id' => 10]);

        $service = $this->createService($repo);
        $result = $service->resolveEquipmentId('RSD');

        $this->assertSame(10, $result);
    }

    public function testResolveEquipmentIdReturnsNullWhenNoMatch(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(null);
        $repo->method('findEquipmentByEnderecoLike')->willReturn(null);

        $service = $this->createService($repo);
        $result = $service->resolveEquipmentId('UNKNOWN');

        $this->assertNull($result);
    }

    // --- importBatch ---

    public function testImportBatchWithEmptyRows(): void
    {
        $repo = $this->createMockRepo();

        $service = $this->createService($repo);
        $result = $service->importBatch([]);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertEmpty($result['errors']);
    }

    public function testImportBatchImportsAbertoStatusAsScmEmAberto(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->expects($this->once())
            ->method('upsert')
            ->with($this->callback(function ($data) {
                return $data['scm'] === '522386';
            }))
            ->willReturn(true);
        $repo->expects($this->once())
            ->method('upsertItems')
            ->with(1, $this->callback(function ($items) {
                return isset($items[0]['status']) && $items[0]['status'] === 'SCM em aberto';
            }))
            ->willReturn(true);

        $rows = [
            [
                'SCM' => '522386',
                'DATA' => '01/06/2026',
                'ATIVIDADE' => 'Manutenção',
                'SITE' => 'RSD',
                'CIDADE' => 'Resende',
                'ABERTURA' => '01/06/2026',
                'STATUS' => 'EM ABERTO',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => 'MCEBC',
                'SEGMENTO' => 'Residencial',
                'OBS' => '',
                'SERVIÇO' => 'Troca de filtro',
                'UNIDADE' => 'UN',
                'VALOR' => '150.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '150.00',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
    }

    public function testImportBatchImportsAbertoVariants(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 2]);
        $repo->expects($this->once())
            ->method('upsert')
            ->with($this->callback(function ($data) {
                return $data['scm'] === '522387';
            }))
            ->willReturn(true);
        $repo->expects($this->once())
            ->method('upsertItems')
            ->with(2, $this->callback(function ($items) {
                return isset($items[0]['status']) && $items[0]['status'] === 'SCM em aberto';
            }))
            ->willReturn(true);

        $rows = [
            [
                'SCM' => '522387',
                'STATUS' => 'ABERTO',
                'SITE' => 'RSD',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['skipped']);
    }

    public function testImportBatchDropsEmptyScmCode(): void
    {
        $repo = $this->createMockRepo();

        $rows = [
            [
                'SCM' => '',
                'STATUS' => 'GERADO',
                'SITE' => 'RSD',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertEmpty($result['errors']);
    }

    public function testImportBatchCreatesNewRecord(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);
        $repo->method('updatePvItemStatusByScm')->willReturn(0);

        $rows = [
            [
                'SCM' => '522386',
                'DATA' => '01/06/2026 10:00',
                'ATIVIDADE' => 'Manutenção preventiva',
                'SITE' => 'RSD',
                'CIDADE' => 'Resende',
                'ABERTURA' => '01/06/2026',
                'STATUS' => 'GERADO',
                'DATA_EXECUÇÃO' => '02/06/2026 08:00',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => 'Medição teste',
                'ORIGEM' => 'MCEBC',
                'SEGMENTO' => 'Residencial',
                'OBS' => 'Observação teste',
                'SERVIÇO' => 'Troca de filtro',
                'UNIDADE' => 'UN',
                'VALOR' => '150.00',
                'QTDE_EXECUÇÃO' => '2',
                'SUBTOTAL_EXECUÇÃO' => '300.00',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['skipped']);
        $this->assertEmpty($result['errors']);
    }

    public function testImportBatchUpdatesExistingRecord(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(
            ['id' => 5],
            ['id' => 5]
        );
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);
        $repo->method('updatePvItemStatusByScm')->willReturn(0);

        $rows = [
            [
                'SCM' => '522386',
                'DATA' => '01/06/2026',
                'ATIVIDADE' => 'Manutenção',
                'SITE' => 'RSD',
                'CIDADE' => 'Resende',
                'ABERTURA' => '',
                'STATUS' => 'GERADO',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => '',
                'SEGMENTO' => '',
                'OBS' => '',
                'SERVIÇO' => 'Serviço teste',
                'UNIDADE' => 'HH',
                'VALOR' => '200.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '200.00',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(0, $result['imported']);
        $this->assertSame(1, $result['updated']);
    }

    public function testImportBatchMapsNegadoStatus(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);

        $repo->expects($this->once())
            ->method('updatePvItemStatusByScm')
            ->with('522386', 'SCM negado');

        $rows = [
            [
                'SCM' => '522386',
                'STATUS' => 'NEGADO',
                'SITE' => 'RSD',
                'DATA' => '',
                'ATIVIDADE' => '',
                'CIDADE' => '',
                'ABERTURA' => '',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => '',
                'SEGMENTO' => '',
                'OBS' => '',
                'SERVIÇO' => '',
                'UNIDADE' => '',
                'VALOR' => '0',
                'QTDE_EXECUÇÃO' => '0',
                'SUBTOTAL_EXECUÇÃO' => '0',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
    }

    public function testImportBatchGroupsMultipleItemsByScm(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);
        $repo->method('updatePvItemStatusByScm')->willReturn(0);

        $rows = [
            [
                'SCM' => '522386',
                'STATUS' => 'GERADO',
                'SITE' => 'RSD',
                'DATA' => '01/06/2026',
                'ATIVIDADE' => 'Atividade',
                'CIDADE' => 'Resende',
                'ABERTURA' => '',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => '',
                'SEGMENTO' => '',
                'OBS' => '',
                'SERVIÇO' => 'Serviço A',
                'UNIDADE' => 'UN',
                'VALOR' => '100.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100.00',
            ],
            [
                'SCM' => '522386',
                'STATUS' => 'GERADO',
                'SITE' => 'RSD',
                'DATA' => '01/06/2026',
                'ATIVIDADE' => 'Atividade',
                'CIDADE' => 'Resende',
                'ABERTURA' => '',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => '',
                'SEGMENTO' => '',
                'OBS' => '',
                'SERVIÇO' => 'Serviço B',
                'UNIDADE' => 'HH',
                'VALOR' => '200.00',
                'QTDE_EXECUÇÃO' => '2',
                'SUBTOTAL_EXECUÇÃO' => '400.00',
            ],
        ];

        $repo->expects($this->once())
            ->method('upsertItems')
            ->with(1, $this->callback(fn($items) => count($items) === 2));

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['skipped']);
    }

    public function testImportBatchParsesDatesWithSecondsToDateOnly(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsertItems')->willReturn(true);
        $repo->method('updatePvItemStatusByScm')->willReturn(0);

        $captured = null;
        $repo->method('upsert')->willReturnCallback(function (array $data) use (&$captured): bool {
            $captured = $data;
            return true;
        });

        $rows = [
            [
                'SCM' => '538245',
                'DATA' => '06/08/2026 10:24:04',
                'ATIVIDADE' => 'Manutenção corretiva',
                'SITE' => 'NITB9DTC',
                'CIDADE' => 'Niterói',
                'ABERTURA' => 'CLIMATIZACAO',
                'STATUS' => 'GERADO',
                'DATA_EXECUÇÃO' => '2026-08-06 10:36:17',
                'DATA_VALIDAÇÃO' => '2026-01-21 01:40:37',
                'MEDIÇÃO' => '',
                'ORIGEM' => 'RESIDENCIAL',
                'SEGMENTO' => 'PEÇAS',
                'OBS' => '',
                'SERVIÇO' => 'Serviço teste',
                'UNIDADE' => 'UN',
                'VALOR' => '100.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100.00',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame('2026-08-06', $captured['data']);
        $this->assertSame('2026-08-06', $captured['data_execucao']);
        $this->assertSame('2026-01-21', $captured['data_validacao']);
    }

    public function testImportBatchKeepsNullWhenDateColumnsEmpty(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsertItems')->willReturn(true);
        $repo->method('updatePvItemStatusByScm')->willReturn(0);

        $captured = null;
        $repo->method('upsert')->willReturnCallback(function (array $data) use (&$captured): bool {
            $captured = $data;
            return true;
        });

        $rows = [
            [
                'SCM' => '538245',
                'DATA' => '',
                'ATIVIDADE' => 'Manutenção corretiva',
                'SITE' => 'NITB9DTC',
                'CIDADE' => 'Niterói',
                'ABERTURA' => '',
                'STATUS' => 'GERADO',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'MEDIÇÃO' => '',
                'ORIGEM' => '',
                'SEGMENTO' => '',
                'OBS' => '',
                'SERVIÇO' => 'Serviço teste',
                'UNIDADE' => 'UN',
                'VALOR' => '100.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100.00',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertNull($captured['data']);
        $this->assertNull($captured['data_execucao']);
        $this->assertNull($captured['data_validacao']);
    }

    public function testDetermineCycleExtractsYearMonth(): void
    {
        $service = $this->createService();

        $this->assertSame('2026-09', $service->determineCycle(['data_validacao' => '2026-09-15', 'data' => '2026-08-01']));
        $this->assertSame('2026-08', $service->determineCycle(['data_execucao' => '2026-08-20', 'data' => '2026-08-01']));
        $this->assertSame('2026-07', $service->determineCycle(['data' => '2026-07-05']));
        $this->assertNull($service->determineCycle([]));
    }

    public function testImportBatchInvokesAutoLinkOnPreventiveCycle(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 1]);
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);

        $cycleService = $this->createMock(\App\Api\Services\PreventiveCycleService::class);
        $cycleService->expects($this->once())
            ->method('autoLinkScms')
            ->with('2026-09')
            ->willReturn(['ciclo' => '2026-09', 'linked' => 12]);

        $service = new ScmService($repo, $cycleService);

        $rows = [
            [
                'SCM' => '539250',
                'DATA' => '01/09/2026',
                'ATIVIDADE' => 'PREVENTIVA ON GOING',
                'SITE' => 'RJOREC',
                'CIDADE' => 'Rio de Janeiro',
                'STATUS' => 'GERADO',
                'DATA_VALIDAÇÃO' => '15/09/2026',
                'SEGMENTO' => 'PREVENTIVA ON GOING',
                'ORIGEM' => 'RESIDENCIAL',
                'SERVIÇO' => 'Manutenção',
                'UNIDADE' => 'UN',
                'VALOR' => '100.00',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100.00',
            ],
        ];

        $result = $service->importBatch($rows);

        $this->assertSame(1, $result['imported']);
        $this->assertSame(12, $result['auto_linked']);
    }

    public function testImportBatchSyncsPvCycleFromExistingCoalescedOrNewDatesIncludingVerificado(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(
            ['id' => 10],
            ['id' => 10, 'scm' => '540001', 'data_validacao' => '2026-10-12', 'data_execucao' => '2026-09-28', 'data' => '2026-09-01'],
            null,
            ['id' => 11, 'scm' => '540002', 'data_validacao' => null, 'data_execucao' => '2026-11-05', 'data' => '2026-10-20']
        );
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);

        $syncCalls = [];
        $repo->expects($this->exactly(2))
            ->method('updatePvCycleByScm')
            ->willReturnCallback(function (string $scmCode, string $cycle) use (&$syncCalls): int {
                $syncCalls[] = [$scmCode, $cycle];
                return 1;
            });

        $rows = [
            [
                'SCM' => '540001',
                'DATA' => '',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'STATUS' => 'CONFERIDO', // maps to SCM verificado (outside PV_SYNC_STATUSES)
                'SITE' => 'RSD',
                'SERVIÇO' => 'Item 1',
                'UNIDADE' => 'UN',
                'VALOR' => '100',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100',
            ],
            [
                'SCM' => '540002',
                'DATA' => '20/10/2026',
                'DATA_EXECUÇÃO' => '05/11/2026',
                'DATA_VALIDAÇÃO' => '',
                'STATUS' => 'GERADO',
                'SITE' => 'RSD',
                'SERVIÇO' => 'Item 2',
                'UNIDADE' => 'UN',
                'VALOR' => '200',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '200',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame([['540001', '2026-10'], ['540002', '2026-11']], $syncCalls);
        $this->assertSame(2, $result['pv_cycles_updated']);
    }

    public function testImportBatchSkipsPvCycleSyncWhenScmHasNoDates(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(
            null,
            ['id' => 12, 'scm' => '540003', 'data_validacao' => null, 'data_execucao' => null, 'data' => null]
        );
        $repo->method('upsert')->willReturn(true);
        $repo->method('upsertItems')->willReturn(true);
        $repo->expects($this->never())->method('updatePvCycleByScm');

        $rows = [
            [
                'SCM' => '540003',
                'DATA' => '',
                'DATA_EXECUÇÃO' => '',
                'DATA_VALIDAÇÃO' => '',
                'STATUS' => 'GERADO',
                'SITE' => 'RSD',
                'SERVIÇO' => 'Item 3',
                'UNIDADE' => 'UN',
                'VALOR' => '50',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '50',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(0, $result['pv_cycles_updated']);
    }

    public function testImportBatchMapsValidadoVerificadoAndConferidoDistinctly(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findByScmCode')->willReturnOnConsecutiveCalls(
            null,
            ['id' => 21, 'scm' => '540010', 'data_validacao' => '2026-12-10', 'data_execucao' => null, 'data' => '2026-12-01'],
            null,
            ['id' => 22, 'scm' => '540011', 'data_validacao' => null, 'data_execucao' => '2026-12-11', 'data' => '2026-12-01']
        );
        $repo->method('upsert')->willReturn(true);

        $savedStatuses = [];
        $repo->expects($this->exactly(2))
            ->method('upsertItems')
            ->willReturnCallback(function (int $scmId, array $items) use (&$savedStatuses): bool {
                foreach ($items as $item) {
                    $savedStatuses[] = $item['status'];
                }
                return true;
            });

        $rows = [
            [
                'SCM' => '540010',
                'DATA' => '01/12/2026',
                'STATUS' => 'VALIDADO',
                'SITE' => 'RSD',
                'SERVIÇO' => 'Item Validado',
                'UNIDADE' => 'UN',
                'VALOR' => '100',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100',
            ],
            [
                'SCM' => '540011',
                'DATA' => '01/12/2026',
                'STATUS' => 'VERIFICADO',
                'SITE' => 'RSD',
                'SERVIÇO' => 'Item Verificado',
                'UNIDADE' => 'UN',
                'VALOR' => '200',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '200',
            ],
        ];

        $service = $this->createService($repo);
        $result = $service->importBatch($rows);

        $this->assertSame(2, $result['imported']);
        $this->assertSame(['SCM validado', 'SCM verificado'], $savedStatuses);
    }

    public function testResolvePvItemValueUpdatesHandlesLpuFlpuBijectionAndBlocksNtoOne(): void
    {
        // 1. Direct 1:1 LPU update (qty + price readjustment)
        $lpuUpdates = ScmService::resolvePvItemValueUpdates(
            [[
                'id' => 10,
                'fatura' => 'lpu',
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 1129,
                'descricao_lpu' => 'M-1129_GÁS NITROGÊNIO',
                'descricao' => '',
                'quantidade' => 4.0,
                'valor' => 39.05,
                'valor_flpu' => null,
                'bdi' => null,
                'valor_total' => 156.20,
                'status' => 'SCM aprovado',
            ]],
            [[
                'servico' => 'M-1129 - Gás nitrogênio',
                'valor' => 84.55,
                'qtde_execucao' => 4.0,
                'subtotal_execucao' => 338.20,
                'status' => 'SCM aprovado',
            ]]
        );
        $this->assertCount(1, $lpuUpdates);
        $this->assertSame(10, $lpuUpdates[0]['id']);
        $this->assertEquals(84.55, $lpuUpdates[0]['valor']);
        $this->assertNull($lpuUpdates[0]['valor_flpu']);
        $this->assertEquals(338.20, $lpuUpdates[0]['valor_total']);

        // 2. Direct 1:1 FLPU update with 40% BDI adjusts valor_flpu consistently
        $flpuUpdates = ScmService::resolvePvItemValueUpdates(
            [[
                'id' => 20,
                'fatura' => 'flpu',
                'lpu_origem' => '',
                'numero_item' => 0,
                'descricao_lpu' => '6 tansdutores',
                'descricao' => '6 tansdutores',
                'quantidade' => 6.0,
                'valor' => 2078.00,
                'valor_flpu' => 17455.20,
                'bdi' => 40.0,
                'valor_total' => 12468.00,
                'status' => 'SCM aprovado',
            ]],
            [[
                'servico' => 'SPOT - ITEM SPOT Sensor control module',
                'valor' => 0.0,
                'qtde_execucao' => 6.0,
                'subtotal_execucao' => 17455.20,
                'status' => 'SCM aprovado',
            ]]
        );
        $this->assertCount(1, $flpuUpdates);
        $this->assertEquals(2078.00, $flpuUpdates[0]['valor_flpu']);
        $this->assertEquals(17455.20, $flpuUpdates[0]['valor_total']);

        // 3. N:1 shared SCM (e.g. PV 260307 with 4 items sharing 1 consolidated SCM row) MUST NOT overwrite
        $sharedNtoOne = ScmService::resolvePvItemValueUpdates(
            [
                ['id' => 31, 'fatura' => 'lpu', 'numero_item' => 66, 'quantidade' => 3, 'valor' => 143.55, 'valor_total' => 430.65, 'status' => 'SCM aprovado'],
                ['id' => 32, 'fatura' => 'lpu', 'numero_item' => 66, 'quantidade' => 3, 'valor' => 143.55, 'valor_total' => 430.65, 'status' => 'SCM aprovado'],
            ],
            [
                ['servico' => '66 - FILTRO G4', 'valor' => 143.55, 'qtde_execucao' => 6.0, 'subtotal_execucao' => 861.30, 'status' => 'SCM aprovado'],
            ]
        );
        $this->assertSame([], $sharedNtoOne);

        // 4. Non-approved SCM item or Cancelado PV item MUST NOT update
        $nonApproved = ScmService::resolvePvItemValueUpdates(
            [['id' => 41, 'fatura' => 'lpu', 'quantidade' => 1, 'valor' => 100, 'valor_total' => 100, 'status' => 'SCM aprovado']],
            [['servico' => 'Item', 'valor' => 150, 'qtde_execucao' => 1, 'subtotal_execucao' => 150, 'status' => 'SCM enviado']]
        );
        $this->assertSame([], $nonApproved);

        $cancelledPv = ScmService::resolvePvItemValueUpdates(
            [['id' => 42, 'fatura' => 'lpu', 'quantidade' => 1, 'valor' => 100, 'valor_total' => 100, 'status' => 'Cancelado']],
            [['servico' => 'Item', 'valor' => 150, 'qtde_execucao' => 1, 'subtotal_execucao' => 150, 'status' => 'SCM aprovado']]
        );
        $this->assertSame([], $cancelledPv);

        // 5. Strict N:N bijection updates unique matches and skips collisions
        $bijectionUpdates = ScmService::resolvePvItemValueUpdates(
            [
                ['id' => 51, 'fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 10, 'descricao_lpu' => 'Item 10', 'quantidade' => 1, 'valor' => 50, 'valor_total' => 50, 'status' => 'SCM aprovado'],
                ['id' => 52, 'fatura' => 'lpu', 'lpu_origem' => 'lpu_material_clima', 'numero_item' => 20, 'descricao_lpu' => 'Item 20', 'quantidade' => 2, 'valor' => 30, 'valor_total' => 60, 'status' => 'SCM aprovado'],
            ],
            [
                ['servico' => '10 - Item 10', 'valor' => 50, 'qtde_execucao' => 1, 'subtotal_execucao' => 50.25, 'status' => 'SCM aprovado'],
                ['servico' => '20 - Item 20', 'valor' => 30, 'qtde_execucao' => 2, 'subtotal_execucao' => 60.00, 'status' => 'SCM aprovado'],
            ]
        );
        $this->assertCount(1, $bijectionUpdates);
        $this->assertSame(51, $bijectionUpdates[0]['id']);
        $this->assertEquals(50.25, $bijectionUpdates[0]['valor_total']);

        // 6. Items whose valor_total already matches subtotal_execucao MUST NOT be touched even if qty/unit differ
        $equalTotalSkipped = ScmService::resolvePvItemValueUpdates(
            [[
                'id' => 61,
                'fatura' => 'flpu',
                'bdi' => 40.0,
                'valor_flpu' => 429.66,
                'quantidade' => 2.0,
                'valor' => 0.0,
                'valor_total' => 1203.05,
                'status' => 'SCM aprovado',
            ]],
            [[
                'servico' => 'SPOT - ITEM SPOT Oleo',
                'valor' => 0.0,
                'qtde_execucao' => 1.0,
                'subtotal_execucao' => 1203.05,
                'status' => 'SCM aprovado',
            ]]
        );
        $this->assertSame([], $equalTotalSkipped);
    }

    public function testReconcileAllLinkedPvValuesRespectsDryRunAndAppliesUpdates(): void
    {
        $repo = $this->createMockRepo();
        $repo->method('findLinkedScmCodesWithApprovedItems')->willReturn(['540419']);
        $repo->method('findByScmCode')->with('540419')->willReturn(['id' => 99, 'scm' => '540419']);
        $repo->method('getItems')->with(99)->willReturn([[
            'servico' => 'M-1129 - Gás nitrogênio',
            'valor' => 84.55,
            'qtde_execucao' => 4.0,
            'subtotal_execucao' => 338.20,
            'status' => 'SCM aprovado',
        ]]);
        $repo->method('findPvItemsByScmCode')->with('540419')->willReturn([[
            'id' => 701,
            'numero_pv' => '260312',
            'fatura' => 'lpu',
            'lpu_origem' => 'lpu_civil',
            'numero_item' => 1129,
            'descricao_lpu' => 'M-1129_GÁS NITROGÊNIO',
            'descricao' => '',
            'quantidade' => 4.0,
            'valor' => 39.05,
            'valor_flpu' => null,
            'bdi' => null,
            'valor_total' => 156.20,
            'status' => 'SCM aprovado',
        ]]);

        $repo->expects($this->never())->method('updatePvItemValuesById');

        $service = $this->createService($repo);
        $drySummary = $service->reconcileAllLinkedPvValues(true);

        $this->assertSame(1, $drySummary['scms_checked']);
        $this->assertSame(1, $drySummary['items_matched']);
        $this->assertSame(0, $drySummary['items_updated']);
        $this->assertCount(1, $drySummary['changes']);
        $this->assertEquals(156.20, $drySummary['changes'][0]['old_valor_total']);
        $this->assertEquals(338.20, $drySummary['changes'][0]['new_valor_total']);

        $applyRepo = $this->createMockRepo();
        $applyRepo->method('findLinkedScmCodesWithApprovedItems')->willReturn(['540419']);
        $applyRepo->method('findByScmCode')->with('540419')->willReturn(['id' => 99, 'scm' => '540419']);
        $applyRepo->method('getItems')->with(99)->willReturn([[
            'servico' => 'M-1129 - Gás nitrogênio',
            'valor' => 84.55,
            'qtde_execucao' => 4.0,
            'subtotal_execucao' => 338.20,
            'status' => 'SCM aprovado',
        ]]);
        $applyRepo->method('findPvItemsByScmCode')->with('540419')->willReturn([[
            'id' => 701,
            'numero_pv' => '260312',
            'fatura' => 'lpu',
            'lpu_origem' => 'lpu_civil',
            'numero_item' => 1129,
            'descricao_lpu' => 'M-1129_GÁS NITROGÊNIO',
            'descricao' => '',
            'quantidade' => 4.0,
            'valor' => 39.05,
            'valor_flpu' => null,
            'bdi' => null,
            'valor_total' => 156.20,
            'status' => 'SCM aprovado',
        ]]);
        $applyRepo->expects($this->once())
            ->method('updatePvItemValuesById')
            ->with(701, 4.0, 84.55, null, 338.20)
            ->willReturn(true);

        $applyService = $this->createService($applyRepo);
        $applySummary = $applyService->reconcileAllLinkedPvValues(false);

        $this->assertSame(1, $applySummary['items_updated']);
    }
}

