import { describe, it, expect, beforeEach } from 'bun:test';
import fs from 'fs';
import path from 'path';

describe('Plantão & Controle de H.E. / Sobreaviso (#/plantao)', () => {
  const indexHtmlPath = path.resolve(__dirname, '../index.html');
  const viewHtmlPath = path.resolve(__dirname, '../app/Views/plantao/index.html');
  const routerJsPath = path.resolve(__dirname, '../public/js/router.js');
  const plantaoUiJsPath = path.resolve(__dirname, '../public/js/plantao/plantao-ui.js');
  const defaultCssPath = path.resolve(__dirname, '../public/css/default.css');

  it('index.html contains #plantaoLink inside #toolsSubmenu with allowed roles', () => {
    const html = fs.readFileSync(indexHtmlPath, 'utf-8');
    expect(html).toContain('id="plantaoLink"');
    expect(html).toContain('href="#/plantao"');
    expect(html).toContain('Plantão &amp; H.E.');
    const linkMatch = html.match(/<a[^>]*id="plantaoLink"[^>]*>/s);
    expect(linkMatch).toBeTruthy();
    expect(linkMatch[0]).toContain('data-role="admin coordenador gerente administrativo"');
  });

  it('router.js registers route and initializer for #/plantao', () => {
    const routerJs = fs.readFileSync(routerJsPath, 'utf-8');
    expect(routerJs).toContain('initPlantao');
    expect(routerJs).toContain('#/plantao');
    expect(routerJs).toContain('/app/Views/plantao/index.html');
  });

  it('app/Views/plantao/index.html exists with 2 tabs, modals, data-roles, and zero dark:* or inline handlers', () => {
    const view = fs.readFileSync(viewHtmlPath, 'utf-8');

    // Header and summary
    expect(view).toContain('id="plantaoSummaryBadge"');

    // Tabs
    expect(view).toContain('id="tabBtnControleHe"');
    expect(view).toContain('id="tabBtnEscalaPlantao"');
    expect(view).toContain('id="tabContentControleHe"');
    expect(view).toContain('id="tabContentEscalaPlantao"');

    // Aba 1: Controle H.E. & Sobreaviso
    expect(view).toContain('id="plantaoCompetencia"');
    expect(view).toContain('id="plantaoTipoCiclo"');
    expect(view).toContain('id="plantaoDataInicio"');
    expect(view).toContain('id="plantaoDataFim"');
    expect(view).toContain('id="plantaoCycleBadge"');
    expect(view).toContain('id="plantaoFilterCc"');
    expect(view).toContain('id="plantaoFilterStatus"');
    expect(view).toContain('id="plantaoSearch"');
    expect(view).toContain('id="tbodyControleHe"');
    expect(view).toContain('id="btnExportControleCsv"');

    // Modais Carry-Over
    expect(view).toContain('id="ctrlCarryOverSobreavisoCheck"');
    expect(view).toContain('id="ctrlCarryOverSobreavisoBox"');
    expect(view).toContain('id="ctrlCarryOverSobreavisoHoras"');
    expect(view).toContain('id="ctrlCarryOverHeCheck"');
    expect(view).toContain('id="ctrlCarryOverHeBox"');
    expect(view).toContain('id="ctrlCarryOverHeHoras"');

    // Aba 2: Escala Clima, Plantão Especial, Escala Chiller
    expect(view).toContain('id="tbodyEscalaClima"');
    expect(view).toContain('id="tbodyPlantaoEspecial"');
    expect(view).toContain('id="tbodyEscalaChiller"');
    expect(view).toContain('id="btnNovaEscala"');
    expect(view).toContain('id="btnNovoPlantaoEspecial"');
    expect(view).toContain('id="btnExportEscalaXlsx"');
    expect(view).toContain('Exportar Excel Escalas');

    // Modals
    expect(view).toContain('id="modalControleLancamento"');
    expect(view).toContain('id="modalEscalaPlantao"');
    expect(view).toContain('id="modalPlantaoEspecial"');

    // Dark Mode & Security Rules (AGENTS.md)
    expect(view).not.toMatch(/\bdark:[a-zA-Z0-9_-]+/);
    expect(view).not.toMatch(/\bon(click|input|change|submit)=/i);
  });

  it('default.css includes dark mode overrides for plantao classes', () => {
    const css = fs.readFileSync(defaultCssPath, 'utf-8');
    expect(css).toContain('.dark .plantao-card');
    expect(css).toContain('.dark .plantao-table');
  });

  it('plantao-ui.js builds exact 3-section consolidated CSV matching required template', async () => {
    const mod = await import(plantaoUiJsPath);
    expect(typeof mod.initPlantao).toBe('function');
    expect(typeof mod.buildEscalaPlantaoCsvContent).toBe('function');

    const csv = mod.buildEscalaPlantaoCsvContent(
      [
        {
          periodo_label: 'Segunda - Segunda',
          data_inicio: '2026-11-23',
          data_fim: '2026-11-30',
          colaboradores_texto: 'José Agnaldo / Vinícius',
          contato_equipe: '11 99429-9597',
        },
      ],
      [
        {
          data: '2026-12-24',
          horario_inicio: '17:49:00',
          horario_fim: '23:59:00',
          colaborador_nome: 'Raphael',
        },
      ],
      [
        {
          periodo_label: 'Sexta - Segunda',
          data_inicio: '2026-11-27',
          data_fim: '2026-11-30',
          colaboradores_texto: 'Leander / Roberto',
          contato_equipe: '11 97615-7803',
        },
      ]
    );

    expect(csv.startsWith('\uFEFF')).toBe(true);
    const plain = csv.replace(/^\uFEFF/, '');
    const lines = plain.split(/\r?\n/);

    expect(lines).toEqual([
      'Escala Clima',
      'Período;Datas;Colaboradores;Contato Equipe',
      'Segunda - Segunda;23/11/2026 a 30/11/2026;José Agnaldo / Vinícius;11 99429-9597',
      '',
      'Plantão Especial',
      'Data;Horário;Colaborador',
      '24/12;17:49h - 23:59h;Raphael',
      '',
      'Escala Chiller',
      'Período;Datas;Colaboradores;Contato Equipe',
      'Sexta - Segunda;27/11/2026 a 30/11/2026;Leander / Roberto;11 97615-7803',
    ]);
  });

  it('plantao-ui.js uses real ES module imports, calls /app/api/index.php with Bearer auth, and escapes HTML', async () => {
    const viewHtml = fs.readFileSync(viewHtmlPath, 'utf-8');
    document.body.innerHTML = viewHtml;

    delete globalThis.apiFetch;
    delete globalThis.escapeHtml;
    delete globalThis.debounce;
    delete globalThis.applyRoleVisibility;
    delete globalThis.showMessage;

    sessionStorage.setItem('rubble_token', 'test-jwt-token');
    sessionStorage.setItem('rubble_user', JSON.stringify({ id: 1, nome: 'Admin', role: 'admin' }));

    const fetchCalls = [];
    const originalFetch = globalThis.fetch;
    globalThis.fetch = async (url, options = {}) => {
      fetchCalls.push({ url: String(url), options });
      if (String(url).includes('action=controle')) {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            success: true,
            competencia: '2026-12',
            periodo: { inicio: '2026-11-16', fim: '2026-12-15' },
            kpis: {
              total_colaboradores: 1,
              pendentes: 1,
              lancados: 0,
              he_total: '02:30',
              sobreaviso_total: 2,
            },
            centros_de_custo: ['3010'],
            dados: [
              {
                colaborador_id: 1,
                matricula: '101',
                nome: '<img src=x onerror=alert(1)>José',
                cc: '3010',
                funcao: 'Técnico',
                he_calculada_fmt: '02:30',
                total_horas_efetivo_fmt: '02:30',
                sobreaviso_calculado: 2,
                sobreaviso_efetivo: 2,
                lancado: false,
                data_lancamento: null,
                data_prevista_pagamento: null,
                observacao: '<script>evil()</script>" onmouseover="alert(1)',
              },
            ],
          }),
        };
      }
      if (String(url).includes('action=opcoes')) {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            success: true,
            colaboradores: [{ id: 1, matricula: '101', nome: 'José Agnaldo', cc: '3010' }],
            equipes: [{ id: 5, nome: 'Dupla 01', tecnico: 'José Agnaldo / Vinícius', contato: '11 99429-9597' }],
            centros_de_custo: ['3010'],
          }),
        };
      }
      return {
        ok: true,
        status: 200,
        json: async () => ({ success: true, clima: [], especial: [], chiller: [] }),
      };
    };

    try {
      const mod = await import(plantaoUiJsPath + '?t=' + Date.now());
      await mod.initPlantao();

      expect(fetchCalls.length).toBeGreaterThanOrEqual(3);
      for (const call of fetchCalls) {
        expect(call.url.startsWith('/app/api/index.php?route=plantao')).toBe(true);
        expect(call.options?.headers?.Authorization).toBe('Bearer test-jwt-token');
      }

      const tbodyControle = document.getElementById('tbodyControleHe');
      expect(tbodyControle.innerHTML).toContain('&lt;img src=x onerror=alert(1)&gt;José');
      expect(tbodyControle.querySelectorAll('script').length).toBe(0);
      expect(tbodyControle.querySelectorAll('[onmouseover], [onerror]').length).toBe(0);

      // Summary badge updated out of "Carregando..."
      expect(document.getElementById('plantaoSummaryBadge').textContent).toBe('1 pendente(s) — 0 lançado(s)');

      // Tab switching
      const tabBtnEscala = document.getElementById('tabBtnEscalaPlantao');
      tabBtnEscala.click();
      const tabContentControle = document.getElementById('tabContentControleHe');
      const tabContentEscala = document.getElementById('tabContentEscalaPlantao');
      expect(tabContentControle.classList.contains('hidden')).toBe(true);
      expect(tabContentEscala.classList.contains('hidden')).toBe(false);
    } finally {
      globalThis.fetch = originalFetch;
    }
  });

  it('plantao-ui.js clears loading state and renders error message when API fails', async () => {
    const viewHtml = fs.readFileSync(viewHtmlPath, 'utf-8');
    document.body.innerHTML = viewHtml;

    sessionStorage.setItem('rubble_token', 'test-jwt-token');
    sessionStorage.setItem('rubble_user', JSON.stringify({ id: 1, nome: 'Admin', role: 'admin' }));

    const originalFetch = globalThis.fetch;
    globalThis.fetch = async () => ({
      ok: false,
      status: 500,
      json: async () => ({ success: false, message: 'Erro interno simulado' }),
    });

    try {
      const mod = await import(plantaoUiJsPath + '?t=' + (Date.now() + 1));
      await mod.initPlantao();

      const badge = document.getElementById('plantaoSummaryBadge');
      const tbodyControle = document.getElementById('tbodyControleHe');
      expect(badge.textContent).not.toContain('Carregando');
      expect(tbodyControle.textContent).not.toContain('Carregando');
      expect(tbodyControle.textContent).toContain('Erro interno simulado');
    } finally {
      globalThis.fetch = originalFetch;
    }
  });

  it('plantao-ui.js supports carry-over checkbox suggestion, selectable cycle, and admin-only delete via #modalDeleteConfirm', async () => {
    const viewHtml = fs.readFileSync(viewHtmlPath, 'utf-8');
    const modalHtml = `
      <div id="modalDeleteConfirm" class="hidden">
        <span id="deleteConfirmTitle"></span>
        <span id="deleteConfirmMessage"></span>
        <span id="deleteConfirmItem"></span>
        <button id="deleteConfirmOk" type="button">Excluir</button>
        <button id="deleteConfirmCancel" type="button">Cancelar</button>
      </div>
    `;
    document.body.innerHTML = viewHtml + modalHtml;

    sessionStorage.setItem('rubble_token', 'test-jwt-token');
    sessionStorage.setItem('rubble_user', JSON.stringify({ id: 1, nome: 'Coordenador', role: 'coordenador' }));

    const fetchCalls = [];
    const originalFetch = globalThis.fetch;
    globalThis.fetch = async (url, options = {}) => {
      fetchCalls.push({ url: String(url), method: options.method || 'GET', body: options.body });
      if (String(url).includes('action=controle') && (!options.method || options.method === 'GET')) {
        return {
          ok: true,
          status: 200,
          json: async () => ({
            success: true,
            competencia: '2026-12',
            tipo_ciclo: '16_15',
            periodo: { inicio: '2026-11-16', fim: '2026-12-15' },
            kpis: {
              total_colaboradores: 1,
              pendentes: 1,
              lancados: 0,
              he_total: '04:00',
              sobreaviso_total_min: 2400,
              sobreaviso_total_fmt: '40:00',
            },
            centros_de_custo: ['3010'],
            dados: [
              {
                colaborador_id: 9,
                matricula: '109',
                nome: 'Carlos Eduardo',
                cc: '3010',
                funcao: 'Técnico',
                he_calculada_min: 240,
                he_calculada_fmt: '04:00',
                total_horas_efetivo_fmt: '04:00',
                sobreaviso_calculado_min: 2400,
                sobreaviso_calculado_fmt: '40:00',
                sobreaviso_efetivo_min: 2400,
                sobreaviso_efetivo_fmt: '40:00',
                lancado: false,
              },
              {
                colaborador_id: 10,
                matricula: '110',
                nome: 'Marcos Paulo',
                cc: '3010',
                funcao: 'Técnico',
                he_calculada_min: 120,
                he_calculada_fmt: '02:00',
                total_horas_efetivo_fmt: '02:00',
                sobreaviso_calculado_min: 960,
                sobreaviso_calculado_fmt: '16:00',
                sobreaviso_efetivo_min: 960,
                sobreaviso_efetivo_fmt: '16:00',
                lancado: true,
              },
            ],
          }),
        };
      }
      return {
        ok: true,
        status: 200,
        json: async () => ({ success: true, clima: [], especial: [], chiller: [], colaboradores: [], equipes: [], centros_de_custo: [] }),
      };
    };

    try {
      const mod = await import(plantaoUiJsPath + '?t=' + (Date.now() + 2));
      await mod.initPlantao();

      // Coordenador não vê botões de excluir
      expect(document.querySelector('[data-action="delete-controle"]')).toBeNull();

      // Admin vê o botão padrão de excluir
      sessionStorage.setItem('rubble_user', JSON.stringify({ id: 1, nome: 'Admin', role: 'admin' }));
      await mod.initPlantao();

      const delBtn = document.querySelector('button[data-action="delete-controle"][data-colab-id="9"]');
      expect(delBtn).not.toBeNull();
      expect(delBtn.innerHTML).toContain('<svg');

      // Botão de alterar status deve mudar cor, ícone e tooltip conforme estado (Pendente vs Lançado)
      const actionsCell = delBtn.closest('td');
      const statusActionBtn = actionsCell.querySelector('button[data-action="toggle-lancado"][data-colab-id="9"]');
      expect(statusActionBtn).not.toBeNull();
      expect(statusActionBtn.className).toContain('bg-emerald-100');
      expect(statusActionBtn.innerHTML).toContain('20 6 9 17 4 12');
      expect(statusActionBtn.parentElement.textContent).toContain('Marcar como lançado');
      expect(statusActionBtn.parentElement.querySelector('span').className).toContain('right-0');

      const launchedBtn = document.querySelector('td:last-child button[data-action="toggle-lancado"][data-colab-id="10"]');
      expect(launchedBtn).not.toBeNull();
      expect(launchedBtn.className).toContain('bg-amber-100');
      expect(launchedBtn.innerHTML).toContain('9 14 4 9 9 4');
      expect(launchedBtn.parentElement.textContent).toContain('Desmarcar lançamento');
      expect(launchedBtn.parentElement.querySelector('span').className).toContain('right-0');

      // Alterar ciclo para personalizado dispara filtro com datas
      const tipoCiclo = document.getElementById('plantaoTipoCiclo');
      tipoCiclo.value = 'custom';
      tipoCiclo.dispatchEvent(new Event('change'));
      document.getElementById('plantaoDataInicio').value = '2026-12-01';
      document.getElementById('plantaoDataFim').value = '2026-12-10';
      document.getElementById('plantaoDataFim').dispatchEvent(new Event('change'));
      await new Promise((r) => setTimeout(r, 10));
      expect(fetchCalls.some((c) => c.url.includes('tipo_ciclo=custom') && c.url.includes('data_inicio=2026-12-01'))).toBe(true);

      // Abrir modal editar, ajustar 20:00 de sobreaviso manual e marcar carry-over -> sugere 20:00 (40:00 - 20:00)
      const editBtn = document.querySelector('button[data-action="edit-controle"][data-colab-id="9"]');
      expect(editBtn).not.toBeNull();
      editBtn.click();

      const manualInput = document.getElementById('ctrlSobreavisoManual');
      manualInput.value = '20:00';
      manualInput.dispatchEvent(new Event('input'));

      const carryCheck = document.getElementById('ctrlCarryOverSobreavisoCheck');
      carryCheck.checked = true;
      carryCheck.dispatchEvent(new Event('change'));

      expect(document.getElementById('ctrlCarryOverSobreavisoBox').classList.contains('hidden')).toBe(false);
      expect(document.getElementById('ctrlCarryOverSobreavisoHoras').value).toBe('20:00');

      // Testar delete via modal #modalDeleteConfirm (rebuscar elemento após re-render)
      const freshDelBtn = document.querySelector('button[data-action="delete-controle"][data-colab-id="9"]');
      expect(freshDelBtn).not.toBeNull();
      freshDelBtn.click();
      await new Promise((r) => setTimeout(r, 10));
      const modalDel = document.getElementById('modalDeleteConfirm');
      expect(modalDel.classList.contains('hidden')).toBe(false);
      document.getElementById('deleteConfirmOk').click();
      await new Promise((r) => setTimeout(r, 20));
      expect(fetchCalls.some((c) => c.method === 'DELETE' && c.url.includes('action=controle') && c.url.includes('colaborador_id=9'))).toBe(true);
    } finally {
      globalThis.fetch = originalFetch;
    }
  });

  it('parseEscalaImportText parses both pasted user blocks (Clima, Especial, Chiller) including year rollover', async () => {
    const mod = await import(plantaoUiJsPath + '?t=' + (Date.now() + 3));
    expect(typeof mod.parseEscalaImportText).toBe('function');

    const block1 = 'Escala ClimaPeríodoDatasColaboradoresContato EquipeSegunda - Segunda23/11/2026 a 30/11/2026José Agnaldo / Vinícius11 99429-9597Segunda - Segunda30/11/2026 a 07/12/2026Alexandre Donato / Flavio Alves21 96897-4665Segunda - Segunda07/12/2026 a 14/12/2026Pablo / Guilherme11 96605-3454Segunda - Segunda14/12/2026 a 21/12/2026Mauro Batista / Landim21 99600-1741Segunda - Segunda21/12/2026 a 28/12/2026Raphael / Jonas11 93932-5917Segunda - Segunda28/12/2026 a 04/01/2027José Agnaldo / Vinícius11 99429-9597   Plantão EspecialDataHorárioColaborador24/1217:49h - 23:59hRaphael25/1200:01h - 23:59hRaphael31/1217:49h - 23:59hPablo01/0101:01h - 23:59hPablo   Escala ChillerPeríodoDatasColaboradoresContato EquipeSexta - Segunda27/11/2026 a 30/11/2026Leander / Roberto11 97615-7803Segunda - Segunda30/11/2026 a 07/12/2026Claudio / Carlos11 99428-8572Segunda - Segunda07/12/2026 a 14/12/2026Mauro Oliveira / Wesley11 99443-9096Segunda - Segunda14/12/2026 a 21/12/2026Claudio / Carlos11 99428-8572Segunda - Segunda21/12/2026 a 28/12/2026Mauro Oliveira / Wesley11 99443-9096Segunda - Segunda28/12/2026 a 04/01/2027Leander / Roberto11 97615-7803';
    const parsed1 = mod.parseEscalaImportText(block1, 2026);

    expect(parsed1.clima).toHaveLength(6);
    expect(parsed1.clima[0]).toEqual({
      tipo: 'clima',
      periodo_label: 'Segunda - Segunda',
      data_inicio: '2026-11-23',
      data_fim: '2026-11-30',
      colaboradores_texto: 'José Agnaldo / Vinícius',
      contato_equipe: '11 99429-9597',
    });
    expect(parsed1.clima[5].data_fim).toBe('2027-01-04');

    expect(parsed1.especial).toHaveLength(4);
    expect(parsed1.especial[0]).toEqual({
      data: '2026-12-24',
      horario_inicio: '17:49',
      horario_fim: '23:59',
      colaborador_nome: 'Raphael',
    });
    expect(parsed1.especial[3]).toEqual({
      data: '2027-01-01',
      horario_inicio: '01:01',
      horario_fim: '23:59',
      colaborador_nome: 'Pablo',
    });

    expect(parsed1.chiller).toHaveLength(6);
    expect(parsed1.chiller[0].data_inicio).toBe('2026-11-27');
    expect(parsed1.chiller[0].colaboradores_texto).toBe('Leander / Roberto');

    const block2 = 'Escala ClimaPeríodoDatasColaboradoresContato EquipeSemana Seg/Seg26/10/2026 a 01/11/2026José Agnaldo / Vinícius11 99429-9597Semana Seg/Seg02/11/2026 a 08/11/2026Alexandre Donato / Flavio Alves21 96897-4665Semana Seg/Seg09/11/2026 a 15/11/2026Pablo / Guilherme11 96605-3454Semana Seg/Seg16/11/2026 a 22/11/2026Raphael / Jonas11 93932-5917Semana Seg/Seg23/11/2026 a 29/11/2026José Agnaldo / Vinícius11 99429-9597   Escala ChillerPeríodoDatasColaboradoresContato EquipeSemana Sex/Sex30/10/2026 a 05/11/2026Mauro Oliveira / Kaue11 99443-9096Semana Sex/Sex06/11/2026 a 12/11/2026Leander / Sidnei11 97615-7803Semana Sex/Sex13/11/2026 a 19/11/2026Claudio / Carlos11 99428-8572Semana Sex/Sex20/11/2026 a 26/11/2026Mauro Oliveira / Kaue11 99443-9096Semana Sex/Sex27/11/2026 a 03/12/2026Leander / Sidnei11 97615-7803';
    const parsed2 = mod.parseEscalaImportText(block2, 2026);
    expect(parsed2.clima).toHaveLength(5);
    expect(parsed2.clima[0].periodo_label).toBe('Semana Seg/Seg');
    expect(parsed2.chiller).toHaveLength(5);
    expect(parsed2.chiller[0].periodo_label).toBe('Semana Sex/Sex');
    expect(parsed2.especial).toHaveLength(0);

    // Também verifica presença do modal e botão de importar na view
    const view = fs.readFileSync(viewHtmlPath, 'utf-8');
    expect(view).toContain('id="btnImportarEscala"');
    expect(view).toContain('id="modalImportarEscala"');
    expect(view).toContain('id="importEscalaTexto"');
    expect(view).toContain('id="importEscalaFile"');
  });
});
