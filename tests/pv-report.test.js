import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import { buildPvCsvRows, generatePvCSV } from '../public/js/pv/csv-export.js';
import {
  downloadPvPdf,
  isPvItemExcludedFromTotal,
  calculatePvPdfTotal,
} from '../public/js/pv/pdf-export.js';
import { renderPvStatusCell, buildPvRowHtml } from '../public/js/pv/list.js';

describe('PV CSV report - per-line status', () => {
  it('uses each item individual status instead of pv.worst_status on item rows', () => {
    const list = [
      {
        pv: {
          id: 95,
          numero_pv: '260095',
          data: '2026-10-01',
          ciclo: '2026-10',
          local: 'BMA',
          worst_status: 'SCM negado',
          os: 'OS-10',
          ral: 'RAL-1',
          equipamento: 'Chiller 01',
        },
        itens: [
          {
            lpu_origem: 'lpu_material_chiller',
            numero_item: 10,
            descricao_lpu: 'Filtro',
            descricao: 'Filtro aprovado',
            valor: 600,
            quantidade: 2,
            valor_total: 1200,
            bdi: null,
            fatura: 'lpu',
            scm: 'SCM-1',
            laudo: 'N/A',
            status: 'SCM aprovado',
          },
          {
            lpu_origem: 'lpu_servico_chiller',
            numero_item: 20,
            descricao_lpu: 'Troca',
            descricao: 'Troca negada',
            valor: 500,
            quantidade: 1,
            valor_total: 500,
            bdi: null,
            fatura: 'lpu',
            scm: 'SCM-2',
            laudo: 'N/A',
            status: 'SCM negado',
          },
          {
            lpu_origem: 'lpu_civil',
            numero_item: 30,
            descricao_lpu: 'Pintura',
            descricao: 'Pintura cancelada',
            valor: 300,
            quantidade: 1,
            valor_total: 300,
            bdi: null,
            fatura: 'lpu',
            scm: '',
            laudo: 'N/A',
            status: 'Cancelado',
          },
        ],
      },
    ];

    const rows = buildPvCsvRows(list);
    expect(rows).toHaveLength(3);
    // Column index 4 is Status
    expect(rows[0][4]).toBe('SCM aprovado');
    expect(rows[1][4]).toBe('SCM negado');
    expect(rows[2][4]).toBe('Cancelado');
  });

  it('falls back to pv.worst_status and outputs 19 columns when a PV has no items', () => {
    const list = [
      {
        pv: {
          id: 96,
          numero_pv: '260096',
          data: '2026-10-02',
          ciclo: '2026-10',
          local: 'BMA',
          worst_status: 'Cancelado',
          os: 'OS-11',
          ral: '',
          equipamento: 'Split 01',
        },
        itens: [],
      },
    ];

    const rows = buildPvCsvRows(list);
    expect(rows).toHaveLength(1);
    expect(rows[0]).toHaveLength(19);
    expect(rows[0][4]).toBe('Cancelado');
  });

  it('generates full CSV via fetch with individual item statuses for PV 260095', async () => {
    const originalFetch = globalThis.fetch;
    const originalCreateObjectURL = globalThis.URL.createObjectURL;
    const originalRevokeObjectURL = globalThis.URL.revokeObjectURL;
    const prevSearch = globalThis.pvSearch;
    const prevStatus = globalThis.pvStatusFilter;
    const prevCycle = globalThis.pvCycleFilter;

    let capturedBlob = null;
    globalThis.pvSearch = '260095';
    globalThis.pvStatusFilter = '';
    globalThis.pvCycleFilter = '';

    globalThis.fetch = async () => ({
      json: async () => ({
        success: true,
        data: [
          {
            pv: {
              id: 95,
              numero_pv: '260095',
              data: '2026-10-01',
              ciclo: '2026-10',
              local: 'BMA',
              worst_status: 'SCM negado',
              os: 'OS-10',
              ral: '',
              equipamento: 'Chiller 01',
            },
            itens: [
              {
                lpu_origem: 'lpu_material_chiller',
                numero_item: 10,
                descricao_lpu: 'Filtro',
                descricao: 'Aprovado',
                valor: 100,
                quantidade: 1,
                valor_total: 100,
                bdi: null,
                fatura: 'lpu',
                scm: 'SCM-1',
                laudo: 'N/A',
                status: 'SCM aprovado',
              },
              {
                lpu_origem: 'lpu_servico_chiller',
                numero_item: 20,
                descricao_lpu: 'Servico',
                descricao: 'Negado',
                valor: 200,
                quantidade: 1,
                valor_total: 200,
                bdi: null,
                fatura: 'lpu',
                scm: 'SCM-2',
                laudo: 'N/A',
                status: 'SCM negado',
              },
            ],
          },
        ],
      }),
    });
    globalThis.URL.createObjectURL = (blob) => {
      capturedBlob = blob;
      return 'blob:mock';
    };
    globalThis.URL.revokeObjectURL = () => {};

    try {
      await generatePvCSV();
      expect(capturedBlob).not.toBeNull();
      const csvText = await capturedBlob.text();
      const lines = csvText.replace(/^\uFEFF/, '').trim().split('\n');
      expect(lines).toHaveLength(3);
      expect(lines[1].split(';')[4]).toBe('SCM aprovado');
      expect(lines[2].split(';')[4]).toBe('SCM negado');
    } finally {
      globalThis.fetch = originalFetch;
      globalThis.URL.createObjectURL = originalCreateObjectURL;
      globalThis.URL.revokeObjectURL = originalRevokeObjectURL;
      globalThis.pvSearch = prevSearch;
      globalThis.pvStatusFilter = prevStatus;
      globalThis.pvCycleFilter = prevCycle;
    }
  });
});

