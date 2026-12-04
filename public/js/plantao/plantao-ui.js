/* global apiFetch, getUser, escapeHtml, debounce, showMessage, applyRoleVisibility */

let plantaoState = {
  competencia: '',
  activeTab: 'controle',
  controleRows: [],
  escalasData: { clima: [], especial: [], chiller: [] },
  options: { colaboradores: [], equipes: [], centros_de_custo: [] },
};

function esc(value) {
  if (typeof globalThis.escapeHtml === 'function') {
    return globalThis.escapeHtml(value);
  }
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function getDefaultCompetencia() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  return `${y}-${m}`;
}

function getTodayIso() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

export function formatDateBr(isoDate) {
  if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) return '';
  const [y, m, d] = String(isoDate).split('-');
  return `${d}/${m}/${y}`;
}

export function formatShortDateBr(isoDate) {
  if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(String(isoDate))) return '';
  const [, m, d] = String(isoDate).split('-');
  return `${d}/${m}`;
}

export function formatTimeH(timeStr) {
  const clean = String(timeStr ?? '').trim();
  const match = clean.match(/^(\d{2}:\d{2})/);
  return match ? `${match[1]}h` : clean;
}

function escapeCsvCell(value) {
  let str = String(value ?? '');
  if (/^[=+\-@\t\r]/.test(str)) {
    str = `'${str}`;
  }
  if (/[;"\r\n]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`;
  }
  return str;
}

function csvLine(cells) {
  return cells.map(escapeCsvCell).join(';');
}

export function buildEscalaPlantaoCsvContent(climaRows = [], especialRows = [], chillerRows = []) {
  const lines = [];

  lines.push('Escala Clima');
  lines.push(csvLine(['Período', 'Datas', 'Colaboradores', 'Contato Equipe']));
  for (const row of climaRows) {
    const datas = `${formatDateBr(row.data_inicio)} a ${formatDateBr(row.data_fim)}`;
    lines.push(csvLine([
      row.periodo_label ?? '',
      datas,
      row.colaboradores_texto ?? '',
      row.contato_equipe ?? '',
    ]));
  }

  lines.push('');
  lines.push('Plantão Especial');
  lines.push(csvLine(['Data', 'Horário', 'Colaborador']));
  for (const row of especialRows) {
    const horario = `${formatTimeH(row.horario_inicio)} - ${formatTimeH(row.horario_fim)}`;
    lines.push(csvLine([
      formatShortDateBr(row.data),
      horario,
      row.colaborador_nome ?? '',
    ]));
  }

  lines.push('');
  lines.push('Escala Chiller');
  lines.push(csvLine(['Período', 'Datas', 'Colaboradores', 'Contato Equipe']));
  for (const row of chillerRows) {
    const datas = `${formatDateBr(row.data_inicio)} a ${formatDateBr(row.data_fim)}`;
    lines.push(csvLine([
      row.periodo_label ?? '',
      datas,
      row.colaboradores_texto ?? '',
      row.contato_equipe ?? '',
    ]));
  }

  return '\uFEFF' + lines.join('\r\n');
}

export function buildControleCsvContent(competencia, rows = []) {
  const lines = [];
  lines.push(csvLine([
    'Competência',
    'Matrícula',
    'Colaborador',
    'Centro de Custo',
    'H.E. Calculada',
    'H.E. Efetiva',
    'Sobreaviso Calculado',
    'Sobreaviso Efetivo',
    'Status Lançamento',
    'Data Lançamento',
    'Data Prev. Pagamento',
    'Observação',
  ]));

  for (const r of rows) {
    lines.push(csvLine([
      competencia,
      r.matricula ?? '',
      r.nome ?? '',
      r.cc ?? '',
      r.he_calculada_fmt ?? '00:00',
      r.total_horas_efetivo_fmt ?? '00:00',
      r.sobreaviso_calculado ?? 0,
      r.sobreaviso_efetivo ?? 0,
      r.lancado ? 'Lançado' : 'Pendente',
      r.data_lancamento ? formatDateBr(r.data_lancamento) : '',
      r.data_prevista_pagamento ? formatDateBr(r.data_prevista_pagamento) : '',
      r.observacao ?? '',
    ]));
  }

  return '\uFEFF' + lines.join('\r\n');
}

function triggerCsvDownload(filename, content) {
  const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  document.body.removeChild(a);
  URL.revokeObjectURL(url);
}

function notify(message, type = 'info') {
  if (typeof globalThis.showMessage === 'function') {
    globalThis.showMessage(message, type);
  }
}

export async function initPlantao() {
  const root = document.getElementById('plantaoRoot');
  if (!root) return;

  plantaoState = {
    competencia: getDefaultCompetencia(),
    activeTab: 'controle',
    controleRows: [],
    escalasData: { clima: [], especial: [], chiller: [] },
    options: { colaboradores: [], equipes: [], centros_de_custo: [] },
  };

  const compInput = document.getElementById('plantaoCompetencia');
  if (compInput && !compInput.value) {
    compInput.value = plantaoState.competencia;
  }

  bindPlantaoEvents(root);

  if (typeof globalThis.applyRoleVisibility === 'function') {
    globalThis.applyRoleVisibility();
  }

  await loadOptions();
  await Promise.all([loadControle(), loadEscalas()]);
}

function switchTab(tab) {
  plantaoState.activeTab = tab;
  const tabBtnControle = document.getElementById('tabBtnControleHe');
  const tabBtnEscala = document.getElementById('tabBtnEscalaPlantao');
  const contentControle = document.getElementById('tabContentControleHe');
  const contentEscala = document.getElementById('tabContentEscalaPlantao');
  const btnExpControle = document.getElementById('btnExportControleCsv');
  const btnExpEscala = document.getElementById('btnExportEscalaCsv');

  const isControle = tab === 'controle';
  contentControle?.classList.toggle('hidden', !isControle);
  contentEscala?.classList.toggle('hidden', isControle);
  btnExpControle?.classList.toggle('hidden', !isControle);
  btnExpEscala?.classList.toggle('hidden', isControle);

  if (tabBtnControle && tabBtnEscala) {
    if (isControle) {
      tabBtnControle.classList.add('border-indigo-600', 'text-indigo-700', 'font-semibold');
      tabBtnControle.classList.remove('border-transparent', 'text-slate-500');
      tabBtnEscala.classList.remove('border-indigo-600', 'text-indigo-700', 'font-semibold');
      tabBtnEscala.classList.add('border-transparent', 'text-slate-500');
    } else {
      tabBtnEscala.classList.add('border-indigo-600', 'text-indigo-700', 'font-semibold');
      tabBtnEscala.classList.remove('border-transparent', 'text-slate-500');
      tabBtnControle.classList.remove('border-indigo-600', 'text-indigo-700', 'font-semibold');
      tabBtnControle.classList.add('border-transparent', 'text-slate-500');
    }
  }
}

export async function loadOptions() {
  const res = await apiFetch('?route=plantao&action=opcoes');
  if (!res || !res.ok) return;
  const data = await res.json();
  if (!data || !data.success) return;

  plantaoState.options = {
    colaboradores: Array.isArray(data.colaboradores) ? data.colaboradores : [],
    equipes: Array.isArray(data.equipes) ? data.equipes : [],
    centros_de_custo: Array.isArray(data.centros_de_custo) ? data.centros_de_custo : [],
  };

  populateSelectOptions();
}

function populateSelectOptions() {
  const ccFilter = document.getElementById('plantaoFilterCc');
  const ccDatalist = document.getElementById('ctrlCcDatalist');
  const ccs = plantaoState.options.centros_de_custo;

  if (ccFilter) {
    const current = ccFilter.value;
    ccFilter.innerHTML = '<option value="">Todos os CCs</option>' +
      ccs.map((cc) => `<option value="${esc(cc)}">${esc(cc)}</option>`).join('');
    ccFilter.value = current;
  }

  if (ccDatalist) {
    ccDatalist.innerHTML = ccs.map((cc) => `<option value="${esc(cc)}"></option>`).join('');
  }

  const equipeSelect = document.getElementById('escalaEquipeId');
  if (equipeSelect) {
    equipeSelect.innerHTML = '<option value="">Preenchimento manual</option>' +
      plantaoState.options.equipes.map((eq) => {
        const label = eq.tecnico ? `${eq.nome} (${eq.tecnico})` : eq.nome;
        return `<option value="${esc(eq.id)}">${esc(label)}</option>`;
      }).join('');
  }

  const checklist = document.getElementById('escalaColaboradoresChecklist');
  if (checklist) {
    checklist.innerHTML = plantaoState.options.colaboradores.map((c) => `
      <label class="flex items-center gap-2 px-2 py-1 rounded hover:bg-slate-100 cursor-pointer">
        <input type="checkbox" value="${esc(c.id)}" class="escala-colab-checkbox rounded border-slate-300" />
        <span class="truncate">${esc(c.nome)}${c.cc ? ` <span class="text-slate-400">(${esc(c.cc)})</span>` : ''}</span>
      </label>
    `).join('');
  }

  const espSelect = document.getElementById('especialColaboradorId');
  if (espSelect) {
    espSelect.innerHTML = '<option value="">Informar nome manualmente</option>' +
      plantaoState.options.colaboradores.map((c) => `<option value="${esc(c.id)}">${esc(c.nome)}</option>`).join('');
  }
}

export async function loadControle() {
  const compInput = document.getElementById('plantaoCompetencia');
  const searchInput = document.getElementById('plantaoSearch');
  const ccSelect = document.getElementById('plantaoFilterCc');
  const statusSelect = document.getElementById('plantaoFilterStatus');

  const competencia = compInput?.value || plantaoState.competencia || getDefaultCompetencia();
  plantaoState.competencia = competencia;

  const params = new URLSearchParams({
    route: 'plantao',
    action: 'controle',
    competencia,
  });
  if (searchInput?.value?.trim()) params.set('busca', searchInput.value.trim());
  if (ccSelect?.value) params.set('cc', ccSelect.value);
  if (statusSelect?.value) params.set('status_lancamento', statusSelect.value);

  const res = await apiFetch(`?${params.toString()}`);
  if (!res || !res.ok) return;
  const data = await res.json();
  if (!data || !data.success) return;

  plantaoState.controleRows = Array.isArray(data.dados) ? data.dados : [];
  if (Array.isArray(data.centros_de_custo)) {
    plantaoState.options.centros_de_custo = data.centros_de_custo;
    populateSelectOptions();
  }

  renderControleKpis(data.kpis || {}, data.periodo || {});
  renderControleTable(plantaoState.controleRows);
}

function renderControleKpis(kpis, periodo) {
  const setTxt = (id, txt) => {
    const el = document.getElementById(id);
    if (el) el.textContent = String(txt);
  };

  setTxt('kpiTotalColabs', kpis.total_colaboradores ?? 0);
  setTxt('kpiPendentes', kpis.pendentes ?? 0);
  setTxt('kpiLancados', kpis.lancados ?? 0);
  setTxt('kpiTotalHe', kpis.he_total ?? '00:00');
  setTxt('kpiTotalSobreaviso', `${kpis.sobreaviso_total ?? 0} dia(s)`);
  setTxt(
    'plantaoSummaryBadge',
    `${kpis.pendentes ?? 0} pendente(s) — ${kpis.lancados ?? 0} lançado(s)`
  );
  if (periodo.inicio && periodo.fim) {
    setTxt(
      'plantaoCycleBadge',
      `Ciclo de apuração: ${formatDateBr(periodo.inicio)} a ${formatDateBr(periodo.fim)}`
    );
  }
}

function renderControleTable(rows) {
  const tbody = document.getElementById('tbodyControleHe');
  if (!tbody) return;

  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-slate-400">Nenhum colaborador encontrado para os filtros selecionados.</td></tr>';
    return;
  }

  tbody.innerHTML = rows.map((r) => {
    const hasManualHe = r.total_horas_manual_min !== null && r.total_horas_manual_min !== undefined;
    const hasManualSb = r.total_sobreaviso_manual !== null && r.total_sobreaviso_manual !== undefined;
    const statusBadge = r.lancado
      ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800">Lançado</span>'
      : '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">Pendente</span>';
    const toggleLabel = r.lancado ? 'Desmarcar' : 'Lançar';

    return `
      <tr class="plantao-tr-row hover:bg-slate-50 transition">
        <td class="px-4 py-3">
          <div class="font-semibold text-slate-900">${esc(r.nome)}</div>
          <div class="text-xs text-slate-500 plantao-muted">Mat: ${esc(r.matricula || '-')}${r.funcao ? ` • ${esc(r.funcao)}` : ''}</div>
        </td>
        <td class="px-3 py-3">
          ${r.cc ? `<span class="inline-block px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-medium plantao-bg-box">${esc(r.cc)}</span>` : '<span class="text-slate-400 text-xs">Sem CC</span>'}
        </td>
        <td class="px-3 py-3 text-right font-mono">
          <div class="font-semibold text-slate-900">${esc(r.total_horas_efetivo_fmt || '00:00')}</div>
          ${hasManualHe ? `<div class="text-[11px] text-indigo-600">Calc: ${esc(r.he_calculada_fmt)}</div>` : ''}
        </td>
        <td class="px-3 py-3 text-center">
          <div class="font-semibold text-slate-900">${esc(r.sobreaviso_efetivo ?? 0)} dia(s)</div>
          ${hasManualSb ? `<div class="text-[11px] text-indigo-600">Calc: ${esc(r.sobreaviso_calculado ?? 0)}</div>` : ''}
        </td>
        <td class="px-3 py-3 text-center">${statusBadge}</td>
        <td class="px-3 py-3 text-xs text-slate-700">${r.data_lancamento ? esc(formatDateBr(r.data_lancamento)) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-3 py-3 text-xs text-slate-700">${r.data_prevista_pagamento ? esc(formatDateBr(r.data_prevista_pagamento)) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-3 py-3 text-xs text-slate-600 max-w-[200px] truncate" title="${esc(r.observacao || '')}">${r.observacao ? esc(r.observacao) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
          <button type="button" data-action="toggle-lancado" data-colab-id="${esc(r.colaborador_id)}"
            data-role="admin coordenador gerente administrativo"
            class="px-2.5 py-1 text-xs font-semibold rounded border ${r.lancado ? 'border-slate-300 text-slate-600 hover:bg-slate-100' : 'border-emerald-300 text-emerald-700 hover:bg-emerald-50'}">
            ${toggleLabel}
          </button>
          <button type="button" data-action="edit-controle" data-colab-id="${esc(r.colaborador_id)}"
            data-role="admin coordenador gerente administrativo"
            class="px-2.5 py-1 text-xs font-semibold rounded bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
            Editar
          </button>
        </td>
      </tr>
    `;
  }).join('');

  if (typeof globalThis.applyRoleVisibility === 'function') {
    globalThis.applyRoleVisibility();
  }
}

