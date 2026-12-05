import { apiFetch, applyRoleVisibility, getUser } from '/public/js/core/auth.js';
import { escapeHtml } from '/public/js/core/utils.js';
import { showToast, confirmDelete } from '/public/js/core/dom.js';
import { iconButtonHtml } from '/public/js/components/button.js?v=2';
import { debounce } from '/public/js/components/infinite-scroll.js';

const PLANTAO_API_BASE = '/app/api/index.php';

let plantaoState = {
  competencia: '',
  tipoCiclo: '16_15',
  activeTab: 'controle',
  controleRows: [],
  escalasData: { clima: [], especial: [], chiller: [] },
  options: { colaboradores: [], equipes: [], centros_de_custo: [] },
};

function isAdminUser() {
  const user = getUser();
  return Boolean(user && user.role === 'admin');
}

function parseHhmmToMinutes(str) {
  const m = String(str ?? '').trim().match(/^(\d{1,4}):([0-5]\d)$/);
  if (!m) return null;
  return (parseInt(m[1], 10) * 60) + parseInt(m[2], 10);
}

function formatMinutesToHhmm(totalMin) {
  const safe = Math.max(0, Math.round(Number(totalMin) || 0));
  const h = String(Math.floor(safe / 60)).padStart(2, '0');
  const m = String(safe % 60).padStart(2, '0');
  return `${h}:${m}`;
}

function buildRowActionsHtml(editAttrs, deleteAttrs, statusConfig = null) {
  const admin = isAdminUser();
  const editHtml = iconButtonHtml('edit', 'Editar', editAttrs);
  const statusHtml = statusConfig
    ? iconButtonHtml(statusConfig.type || 'status', statusConfig.tooltip, statusConfig.attrs, 'right')
    : '';
  const delHtml = admin
    ? iconButtonHtml('delete', 'Excluir', { ...deleteAttrs, 'data-role': 'admin' }, 'right')
    : '';
  return `<div class="flex items-center justify-end gap-1.5">${editHtml}${statusHtml}${delHtml}</div>`;
}

function buildPlantaoUrl(paramsObj) {
  const params = paramsObj instanceof URLSearchParams
    ? paramsObj
    : new URLSearchParams(paramsObj);
  return `${PLANTAO_API_BASE}?${params.toString()}`;
}

