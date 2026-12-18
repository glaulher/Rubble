<?php

namespace Tests\Unit;

use App\Api\Services\PvEmailService;
use PHPUnit\Framework\TestCase;

class PvEmailServiceTest extends TestCase
{
    // --- send ---

    public function testSendReturnsErrorForInvalidSubject(): void
    {
        $pv = [
            'id' => 1,
            'numero_pv' => '26001',
            'local' => 'Sala A',
            'status' => 'ativo',
            'equipamento_id' => 5,
            'tickets' => [['os' => '1234']],
        ];

        $service = new PvEmailService();
        $result = $service->send($pv, [], 'invalid_subject');

        $this->assertFalse($result['success']);
        $this->assertSame('Assunto inválido', $result['message']);
    }

    public function testSendReturnsErrorWhenPvHasNoOs(): void
    {
        $pv = [
            'id' => 1,
            'numero_pv' => '26001',
            'local' => 'Sala A',
            'status' => 'ativo',
            'equipamento_id' => 5,
            'tickets' => [],
        ];

        $service = new PvEmailService();
        $result = $service->send($pv, [], 'materiais');

        $this->assertFalse($result['success']);
        $this->assertSame('PV não possui número de OS', $result['message']);
    }

    // --- buildPlainText ---

    public function testBuildPlainTextConvertsParagraphsToNewlines(): void
    {
        $this->assertSame("Olá\nMundo", PvEmailService::buildPlainText('<p>Olá</p><p>Mundo</p>'));
    }

    public function testBuildPlainTextBreaksBrTags(): void
    {
        $this->assertSame("Linha 1\nLinha 2", PvEmailService::buildPlainText('Linha 1<br>Linha 2'));
    }

    public function testBuildPlainTextSpacesTableCells(): void
    {
        $this->assertSame('A B', PvEmailService::buildPlainText('<tr><td>A</td><td>B</td></tr>'));
    }

    public function testBuildPlainTextDecodesEntities(): void
    {
        $this->assertSame('Custo & prazo', PvEmailService::buildPlainText('<p>Custo &amp; prazo</p>'));
    }

    public function testBuildPlainTextCollapsesBlankLines(): void
    {
        $this->assertSame("a\nb", PvEmailService::buildPlainText("<p>a</p>\n\n\n<p>b</p>"));
    }

    public function testBuildPlainTextReturnsEmptyForEmptyHtml(): void
    {
        $this->assertSame('', PvEmailService::buildPlainText(''));
    }

    // --- buildBatchBody ---

    public function testBuildBatchBodyShowsPerPvTotalsAndSummaryWhenMultiplePvs(): void
    {
        $pvs = [
            [
                'id' => 10,
                'numero_pv' => '260010',
                'local' => 'Site Alpha',
                'equipamento' => 'Chiller 01',
                'capacidade' => 250,
                'itens' => [
                    [
                        'lpu_origem' => 'lpu_pecas',
                        'numero_item' => '1.1',
                        'descricao_lpu' => 'Filtro secador',
                        'descricao' => 'Troca de filtro',
                        'valor' => 500.00,
                        'quantidade' => 2,
                        'valor_total' => 1000.00,
                    ],
                    [
                        'lpu_origem' => 'lpu_pecas',
                        'numero_item' => '1.2',
                        'descricao_lpu' => 'Gás R134a',
                        'descricao' => 'Carga de gás',
                        'valor' => 500.00,
                        'quantidade' => 1,
                        'valor_total' => 500.00,
                    ],
                ],
            ],
            [
                'id' => 11,
                'numero_pv' => '260011',
                'local' => 'Site Alpha',
                'equipamento' => 'Fancoil 02',
                'capacidade' => 30,
                'itens' => [
                    [
                        'lpu_origem' => 'lpu_servicos',
                        'numero_item' => '2.1',
                        'descricao_lpu' => 'Válvula solenoide',
                        'descricao' => 'Substituição',
                        'valor' => 2350.50,
                        'quantidade' => 1,
                        'valor_total' => 2350.50,
                    ],
                ],
            ],
        ];

        $service = new PvEmailService();
        $html = $service->buildBatchBody($pvs, 'materiais', 'RJ');

        $this->assertStringContainsString('Total PV 260010', $html);
        $this->assertStringContainsString('R$ 1.500,00', $html);
        $this->assertStringContainsString('Total PV 260011', $html);
        $this->assertStringContainsString('R$ 2.350,50', $html);

        $this->assertStringContainsString('Resumo por PV', $html);
        $this->assertStringContainsString('PV 260010', $html);
        $this->assertStringContainsString('Chiller 01 - 250 TR', $html);
        $this->assertStringContainsString('PV 260011', $html);
        $this->assertStringContainsString('Fancoil 02 - 30 TR', $html);
        $this->assertStringContainsString('Total Geral', $html);
        $this->assertStringContainsString('R$ 3.850,50', $html);

        $this->assertStringNotContainsString('>Subtotal<', $html);
    }

    public function testBuildBatchBodyOmitsSummaryWhenOnlyOnePvHasItems(): void
    {
        $pvs = [
            [
                'id' => 10,
                'numero_pv' => '260010',
                'local' => 'Site Alpha',
                'equipamento' => 'Chiller 01',
                'capacidade' => 250,
                'itens' => [
                    [
                        'lpu_origem' => 'lpu_pecas',
                        'numero_item' => '1.1',
                        'descricao_lpu' => 'Filtro',
                        'descricao' => 'Troca',
                        'valor' => 1500.00,
                        'quantidade' => 1,
                        'valor_total' => 1500.00,
                    ],
                ],
            ],
            [
                'id' => 12,
                'numero_pv' => '260012',
                'local' => 'Site Alpha',
                'equipamento' => 'Chiller 02',
                'itens' => [],
            ],
        ];

        $service = new PvEmailService();
        $html = $service->buildBatchBody($pvs, 'materiais', 'RJ');

        $this->assertStringContainsString('Total PV 260010', $html);
        $this->assertStringContainsString('R$ 1.500,00', $html);
        $this->assertStringNotContainsString('Resumo por PV', $html);
        $this->assertStringNotContainsString('Total Geral', $html);
    }