export async function loadEscalas() {
  const inicio = document.getElementById('escalaFilterInicio')?.value || '';
  const fim = document.getElementById('escalaFilterFim')?.value || '';

  const params = new URLSearchParams({ route: 'plantao', action: 'escalas' });
  if (inicio) params.set('data_inicio', inicio);
  if (fim) params.set('data_fim', fim);

  const res = await apiFetch(`?${params.toString()}`);
  if (!res || !res.ok) return;
  const data = await res.json();
  if (!data || !data.success) return;

  plantaoState.escalasData = {
    clima: Array.isArray(data.clima) ? data.clima : [],
    especial: Array.isArray(data.especial) ? data.especial : [],
    chiller: Array.isArray(data.chiller) ? data.chiller : [],
  };

  renderEscalasSection('tbodyEscalaClima', plantaoState.escalasData.clima, 'Nenhuma escala Clima cadastrada.');
  renderPlantaoEspecialSection(plantaoState.escalasData.especial);
  renderEscalasSection('tbodyEscalaChiller', plantaoState.escalasData.chiller, 'Nenhuma escala Chiller cadastrada.');
}

function renderEscalasSection(tbodyId, rows, emptyMessage) {
  const tbody = document.getElementById(tbodyId);
  if (!tbody) return;

  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">${esc(emptyMessage)}</td></tr>`;
    return;
  }

  tbody.innerHTML = rows.map((r) => `
    <tr class="plantao-tr-row hover:bg-slate-50 transition">
      <td class="px-4 py-3 font-medium text-slate-800">${esc(r.periodo_label)}</td>
      <td class="px-4 py-3 text-slate-700 whitespace-nowrap">${esc(formatDateBr(r.data_inicio))} a ${esc(formatDateBr(r.data_fim))}</td>
      <td class="px-4 py-3 font-semibold text-slate-900">${esc(r.colaboradores_texto)}</td>
      <td class="px-4 py-3 text-slate-700">${esc(r.contato_equipe || '-')}</td>
      <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
        <button type="button" data-action="edit-escala" data-id="${esc(r.id)}" data-tipo="${esc(r.tipo)}"
          data-role="admin coordenador gerente administrativo"
          class="px-2.5 py-1 text-xs font-semibold rounded bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
          Editar
        </button>
        <button type="button" data-action="delete-escala" data-id="${esc(r.id)}"
          data-role="admin coordenador gerente administrativo"
          class="px-2.5 py-1 text-xs font-semibold rounded bg-red-50 text-red-700 hover:bg-red-100">
          Excluir
        </button>
      </td>
    </tr>
  `).join('');

  if (typeof globalThis.applyRoleVisibility === 'function') {
    globalThis.applyRoleVisibility();
  }
}

