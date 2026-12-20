import { isDarkMode, escapeHtml } from '/public/js/core/utils.js';
import { showToast, showModal, hideModal } from '/public/js/core/dom.js';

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
  return {
    backgroundColor: '#0f172a',
    titleColor: '#f8fafc',
    bodyColor: '#e2e8f0',
    borderColor: '#334155',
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
    date_mode: document.getElementById('filterDateMode')?.value === 'scm' ? 'scm' : 'pv',
  };
}

export async function initPvDashboard() {
  destroyPvCharts();

  const reportBtn = document.querySelector('[data-action="generate-report"]');
  if (reportBtn && !reportBtn.dataset.listenerAttached) {
    reportBtn.dataset.listenerAttached = 'true';
    reportBtn.addEventListener('click', exportPvDashboardPdf);
  }

  try {
    const filters = getPvFilters();
    const params = new URLSearchParams();
    if (filters.period_start) params.set('period_start', filters.period_start);
    if (filters.period_end) params.set('period_end', filters.period_end);
    if (filters.location) params.set('location', filters.location);
    if (filters.status_group && filters.status_group !== 'all') params.set('status_group', filters.status_group);
    if (filters.date_mode && filters.date_mode !== 'pv') params.set('date_mode', filters.date_mode);

    const response = await fetch('/app/api/index.php?route=pv-dashboard&' + params.toString());
    const json = await response.json();

    if (!json.success) return;

    lastPvDashboardData = json;
    renderPvStatusCards(json);
    renderPvScmLinkedCards(json);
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
    setupCardDetailListeners();
  } catch (err) {
    console.error(err);
  }
}

let lastCardDetailItems = [];

export function closePvCardDetailModal() {
  hideModal('pvCardDetailModal');
}

function renderPvCardDetailRows() {
  const tbody = document.getElementById('pvCardDetailTableBody');
  const tfoot = document.getElementById('pvCardDetailTableFoot');
  const countEl = document.getElementById('pvCardDetailCount');
  const search = (document.getElementById('pvCardDetailSearch')?.value || '').trim().toLowerCase();
  if (!tbody) return;

  const filtered = lastCardDetailItems.filter((row) => {
    if (!search) return true;
    const pvNum = String(row.numero_pv || '').toLowerCase();
    const local = String(row.local || '').toLowerCase();
    const scm = String(row.scm || '').toLowerCase();
    return pvNum.includes(search) || local.includes(search) || scm.includes(search);
  });

  if (countEl) {
    countEl.textContent = filtered.length === 1 ? '1 PV encontrada' : `${filtered.length} PVs encontradas`;
  }

  if (filtered.length === 0) {
    tbody.innerHTML = '<tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Nenhuma PV encontrada</td></tr>';
    if (tfoot) tfoot.innerHTML = '';
    return;
  }

  let sumTotal = 0;
  tbody.innerHTML = filtered.map((row) => {
    const pvNum = String(row.numero_pv || '').trim() || '—';
    const local = String(row.local || '').trim() || '—';
    const scm = String(row.scm || '').trim() || '—';
    const total = parseFloat(row.valor_total || 0) || 0;
    sumTotal += total;

    return `
      <tr class="even:bg-slate-50 hover:bg-sky-50/60 transition-colors">
        <td class="px-3 py-2.5 whitespace-nowrap font-semibold text-slate-900">${escapeHtml(pvNum)}</td>
        <td class="px-3 py-2.5 text-slate-800">${escapeHtml(local)}</td>
        <td class="px-3 py-2.5 text-slate-700">${escapeHtml(scm)}</td>
        <td class="px-3 py-2.5 whitespace-nowrap text-right font-semibold text-slate-900">R$ ${pvFormatCurrency(total)}</td>
      </tr>
    `;
  }).join('');

  if (tfoot) {
    tfoot.innerHTML = `
      <tr>
        <td colspan="3" class="px-3 py-2.5 text-left text-slate-800">Total Geral (${filtered.length} PVs)</td>
        <td class="px-3 py-2.5 text-right text-slate-900">R$ ${pvFormatCurrency(sumTotal)}</td>
      </tr>
    `;
  }
}

