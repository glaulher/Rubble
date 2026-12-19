<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Repositories\PvDashboardRepository;
use PHPUnit\Framework\TestCase;

class PvDashboardFinancialChartTest extends TestCase
{
    public function testFinancialByMonthQueriesOnlyScmAprovadoComparingCreationDateAndCycle(): void
    {
        $capturedSql = '';
        $capturedTypes = '';
        $capturedParams = [];

        $mockResult = $this->createMock(\mysqli_result::class);
        $mockResult->method('fetch_all')->with(MYSQLI_ASSOC)->willReturn([
            ['mes' => '2026-05', 'emitido' => '1000.00', 'cobrado' => '0.00'],
            ['mes' => '2026-06', 'emitido' => '0.00', 'cobrado' => '1000.00'],
        ]);

        $mockStmt = $this->createMock(\mysqli_stmt::class);
        $mockStmt->method('bind_param')->willReturnCallback(function (string $types, mixed ...$params) use (&$capturedTypes, &$capturedParams): bool {
            $capturedTypes = $types;
            $capturedParams = $params;
            return true;
        });
        $mockStmt->method('execute')->willReturn(true);
        $mockStmt->method('get_result')->willReturn($mockResult);

        $mockConn = $this->createMock(\mysqli::class);
        $mockConn->method('prepare')->willReturnCallback(function (string $sql) use (&$capturedSql, $mockStmt) {
            $capturedSql = $sql;
            return $mockStmt;
        });

        $repo = new class($mockConn) extends PvDashboardRepository {
            public function __construct(\mysqli $conn)
            {
                $this->conn = $conn;
            }
        };

        $rows = $repo->financialByMonth('2026-01-01', '2026-12-31', 'MESQDTC', 'SCM aprovado');

        $this->assertCount(2, $rows);
        $this->assertSame('1000.00', $rows[0]['emitido']);
        $this->assertSame('0.00', $rows[0]['cobrado']);
        $this->assertSame('0.00', $rows[1]['emitido']);
        $this->assertSame('1000.00', $rows[1]['cobrado']);

        $normalizedSql = preg_replace('/\s+/', ' ', strtolower($capturedSql));
        $this->assertStringContainsString("date_format(pv.data, '%y-%m') as mes", $normalizedSql);
        $this->assertStringContainsString('pv.ciclo as mes', $normalizedSql);
        $this->assertStringContainsString('union all', $normalizedSql);
        $this->assertStringContainsString('sum(emitido)', $normalizedSql);
        $this->assertStringContainsString('sum(cobrado)', $normalizedSql);
        $this->assertStringNotContainsString('previsao', $normalizedSql);

        // Both UNION branches receive status='SCM aprovado' + periodStart, periodEnd, location
        $this->assertSame('ssss' . 'ssss', $capturedTypes);
        $this->assertSame(
            ['SCM aprovado', '2026-01-01', '2026-12-31', 'MESQDTC', 'SCM aprovado', '2026-01-01', '2026-12-31', 'MESQDTC'],
            $capturedParams
        );
    }
}