function renderPlantaoEspecialSection(rows) {
  const tbody = document.getElementById('tbodyPlantaoEspecial');
  if (!tbody) return;

  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">Nenhum plantão especial cadastrado.</td></tr>';
    return;
  }

  tbody.innerHTML = rows.map((r) => `
    <tr class="plantao-tr-row hover:bg-slate-50 transition">
      <td class="px-4 py-3 font-semibold text-slate-900">${esc(formatShortDateBr(r.data))}</td>
      <td class="px-4 py-3 text-slate-700 whitespace-nowrap">${esc(formatTimeH(r.horario_inicio))} - ${esc(formatTimeH(r.horario_fim))}</td>
      <td class="px-4 py-3 font-semibold text-slate-900">${esc(r.colaborador_nome)}</td>
      <td class="px-4 py-3 text-xs text-slate-600">${esc(r.observacao || '-')}</td>
      <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
        <button type="button" data-action="edit-especial" data-id="${esc(r.id)}"
          data-role="admin coordenador gerente administrativo"
          class="px-2.5 py-1 text-xs font-semibold rounded bg-indigo-50 text-indigo-700 hover:bg-indigo-100">
          Editar
        </button>
        <button type="button" data-action="delete-especial" data-id="${esc(r.id)}"
          data-role="admin coordenador gerente administrativo"
          class="px-2.5 py-1 text-xs font-semibold rounded bg-red-50 text-red-700 hover:bg-red-100">
          Excluir
        </button>
      </td>
    </tr>
  `).join('');

  if (typeof globalThis.applyRoleVisibility === 'function') {
    globalThis.applyRoleVisibility();
  }
}