export function setupCardDetailListeners() {
  ['pvFunnelCardsGrid', 'pvScmLinkedCardsGrid'].forEach((gridId) => {
    const grid = document.getElementById(gridId);
    if (grid && !grid.dataset.cardClickAttached) {
      grid.dataset.cardClickAttached = '1';
      grid.addEventListener('click', (e) => {
        const card = e.target.closest('[data-card-key]');
        if (!card) return;
        const cardKey = card.dataset.cardKey;
        const label = card.querySelector('p')?.textContent?.trim() || cardKey;
        const mode = gridId === 'pvScmLinkedCardsGrid' ? 'scm' : 'pv';
        openPvCardDetailModal(cardKey, label, mode);
      });
    }
  });

  const closeBtn = document.getElementById('closePvCardDetailModalBtn');
  if (closeBtn && !closeBtn.dataset.listenerAttached) {
    closeBtn.dataset.listenerAttached = '1';
    closeBtn.addEventListener('click', closePvCardDetailModal);
  }

  const modal = document.getElementById('pvCardDetailModal');
  if (modal && !modal.dataset.backdropAttached) {
    modal.dataset.backdropAttached = '1';
    modal.addEventListener('click', (e) => {
      if (e.target === modal) {
        closePvCardDetailModal();
      }
    });
  }

  const searchInput = document.getElementById('pvCardDetailSearch');
  if (searchInput && !searchInput.dataset.listenerAttached) {
    searchInput.dataset.listenerAttached = '1';
    searchInput.addEventListener('input', renderPvCardDetailRows);
  }

  if (typeof document !== 'undefined' && !document.body.dataset.pvCardDetailEscAttached) {
    document.body.dataset.pvCardDetailEscAttached = '1';
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closePvCardDetailModal();
      }
    });
  }
}

export async function openPvCardDetailModal(cardKey, cardLabel = '', explicitDateMode = null) {
  setupCardDetailListeners();

  const filters = getPvFilters();
  const mode = explicitDateMode === 'scm' || explicitDateMode === 'pv' ? explicitDateMode : filters.date_mode;
  const titleEl = document.getElementById('pvCardDetailTitle');
  const subtitleEl = document.getElementById('pvCardDetailSubtitle');
  const tbody = document.getElementById('pvCardDetailTableBody');
  const tfoot = document.getElementById('pvCardDetailTableFoot');
  const countEl = document.getElementById('pvCardDetailCount');
  const searchInput = document.getElementById('pvCardDetailSearch');

  if (searchInput) searchInput.value = '';
  if (titleEl) titleEl.textContent = cardLabel ? `Detalhamento — ${cardLabel}` : 'Detalhamento do Card';

  const subtitleParts = [mode === 'scm' ? 'Base: Data Efetiva SCM' : 'Base: Emissão da PV'];
  if (filters.period_start || filters.period_end) {
    subtitleParts.push(`Período: ${filters.period_start || '...'} até ${filters.period_end || '...'}`);
  }
  if (filters.location) {
    subtitleParts.push(`Local: ${filters.location}`);
  }
  if (subtitleEl) subtitleEl.textContent = subtitleParts.join(' • ');

  if (countEl) countEl.textContent = 'Carregando...';
  if (tbody) tbody.innerHTML = '<tr><td colspan="4" class="px-3 py-6 text-center text-slate-400">Carregando registros...</td></tr>';
  if (tfoot) tfoot.innerHTML = '';

  showModal('pvCardDetailModal');

  try {
    const params = new URLSearchParams();
    params.set('action', 'card-details');
    params.set('card_key', cardKey);
    params.set('date_mode', mode);
    if (filters.period_start) params.set('period_start', filters.period_start);
    if (filters.period_end) params.set('period_end', filters.period_end);
    if (filters.location) params.set('location', filters.location);

    const response = await fetch('/app/api/index.php?route=pv-dashboard&' + params.toString());
    const json = await response.json();

    if (!json.success) {
      if (countEl) countEl.textContent = '';
      if (tbody) tbody.innerHTML = `<tr><td colspan="4" class="px-3 py-6 text-center text-red-500">${escapeHtml(json.message || 'Erro ao carregar detalhes')}</td></tr>`;
      return;
    }

    lastCardDetailItems = Array.isArray(json.items) ? json.items : [];
    renderPvCardDetailRows();
  } catch (err) {
    console.error(err);
    if (countEl) countEl.textContent = '';
    if (tbody) tbody.innerHTML = '<tr><td colspan="4" class="px-3 py-6 text-center text-red-500">Erro ao carregar detalhes</td></tr>';
  }
}