describe('PV PDF report - per-line status and excluded totals', () => {
  let originalJspdf;
  let originalPvData;

  beforeEach(() => {
    originalJspdf = window.jspdf;
    originalPvData = globalThis.pvEmailPvData;
  });

  afterEach(() => {
    window.jspdf = originalJspdf;
    globalThis.pvEmailPvData = originalPvData;
  });

  it('identifies SCM negado and Cancelado as excluded from totals (case-insensitive)', () => {
    expect(isPvItemExcludedFromTotal('SCM negado')).toBe(true);
    expect(isPvItemExcludedFromTotal('scm negado')).toBe(true);
    expect(isPvItemExcludedFromTotal('Cancelado')).toBe(true);
    expect(isPvItemExcludedFromTotal(' cancelado ')).toBe(true);
    expect(isPvItemExcludedFromTotal('SCM aprovado')).toBe(false);
    expect(isPvItemExcludedFromTotal('Aguardando envio')).toBe(false);
    expect(isPvItemExcludedFromTotal(null)).toBe(false);
  });

  it('sums only non-denied and non-canceled items in calculatePvPdfTotal', () => {
    const itens = [
      { status: 'SCM aprovado', valor_total: 1200 },
      { status: 'SCM negado', valor_total: 500 },
      { status: 'Cancelado', valor_total: 300 },
      { status: 'Aprovado aquisição/serviço', valor_total: 800 },
    ];
    expect(calculatePvPdfTotal(itens)).toBe(2000);
  });

  it('renders Status column per line and excludes denied/canceled lines from PDF Total Geral', () => {
    const textCalls = [];
    let savedFilename = null;

    class MockJsPdf {
      constructor() {
        this.internal = { pageSize: { getWidth: () => 210 } };
      }
      setFillColor() {}
      setDrawColor() {}
      setFont() {}
      setFontSize() {}
      setTextColor() {}
      rect() {}
      line() {}
      addPage() {}
      getTextWidth(t) { return String(t).length * 2; }
      splitTextToSize(t) { return [String(t)]; }
      text(t) {
        textCalls.push(String(t));
      }
      save(filename) {
        savedFilename = filename;
      }
    }

    window.jspdf = { jsPDF: MockJsPdf };
    globalThis.pvEmailPvData = {
      numero_pv: '260095',
      local: 'SiteAlpha',
      equipamento: 'Chiller01',
      capacidade: 100,
      worst_status: 'SCM negado',
      itens: [
        {
          lpu_origem: 'lpu_material_chiller',
          numero_item: 10,
          descricao_lpu: 'Item Aprovado',
          descricao: 'Spec A',
          status: 'SCM aprovado',
          valor: 600,
          quantidade: 2,
          valor_total: 1200,
          fatura: 'lpu',
        },
        {
          lpu_origem: 'lpu_servico_chiller',
          numero_item: 20,
          descricao_lpu: 'Item Negado',
          descricao: 'Spec B',
          status: 'SCM negado',
          valor: 500,
          quantidade: 1,
          valor_total: 500,
          fatura: 'lpu',
        },
        {
          lpu_origem: 'lpu_civil',
          numero_item: 30,
          descricao_lpu: 'Item Cancelado',
          descricao: 'Spec C',
          status: 'Cancelado',
          valor: 300,
          quantidade: 1,
          valor_total: 300,
          fatura: 'lpu',
        },
      ],
    };

    downloadPvPdf();

    expect(savedFilename).toBe('PV-260095-SiteAlpha-Chiller01-100TR.pdf');
    expect(textCalls).toContain('Status');
    expect(textCalls).toContain('SCM aprovado');
    expect(textCalls).toContain('SCM negado');
    expect(textCalls).toContain('Cancelado');
    expect(textCalls.some((t) => t.includes('1.200,00'))).toBe(true);
    expect(textCalls.some((t) => t.includes('2.000,00'))).toBe(false);
  });

  it('outputs R$ 0,00 in PDF Total Geral when all items are Cancelado or SCM negado', () => {
    const textCalls = [];

    class MockJsPdf {
      constructor() {
        this.internal = { pageSize: { getWidth: () => 210 } };
      }
      setFillColor() {}
      setDrawColor() {}
      setFont() {}
      setFontSize() {}
      setTextColor() {}
      rect() {}
      line() {}
      addPage() {}
      getTextWidth(t) { return String(t).length * 2; }
      splitTextToSize(t) { return [String(t)]; }
      text(t) {
        textCalls.push(String(t));
      }
      save() {}
    }

    window.jspdf = { jsPDF: MockJsPdf };
    globalThis.pvEmailPvData = {
      numero_pv: '260099',
      local: 'SiteBeta',
      equipamento: 'Split01',
      worst_status: 'Cancelado',
      itens: [
        {
          lpu_origem: 'lpu_civil',
          numero_item: 1,
          descricao_lpu: 'Item Cancelado',
          descricao: 'Cancelado',
          status: 'Cancelado',
          valor: 450,
          quantidade: 1,
          valor_total: 450,
          fatura: 'lpu',
        },
      ],
    };

    downloadPvPdf();

    expect(textCalls.some((t) => t.includes('0,00'))).toBe(true);
    expect(textCalls.some((t) => t.includes('450,00') && textCalls[textCalls.indexOf(t) - 1] === 'Total Geral')).toBe(false);
  });
});