function openModalControle(colabId) {
  const row = plantaoState.controleRows.find((r) => Number(r.colaborador_id) === Number(colabId));
  if (!row) return;

  document.getElementById('ctrlColaboradorId').value = String(row.colaborador_id);
  document.getElementById('ctrlColabNome').textContent = `${row.nome} (${row.matricula || 'Sem matrícula'})`;
  document.getElementById('ctrlAutoRef').textContent =
    `Automático no ciclo: H.E. = ${row.he_calculada_fmt || '00:00'} | Sobreaviso = ${row.sobreaviso_calculado ?? 0} dia(s)`;
  document.getElementById('ctrlCcInput').value = row.cc || '';
  document.getElementById('ctrlLancado').value = row.lancado ? '1' : '0';
  document.getElementById('ctrlHorasManual').value = row.total_horas_manual_fmt || '';
  document.getElementById('ctrlSobreavisoManual').value =
    row.total_sobreaviso_manual !== null && row.total_sobreaviso_manual !== undefined
      ? String(row.total_sobreaviso_manual)
      : '';
  document.getElementById('ctrlDataLancamento').value = row.data_lancamento || '';
  document.getElementById('ctrlDataPagamento').value = row.data_prevista_pagamento || '';
  document.getElementById('ctrlObservacao').value = row.observacao || '';

  document.getElementById('modalControleLancamento').classList.remove('hidden');
}

