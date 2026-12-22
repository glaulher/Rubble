<?php

namespace Tests\Unit;

use App\Api\Repositories\CivilLpuRepository;
use App\Api\Services\CivilLpuSyncService;
use PHPUnit\Framework\TestCase;

class CivilLpuSyncServiceTest extends TestCase
{
    public function testParseCsvContentConvertsCp1252CurrencyAndBuildsDescriptions(): void
    {
        $utf8Csv = implode("\r\n", [
            'Item;Código;Descrição materiais/serviços;Unidade;Valor unitário (R$);Observação',
            '1;M-1;Anel de vedação p/ sanitário;Unidade;R$ 20,15;',
            '31;M-31;torneira automática decamatic ref.1170 deca crm;unidade;R$ 1.225,30;',
            '88;M-88;União em PVC soldavel 60mm;Unidade;R$ 129,28;ANEXO III - LPU - PLANIHA DE PREÇO FAT B',
            '2305;S-2305;ELETROMECÂNICO VITÓRIA - Classificação 1 - Horas extras 50%;HORA;R$ 61,58;Hora extra Normal Segunda a Sexta Diurna 50%',
        ]);
        $cp1252Csv = mb_convert_encoding($utf8Csv, 'Windows-1252', 'UTF-8');

        $service = new CivilLpuSyncService($this->createMock(CivilLpuRepository::class));
        $rows = $service->parseCsvContent($cp1252Csv);

        $this->assertCount(4, $rows);

        $this->assertSame(1, $rows[0]['numero_item']);
        $this->assertSame('M-1', $rows[0]['codigo']);
        $this->assertSame('M-1_Anel de vedação p/ sanitário', $rows[0]['descricao']);
        $this->assertSame('Unidade', $rows[0]['unidade']);
        $this->assertSame(20.15, $rows[0]['valor']);

        $this->assertSame(1225.30, $rows[1]['valor']);
        $this->assertSame('M-88_União em PVC soldavel 60mm', $rows[2]['descricao']);
        $this->assertSame('', $rows[2]['observacao']);
        $this->assertSame(2305, $rows[3]['numero_item']);
        $this->assertSame('S-2305_ELETROMECÂNICO VITÓRIA - Classificação 1 - Horas extras 50%', $rows[3]['descricao']);
    }

    public function testBuildMappingMatchesExactShiftedTruncatedAndNewOnlyItems(): void
    {
        $oldRows = [
            ['numero_item' => 1, 'descricao' => 'M-1_ANEL DE VEDAÇÃO P/ SANITÁRIO', 'unidade' => 'UNIDADE', 'valor' => 17.70],
            ['numero_item' => 710, 'descricao' => 'M-710_RELE DE TEMPO 0,6 A 6 MINUTOS 127/220V', 'unidade' => 'UNIDADE', 'valor' => 260.53],
            ['numero_item' => 1094, 'descricao' => 'M-1094_CORREIA TIPO B 65 PARA MOTORES PREMIUM G', 'unidade' => 'UNIDADE', 'valor' => 60.25],
            ['numero_item' => 1664, 'descricao' => 'M-1664_JATO PLUS DESENGRAXANTE (ROXO)', 'unidade' => 'LITRO', 'valor' => 21.93],
            ['numero_item' => 1034, 'descricao' => "M-1034_CAPACITOR 30+4 \u{039C}F(MICRO FARADAYS)/380V", 'unidade' => 'UNIDADE', 'valor' => 54.01],
            ['numero_item' => 2406, 'descricao' => 'S-2406_ELETROMECÂNICO SOBREAVISO Téc.I', 'unidade' => 'HORA', 'valor' => 19.25],
        ];

        $newRows = [
            ['numero_item' => 1, 'codigo' => 'M-1', 'descricao' => 'M-1_Anel de vedação p/ sanitário', 'raw_descricao' => 'Anel de vedação p/ sanitário', 'unidade' => 'Unidade', 'valor' => 20.15],
            ['numero_item' => 705, 'codigo' => 'M-705', 'descricao' => 'M-705_rele de tempo 0,6 a 6 minutos 127/220v', 'raw_descricao' => 'rele de tempo 0,6 a 6 minutos 127/220v', 'unidade' => 'Unidade', 'valor' => 296.61],
            ['numero_item' => 1085, 'codigo' => 'M-1085', 'descricao' => 'M-1085_Correia tipo B 65 para motores premium gold pt', 'raw_descricao' => 'Correia tipo B 65 para motores premium gold pt', 'unidade' => 'Unidade', 'valor' => 68.59],
            ['numero_item' => 1648, 'codigo' => 'M-1648', 'descricao' => 'M-1648_Jato plus Desengraxante (roxo)', 'raw_descricao' => 'Jato plus Desengraxante (roxo)', 'unidade' => 'litro', 'valor' => 24.97],
            ['numero_item' => 1649, 'codigo' => 'M-1649', 'descricao' => 'M-1649_Jato plus Desengraxante (roxo) 5L', 'raw_descricao' => 'Jato plus Desengraxante (roxo) 5L', 'unidade' => 'litro', 'valor' => 24.97],
            ['numero_item' => 1025, 'codigo' => 'M-1025', 'descricao' => "M-1025_Capacitor 30+4 \u{00B5}F(micro Faradays)/380V", 'raw_descricao' => "Capacitor 30+4 \u{00B5}F(micro Faradays)/380V", 'unidade' => 'Unidade', 'valor' => 61.49],
            ['numero_item' => 2295, 'codigo' => 'S-2295', 'descricao' => 'S-2295_SOBREAVISO ELETROMECÂNICO VITÓRIA - Classificação 1', 'raw_descricao' => 'SOBREAVISO ELETROMECÂNICO VITÓRIA - Classificação 1', 'unidade' => 'HORA', 'valor' => 95.88],
        ];

        $service = new CivilLpuSyncService($this->createMock(CivilLpuRepository::class));
        $result = $service->buildMapping($oldRows, $newRows);

        $byNew = [];
        foreach ($result['mappings'] as $m) {
            $byNew[$m['numero_item_novo']] = $m;
        }

        $this->assertSame(1, $byNew[1]['numero_item_antigo']);
        $this->assertSame('EXACT', $byNew[1]['match_type']);

        $this->assertSame(710, $byNew[705]['numero_item_antigo']);
        $this->assertSame('EXACT', $byNew[705]['match_type']);

        $this->assertSame(1094, $byNew[1085]['numero_item_antigo']);
        $this->assertSame('PREFIX', $byNew[1085]['match_type']);

        $this->assertSame(1664, $byNew[1648]['numero_item_antigo']);
        $this->assertNull($byNew[1649]['numero_item_antigo']);
        $this->assertSame('NEW_ONLY', $byNew[1649]['match_type']);

        $this->assertSame(1034, $byNew[1025]['numero_item_antigo']);
        $this->assertSame('EXACT', $byNew[1025]['match_type']);

        $this->assertNull($byNew[2295]['numero_item_antigo']);
        $this->assertSame('NEW_ONLY', $byNew[2295]['match_type']);

        $this->assertCount(1, $result['removed_old']);
        $this->assertSame(2406, $result['removed_old'][0]['numero_item']);
    }

