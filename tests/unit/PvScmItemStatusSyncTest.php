<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Entities\Pv;
use App\Api\Entities\PvItem;
use App\Api\Repositories\PvRepository;
use App\Api\Repositories\ScmRepository;
use App\Api\Services\PreventiveCycleService;
use App\Api\Services\PvService;
use App\Api\Services\ScmService;
use App\Api\Services\TicketService;
use PHPUnit\Framework\TestCase;

class PvScmItemStatusSyncTest extends TestCase
{
    public function testResolvePvItemStatusFromScmItemsHandlesMixedCivilAndLpuAndSpot(): void
    {
        $scmItems534856 = [
            ['servico' => 'M-710 - rele de tempo 0,6 a 6 minutos 127/220v', 'subtotal_execucao' => 521.06, 'status' => 'SCM aprovado'],
            ['servico' => 'M-203 - conector de poliamida SAK 6EN PA CO18836.01', 'subtotal_execucao' => 277.16, 'status' => 'SCM negado'],
            ['servico' => 'M-744 - Terminal para isolação PI 6.0x26.9 am (TPP23)', 'subtotal_execucao' => 37.00, 'status' => 'SCM negado'],
            ['servico' => 'M-743 - Terminal para isolação PI 1.5x22.3 vm (TPP21L)', 'subtotal_execucao' => 68.90, 'status' => 'SCM negado'],
        ];

        $approvedPvItem = [
            'lpu_origem' => 'lpu_civil',
            'numero_item' => 710,
            'descricao_lpu' => 'M-710_RELE DE TEMPO 0,6 A 6 MINUTOS 127/220V',
            'descricao' => null,
            'fatura' => 'lpu',
            'valor_total' => 521.06,
            'status' => 'SCM aprovado',
        ];
        $deniedPvItem203 = [
            'lpu_origem' => 'lpu_civil',
            'numero_item' => 203,
            'descricao_lpu' => 'M-203_CONECTOR DE POLIAMIDA SAK 6EN PA CO18836',
            'descricao' => null,
            'fatura' => 'lpu',
            'valor_total' => 277.16,
            'status' => 'SCM aprovado',
        ];
        $deniedPvItem744 = [
            'lpu_origem' => 'lpu_civil',
            'numero_item' => 744,
            'descricao_lpu' => 'M-744_TERMINAL PARA ISOLAÇÃO PI 6.0X26.9 AM (T',
            'descricao' => null,
            'fatura' => 'lpu',
            'valor_total' => 37.00,
            'status' => 'SCM aprovado',
        ];

        $this->assertSame('SCM aprovado', ScmService::resolvePvItemStatusFromScmItems($approvedPvItem, $scmItems534856));
        $this->assertSame('SCM negado', ScmService::resolvePvItemStatusFromScmItems($deniedPvItem203, $scmItems534856));
        $this->assertSame('SCM negado', ScmService::resolvePvItemStatusFromScmItems($deniedPvItem744, $scmItems534856));

        // Never override Cancelado
        $canceledPvItem = array_merge($deniedPvItem203, ['status' => 'Cancelado']);
        $this->assertNull(ScmService::resolvePvItemStatusFromScmItems($canceledPvItem, $scmItems534856));

        // FLPU / SPOT matching
        $mixedSpotScm = [
            ['servico' => 'SPOT - ITEM SPOT RELE INTERFACE 2REV 5A Q2R-220', 'subtotal_execucao' => 1705.20, 'status' => 'SCM negado'],
            ['servico' => '49 - CONTATOR ATÉ 32A', 'subtotal_execucao' => 1029.69, 'status' => 'SCM aprovado'],
        ];
        $flpuPvItem = [
            'lpu_origem' => null,
            'numero_item' => null,
            'descricao_lpu' => null,
            'descricao' => 'RELE INTERFACE 2REV 5A Q2R-220',
            'fatura' => 'flpu',
            'valor_total' => 1705.20,
            'status' => 'SCM aprovado',
        ];
        $this->assertSame('SCM negado', ScmService::resolvePvItemStatusFromScmItems($flpuPvItem, $mixedSpotScm));
    }

