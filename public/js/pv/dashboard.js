import { isDarkMode, escapeHtml } from '/public/js/core/utils.js';
import { generateReport } from '/public/js/utils/report.js?v=3';

export function pvBarGradient(ctx, chartArea) {
  if (!chartArea) return '#0ea5e9';
  const gradient = ctx.createLinearGradient(0, chartArea.bottom, 0, chartArea.top);
  gradient.addColorStop(0, '#17275c');
  gradient.addColorStop(0.33, '#0ea5e9');
  gradient.addColorStop(0.66, '#8b5cf6');
  gradient.addColorStop(1, '#c026d3');
  return gradient;
}

export function pvHbarGradient(ctx, chartArea) {
  if (!chartArea) return '#0ea5e9';
  const gradient = ctx.createLinearGradient(chartArea.left, 0, chartArea.right, 0);
  gradient.addColorStop(0, '#c026d3');
  gradient.addColorStop(0.33, '#8b5cf6');
  gradient.addColorStop(0.66, '#0ea5e9');
  gradient.addColorStop(1, '#17275c');
  return gradient;
}

export function pvChartColors() {
  const dark = isDarkMode();
  return {
    grid: dark ? 'rgba(255,255,255,0.08)' : 'rgba(15,23,42,0.08)',
    tick: dark ? '#cbd5e1' : '#334155',
    title: dark ? '#e2e8f0' : '#1e293b',
    label: dark ? '#f1f5f9' : '#0f172a',
  };
}

export function updatePvChartsTheme() {
  const colors = pvChartColors();
  const tooltipStyle = pvTooltipStyle();

  pvCharts.forEach((chart) => {
    const opts = chart?.options;
    if (!opts) return;

    if (opts.scales) {
      Object.values(opts.scales).forEach((scale) => {
        if (!scale) return;
        if (scale.ticks) scale.ticks.color = colors.tick;
        if (scale.title) scale.title.color = colors.title;
        if (scale.grid && scale.grid.drawOnChartArea !== false) {
          scale.grid.color = colors.grid;
        }
      });
    }

    if (opts.plugins?.legend?.labels) {
      opts.plugins.legend.labels.color = colors.label;
    }
    if (opts.plugins?.tooltip && typeof opts.plugins.tooltip === 'object') {
      Object.assign(opts.plugins.tooltip, tooltipStyle);
    }

    if (typeof chart.update === 'function') {
      chart.update('none');
    }
  });
}

if (typeof window !== 'undefined' && !window.__pvDashboardThemeListener) {
  window.__pvDashboardThemeListener = true;
  window.addEventListener('themechange', updatePvChartsTheme);
}

export function pvTooltipStyle() {
  const dark = isDarkMode();
  return {
    backgroundColor: dark ? '#0f172a' : '#1e293b',
    titleColor: '#f8fafc',
    bodyColor: '#e2e8f0',
    borderColor: dark ? '#334155' : '#475569',
    borderWidth: 1,
    padding: 10,
    cornerRadius: 8,
  };
}

let pvCharts = [];
let pvMiniCharts = [];

export function destroyPvCharts() {
  pvCharts.forEach((c) => c.destroy());
  pvCharts = [];
  pvMiniCharts.forEach((c) => c.destroy());
  pvMiniCharts = [];
}

export function pvFormatCurrency(value) {
  const num = Number(value) || 0;
  const fixed = num.toFixed(2);
  const parts = fixed.split('.');
  parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return parts[0] + ',' + parts[1];
}