    public function testExportAndLoadMappingCsvRoundTripPreservesManualOverrides(): void
    {
        $service = new CivilLpuSyncService($this->createMock(CivilLpuRepository::class));
        $mapping = [
            [
                'numero_item_novo' => 705,
                'codigo_novo' => 'M-705',
                'descricao_nova' => 'M-705_rele de tempo 0,6 a 6 minutos 127/220v',
                'unidade_nova' => 'Unidade',
                'valor_novo' => 296.61,
                'numero_item_antigo' => 710,
                'descricao_antiga' => 'M-710_RELE DE TEMPO 0,6 A 6 MINUTOS 127/220V',
                'valor_antigo' => 260.53,
                'ratio' => 1.1385,
                'match_type' => 'EXACT',
                'ambiguous' => false,
            ],
            [
                'numero_item_novo' => 2295,
                'codigo_novo' => 'S-2295',
                'descricao_nova' => 'S-2295_SOBREAVISO ELETROMECÂNICO',
                'unidade_nova' => 'HORA',
                'valor_novo' => 95.88,
                'numero_item_antigo' => null,
                'descricao_antiga' => '',
                'valor_antigo' => null,
                'ratio' => null,
                'match_type' => 'NEW_ONLY',
                'ambiguous' => false,
            ],
        ];

        $tmpFile = tempnam(sys_get_temp_dir(), 'lpu_map_');
        try {
            $service->exportMappingCsv($mapping, $tmpFile);
            $loaded = $service->loadMappingCsv($tmpFile);

            $this->assertSame([705 => 710], $loaded);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testApplySyncIsTransactionalAndIdempotent(): void
    {
        $repo = $this->createMock(CivilLpuRepository::class);
        $repo->expects($this->exactly(2))->method('beginTransaction');
        $repo->expects($this->exactly(2))->method('upsertItems')->willReturn(2);
        $repo->expects($this->exactly(2))->method('deleteItemsNotIn')->with([1, 705])->willReturn(1);
        $repo->expects($this->exactly(2))->method('commit');
        $repo->expects($this->never())->method('rollback');

        $newRows = [
            ['numero_item' => 1, 'codigo' => 'M-1', 'descricao' => 'M-1_Anel', 'unidade' => 'Unidade', 'valor' => 20.15],
            ['numero_item' => 705, 'codigo' => 'M-705', 'descricao' => 'M-705_Rele', 'unidade' => 'Unidade', 'valor' => 296.61],
        ];
        $oldByNew = [1 => 1, 705 => 710];

        $service = new CivilLpuSyncService($repo);
        $first = $service->applySync($newRows, $oldByNew);
        $second = $service->applySync($newRows, $oldByNew);

        $this->assertSame($first, $second);
        $this->assertSame(2, $first['upserted']);
        $this->assertSame(1, $first['deleted']);
    }

    public function testApplySyncRollsBackOnRepositoryError(): void
    {
        $repo = $this->createMock(CivilLpuRepository::class);
        $repo->expects($this->once())->method('beginTransaction');
        $repo->expects($this->once())->method('upsertItems')->willThrowException(new \RuntimeException('DB error'));
        $repo->expects($this->once())->method('rollback');
        $repo->expects($this->never())->method('commit');

        $service = new CivilLpuSyncService($repo);

        $this->expectException(\RuntimeException::class);
        $service->applySync([
            ['numero_item' => 1, 'codigo' => 'M-1', 'descricao' => 'M-1_Anel', 'unidade' => 'Unidade', 'valor' => 20.15],
        ], [1 => 1]);
    }
}
