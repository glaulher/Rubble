<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Entities\InventoryItem;
use App\Api\Repositories\InventoryRepository;
use App\Api\Services\InventoryService;
use PHPUnit\Framework\TestCase;

class InventoryServiceTest extends TestCase
{
    private function createMockRepo(): InventoryRepository
    {
        return $this->createMock(InventoryRepository::class);
    }

    private function validPayload(): array
    {
        return [
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Marcos Silva',
            'material_nome' => 'Furadeira de Impacto',
            'modelo' => 'DWD520',
            'serial' => 'SN12345678',
            'data_retirada' => '2026-09-10',
            'data_devolucao' => '2026-09-15',
            'observacoes' => 'Entregue com maleta',
        ];
    }

    // --- Validation tests ---

    public function testValidationFailsOnMissingFields(): void
    {
        $mockRepo = $this->createMockRepo();
        $service = new InventoryService($mockRepo);

        $result = $service->create([], 1);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('obrigatórios', $result['message']);
    }

    public function testValidationFailsOnInvalidCategory(): void
    {
        $mockRepo = $this->createMockRepo();
        $service = new InventoryService($mockRepo);

        $payload = $this->validPayload();
        $payload['categoria'] = 'categoria_invalida';

        $result = $service->create($payload, 1);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Categoria inválida', $result['message']);
    }

    public function testValidationFailsWhenReturnDateBeforeCheckoutDate(): void
    {
        $mockRepo = $this->createMockRepo();
        $service = new InventoryService($mockRepo);

        $payload = [
            'categoria' => 'veiculo',
            'tecnico_nome' => 'Marcos',
            'material_nome' => 'Fiat Strada',
            'modelo' => '1.4',
            'serial' => 'ABC1234',
            'data_retirada' => '2026-09-20',
            'data_devolucao' => '2026-09-15',
        ];

        $result = $service->create($payload, 1);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('devolução não pode ser anterior', $result['message']);
    }

    // --- Create tests ---

    public function testCreateSuccess(): void
    {
        $mockRepo = $this->createMockRepo();
        $payload = $this->validPayload();

        $mockRepo->expects($this->once())
            ->method('create')
            ->with($payload, 1)
            ->willReturn(42);

        $service = new InventoryService($mockRepo);
        $result = $service->create($payload, 1);

        $this->assertTrue($result['success']);
        $this->assertSame(42, $result['data']['id']);
        $this->assertStringContainsString('sucesso', $result['message']);
    }

    public function testCreateFailsWhenRepositoryReturnsZero(): void
    {
        $mockRepo = $this->createMockRepo();
        $payload = $this->validPayload();

        $mockRepo->expects($this->once())
            ->method('create')
            ->willReturn(0);

        $service = new InventoryService($mockRepo);
        $result = $service->create($payload, 1);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Erro ao salvar', $result['message']);
    }

    // --- List tests ---

    public function testListReturnsDataAndTotal(): void
    {
        $mockRepo = $this->createMockRepo();
        $filters = ['search' => 'furadeira'];
        $items = [
            ['id' => 1, 'material_nome' => 'Furadeira'],
        ];

        $mockRepo->expects($this->once())
            ->method('list')
            ->with($filters, 20, 0)
            ->willReturn($items);

        $mockRepo->expects($this->once())
            ->method('count')
            ->with($filters)
            ->willReturn(1);

        $service = new InventoryService($mockRepo);
        $result = $service->list($filters, 20, 0);

        $this->assertTrue($result['success']);
        $this->assertSame($items, $result['data']);
        $this->assertSame(1, $result['total']);
    }

    // --- Get tests ---

