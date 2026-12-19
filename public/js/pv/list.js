import { createInfiniteScroll, debounce } from '/public/js/components/infinite-scroll.js';
import { showToast, confirmAction } from '/public/js/core/dom.js';
import { escapeHtml } from '/public/js/core/utils.js';
import { getToken } from '/public/js/core/auth.js';
import { iconButtonHtml } from '/public/js/components/button.js';
import { PV_STATUSES } from './constants.js';
import { formatDate, getStatusBadge, generateCicloOptions, updatePvCounter } from './form-utils.js';
import { deletePv, openStatusModal, closeStatusModal, confirmStatusChange, openPvItemModal, closePvItemModal } from './modals.js?v=7';
import { openPvEmailModal, sendPvEmail, closePvEmailModal } from './modal-email.js?v=6';
import { generatePvCSV } from './csv-export.js?v=2';
import { downloadPvPdf } from './pdf-export.js?v=2';

let pvLimit = 20;
let pvList = [];
var _pvScroll = null;
globalThis.pvSearch = '';
globalThis.pvStatusFilter = '';
globalThis.pvCycleFilter = '';
globalThis.pvSortBy = 'pv.id';
globalThis.pvSortDir = 'DESC';
globalThis.pvEmailPvId = null;
globalThis.pvEmailPvData = null;
globalThis.selectedPvIds = [];

Object.defineProperty(globalThis, 'pvList', {
  get: function () { return pvList; },
  set: function (v) { pvList = v; },
  configurable: true,
});

export async function duplicatePv(id) {
  const confirmed = await confirmAction('Duplicar PV', 'Tem certeza que deseja duplicar esta PV?', 'Duplicar', 'confirm');
  if (!confirmed) return;

  try {
    const response = await fetch('/app/api/index.php?route=pv&action=duplicate&id=' + id, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
    });
    const result = await response.json();

    if (!result.success) {
      showToast(result.message, 'error');
      return;
    }

    showToast('PV duplicada com sucesso', 'success');
    resetPvState(globalThis.pvSearch, globalThis.pvStatusFilter, globalThis.pvCycleFilter, true);
  } catch (err) {
    showToast('Erro ao duplicar PV', 'error');
    console.error(err);
  }
}

export function copyText(text, label = '') {
  if (!text || String(text).trim() === '' || String(text).trim() === '-') return;
  const clean = String(text).trim();
  const msg = label ? `N\u00ba ${label} copiado: ${clean}` : `Copiado: ${clean}`;

  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard
      .writeText(clean)
      .then(() => showToast(msg, 'success'))
      .catch(() => fallbackCopy(clean, msg));
  } else {
    fallbackCopy(clean, msg);
  }
}

export function copyOs(os) {
  copyText(os, 'OS');
}

export function fallbackCopy(text, msg) {
  const textarea = document.createElement('textarea');
  textarea.value = text;
  textarea.style.position = 'fixed';
  textarea.style.opacity = '0';
  document.body.appendChild(textarea);
  textarea.select();
  try {
    document.execCommand('copy');
    showToast(msg || ('N\u00ba OS copiado: ' + text), 'success');
  } catch {
    showToast('Erro ao copiar', 'error');
  }
  document.body.removeChild(textarea);
}

export function getAssuntoEmailBadge(assuntoKey) {
  if (!assuntoKey) return '<span class="text-slate-400">-</span>';
  switch (assuntoKey) {
    case 'materiais':
      return '<span class="inline-block bg-sky-100 text-sky-700 px-2.5 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap">Aquisição de materiais</span>';
    case 'servicos':
      return '<span class="inline-block bg-emerald-100 text-emerald-700 px-2.5 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap">Execução de serviços</span>';
    case 'contratacao':
      return '<span class="inline-block bg-purple-100 text-purple-700 px-2.5 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap">Contratação de serviços</span>';
    default:
      return `<span class="inline-block bg-slate-100 text-slate-700 px-2.5 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap">${escapeHtml(assuntoKey)}</span>`;
  }
}

function getAuthToken() {
  try {
    if (typeof getToken === 'function') {
      return getToken() || '';
    }
    if (typeof sessionStorage !== 'undefined') {
      return sessionStorage.getItem('rubble_token') || '';
    }
  } catch {}
  return '';
}