export function setupFilterListeners() {
  ['filterPeriodStart', 'filterPeriodEnd', 'filterLocation', 'filterDateMode'].forEach((id) => {
    const el = document.getElementById(id);
    if (el && !el.dataset.listenerAttached) {
      el.addEventListener('change', initPvDashboard);
      el.dataset.listenerAttached = '1';
    }
  });
}

function syncCardsGroupView(mode) {
  const isScm = mode === 'scm';
  const titleEl = document.getElementById('pvCardsGroupTitle');
  const subtitleEl = document.getElementById('pvCardsGroupSubtitle');
  const funnelGrid = document.getElementById('pvFunnelCardsGrid');
  const scmGrid = document.getElementById('pvScmLinkedCardsGrid');

  if (titleEl) {
    titleEl.textContent = isScm ? 'Status das PVs no SCM' : 'Funil de PVs (por Data de Emissão)';
  }
  if (subtitleEl) {
    subtitleEl.textContent = isScm
      ? 'SCMs vinculadas a PVs — filtrado pela data efetiva do SCM (validação / execução / emissão)'
      : 'Filtrado pela data de criação da PV (pv.data)';
  }
  if (funnelGrid) {
    funnelGrid.classList.toggle('hidden', isScm);
  }
  if (scmGrid) {
    scmGrid.classList.toggle('hidden', !isScm);
  }
}

export function renderPvStatusCards(data) {
  lastPvDashboardData = { ...(lastPvDashboardData || {}), ...data };
  const breakdown = data.statusBreakdown || [];
  const totalValue = data.statusTotalValue || 1;
  const activeMode = (data?.dateMode ?? getPvFilters().date_mode) === 'scm' ? 'scm' : 'pv';

  const cardConfig = {
    scm_aprovado: { el: 'pvCardScmAprovado', valueEl: 'pvScmAprovado', countEl: 'pvScmAprovadoCount', sparkEl: 'pvSparkScmAprovado', color: '#06b6d4' },
    aguardando_liberacao: { el: 'pvCardAguardandoLiberacao', valueEl: 'pvAguardandoLiberacaoVal', countEl: 'pvAguardandoLiberacaoCount', sparkEl: 'pvSparkAguardandoLiberacao', color: '#d97706' },
    liberado_execucao: { el: 'pvCardLiberadoExecucao', valueEl: 'pvLiberadoExecucaoVal', countEl: 'pvLiberadoExecucaoCount', sparkEl: 'pvSparkLiberadoExecucao', color: '#16a34a' },
    scm_enviado: { el: 'pvCardScmEnviado', valueEl: 'pvScmEnviadoVal', countEl: 'pvScmEnviadoCount', sparkEl: 'pvSparkScmEnviado', color: '#7c3aed' },
    negados: { el: 'pvCardNegados', valueEl: 'pvNegadosVal', countEl: 'pvNegadosCount', sparkEl: 'pvSparkNegados', color: '#dc2626' },
    total_geral: { el: 'pvCardTotalGeral', valueEl: 'pvTotalGeral', countEl: 'pvTotalGeralCount', sparkEl: 'pvSparkTotalGeral', color: '#6366f1' },
  };

  breakdown.forEach((b) => {
    const cfg = cardConfig[b.key];
    if (!cfg) return;

    const card = document.getElementById(cfg.el);
    if (!card) return;

    const valueEl = document.getElementById(cfg.valueEl);
    if (valueEl) {
      valueEl.textContent = b.type === 'count' ? b.count : pvFormatCurrency(b.value);
    }

    card.classList.remove('hidden');

    renderMiniBar(cfg.sparkEl, b.type === 'count' ? b.count : b.value, totalValue, cfg.color);

    const countEl = document.getElementById(cfg.countEl);
    if (countEl) {
      countEl.textContent = b.count;
    }
  });

  syncCardsGroupView(activeMode);
}