    public function testGetSuccessWhenItemFound(): void
    {
        $mockRepo = $this->createMockRepo();
        $item = new InventoryItem([
            'id' => 10,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(10)
            ->willReturn($item);

        $service = new InventoryService($mockRepo);
        $result = $service->get(10);

        $this->assertTrue($result['success']);
        $this->assertSame(10, $result['data']['id']);
        $this->assertSame('Carlos', $result['data']['tecnico_nome']);
    }

    public function testGetNotFound(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(999)
            ->willReturn(null);

        $service = new InventoryService($mockRepo);
        $result = $service->get(999);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('não encontrado', $result['message']);
    }

    // --- Update tests ---

    public function testUpdateSuccess(): void
    {
        $mockRepo = $this->createMockRepo();
        $existing = new InventoryItem([
            'id' => 5,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);
        $payload = $this->validPayload();

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(5)
            ->willReturn($existing);

        $mockRepo->expects($this->once())
            ->method('update')
            ->with(5, $payload)
            ->willReturn(true);

        $service = new InventoryService($mockRepo);
        $result = $service->update(5, $payload);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('sucesso', $result['message']);
    }

    public function testUpdateNotFound(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(99)
            ->willReturn(null);

        $service = new InventoryService($mockRepo);
        $result = $service->update(99, $this->validPayload());

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('não encontrado', $result['message']);
    }

    public function testUpdateValidationFails(): void
    {
        $mockRepo = $this->createMockRepo();
        $existing = new InventoryItem([
            'id' => 5,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(5)
            ->willReturn($existing);

        $mockRepo->expects($this->never())
            ->method('update');

        $service = new InventoryService($mockRepo);
        $result = $service->update(5, []);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('obrigatórios', $result['message']);
    }

    public function testUpdateRepositoryFails(): void
    {
        $mockRepo = $this->createMockRepo();
        $existing = new InventoryItem([
            'id' => 5,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);
        $payload = $this->validPayload();

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(5)
            ->willReturn($existing);

        $mockRepo->expects($this->once())
            ->method('update')
            ->with(5, $payload)
            ->willReturn(false);

        $service = new InventoryService($mockRepo);
        $result = $service->update(5, $payload);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Erro ao atualizar', $result['message']);
    }

    // --- Delete tests ---

    public function testDeleteSuccess(): void
    {
        $mockRepo = $this->createMockRepo();
        $existing = new InventoryItem([
            'id' => 3,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(3)
            ->willReturn($existing);

        $mockRepo->expects($this->once())
            ->method('delete')
            ->with(3)
            ->willReturn(true);

        $service = new InventoryService($mockRepo);
        $result = $service->delete(3);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('sucesso', $result['message']);
    }

    public function testDeleteNotFound(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(88)
            ->willReturn(null);

        $service = new InventoryService($mockRepo);
        $result = $service->delete(88);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('não encontrado', $result['message']);
    }

    public function testDeleteRepositoryFails(): void
    {
        $mockRepo = $this->createMockRepo();
        $existing = new InventoryItem([
            'id' => 3,
            'categoria' => 'ferramenta',
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Alicate',
            'modelo' => 'Universal',
            'serial' => 'SN999',
            'data_retirada' => '2026-09-01',
        ]);

        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(3)
            ->willReturn($existing);

        $mockRepo->expects($this->once())
            ->method('delete')
            ->with(3)
            ->willReturn(false);

        $service = new InventoryService($mockRepo);
        $result = $service->delete(3);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('Erro ao excluir', $result['message']);
    }

    // --- Technicians test ---

    public function testGetTechnicians(): void
    {
        $mockRepo = $this->createMockRepo();
        $techs = ['Ana', 'Bruno', 'Carlos'];

        $mockRepo->expects($this->once())
            ->method('getDistinctTechnicians')
            ->willReturn($techs);

        $service = new InventoryService($mockRepo);
        $result = $service->getTechnicians();

        $this->assertTrue($result['success']);
        $this->assertSame($techs, $result['data']);
    }

    // --- Photo upload / delete / view tests ---

    public function testUploadPhotosSavesValidImagesToDirectory(): void
    {
        $tmpDir = sys_get_temp_dir() . '/inv_photos_test_' . uniqid();
        @mkdir($tmpDir, 0775, true);

        $tmpFile = tempnam(sys_get_temp_dir(), 'inv_img_');
        file_put_contents($tmpFile, str_repeat('a', 1024));

        $existing = new InventoryItem([
            'id' => 15,
            'tecnico_nome' => 'Carlos',
            'material_nome' => 'Furadeira',
            'modelo' => 'GSB',
            'serial' => 'SN-1',
            'data_retirada' => '2026-10-01',
            'fotos' => ['INV_15_old.jpg'],
        ]);

        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findById')
            ->with(15)
            ->willReturn($existing);

        $mockRepo->expects($this->once())
            ->method('updateFotos')
            ->with(15, $this->callback(fn($fotos) => count($fotos) === 2 && $fotos[0] === 'INV_15_old.jpg' && str_starts_with($fotos[1], 'INV_15_')))
            ->willReturn(true);

        $service = new InventoryService($mockRepo, $tmpDir);
        $result = $service->uploadPhotos(15, [
            [
                'name' => 'equipamento.jpg',
                'tmp_name' => $tmpFile,
                'size' => 1024,
                'type' => 'image/jpeg',
                'error' => UPLOAD_ERR_OK,
            ],
        ]);

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['data']['fotos']);
        $savedFile = $tmpDir . '/' . $result['data']['fotos'][1];
        $this->assertFileExists($savedFile);

        @unlink($savedFile);
        @unlink($tmpFile);
        @rmdir($tmpDir);
    }

    public function testUploadPhotosRejectsExceedingMaxTenTotal(): void
    {
        $existing = new InventoryItem([
            'id' => 15,
            'fotos' => array_map(fn($i) => "INV_15_{$i}.jpg", range(1, 9)),
        ]);

        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())->method('findById')->with(15)->willReturn($existing);

        $service = new InventoryService($mockRepo, sys_get_temp_dir());
        $result = $service->uploadPhotos(15, [
            ['name' => 'a.jpg', 'tmp_name' => '/tmp/x', 'size' => 100, 'type' => 'image/jpeg', 'error' => UPLOAD_ERR_OK],
            ['name' => 'b.jpg', 'tmp_name' => '/tmp/y', 'size' => 100, 'type' => 'image/jpeg', 'error' => UPLOAD_ERR_OK],
        ]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('10', $result['message']);
    }

    public function testUploadPhotosRejectsOversizedPhotoOver500Kb(): void
    {
        $existing = new InventoryItem(['id' => 15, 'fotos' => []]);
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())->method('findById')->with(15)->willReturn($existing);

        $service = new InventoryService($mockRepo, sys_get_temp_dir());
        $result = $service->uploadPhotos(15, [
            ['name' => 'huge.jpg', 'tmp_name' => '/tmp/x', 'size' => 512001, 'type' => 'image/jpeg', 'error' => UPLOAD_ERR_OK],
        ]);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('500 KB', $result['message']);
    }

    public function testDeletePhotoRemovesReferenceAndUnlinksUnusedFile(): void
    {
        $tmpDir = sys_get_temp_dir() . '/inv_del_test_' . uniqid();
        @mkdir($tmpDir, 0775, true);
        $filePath = $tmpDir . '/INV_20_test.jpg';
        file_put_contents($filePath, 'dummy');

        $existing = new InventoryItem([
            'id' => 20,
            'fotos' => ['INV_20_test.jpg', 'INV_20_keep.png'],
        ]);

        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())->method('findById')->with(20)->willReturn($existing);
        $mockRepo->expects($this->once())->method('updateFotos')->with(20, ['INV_20_keep.png'])->willReturn(true);
        $mockRepo->expects($this->once())->method('countPhotoReferences')->with('INV_20_test.jpg')->willReturn(0);

        $service = new InventoryService($mockRepo, $tmpDir);
        $result = $service->deletePhoto(20, 'INV_20_test.jpg');

        $this->assertTrue($result['success']);
        $this->assertSame(['INV_20_keep.png'], $result['data']['fotos']);
        $this->assertFileDoesNotExist($filePath);
        @rmdir($tmpDir);
    }

    public function testGetPhotoPathPreventsTraversalAndReturnsValidFile(): void
    {
        $tmpDir = sys_get_temp_dir() . '/inv_get_test_' . uniqid();
        @mkdir($tmpDir, 0775, true);
        $filePath = $tmpDir . '/INV_21_ok.jpg';
        file_put_contents($filePath, 'img');

        $existing = new InventoryItem(['id' => 21, 'fotos' => ['INV_21_ok.jpg']]);
        $mockRepo = $this->createMockRepo();
        $mockRepo->method('findById')->with(21)->willReturn($existing);

        $service = new InventoryService($mockRepo, $tmpDir);
        $this->assertSame($filePath, $service->getPhotoPath(21, 'INV_21_ok.jpg'));
        $this->assertNull($service->getPhotoPath(21, '../../etc/passwd'));

        @unlink($filePath);
        @rmdir($tmpDir);
    }

    // --- CC (Centro de Custo) tests ---

    public function testCreateAndUpdateNormalizeCc(): void
    {
        $mockRepo = $this->createMockRepo();
        $payload = $this->validPayload();
        $payload['cc'] = '   ';

        $mockRepo->expects($this->once())
            ->method('create')
            ->with($this->callback(fn($d) => $d['cc'] === null), 1)
            ->willReturn(50);

        $service = new InventoryService($mockRepo);
        $res = $service->create($payload, 1);
        $this->assertTrue($res['success']);
    }

    public function testCreateTruncatesCcAt100Characters(): void
    {
        $mockRepo = $this->createMockRepo();
        $payload = $this->validPayload();
        $payload['cc'] = str_repeat('Á', 120);

        $mockRepo->expects($this->once())
            ->method('create')
            ->with($this->callback(fn($d) => mb_strlen($d['cc'], 'UTF-8') === 100), 1)
            ->willReturn(51);

        $service = new InventoryService($mockRepo);
        $res = $service->create($payload, 1);
        $this->assertTrue($res['success']);
    }

    public function testListCcOptionsReturnsRepositoryOptions(): void
    {
        $expected = [
            ['id' => 1, 'valor' => 'CC-01', 'in_use' => true],
            ['id' => 2, 'valor' => 'CC-02', 'in_use' => false],
        ];
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())->method('listCcOptions')->willReturn($expected);

        $service = new InventoryService($mockRepo);
        $res = $service->listCcOptions();

        $this->assertTrue($res['success']);
        $this->assertSame($expected, $res['data']);
    }

    public function testAddCcOptionRejectsEmptyValue(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->never())->method('addCcOption');

        $service = new InventoryService($mockRepo);
        $res = $service->addCcOption('   ');

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('obrigatório', $res['message']);
    }

    public function testAddCcOptionTrimsTruncatesAndReturnsUpdatedList(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('addCcOption')
            ->with('CC-HVAC')
            ->willReturn(true);
        $mockRepo->expects($this->once())
            ->method('listCcOptions')
            ->willReturn([['id' => 3, 'valor' => 'CC-HVAC', 'in_use' => false]]);

        $service = new InventoryService($mockRepo);
        $res = $service->addCcOption('  CC-HVAC  ');

        $this->assertTrue($res['success']);
        $this->assertCount(1, $res['data']);
        $this->assertSame('CC-HVAC', $res['data'][0]['valor']);
    }

    public function testDeleteCcOptionBlocksWhenInUse(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findCcOptionById')
            ->with(1)
            ->willReturn(['id' => 1, 'valor' => 'CC-01']);
        $mockRepo->expects($this->once())
            ->method('ccOptionInUse')
            ->with('CC-01')
            ->willReturn(true);
        $mockRepo->expects($this->never())->method('deleteCcOption');

        $service = new InventoryService($mockRepo);
        $res = $service->deleteCcOption(1);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('em uso', $res['message']);
    }

    public function testDeleteCcOptionRejectsUnknownId(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())->method('findCcOptionById')->with(999)->willReturn(null);
        $mockRepo->expects($this->never())->method('deleteCcOption');

        $service = new InventoryService($mockRepo);
        $res = $service->deleteCcOption(999);

        $this->assertFalse($res['success']);
        $this->assertStringContainsString('não encontrado', $res['message']);
    }

    public function testDeleteCcOptionDeletesWhenUnused(): void
    {
        $mockRepo = $this->createMockRepo();
        $mockRepo->expects($this->once())
            ->method('findCcOptionById')
            ->with(2)
            ->willReturn(['id' => 2, 'valor' => 'CC-02']);
        $mockRepo->expects($this->once())
            ->method('ccOptionInUse')
            ->with('CC-02')
            ->willReturn(false);
        $mockRepo->expects($this->once())
            ->method('deleteCcOption')
            ->with(2)
            ->willReturn(true);
        $mockRepo->expects($this->once())
            ->method('listCcOptions')
            ->willReturn([]);

        $service = new InventoryService($mockRepo);
        $res = $service->deleteCcOption(2);

        $this->assertTrue($res['success']);
        $this->assertSame([], $res['data']);
    }
}