export async function openOsPdf(os) {
  if (!os || os === '-') return;

  const newTab = window.open('', '_blank');
  if (newTab && newTab.document) {
    newTab.document.write(
      '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Abrindo OS...</title>' +
      '<style>body{font-family:system-ui,-apple-system,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;background:#0f172a;color:#f8fafc;}' +
      '.box{text-align:center;padding:2rem;background:#1e293b;border-radius:1rem;box-shadow:0 10px 25px rgba(0,0,0,0.3);max-width:420px;}' +
      'h1{font-size:1.25rem;margin-bottom:0.5rem;color:#38bdf8;}' +
      'p{color:#94a3b8;font-size:0.9rem;margin:0;}</style></head>' +
      '<body><div class="box"><h1>Abrindo PDF da OS ' +
      escapeHtml(os) +
      '</h1><p>Carregando documento seguro...</p></div></body></html>'
    );
  }

  try {
    const token = getAuthToken();
    const headers = token ? { Authorization: 'Bearer ' + token } : {};
    const res = await fetch(
      `/app/api/index.php?route=pv&action=view-os&os=${encodeURIComponent(os)}`,
      { headers }
    );

    if (!res.ok) {
      let errorMsg = `PDF da OS ${os} não encontrado no servidor.`;
      try {
        const data = await res.json();
        if (data && data.message) errorMsg = data.message;
      } catch {}

      if (newTab && newTab.document && newTab.document.body) {
        newTab.document.body.innerHTML =
          '<div class="box"><h1 style="color:#f87171;">Documento não encontrado</h1><p>' +
          escapeHtml(errorMsg) +
          '</p></div>';
      }
      if (typeof showToast === 'function') {
        showToast(errorMsg, 'error');
      }
      return;
    }

    const blob = await res.blob();
    const pdfBlob = new Blob([blob], { type: 'application/pdf' });
    const blobUrl = URL.createObjectURL(pdfBlob);
    if (newTab) {
      newTab.location.href = blobUrl;
    }
  } catch (err) {
    console.error(err);
    if (newTab) newTab.close();
    if (typeof showToast === 'function') {
      showToast('Erro ao carregar PDF da OS', 'error');
    }
  }
}

export function copyButtonHtml(action, dataAttr, escapedValue, label) {
  return (
    `<button type="button" data-action="${action}" ${dataAttr}="${escapedValue}" ` +
    'class="relative group p-1 text-slate-400 hover:text-slate-700 rounded transition cursor-pointer" ' +
    `aria-label="Copiar ${label} ${escapedValue}" title="Copiar ${label}">` +
    '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' +
    '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"/>' +
    '<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>' +
    '</svg>' +
    '<span class="absolute bottom-full mb-1 left-1/2 -translate-x-1/2 origin-bottom scale-0 group-hover:scale-100 transition-transform duration-150 bg-slate-900 text-white text-[10px] px-2 py-0.5 rounded shadow border border-slate-700 pointer-events-none whitespace-nowrap z-50">' +
    `Copiar ${label}` +
    '</span>' +
    '</button>'
  );
}

export function renderPvNumberCell(numeroPv) {
  if (!numeroPv || String(numeroPv).trim() === '' || String(numeroPv).trim() === '-') {
    return '<span class="text-slate-400">-</span>';
  }
  const escaped = escapeHtml(String(numeroPv).trim());
  return (
    '<span class="inline-flex items-center gap-1.5 whitespace-nowrap">' +
    `<span class="font-semibold text-slate-900">${escaped}</span>` +
    copyButtonHtml('copy-pv', 'data-pv', escaped, 'PV') +
    '</span>'
  );
}

