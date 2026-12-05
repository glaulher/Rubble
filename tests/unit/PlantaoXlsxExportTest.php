<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PlantaoRepository;
use App\Api\Services\PlantaoService;
use PHPUnit\Framework\TestCase;

class PlantaoXlsxExportTest extends TestCase
{
    public function testExportEscalasXlsxGeneratesFormattedSideBySideWorkbookAndSeparateSheets(): void
    {
        $repo = $this->createMock(PlantaoRepository::class);
        $repo->method('listEscalas')->willReturnCallback(function (?string $tipo): array {
            if ($tipo === 'clima') {
                return [
                    [
                        'id' => 1,
                        'tipo' => 'clima',
                        'periodo_label' => 'Segunda - Segunda',
                        'data_inicio' => '2026-11-23',
                        'data_fim' => '2026-11-30',
                        'colaboradores_texto' => 'José Agnaldo / Vinícius',
                        'contato_equipe' => '11 99429-9597',
                    ],
                ];
            }
            if ($tipo === 'chiller') {
                return [
                    [
                        'id' => 2,
                        'tipo' => 'chiller',
                        'periodo_label' => 'Sexta - Segunda',
                        'data_inicio' => '2026-11-27',
                        'data_fim' => '2026-11-30',
                        'colaboradores_texto' => '=Leander / Roberto',
                        'contato_equipe' => '11 97615-7803',
                    ],
                ];
            }
            return [];
        });
        $repo->method('listPlantaoEspecial')->willReturn([
            [
                'id' => 3,
                'data' => '2026-12-24',
                'horario_inicio' => '17:49:00',
                'horario_fim' => '23:59:00',
                'colaborador_nome' => 'Raphael',
                'observacao' => 'Véspera Natal',
            ],
        ]);

        $service = new PlantaoService($repo);
        $res = $service->exportEscalasXlsx([]);

        $this->assertTrue($res['success']);
        $outputPath = (string) ($res['output_path'] ?? '');
        $this->assertFileExists($outputPath);

        try {
            $pyCheck = 'import json, openpyxl, sys; wb = openpyxl.load_workbook(sys.argv[1]); '
                . 'ws = wb["Escalas de Plantão"]; '
                . 'print(json.dumps({"sheets": wb.sheetnames, '
                . '"a1": ws["A1"].value, "a2": ws["A2"].value, "a3": ws["A3"].value, "b3": ws["B3"].value, "c3": ws["C3"].value, "d3": ws["D3"].value, '
                . '"f1": ws["F1"].value, "f2": ws["F2"].value, "f3": ws["F3"].value, "g3": ws["G3"].value, "h3": ws["H3"].value, '
                . '"j1": ws["J1"].value, "j3": ws["J3"].value, "l3": ws["L3"].value}))';

            $out = [];
            $code = 0;
            exec(sprintf('python3 -c %s %s 2>&1', escapeshellarg($pyCheck), escapeshellarg($outputPath)), $out, $code);
            $this->assertSame(0, $code, implode("\n", $out));

            $parsed = json_decode(implode("\n", $out), true);
            $this->assertSame(['Escalas de Plantão', 'Escala Clima', 'Plantão Especial', 'Escala Chiller'], $parsed['sheets']);
            $this->assertSame('Escala Clima', $parsed['a1']);
            $this->assertSame('Período', $parsed['a2']);
            $this->assertSame('Segunda - Segunda', $parsed['a3']);
            $this->assertSame('23/11/2026 a 30/11/2026', $parsed['b3']);
            $this->assertSame('José Agnaldo / Vinícius', $parsed['c3']);
            $this->assertSame('11 99429-9597', $parsed['d3']);

            $this->assertSame('Plantão Especial', $parsed['f1']);
            $this->assertSame('Data', $parsed['f2']);
            $this->assertSame('24/12', $parsed['f3']);
            $this->assertSame('17:49h - 23:59h', $parsed['g3']);
            $this->assertSame('Raphael', $parsed['h3']);

            $this->assertSame('Escala Chiller', $parsed['j1']);
            $this->assertSame('Sexta - Segunda', $parsed['j3']);
            $this->assertSame("'=Leander / Roberto", $parsed['l3']);
        } finally {
            @unlink($outputPath);
        }
    }

    public function testExportEscalasXlsxReturns404WhenEmpty(): void
    {
        $repo = $this->createMock(PlantaoRepository::class);
        $repo->method('listEscalas')->willReturn([]);
        $repo->method('listPlantaoEspecial')->willReturn([]);

        $service = new PlantaoService($repo);
        $res = $service->exportEscalasXlsx([]);

        $this->assertFalse($res['success']);
        $this->assertSame(404, $res['code']);
    }
}