async function fetchPlantaoJson(paramsObj, options = {}) {
  const url = typeof paramsObj === 'string' && paramsObj.startsWith(PLANTAO_API_BASE)
    ? paramsObj
    : buildPlantaoUrl(paramsObj);
  const res = await apiFetch(url, options);
  if (!res) {
    throw new Error('Sem resposta do servidor.');
  }
  const data = await res.json().catch(() => null);
  if (!res.ok || !data || !data.success) {
    throw new Error(data?.message || `Erro HTTP ${res.status || 'desconhecido'}`);
  }
  return data;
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

function toIsoDateFromBr(brDate) {
  const m = String(brDate ?? '').trim().match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
  if (!m) return '';
  return `${m[3]}-${m[2]}-${m[1]}`;
}

export function parseEscalaImportText(rawText, defaultYear = new Date().getFullYear()) {
  const result = { clima: [], especial: [], chiller: [] };
  const text = String(rawText ?? '').trim();
  if (!text) return result;

  const explicitYears = Array.from(text.matchAll(/\b\d{2}\/\d{2}\/(\d{4})\b/g)).map((m) => Number(m[1]));
  const minYear = explicitYears.length ? Math.min(...explicitYears) : defaultYear;
  const maxYear = explicitYears.length ? Math.max(...explicitYears) : defaultYear;

  const headerRegex = /(Escala\s+Clima|Plant[aã]o\s+Especial|Escala\s+Chiller)/gi;
  const markers = [];
  let match;
  while ((match = headerRegex.exec(text)) !== null) {
    const rawHeader = match[1].toLowerCase();
    const section = rawHeader.includes('especial')
      ? 'especial'
      : rawHeader.includes('chiller')
        ? 'chiller'
        : 'clima';
    markers.push({ section, start: match.index, end: match.index + match[0].length });
  }

  for (let i = 0; i < markers.length; i++) {
    const current = markers[i];
    const nextStart = i + 1 < markers.length ? markers[i + 1].start : text.length;
    const body = text.slice(current.end, nextStart).trim();

    if (current.section === 'especial') {
      const cleaned = body.replace(/^[\s;|\t]*Data[\s;|\t]*Hor[aá]rio[\s;|\t]*Colaborador[\s;|\t]*/i, '');
      const espRegex = /(\d{2}\/\d{2}(?:\/\d{4})?)[\s;|\t]*(\d{2}:\d{2})h?\s*[-–a]\s*(\d{2}:\d{2})h?/gi;
      const matches = [];
      let m;
      while ((m = espRegex.exec(cleaned)) !== null) {
        matches.push({
          dateStr: m[1],
          hIni: m[2],
          hFim: m[3],
          start: m.index,
          end: m.index + m[0].length,
        });
      }

      let lastMonth = 0;
      let rollingYear = minYear;
      for (let j = 0; j < matches.length; j++) {
        const cur = matches[j];
        const colabEnd = j + 1 < matches.length ? matches[j + 1].start : cleaned.length;
        const colaboradorNome = cleaned.slice(cur.end, colabEnd).replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');

        let isoDate = '';
        if (cur.dateStr.length === 10) {
          isoDate = toIsoDateFromBr(cur.dateStr);
        } else {
          const [dd, mm] = cur.dateStr.split('/');
          const monthNum = Number(mm);
          if (maxYear > minYear) {
            rollingYear = monthNum <= 3 ? maxYear : minYear;
          } else if (lastMonth > 0 && monthNum < lastMonth) {
            rollingYear++;
          }
          lastMonth = monthNum;
          isoDate = `${rollingYear}-${mm}-${dd}`;
        }

        if (isoDate && colaboradorNome) {
          result.especial.push({
            data: isoDate,
            horario_inicio: cur.hIni,
            horario_fim: cur.hFim,
            colaborador_nome: colaboradorNome,
          });
        }
      }
      continue;
    }

    // Escala Clima / Escala Chiller
    const cleaned = body.replace(/^[\s;|\t]*Per[ií]odo[\s;|\t]*Datas[\s;|\t]*Colaboradores[\s;|\t]*Contato(?:\s+Equipe)?[\s;|\t]*/i, '');
    const rangeRegex = /(\d{2}\/\d{2}\/\d{4})\s*a\s*(\d{2}\/\d{2}\/\d{4})/gi;
    const rangeMatches = [];
    let rm;
    while ((rm = rangeRegex.exec(cleaned)) !== null) {
      rangeMatches.push({
        startBr: rm[1],
        endBr: rm[2],
        start: rm.index,
        end: rm.index + rm[0].length,
      });
    }

    let prevSliceEnd = 0;
    for (let j = 0; j < rangeMatches.length; j++) {
      const cur = rangeMatches[j];
      const periodoRaw = cleaned.slice(prevSliceEnd, cur.start).replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');
      const segmentEnd = j + 1 < rangeMatches.length ? rangeMatches[j + 1].start : cleaned.length;
      const tail = cleaned.slice(cur.end, segmentEnd);

      let colaboradoresTexto = '';
      let contatoEquipe = '';
      let consumedLength = tail.length;

      // Caso 1: delimitado por quebra de linha (CSV / TSV)
      const nlMatch = tail.match(/\r?\n/);
      if (nlMatch) {
        const linePart = tail.slice(0, nlMatch.index);
        consumedLength = nlMatch.index + nlMatch[0].length;
        const phoneInLine = linePart.match(/((?:\(?\d{2}\)?\s*)?\d{4,5}-\d{4})\s*$/);
        if (phoneInLine) {
          contatoEquipe = phoneInLine[1].trim();
          colaboradoresTexto = linePart.slice(0, phoneInLine.index).replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');
        } else {
          colaboradoresTexto = linePart.replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');
        }
      } else {
        // Caso 2: colado sem quebra de linha -> telefone delimita o fim da linha
        const phoneMatch = tail.match(/((?:\(?\d{2}\)?\s*)?\d{4,5}-\d{4})/);
        if (phoneMatch) {
          colaboradoresTexto = tail.slice(0, phoneMatch.index).replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');
          contatoEquipe = phoneMatch[1].trim();
          consumedLength = phoneMatch.index + phoneMatch[0].length;
        } else {
          colaboradoresTexto = tail.replace(/^[\s;|\t]+|[\s;|\t]+$/g, '');
        }
      }

      prevSliceEnd = cur.end + consumedLength;

      result[current.section].push({
        tipo: current.section,
        periodo_label: periodoRaw || 'Segunda - Segunda',
        data_inicio: toIsoDateFromBr(cur.startBr),
        data_fim: toIsoDateFromBr(cur.endBr),
        colaboradores_texto: colaboradoresTexto,
        contato_equipe: contatoEquipe || null,
      });
    }
  }

  return result;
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
    'Sobreaviso Próx. Ciclo',
    'H.E. Próx. Ciclo',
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
      r.sobreaviso_calculado_fmt ?? '00:00',
      r.sobreaviso_efetivo_fmt ?? '00:00',
      r.carry_over_sobreaviso ? (r.carry_over_sobreaviso_fmt ?? '00:00') : '00:00',
      r.carry_over_he ? (r.carry_over_he_fmt ?? '00:00') : '00:00',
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
  showToast(message, type);
}

export async function initPlantao() {
  const root = document.getElementById('plantaoRoot');
  if (!root) return;

  plantaoState = {
    competencia: getDefaultCompetencia(),
    tipoCiclo: '16_15',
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
  applyRoleVisibility();

  await Promise.all([loadOptions(), loadControle(), loadEscalas()]);
}

function switchTab(tab) {
  plantaoState.activeTab = tab;
  const tabBtnControle = document.getElementById('tabBtnControleHe');
  const tabBtnEscala = document.getElementById('tabBtnEscalaPlantao');
  const contentControle = document.getElementById('tabContentControleHe');
  const contentEscala = document.getElementById('tabContentEscalaPlantao');
  const btnExpControle = document.getElementById('btnExportControleCsv');
  const btnExpEscala = document.getElementById('btnExportEscalaXlsx');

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
  try {
    const data = await fetchPlantaoJson({ route: 'plantao', action: 'opcoes' });
    plantaoState.options = {
      colaboradores: Array.isArray(data.colaboradores) ? data.colaboradores : [],
      equipes: Array.isArray(data.equipes) ? data.equipes : [],
      centros_de_custo: Array.isArray(data.centros_de_custo) ? data.centros_de_custo : [],
    };
    populateSelectOptions();
  } catch (err) {
    console.warn('[plantao] Erro ao carregar opções:', err);
  }
}

function populateSelectOptions() {
  const ccFilter = document.getElementById('plantaoFilterCc');
  const ccDatalist = document.getElementById('ctrlCcDatalist');
  const ccs = plantaoState.options.centros_de_custo;

  if (ccFilter) {
    const current = ccFilter.value;
    ccFilter.innerHTML = '<option value="">Todos os CCs</option>' +
      ccs.map((cc) => `<option value="${escapeHtml(cc)}">${escapeHtml(cc)}</option>`).join('');
    ccFilter.value = current;
  }

  if (ccDatalist) {
    ccDatalist.innerHTML = ccs.map((cc) => `<option value="${escapeHtml(cc)}"></option>`).join('');
  }

  const equipeSelect = document.getElementById('escalaEquipeId');
  if (equipeSelect) {
    equipeSelect.innerHTML = '<option value="">Preenchimento manual</option>' +
      plantaoState.options.equipes.map((eq) => {
        const label = eq.tecnico ? `${eq.nome} (${eq.tecnico})` : eq.nome;
        return `<option value="${escapeHtml(eq.id)}">${escapeHtml(label)}</option>`;
      }).join('');
  }

  const checklist = document.getElementById('escalaColaboradoresChecklist');
  if (checklist) {
    checklist.innerHTML = plantaoState.options.colaboradores.map((c) => `
      <label class="flex items-center gap-2 px-2 py-1 rounded hover:bg-slate-100 cursor-pointer">
        <input type="checkbox" value="${escapeHtml(c.id)}" class="escala-colab-checkbox rounded border-slate-300" />
        <span class="truncate">${escapeHtml(c.nome)}${c.cc ? ` <span class="text-slate-400">(${escapeHtml(c.cc)})</span>` : ''}</span>
      </label>
    `).join('');
  }

  const espSelect = document.getElementById('especialColaboradorId');
  if (espSelect) {
    espSelect.innerHTML = '<option value="">Informar nome manualmente</option>' +
      plantaoState.options.colaboradores.map((c) => `<option value="${escapeHtml(c.id)}">${escapeHtml(c.nome)}</option>`).join('');
  }
}

export async function loadControle() {
  const compInput = document.getElementById('plantaoCompetencia');
  const tipoCicloSelect = document.getElementById('plantaoTipoCiclo');
  const customIniInput = document.getElementById('plantaoDataInicio');
  const customFimInput = document.getElementById('plantaoDataFim');
  const searchInput = document.getElementById('plantaoSearch');
  const ccSelect = document.getElementById('plantaoFilterCc');
  const statusSelect = document.getElementById('plantaoFilterStatus');

  const competencia = compInput?.value || plantaoState.competencia || getDefaultCompetencia();
  const tipoCiclo = tipoCicloSelect?.value || plantaoState.tipoCiclo || '16_15';
  plantaoState.competencia = competencia;
  plantaoState.tipoCiclo = tipoCiclo;

  const customWrap = document.getElementById('plantaoCustomDatesWrap');
  if (customWrap) {
    customWrap.classList.toggle('hidden', tipoCiclo !== 'custom');
  }

  if (tipoCiclo === 'custom' && (!customIniInput?.value || !customFimInput?.value)) {
    return;
  }

  const params = new URLSearchParams({
    route: 'plantao',
    action: 'controle',
    competencia,
    tipo_ciclo: tipoCiclo,
  });
  if (tipoCiclo === 'custom') {
    params.set('data_inicio', customIniInput.value);
    params.set('data_fim', customFimInput.value);
  }
  if (searchInput?.value?.trim()) params.set('busca', searchInput.value.trim());
  if (ccSelect?.value) params.set('cc', ccSelect.value);
  if (statusSelect?.value) params.set('status_lancamento', statusSelect.value);

  try {
    const data = await fetchPlantaoJson(params);
    plantaoState.controleRows = Array.isArray(data.dados) ? data.dados : [];
    if (Array.isArray(data.centros_de_custo)) {
      plantaoState.options.centros_de_custo = data.centros_de_custo;
      populateSelectOptions();
    }

    if (data.periodo?.inicio && customIniInput && tipoCiclo !== 'custom') {
      customIniInput.value = data.periodo.inicio;
    }
    if (data.periodo?.fim && customFimInput && tipoCiclo !== 'custom') {
      customFimInput.value = data.periodo.fim;
    }

    renderControleKpis(data.kpis || {}, data.periodo || {});
    renderControleTable(plantaoState.controleRows);
  } catch (err) {
    const badge = document.getElementById('plantaoSummaryBadge');
    if (badge) badge.textContent = 'Erro ao carregar';
    const tbody = document.getElementById('tbodyControleHe');
    if (tbody) {
      tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-red-600">${escapeHtml(err.message || 'Erro ao carregar controle de H.E. e sobreaviso.')}</td></tr>`;
    }
    notify(err.message || 'Erro ao carregar controle.', 'error');
  }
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
  setTxt('kpiTotalSobreaviso', kpis.sobreaviso_total_fmt ?? '00:00');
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
    const hasManualSb = r.total_sobreaviso_manual_min !== null && r.total_sobreaviso_manual_min !== undefined;
    const statusBadgeClass = r.lancado
      ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'
      : 'bg-amber-100 text-amber-800 hover:bg-amber-200';
    const statusLabel = r.lancado ? 'Lançado' : 'Pendente';

    const heNotes = [];
    if ((r.he_anterior_min || 0) > 0) heNotes.push(`+${escapeHtml(r.he_anterior_fmt)} ant.`);
    if (hasManualHe) heNotes.push(`Auto: ${escapeHtml(r.he_calculada_fmt)}`);
    if (r.carry_over_he && (r.carry_over_he_min || 0) > 0) heNotes.push(`Próx: ${escapeHtml(r.carry_over_he_fmt)}`);

    const sbNotes = [];
    if ((r.sobreaviso_anterior_min || 0) > 0) sbNotes.push(`+${escapeHtml(r.sobreaviso_anterior_fmt)} ant.`);
    if (hasManualSb) sbNotes.push(`Auto: ${escapeHtml(r.sobreaviso_calculado_fmt)}`);
    if (r.carry_over_sobreaviso && (r.carry_over_sobreaviso_min || 0) > 0) sbNotes.push(`Próx: ${escapeHtml(r.carry_over_sobreaviso_fmt)}`);

    return `
      <tr class="plantao-tr-row hover:bg-slate-50 transition">
        <td class="px-4 py-3">
          <div class="font-semibold text-slate-900">${escapeHtml(r.nome)}</div>
          <div class="text-xs text-slate-500 plantao-muted">Mat: ${escapeHtml(r.matricula || '-')}${r.funcao ? ` • ${escapeHtml(r.funcao)}` : ''}</div>
        </td>
        <td class="px-3 py-3">
          ${r.cc ? `<span class="inline-block px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-medium plantao-bg-box">${escapeHtml(r.cc)}</span>` : '<span class="text-slate-400 text-xs">Sem CC</span>'}
        </td>
        <td class="px-3 py-3 text-right font-mono">
          <div class="font-semibold text-slate-900">${escapeHtml(r.total_horas_efetivo_fmt || '00:00')}</div>
          ${heNotes.length ? `<div class="text-[11px] text-indigo-600">${heNotes.join(' • ')}</div>` : ''}
        </td>
        <td class="px-3 py-3 text-right font-mono">
          <div class="font-semibold text-slate-900">${escapeHtml(r.sobreaviso_efetivo_fmt || '00:00')}</div>
          ${sbNotes.length ? `<div class="text-[11px] text-indigo-600">${sbNotes.join(' • ')}</div>` : ''}
        </td>
        <td class="px-3 py-3 text-center">
          <button type="button" data-action="toggle-lancado" data-colab-id="${escapeHtml(r.colaborador_id)}"
            data-role="admin coordenador gerente administrativo"
            title="Clique para alternar Pendente / Lançado"
            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold transition cursor-pointer ${statusBadgeClass}">
            ${statusLabel}
          </button>
        </td>
        <td class="px-3 py-3 text-xs text-slate-700">${r.data_lancamento ? escapeHtml(formatDateBr(r.data_lancamento)) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-3 py-3 text-xs text-slate-700">${r.data_prevista_pagamento ? escapeHtml(formatDateBr(r.data_prevista_pagamento)) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-3 py-3 text-xs text-slate-600 max-w-[200px] truncate" title="${escapeHtml(r.observacao || '')}">${r.observacao ? escapeHtml(r.observacao) : '<span class="text-slate-400">-</span>'}</td>
        <td class="px-4 py-3 text-right whitespace-nowrap">
          ${buildRowActionsHtml(
            { 'data-action': 'edit-controle', 'data-colab-id': r.colaborador_id, 'data-role': 'admin coordenador gerente administrativo' },
            { 'data-action': 'delete-controle', 'data-colab-id': r.colaborador_id, 'data-colab-nome': r.nome },
            {
              type: r.lancado ? 'unlaunch' : 'launch',
              tooltip: r.lancado ? 'Desmarcar lançamento' : 'Marcar como lançado',
              attrs: { 'data-action': 'toggle-lancado', 'data-colab-id': r.colaborador_id, 'data-role': 'admin coordenador gerente administrativo' },
            }
          )}
        </td>
      </tr>
    `;
  }).join('');

  applyRoleVisibility();
}