function openModalEscala(tipo = 'clima', existingId = null) {
  const modal = document.getElementById('modalEscalaPlantao');
  const title = document.getElementById('modalEscalaTitulo');
  let item = null;
  if (existingId) {
    const list = tipo === 'chiller' ? plantaoState.escalasData.chiller : plantaoState.escalasData.clima;
    item = list.find((e) => Number(e.id) === Number(existingId)) || null;
  }

  document.getElementById('escalaId').value = item ? String(item.id) : '';
  document.getElementById('escalaTipo').value = item ? item.tipo : tipo;
  document.getElementById('escalaEquipeId').value = item?.equipe_id ? String(item.equipe_id) : '';
  document.getElementById('escalaDataInicio').value = item?.data_inicio || '';
  document.getElementById('escalaDataFim').value = item?.data_fim || '';
  document.getElementById('escalaPeriodoLabel').value = item?.periodo_label || '';
  document.getElementById('escalaColaboradoresTexto').value = item?.colaboradores_texto || '';
  document.getElementById('escalaContatoEquipe').value = item?.contato_equipe || '';

  const linkedIds = new Set((item?.colaborador_ids || []).map(Number));
  document.querySelectorAll('.escala-colab-checkbox').forEach((cb) => {
    cb.checked = linkedIds.has(Number(cb.value));
  });

  if (title) {
    title.textContent = item ? 'Editar Escala de Plantão' : 'Nova Escala de Plantão';
  }
  modal.classList.remove('hidden');
}

