<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Controllers\InventoryController;
use App\Api\Helpers\Response;
use App\Api\Repositories\InventoryRepository;
use App\Api\Services\InventoryService;
use PHPUnit\Framework\TestCase;

class InventoryXlsxExportTest extends TestCase
{
    private string $tmpDir;
    private string $pythonScript;

    protected function setUp(): void
    {
        Response::$exitEnabled = false;
        http_response_code(200);
        $_GET = [];
        $_POST = [];

        $this->tmpDir = sys_get_temp_dir() . '/inv_xlsx_test_' . bin2hex(random_bytes(4));
        @mkdir($this->tmpDir, 0775, true);
        $this->pythonScript = dirname(__DIR__, 2) . '/app/api/Python/inventory_xlsx_exporter.py';
    }

    protected function tearDown(): void
    {
        $_GET = [];
        $_POST = [];
        if (is_dir($this->tmpDir)) {
            $files = glob($this->tmpDir . '/*') ?: [];
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir);
        }
    }

    private function createTestImage(string $filename, int $width, int $height, string $format): string
    {
        $path = $this->tmpDir . '/' . $filename;
        $py = <<<'PY'
import sys
from PIL import Image
path, w, h, fmt = sys.argv[1], int(sys.argv[2]), int(sys.argv[3]), sys.argv[4]
img = Image.new("RGB", (w, h), color=(30, 120, 210))
img.save(path, format=fmt)
PY;
        $cmd = sprintf(
            'python3 -c %s %s %d %d %s 2>&1',
            escapeshellarg($py),
            escapeshellarg($path),
            $width,
            $height,
            escapeshellarg($format)
        );
        exec($cmd, $out, $code);
        $this->assertSame(0, $code, 'Falha ao criar imagem de fixture: ' . implode("\n", $out));
        return $path;
    }

    public function testPythonExporterCreatesXlsxWithDynamicPhotoColumnsAndProportionalThumbnails(): void
    {
        $this->assertFileExists($this->pythonScript, 'Script Python exportador não encontrado.');

        $wideJpg = $this->createTestImage('INV_1_wide.jpg', 200, 100, 'JPEG');
        $tallWebp = $this->createTestImage('INV_1_tall.webp', 100, 300, 'WEBP');

        $inputJson = $this->tmpDir . '/input.json';
        $outputXlsx = $this->tmpDir . '/output.xlsx';

        file_put_contents($inputJson, json_encode([
            'items' => [
                [
                    'id' => 1,
                    'categoria' => 'veiculo',
                    'material_nome' => 'Fiat Strada',
                    'modelo' => '1.4 Endurance',
                    'serial' => 'BRA2E19',
                    'tecnico_nome' => 'Carlos Silva',
                    'cc' => 'CC-001',
                    'data_retirada' => '2026-09-01',
                    'data_devolucao' => null,
                    'status' => 'em_posse',
                    'observacoes' => 'Sem avarias',
                    'photo_paths' => [$wideJpg, $tallWebp],
                ],
                [
                    'id' => 2,
                    'categoria' => 'ferramenta',
                    'material_nome' => 'Furadeira',
                    'modelo' => 'GSB 13 RE',
                    'serial' => 'SN-99',
                    'tecnico_nome' => 'Ana Lima',
                    'cc' => null,
                    'data_retirada' => '2026-09-02',
                    'data_devolucao' => '2026-09-10',
                    'status' => 'devolvido',
                    'observacoes' => '',
                    'photo_paths' => [],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE));

        $cmd = sprintf(
            'python3 %s --input %s --output %s 2>&1',
            escapeshellarg($this->pythonScript),
            escapeshellarg($inputJson),
            escapeshellarg($outputXlsx)
        );
        exec($cmd, $out, $code);
        $this->assertSame(0, $code, 'Exporter Python falhou: ' . implode("\n", $out));
        $this->assertFileExists($outputXlsx);

        $inspectPy = <<<'PY'
import sys, json, openpyxl
wb = openpyxl.load_workbook(sys.argv[1])
ws = wb.active
headers = [ws.cell(1, c).value for c in range(1, ws.max_column + 1)]
row2 = [ws.cell(2, c).value for c in range(1, 12)]
row3 = [ws.cell(3, c).value for c in range(1, 12)]
images = [{"width": im.width, "height": im.height, "col": im.anchor._from.col, "row": im.anchor._from.row} for im in ws._images]
print(json.dumps({
    "headers": headers,
    "row2": row2,
    "row3": row3,
    "row2_height": ws.row_dimensions[2].height,
    "images": images
}))
PY;
        exec(sprintf('python3 -c %s %s 2>&1', escapeshellarg($inspectPy), escapeshellarg($outputXlsx)), $inspectOut, $inspectCode);
        $this->assertSame(0, $inspectCode, 'Falha ao inspecionar XLSX: ' . implode("\n", $inspectOut));

        $data = json_decode(implode("\n", $inspectOut), true);
        $this->assertIsArray($data);
        $this->assertSame([
            'ID',
            'Categoria',
            'Material',
            'Modelo',
            'Serial ou Placa',
            'Técnico Responsável',
            'CC',
            'Data de Retirada',
            'Data de Devolução',
            'Status',
            'Observações',
            'Foto 1',
            'Foto 2',
        ], $data['headers']);

        $this->assertSame([1, 'Veículo', 'Fiat Strada', '1.4 Endurance', 'BRA2E19', 'Carlos Silva', 'CC-001', '2026-09-01', null, 'Em posse', 'Sem avarias'], $data['row2']);
        $this->assertSame([2, 'Ferramenta', 'Furadeira', 'GSB 13 RE', 'SN-99', 'Ana Lima', null, '2026-09-02', '2026-09-10', 'Devolvido', null], $data['row3']);
        $this->assertGreaterThanOrEqual(80, (float) $data['row2_height']);

        $this->assertCount(2, $data['images']);
        // Wide 200x100 -> 100x50 (proportional, no crop)
        $this->assertSame(100, $data['images'][0]['width']);
        $this->assertSame(50, $data['images'][0]['height']);
        $this->assertSame(11, $data['images'][0]['col']); // 0-indexed col L
        $this->assertSame(1, $data['images'][0]['row']);  // 0-indexed row 2

        // Tall 100x300 webp -> 33x100 (proportional, no crop)
        $this->assertSame(33, $data['images'][1]['width']);
        $this->assertSame(100, $data['images'][1]['height']);
        $this->assertSame(12, $data['images'][1]['col']); // 0-indexed col M
        $this->assertSame(1, $data['images'][1]['row']);  // 0-indexed row 2
    }

    public function testPythonExporterUsesSingularFotoHeaderWhenMaxPhotosIsZeroOrOne(): void
    {
        $this->assertFileExists($this->pythonScript, 'Script Python exportador não encontrado.');

        $inputJson = $this->tmpDir . '/input_single.json';
        $outputXlsx = $this->tmpDir . '/output_single.xlsx';

        file_put_contents($inputJson, json_encode([
            'items' => [
                [
                    'id' => 10,
                    'categoria' => 'outros',
                    'material_nome' => 'Escada',
                    'modelo' => 'Fibra',
                    'serial' => 'ESC-1',
                    'tecnico_nome' => 'João',
                    'data_retirada' => '2026-10-01',
                    'data_devolucao' => null,
                    'status' => 'em_posse',
                    'observacoes' => '',
                    'photo_paths' => [],
                ],
            ],
        ]));

        exec(sprintf(
            'python3 %s --input %s --output %s 2>&1',
            escapeshellarg($this->pythonScript),
            escapeshellarg($inputJson),
            escapeshellarg($outputXlsx)
        ), $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));

        $inspectPy = 'import sys, json, openpyxl; wb = openpyxl.load_workbook(sys.argv[1]); ws = wb.active; print(json.dumps([ws.cell(1, c).value for c in range(1, ws.max_column + 1)]))';
        exec(sprintf('python3 -c %s %s 2>&1', escapeshellarg($inspectPy), escapeshellarg($outputXlsx)), $inspectOut, $inspectCode);
        $this->assertSame(0, $inspectCode);
        $headers = json_decode(implode("\n", $inspectOut), true);
        $this->assertSame('Foto', end($headers));
    }

    public function testServiceExportXlsxResolvesSafePhotoPathsAndIgnoresTraversal(): void
    {
        $validImg = $this->createTestImage('INV_5_ok.png', 150, 150, 'PNG');

        $mockRepo = $this->createMock(InventoryRepository::class);
        $mockRepo->expects($this->once())
            ->method('list')
            ->with(['search' => 'Furadeira', 'status' => 'em_posse', 'categoria' => ''], 10000, 0)
            ->willReturn([
                [
                    'id' => 5,
                    'categoria' => 'ferramenta',
                    'material_nome' => 'Furadeira',
                    'modelo' => 'Bosch',
                    'serial' => 'SN-5',
                    'tecnico_nome' => 'Pedro',
                    'data_retirada' => '2026-11-01',
                    'data_devolucao' => null,
                    'status' => 'em_posse',
                    'observacoes' => null,
                    'fotos' => ['INV_5_ok.png', '../../etc/passwd', 'inexistente.jpg'],
                ],
            ]);

        $service = new InventoryService($mockRepo, $this->tmpDir);
        $result = $service->exportXlsx(['search' => 'Furadeira', 'status' => 'em_posse', 'categoria' => '']);

        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertSame(1, $result['count']);
        $this->assertFileExists($result['output_path']);

        $inspectPy = 'import sys, json, openpyxl; wb = openpyxl.load_workbook(sys.argv[1]); ws = wb.active; print(json.dumps({"images": len(ws._images), "header_last": ws.cell(1, ws.max_column).value}))';
        exec(sprintf('python3 -c %s %s 2>&1', escapeshellarg($inspectPy), escapeshellarg($result['output_path'])), $inspectOut, $inspectCode);
        $this->assertSame(0, $inspectCode);
        $parsed = json_decode(implode("\n", $inspectOut), true);
        $this->assertSame(1, $parsed['images']);
        $this->assertSame('Foto', $parsed['header_last']);

        @unlink($result['output_path']);
        @unlink($validImg);
    }

    public function testServiceExportXlsxReturnsErrorWhenNoItemsMatch(): void
    {
        $mockRepo = $this->createMock(InventoryRepository::class);
        $mockRepo->expects($this->once())
            ->method('list')
            ->willReturn([]);

        $service = new InventoryService($mockRepo, $this->tmpDir);
        $result = $service->exportXlsx(['search' => 'Nada', 'status' => '', 'categoria' => '']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Nenhum dado', $result['message']);
    }

    public function testControllerExportXlsxReturns404WhenNoData(): void
    {
        $_GET['action'] = 'export-xlsx';
        $_GET['search'] = 'Inexistente';

        $service = $this->createMock(InventoryService::class);
        $service->expects($this->once())
            ->method('exportXlsx')
            ->with(['search' => 'Inexistente', 'status' => '', 'categoria' => ''])
            ->willReturn(['success' => false, 'message' => 'Nenhum dado encontrado para exportar.', 'code' => 404]);

        $controller = new InventoryController($service);
        ob_start();
        $controller->handle('GET');
        $output = ob_get_clean();

        $json = json_decode($output, true);
        $this->assertFalse($json['success']);
        $this->assertSame(404, http_response_code());
    }

    public function testControllerExportXlsxStreamsGeneratedFileAndDeletesTemp(): void
    {
        $fakeXlsx = $this->tmpDir . '/streamed.xlsx';
        file_put_contents($fakeXlsx, "PK\x03\x04fake-xlsx-content");

        $_GET['action'] = 'export-xlsx';
        $_GET['search'] = 'Strada';

        $service = $this->createMock(InventoryService::class);
        $service->expects($this->once())
            ->method('exportXlsx')
            ->with(['search' => 'Strada', 'status' => '', 'categoria' => ''])
            ->willReturn(['success' => true, 'output_path' => $fakeXlsx, 'count' => 1]);

        $controller = new InventoryController($service);
        ob_start();
        $controller->handle('GET');
        $output = ob_get_clean();

        $this->assertSame("PK\x03\x04fake-xlsx-content", $output);
        $this->assertFileDoesNotExist($fakeXlsx);
    }
}
