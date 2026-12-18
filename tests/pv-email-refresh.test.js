import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import { readFileSync } from 'fs';
import { resolve } from 'path';

const viewHtml = readFileSync(resolve(__dirname, '../app/Views/pv/list.html'), 'utf-8');
const routerSource = readFileSync(resolve(__dirname, '../public/js/router.js'), 'utf-8');
const listSource = readFileSync(resolve(__dirname, '../public/js/pv/list.js'), 'utf-8');
const modalsSource = readFileSync(resolve(__dirname, '../public/js/pv/modals.js'), 'utf-8');
const modalEmailSource = readFileSync(resolve(__dirname, '../public/js/pv/modal-email.js'), 'utf-8');

function extractImportSpec(source, filePattern) {
  const regex = new RegExp(`['"]([^'"]*${filePattern}(?:\\?v=\\d+)?)['"]`);
  const match = source.match(regex);
  return match ? match[1] : null;
}

function getQueryVersion(spec) {
  if (!spec) return null;
  const match = spec.match(/\?v=(\d+)$/);
  return match ? match[1] : '';
}

describe('PV email send -> immediate list refresh', () => {
  let originalFetch;
  let originalIntersectionObserver;
  let originalSetInterval;
  let originalClearInterval;
  let intervalIds;

  beforeEach(() => {
    originalFetch = globalThis.fetch;
    originalIntersectionObserver = globalThis.IntersectionObserver;
    originalSetInterval = globalThis.setInterval;
    originalClearInterval = globalThis.clearInterval;
    intervalIds = [];

    document.body.innerHTML = viewHtml;

    globalThis.IntersectionObserver = class {
      observe() {}
      disconnect() {}
      unobserve() {}
    };
    if (typeof window !== 'undefined') {
      window.IntersectionObserver = globalThis.IntersectionObserver;
    }

    // Prevent 30s background polling from firing during tests
    globalThis.setInterval = () => {
      const id = intervalIds.length + 1;
      intervalIds.push(id);
      return id;
    };
    globalThis.clearInterval = () => {};
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
    globalThis.IntersectionObserver = originalIntersectionObserver;
    if (typeof window !== 'undefined') {
      window.IntersectionObserver = originalIntersectionObserver;
    }
    globalThis.setInterval = originalSetInterval;
    globalThis.clearInterval = originalClearInterval;
  });

  it('uses the exact same versioned list.js module specifier across router, modals, and modal-email', () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const modalsListSpec = extractImportSpec(modalsSource, 'list\\.js');
    const modalEmailListSpec = extractImportSpec(modalEmailSource, 'list\\.js');

    expect(routerListSpec).not.toBeNull();
    expect(modalsListSpec).not.toBeNull();
    expect(modalEmailListSpec).not.toBeNull();

    expect(getQueryVersion(modalsListSpec)).toBe(getQueryVersion(routerListSpec));
    expect(getQueryVersion(modalEmailListSpec)).toBe(getQueryVersion(routerListSpec));
  });

  it('reloads the PV list immediately after sending a single PV email without waiting for polling', async () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const listVersion = getQueryVersion(routerListSpec);
    const listSuffix = listVersion ? `?v=${listVersion}` : '';

    const modalEmailSpec = extractImportSpec(listSource, 'modal-email\\.js');
    const modalEmailVersion = getQueryVersion(modalEmailSpec);
    const modalEmailSuffix = modalEmailVersion ? `?v=${modalEmailVersion}` : '';

    const { initPv } = await import(`../public/js/pv/list.js${listSuffix}`);
    const { openPvEmailModal, sendPvEmail } = await import(`../public/js/pv/modal-email.js${modalEmailSuffix}`);

    let listFetchCount = 0;
    const initialRows = [
      {
        id: 42,
        numero_pv: '260042',
        data: '2026-12-17',
        os: 'OS-100',
        local: 'Site Alpha',
        equipamento: 'Chiller 01',
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 1200,
        uf: 'RJ',
      },
    ];
    const updatedRows = [
      {
        ...initialRows[0],
        worst_status: 'E-mail de lib. aquisição/serviço',
        ultimo_assunto_email: 'materiais',
      },
    ];

    globalThis.fetch = async (url, options = {}) => {
      if (url.includes('action=send-email')) {
        return {
          ok: true,
          json: async () => ({ success: true, message: 'E-mail enviado com sucesso' }),
        };
      }
      if (url === '/app/api/index.php?route=pv' && options.method === 'PATCH') {
        return {
          ok: true,
          json: async () => ({ success: true, message: 'Status atualizado' }),
        };
      }
      if (url.startsWith('/app/api/index.php?route=pv&limit=')) {
        listFetchCount++;
        const rows = listFetchCount === 1 ? initialRows : updatedRows;
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: rows,
            total: rows.length,
            total_valor: 1200,
          }),
        };
      }
      return { ok: true, json: async () => ({ success: true, data: [] }) };
    };

    initPv();
    await new Promise((r) => setTimeout(r, 20));

    expect(listFetchCount).toBe(1);
    const tbody = document.getElementById('pvTableBody');
    expect(tbody.querySelectorAll('tr').length).toBe(1);
    expect(tbody.textContent).toContain('Aguardando envio');

    globalThis.pvEmailPvId = 42;
    globalThis.pvEmailPvData = initialRows[0];
    openPvEmailModal();
    document.querySelector('input[name="pvSubject"][value="materiais"]').checked = true;

    await sendPvEmail();
    await new Promise((r) => setTimeout(r, 20));

    expect(listFetchCount).toBe(2);
    expect(tbody.querySelectorAll('tr').length).toBe(1);
    expect(tbody.textContent).toContain('E-mail de lib. aquisição/serviço');
    expect(tbody.textContent).toContain('Aquisição de materiais');
  });

  it('reloads the PV list, clears selectAllPv and hides batchEmailBtn immediately after batch email send', async () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const listVersion = getQueryVersion(routerListSpec);
    const listSuffix = listVersion ? `?v=${listVersion}` : '';

    const modalEmailSpec = extractImportSpec(listSource, 'modal-email\\.js');
    const modalEmailVersion = getQueryVersion(modalEmailSpec);
    const modalEmailSuffix = modalEmailVersion ? `?v=${modalEmailVersion}` : '';

    const { initPv } = await import(`../public/js/pv/list.js${listSuffix}`);
    const { openPvEmailModal, sendPvEmail } = await import(`../public/js/pv/modal-email.js${modalEmailSuffix}`);

    let listFetchCount = 0;
    const initialRows = [
      {
        id: 10,
        numero_pv: '260010',
        data: '2026-12-17',
        os: 'OS-10',
        local: 'Site Alpha',
        equipamento: 'Chiller 01',
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 500,
        uf: 'RJ',
      },
      {
        id: 11,
        numero_pv: '260011',
        data: '2026-12-17',
        os: 'OS-11',
        local: 'Site Alpha',
        equipamento: 'Chiller 02',
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 700,
        uf: 'RJ',
      },
    ];
    const updatedRows = initialRows.map((r) => ({
      ...r,
      worst_status: 'E-mail de lib. aquisição/serviço',
      ultimo_assunto_email: 'servicos',
    }));

    globalThis.fetch = async (url) => {
      if (url.includes('action=send-batch-email')) {
        return {
          ok: true,
          json: async () => ({ success: true, message: 'E-mail enviado com sucesso' }),
        };
      }
      if (url.startsWith('/app/api/index.php?route=pv&limit=')) {
        listFetchCount++;
        const rows = listFetchCount === 1 ? initialRows : updatedRows;
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: rows,
            total: rows.length,
            total_valor: 1200,
          }),
        };
      }
      return { ok: true, json: async () => ({ success: true, data: [] }) };
    };

    initPv();
    await new Promise((r) => setTimeout(r, 20));

    const selectAll = document.getElementById('selectAllPv');
    selectAll.checked = true;
    selectAll.dispatchEvent(new Event('change'));

    const batchBtn = document.getElementById('batchEmailBtn');
    expect(batchBtn.classList.contains('hidden')).toBe(false);

    openPvEmailModal({ batch: true, pvs: initialRows, ids: [10, 11] });
    document.querySelector('input[name="pvSubject"][value="servicos"]').checked = true;

    await sendPvEmail();
    await new Promise((r) => setTimeout(r, 20));

    expect(listFetchCount).toBe(2);
    expect(selectAll.checked).toBe(false);
    expect(batchBtn.classList.contains('hidden')).toBe(true);
    const tbody = document.getElementById('pvTableBody');
    expect(tbody.querySelectorAll('tr').length).toBe(2);
    expect(tbody.textContent).toContain('Execução de serviços');
  });

  it('shows empty state immediately when refreshed list after email send has 0 matching rows', async () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const listVersion = getQueryVersion(routerListSpec);
    const listSuffix = listVersion ? `?v=${listVersion}` : '';

    const modalEmailSpec = extractImportSpec(listSource, 'modal-email\\.js');
    const modalEmailVersion = getQueryVersion(modalEmailSpec);
    const modalEmailSuffix = modalEmailVersion ? `?v=${modalEmailVersion}` : '';

    const { initPv } = await import(`../public/js/pv/list.js${listSuffix}`);
    const { openPvEmailModal, sendPvEmail } = await import(`../public/js/pv/modal-email.js${modalEmailSuffix}`);

    let listFetchCount = 0;
    const initialRows = [
      {
        id: 42,
        numero_pv: '260042',
        data: '2026-12-17',
        os: 'OS-100',
        local: 'Site Alpha',
        equipamento: 'Chiller 01',
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 1200,
        uf: 'RJ',
      },
    ];

    globalThis.fetch = async (url, options = {}) => {
      if (url.includes('action=send-email')) {
        return {
          ok: true,
          json: async () => ({ success: true, message: 'E-mail enviado com sucesso' }),
        };
      }
      if (url === '/app/api/index.php?route=pv' && options.method === 'PATCH') {
        return {
          ok: true,
          json: async () => ({ success: true, message: 'Status atualizado' }),
        };
      }
      if (url.startsWith('/app/api/index.php?route=pv&limit=')) {
        listFetchCount++;
        const rows = listFetchCount === 1 ? initialRows : [];
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: rows,
            total: rows.length,
            total_valor: rows.length ? 1200 : 0,
          }),
        };
      }
      return { ok: true, json: async () => ({ success: true, data: [] }) };
    };

    initPv();
    await new Promise((r) => setTimeout(r, 20));

    globalThis.pvEmailPvId = 42;
    globalThis.pvEmailPvData = initialRows[0];
    openPvEmailModal();
    document.querySelector('input[name="pvSubject"][value="materiais"]').checked = true;

    await sendPvEmail();
    await new Promise((r) => setTimeout(r, 20));

    expect(listFetchCount).toBe(2);
    expect(document.getElementById('pvTableBody').querySelectorAll('tr').length).toBe(0);
    expect(document.getElementById('pvEmpty').classList.contains('hidden')).toBe(false);
  });

  it('shows UF selector and blocks sending until UF is chosen for batch Fornecimento PVs without UF', async () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const listVersion = getQueryVersion(routerListSpec);
    const listSuffix = listVersion ? `?v=${listVersion}` : '';

    const modalEmailSpec = extractImportSpec(listSource, 'modal-email\\.js');
    const modalEmailVersion = getQueryVersion(modalEmailSpec);
    const modalEmailSuffix = modalEmailVersion ? `?v=${modalEmailVersion}` : '';

    const { initPv } = await import(`../public/js/pv/list.js${listSuffix}`);
    const { openPvEmailModal, sendPvEmail } = await import(`../public/js/pv/modal-email.js${modalEmailSuffix}`);

    const fornecimentoPvs = [
      {
        id: 51,
        numero_pv: '260051',
        data: '2026-12-17',
        os: 'OS-51',
        local: 'Site Fornecimento',
        equipamento: 'Fornecimento',
        equipamento_id: 229,
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 800,
        uf: null,
      },
      {
        id: 52,
        numero_pv: '260052',
        data: '2026-12-17',
        os: 'OS-52',
        local: 'Site Fornecimento',
        equipamento: 'Fornecimento',
        equipamento_id: 229,
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 900,
        uf: '',
      },
    ];

    let batchRequests = [];
    globalThis.fetch = async (url, options = {}) => {
      if (url.includes('action=send-batch-email')) {
        batchRequests.push(JSON.parse(options.body));
        return {
          ok: true,
          json: async () => ({ success: true, message: 'E-mail enviado com sucesso' }),
        };
      }
      if (url.startsWith('/app/api/index.php?route=pv&limit=')) {
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: fornecimentoPvs,
            total: fornecimentoPvs.length,
            total_valor: 1700,
          }),
        };
      }
      return { ok: true, json: async () => ({ success: true, data: [] }) };
    };

    initPv();
    await new Promise((r) => setTimeout(r, 20));

    openPvEmailModal({ batch: true, pvs: fornecimentoPvs, ids: [51, 52] });

    const ufGroup = document.getElementById('pvUfGroup');
    expect(ufGroup.classList.contains('hidden')).toBe(false);

    document.querySelector('input[name="pvSubject"][value="materiais"]').checked = true;
    await sendPvEmail();

    // Must not send directly without UF selected
    expect(batchRequests.length).toBe(0);

    document.querySelector('input[name="pvUf"][value="ES"]').checked = true;
    await sendPvEmail();

    expect(batchRequests.length).toBe(1);
    expect(batchRequests[0].uf).toBe('ES');
    expect(batchRequests[0].ids).toEqual([51, 52]);
  });

  it('allows editing local for Fornecimento PVs in batch mode and updates subject and payload', async () => {
    const routerListSpec = extractImportSpec(routerSource, 'pv/list\\.js');
    const listVersion = getQueryVersion(routerListSpec);
    const listSuffix = listVersion ? `?v=${listVersion}` : '';

    const modalEmailSpec = extractImportSpec(listSource, 'modal-email\\.js');
    const modalEmailVersion = getQueryVersion(modalEmailSpec);
    const modalEmailSuffix = modalEmailVersion ? `?v=${modalEmailVersion}` : '';

    const { initPv } = await import(`../public/js/pv/list.js${listSuffix}`);
    const { openPvEmailModal, sendPvEmail } = await import(`../public/js/pv/modal-email.js${modalEmailSuffix}`);

    const fornecimentoPvs = [
      {
        id: 61,
        numero_pv: '260061',
        data: '2026-12-17',
        os: 'OS-61',
        local: 'Fornecimento',
        equipamento: 'Fornecimento',
        equipamento_id: 229,
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 400,
        uf: null,
      },
      {
        id: 62,
        numero_pv: '260062',
        data: '2026-12-17',
        os: 'OS-62',
        local: 'Fornecimento',
        equipamento: 'Fornecimento',
        equipamento_id: 229,
        worst_status: 'Aguardando envio',
        ultimo_assunto_email: null,
        itens_count: 1,
        valor_total: 600,
        uf: null,
      },
    ];

    let batchRequests = [];
    globalThis.fetch = async (url, options = {}) => {
      if (url.includes('action=send-batch-email')) {
        batchRequests.push(JSON.parse(options.body));
        return {
          ok: true,
          json: async () => ({ success: true, message: 'E-mail enviado com sucesso' }),
        };
      }
      if (url.startsWith('/app/api/index.php?route=pv&limit=')) {
        return {
          ok: true,
          json: async () => ({
            success: true,
            data: fornecimentoPvs,
            total: fornecimentoPvs.length,
            total_valor: 1000,
          }),
        };
      }
      return { ok: true, json: async () => ({ success: true, data: [] }) };
    };

    initPv();
    await new Promise((r) => setTimeout(r, 20));

    openPvEmailModal({ batch: true, pvs: fornecimentoPvs, ids: [61, 62] });

    const localGroup = document.getElementById('pvEmailLocalGroup');
    const localInput = document.getElementById('pvEmailLocal');
    expect(localGroup.classList.contains('hidden')).toBe(false);

    localInput.value = 'Hospital ABC';
    localInput.dispatchEvent(new Event('input'));

    expect(document.getElementById('subjectMateriais').textContent).toContain('Hospital ABC');
    expect(document.getElementById('subjectMateriais').textContent).not.toContain('Fornecimento');

    document.querySelector('input[name="pvSubject"][value="materiais"]').checked = true;
    document.querySelector('input[name="pvUf"][value="RJ"]').checked = true;
    await sendPvEmail();

    expect(batchRequests.length).toBe(1);
    expect(batchRequests[0].local).toBe('Hospital ABC');
    expect(batchRequests[0].uf).toBe('RJ');
  });
});