    public function testImportBatchWithMixedStatusesUpdatesEachPvItemIndividually(): void
    {
        $scmRepo = $this->createMock(ScmRepository::class);
        $cycleService = $this->createMock(PreventiveCycleService::class);
        $pvRepo = $this->createMock(PvRepository::class);

        $scmRepo->method('findEquipmentByLocalScm')->willReturn(['id' => 10]);
        $scmRepo->method('findByScmCode')->willReturnOnConsecutiveCalls(null, ['id' => 16554, 'scm' => '534856']);
        $scmRepo->method('upsert')->willReturn(true);
        $scmRepo->method('upsertItems')->willReturn(true);
        $scmRepo->method('findPvIdsByScmCode')->willReturn([90]);

        $scmRepo->expects($this->never())->method('updatePvItemStatusByScm');
        $scmRepo->expects($this->once())
            ->method('findPvItemsByScmCode')
            ->with('534856')
            ->willReturn([
                [
                    'id' => 1427,
                    'pv_id' => 90,
                    'lpu_origem' => 'lpu_civil',
                    'numero_item' => 710,
                    'descricao_lpu' => 'M-710_RELE DE TEMPO',
                    'descricao' => null,
                    'fatura' => 'lpu',
                    'valor_total' => 521.06,
                    'status' => 'SCM enviado',
                ],
                [
                    'id' => 1428,
                    'pv_id' => 90,
                    'lpu_origem' => 'lpu_civil',
                    'numero_item' => 203,
                    'descricao_lpu' => 'M-203_CONECTOR DE POLIAMIDA',
                    'descricao' => null,
                    'fatura' => 'lpu',
                    'valor_total' => 277.16,
                    'status' => 'SCM enviado',
                ],
            ]);

        $updatedStatuses = [];
        $scmRepo->expects($this->exactly(2))
            ->method('updatePvItemStatusById')
            ->willReturnCallback(function (int $itemId, string $status) use (&$updatedStatuses): bool {
                $updatedStatuses[$itemId] = $status;
                return true;
            });

        $pvRepo->method('getWorstStatus')->with(90)->willReturn('SCM negado');
        $pvRepo->expects($this->never())->method('syncTicketsStatusByPvId');

        $service = new ScmService($scmRepo, $cycleService, $pvRepo);
        $service->importBatch([
            [
                'SCM' => '534856',
                'SITE' => 'MESQDTC',
                'STATUS' => 'GERADO',
                'SERVIÇO' => 'M-710 - rele de tempo',
                'UNIDADE' => 'UN',
                'VALOR' => '260.53',
                'QTDE_EXECUÇÃO' => '2',
                'SUBTOTAL_EXECUÇÃO' => '521.06',
            ],
            [
                'SCM' => '534856',
                'SITE' => 'MESQDTC',
                'STATUS' => 'NEGADO',
                'SERVIÇO' => 'M-203 - conector de poliamida',
                'UNIDADE' => 'UN',
                'VALOR' => '10.66',
                'QTDE_EXECUÇÃO' => '26',
                'SUBTOTAL_EXECUÇÃO' => '277.16',
            ],
        ]);

        $this->assertSame([
            1427 => 'SCM aprovado',
            1428 => 'SCM negado',
        ], $updatedStatuses);
    }