export function pvFormatQuantity(value) {
  const num = parseFloat(value || 0);
  if (!Number.isFinite(num)) return '0';
  return Number.isInteger(num)
    ? String(num)
    : num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function pvToTitleCase(str) {
  if (!str) return '';
  const abbreviations = ['TR', 'BTU', 'HP', 'R-134A', 'R-22', 'R-410A', 'R-32', 'AC', 'DC', 'HZ', 'KW', 'KVA', 'KV', 'V', 'A'];
  return str.replace(/\w+/g, (word) => {
    const upper = word.toUpperCase();
    if (abbreviations.includes(upper)) return upper;
    return upper.charAt(0) + upper.slice(1).toLowerCase();
  });
}

export function getPvFilters() {
  return {
    period_start: document.getElementById('filterPeriodStart')?.value || '',
    period_end: document.getElementById('filterPeriodEnd')?.value || '',
    location: document.getElementById('filterLocation')?.value || '',
    status_group: document.getElementById('filterStatusGroup')?.value || 'all',
  };
}

export async function initPvDashboard() {
  destroyPvCharts();

  document.querySelector('[data-action="generate-report"]')
    ?.addEventListener('click', generateReport);

  try {
    const filters = getPvFilters();
    const params = new URLSearchParams();
    if (filters.period_start) params.set('period_start', filters.period_start);
    if (filters.period_end) params.set('period_end', filters.period_end);
    if (filters.location) params.set('location', filters.location);
    if (filters.status_group && filters.status_group !== 'all') params.set('status_group', filters.status_group);

    const response = await fetch('/app/api/index.php?route=pv-dashboard&' + params.toString());
    const json = await response.json();

    if (!json.success) return;

    renderPvStatusCards(json);
    renderPvFinancialChart(json.financialByMonth);
    renderPvParetoChart(json.topLocations);
    renderPvHorizontalChart(
      'pvMaterialsChart',
      json.topMaterials,
      (d) => (d.descricao_lpu && String(d.descricao_lpu).trim()) || d.descricao,
      (d) => parseFloat(d.quantidade),
      'Quantidade',
      (d) => d.quantidade,
      {
        valueType: 'quantity',
        barLabelType: 'quantity',
        getSecondaryTooltip: (d) => 'Valor Total: R$ ' + pvFormatCurrency(d.valorTotal),
      }
    );
    renderPvHorizontalChart(
      'pvServicesChart',
      json.topServices,
      (d) => (d.descricao_lpu && String(d.descricao_lpu).trim()) || d.descricao,
      (d) => parseFloat(d.valorTotal),
      'Valor Total (R$)',
      (d) => d.quantidade,
      {
        valueType: 'currency',
        barLabelType: 'value',
        getSecondaryTooltip: (d) => 'Quantidade: ' + pvFormatQuantity(d.quantidade),
      }
    );
    renderPvHorizontalChart('pvEquipmentChart', json.topEquipment, (d) => d.equipamento + ' - ' + d.local, (d) => parseFloat(d.totalValue), 'Valor Total (R$)');
    renderPvItemsTable(json.itemsTable || []);

    const locationList = document.getElementById('locationList');
    if (json.locations && locationList.options.length === 0) {
      json.locations.forEach((loc) => {
        const opt = document.createElement('option');
        opt.value = loc;
        locationList.appendChild(opt);
      });
    }

    setupFilterListeners();
  } catch (err) {
    console.error(err);
  }
}

export function setupFilterListeners() {
  ['filterPeriodStart', 'filterPeriodEnd', 'filterLocation'].forEach((id) => {
    const el = document.getElementById(id);
    if (el && !el.dataset.listenerAttached) {
      el.addEventListener('change', initPvDashboard);
      el.dataset.listenerAttached = '1';
    }
  });
}

export function renderPvStatusCards(data) {
  const breakdown = data.statusBreakdown || [];
  const totalValue = data.statusTotalValue || 1;

  const cardConfig = {
    cancelados: { el: 'pvCardCancelados', valueEl: 'pvCanceladosVal', sparkEl: 'pvSparkCancelados', color: '#6b7280', type: 'value' },
    negados: { el: 'pvCardNegados', valueEl: 'pvNegadosVal', sparkEl: 'pvSparkNegados', color: '#dc2626', type: 'value' },
    scm_aprovado: { el: 'pvCardScmAprovado', valueEl: 'pvScmAprovado', sparkEl: 'pvSparkScmAprovado', color: '#06b6d4', type: 'value' },
    sem_aprovacao: { el: 'pvCardSemAprovacao', valueEl: 'pvSemAprovacao', sparkEl: 'pvSparkSemAprovacao', color: '#d97706', type: 'value' },
    aprovado_exec_aquisicao: { el: 'pvCardAprovadoExec', valueEl: 'pvAprovadoExecVal', sparkEl: 'pvSparkAprovadoExec', color: '#16a34a', type: 'value' },
    total_geral: { el: 'pvCardTotalGeral', valueEl: 'pvTotalGeral', sparkEl: 'pvSparkTotalGeral', color: '#6366f1', type: 'value' },
  };

  breakdown.forEach((b) => {
    const cfg = cardConfig[b.key];
    if (!cfg) return;

    const card = document.getElementById(cfg.el);
    if (!card) return;

    if (b.type === 'count') {
      document.getElementById(cfg.valueEl).textContent = b.count;
    } else {
      document.getElementById(cfg.valueEl).textContent = pvFormatCurrency(b.value);
    }

    card.classList.remove('hidden');

    renderMiniBar(cfg.sparkEl, b.type === 'count' ? b.count : b.value, totalValue, cfg.color);

    if (b.key === 'cancelados') {
      const el = document.getElementById('pvCanceladosCount');
      if (el) el.textContent = b.count;
    }
    if (b.key === 'negados') {
      const el = document.getElementById('pvNegadosCount');
      if (el) el.textContent = b.count;
    }

    if (b.key === 'scm_aprovado') {
      const el = document.getElementById('pvScmAprovadoCount');
      if (el) el.textContent = b.count;
    }
    if (b.key === 'sem_aprovacao') {
      const el = document.getElementById('pvSemAprovacaoCount');
      if (el) el.textContent = b.count;
    }
    if (b.key === 'aprovado_exec_aquisicao') {
      const el = document.getElementById('pvAprovadoExecCount');
      if (el) el.textContent = b.count;
    }
    if (b.key === 'total_geral') {
      const el = document.getElementById('pvTotalGeralCount');
      if (el) el.textContent = b.count;
    }
  });
}

export function renderMiniBar(canvasId, currentValue, totalValue, color) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;

  const remainder = Math.max(totalValue - currentValue, 0);

  const chart = new Chart(canvas, {
    type: 'bar',
    data: {
      labels: [''],
      datasets: [{
        data: [currentValue, remainder],
        backgroundColor: [color, '#e2e8f0'],
        borderColor: [color, '#94a3b8'],
        borderWidth: 1,
        borderRadius: 2,
        barPercentage: 0.6,
        categoryPercentage: 0.8,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      indexAxis: 'y',
      plugins: { legend: false, tooltip: false },
      scales: {
        x: { display: false, stacked: true, max: totalValue },
        y: { display: false, stacked: true },
      },
    },
  });

  pvMiniCharts.push(chart);
}

export function createEmitidoGradient(ctx, bottomY, topY) {
  const g = ctx.createLinearGradient(0, bottomY, 0, topY);
  g.addColorStop(0, '#17275c');
  g.addColorStop(1, '#0ea5e9');
  return g;
}

export function createCobradoGradient(ctx, bottomY, topY) {
  const g = ctx.createLinearGradient(0, bottomY, 0, topY);
  g.addColorStop(0, '#8b5cf6');
  g.addColorStop(0.35, '#c026d3');
  g.addColorStop(1, '#d946ef');
  return g;
}

export function renderPvFinancialChart(data) {
  const ctx = document.getElementById('pvFinancialChart');
  if (!ctx || !data || data.length === 0) return;

  const labels = data.map((d) => d.mes);
  const emitido = data.map((d) => parseFloat(d.emitido ?? d.faturado ?? 0));
  const cobrado = data.map((d) => parseFloat(d.cobrado ?? d.previsao ?? 0));

  const legendGradientPlugin = {
    id: 'pvFinancialLegendGradient',
    afterDraw(chart) {
      const legend = chart?.legend;
      const hitBoxes = legend?.legendHitBoxes;
      if (!legend || !hitBoxes || hitBoxes.length < 2) return;

      const boxWidth = legend.options?.labels?.boxWidth ?? 20;
      const boxHeight = legend.options?.labels?.boxHeight ?? 12;
      const c = chart.ctx;

      [createEmitidoGradient, createCobradoGradient].forEach((buildGradient, idx) => {
        const hb = hitBoxes[idx];
        if (!hb) return;
        const boxX = hb.left;
        const boxY = hb.top + (hb.height - boxHeight) / 2;
        c.save();
        c.fillStyle = buildGradient(c, boxY + boxHeight, boxY);
        c.fillRect(boxX, boxY, boxWidth, boxHeight);
        c.restore();
      });
    },
  };

  const chart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          label: 'Emitido (Data PV)',
          data: emitido,
          backgroundColor: function(context) {
            const c = context.chart;
            if (!c.chartArea) return '#0ea5e9';
            return createEmitidoGradient(c.ctx, c.chartArea.bottom, c.chartArea.top);
          },
          borderRadius: 4,
        },
        {
          label: 'Cobrado (Ciclo)',
          data: cobrado,
          backgroundColor: function(context) {
            const c = context.chart;
            if (!c.chartArea) return '#c026d3';
            return createCobradoGradient(c.ctx, c.chartArea.bottom, c.chartArea.top);
          },
          borderRadius: 4,
        },
      ],
    },
    plugins: [legendGradientPlugin],
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'top',
          labels: {
            usePointStyle: false,
            boxWidth: 20,
            boxHeight: 12,
            color: pvChartColors().label,
            generateLabels: (chart) => {
              const c = pvChartColors();
              return [
                { text: 'Emitido (Data PV)', fillStyle: '#163369', strokeStyle: '#163369', lineWidth: 0, datasetIndex: 0, fontColor: c.label },
                { text: 'Cobrado (Ciclo)', fillStyle: '#c026d3', strokeStyle: '#c026d3', lineWidth: 0, datasetIndex: 1, fontColor: c.label },
              ];
            },
          },
        },
        tooltip: {
          ...pvTooltipStyle(),
          callbacks: {
            label: (ctx) => ctx.dataset.label + ': R$ ' + pvFormatCurrency(ctx.parsed.y),
          },
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          title: { display: true, text: 'Valor (R$)', color: pvChartColors().title },
          grid: { color: pvChartColors().grid },
          ticks: {
            callback: (v) => 'R$ ' + pvFormatCurrency(v),
            color: pvChartColors().tick,
          },
        },
        x: {
          grid: { display: false },
          ticks: { maxRotation: 45, color: pvChartColors().tick },
        },
      },
    },
  });

  pvCharts.push(chart);
}

