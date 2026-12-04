import { describe, it, expect } from 'bun:test';
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { buildPvRowHtml, createPvRow, openOsPdf } from '../public/js/pv/list.js';

describe('PV list OS column - Secure Blob URL and copy button', () => {
  it('renders open-os button without any token in HTML markup', () => {
    const pv = {
      id: 1,
      numero_pv: '260001',
      os: '123456',
      local: 'Site Teste',
      equipamento: 'Chiller 01',
      worst_status: 'Em aberto',
      ultimo_assunto_email: null,
      itens_count: 2,
      valor_total: 1500,
    };

    const html = buildPvRowHtml(pv);

    // Must have open-os action and OS text
    expect(html).toContain('data-action="open-os"');
    expect(html).toContain('data-os="123456"');
    expect(html).toContain('123456');

    // Security check: must NEVER contain JWT tokens in HTML
    expect(html).not.toContain('token=');
    expect(html).not.toContain('Bearer');

    // Dedicated copy button
    expect(html).toContain('data-action="copy-os"');
  });

  it('handles multiple OS numbers with individual open-os and copy buttons', () => {
    const pv = {
      id: 2,
      numero_pv: '260002',
      os: '123456, 789012',
      local: 'Site Teste',
      equipamento: 'Split 01',
      worst_status: 'Em aberto',
      ultimo_assunto_email: null,
      itens_count: 1,
      valor_total: 500,
    };

    const html = buildPvRowHtml(pv);

    expect(html).toContain('data-os="123456"');
    expect(html).toContain('data-os="789012"');
    expect(html).not.toContain('token=');
  });

  it("renders '-' without buttons when OS is empty or '-'", () => {
    const pvNull = { id: 3, numero_pv: '260003', os: null, local: 'Site Teste' };
    const htmlNull = buildPvRowHtml(pvNull);
    expect(htmlNull).not.toContain('data-action="open-os"');
    expect(htmlNull).not.toContain('data-action="copy-os"');

    const pvDash = { id: 4, numero_pv: '260004', os: '-', local: 'Site Teste' };
    const htmlDash = buildPvRowHtml(pvDash);
    expect(htmlDash).not.toContain('data-action="open-os"');
    expect(htmlDash).not.toContain('data-action="copy-os"');
  });

  it('copies the OS number to clipboard when copy button is clicked', () => {
    let written = '';
    Object.defineProperty(globalThis.navigator, 'clipboard', {
      value: { writeText: (text) => { written = text; return Promise.resolve(); } },
      writable: true,
      configurable: true,
    });

    const pv = { id: 5, numero_pv: '260005', os: '998877', local: 'Site Teste' };
    const tr = createPvRow(pv);
    document.body.appendChild(tr);

    const copyBtn = tr.querySelector('button[data-action="copy-os"]');
    expect(copyBtn).not.toBeNull();
    copyBtn.click();
    expect(written).toBe('998877');

    document.body.removeChild(tr);
  });

  it('opens a new tab and fetches PDF with Authorization Bearer header, creating Blob URL', async () => {
    let capturedHeaders = null;
    let capturedUrl = null;
    globalThis.fetch = async (url, options) => {
      capturedUrl = url;
      capturedHeaders = options.headers;
      return {
        ok: true,
        blob: async () => new Blob(['%PDF-1.4 TEST'], { type: 'application/pdf' }),
      };
    };

    let createdBlobObject = null;
    globalThis.URL.createObjectURL = (blob) => {
      createdBlobObject = blob;
      return 'blob:https://rubbleapp.duckdns.org/mock-guid';
    };

    const mockTab = {
      document: {
        write: () => {},
        body: { innerHTML: '' },
      },
      location: { href: '' },
      close: () => {},
    };

    globalThis.window.open = () => mockTab;
    globalThis.sessionStorage.setItem('rubble_token', 'my-secret-jwt-token');

    await openOsPdf('123456');

    // 1. Endpoint requested without token in query string
    expect(capturedUrl).toBe('/app/api/index.php?route=pv&action=view-os&os=123456');
    expect(capturedUrl).not.toContain('token=');

    // 2. Token sent securely in Authorization header
    expect(capturedHeaders['Authorization']).toBe('Bearer my-secret-jwt-token');

    // 3. New tab redirected to blob URL
    expect(mockTab.location.href).toBe('blob:https://rubbleapp.duckdns.org/mock-guid');
    expect(createdBlobObject).not.toBeNull();

    globalThis.sessionStorage.removeItem('rubble_token');
  });
});