function openModalEspecial(existingId = null) {
  const modal = document.getElementById('modalPlantaoEspecial');
  const title = document.getElementById('modalEspecialTitulo');
  const item = existingId
    ? plantaoState.escalasData.especial.find((e) => Number(e.id) === Number(existingId)) || null
    : null;

  document.getElementById('especialId').value = item ? String(item.id) : '';
  document.getElementById('especialData').value = item?.data || '';
  document.getElementById('especialHorarioInicio').value = item?.horario_inicio ? item.horario_inicio.slice(0, 5) : '';
  document.getElementById('especialHorarioFim').value = item?.horario_fim ? item.horario_fim.slice(0, 5) : '';
  document.getElementById('especialColaboradorId').value = item?.colaborador_id ? String(item.colaborador_id) : '';
  document.getElementById('especialColaboradorNome').value = item?.colaborador_nome || '';
  document.getElementById('especialObservacao').value = item?.observacao || '';

  if (title) {
    title.textContent = item ? 'Editar Plantão Especial' : 'Novo Plantão Especial';
  }
  modal.classList.remove('hidden');
}

async function handleQuickToggleLancado(colabId) {
  const row = plantaoState.controleRows.find((r) => Number(r.colaborador_id) === Number(colabId));
  if (!row) return;

  const nextLancado = !row.lancado;
  const payload = {
    colaborador_id: row.colaborador_id,
    competencia: plantaoState.competencia,
    cc: row.cc || '',
    total_horas_manual_min: row.total_horas_manual_min,
    total_sobreaviso_manual: row.total_sobreaviso_manual,
    lancado: nextLancado,
    data_lancamento: nextLancado ? (row.data_lancamento || getTodayIso()) : null,
    data_prevista_pagamento: row.data_prevista_pagamento || null,
    observacao: row.observacao || null,
  };

  const res = await apiFetch('?route=plantao&action=controle', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(payload),
  });
  const data = await res?.json();
  if (!res || !res.ok || !data?.success) {
    notify(data?.message || 'Erro ao atualizar lançamento.', 'error');
    return;
  }

  notify(nextLancado ? 'Marcado como lançado.' : 'Marcado como pendente.', 'success');
  await loadControle();
}