function renderOsCell(osString) {
  if (!osString || typeof osString !== 'string') return '-';
  const trimmed = osString.trim();
  if (trimmed === '' || trimmed === '-') return '-';

  const osList = trimmed
    .split(',')
    .map((s) => s.trim())
    .filter((s) => s !== '' && s !== '-');

  if (osList.length === 0) return '-';

  return osList
    .map((os) => {
      const escapedOs = escapeHtml(os);
      return (
        '<span class="inline-flex items-center gap-1 whitespace-nowrap">' +
        `<button type="button" data-action="open-os" data-os="${escapedOs}" ` +
        'class="text-blue-600 hover:text-blue-800 hover:underline font-medium transition cursor-pointer" ' +
        `title="Abrir PDF da OS">${escapedOs}</button>` +
        copyButtonHtml('copy-os', 'data-os', escapedOs, 'OS') +
        '</span>'
      );
    })
    .join(', ');
}

export function renderPvStatusCell(pv) {
  const deniedCount = parseInt(pv?.denied_count || 0, 10) || 0;
  const activeStatus = pv?.active_status || null;
  if (deniedCount > 0 && activeStatus) {
    const deniedLabel = `${deniedCount} negado${deniedCount > 1 ? 's' : ''}`;
    return (
      '<span class="inline-flex items-center gap-1.5 flex-wrap">' +
      getStatusBadge(activeStatus) +
      `<span class="inline-block bg-red-100 text-red-700 px-2 py-0.5 rounded-full text-xs font-semibold whitespace-nowrap">${escapeHtml(deniedLabel)}</span>` +
      '</span>'
    );
  }
  return getStatusBadge(pv?.worst_status);
}

export function buildPvRowHtml(pv) {
  const itensCount = pv.itens_count || 0;
  const valorTotal =
    pv.valor_total != null
      ? parseFloat(pv.valor_total).toLocaleString('pt-BR', {
          style: 'currency',
          currency: 'BRL',
        })
      : '-';

  return `
    <td class="hidden md:table-cell w-10 px-3 py-4 text-sm">
      <input type="checkbox" class="pv-checkbox rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
        data-pv-id="${pv.id}">
    </td>
    <td class="px-4 py-4 text-sm font-semibold text-slate-900 whitespace-nowrap">${renderPvNumberCell(pv.numero_pv)}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm text-slate-700">${pv.data ? formatDate(pv.data) : '-'}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm text-slate-700">${renderOsCell(pv.os)}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm text-slate-700">${escapeHtml(pv.local)}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm text-slate-700">${escapeHtml(pv.equipamento || '-')}</td>
    <td class="px-4 py-4 text-sm">${renderPvStatusCell(pv)}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm">${getAssuntoEmailBadge(pv.ultimo_assunto_email)}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm text-slate-700">${itensCount} ite${itensCount !== 1 ? 'ns' : 'm'}</td>
    <td class="hidden md:table-cell px-4 py-4 text-sm font-medium text-slate-900">${valorTotal}</td>
    <td class="px-4 py-4 text-sm text-right whitespace-nowrap">
      <div class="flex items-center justify-end gap-2">
        ${iconButtonHtml('copy', 'Duplicar', { 'data-action': 'duplicate', 'data-pv-id': pv.id })}
        ${iconButtonHtml('edit', 'Editar', { 'data-action': 'edit', 'data-pv-id': pv.id })}
        ${iconButtonHtml('status', 'Alterar status', { 'data-action': 'status', 'data-pv-id': pv.id, 'data-pv-numero': escapeHtml(pv.numero_pv) })}
        ${iconButtonHtml('delete', 'Excluir', { 'data-action': 'delete', 'data-pv-id': pv.id }, 'right')}
      </div>
    </td>
  `;
}

export function renderPvs(list, append = false) {
  const tbody = document.getElementById('pvTableBody');
  const empty = document.getElementById('pvEmpty');

  if (!tbody) return;

  if (!append) {
    tbody.innerHTML = '';
  }

  if ((pvList.length === 0 && !append) || (tbody.children.length === 0 && list.length === 0)) {
    empty.classList.remove('hidden');
    updateBatchButton();
    return;
  }

  empty.classList.add('hidden');

  list.forEach((pv) => {
    const tr = createPvRow(pv);
    tbody.appendChild(tr);
  });
  updateBatchButton();
}