describe('PV list numero_pv column and modal - Copy PV button', () => {
  it('renders copy-pv button next to numero_pv with tooltip and no dark: classes', () => {
    const pv = {
      id: 10,
      numero_pv: '260155',
      os: '123456',
      local: 'Site Teste',
      equipamento: 'Chiller 01',
      worst_status: 'Aguardando envio',
      ultimo_assunto_email: null,
      itens_count: 1,
      valor_total: 1000,
    };

    const html = buildPvRowHtml(pv);

    expect(html).toContain('data-action="copy-pv"');
    expect(html).toContain('data-pv="260155"');
    expect(html).toContain('Copiar PV');
    expect(html).not.toMatch(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/);
  });

  it("renders '-' without copy-pv button when numero_pv is empty or '-'", () => {
    const htmlNull = buildPvRowHtml({ id: 11, numero_pv: null, local: 'Site' });
    expect(htmlNull).not.toContain('data-action="copy-pv"');

    const htmlDash = buildPvRowHtml({ id: 12, numero_pv: '-', local: 'Site' });
    expect(htmlDash).not.toContain('data-action="copy-pv"');
  });

  it('copies numero_pv to clipboard when copy-pv button is clicked without opening modal', () => {
    let written = '';
    Object.defineProperty(globalThis.navigator, 'clipboard', {
      value: { writeText: (text) => { written = text; return Promise.resolve(); } },
      writable: true,
      configurable: true,
    });

    let fetchCalled = false;
    const prevFetch = globalThis.fetch;
    globalThis.fetch = async () => {
      fetchCalled = true;
      return { json: async () => ({ success: true, data: {} }) };
    };

    const tbody = document.createElement('tbody');
    let tbodyClicked = false;
    tbody.addEventListener('click', () => {
      tbodyClicked = true;
    });

    const tr = createPvRow({ id: 13, numero_pv: '260188', local: 'Site' });
    tbody.appendChild(tr);
    document.body.appendChild(tbody);

    const copyBtn = tr.querySelector('button[data-action="copy-pv"]');
    expect(copyBtn).not.toBeNull();
    copyBtn.click();

    expect(written).toBe('260188');
    expect(tbodyClicked).toBe(false);
    expect(fetchCalled).toBe(false);

    document.body.removeChild(tbody);
    globalThis.fetch = prevFetch;
  });

  it('contains copy-pv button in pvItemModal header and copies on click', async () => {
    const viewHtml = readFileSync(resolve(__dirname, '../app/Views/pv/list.html'), 'utf-8');
    document.body.innerHTML = viewHtml;

    const modalCopyBtn = document.getElementById('pvItemModalCopyBtn');
    expect(modalCopyBtn).not.toBeNull();
    expect(modalCopyBtn.getAttribute('data-action')).toBe('copy-pv');
    expect(modalCopyBtn.className).not.toMatch(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/);

    let written = '';
    Object.defineProperty(globalThis.navigator, 'clipboard', {
      value: { writeText: (text) => { written = text; return Promise.resolve(); } },
      writable: true,
      configurable: true,
    });

    globalThis.fetch = async () => ({
      json: async () => ({
        success: true,
        data: { id: 14, numero_pv: '260199', local: 'Site Modal', equipamento: 'Split', itens: [] },
      }),
    });

    const { openPvItemModal } = await import('../public/js/pv/modals.js');
    await openPvItemModal(14);

    expect(document.getElementById('pvItemModalNumero').textContent).toBe('260199');
    expect(modalCopyBtn.classList.contains('hidden')).toBe(false);
    expect(modalCopyBtn.dataset.pv).toBe('260199');

    modalCopyBtn.click();
    expect(written).toBe('260199');
  });
});