export function renderPvScmLinkedCards(data) {
  lastPvDashboardData = { ...(lastPvDashboardData || {}), ...data };
  const breakdown = data.scmLinkedBreakdown || [];
  const totalValue = data.scmLinkedTotalValue || 1;
  const activeMode = (data?.dateMode ?? getPvFilters().date_mode) === 'pv' ? 'pv' : 'scm';

  const cardConfig = {
    scm_aprovado: {
      el: 'pvCardScmLinkedAprovado',
      valueEl: 'pvScmLinkedAprovadoVal',
      scmCountEl: 'pvScmLinkedAprovadoScmCount',
      pvCountEl: 'pvScmLinkedAprovadoPvCount',
      sparkEl: 'pvSparkScmLinkedAprovado',
      color: '#06b6d4',
    },
    scm_validado: {
      el: 'pvCardScmLinkedValidado',
      valueEl: 'pvScmLinkedValidadoVal',
      scmCountEl: 'pvScmLinkedValidadoScmCount',
      pvCountEl: 'pvScmLinkedValidadoPvCount',
      sparkEl: 'pvSparkScmLinkedValidado',
      color: '#0d9488',
    },
    scm_verificado: {
      el: 'pvCardScmLinkedVerificado',
      valueEl: 'pvScmLinkedVerificadoVal',
      scmCountEl: 'pvScmLinkedVerificadoScmCount',
      pvCountEl: 'pvScmLinkedVerificadoPvCount',
      sparkEl: 'pvSparkScmLinkedVerificado',
      color: '#0284c7',
    },
    scm_enviado: {
      el: 'pvCardScmLinkedEnviado',
      valueEl: 'pvScmLinkedEnviadoVal',
      scmCountEl: 'pvScmLinkedEnviadoScmCount',
      pvCountEl: 'pvScmLinkedEnviadoPvCount',
      sparkEl: 'pvSparkScmLinkedEnviado',
      color: '#7c3aed',
    },
    scm_negado: {
      el: 'pvCardScmLinkedNegado',
      valueEl: 'pvScmLinkedNegadoVal',
      scmCountEl: 'pvScmLinkedNegadoScmCount',
      pvCountEl: 'pvScmLinkedNegadoPvCount',
      sparkEl: 'pvSparkScmLinkedNegado',
      color: '#dc2626',
    },
    total_scm: {
      el: 'pvCardScmLinkedTotal',
      valueEl: 'pvScmLinkedTotalVal',
      scmCountEl: 'pvScmLinkedTotalScmCount',
      pvCountEl: 'pvScmLinkedTotalPvCount',
      sparkEl: 'pvSparkScmLinkedTotal',
      color: '#6366f1',
    },
  };

  breakdown.forEach((b) => {
    const cfg = cardConfig[b.key];
    if (!cfg) return;

    const card = document.getElementById(cfg.el);
    if (!card) return;

    const valueEl = document.getElementById(cfg.valueEl);
    if (valueEl) {
      valueEl.textContent = pvFormatCurrency(b.value);
    }

    const scmCountEl = document.getElementById(cfg.scmCountEl);
    if (scmCountEl) {
      scmCountEl.textContent = b.scmCount ?? 0;
    }

    const pvCountEl = document.getElementById(cfg.pvCountEl);
    if (pvCountEl) {
      pvCountEl.textContent = b.pvCount ?? 0;
    }

    card.classList.remove('hidden');

    renderMiniBar(cfg.sparkEl, b.value, totalValue, cfg.color);
  });

  syncCardsGroupView(activeMode);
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
    afterDatasetsDraw(chart) {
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
      afterDatasetsDraw(chart) {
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
let lastPvDashboardData = null;

export function renderPvItemsTable(items) {
  pvItemsTableData = Array.isArray(items) ? items : [];
  attachPvItemsTableListeners();
  applyPvItemsTableFilters();
}

export function getFilteredPvItems() {
  const typeVal = (document.getElementById('pvItemsTypeFilter')?.value || 'ALL').toUpperCase();
  const query = (document.getElementById('pvItemsSearch')?.value || '').trim().toLowerCase();

  return pvItemsTableData.filter((row) => {
    const tipo = String(row.tipo || 'LPU').toUpperCase();
    if (typeVal !== 'ALL' && tipo !== typeVal) return false;
    if (!query) return true;
    const nome = String(row.nome || '').toLowerCase();
    const num = String(row.numeroItem || '').toLowerCase();
    return nome.includes(query) || num.includes(query);
  });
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

  const filtered = getFilteredPvItems();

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

function captureCanvasDataUrl(id) {
  const canvas = document.getElementById(id);
  if (!canvas || !canvas.width || !canvas.height) return '';
  try {
    return typeof canvas.toDataURL === 'function' ? canvas.toDataURL('image/png') : '';
  } catch (_) {
    return '';
  }
}

export function buildPvDashboardPrintHtml(data, options = {}) {
  const isDark = Boolean(options.isDark);
  const filters = options.filters || {};
  const chartImages = options.chartImages || {};
  const generatedAt = options.generatedAt || new Date().toLocaleDateString('pt-BR');
  const breakdown = Array.isArray(data?.statusBreakdown) ? data.statusBreakdown : [];
  const scmLinkedBreakdown = Array.isArray(data?.scmLinkedBreakdown) ? data.scmLinkedBreakdown : [];
  const items = Array.isArray(data?.itemsTable) ? data.itemsTable : [];

  const pageGradient = isDark
    ? 'linear-gradient(90deg, #0f1117, #1c013c, #28005b)'
    : 'linear-gradient(90deg, #c026d3, #8b5cf6, #0ea5e9, #17275c)';
  const cardBg = isDark ? '#1a1f2e' : '#ffffff';
  const cardBorder = isDark ? '#2d3548' : '#e2e8f0';
  const titleColor = isDark ? '#f1f5f9' : '#1e293b';
  const textPrimary = isDark ? '#e2e8f0' : '#0f172a';
  const textMuted = isDark ? '#94a3b8' : '#475569';
  const tableHeadBg = isDark ? '#151922' : '#f1f5f9';
  const tableEvenBg = isDark ? '#161b26' : '#f8fafc';
  const tableRowBorder = isDark ? '#252d3d' : '#cbd5e1';

  const filterParts = [];
  if (filters.period_start || filters.period_end) {
    filterParts.push(`Período: ${escapeHtml(filters.period_start || '...')} até ${escapeHtml(filters.period_end || '...')}`);
  }
  if (filters.location) {
    filterParts.push(`Local: ${escapeHtml(filters.location)}`);
  }
  if (filters.date_mode === 'scm') {
    filterParts.push('Base de Data: Data Efetiva SCM');
  }
  const filterNote = filterParts.length > 0
    ? `<p class="sub">${filterParts.join(' &nbsp;|&nbsp; ')}</p>`
    : '<p class="sub">Todos os períodos e locais</p>';

  const cardTheme = {
    scm_aprovado: { label: 'Faturado', color: isDark ? '#38bdf8' : '#0891b2', sparkKey: 'sparkScmAprovado' },
    aguardando_liberacao: { label: 'Aguardando Liberação', color: isDark ? '#fcd34d' : '#d97706', sparkKey: 'sparkAguardandoLiberacao' },
    liberado_execucao: { label: 'Liberado p/ Execução', color: isDark ? '#6ee7b7' : '#16a34a', sparkKey: 'sparkLiberadoExecucao' },
    scm_enviado: { label: 'Em Análise SCM', color: isDark ? '#a78bfa' : '#7c3aed', sparkKey: 'sparkScmEnviado' },
    negados: { label: 'Negados', color: isDark ? '#fca5a5' : '#dc2626', sparkKey: 'sparkNegados' },
    total_geral: { label: 'Total Geral (exceto canceladas)', color: isDark ? '#f1f5f9' : '#1e293b', sparkKey: 'sparkTotalGeral' },
  };

  const scmLinkedTheme = {
    scm_aprovado: { label: 'SCM Concluído', color: isDark ? '#38bdf8' : '#0891b2', sparkKey: 'sparkScmLinkedAprovado' },
    scm_validado: { label: 'SCM Validado pelo Diretor', color: isDark ? '#5eead4' : '#0d9488', sparkKey: 'sparkScmLinkedValidado' },
    scm_verificado: { label: 'SCM Conf. pela Coordenação', color: isDark ? '#7dd3fc' : '#0284c7', sparkKey: 'sparkScmLinkedVerificado' },
    scm_enviado: { label: 'SCM em Análise', color: isDark ? '#a78bfa' : '#7c3aed', sparkKey: 'sparkScmLinkedEnviado' },
    scm_negado: { label: 'Negado', color: isDark ? '#fca5a5' : '#dc2626', sparkKey: 'sparkScmLinkedNegado' },
    total_scm: { label: 'Total postado no SCM', color: isDark ? '#f1f5f9' : '#1e293b', sparkKey: 'sparkScmLinkedTotal' },
  };

  const renderPrintKpiCard = (meta, value, countHtml, sparkSrc) => {
    const sparkBlock = sparkSrc
      ? `<div class="spark-wrap"><img class="spark-img" src="${sparkSrc}" alt="" /></div>`
      : '<div class="spark-wrap"></div>';
    return `
      <div class="kpi-card">
        <div class="kpi-label">${escapeHtml(meta.label)}</div>
        <div class="kpi-value" style="color:${meta.color}">R$ ${pvFormatCurrency(value)}</div>
        <div class="kpi-count" style="color:${meta.color}">${countHtml}</div>
        ${sparkBlock}
      </div>
    `;
  };

  const activeMode = filters.date_mode === 'scm' ? 'scm' : 'pv';
  const activeGroupTitle = activeMode === 'scm' ? 'Status das PVs no SCM' : 'Funil de PVs (por Data de Emissão)';
  const activeCardsHtml = activeMode === 'scm'
    ? scmLinkedBreakdown.map((b) => {
        const meta = scmLinkedTheme[b.key];
        if (!meta) return '';
        return renderPrintKpiCard(
          meta,
          b.value,
          `${escapeHtml(String(b.scmCount ?? 0))} SCMs • ${escapeHtml(String(b.pvCount ?? 0))} PVs`,
          chartImages[meta.sparkKey] || ''
        );
      }).join('')
    : breakdown.map((b) => {
        const meta = cardTheme[b.key];
        if (!meta) return '';
        return renderPrintKpiCard(
          meta,
          b.value,
          `${escapeHtml(String(b.count ?? 0))} PVs`,
          chartImages[meta.sparkKey] || ''
        );
      }).join('');

  const renderChartCard = (title, imgKey, fullSpan = false) => {
    const src = chartImages[imgKey] || '';
    const body = src
      ? `<img class="chart-img" src="${src}" alt="${escapeHtml(title)}" />`
      : '<div class="empty-msg">Sem dados disponíveis</div>';
    return `
      <div class="card chart-card${fullSpan ? ' span-2' : ''}">
        <h2>${escapeHtml(title)}</h2>
        ${body}
      </div>
    `;
  };

  let sumQty = 0;
  let sumTotal = 0;
  const rowsHtml = items.length === 0
    ? '<tr><td colspan="6" class="empty-msg">Nenhum item encontrado</td></tr>'
    : items.map((row) => {
        const tipo = String(row.tipo || 'LPU').toUpperCase() === 'FLPU' ? 'FLPU' : 'LPU';
        const numeroItem = tipo === 'FLPU' ? '' : String(row.numeroItem || '');
        const qty = parseFloat(row.quantidade || 0) || 0;
        const unit = parseFloat(row.valorUnitario || 0) || 0;
        const total = parseFloat(row.valorTotal || 0) || 0;
        sumQty += qty;
        sumTotal += total;
        const badgeCls = tipo === 'FLPU' ? 'badge badge-flpu' : 'badge badge-lpu';
        return `
          <tr>
            <td><span class="${badgeCls}">${escapeHtml(tipo)}</span></td>
            <td>${escapeHtml(numeroItem)}</td>
            <td>${escapeHtml(String(row.nome || ''))}</td>
            <td class="num">${pvFormatQuantity(qty)}</td>
            <td class="num">R$ ${pvFormatCurrency(unit)}</td>
            <td class="num strong">R$ ${pvFormatCurrency(total)}</td>
          </tr>
        `;
      }).join('');

  const totalRowHtml = items.length === 0
    ? ''
    : `
      <tr class="total-row">
        <td colspan="3">Total Geral (${items.length} itens)</td>
        <td class="num">${pvFormatQuantity(sumQty)}</td>
        <td class="num">—</td>
        <td class="num strong">R$ ${pvFormatCurrency(sumTotal)}</td>
      </tr>
    `;

  return `<!DOCTYPE html>
<html lang="pt-br">
<head>
  <meta charset="utf-8" />
  <title>PV Dashboard - Relatório</title>
  <style>
    @page{size:A4 portrait;margin:14mm 10mm}
    *{-webkit-print-color-adjust:exact;print-color-adjust:exact;margin:0;padding:0;box-sizing:border-box}
    html,body{background:${isDark ? '#0f172a' : '#f8fafc'};color:${textPrimary};font-family:'Inter','Segoe UI',Arial,sans-serif;min-height:100%}
    .sheet{background:${pageGradient};border-radius:12px;-webkit-box-decoration-break:clone;box-decoration-break:clone}
    .header{background:#0f172a;color:#ffffff;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;margin-bottom:2px;border-radius:12px 12px 0 0}
    .header h1{font-size:20px;font-weight:300;letter-spacing:.08em}
    .header .sub{font-size:11px;color:#cbd5e1;margin-top:3px}
    .header .meta{text-align:right;font-size:11px;color:#cbd5e1}
    .content{padding:14px 16px 18px;-webkit-box-decoration-break:clone;box-decoration-break:clone}
    .kpi-section-header{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#ffffff;margin-bottom:8px}
    .kpi-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px;page-break-inside:avoid;break-inside:avoid}
    .kpi-card{background:${cardBg};border:1px solid ${cardBorder};border-radius:12px;padding:12px;display:flex;flex-direction:column}
    .kpi-label{font-size:10px;font-weight:600;color:${textMuted};text-transform:uppercase;letter-spacing:.04em}
    .kpi-value{font-size:18px;font-weight:300;margin-top:4px}
    .kpi-count{font-size:11px;margin-top:2px}
    .spark-wrap{margin-top:auto;padding-top:6px}
    .spark-img{width:100%;height:26px;object-fit:contain;display:block}
    .charts-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:16px}
    .card{background:${cardBg};border:1px solid ${cardBorder};border-radius:12px;padding:14px}
    .chart-card{page-break-inside:avoid;break-inside:avoid}
    .span-2{grid-column:span 2}
    .card h2{font-size:13px;font-weight:500;color:${titleColor};margin-bottom:10px}
    .chart-img{width:100%;max-height:240px;object-fit:contain;display:block}
    .table-card{margin-top:4px}
    .table-card h2{margin-bottom:4px}
    .table-sub{font-size:11px;color:${textMuted};margin-bottom:10px}
    table{width:100%;border-collapse:collapse;font-size:10px}
    thead{display:table-header-group}
    thead th{background:${tableHeadBg};color:${titleColor};padding:7px 8px;text-align:left;font-size:9px;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid ${tableRowBorder}}
    thead th.num,td.num{text-align:right}
    tbody tr{page-break-inside:avoid;break-inside:avoid;border-bottom:1px solid ${tableRowBorder}}
    tbody tr:nth-child(even){background:${tableEvenBg}}
    td{padding:6px 8px;color:${textPrimary};vertical-align:top}
    td.strong{font-weight:600}
    tr.total-row td{background:${tableHeadBg};color:${titleColor};padding:7px 8px;font-weight:700;border-top:1px solid ${tableRowBorder}}
    .badge{display:inline-block;padding:2px 7px;border-radius:999px;font-size:9px;font-weight:700}
    .badge-lpu{background:${isDark ? 'rgba(14,165,233,0.2)' : '#e0f2fe'};color:${isDark ? '#38bdf8' : '#075985'}}
    .badge-flpu{background:${isDark ? 'rgba(217,70,239,0.2)' : '#fae8ff'};color:${isDark ? '#e879f9' : '#86198f'}}
    .empty-msg{text-align:center;padding:18px;color:${textMuted};font-size:11px}
    @media print{html,body{margin:0;background:#ffffff!important}}
  </style>
</head>
<body>
  <div class="sheet">
    <div class="header">
      <div>
        <h1>PV Dashboard</h1>
        <p class="sub">Análise financeira de propostas de venda</p>
      </div>
      <div class="meta">
        <div>Emitido em ${escapeHtml(generatedAt)}</div>
        ${filterNote}
      </div>
    </div>
    <div class="content">
      <div class="kpi-section-header">${escapeHtml(activeGroupTitle)}</div>
      <div class="kpi-grid">${activeCardsHtml}</div>
      <div class="charts-grid">
        ${renderChartCard('Emissão vs Cobrança por Mês (SCM Aprovado)', 'financial')}
        ${renderChartCard('Locais que mais Faturam', 'pareto')}
        ${renderChartCard('Materiais mais Utilizados', 'materials')}
        ${renderChartCard('Serviços mais Vendidos', 'services')}
        ${renderChartCard('Equipamentos que mais Geraram Receita', 'equipment', true)}
      </div>
      <div class="card table-card">
        <h2>Detalhamento de Materiais e Serviços (SCM Aprovado)</h2>
        <div class="table-sub">${items.length === 1 ? '1 item exibido' : `${items.length} itens exibidos`}</div>
        <table id="pvPrintItemsTable">
          <thead>
            <tr>
              <th>Tipo</th>
              <th>Nº Item LPU</th>
              <th>Nome do Material</th>
              <th class="num">Qtd.</th>
              <th class="num">Valor Unitário</th>
              <th class="num">Total</th>
            </tr>
          </thead>
          <tbody>${rowsHtml}${totalRowHtml}</tbody>
        </table>
      </div>
    </div>
  </div>
  <script>window.onload=function(){setTimeout(function(){window.print()},300)}<\/script>
</body>
</html>`;
}

export function exportPvDashboardPdf() {
  const printWindow = window.open('', '_blank', 'width=1100,height=800');
  if (!printWindow) {
    if (typeof showToast === 'function') {
      showToast('Bloqueador de pop-up ativo. Desative para gerar o PDF.', 'error');
    }
    return;
  }

  const chartImages = {
    sparkScmAprovado: captureCanvasDataUrl('pvSparkScmAprovado'),
    sparkAguardandoLiberacao: captureCanvasDataUrl('pvSparkAguardandoLiberacao'),
    sparkLiberadoExecucao: captureCanvasDataUrl('pvSparkLiberadoExecucao'),
    sparkScmEnviado: captureCanvasDataUrl('pvSparkScmEnviado'),
    sparkNegados: captureCanvasDataUrl('pvSparkNegados'),
    sparkTotalGeral: captureCanvasDataUrl('pvSparkTotalGeral'),
    sparkScmLinkedAprovado: captureCanvasDataUrl('pvSparkScmLinkedAprovado'),
    sparkScmLinkedValidado: captureCanvasDataUrl('pvSparkScmLinkedValidado'),
    sparkScmLinkedVerificado: captureCanvasDataUrl('pvSparkScmLinkedVerificado'),
    sparkScmLinkedEnviado: captureCanvasDataUrl('pvSparkScmLinkedEnviado'),
    sparkScmLinkedNegado: captureCanvasDataUrl('pvSparkScmLinkedNegado'),
    sparkScmLinkedTotal: captureCanvasDataUrl('pvSparkScmLinkedTotal'),
    financial: captureCanvasDataUrl('pvFinancialChart'),
    pareto: captureCanvasDataUrl('pvParetoChart'),
    materials: captureCanvasDataUrl('pvMaterialsChart'),
    services: captureCanvasDataUrl('pvServicesChart'),
    equipment: captureCanvasDataUrl('pvEquipmentChart'),
  };

  const payload = {
    statusBreakdown: lastPvDashboardData?.statusBreakdown || [],
    scmLinkedBreakdown: lastPvDashboardData?.scmLinkedBreakdown || [],
    itemsTable: getFilteredPvItems(),
  };

  const html = buildPvDashboardPrintHtml(payload, {
    isDark: isDarkMode(),
    filters: getPvFilters(),
    chartImages,
  });

  printWindow.document.write(html);
  printWindow.document.close();
}