export async function loadEscalas() {
  const inicio = document.getElementById('escalaFilterInicio')?.value || '';
  const fim = document.getElementById('escalaFilterFim')?.value || '';

  const params = new URLSearchParams({ route: 'plantao', action: 'escalas' });
  if (inicio) params.set('data_inicio', inicio);
  if (fim) params.set('data_fim', fim);

  try {
    const data = await fetchPlantaoJson(params);
    plantaoState.escalasData = {
      clima: Array.isArray(data.clima) ? data.clima : [],
      especial: Array.isArray(data.especial) ? data.especial : [],
      chiller: Array.isArray(data.chiller) ? data.chiller : [],
    };

    renderEscalasSection('tbodyEscalaClima', plantaoState.escalasData.clima, 'Nenhuma escala Clima cadastrada.');
    renderPlantaoEspecialSection(plantaoState.escalasData.especial);
    renderEscalasSection('tbodyEscalaChiller', plantaoState.escalasData.chiller, 'Nenhuma escala Chiller cadastrada.');
  } catch (err) {
    const msg = escapeHtml(err.message || 'Erro ao carregar escalas.');
    ['tbodyEscalaClima', 'tbodyPlantaoEspecial', 'tbodyEscalaChiller'].forEach((id) => {
      const tbody = document.getElementById(id);
      if (tbody) tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-6 text-center text-red-600">${msg}</td></tr>`;
    });
    notify(err.message || 'Erro ao carregar escalas.', 'error');
  }
}