export function createPvRow(pv) {
  const tr = document.createElement('tr');
  tr.className =
    'border-b border-slate-100 hover:bg-slate-100 transition cursor-pointer';
  tr.dataset.pvId = pv.id;
  tr.innerHTML = buildPvRowHtml(pv);
  tr.addEventListener('click', function (e) {
    if (e.target.closest('.pv-checkbox')) return;
    const actionEl = e.target.closest('[data-action]');
    if (actionEl) {
      e.stopPropagation();
      switch (actionEl.dataset.action) {
        case 'copy-pv':
          copyText(actionEl.dataset.pv, 'PV');
          return;
        case 'open-os':
          openOsPdf(actionEl.dataset.os);
          return;
        case 'copy-os':
          copyOs(actionEl.dataset.os);
          return;
        case 'edit':
          window.location.hash = '#/pvForm?id=' + actionEl.dataset.pvId;
          return;
        case 'status':
          openStatusModal(
            parseInt(actionEl.dataset.pvId),
            actionEl.dataset.pvNumero
          );
          return;
        case 'delete':
          deletePv(parseInt(actionEl.dataset.pvId));
          return;
        case 'duplicate':
          duplicatePv(parseInt(actionEl.dataset.pvId));
          return;
      }
    }
    if (e.target.closest('button') || e.target.closest('a')) return;
    openPvItemModal(pv.id);
  });
  return tr;
}

export function syncPvTable(newItems) {
  const tbody = document.getElementById('pvTableBody');
  const empty = document.getElementById('pvEmpty');
  if (!tbody) return;

  if (newItems.length === 0) {
    tbody.innerHTML = '';
    empty.classList.remove('hidden');
    updateBatchButton();
    return;
  }

  empty.classList.add('hidden');

  const fragment = document.createDocumentFragment();
  newItems.forEach((pv) => {
    fragment.appendChild(createPvRow(pv));
  });

  tbody.innerHTML = '';
  tbody.appendChild(fragment);
  updateBatchButton();
}

export function resetPvState(search, status, cycle, keepSort) {
  globalThis.selectedPvIds = [];
  globalThis.pvSearch = search;
  globalThis.pvStatusFilter = status;
  globalThis.pvCycleFilter = cycle || '';
  if (!keepSort) {
    globalThis.pvSortBy = 'pv.id';
    globalThis.pvSortDir = 'DESC';
  }
  pvList = [];

  const tbody = document.getElementById('pvTableBody');
  if (tbody) tbody.innerHTML = '';

  const selectAll = document.getElementById('selectAllPv');
  if (selectAll) selectAll.checked = false;

  updateBatchButton();

  const empty = document.getElementById('pvEmpty');
  if (empty) empty.classList.add('hidden');

  if (_pvScroll) _pvScroll.reset().init();
}

export function setupPvSearch() {
  const searchInputPv = document.getElementById('searchInputPv');
  if (!searchInputPv) return;

  searchInputPv.addEventListener('click', function () {
    if (this.value.trim() !== '') {
      this.value = '';
      const status = document.getElementById('statusFilter').value;
      const ciclo = document.getElementById('cicloFilter').value;
      resetPvState('', status, ciclo, true);
    }
  });

  const onSearch = debounce(function () {
    const status = document.getElementById('statusFilter').value;
    const ciclo = document.getElementById('cicloFilter').value;
    resetPvState(searchInputPv.value.toLowerCase().trim(), status, ciclo, true);
  }, 1000);

  searchInputPv.addEventListener('input', onSearch);
}

export function setupPvStatusFilter() {
  const datalist = document.getElementById('statusFilterList');
  if (datalist) {
    PV_STATUSES.forEach((s) => {
      const opt = document.createElement('option');
      opt.value = s.charAt(0).toUpperCase() + s.slice(1);
      datalist.appendChild(opt);
    });
  }

  const filter = document.getElementById('statusFilter');
  if (!filter) return;

  filter.addEventListener('click', function () {
    if (this.value.trim() !== '') {
      this.value = '';
      const search = document
        .getElementById('searchInputPv')
        .value.toLowerCase()
        .trim();
      const ciclo = document.getElementById('cicloFilter').value;
      resetPvState(search, '', ciclo, true);
    }
  });

  filter.addEventListener('input', function () {
    const search = document
      .getElementById('searchInputPv')
        .value.toLowerCase()
        .trim();
    const ciclo = document.getElementById('cicloFilter').value;
    resetPvState(search, this.value, ciclo, true);
  });
}

