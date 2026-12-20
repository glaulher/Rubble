import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import { readFileSync } from 'fs';
import { resolve } from 'path';
import {
  renderPvFinancialChart,
  renderPvStatusCards,
  renderPvScmLinkedCards,
  renderPvHorizontalChart,
  renderPvParetoChart,
  renderPvItemsTable,
  buildPvDashboardPrintHtml,
  exportPvDashboardPdf,
  openPvCardDetailModal,
  getPvFilters,
  pvChartColors,
  pvTooltipStyle,
  pvFormatQuantity,
  destroyPvCharts,
  createEmitidoGradient,
  createCobradoGradient,
} from '../public/js/pv/dashboard.js';

const dashboardViewHtml = readFileSync(resolve(__dirname, '../app/Views/pv/dashboard.html'), 'utf-8');

describe('PV Dashboard - Emissão vs Cobrança por Mês (SCM Aprovado)', () => {
  let originalChart;

  beforeEach(() => {
    originalChart = globalThis.Chart;
    document.body.innerHTML = dashboardViewHtml;
  });

  afterEach(() => {
    destroyPvCharts();
    globalThis.Chart = originalChart;
  });

  it('displays the updated chart title in dashboard.html', () => {
    expect(dashboardViewHtml).toContain('Emissão vs Cobrança por Mês (SCM Aprovado)');
    expect(dashboardViewHtml).not.toContain('Faturamento vs Previsão por Mês');
    expect(dashboardViewHtml).toContain('Locais que mais Faturam');
    expect(dashboardViewHtml).not.toContain('Pareto — Locais que mais Faturam');
    expect(dashboardViewHtml).toContain('Equipamentos que mais Geraram Receita');
    expect(dashboardViewHtml).not.toContain('Equipamentos que mais Geraram PV');
  });

  it('renders emitido (pv.data) and cobrado (pv.ciclo) series in renderPvFinancialChart', () => {
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    renderPvFinancialChart([
      { mes: '2026-05', emitido: '50000.00', cobrado: '20000.00' },
      { mes: '2026-06', emitido: '10000.00', cobrado: '40000.00' },
    ]);

    expect(capturedConfig).not.toBeNull();
    expect(capturedConfig.data.labels).toEqual(['2026-05', '2026-06']);
    expect(capturedConfig.data.datasets[0].label).toBe('Emitido (Data PV)');
    expect(capturedConfig.data.datasets[0].data).toEqual([50000, 10000]);
    expect(capturedConfig.data.datasets[1].label).toBe('Cobrado (Ciclo)');
    expect(capturedConfig.data.datasets[1].data).toEqual([20000, 40000]);

    const legendLabels = capturedConfig.options.plugins.legend.labels.generateLabels(capturedConfig);
    expect(legendLabels.map((l) => l.text)).toEqual(['Emitido (Data PV)', 'Cobrado (Ciclo)']);
    expect(legendLabels[1].fillStyle).toBe('#c026d3');
  });

  it('creates pink-dominant gradient stops in createCobradoGradient and paints legend boxes via plugin', () => {
    const stops = [];
    const mockCtx = {
      createLinearGradient: () => ({
        addColorStop: (offset, color) => stops.push([offset, color]),
      }),
    };

    createCobradoGradient(mockCtx, 100, 0);
    expect(stops).toEqual([
      [0, '#8b5cf6'],
      [0.35, '#c026d3'],
      [1, '#d946ef'],
    ]);

    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    renderPvFinancialChart([{ mes: '2026-05', emitido: '100', cobrado: '200' }]);

    const plugin = capturedConfig.plugins.find((p) => p.id === 'pvFinancialLegendGradient');
    expect(plugin).toBeDefined();

    const fillRectCalls = [];
    const pluginCtx = {
      save: () => {},
      restore: () => {},
      fillStyle: null,
      createLinearGradient: () => ({ addColorStop: () => {} }),
      fillRect: (...args) => fillRectCalls.push(args),
    };
    plugin.afterDatasetsDraw({
      ctx: pluginCtx,
      legend: {
        options: { labels: { boxWidth: 20, boxHeight: 12 } },
        legendHitBoxes: [
          { left: 100, top: 8, width: 120, height: 16 },
          { left: 230, top: 8, width: 110, height: 16 },
        ],
      },
    });

    expect(fillRectCalls).toEqual([
      [100, 10, 20, 12],
      [230, 10, 20, 12],
    ]);
  });

  it('renders the 6 executive funnel cards without Cancelados and shows Total Geral', () => {
    globalThis.Chart = class {
      constructor() {}
      destroy() {}
    };

    expect(dashboardViewHtml).toContain('id="pvCardScmAprovado"');
    expect(dashboardViewHtml).toContain('id="pvCardAguardandoLiberacao"');
    expect(dashboardViewHtml).toContain('id="pvCardLiberadoExecucao"');
    expect(dashboardViewHtml).toContain('id="pvCardScmEnviado"');
    expect(dashboardViewHtml).toContain('id="pvCardNegados"');
    expect(dashboardViewHtml).toContain('id="pvCardTotalGeral"');
    expect(dashboardViewHtml).not.toContain('id="pvCardCancelados"');
    expect(dashboardViewHtml).toContain('Total Geral');
    expect(dashboardViewHtml).not.toContain('Carteira Ativa');
    expect(dashboardViewHtml).toContain('exceto canceladas');

    renderPvStatusCards({
      statusTotalValue: 10000,
      statusBreakdown: [
        { key: 'scm_aprovado', label: 'Faturado', value: 5000, count: 5, type: 'value' },
        { key: 'aguardando_liberacao', label: 'Aguardando Liberação', value: 2000, count: 4, type: 'value' },
        { key: 'liberado_execucao', label: 'Liberado p/ Execução', value: 1500, count: 3, type: 'value' },
        { key: 'scm_enviado', label: 'Em Análise SCM', value: 600, count: 2, type: 'value' },
        { key: 'negados', label: 'Negados', value: 900, count: 1, type: 'value' },
        { key: 'total_geral', label: 'Total Geral', value: 10000, count: 15, type: 'value' },
      ],
    });

    expect(document.getElementById('pvScmAprovado').textContent).toBe('5.000,00');
    expect(document.getElementById('pvScmAprovadoCount').textContent).toBe('5');
    expect(document.getElementById('pvAguardandoLiberacaoVal').textContent).toBe('2.000,00');
    expect(document.getElementById('pvAguardandoLiberacaoCount').textContent).toBe('4');
    expect(document.getElementById('pvLiberadoExecucaoVal').textContent).toBe('1.500,00');
    expect(document.getElementById('pvLiberadoExecucaoCount').textContent).toBe('3');
    expect(document.getElementById('pvScmEnviadoVal').textContent).toBe('600,00');
    expect(document.getElementById('pvScmEnviadoCount').textContent).toBe('2');
    expect(document.getElementById('pvNegadosVal').textContent).toBe('900,00');
    expect(document.getElementById('pvNegadosCount').textContent).toBe('1');
    expect(document.getElementById('pvTotalGeral').textContent).toBe('10.000,00');
    expect(document.getElementById('pvTotalGeralCount').textContent).toBe('15');
    expect(document.getElementById('pvCardScmEnviado').classList.contains('hidden')).toBe(false);
  });

  it('renders horizontal charts ordered from largest to smallest (top to bottom) without reversing', () => {
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    const rows = [
      { descricao_lpu: 'Item Maior', descricao: 'Ignorar A', quantidade: '10', valorTotal: '5000.00' },
      { descricao_lpu: '', descricao: 'Item Medio', quantidade: '5', valorTotal: '2000.00' },
      { descricao_lpu: 'Item Menor', descricao: 'Ignorar C', quantidade: '1', valorTotal: '500.00' },
    ];

    renderPvHorizontalChart(
      'pvMaterialsChart',
      rows,
      (d) => (d.descricao_lpu && d.descricao_lpu.trim()) || d.descricao,
      (d) => parseFloat(d.valorTotal),
      'Valor Total (R$)',
      (d) => d.quantidade
    );

    expect(capturedConfig).not.toBeNull();
    expect(capturedConfig.data.labels).toEqual(['Item Maior', 'Item Medio', 'Item Menor']);
    expect(capturedConfig.data.datasets[0].data).toEqual([5000, 2000, 500]);
  });

  it('shows full untruncated item name in tooltip title while keeping y-axis label truncated', () => {
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    const fullName = 'SERVICO NO MOTOR C/DESMONTAGEM COMPLETA PARA AVALIACAO ELETROMECANICA';
    renderPvHorizontalChart(
      'pvServicesChart',
      [{ descricao_lpu: fullName, descricao: '', quantidade: '5', valorTotal: '32760.00' }],
      (d) => (d.descricao_lpu && d.descricao_lpu.trim()) || d.descricao,
      (d) => parseFloat(d.valorTotal),
      'Valor Total (R$)',
      (d) => d.quantidade
    );

    expect(capturedConfig).not.toBeNull();
    expect(capturedConfig.data.labels[0].length).toBeLessThanOrEqual(28);
    expect(capturedConfig.data.labels[0].endsWith('...')).toBe(true);
    expect(capturedConfig.options.plugins.tooltip.callbacks.title([{ dataIndex: 0 }])).toBe(fullName);
  });

  it('draws currency value on service bars and shows quantity in service tooltip', () => {
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    renderPvHorizontalChart(
      'pvServicesChart',
      [{ descricao_lpu: 'Reparo do motor', descricao: '', quantidade: '7.00', valorTotal: '45864.00' }],
      (d) => (d.descricao_lpu && d.descricao_lpu.trim()) || d.descricao,
      (d) => parseFloat(d.valorTotal),
      'Valor Total (R$)',
      (d) => d.quantidade,
      {
        valueType: 'currency',
        barLabelType: 'value',
        getSecondaryTooltip: (d) => 'Quantidade: ' + pvFormatQuantity(d.quantidade),
      }
    );

    expect(pvFormatQuantity('7.00')).toBe('7');
    expect(pvFormatQuantity('212.84')).toBe('212,84');
    expect(capturedConfig).not.toBeNull();
    expect(capturedConfig.options.plugins.tooltip.callbacks.label({ parsed: { x: 45864 } })).toBe('R$ 45.864,00');
    expect(capturedConfig.options.plugins.tooltip.callbacks.afterLabel({ dataIndex: 0 })).toBe('Quantidade: 7');

    const drawnTexts = [];
    const plugin = capturedConfig.plugins.find((p) => p.id === 'barLabels');
    expect(plugin).toBeDefined();
    expect(plugin.afterDraw).toBeUndefined();
    plugin.afterDatasetsDraw({
      getDatasetMeta: () => ({ data: [{ x: 200, y: 20 }] }),
      ctx: {
        save: () => {},
        restore: () => {},
        fillText: (text) => drawnTexts.push(text),
      },
    });
    expect(drawnTexts).toEqual(['R$ 45.864,00']);
  });

  it('renders top materials ordered and sized by quantity with value in secondary tooltip', () => {
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
      }
      destroy() {}
    };

    renderPvHorizontalChart(
      'pvMaterialsChart',
      [
        { descricao_lpu: 'Parafuso sextavado', descricao: '', quantidade: '140.00', valorTotal: '50.40' },
        { descricao_lpu: 'FILTRO F5', descricao: '', quantidade: '33.00', valorTotal: '5466.12' },
      ],
      (d) => (d.descricao_lpu && d.descricao_lpu.trim()) || d.descricao,
      (d) => parseFloat(d.quantidade),
      'Quantidade',
      (d) => d.quantidade,
      {
        valueType: 'quantity',
        barLabelType: 'quantity',
        getSecondaryTooltip: (d) => 'Valor Total: R$ ' + parseFloat(d.valorTotal).toFixed(2),
      }
    );

    expect(capturedConfig).not.toBeNull();
    expect(capturedConfig.data.datasets[0].data).toEqual([140, 33]);
    expect(capturedConfig.options.scales.x.ticks.callback(140)).toBe('140');
    expect(capturedConfig.options.plugins.tooltip.callbacks.label({ parsed: { x: 140 } })).toBe('Quantidade: 140');
    expect(capturedConfig.options.plugins.tooltip.callbacks.afterLabel({ dataIndex: 0 })).toBe('Valor Total: R$ 50.40');
  });

  it('uses an opaque tooltip background across PV dashboard charts', () => {
    const style = pvTooltipStyle();
    expect(style.backgroundColor).toBe('#0f172a');
    expect(style.borderWidth).toBe(1);

    const configs = [];
    globalThis.Chart = class {
      constructor(_ctx, config) {
        configs.push(config);
      }
      destroy() {}
    };

    renderPvFinancialChart([{ mes: '2026-05', emitido: '100', cobrado: '200' }]);
    renderPvParetoChart([{ local: 'RJOEN', totalValue: 1000 }]);
    renderPvHorizontalChart(
      'pvMaterialsChart',
      [{ descricao_lpu: 'Item', descricao: '', quantidade: '1', valorTotal: '100' }],
      (d) => d.descricao_lpu,
      (d) => parseFloat(d.valorTotal),
      'Valor'
    );

    expect(configs).toHaveLength(3);
    configs.forEach((cfg) => {
      expect(cfg.options.plugins.tooltip.backgroundColor).toBe(style.backgroundColor);
      expect(cfg.options.plugins.tooltip.titleColor).toBe('#f8fafc');
      expect(cfg.options.plugins.tooltip.bodyColor).toBe('#e2e8f0');
    });
  });

  it('renders the approved items table with LPU/FLPU, blank item number for FLPU, and filters safely', () => {
    expect(dashboardViewHtml).toContain('id="pvItemsTable"');
    expect(dashboardViewHtml).toContain('id="pvItemsTableBody"');
    expect(dashboardViewHtml).toContain('Nº Item LPU');
    expect(dashboardViewHtml).toContain('Nome do Material');
    expect(dashboardViewHtml).toContain('Qtd.');
    expect(dashboardViewHtml).toContain('Valor Unitário');
    expect(dashboardViewHtml).toContain('Total');

    renderPvItemsTable([
      { tipo: 'LPU', numeroItem: '66', nome: 'FILTRO G4', quantidade: 10, valorUnitario: 143.55, valorTotal: 1435.50 },
      { tipo: 'FLPU', numeroItem: '', nome: '<script>alert(1)</script> Oleo', quantidade: 2.5, valorUnitario: 400.00, valorTotal: 1000.00 },
    ]);

    const tbody = document.getElementById('pvItemsTableBody');
    const rows = tbody.querySelectorAll('tr');
    expect(rows).toHaveLength(2);

    const lpuCells = rows[0].querySelectorAll('td');
    expect(lpuCells[0].textContent.trim()).toBe('LPU');
    expect(lpuCells[1].textContent.trim()).toBe('66');
    expect(lpuCells[2].textContent.trim()).toBe('FILTRO G4');
    expect(lpuCells[3].textContent.trim()).toBe('10');
    expect(lpuCells[4].textContent.trim()).toBe('R$ 143,55');
    expect(lpuCells[5].textContent.trim()).toBe('R$ 1.435,50');

    const flpuCells = rows[1].querySelectorAll('td');
    expect(flpuCells[0].textContent.trim()).toBe('FLPU');
    expect(flpuCells[1].textContent.trim()).toBe('');
    expect(flpuCells[2].innerHTML).not.toContain('<script>');
    expect(flpuCells[3].textContent.trim()).toBe('2,50');
    expect(flpuCells[4].textContent.trim()).toBe('R$ 400,00');
    expect(flpuCells[5].textContent.trim()).toBe('R$ 1.000,00');

    const typeFilter = document.getElementById('pvItemsTypeFilter');
    typeFilter.value = 'FLPU';
    typeFilter.dispatchEvent(new Event('change'));
    expect(tbody.querySelectorAll('tr')).toHaveLength(1);
    expect(tbody.querySelectorAll('tr')[0].querySelectorAll('td')[0].textContent.trim()).toBe('FLPU');

    typeFilter.value = 'ALL';
    typeFilter.dispatchEvent(new Event('change'));
    const search = document.getElementById('pvItemsSearch');
    search.value = '66';
    search.dispatchEvent(new Event('input'));
    expect(tbody.querySelectorAll('tr')).toHaveLength(1);
    expect(tbody.querySelectorAll('tr')[0].querySelectorAll('td')[2].textContent.trim()).toBe('FILTRO G4');
    expect(tbody.querySelectorAll('tr')[0].querySelectorAll('td')[1].className).toContain('text-slate-800');
  });

  it('uses high-contrast light-mode chart colors and updates active charts on themechange', () => {
    document.documentElement.classList.remove('dark');
    const light = pvChartColors();
    expect(light.tick).toBe('#334155');
    expect(light.title).toBe('#1e293b');
    expect(light.label).toBe('#0f172a');

    document.documentElement.classList.add('dark');
    let updateCalled = false;
    let capturedConfig = null;
    globalThis.Chart = class {
      constructor(_ctx, config) {
        capturedConfig = config;
        this.options = config.options;
      }
      update() { updateCalled = true; }
      destroy() {}
    };

    renderPvFinancialChart([{ mes: '2026-05', emitido: '100', cobrado: '200' }]);
    expect(capturedConfig.options.scales.y.ticks.color).toBe('#cbd5e1');

    document.documentElement.classList.remove('dark');
    window.dispatchEvent(new Event('themechange'));

    expect(updateCalled).toBe(true);
    expect(capturedConfig.options.scales.y.ticks.color).toBe('#334155');
    expect(capturedConfig.options.scales.y.title.color).toBe('#1e293b');
    expect(capturedConfig.options.scales.x.ticks.color).toBe('#334155');
  });

  it('builds print PDF HTML preserving gradient background, colors, chart images, and LPU/FLPU table', () => {
    const htmlLight = buildPvDashboardPrintHtml({
      statusBreakdown: [
        { key: 'scm_aprovado', label: 'Faturado', value: 15000, count: 4 },
        { key: 'negados', label: 'Negados', value: 500, count: 1 },
        { key: 'total_geral', label: 'Total Geral', value: 15500, count: 5 },
      ],
      itemsTable: [
        { tipo: 'LPU', numeroItem: '66', nome: 'FILTRO G4', quantidade: 10, valorUnitario: 100, valorTotal: 1000 },
        { tipo: 'FLPU', numeroItem: '', nome: '<img src=x onerror=alert(1)> Especial', quantidade: 2, valorUnitario: 250, valorTotal: 500 },
      ],
    }, {
      isDark: false,
      filters: { period_start: '2026-01-01', period_end: '2026-12-31', location: 'MESQDTC' },
      chartImages: {
        financial: 'data:image/png;base64,FIN123',
        pareto: 'data:image/png;base64,PAR123',
      },
      generatedAt: '19/12/2026',
    });

    expect(htmlLight).toContain('print-color-adjust:exact');
    expect(htmlLight).toContain('-webkit-print-color-adjust:exact');
    expect(htmlLight).toContain('linear-gradient(90deg, #c026d3, #8b5cf6, #0ea5e9, #17275c)');
    expect(htmlLight).toContain('data:image/png;base64,FIN123');
    expect(htmlLight).toContain('data:image/png;base64,PAR123');
    expect(htmlLight).toContain('FILTRO G4');
    expect(htmlLight).toContain('FLPU');
    expect(htmlLight).not.toContain('<img src=x onerror=alert(1)>');
    expect(htmlLight).toContain('R$ 1.500,00');
    expect(htmlLight).not.toContain('<tfoot>');
    expect(htmlLight).toContain('<tr class="total-row">');
    expect(htmlLight).toContain('Total Geral (exceto canceladas)');
    expect(htmlLight).not.toContain('Carteira Ativa');

    const htmlDark = buildPvDashboardPrintHtml({ statusBreakdown: [], itemsTable: [] }, { isDark: true });
    expect(htmlDark).toContain('linear-gradient(90deg, #0f1117, #1c013c, #28005b)');
  });

  it('exports PV dashboard PDF via print window instead of html2canvas/jsPDF', () => {
    const written = [];
    let closed = false;
    const origOpen = window.open;
    window.open = () => ({
      document: {
        write: (s) => written.push(s),
        close: () => { closed = true; },
      },
      focus: () => {},
      print: () => {},
    });

    try {
      renderPvItemsTable([
        { tipo: 'LPU', numeroItem: '10', nome: 'ITEM TESTE', quantidade: 2, valorUnitario: 50, valorTotal: 100 },
      ]);
      exportPvDashboardPdf();
      expect(closed).toBe(true);
      expect(written.join('')).toContain('ITEM TESTE');
      expect(written.join('')).toContain('window.print()');
    } finally {
      window.open = origOpen;
    }

    const dashboardSource = readFileSync(resolve(__dirname, '../public/js/pv/dashboard.js'), 'utf-8');
    expect(dashboardSource).toContain("addEventListener('click', exportPvDashboardPdf)");
  });

  it('toggles single dynamic card row, heading, 6 SCM cards, aligned spark bars, and matching PDF output', () => {
    globalThis.Chart = class {
      constructor() {}
      destroy() {}
    };

    expect(dashboardViewHtml).toContain('id="pvCardsGroupTitle"');
    expect(dashboardViewHtml).toContain('id="pvCardsGroupSubtitle"');
    expect(dashboardViewHtml).toContain('id="pvFunnelCardsGrid"');
    expect(dashboardViewHtml).toContain('id="pvScmLinkedCardsGrid"');
    expect(dashboardViewHtml).toContain('Funil de PVs (por Data de Emissão)');
    expect(dashboardViewHtml).toContain('id="filterDateMode"');
    expect(dashboardViewHtml).toContain('value="pv"');
    expect(dashboardViewHtml).toContain('value="scm"');
    expect(dashboardViewHtml).toContain('SCM Concluído');
    expect(dashboardViewHtml).toContain('SCM Validado pelo Diretor');
    expect(dashboardViewHtml).toContain('SCM Conf. pela Coordenação');
    expect(dashboardViewHtml).toContain('SCM em Análise');
    expect(dashboardViewHtml).toContain('Total postado no SCM');

    [
      'pvCardScmLinkedAprovado',
      'pvCardScmLinkedValidado',
      'pvCardScmLinkedVerificado',
      'pvCardScmLinkedEnviado',
      'pvCardScmLinkedNegado',
      'pvCardScmLinkedTotal',
    ].forEach((id) => {
      expect(dashboardViewHtml).toContain(`id="${id}"`);
    });

    const cardIds = [
      'pvCardScmAprovado', 'pvCardAguardandoLiberacao', 'pvCardLiberadoExecucao', 'pvCardScmEnviado', 'pvCardNegados', 'pvCardTotalGeral',
      'pvCardScmLinkedAprovado', 'pvCardScmLinkedValidado', 'pvCardScmLinkedVerificado', 'pvCardScmLinkedEnviado', 'pvCardScmLinkedNegado', 'pvCardScmLinkedTotal',
    ];
    cardIds.forEach((id) => {
      const cardEl = document.getElementById(id);
      expect(cardEl).not.toBeNull();
      expect(cardEl.innerHTML).toContain('flex flex-col h-full');
      expect(cardEl.innerHTML).toContain('mt-auto');
    });

    expect(getPvFilters().date_mode).toBe('pv');
    const modeSelect = document.getElementById('filterDateMode');
    modeSelect.value = 'scm';
    expect(getPvFilters().date_mode).toBe('scm');

    const scmPayload = {
      dateMode: 'scm',
      scmLinkedTotalValue: 25200,
      scmLinkedBreakdown: [
        { key: 'scm_aprovado', label: 'SCM Concluído', value: 15000, scmCount: 4, pvCount: 3 },
        { key: 'scm_validado', label: 'SCM Validado pelo Diretor', value: 4200, scmCount: 3, pvCount: 2 },
        { key: 'scm_verificado', label: 'SCM Conf. pela Coordenação', value: 3500, scmCount: 2, pvCount: 2 },
        { key: 'scm_enviado', label: 'SCM em Análise', value: 2000, scmCount: 1, pvCount: 1 },
        { key: 'scm_negado', label: 'Negado', value: 500, scmCount: 1, pvCount: 1 },
        { key: 'total_scm', label: 'Total postado no SCM', value: 25200, scmCount: 11, pvCount: 7 },
      ],
    };

    renderPvScmLinkedCards(scmPayload);

    expect(document.getElementById('pvCardsGroupTitle').textContent.trim()).toBe('Status das PVs no SCM');
    expect(document.getElementById('pvFunnelCardsGrid').classList.contains('hidden')).toBe(true);
    expect(document.getElementById('pvScmLinkedCardsGrid').classList.contains('hidden')).toBe(false);
    expect(document.getElementById('pvScmLinkedAprovadoVal').textContent).toBe('15.000,00');
    expect(document.getElementById('pvScmLinkedAprovadoScmCount').textContent).toBe('4');
    expect(document.getElementById('pvScmLinkedAprovadoPvCount').textContent).toBe('3');
    expect(document.getElementById('pvScmLinkedValidadoVal').textContent).toBe('4.200,00');
    expect(document.getElementById('pvScmLinkedVerificadoVal').textContent).toBe('3.500,00');
    expect(document.getElementById('pvScmLinkedEnviadoVal').textContent).toBe('2.000,00');
    expect(document.getElementById('pvScmLinkedNegadoVal').textContent).toBe('500,00');
    expect(document.getElementById('pvScmLinkedTotalVal').textContent).toBe('25.200,00');
    expect(document.getElementById('pvCardScmLinkedValidado').classList.contains('hidden')).toBe(false);

    // Switching back to pv mode shows Funnel grid & heading and hides SCM grid
    modeSelect.value = 'pv';
    renderPvStatusCards({
      statusTotalValue: 5000,
      statusBreakdown: [{ key: 'scm_aprovado', label: 'Faturado', value: 5000, count: 5 }],
    });
    expect(document.getElementById('pvCardsGroupTitle').textContent.trim()).toBe('Funil de PVs (por Data de Emissão)');
    expect(document.getElementById('pvFunnelCardsGrid').classList.contains('hidden')).toBe(false);
    expect(document.getElementById('pvScmLinkedCardsGrid').classList.contains('hidden')).toBe(true);

    const printHtmlScm = buildPvDashboardPrintHtml({
      statusBreakdown: [{ key: 'scm_aprovado', label: 'Faturado', value: 5000, count: 5 }],
      scmLinkedBreakdown: scmPayload.scmLinkedBreakdown,
      itemsTable: [],
    }, {
      isDark: false,
      filters: { period_start: '2026-12-01', period_end: '2026-12-31', date_mode: 'scm' },
    });

    expect(printHtmlScm).toContain('Status das PVs no SCM');
    expect(printHtmlScm).not.toContain('Funil de PVs (por Data de Emissão)');
    expect(printHtmlScm).toContain('SCM Concluído');
    expect(printHtmlScm).toContain('SCM Validado pelo Diretor');
    expect(printHtmlScm).toContain('SCM Conf. pela Coordenação');
    expect(printHtmlScm).toContain('4 SCMs • 3 PVs');
    expect(printHtmlScm).toContain('display:flex;flex-direction:column');
    expect(printHtmlScm).toContain('margin-top:auto');
    expect(printHtmlScm).toContain('Base de Data: Data Efetiva SCM');

    const printHtmlPv = buildPvDashboardPrintHtml({
      statusBreakdown: [{ key: 'scm_aprovado', label: 'Faturado', value: 5000, count: 5 }],
      scmLinkedBreakdown: scmPayload.scmLinkedBreakdown,
      itemsTable: [],
    }, {
      isDark: false,
      filters: { period_start: '2026-12-01', period_end: '2026-12-31', date_mode: 'pv' },
    });

    expect(printHtmlPv).toContain('Funil de PVs (por Data de Emissão)');
    expect(printHtmlPv).not.toContain('Status das PVs no SCM');
    expect(printHtmlPv).not.toContain('SCM Validado pelo Diretor');
    expect(printHtmlPv).toContain('@page{size:A4 portrait;margin:14mm 10mm}');
    expect(printHtmlPv).toContain('box-decoration-break:clone');
    expect(printHtmlPv).toContain('.content{padding:14px 16px 18px');
    expect(printHtmlPv).toContain('.sheet{background:linear-gradient(90deg, #c026d3, #8b5cf6, #0ea5e9, #17275c);border-radius:12px;-webkit-box-decoration-break:clone;box-decoration-break:clone}');
    expect(printHtmlPv).toContain('html,body{background:#f8fafc');
    expect(printHtmlPv).toContain('.header{background:#0f172a;color:#ffffff;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;margin-bottom:2px;border-radius:12px 12px 0 0}');
    expect(printHtmlPv).toContain('html,body{margin:0;background:#ffffff!important}');
  });

  it('opens card detail modal on card click, fetches card-details, filters safely, and closes', async () => {
    expect(dashboardViewHtml).toContain('id="pvCardDetailModal"');
    expect(dashboardViewHtml).toContain('id="pvCardDetailTableBody"');
    expect(dashboardViewHtml).toContain('Nº PV');
    expect(dashboardViewHtml).toContain('Site');
    expect(dashboardViewHtml).toContain('Nº SCM');
    expect(dashboardViewHtml).toContain('Valor Total');

    [
      'pvCardScmAprovado', 'pvCardAguardandoLiberacao', 'pvCardLiberadoExecucao', 'pvCardScmEnviado', 'pvCardNegados', 'pvCardTotalGeral',
      'pvCardScmLinkedAprovado', 'pvCardScmLinkedValidado', 'pvCardScmLinkedVerificado', 'pvCardScmLinkedEnviado', 'pvCardScmLinkedNegado', 'pvCardScmLinkedTotal',
    ].forEach((id) => {
      const card = document.getElementById(id);
      expect(card).not.toBeNull();
      expect(card.dataset.cardKey).toBeTruthy();
      expect(card.className).toContain('cursor-pointer');
    });

    const origFetch = globalThis.fetch;
    let fetchedUrl = '';
    globalThis.fetch = async (url) => {
      fetchedUrl = url;
      return {
        ok: true,
        json: async () => ({
          success: true,
          items: [
            { pv_id: 47, numero_pv: '250102', local: 'RJOFRG', scm: '518421', valor_total: 17455.20 },
            { pv_id: 49, numero_pv: '<img src=x onerror=alert(1)>260055', local: 'RJDQC91', scm: '', valor_total: 6721.43 },
          ],
        }),
      };
    };

    try {
      document.getElementById('filterPeriodStart').value = '2026-01-01';
      document.getElementById('filterPeriodEnd').value = '2026-12-31';
      document.getElementById('filterDateMode').value = 'scm';

      await openPvCardDetailModal('scm_aprovado', 'SCM Concluído');

      expect(fetchedUrl).toContain('route=pv-dashboard');
      expect(fetchedUrl).toContain('action=card-details');
      expect(fetchedUrl).toContain('card_key=scm_aprovado');
      expect(fetchedUrl).toContain('date_mode=scm');

      const modal = document.getElementById('pvCardDetailModal');
      expect(modal.classList.contains('hidden')).toBe(false);
      expect(document.getElementById('pvCardDetailTitle').textContent).toContain('SCM Concluído');

      const tbody = document.getElementById('pvCardDetailTableBody');
      const rows = tbody.querySelectorAll('tr');
      expect(rows).toHaveLength(2);
      expect(rows[0].querySelectorAll('td')[0].textContent.trim()).toBe('250102');
      expect(rows[0].querySelectorAll('td')[1].textContent.trim()).toBe('RJOFRG');
      expect(rows[0].querySelectorAll('td')[2].textContent.trim()).toBe('518421');
      expect(rows[0].querySelectorAll('td')[3].textContent.trim()).toBe('R$ 17.455,20');

      expect(rows[1].innerHTML).not.toContain('<img src=x');
      expect(rows[1].querySelectorAll('td')[2].textContent.trim()).toBe('—');
      expect(document.getElementById('pvCardDetailTableFoot').textContent).toContain('R$ 24.176,63');

      const search = document.getElementById('pvCardDetailSearch');
      search.value = 'RJOFRG';
      search.dispatchEvent(new Event('input'));
      expect(tbody.querySelectorAll('tr')).toHaveLength(1);
      expect(document.getElementById('pvCardDetailTableFoot').textContent).toContain('R$ 17.455,20');

      document.getElementById('closePvCardDetailModalBtn').click();
      expect(modal.classList.contains('hidden')).toBe(true);
    } finally {
      globalThis.fetch = origFetch;
    }
  });
});
