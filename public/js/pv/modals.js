import { showToast, showModal, hideModal, confirmDelete } from '/public/js/core/dom.js';
import { escapeHtml } from '/public/js/core/utils.js';
import { iconButtonHtml } from '/public/js/components/button.js';
import { updateHeaderTotal, populateStatusSelect } from './form-utils.js';
import { resetPvState, copyText } from './list.js?v=2';

let pvEmailBatchIds = null;
let pvEmailBatchUf = null;

export async function deletePv(id) {
  var numeroPv = id;
  try {
    const response = await fetch('/app/api/index.php?route=pv&id=' + id);
    const result = await response.json();
    if (result.success && result.data) numeroPv = result.data.numero_pv;
  } catch (e) { console.warn('[modals] Erro ao buscar PV para exclusão:', e); }

  const confirmed = await confirmDelete('Excluir PV', 'Tem certeza que deseja excluir a PV', numeroPv);
  if (!confirmed) return;

  try {
    const response = await fetch('/app/api/index.php?route=pv', {
      method: 'DELETE',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ id }),
    });

    const result = await response.json();

    if (!result.success) {
      showToast(result.message, 'error');
      return;
    }

    showToast(result.message, 'success');

    const row = document.querySelector('tr[data-pv-id="' + id + '"]');
    if (row) row.remove();

    updateHeaderTotal();
  } catch (err) {
    console.error(err);
    showToast('Erro ao excluir PV', 'error');
  }
}

export function openStatusModal(id, pvNumber) {
  document.getElementById('statusPvId').value = id;
  document.getElementById('statusPvNumber').textContent = pvNumber;
  populateStatusSelect('statusSelect', '');
  showModal('statusModal');
}

export function closeStatusModal() {
  hideModal('statusModal');
}

export async function confirmStatusChange() {
  const pvId = document.getElementById('statusPvId').value;
  const status = document.getElementById('statusSelect').value;

  if (!status) {
    showToast('Selecione um status', 'error');
    return;
  }

  try {
    const response = await fetch('/app/api/index.php?route=pv', {
      method: 'PATCH',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ pv_id: parseInt(pvId), status }),
    });

    const result = await response.json();

    if (!result.success) {
      showToast(result.message, 'error');
      return;
    }

    showToast(result.message, 'success');
    closeStatusModal();
    resetPvState(pvSearch, pvStatusFilter, pvCycleFilter, true);
  } catch (err) {
    console.error(err);
    showToast('Erro ao alterar status', 'error');
  }
}

