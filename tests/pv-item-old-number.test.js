import { describe, it, expect, beforeEach, afterEach } from 'bun:test';
import {
  getItemRowHtml,
  addItemRow,
  lookupItemRow,
  toggleItemInvoice,
  updateOldItemNumberLabel,
} from '../public/js/pv/form-item-row.js';
import { resetPvItemCounter } from '../public/js/pv/constants.js';

describe('PV form item row - numero_item_antigo discreet label', () => {
  let originalFetch;

  beforeEach(() => {
    originalFetch = globalThis.fetch;
    resetPvItemCounter();
    document.body.innerHTML = '<div id="pvItemsContainer"></div>';
  });

  afterEach(() => {
    globalThis.fetch = originalFetch;
    document.body.innerHTML = '';
  });

  it('renders discreet Antigo label when lpu_civil item has numero_item_antigo', () => {
    const html = getItemRowHtml(0, {
      fatura: 'lpu',
      lpu_origem: 'lpu_civil',
      numero_item: 705,
      numero_item_antigo: 710,
    });

    const wrap = document.createElement('div');
    wrap.innerHTML = html;
    const label = wrap.querySelector('.item-numero-item-antigo');

    expect(label).not.toBeNull();
    expect(label.classList.contains('hidden')).toBe(false);
    expect(label.textContent.trim()).toBe('Antigo 710');
  });

  it('hides Antigo label when numero_item_antigo is absent, another LPU, or flpu', () => {
    const cases = [
      { fatura: 'lpu', lpu_origem: 'lpu_civil', numero_item: 2295, numero_item_antigo: null },
      { fatura: 'lpu', lpu_origem: 'lpu_material_clima', numero_item: 100, numero_item_antigo: 710 },
      { fatura: 'flpu', lpu_origem: null, numero_item: null, numero_item_antigo: 710 },
    ];

    cases.forEach((data) => {
      const wrap = document.createElement('div');
      wrap.innerHTML = getItemRowHtml(0, data);
      const label = wrap.querySelector('.item-numero-item-antigo');
      expect(label).not.toBeNull();
      expect(label.classList.contains('hidden')).toBe(true);
    });
  });

  it('updateOldItemNumberLabel toggles visibility and text cleanly', () => {
    const wrap = document.createElement('div');
    wrap.innerHTML = getItemRowHtml(0, { fatura: 'lpu', lpu_origem: 'lpu_civil', numero_item: 705 });
    const row = wrap.firstElementChild;

    updateOldItemNumberLabel(row, 'lpu_civil', 710);
    const label = row.querySelector('.item-numero-item-antigo');
    expect(label.classList.contains('hidden')).toBe(false);
    expect(label.textContent.trim()).toBe('Antigo 710');

    updateOldItemNumberLabel(row, 'lpu_material_clima', 710);
    expect(label.classList.contains('hidden')).toBe(true);
    expect(label.textContent.trim()).toBe('');
  });

  it('lookupItemRow updates Antigo label from API response', async () => {
    addItemRow({ fatura: 'lpu', lpu_origem: 'lpu_civil', numero_item: 705 });

    globalThis.fetch = async () => ({
      json: async () => ({
        success: true,
        data: {
          descricao: 'M-705_rele de tempo 0,6 a 6 minutos 127/220v',
          valor: 296.61,
          unidade: 'Unidade',
          numero_item_antigo: 710,
        },
      }),
    });

    await lookupItemRow(0);
    const row = document.querySelector('.item-row[data-item-index="0"]');
    const label = row.querySelector('.item-numero-item-antigo');
    expect(label.classList.contains('hidden')).toBe(false);
    expect(label.textContent.trim()).toBe('Antigo 710');

    globalThis.fetch = async () => ({
      json: async () => ({
        success: true,
        data: {
          descricao: 'S-2295_SOBREAVISO',
          valor: 95.88,
          unidade: 'HORA',
          numero_item_antigo: null,
        },
      }),
    });

    await lookupItemRow(0);
    expect(label.classList.contains('hidden')).toBe(true);
    expect(label.textContent.trim()).toBe('');
  });

  it('toggleItemInvoice clears and hides Antigo label when switching to flpu', () => {
    addItemRow({
      fatura: 'lpu',
      lpu_origem: 'lpu_civil',
      numero_item: 705,
      numero_item_antigo: 710,
    });

    const row = document.querySelector('.item-row[data-item-index="0"]');
    row.querySelector('.item-fatura').value = 'flpu';
    toggleItemInvoice(0);

    const label = row.querySelector('.item-numero-item-antigo');
    expect(label.classList.contains('hidden')).toBe(true);
    expect(label.textContent.trim()).toBe('');
  });
});