    public function testBuildBatchBodyEscapesHtmlInPvAndEquipmentFields(): void
    {
        $pvs = [
            [
                'id' => 10,
                'numero_pv' => '260010<script>',
                'local' => 'Site <b>Alpha</b>',
                'equipamento' => 'Chiller <img src=x>',
                'capacidade' => 100,
                'itens' => [
                    [
                        'numero_item' => '1',
                        'descricao_lpu' => 'Item',
                        'descricao' => '<script>alert(1)</script>',
                        'valor' => 100.00,
                        'quantidade' => 1,
                        'valor_total' => 100.00,
                    ],
                ],
            ],
            [
                'id' => 11,
                'numero_pv' => '260011',
                'local' => 'Site Alpha',
                'equipamento' => 'Split',
                'itens' => [
                    [
                        'numero_item' => '2',
                        'descricao_lpu' => 'Item 2',
                        'descricao' => 'Normal',
                        'valor' => 200.00,
                        'quantidade' => 1,
                        'valor_total' => 200.00,
                    ],
                ],
            ],
        ];

        $service = new PvEmailService();
        $html = $service->buildBatchBody($pvs, 'servicos', 'ES');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('260010&lt;script&gt;', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        $this->assertStringContainsString('Chiller &lt;img src=x&gt; - 100 TR', $html);
    }

    public function testBuildBatchBodyIncludesMemorialDeCalculoPerPvWhenFiltroDataPresent(): void
    {
        $pvs = [
            [
                'id' => 10,
                'numero_pv' => '260010',
                'local' => 'Site Alpha',
                'equipamento' => 'UTA 01',
                'itens' => [
                    [
                        'numero_item' => '1.1',
                        'descricao_lpu' => 'Filtro G4',
                        'descricao' => 'Substituição de filtros',
                        'valor' => 100.00,
                        'quantidade' => 4,
                        'valor_total' => 400.00,
                        'filtro_data' => json_encode([
                            'tamanho' => '600x600',
                            'qtd_pecas' => 4,
                            'area_placa' => 0.36,
                            'area_plana_total' => 1.44,
                            'qtd_cobrar' => 4,
                        ]),
                    ],
                ],
            ],
        ];

        $service = new PvEmailService();
        $html = $service->buildBatchBody($pvs, 'materiais', 'RJ');

        $this->assertStringContainsString('Memorial de Cálculo', $html);
        $this->assertStringContainsString('600x600', $html);
        $this->assertStringContainsString('Total PV 260010', $html);
        $this->assertStringContainsString('R$ 400,00', $html);
    }

    // --- buildBody ---

    public function testBuildBodySinglePvPreservesProposalAndTotalGeral(): void
    {
        $pv = [
            'id' => 1,
            'numero_pv' => '260001',
            'local' => 'Site Beta',
            'equipamento' => 'Chiller',
            'capacidade' => 180,
            'localidade' => '',
        ];
        $items = [
            [
                'lpu_origem' => 'lpu_pecas',
                'numero_item' => '1.1',
                'descricao_lpu' => 'Compressor',
                'descricao' => 'Troca de compressor',
                'valor' => 1200.00,
                'quantidade' => 2,
                'valor_total' => 2400.00,
                'fatura' => 'flpu',
                'valor_flpu' => 1000.00,
                'bdi' => 20,
                'laudo' => 'L001',
            ],
        ];

        $service = new PvEmailService();
        $html = $service->buildBody($pv, $items, 'servicos', false, 'RJ');

        $this->assertStringContainsString('Proposta', $html);
        $this->assertStringContainsString('Chiller - 180 TR', $html);
        $this->assertStringContainsString('Valor s/ BDI', $html);
        $this->assertStringContainsString('Laudo', $html);
        $this->assertStringContainsString('Total Geral', $html);
        $this->assertStringContainsString('R$ 2.400,00', $html);
    }

    // --- buildBatchSubject ---

    public function testBuildBatchSubjectUsesEditedLocalWhenAddressMissingForFornecimento(): void
    {
        $pvs = [
            [
                'id' => 61,
                'numero_pv' => '260061',
                'local' => 'Fornecimento',
                'local_do_endereco' => null,
                'os' => 'OS-61',
            ],
            [
                'id' => 62,
                'numero_pv' => '260062',
                'local' => 'Fornecimento',
                'local_do_endereco' => null,
                'os' => 'OS-62',
            ],
        ];

        $service = new PvEmailService();
        $subject = $service->buildBatchSubject($pvs, 'materiais', 'Hospital ABC');

        $this->assertSame(
            'PVs: 260061, 260062 - Hospital ABC - Aquisição de Materiais - Hospital ABC - OS-61, OS-62',
            $subject
        );
    }

    public function testBuildBatchSubjectKeepsSiteAddressWhenLocalDoEnderecoPresent(): void
    {
        $pvs = [
            [
                'id' => 10,
                'numero_pv' => '260010',
                'local' => 'Site Alpha',
                'local_do_endereco' => 'Av. Brasil, 500',
                'os' => 'OS-10',
            ],
        ];

        $service = new PvEmailService();
        $subject = $service->buildBatchSubject($pvs, 'servicos', 'Site Alpha');

        $this->assertSame(
            'PVs: 260010 - Site Alpha - Execução de serviços - Av. Brasil, 500 - OS-10',
            $subject
        );
    }
}