export function renderPvParetoChart(data) {
  const ctx = document.getElementById('pvParetoChart');
  if (!ctx || !data || data.length === 0) return;

  const labels = data.map((d) => d.local);
  const values = data.map((d) => parseFloat(d.totalValue));
  const total = values.reduce((a, b) => a + b, 0);

  if (total === 0) return;

  let acc = 0;
  const cumulative = values.map((v) => {
    acc += v;
    return Math.round((acc / total) * 1000) / 10;
  });

  const chart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [
        {
          label: 'Valor',
          data: values,
          backgroundColor: function(context) {
            const chart = context.chart;
            const { ctx, chartArea } = chart;
            return pvBarGradient(ctx, chartArea);
          },
          borderWidth: 1,
          order: 2,
        },
        {
          label: '% Acumulado',
          data: cumulative,
          type: 'line',
          borderColor: 'rgb(239, 68, 68)',
          backgroundColor: 'rgba(239, 68, 68, 0.1)',
          borderWidth: 2,
          clip: false,
          pointBackgroundColor: 'rgb(239, 68, 68)',
          pointRadius: 3,
          fill: false,
          tension: 0,
          yAxisID: 'y1',
          order: 1,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          ...pvTooltipStyle(),
          callbacks: {
            label: (ctx) => {
              if (ctx.datasetIndex === 0) return 'Valor: R$ ' + pvFormatCurrency(ctx.parsed.y);
              return '% Acumulado: ' + ctx.parsed.y + '%';
            },
          },
        },
      },
      scales: {
        y: {
          beginAtZero: true,
          title: { display: true, text: 'Valor (R$)', color: pvChartColors().title },
          grid: { color: pvChartColors().grid },
          ticks: {
            callback: (v) => 'R$ ' + pvFormatCurrency(v),
            color: pvChartColors().tick,
          },
        },
        y1: {
          beginAtZero: true,
          max: 100,
          position: 'right',
          title: { display: true, text: '% Acumulado', color: pvChartColors().title },
          grid: { drawOnChartArea: false },
          ticks: {
            callback: (v) => v + '%',
            color: pvChartColors().tick,
          },
        },
        x: {
          grid: { display: false },
          ticks: { maxRotation: 45, color: pvChartColors().tick },
        },
      },
      layout: {
        padding: { right: 10 },
      },
    },
  });

  pvCharts.push(chart);
}

