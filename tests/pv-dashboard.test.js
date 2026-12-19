import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { renderPvFinancialChart, destroyPvCharts } from '../public/js/pv/dashboard.js';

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
  });
});
