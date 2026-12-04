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
    expect(view).toContain('id="plantaoCycleBadge"');
    expect(view).toContain('id="plantaoFilterCc"');
    expect(view).toContain('id="plantaoFilterStatus"');
    expect(view).toContain('id="plantaoSearch"');
    expect(view).toContain('id="tbodyControleHe"');
    expect(view).toContain('id="btnExportControleCsv"');

    // Aba 2: Escala Clima, Plantão Especial, Escala Chiller
    expect(view).toContain('id="tbodyEscalaClima"');
    expect(view).toContain('id="tbodyPlantaoEspecial"');
    expect(view).toContain('id="tbodyEscalaChiller"');
    expect(view).toContain('id="btnNovaEscala"');
    expect(view).toContain('id="btnNovoPlantaoEspecial"');
    expect(view).toContain('id="btnExportEscalaCsv"');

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
});