export function setupPvCycleFilter() {
  const filter = document.getElementById('cicloFilter');
  if (!filter) return;

  filter.addEventListener('click', function () {
    if (this.value.trim() !== '') {
      this.value = '';
      const search = document
        .getElementById('searchInputPv')
        .value.toLowerCase()
        .trim();
      const status = document.getElementById('statusFilter').value;
      resetPvState(search, status, '', true);
    }
  });

  const datalist = document.getElementById('cicloFilterList');
  if (datalist) {
    generateCicloOptions().forEach((c) => {
      const opt = document.createElement('option');
      opt.value = c;
      datalist.appendChild(opt);
    });
  }

  filter.addEventListener('input', function () {
    const val = this.value.trim();
    if (val.length > 0 && val.length < 4) return;

    const search = document
      .getElementById('searchInputPv')
      .value.toLowerCase()
      .trim();
    const status = document.getElementById('statusFilter').value;
    resetPvState(search, status, val, true);
  });
}

export function setupPvInfiniteScroll() {
  var _pvTotalValor = 0;

  _pvScroll = createInfiniteScroll({
    sentinelId: 'sentinel',
    limit: pvLimit,
    pollingInterval: 30000,
    fetchFn: function (params, opts) {
      var offset = params.offset;
      var url = '/app/api/index.php?route=pv&limit=' + pvLimit + '&offset=' + offset + '&search=' + encodeURIComponent(globalThis.pvSearch);
      if (globalThis.pvStatusFilter) url += '&status=' + encodeURIComponent(globalThis.pvStatusFilter);
      if (globalThis.pvCycleFilter) url += '&ciclo=' + encodeURIComponent(globalThis.pvCycleFilter);
      if (globalThis.pvSortBy) url += '&sort_by=' + encodeURIComponent(globalThis.pvSortBy) + '&sort_dir=' + encodeURIComponent(globalThis.pvSortDir);
      return fetch(url, opts).then(function (r) { return r.json(); }).then(function (result) {
        _pvTotalValor = result.total_valor || 0;
        return { data: result.data, total: result.total || 0 };
      });
    },
    renderFn: function (items) {
      renderPvs(items, true);
    },
    renderFullFn: function (items) {
      syncPvTable(items);
    },
    afterLoadFn: function (state) {
      updatePvCounter(state.total, _pvTotalValor);
    },
    getFilterHash: function () {
      return globalThis.pvSearch + '|' + globalThis.pvStatusFilter + '|' + globalThis.pvCycleFilter;
    },
    onError: function (err) {
      console.error('Erro ao carregar PVs:', err);
    },
  });
}

export function setupPvSort() {
  document.querySelectorAll('#pvTable thead th[data-sort]').forEach((th) => {
    th.addEventListener('click', function () {
      const col = this.dataset.sort;
      if (globalThis.pvSortBy === col) {
        globalThis.pvSortDir = globalThis.pvSortDir === 'ASC' ? 'DESC' : 'ASC';
      } else {
        globalThis.pvSortBy = col;
        globalThis.pvSortDir = 'ASC';
      }
      document
        .querySelectorAll('#pvTable thead th .sort-icon')
        .forEach((el) => {
          el.textContent = '';
        });
      const icon = this.querySelector('.sort-icon');
      if (icon) icon.textContent = globalThis.pvSortDir === 'ASC' ? '\u25B2' : '\u25BC';
      resetPvState(globalThis.pvSearch, globalThis.pvStatusFilter, globalThis.pvCycleFilter, true);
    });
  });
}

export function updateBatchButton() {
  const batchBtn = document.getElementById('batchEmailBtn');
  const selectedCountEl = document.getElementById('selectedCount');
  if (!batchBtn || !selectedCountEl) return;
  const count = globalThis.selectedPvIds.length;
  if (count > 0) {
    batchBtn.classList.remove('hidden');
    selectedCountEl.textContent = count;
  } else {
    batchBtn.classList.add('hidden');
  }
}