    public function testPvServiceExportAndGetByIdAndListAllResolveStaleMixedScmItemStatuses(): void
    {
        $pvRepo = $this->createMock(PvRepository::class);
        $ticketService = $this->createMock(TicketService::class);

        $pvEntity = new Pv([
            'id' => '90',
            'numero_pv' => '260095',
            'local' => 'MESQDTC',
            'equipamento_id' => '4',
            'worst_status' => 'SCM aprovado',
            'valor_total' => '798.22',
            'itens_count' => '2',
        ]);
        $pvEntity->items = [
            new PvItem([
                'id' => 1427,
                'pv_id' => 90,
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 710,
                'descricao_lpu' => 'M-710_RELE DE TEMPO',
                'fatura' => 'lpu',
                'valor_total' => 521.06,
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ]),
            new PvItem([
                'id' => 1428,
                'pv_id' => 90,
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR DE POLIAMIDA',
                'fatura' => 'lpu',
                'valor_total' => 277.16,
                'scm' => '534856',
                'status' => 'SCM aprovado', // stale DB status from old import
            ]),
        ];

        $scmItems = [
            '534856' => [
                ['servico' => 'M-710 - rele de tempo', 'subtotal_execucao' => 521.06, 'status' => 'SCM aprovado'],
                ['servico' => 'M-203 - conector de poliamida', 'subtotal_execucao' => 277.16, 'status' => 'SCM negado'],
            ],
        ];

        $pvRepo->method('getScmItemsByCodes')->with(['534856'])->willReturn($scmItems);
        $pvRepo->method('getById')->with(90)->willReturn($pvEntity);
        $pvRepo->method('getItemsByPvIds')->with([90])->willReturn([
            90 => [
                $pvEntity->items[0]->toArray(),
                $pvEntity->items[1]->toArray(),
            ],
        ]);
        $pvRepo->method('listAll')->willReturn([$pvEntity]);
        $pvRepo->method('count')->willReturn(1);
        $pvRepo->method('getTotalValue')->willReturn(798.22);
        $pvRepo->method('getMixedScmCandidateItems')->willReturn([
            $pvEntity->items[0]->toArray(),
            $pvEntity->items[1]->toArray(),
        ]);

        $service = new PvService($pvRepo, $ticketService);

        // 1. Export resolves stale item 1428 to SCM negado
        $exported = $service->getItemsForExport([90]);
        $this->assertSame('SCM aprovado', $exported[90][0]['status']);
        $this->assertSame('SCM negado', $exported[90][1]['status']);

        // 2. getById (PDF / modal) resolves stale item 1428 to SCM negado
        $loaded = $service->getById(90);
        $this->assertSame('SCM aprovado', $loaded['itens'][0]['status']);
        $this->assertSame('SCM negado', $loaded['itens'][1]['status']);

        // 3. listAll adjusts total_valor badge excluding item 1428 (277.16) and exposes active_status + denied_count
        $list = $service->listAll();
        $this->assertEqualsWithDelta(521.06, $list['total_valor'], 0.01);
        $this->assertSame('SCM negado', $list['items'][0]['worst_status']);
        $this->assertSame('SCM aprovado', $list['items'][0]['active_status']);
        $this->assertSame(1, $list['items'][0]['denied_count']);
    }

    public function testListAllClearsActiveStatusWhenAllItemsOfPvAreDenied(): void
    {
        $pvRepo = $this->createMock(PvRepository::class);
        $ticketService = $this->createMock(TicketService::class);

        $pvEntity = new Pv([
            'id' => '91',
            'numero_pv' => '260096',
            'local' => 'MESQDTC',
            'equipamento_id' => '4',
            'worst_status' => 'SCM aprovado',
            'valor_total' => '277.16',
            'itens_count' => '1',
        ]);

        $pvRepo->method('listAll')->willReturn([$pvEntity]);
        $pvRepo->method('count')->willReturn(1);
        $pvRepo->method('getTotalValue')->willReturn(277.16);
        $pvRepo->method('getMixedScmCandidateItems')->willReturn([
            [
                'id' => 1428,
                'pv_id' => 91,
                'lpu_origem' => 'lpu_civil',
                'numero_item' => 203,
                'descricao_lpu' => 'M-203_CONECTOR',
                'fatura' => 'lpu',
                'valor_total' => 277.16,
                'scm' => '534856',
                'status' => 'SCM aprovado',
            ],
        ]);
        $pvRepo->method('getScmItemsByCodes')->with(['534856'])->willReturn([
            '534856' => [
                ['servico' => 'M-710 - rele de tempo', 'subtotal_execucao' => 521.06, 'status' => 'SCM aprovado'],
                ['servico' => 'M-203 - conector', 'subtotal_execucao' => 277.16, 'status' => 'SCM negado'],
            ],
        ]);

        $service = new PvService($pvRepo, $ticketService);
        $list = $service->listAll();

        $this->assertEqualsWithDelta(0.0, $list['total_valor'], 0.01);
        $this->assertSame('SCM negado', $list['items'][0]['worst_status']);
        $this->assertNull($list['items'][0]['active_status']);
        $this->assertSame(1, $list['items'][0]['denied_count']);
    }
}