function bindPlantaoEvents(root) {
  document.getElementById('tabBtnControleHe')?.addEventListener('click', () => switchTab('controle'));
  document.getElementById('tabBtnEscalaPlantao')?.addEventListener('click', () => switchTab('escala'));

  const reloadDebounced = typeof globalThis.debounce === 'function'
    ? globalThis.debounce(() => loadControle(), 300)
    : () => loadControle();

  document.getElementById('plantaoCompetencia')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoFilterCc')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoFilterStatus')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoSearch')?.addEventListener('input', reloadDebounced);

  document.getElementById('btnExportControleCsv')?.addEventListener('click', () => {
    const csv = buildControleCsvContent(plantaoState.competencia, plantaoState.controleRows);
    triggerCsvDownload(`controle_he_sobreaviso_${plantaoState.competencia || 'ciclo'}.csv`, csv);
  });

  document.getElementById('btnExportEscalaCsv')?.addEventListener('click', () => {
    const csv = buildEscalaPlantaoCsvContent(
      plantaoState.escalasData.clima,
      plantaoState.escalasData.especial,
      plantaoState.escalasData.chiller
    );
    triggerCsvDownload(`escala_plantao_${plantaoState.competencia || getTodayIso()}.csv`, csv);
  });

  document.getElementById('btnFiltrarEscalas')?.addEventListener('click', () => loadEscalas());
  document.getElementById('btnLimparFiltroEscalas')?.addEventListener('click', () => {
    const ini = document.getElementById('escalaFilterInicio');
    const fim = document.getElementById('escalaFilterFim');
    if (ini) ini.value = '';
    if (fim) fim.value = '';
    loadEscalas();
  });

  document.getElementById('btnNovaEscala')?.addEventListener('click', () => openModalEscala('clima'));
  document.getElementById('btnNovoPlantaoEspecial')?.addEventListener('click', () => openModalEspecial());

  document.getElementById('btnCloseModalControle')?.addEventListener('click', () => {
    document.getElementById('modalControleLancamento').classList.add('hidden');
  });
  document.getElementById('btnCancelModalControle')?.addEventListener('click', () => {
    document.getElementById('modalControleLancamento').classList.add('hidden');
  });

  document.getElementById('btnCloseModalEscala')?.addEventListener('click', () => {
    document.getElementById('modalEscalaPlantao').classList.add('hidden');
  });
  document.getElementById('btnCancelModalEscala')?.addEventListener('click', () => {
    document.getElementById('modalEscalaPlantao').classList.add('hidden');
  });

  document.getElementById('btnCloseModalEspecial')?.addEventListener('click', () => {
    document.getElementById('modalPlantaoEspecial').classList.add('hidden');
  });
  document.getElementById('btnCancelModalEspecial')?.addEventListener('click', () => {
    document.getElementById('modalPlantaoEspecial').classList.add('hidden');
  });

  // Auto-preenchimento ao selecionar equipe cadastrada
  document.getElementById('escalaEquipeId')?.addEventListener('change', (e) => {
    const eq = plantaoState.options.equipes.find((item) => String(item.id) === String(e.target.value));
    if (!eq) return;

    const colabTxt = document.getElementById('escalaColaboradoresTexto');
    const contatoInput = document.getElementById('escalaContatoEquipe');
    if (colabTxt && !colabTxt.value.trim()) {
      colabTxt.value = eq.tecnico || eq.nome || '';
    }
    if (contatoInput && !contatoInput.value.trim() && eq.contato) {
      contatoInput.value = eq.contato;
    }

    if (eq.tecnico) {
      const normalizedTeamText = eq.tecnico.toLowerCase();
      document.querySelectorAll('.escala-colab-checkbox').forEach((cb) => {
        const colab = plantaoState.options.colaboradores.find((c) => String(c.id) === String(cb.value));
        if (colab && normalizedTeamText.includes(colab.nome.split(' ')[0].toLowerCase())) {
          cb.checked = true;
        }
      });
    }
  });

  document.getElementById('especialColaboradorId')?.addEventListener('change', (e) => {
    const colab = plantaoState.options.colaboradores.find((c) => String(c.id) === String(e.target.value));
    const nomeInput = document.getElementById('especialColaboradorNome');
    if (colab && nomeInput) {
      nomeInput.value = colab.nome;
    }
  });

  // Delegação de eventos nas tabelas e seções
  root.addEventListener('click', async (e) => {
    const openEscalaBtn = e.target.closest('[data-open-escala]');
    if (openEscalaBtn) {
      openModalEscala(openEscalaBtn.dataset.openEscala || 'clima');
      return;
    }

    const openEspecialBtn = e.target.closest('[data-open-especial]');
    if (openEspecialBtn) {
      openModalEspecial();
      return;
    }

    const btn = e.target.closest('[data-action]');
    if (!btn) return;

    const action = btn.dataset.action;
    if (action === 'edit-controle') {
      openModalControle(btn.dataset.colabId);
    } else if (action === 'toggle-lancado') {
      await handleQuickToggleLancado(btn.dataset.colabId);
    } else if (action === 'edit-escala') {
      openModalEscala(btn.dataset.tipo || 'clima', btn.dataset.id);
    } else if (action === 'delete-escala') {
      if (!confirm('Deseja realmente excluir esta escala?')) return;
      const res = await apiFetch(`?route=plantao&action=escala&id=${encodeURIComponent(btn.dataset.id)}`, { method: 'DELETE' });
      const data = await res?.json();
      if (!res || !res.ok || !data?.success) {
        notify(data?.message || 'Erro ao excluir escala.', 'error');
        return;
      }
      notify('Escala excluída.', 'success');
      await Promise.all([loadEscalas(), loadControle()]);
    } else if (action === 'edit-especial') {
      openModalEspecial(btn.dataset.id);
    } else if (action === 'delete-especial') {
      if (!confirm('Deseja realmente excluir este plantão especial?')) return;
      const res = await apiFetch(`?route=plantao&action=especial&id=${encodeURIComponent(btn.dataset.id)}`, { method: 'DELETE' });
      const data = await res?.json();
      if (!res || !res.ok || !data?.success) {
        notify(data?.message || 'Erro ao excluir plantão especial.', 'error');
        return;
      }
      notify('Plantão especial excluído.', 'success');
      await Promise.all([loadEscalas(), loadControle()]);
    }
  });

  // Submit Controle
  document.getElementById('formControleLancamento')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
      colaborador_id: Number(document.getElementById('ctrlColaboradorId').value),
      competencia: plantaoState.competencia,
      cc: document.getElementById('ctrlCcInput').value.trim(),
      total_horas_manual: document.getElementById('ctrlHorasManual').value.trim() || null,
      total_sobreaviso_manual: document.getElementById('ctrlSobreavisoManual').value.trim() || null,
      lancado: document.getElementById('ctrlLancado').value === '1',
      data_lancamento: document.getElementById('ctrlDataLancamento').value || null,
      data_prevista_pagamento: document.getElementById('ctrlDataPagamento').value || null,
      observacao: document.getElementById('ctrlObservacao').value.trim() || null,
    };

    const res = await apiFetch('?route=plantao&action=controle', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res?.json();
    if (!res || !res.ok || !data?.success) {
      notify(data?.message || 'Erro ao salvar fechamento.', 'error');
      return;
    }

    document.getElementById('modalControleLancamento').classList.add('hidden');
    notify('Fechamento salvo com sucesso.', 'success');
    await loadControle();
  });

  // Submit Escala Clima / Chiller
  document.getElementById('formEscalaPlantao')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('escalaId').value.trim();
    const colaboradorIds = Array.from(document.querySelectorAll('.escala-colab-checkbox:checked'))
      .map((cb) => Number(cb.value));

    const payload = {
      tipo: document.getElementById('escalaTipo').value,
      equipe_id: document.getElementById('escalaEquipeId').value ? Number(document.getElementById('escalaEquipeId').value) : null,
      data_inicio: document.getElementById('escalaDataInicio').value,
      data_fim: document.getElementById('escalaDataFim').value,
      periodo_label: document.getElementById('escalaPeriodoLabel').value.trim() || null,
      colaboradores_texto: document.getElementById('escalaColaboradoresTexto').value.trim(),
      contato_equipe: document.getElementById('escalaContatoEquipe').value.trim() || null,
      colaborador_ids: colaboradorIds,
    };

    const url = id ? `?route=plantao&action=escala&id=${encodeURIComponent(id)}` : '?route=plantao&action=escala';
    const res = await apiFetch(url, {
      method: id ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res?.json();
    if (!res || !res.ok || !data?.success) {
      notify(data?.message || 'Erro ao salvar escala.', 'error');
      return;
    }

    document.getElementById('modalEscalaPlantao').classList.add('hidden');
    notify('Escala salva com sucesso.', 'success');
    await Promise.all([loadEscalas(), loadControle()]);
  });

  // Submit Plantão Especial
  document.getElementById('formPlantaoEspecial')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = document.getElementById('especialId').value.trim();
    const colabIdVal = document.getElementById('especialColaboradorId').value;

    const payload = {
      data: document.getElementById('especialData').value,
      horario_inicio: document.getElementById('especialHorarioInicio').value,
      horario_fim: document.getElementById('especialHorarioFim').value,
      colaborador_id: colabIdVal ? Number(colabIdVal) : null,
      colaborador_nome: document.getElementById('especialColaboradorNome').value.trim(),
      observacao: document.getElementById('especialObservacao').value.trim() || null,
    };

    const url = id ? `?route=plantao&action=especial&id=${encodeURIComponent(id)}` : '?route=plantao&action=especial';
    const res = await apiFetch(url, {
      method: id ? 'PUT' : 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const data = await res?.json();
    if (!res || !res.ok || !data?.success) {
      notify(data?.message || 'Erro ao salvar plantão especial.', 'error');
      return;
    }

    document.getElementById('modalPlantaoEspecial').classList.add('hidden');
    notify('Plantão especial salvo com sucesso.', 'success');
    await Promise.all([loadEscalas(), loadControle()]);
  });
}