export function setupPvCheckboxes() {
  const selectAll = document.getElementById('selectAllPv');
  const batchBtn = document.getElementById('batchEmailBtn');
  const pvTableBody = document.getElementById('pvTableBody');
  const selectedCountEl = document.getElementById('selectedCount');
  if (!selectAll || !batchBtn || !pvTableBody || !selectedCountEl) return;

  pvTableBody.addEventListener('change', function (e) {
    const cb = e.target.closest('.pv-checkbox');
    if (!cb) return;
    const id = parseInt(cb.dataset.pvId);
    if (cb.checked) {
      if (!globalThis.selectedPvIds.includes(id)) globalThis.selectedPvIds.push(id);
    } else {
      globalThis.selectedPvIds = globalThis.selectedPvIds.filter((v) => v !== id);
    }
    updateBatchButton();
  });

  selectAll.addEventListener('change', function () {
    const checked = this.checked;
    document.querySelectorAll('.pv-checkbox').forEach((cb) => {
      cb.checked = checked;
      const id = parseInt(cb.dataset.pvId);
      if (checked) {
        if (!globalThis.selectedPvIds.includes(id)) globalThis.selectedPvIds.push(id);
      } else {
        globalThis.selectedPvIds = globalThis.selectedPvIds.filter((v) => v !== id);
      }
    });
    updateBatchButton();
  });

  batchBtn.addEventListener('click', async function () {
    if (globalThis.selectedPvIds.length === 0) return;
    try {
      const ids = globalThis.selectedPvIds.join(',');
      const res = await fetch(
        `/app/api/index.php?route=pv&action=list-by-ids&ids=${ids}`
      );
      const result = await res.json();
      if (result.success && result.data) {
        openPvEmailModal({
          batch: true,
          pvs: result.data.pvs,
          ids: globalThis.selectedPvIds.slice(),
        });
      } else {
        showToast('Erro ao carregar PVs selecionadas', 'error');
      }
    } catch (err) {
      showToast('Erro ao carregar PVs', 'error');
      console.error(err);
    }
  });

  updateBatchButton();
}

export function initPv() {
  pvList = [];
  globalThis.selectedPvIds = [];

  const tbody = document.getElementById('pvTableBody');
  if (tbody) tbody.innerHTML = '';

  const selectAll = document.getElementById('selectAllPv');
  if (selectAll) selectAll.checked = false;

  updateBatchButton();

  const empty = document.getElementById('pvEmpty');
  if (empty) empty.classList.add('hidden');

  const searchInputPv = document.getElementById('searchInputPv');
  if (searchInputPv) searchInputPv.value = globalThis.pvSearch;

  const statusFilterInput = document.getElementById('statusFilter');
  if (statusFilterInput) statusFilterInput.value = globalThis.pvStatusFilter;

  const cicloFilterInput = document.getElementById('cicloFilter');
  if (cicloFilterInput) cicloFilterInput.value = globalThis.pvCycleFilter;

  setupPvSearch();
  setupPvStatusFilter();
  setupPvCycleFilter();
  setupPvSort();
  if (_pvScroll) _pvScroll.destroy();
  setupPvInfiniteScroll();
  setupPvCheckboxes();

  document.querySelector('[data-action="navigate-pv-form"]')
    ?.addEventListener('click', function () { window.location.hash = '#/pvForm'; });
  document.querySelector('[data-action="generate-pv-csv"]')
    ?.addEventListener('click', generatePvCSV);
  document.querySelector('[data-action="download-pv-pdf"]')
    ?.addEventListener('click', downloadPvPdf);
  document.querySelector('[data-action="open-email-modal"]')
    ?.addEventListener('click', function () { openPvEmailModal(); });
  document.querySelector('[data-action="close-pv-item-modal"]')
    ?.addEventListener('click', closePvItemModal);
  document.querySelector('[data-action="send-pv-email"]')
    ?.addEventListener('click', sendPvEmail);
  document.querySelector('[data-action="close-email-modal"]')
    ?.addEventListener('click', closePvEmailModal);
  document.querySelector('[data-action="confirm-status"]')
    ?.addEventListener('click', confirmStatusChange);
  document.querySelector('[data-action="close-status-modal"]')
    ?.addEventListener('click', closeStatusModal);

  if (_pvScroll) _pvScroll.init();
}