export function pvTruncate(str, max) {
  if (!str) return '';
  return str.length > max ? str.substring(0, max) + '...' : str;
}

export function renderPvHorizontalChart(ctxId, data, getLabel, getValue, xTitle, getQuantity, chartOptions = {}) {
  const ctx = document.getElementById(ctxId);
  if (!ctx || !data || data.length === 0) return;

  const valueType = chartOptions.valueType || 'currency';
  const barLabelType = chartOptions.barLabelType || (getQuantity ? 'quantity' : 'none');
  const getSecondaryTooltip = chartOptions.getSecondaryTooltip || null;

  const fullLabels = data.map((d) => String(getLabel(d) || ''));
  const labels = fullLabels.map((label) => pvToTitleCase(pvTruncate(label, 25)));
  const values = data.map(getValue);
  const quantities = getQuantity ? data.map(getQuantity) : null;
  const hasLabels = barLabelType === 'value'
    ? values.some((v) => v > 0)
    : (barLabelType === 'quantity' && Boolean(quantities && quantities.some((q) => q > 0)));
  const formatPrimary = (v) => valueType === 'quantity'
    ? pvFormatQuantity(v)
    : 'R$ ' + pvFormatCurrency(v);

  const chart = new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: xTitle,
        data: values,
        backgroundColor: function(context) {
          const chart = context.chart;
          const { ctx, chartArea } = chart;
          return pvHbarGradient(ctx, chartArea);
        },
        borderWidth: 1,
      }],
    },
    options: {
      indexAxis: 'y',
      responsive: true,
      maintainAspectRatio: false,
      layout: {
        padding: {
          right: barLabelType === 'value' ? 95 : (hasLabels ? 45 : 0),
        },
      },
      plugins: {
        legend: { display: false },
        tooltip: {
          ...pvTooltipStyle(),
          callbacks: {
            title: (items) => {
              const idx = items?.[0]?.dataIndex;
              return idx !== undefined ? (fullLabels[idx] || '') : '';
            },
            label: (ctx) => valueType === 'quantity'
              ? 'Quantidade: ' + pvFormatQuantity(ctx.parsed.x)
              : 'R$ ' + pvFormatCurrency(ctx.parsed.x),
            ...(getSecondaryTooltip ? {
              afterLabel: (ctx) => {
                const row = data[ctx.dataIndex];
                return row ? getSecondaryTooltip(row) : '';
              },
            } : {}),
          },
        },
      },
      scales: {
        x: {
          beginAtZero: true,
          title: { display: true, text: xTitle, color: pvChartColors().title },
          grid: { color: pvChartColors().grid },
          ticks: {
            callback: (v) => formatPrimary(v),
            color: pvChartColors().tick,
          },
        },
        y: {
          grid: { display: false },
          ticks: { color: pvChartColors().tick },
        },
      },
    },
    plugins: hasLabels ? [{
      id: 'barLabels',
      afterDraw(chart) {
        const meta = chart.getDatasetMeta(0);
        const ctx = chart.ctx;
        ctx.save();
        ctx.font = 'bold 11px sans-serif';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        meta.data.forEach((bar, i) => {
          const text = barLabelType === 'value'
            ? (values[i] > 0 ? 'R$ ' + pvFormatCurrency(values[i]) : '')
            : (quantities && quantities[i] > 0 ? pvFormatQuantity(quantities[i]) : '');
          if (!text) return;
          ctx.fillStyle = pvChartColors().label;
          const x = bar.x + 12;
          const y = bar.y;
          ctx.fillText(text, x, y);
        });
        ctx.restore();
      },
    }] : [],
  });

  pvCharts.push(chart);
}