export async function openPvItemModal(id) {
  try {
    const response = await fetch(`/app/api/index.php?route=pv&id=${id}`);
    const result = await response.json();

    if (!result.success || !result.data) {
      showToast('Erro ao carregar PV', 'error');
      return;
    }

    const pv = result.data;
    const itens = pv.itens || [];

    document.getElementById('pvItemModalNumero').textContent = pv.numero_pv || '';
    const modalCopyBtn = document.getElementById('pvItemModalCopyBtn');
    if (modalCopyBtn) {
      if (pv.numero_pv) {
        modalCopyBtn.dataset.pv = pv.numero_pv;
        modalCopyBtn.setAttribute('aria-label', `Copiar PV ${pv.numero_pv}`);
        modalCopyBtn.classList.remove('hidden');
      } else {
        modalCopyBtn.dataset.pv = '';
        modalCopyBtn.classList.add('hidden');
      }
      if (!modalCopyBtn.dataset._copyAttached) {
        modalCopyBtn.dataset._copyAttached = '1';
        modalCopyBtn.addEventListener('click', function () {
          copyText(modalCopyBtn.dataset.pv || '', 'PV');
        });
      }
    }
    document.getElementById('pvItemModalSubtitle').textContent =
      `${escapeHtml(pv.local || '')}${pv.equipamento ? ' — ' + escapeHtml(pv.equipamento) : ''}`;

    const tbody = document.getElementById('pvItemModalBody');
    tbody.innerHTML = '';

    let totalGeral = 0;

    itens.forEach((item) => {
      const valor = parseFloat(item.valor) || 0;
      const quantidade = parseFloat(item.quantidade) || 0;
      const valorTotal = parseFloat(item.valor_total) || 0;
      totalGeral += valorTotal;

      const tr = document.createElement('tr');
      tr.className = 'border-b border-slate-100';
      const lpuLabel = item.lpu_origem
        ? item.lpu_origem.replace('lpu_', '').replace('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase())
        : '-';
      tr.innerHTML = `
        <td class="px-3 py-3 text-sm text-slate-700">${escapeHtml(lpuLabel)}</td>
        <td class="px-3 py-3 text-sm text-slate-700">${item.numero_item || '-'}</td>
        <td class="px-3 py-3 text-sm text-slate-700">${escapeHtml(item.descricao_lpu || '-')}</td>
        <td class="px-3 py-3 text-sm text-slate-700">${escapeHtml(item.descricao || '-')}</td>
        <td class="px-3 py-3 text-sm text-slate-700">${valor.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}</td>
        <td class="flpu-col px-3 py-3 text-sm text-slate-700">${item.valor_flpu != null ? parseFloat(item.valor_flpu).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }) : '-'}</td>
        <td class="flpu-col px-3 py-3 text-sm text-slate-700">${item.bdi != null ? item.bdi + '%' : '-'}</td>
        <td class="px-3 py-3 text-sm text-slate-700 laudo-col hidden">${escapeHtml(item.laudo || '-')}</td>
        <td class="px-3 py-3 text-sm text-slate-700">${quantidade}</td>
        <td class="px-3 py-3 text-sm text-right font-medium text-slate-900">${valorTotal.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })}</td>
        <td class="px-3 py-3 text-sm text-center">${iconButtonHtml('delete', 'Excluir item', { 'data-action': 'delete-item', 'data-item-id': item.id })}</td>
      `;
      tbody.appendChild(tr);
    });

    document.getElementById('pvItemModalTotal').textContent =
      totalGeral.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    const hasLaudo = itens.some(item => item.laudo && item.laudo !== 'N/A');
    document.querySelectorAll('.laudo-col').forEach((el) => {
      if (hasLaudo) {
        el.classList.remove('hidden');
      } else {
        el.classList.add('hidden');
      }
    });

    const hasFlpu = itens.some(item => item.fatura === 'flpu');
    document.querySelectorAll('.flpu-col').forEach((el) => {
      if (hasFlpu) {
        el.classList.remove('hidden');
      } else {
        el.classList.add('hidden');
      }
    });

    pvEmailPvId = pv.id;
    pvEmailPvData = pv;

    showModal('pvItemModal');

    if (!document.getElementById('pvItemModalBody').dataset._deleteItemAttached) {
      document.getElementById('pvItemModalBody').dataset._deleteItemAttached = '1';
      document.getElementById('pvItemModalBody').addEventListener('click', async function (e) {
        const btn = e.target.closest('[data-action="delete-item"]');
        if (!btn) return;

        const itemId = parseInt(btn.dataset.itemId);
        const tr = btn.closest('tr');
        let itemLabel = '';
        const tdDesc = tr ? tr.querySelector('td:nth-child(3)') : null;
        if (tdDesc) itemLabel = tdDesc.textContent.trim() || '';
        if (itemLabel.length > 50) itemLabel = itemLabel.substring(0, 50) + '...';

        const confirmed = await confirmDelete('Excluir item', 'Tem certeza que deseja excluir este item da PV?', itemLabel);
        if (!confirmed) return;

        try {
          const response = await fetch('/app/api/index.php?route=pv&action=delete-item', {
            method: 'DELETE',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ item_id: itemId }),
          });
          const result = await response.json();

          if (!result.success) {
            showToast(result.message, 'error');
            return;
          }

          if (result.data && result.data.autoDeletedPv) {
            hideModal('pvItemModal');
            const row = document.querySelector('tr[data-pv-id="' + result.data.pvId + '"]');
            if (row) row.remove();
            pvList = pvList.filter(function (p) { return p.id != result.data.pvId; });
            updateHeaderTotal();
            showToast(result.message, 'success');
          } else {
            if (tr) tr.remove();
            var remainingRows = document.querySelectorAll('#pvItemModalBody tr');
            var newTotal = 0;
            remainingRows.forEach(function (row) {
              var tds = row.querySelectorAll('td');
              if (tds.length >= 10) {
                var val = parseFloat(tds[9].textContent.replace(/[R$\s.]/g, '').replace(',', '.')) || 0;
                newTotal += val;
              }
            });
            document.getElementById('pvItemModalTotal').textContent =
              newTotal.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
            showToast(result.message, 'success');
          }
        } catch (err) {
          console.error(err);
          showToast('Erro ao excluir item', 'error');
        }
      });
    }
  } catch (err) {
    console.error(err);
    showToast('Erro ao carregar itens', 'error');
  }
}

export function closePvItemModal() {
  hideModal('pvItemModal');
}

if (typeof globalThis !== 'undefined') {
  Object.defineProperty(globalThis, 'pvEmailBatchIds', {
    get: function () { return pvEmailBatchIds; },
    set: function (v) { pvEmailBatchIds = v; },
    configurable: true,
  });
  Object.defineProperty(globalThis, 'pvEmailBatchUf', {
    get: function () { return pvEmailBatchUf; },
    set: function (v) { pvEmailBatchUf = v; },
    configurable: true,
  });
}
