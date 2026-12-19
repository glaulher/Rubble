<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Controllers\ExportController;
use App\Api\Helpers\Response;
use App\Api\Repositories\PvRepository;
use App\Api\Services\PvService;
use PHPUnit\Framework\TestCase;

class PvTotalAndExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Response::$exitEnabled = false;
        $_GET = [];
    }

    protected function tearDown(): void
    {
        Response::$exitEnabled = true;
        $_GET = [];
        parent::tearDown();
    }

    public function testGetTotalValueExcludesScmNegadoAndCanceladoItemsInSql(): void
    {
        $capturedSql = '';

        $mockResult = $this->createMock(\mysqli_result::class);
        $mockResult->method('fetch_assoc')->willReturn(['total_valor' => '1200.50']);

        $mockStmt = $this->createMock(\mysqli_stmt::class);
        $mockStmt->method('execute')->willReturn(true);
        $mockStmt->method('get_result')->willReturn($mockResult);

        $repo = new class($capturedSql, $mockStmt) extends PvRepository {
            private string $sqlRef;
            private \mysqli_stmt $stmtMock;

            public function __construct(string &$sqlRef, \mysqli_stmt $stmtMock)
            {
                $this->sqlRef = &$sqlRef;
                $this->stmtMock = $stmtMock;
            }

            protected function safePrepare(string $sql): \mysqli_stmt
            {
                $this->sqlRef = $sql;
                return $this->stmtMock;
            }
        };

        $total = $repo->getTotalValue('260095');

        $this->assertSame(1200.50, $total);
        $normalizedSql = preg_replace('/\s+/', ' ', strtolower($capturedSql));
        $this->assertStringContainsString("not in ('scm negado', 'cancelado')", $normalizedSql);
        $this->assertStringContainsString('case when', $normalizedSql);
        $this->assertStringContainsString('left join pv_item pi on pi.pv_id = pv.id', $normalizedSql);
    }

    public function testExportCsvUsesHighDefaultLimitAndPreservesPerItemStatus(): void
    {
        $mockService = $this->createMock(PvService::class);
        $mockService->expects($this->once())
            ->method('listAll')
            ->with(99999, 0, '260095', null, null, 'pv.id', 'ASC')
            ->willReturn([
                'items' => [
                    [
                        'id' => 95,
                        'numero_pv' => '260095',
                        'worst_status' => 'SCM negado',
                    ],
                ],
                'total' => 1,
                'total_valor' => 1000.0,
            ]);

        $mockService->expects($this->once())
            ->method('getItemsForExport')
            ->with([95])
            ->willReturn([
                95 => [
                    ['id' => 1, 'pv_id' => 95, 'status' => 'SCM aprovado', 'valor_total' => 1000.0],
                    ['id' => 2, 'pv_id' => 95, 'status' => 'SCM negado', 'valor_total' => 500.0],
                ],
            ]);

        $_GET['search'] = '260095';

        $controller = new ExportController($mockService);

        ob_start();
        $controller->exportCsv();
        $output = ob_get_clean();

        $json = json_decode($output, true);
        $this->assertTrue($json['success']);
        $this->assertCount(1, $json['data']);
        $this->assertSame('SCM aprovado', $json['data'][0]['itens'][0]['status']);
        $this->assertSame('SCM negado', $json['data'][0]['itens'][1]['status']);
    }
}