let pvItemsTableData = [];

export function renderPvItemsTable(items) {
  pvItemsTableData = Array.isArray(items) ? items : [];
  attachPvItemsTableListeners();
  applyPvItemsTableFilters();
}

function attachPvItemsTableListeners() {
  const typeSelect = document.getElementById('pvItemsTypeFilter');
  const searchInput = document.getElementById('pvItemsSearch');

  if (typeSelect && !typeSelect.dataset.listenerAttached) {
    typeSelect.dataset.listenerAttached = 'true';
    typeSelect.addEventListener('change', applyPvItemsTableFilters);
  }
  if (searchInput && !searchInput.dataset.listenerAttached) {
    searchInput.dataset.listenerAttached = 'true';
    searchInput.addEventListener('input', applyPvItemsTableFilters);
  }
}

function applyPvItemsTableFilters() {
  const tbody = document.getElementById('pvItemsTableBody');
  const tfoot = document.getElementById('pvItemsTableFoot');
  const countEl = document.getElementById('pvItemsTableCount');
  if (!tbody) return;

  const typeVal = (document.getElementById('pvItemsTypeFilter')?.value || 'ALL').toUpperCase();
  const query = (document.getElementById('pvItemsSearch')?.value || '').trim().toLowerCase();

  const filtered = pvItemsTableData.filter((row) => {
    const tipo = String(row.tipo || 'LPU').toUpperCase();
    if (typeVal !== 'ALL' && tipo !== typeVal) return false;
    if (!query) return true;
    const nome = String(row.nome || '').toLowerCase();
    const num = String(row.numeroItem || '').toLowerCase();
    return nome.includes(query) || num.includes(query);
  });

  if (countEl) {
    countEl.textContent = filtered.length === 1 ? '1 item encontrado' : `${filtered.length} itens encontrados`;
  }

  if (filtered.length === 0) {
    tbody.innerHTML = '<tr><td colspan="6" class="px-3 py-6 text-center text-slate-400">Nenhum item encontrado</td></tr>';
    if (tfoot) tfoot.innerHTML = '';
    return;
  }

  let sumQty = 0;
  let sumTotal = 0;

  tbody.innerHTML = filtered.map((row) => {
    const tipo = String(row.tipo || 'LPU').toUpperCase() === 'FLPU' ? 'FLPU' : 'LPU';
    const numeroItem = tipo === 'FLPU' ? '' : String(row.numeroItem || '');
    const qty = parseFloat(row.quantidade || 0) || 0;
    const unit = parseFloat(row.valorUnitario || 0) || 0;
    const total = parseFloat(row.valorTotal || 0) || 0;
    sumQty += qty;
    sumTotal += total;

    const badgeClass = tipo === 'FLPU'
      ? 'pv-badge-flpu bg-fuchsia-100 text-fuchsia-800 border-fuchsia-200'
      : 'pv-badge-lpu bg-sky-100 text-sky-800 border-sky-200';

    return `
      <tr class="even:bg-slate-50 hover:bg-sky-50/60 transition-colors">
        <td class="px-3 py-2.5 whitespace-nowrap">
          <span class="inline-block px-2 py-0.5 text-xs font-semibold rounded-full border ${badgeClass}">${escapeHtml(tipo)}</span>
        </td>
        <td class="px-3 py-2.5 whitespace-nowrap font-medium text-slate-800">${escapeHtml(numeroItem)}</td>
        <td class="px-3 py-2.5 text-slate-900">${escapeHtml(String(row.nome || ''))}</td>
        <td class="px-3 py-2.5 whitespace-nowrap text-right text-slate-800">${pvFormatQuantity(qty)}</td>
        <td class="px-3 py-2.5 whitespace-nowrap text-right text-slate-800">R$ ${pvFormatCurrency(unit)}</td>
        <td class="px-3 py-2.5 whitespace-nowrap text-right font-semibold text-slate-900">R$ ${pvFormatCurrency(total)}</td>
      </tr>
    `;
  }).join('');

  if (tfoot) {
    tfoot.innerHTML = `
      <tr>
        <td colspan="3" class="px-3 py-2.5 text-left text-slate-800">Total Geral (${filtered.length} itens)</td>
        <td class="px-3 py-2.5 text-right text-slate-800">${pvFormatQuantity(sumQty)}</td>
        <td class="px-3 py-2.5 text-right text-slate-700">—</td>
        <td class="px-3 py-2.5 text-right text-slate-900">R$ ${pvFormatCurrency(sumTotal)}</td>
      </tr>
    `;
  }
}