describe('PV list status cell - composite badge (1A)', () => {
  it('renders active_status badge plus red denied count pill when PV has mixed approved and denied items', () => {
    const html = renderPvStatusCell({
      worst_status: 'SCM negado',
      active_status: 'SCM aprovado',
      denied_count: 3,
    });
    expect(html).toContain('SCM aprovado');
    expect(html).toContain('3 negados');
    expect(html).toContain('bg-red-100 text-red-700');
    expect(html).not.toContain('SCM negado');
  });

  it('uses singular "1 negado" when denied_count is 1', () => {
    const html = renderPvStatusCell({
      worst_status: 'SCM negado',
      active_status: 'SCM aprovado',
      denied_count: 1,
    });
    expect(html).toContain('SCM aprovado');
    expect(html).toContain('1 negado');
    expect(html).not.toContain('1 negados');
  });

  it('renders only SCM negado when all items are denied (active_status is null)', () => {
    const html = renderPvStatusCell({
      worst_status: 'SCM negado',
      active_status: null,
      denied_count: 2,
    });
    expect(html).toContain('SCM negado');
    expect(html).not.toContain('negados');
  });

  it('uses renderPvStatusCell inside buildPvRowHtml', () => {
    const rowHtml = buildPvRowHtml({
      id: 90,
      numero_pv: '260095',
      local: 'MESQDTC',
      worst_status: 'SCM negado',
      active_status: 'SCM aprovado',
      denied_count: 3,
      itens_count: 19,
      valor_total: 10045.54,
    });
    expect(rowHtml).toContain('SCM aprovado');
    expect(rowHtml).toContain('3 negados');
  });
});
