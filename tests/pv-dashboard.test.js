import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import { readFileSync } from 'fs';
import { resolve } from 'path';
import {
  renderPvFinancialChart,
  renderPvStatusCards,
  renderPvHorizontalChart,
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
    plugin.afterDraw({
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

  it('renders separate Cancelados and Negados status cards with individual values and counts', () => {
    globalThis.Chart = class {
      constructor() {}
      destroy() {}
    };

    expect(dashboardViewHtml).toContain('id="pvCardCancelados"');
    expect(dashboardViewHtml).toContain('id="pvCardNegados"');
    expect(dashboardViewHtml).not.toContain('id="pvCardCanceladosNegados"');

    renderPvStatusCards({
      statusTotalValue: 10000,
      statusBreakdown: [
        { key: 'cancelados', label: 'Cancelados', value: 1500, count: 2, type: 'value' },
        { key: 'negados', label: 'Negados', value: 900, count: 3, type: 'value' },
      ],
    });

    expect(document.getElementById('pvCanceladosVal').textContent).toBe('1.500,00');
    expect(document.getElementById('pvCanceladosCount').textContent).toBe('2');
    expect(document.getElementById('pvNegadosVal').textContent).toBe('900,00');
    expect(document.getElementById('pvNegadosCount').textContent).toBe('3');
    expect(document.getElementById('pvCardCancelados').classList.contains('hidden')).toBe(false);
    expect(document.getElementById('pvCardNegados').classList.contains('hidden')).toBe(false);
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
});
