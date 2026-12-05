<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Auth\AuthService;
use App\Api\Controllers\PlantaoController;
use App\Api\Helpers\Response;
use App\Api\Middleware\RateLimitMiddleware;
use App\Api\Services\PlantaoService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PlantaoControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Response::$exitEnabled = false;
        $_GET = [];
        $_POST = [];
        if (ob_get_level()) {
            ob_clean();
        }
    }

    public function testAuthAndRateLimitAllowPlantaoForExpectedRoles(): void
    {
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'admin'], 'plantao', 'GET', null));
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'coordenador'], 'plantao', 'POST', null));
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'gerente'], 'plantao', 'PUT', null));
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'administrativo'], 'plantao', 'GET', null));
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'administrativo'], 'plantao', 'POST', null));
        $this->assertTrue(AuthService::requireRole((object) ['role' => 'admin'], 'plantao', 'DELETE', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'coordenador'], 'plantao', 'DELETE', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'gerente'], 'plantao', 'DELETE', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'administrativo'], 'plantao', 'DELETE', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'cliente'], 'plantao', 'GET', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'cliente'], 'plantao', 'POST', null));
        $this->assertFalse(AuthService::requireRole((object) ['role' => 'cliente'], 'plantao', 'DELETE', null));

        $ref = new \ReflectionClass(RateLimitMiddleware::class);
        $limits = $ref->getConstant('LIMITS');
        $this->assertArrayHasKey('plantao', $limits);
    }

    public function testGetControleReturnsServiceData(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('getControle')
            ->with('2026-12', $this->isType('array'))
            ->willReturn([
                'competencia' => '2026-12',
                'periodo' => ['inicio' => '2026-11-16', 'fim' => '2026-12-15'],
                'kpis' => ['total_colaboradores' => 1, 'pendentes' => 1, 'lancados' => 0],
                'dados' => [],
            ]);

        $_GET['competencia'] = '2026-12';
        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->getControle();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertTrue($decoded['success']);
        $this->assertSame('2026-12', $decoded['competencia']);
        $this->assertSame(1, $decoded['kpis']['total_colaboradores']);
    }

    public function testGetControleReturns400OnInvalidArgumentException(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->method('getControle')
            ->willThrowException(new InvalidArgumentException('Competência inválida'));

        $_GET['competencia'] = 'invalido';
        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->getControle();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['success']);
        $this->assertSame('Competência inválida', $decoded['message']);
    }

    public function testSaveControleReturnsSuccess(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('saveControleLancamento')
            ->willReturn(true);

        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->saveControle(['colaborador_id' => 1, 'competencia' => '2026-12', 'lancado' => 1], ['username' => 'admin']);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertTrue($decoded['success']);
    }

    public function testSaveEscalaReturnsCreatedId(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('saveEscala')
            ->willReturn(99);

        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->saveEscala([
            'tipo' => 'clima',
            'data_inicio' => '2026-11-23',
            'data_fim' => '2026-11-30',
            'colaboradores_texto' => 'José / Vinícius',
        ], ['id' => 1, 'username' => 'admin']);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertTrue($decoded['success']);
        $this->assertSame(99, $decoded['id']);
    }

    public function testDeleteControleCallsServiceAndReturnsSuccess(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('deleteControleLinha')
            ->with(12, '2026-12', 'admin1')
            ->willReturn(true);

        $_GET['colaborador_id'] = '12';
        $_GET['competencia'] = '2026-12';
        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->deleteControle(null, (object) ['username' => 'admin1']);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertTrue($decoded['success']);
    }

    public function testImportEscalasCallsServiceAndReturnsSummary(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('importEscalasBatch')
            ->willReturn([
                'escalas_inseridas' => 6,
                'escalas_ignoradas' => 0,
                'especiais_inseridos' => 4,
                'especiais_ignorados' => 0,
            ]);

        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->importEscalas(['clima' => [], 'especial' => [], 'chiller' => []], (object) ['id' => 1]);
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertTrue($decoded['success']);
        $this->assertSame(6, $decoded['escalas_inseridas']);
        $this->assertSame(4, $decoded['especiais_inseridos']);
    }

    public function testExportEscalasXlsxReturnsErrorJsonWhenServiceFails(): void
    {
        $mockService = $this->createMock(PlantaoService::class);
        $mockService->expects($this->once())
            ->method('exportEscalasXlsx')
            ->willReturn(['success' => false, 'message' => 'Nenhuma escala encontrada.', 'code' => 404]);

        $controller = new PlantaoController($mockService);

        ob_start();
        $controller->exportEscalasXlsx();
        $output = ob_get_clean();

        $decoded = json_decode($output, true);
        $this->assertFalse($decoded['success']);
        $this->assertSame('Nenhuma escala encontrada.', $decoded['message']);
    }
}
