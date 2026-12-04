<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PvRepository;
use App\Api\Repositories\ScmRepository;
use App\Api\Services\PreventiveCycleService;
use App\Api\Services\PvService;
use App\Api\Services\ScmService;
use App\Config\Database;
use PHPUnit\Framework\TestCase;

class ScmPvCycleSyncTest extends TestCase
{
    private \mysqli $conn;
    private PvRepository $pvRepo;
    private ScmRepository $scmRepo;
    private PvService $pvService;
    private ScmService $scmService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->conn = Database::connect();
        $this->conn->begin_transaction();

        $this->pvRepo = new PvRepository($this->conn);
        $this->scmRepo = new ScmRepository($this->conn);
        $this->pvService = new PvService($this->pvRepo);
        $cycleService = $this->createMock(PreventiveCycleService::class);
        $this->scmService = new ScmService($this->scmRepo, $cycleService, $this->pvRepo);
    }

    protected function tearDown(): void
    {
        $this->conn->rollback();
        parent::tearDown();
    }

    private function createTestEquipmentId(): int
    {
        $res = $this->conn->query("SELECT id FROM equipamentos LIMIT 1");
        $row = $res ? $res->fetch_assoc() : null;
        $this->assertNotNull($row, 'Database must have at least one equipamento row for integration test');
        return (int) $row['id'];
    }

    public function testScmImportUpdatesLinkedPvCycleAndOverwritesPreviousValue(): void
    {
        $eqId = $this->createTestEquipmentId();
        $scmCode = '99' . random_int(100000, 999999);
        $numPv = '99' . random_int(1000, 9999);

        $pvId = $this->pvRepo->save([
            'numero_pv' => $numPv,
            'data' => '2026-01-15',
            'ciclo' => '2026-01',
            'local' => 'SITE_SYNC_TEST',
            'ral' => null,
            'equipamento_id' => $eqId,
        ]);

        $this->pvRepo->saveItem([
            'pv_id' => $pvId,
            'lpu_origem' => 'flpu',
            'descricao_lpu' => 'Teste',
            'descricao' => 'Teste item',
            'numero_item' => 1,
            'quantidade' => 1,
            'valor' => 100.0,
            'valor_total' => 100.0,
            'bdi' => 0,
            'valor_flpu' => 100.0,
            'fatura' => 'flpu',
            'scm' => $scmCode,
            'laudo' => null,
            'status' => 'Aguardando envio',
            'orcamento' => null,
            'filtro_data' => null,
        ]);

        $result = $this->scmService->importBatch([
            [
                'SCM' => $scmCode,
                'DATA' => '02/08/2026',
                'DATA_EXECUÇÃO' => '10/08/2026',
                'DATA_VALIDAÇÃO' => '19/09/2026',
                'STATUS' => 'GERADO',
                'SITE' => 'SITE_SYNC_TEST',
                'CIDADE' => 'Rio',
                'ATIVIDADE' => 'Corretiva',
                'SERVIÇO' => 'Troca',
                'UNIDADE' => 'UN',
                'VALOR' => '100',
                'QTDE_EXECUÇÃO' => '1',
                'SUBTOTAL_EXECUÇÃO' => '100',
            ],
        ]);

        $this->assertSame(1, $result['pv_cycles_updated']);

        $updatedPv = $this->pvRepo->getById($pvId);
        $this->assertNotNull($updatedPv);
        $this->assertSame('2026-09', $updatedPv->cycle);
    }

    public function testPvSaveAndUpdateSyncCycleFromExistingScmsPickingMostRecentDate(): void
    {
        $eqId = $this->createTestEquipmentId();
        $scmOld = '98' . random_int(100000, 999999);
        $scmNew = '97' . random_int(100000, 999999);
        $numPv = '98' . random_int(1000, 9999);

        $this->scmRepo->upsert([
            'scm' => $scmOld,
            'data' => '2026-03-01',
            'atividade' => 'Teste',
            'site' => 'SITE_SYNC',
            'cidade' => 'Rio',
            'abertura' => '',
            'data_execucao' => '2026-04-12',
            'data_validacao' => null,
            'medicao' => '',
            'origem' => '',
            'segmento' => '',
            'obs' => '',
            'equipamento_id' => $eqId,
        ]);

        $this->scmRepo->upsert([
            'scm' => $scmNew,
            'data' => '2026-05-01',
            'atividade' => 'Teste',
            'site' => 'SITE_SYNC',
            'cidade' => 'Rio',
            'abertura' => '',
            'data_execucao' => '2026-06-15',
            'data_validacao' => '2026-07-20',
            'medicao' => '',
            'origem' => '',
            'segmento' => '',
            'obs' => '',
            'equipamento_id' => $eqId,
        ]);

        $pvId = $this->pvService->save([
            'numero_pv' => $numPv,
            'data' => '2026-01-10',
            'ciclo' => '2026-01',
            'local' => 'SITE_SYNC',
            'equipamento_id' => $eqId,
            'itens' => [
                [
                    'fatura' => 'flpu',
                    'descricao' => 'Item antigo',
                    'quantidade' => 1,
                    'valor_flpu' => 100,
                    'bdi' => 0,
                    'scm' => $scmOld,
                ],
            ],
        ]);

        $savedPv = $this->pvRepo->getById($pvId);
        $this->assertSame('2026-04', $savedPv->cycle);

        // Now update PV adding newer SCM -> ciclo should jump to 2026-07
        $this->pvService->update([
            'id' => $pvId,
            'data' => '2026-01-10',
            'ciclo' => '2026-01',
            'local' => 'SITE_SYNC',
            'equipamento_id' => $eqId,
            'itens' => [
                [
                    'fatura' => 'flpu',
                    'descricao' => 'Item antigo',
                    'quantidade' => 1,
                    'valor_flpu' => 100,
                    'bdi' => 0,
                    'scm' => $scmOld,
                ],
                [
                    'fatura' => 'flpu',
                    'descricao' => 'Item novo',
                    'quantidade' => 1,
                    'valor_flpu' => 200,
                    'bdi' => 0,
                    'scm' => $scmNew,
                ],
            ],
        ]);

        $updatedPv = $this->pvRepo->getById($pvId);
        $this->assertSame('2026-07', $updatedPv->cycle);
    }

    public function testScmCyclesAndFilterIncludeFallbackDatesConsistentWithPv(): void
    {
        $eqId = $this->createTestEquipmentId();
        $scmFallback = '96' . random_int(100000, 999999);

        $this->scmRepo->upsert([
            'scm' => $scmFallback,
            'data' => '2029-11-05',
            'atividade' => 'Teste fallback',
            'site' => 'SITE_SYNC',
            'cidade' => 'Rio',
            'abertura' => '',
            'data_execucao' => null,
            'data_validacao' => null,
            'medicao' => '',
            'origem' => '',
            'segmento' => '',
            'obs' => '',
            'equipamento_id' => $eqId,
        ]);

        $cycles = $this->scmRepo->cycles();
        $this->assertContains('2029-11', $cycles);

        $filtered = $this->scmRepo->listAll(20, 0, $scmFallback, null, null, [], null, [], '2029-11', []);
        $this->assertCount(1, $filtered);
        $this->assertSame($scmFallback, $filtered[0]['scm']);
    }
}