function renderEscalasSection(tbodyId, rows, emptyMessage) {
  const tbody = document.getElementById(tbodyId);
  if (!tbody) return;

  if (!rows.length) {
    tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400">${escapeHtml(emptyMessage)}</td></tr>`;
    return;
  }

  tbody.innerHTML = rows.map((r) => `
    <tr class="plantao-tr-row hover:bg-slate-50 transition">
      <td class="px-4 py-3 font-medium text-slate-800">${escapeHtml(r.periodo_label)}</td>
      <td class="px-4 py-3 text-slate-700 whitespace-nowrap">${escapeHtml(formatDateBr(r.data_inicio))} a ${escapeHtml(formatDateBr(r.data_fim))}</td>
      <td class="px-4 py-3 font-semibold text-slate-900">${escapeHtml(r.colaboradores_texto)}</td>
      <td class="px-4 py-3 text-slate-700">${escapeHtml(r.contato_equipe || '-')}</td>
      <td class="px-4 py-3 text-right whitespace-nowrap">
        ${buildRowActionsHtml(
          { 'data-action': 'edit-escala', 'data-id': r.id, 'data-tipo': r.tipo, 'data-role': 'admin coordenador gerente administrativo' },
          { 'data-action': 'delete-escala', 'data-id': r.id, 'data-label': r.colaboradores_texto || 'escala' }
        )}
      </td>
    </tr>
  `).join('');

  applyRoleVisibility();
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
      <td class="px-4 py-3 font-semibold text-slate-900">${escapeHtml(formatShortDateBr(r.data))}</td>
      <td class="px-4 py-3 text-slate-700 whitespace-nowrap">${escapeHtml(formatTimeH(r.horario_inicio))} - ${escapeHtml(formatTimeH(r.horario_fim))}</td>
      <td class="px-4 py-3 font-semibold text-slate-900">${escapeHtml(r.colaborador_nome)}</td>
      <td class="px-4 py-3 text-xs text-slate-600">${escapeHtml(r.observacao || '-')}</td>
      <td class="px-4 py-3 text-right whitespace-nowrap">
        ${buildRowActionsHtml(
          { 'data-action': 'edit-especial', 'data-id': r.id, 'data-role': 'admin coordenador gerente administrativo' },
          { 'data-action': 'delete-especial', 'data-id': r.id, 'data-label': r.colaborador_nome || 'plantão especial' }
        )}
      </td>
    </tr>
  `).join('');

  applyRoleVisibility();
}

function suggestCarryOverDifference(autoMin, manualValue, carryInputEl) {
  if (!carryInputEl) return;
  const trimmed = String(manualValue ?? '').trim();
  const manualMin = trimmed === '' ? autoMin : parseHhmmToMinutes(trimmed);
  if (manualMin === null) return;
  const diff = Math.max(0, (Number(autoMin) || 0) - manualMin);
  carryInputEl.value = formatMinutesToHhmm(diff);
}

function openModalControle(colabId) {
  const row = plantaoState.controleRows.find((r) => Number(r.colaborador_id) === Number(colabId));
  if (!row) return;

  document.getElementById('ctrlColaboradorId').value = String(row.colaborador_id);
  document.getElementById('ctrlColabNome').textContent = `${row.nome} (${row.matricula || 'Sem matrícula'})`;
  document.getElementById('ctrlAutoRef').textContent =
    `Automático: H.E. = ${row.he_calculada_fmt || '00:00'} | Sobreaviso = ${row.sobreaviso_calculado_fmt || '00:00'}`;
  document.getElementById('ctrlCcInput').value = row.cc || '';
  document.getElementById('ctrlLancado').value = row.lancado ? '1' : '0';
  document.getElementById('ctrlHorasManual').value = row.total_horas_manual_fmt || '';
  document.getElementById('ctrlSobreavisoManual').value = row.total_sobreaviso_manual_fmt || '';

  const carrySbCheck = document.getElementById('ctrlCarryOverSobreavisoCheck');
  const carrySbBox = document.getElementById('ctrlCarryOverSobreavisoBox');
  const carrySbHoras = document.getElementById('ctrlCarryOverSobreavisoHoras');
  carrySbCheck.checked = Boolean(row.carry_over_sobreaviso);
  carrySbBox.classList.toggle('hidden', !carrySbCheck.checked);
  carrySbHoras.value = row.carry_over_sobreaviso ? (row.carry_over_sobreaviso_fmt || '00:00') : '';

  const carryHeCheck = document.getElementById('ctrlCarryOverHeCheck');
  const carryHeBox = document.getElementById('ctrlCarryOverHeBox');
  const carryHeHoras = document.getElementById('ctrlCarryOverHeHoras');
  carryHeCheck.checked = Boolean(row.carry_over_he);
  carryHeBox.classList.toggle('hidden', !carryHeCheck.checked);
  carryHeHoras.value = row.carry_over_he ? (row.carry_over_he_fmt || '00:00') : '';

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
    total_sobreaviso_manual_min: row.total_sobreaviso_manual_min,
    carry_over_sobreaviso: Boolean(row.carry_over_sobreaviso),
    carry_over_sobreaviso_min: row.carry_over_sobreaviso_min ?? 0,
    carry_over_he: Boolean(row.carry_over_he),
    carry_over_he_min: row.carry_over_he_min ?? 0,
    lancado: nextLancado,
    data_lancamento: nextLancado ? (row.data_lancamento || getTodayIso()) : null,
    data_prevista_pagamento: row.data_prevista_pagamento || null,
    observacao: row.observacao || null,
  };

  try {
    await fetchPlantaoJson({ route: 'plantao', action: 'controle' }, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    notify(nextLancado ? 'Marcado como lançado.' : 'Marcado como pendente.', 'success');
    await loadControle();
  } catch (err) {
    notify(err.message || 'Erro ao atualizar lançamento.', 'error');
  }
}

function bindPlantaoEvents(root) {
  document.getElementById('tabBtnControleHe')?.addEventListener('click', () => switchTab('controle'));
  document.getElementById('tabBtnEscalaPlantao')?.addEventListener('click', () => switchTab('escala'));

  const reloadDebounced = debounce(() => loadControle(), 300);

  document.getElementById('plantaoCompetencia')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoTipoCiclo')?.addEventListener('change', (e) => {
    const isCustom = e.target.value === 'custom';
    document.getElementById('plantaoCustomDatesWrap')?.classList.toggle('hidden', !isCustom);
    loadControle();
  });
  document.getElementById('plantaoDataInicio')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoDataFim')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoFilterCc')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoFilterStatus')?.addEventListener('change', () => loadControle());
  document.getElementById('plantaoSearch')?.addEventListener('input', reloadDebounced);

  // Carry-over checkbox & cálculo automático de sobra
  document.getElementById('ctrlCarryOverSobreavisoCheck')?.addEventListener('change', (e) => {
    const checked = e.target.checked;
    const box = document.getElementById('ctrlCarryOverSobreavisoBox');
    const horasInput = document.getElementById('ctrlCarryOverSobreavisoHoras');
    box?.classList.toggle('hidden', !checked);
    if (checked && horasInput && !horasInput.value.trim()) {
      const colabId = document.getElementById('ctrlColaboradorId')?.value;
      const row = plantaoState.controleRows.find((r) => String(r.colaborador_id) === String(colabId));
      const manualVal = document.getElementById('ctrlSobreavisoManual')?.value;
      suggestCarryOverDifference(row?.sobreaviso_calculado_min ?? 0, manualVal, horasInput);
    }
  });

  document.getElementById('ctrlSobreavisoManual')?.addEventListener('input', (e) => {
    const check = document.getElementById('ctrlCarryOverSobreavisoCheck');
    const horasInput = document.getElementById('ctrlCarryOverSobreavisoHoras');
    if (check?.checked && horasInput) {
      const colabId = document.getElementById('ctrlColaboradorId')?.value;
      const row = plantaoState.controleRows.find((r) => String(r.colaborador_id) === String(colabId));
      suggestCarryOverDifference(row?.sobreaviso_calculado_min ?? 0, e.target.value, horasInput);
    }
  });

  document.getElementById('ctrlCarryOverHeCheck')?.addEventListener('change', (e) => {
    const checked = e.target.checked;
    const box = document.getElementById('ctrlCarryOverHeBox');
    const horasInput = document.getElementById('ctrlCarryOverHeHoras');
    box?.classList.toggle('hidden', !checked);
    if (checked && horasInput && !horasInput.value.trim()) {
      const colabId = document.getElementById('ctrlColaboradorId')?.value;
      const row = plantaoState.controleRows.find((r) => String(r.colaborador_id) === String(colabId));
      const manualVal = document.getElementById('ctrlHorasManual')?.value;
      suggestCarryOverDifference(row?.he_calculada_min ?? 0, manualVal, horasInput);
    }
  });

  document.getElementById('ctrlHorasManual')?.addEventListener('input', (e) => {
    const check = document.getElementById('ctrlCarryOverHeCheck');
    const horasInput = document.getElementById('ctrlCarryOverHeHoras');
    if (check?.checked && horasInput) {
      const colabId = document.getElementById('ctrlColaboradorId')?.value;
      const row = plantaoState.controleRows.find((r) => String(r.colaborador_id) === String(colabId));
      suggestCarryOverDifference(row?.he_calculada_min ?? 0, e.target.value, horasInput);
    }
  });

  document.getElementById('btnExportControleCsv')?.addEventListener('click', () => {
    const csv = buildControleCsvContent(plantaoState.competencia, plantaoState.controleRows);
    triggerCsvDownload(`controle_he_sobreaviso_${plantaoState.competencia || 'ciclo'}.csv`, csv);
  });

  document.getElementById('btnExportEscalaXlsx')?.addEventListener('click', async () => {
    const inicio = document.getElementById('escalaFilterInicio')?.value || '';
    const fim = document.getElementById('escalaFilterFim')?.value || '';
    const params = new URLSearchParams({ route: 'plantao', action: 'export-escalas-xlsx' });
    if (inicio) params.set('data_inicio', inicio);
    if (fim) params.set('data_fim', fim);

    try {
      notify('Gerando planilha Excel...', 'loading');
      const res = await apiFetch(buildPlantaoUrl(params));
      if (!res || !res.ok) {
        const errJson = await res?.json().catch(() => null);
        notify(errJson?.message || 'Erro ao exportar planilha Excel.', 'error');
        return;
      }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = `escala_plantao_${plantaoState.competencia || getTodayIso()}.xlsx`;
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      URL.revokeObjectURL(url);
      notify('Planilha Excel gerada com sucesso.', 'success');
    } catch (err) {
      notify(err.message || 'Erro ao exportar planilha Excel.', 'error');
    }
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

  const updateImportPreview = () => {
    const raw = document.getElementById('importEscalaTexto')?.value || '';
    const previewEl = document.getElementById('importEscalaPreview');
    if (!previewEl) return;
    if (!raw.trim()) {
      previewEl.textContent = 'Cole ou carregue uma tabela para visualizar os itens detectados.';
      return;
    }
    const parsed = parseEscalaImportText(raw);
    previewEl.textContent = `Detectados: ${parsed.clima.length} Escala Clima, ${parsed.especial.length} Plantão Especial, ${parsed.chiller.length} Escala Chiller.`;
  };

  document.getElementById('btnImportarEscala')?.addEventListener('click', () => {
    const txt = document.getElementById('importEscalaTexto');
    const fileInput = document.getElementById('importEscalaFile');
    if (txt) txt.value = '';
    if (fileInput) fileInput.value = '';
    updateImportPreview();
    document.getElementById('modalImportarEscala')?.classList.remove('hidden');
  });
  document.getElementById('btnCloseModalImportarEscala')?.addEventListener('click', () => {
    document.getElementById('modalImportarEscala')?.classList.add('hidden');
  });
  document.getElementById('btnCancelModalImportarEscala')?.addEventListener('click', () => {
    document.getElementById('modalImportarEscala')?.classList.add('hidden');
  });
  document.getElementById('importEscalaTexto')?.addEventListener('input', updateImportPreview);
  document.getElementById('importEscalaFile')?.addEventListener('change', async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const content = await file.text();
    const txt = document.getElementById('importEscalaTexto');
    if (txt) txt.value = content;
    updateImportPreview();
  });
  document.getElementById('formImportarEscala')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const raw = document.getElementById('importEscalaTexto')?.value || '';
    const parsed = parseEscalaImportText(raw);
    const total = parsed.clima.length + parsed.especial.length + parsed.chiller.length;
    if (total === 0) {
      notify('Nenhuma escala válida encontrada no texto informado.', 'error');
      return;
    }
    try {
      const data = await fetchPlantaoJson({ route: 'plantao', action: 'importar-escalas' }, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(parsed),
      });
      document.getElementById('modalImportarEscala')?.classList.add('hidden');
      notify(
        `Importação concluída: ${data.escalas_inseridas ?? 0} escala(s) e ${data.especiais_inseridos ?? 0} especial(is) adicionado(s).`,
        'success'
      );
      await Promise.all([loadEscalas(), loadControle()]);
    } catch (err) {
      notify(err.message || 'Erro ao importar escalas.', 'error');
    }
  });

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

  const syncCheckboxesFromText = (sourceText) => {
    if (!sourceText) return;
    const norm = String(sourceText).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const tokens = norm.split(/\s*[\/,+&]+\s*|\s+-\s+|\s+e\s+/i).map((t) => t.trim()).filter(Boolean);
    document.querySelectorAll('.escala-colab-checkbox').forEach((cb) => {
      const colab = plantaoState.options.colaboradores.find((c) => String(c.id) === String(cb.value));
      if (!colab) return;
      const colabNorm = String(colab.nome || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
      const colabWords = colabNorm.split(/\s+/).filter(Boolean);
      const matched = tokens.some((tok) => {
        const tokWords = tok.split(/\s+/).filter(Boolean);
        return tokWords.length >= 2
          ? tokWords.every((w) => colabWords.includes(w))
          : tokWords.length === 1 && colabWords.includes(tokWords[0]);
      });
      if (matched) cb.checked = true;
    });
  };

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
    syncCheckboxesFromText(eq.tecnico || colabTxt?.value || '');
  });

  document.getElementById('escalaColaboradoresTexto')?.addEventListener('blur', (e) => {
    syncCheckboxesFromText(e.target.value);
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
    } else if (action === 'delete-controle') {
      if (!isAdminUser()) {
        notify('Apenas administradores podem excluir registros.', 'error');
        return;
      }
      const ok = await confirmDelete(
        'Excluir linha do controle',
        'Deseja remover deste ciclo o colaborador',
        btn.dataset.colabNome || 'selecionado'
      );
      if (!ok) return;
      try {
        await fetchPlantaoJson({
          route: 'plantao',
          action: 'controle',
          colaborador_id: btn.dataset.colabId,
          competencia: plantaoState.competencia,
        }, { method: 'DELETE' });
        notify('Linha removida do ciclo.', 'success');
        await loadControle();
      } catch (err) {
        notify(err.message || 'Erro ao remover linha.', 'error');
      }
    } else if (action === 'edit-escala') {
      openModalEscala(btn.dataset.tipo || 'clima', btn.dataset.id);
    } else if (action === 'delete-escala') {
      if (!isAdminUser()) {
        notify('Apenas administradores podem excluir escalas.', 'error');
        return;
      }
      const ok = await confirmDelete('Excluir escala', 'Deseja realmente excluir esta escala de', btn.dataset.label || 'plantão');
      if (!ok) return;
      try {
        await fetchPlantaoJson({ route: 'plantao', action: 'escala', id: btn.dataset.id }, { method: 'DELETE' });
        notify('Escala excluída.', 'success');
        await Promise.all([loadEscalas(), loadControle()]);
      } catch (err) {
        notify(err.message || 'Erro ao excluir escala.', 'error');
      }
    } else if (action === 'edit-especial') {
      openModalEspecial(btn.dataset.id);
    } else if (action === 'delete-especial') {
      if (!isAdminUser()) {
        notify('Apenas administradores podem excluir plantões.', 'error');
        return;
      }
      const ok = await confirmDelete('Excluir plantão especial', 'Deseja realmente excluir o plantão de', btn.dataset.label || 'plantonista');
      if (!ok) return;
      try {
        await fetchPlantaoJson({ route: 'plantao', action: 'especial', id: btn.dataset.id }, { method: 'DELETE' });
        notify('Plantão especial excluído.', 'success');
        await Promise.all([loadEscalas(), loadControle()]);
      } catch (err) {
        notify(err.message || 'Erro ao excluir plantão especial.', 'error');
      }
    }
  });

  // Submit Controle
  document.getElementById('formControleLancamento')?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const carrySbChecked = Boolean(document.getElementById('ctrlCarryOverSobreavisoCheck')?.checked);
    const carryHeChecked = Boolean(document.getElementById('ctrlCarryOverHeCheck')?.checked);

    const payload = {
      colaborador_id: Number(document.getElementById('ctrlColaboradorId').value),
      competencia: plantaoState.competencia,
      cc: document.getElementById('ctrlCcInput').value.trim(),
      total_horas_manual: document.getElementById('ctrlHorasManual').value.trim() || null,
      total_sobreaviso_manual: document.getElementById('ctrlSobreavisoManual').value.trim() || null,
      carry_over_sobreaviso: carrySbChecked,
      carry_over_sobreaviso_horas: carrySbChecked
        ? (document.getElementById('ctrlCarryOverSobreavisoHoras').value.trim() || '00:00')
        : null,
      carry_over_he: carryHeChecked,
      carry_over_he_horas: carryHeChecked
        ? (document.getElementById('ctrlCarryOverHeHoras').value.trim() || '00:00')
        : null,
      lancado: document.getElementById('ctrlLancado').value === '1',
      data_lancamento: document.getElementById('ctrlDataLancamento').value || null,
      data_prevista_pagamento: document.getElementById('ctrlDataPagamento').value || null,
      observacao: document.getElementById('ctrlObservacao').value.trim() || null,
    };

    try {
      await fetchPlantaoJson({ route: 'plantao', action: 'controle' }, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      document.getElementById('modalControleLancamento').classList.add('hidden');
      notify('Fechamento salvo com sucesso.', 'success');
      await loadControle();
    } catch (err) {
      notify(err.message || 'Erro ao salvar fechamento.', 'error');
    }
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

    const query = id ? { route: 'plantao', action: 'escala', id } : { route: 'plantao', action: 'escala' };
    try {
      await fetchPlantaoJson(query, {
        method: id ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      document.getElementById('modalEscalaPlantao').classList.add('hidden');
      notify('Escala salva com sucesso.', 'success');
      await Promise.all([loadEscalas(), loadControle()]);
    } catch (err) {
      notify(err.message || 'Erro ao salvar escala.', 'error');
    }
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

    const query = id ? { route: 'plantao', action: 'especial', id } : { route: 'plantao', action: 'especial' };
    try {
      await fetchPlantaoJson(query, {
        method: id ? 'PUT' : 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      });
      document.getElementById('modalPlantaoEspecial').classList.add('hidden');
      notify('Plantão especial salvo com sucesso.', 'success');
      await Promise.all([loadEscalas(), loadControle()]);
    } catch (err) {
      notify(err.message || 'Erro ao salvar plantão especial.', 'error');
    }
  });
}
