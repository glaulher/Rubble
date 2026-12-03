import { showToast, confirmDelete } from '/public/js/core/dom.js';
import { escapeHtml } from '/public/js/core/utils.js';
import { IMAGE_MAX_PHOTOS, IMAGE_MAX_SIZE_KB, IMAGE_MAX_SIZE_BYTES, isImageFile, compressImageIfNeeded } from '/public/js/utils/image-upload.js?v=1';

let technicianList = [];
let _selectedFiles = [];
let _existingPhotos = [];

export function getTodayDateString() {
  const d = new Date();
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

export async function fetchTechnicians() {
  try {
    const response = await fetch('/app/api/index.php?route=inventory&action=technicians');
    const result = await response.json();
    if (result.success && Array.isArray(result.data)) {
      technicianList = result.data;
    } else {
      technicianList = [];
    }
  } catch (e) {
    technicianList = [];
  }
  return technicianList;
}

export function updateCategoryPlaceholders() {
  const catEl = document.getElementById('inventoryCategoria');
  const serialInput = document.getElementById('inventorySerial');
  const serialLabel = document.getElementById('labelSerial');
  const materialInput = document.getElementById('inventoryMaterialNome');
  const materialLabel = document.getElementById('labelMaterialNome');

  if (!catEl) return;
  const cat = catEl.value;

  if (cat === 'veiculo') {
    if (materialLabel) materialLabel.textContent = 'Veículo *';
    if (materialInput) materialInput.placeholder = 'Ex: Fiat Strada, VW Gol, Renault Kangoo';
    if (serialLabel) serialLabel.textContent = 'Placa *';
    if (serialInput) serialInput.placeholder = 'Ex: BRA-2E19 ou ABC-1234';
  } else if (cat === 'ferramenta') {
    if (materialLabel) materialLabel.textContent = 'Ferramenta *';
    if (materialInput) materialInput.placeholder = 'Ex: Furadeira de Impacto, Multímetro';
    if (serialLabel) serialLabel.textContent = 'Número de Série / Patrimônio *';
    if (serialInput) serialInput.placeholder = 'Ex: SN123456';
  } else if (cat === 'material') {
    if (materialLabel) materialLabel.textContent = 'Material / Insumo *';
    if (materialInput) materialInput.placeholder = 'Ex: Fita Isolante, Cabo PP, Tubo de Cobre';
    if (serialLabel) serialLabel.textContent = 'Serial / Lote / Código *';
    if (serialInput) serialInput.placeholder = 'Ex: Lote 123 ou N/A';
  } else if (cat === 'celular_ti') {
    if (materialLabel) materialLabel.textContent = 'Aparelho / Equipamento TI *';
    if (materialInput) materialInput.placeholder = 'Ex: Samsung Galaxy A15, Notebook Dell';
    if (serialLabel) serialLabel.textContent = 'IMEI / Serial *';
    if (serialInput) serialInput.placeholder = 'Ex: 356789012345678 ou SN123456';
  } else if (cat === 'equipamento') {
    if (materialLabel) materialLabel.textContent = 'Equipamento *';
    if (materialInput) materialInput.placeholder = 'Ex: Bomba de Vácuo, Recolhedora';
    if (serialLabel) serialLabel.textContent = 'Serial / TAG *';
    if (serialInput) serialInput.placeholder = 'Ex: EQ-987654';
  } else {
    if (materialLabel) materialLabel.textContent = 'Material / Descrição *';
    if (materialInput) materialInput.placeholder = 'Ex: Descrição do item';
    if (serialLabel) serialLabel.textContent = 'Serial / Identificador *';
    if (serialInput) serialInput.placeholder = 'Ex: SN123456 ou N/A';
  }
}

export function setupTechnicianAutocomplete() {
  const input = document.getElementById('inventoryTecnicoNome');
  const dropdown = document.getElementById('inventoryTecnicoDropdown');
  if (!input || !dropdown) return;

  let activeIndex = -1;
  let currentMatches = [];

  function highlightItem(index) {
    const items = dropdown.querySelectorAll('.autocomplete-item');
    items.forEach((it, idx) => {
      if (idx === index) {
        it.classList.add('bg-sky-100', 'text-sky-900');
        it.classList.remove('text-slate-700');
        if (typeof it.scrollIntoView === 'function') {
          it.scrollIntoView({ block: 'nearest' });
        }
      } else {
        it.classList.remove('bg-sky-100', 'text-sky-900');
        it.classList.add('text-slate-700');
      }
    });
  }

  function renderDropdown(query) {
    const q = (query || '').trim().toLowerCase();
    currentMatches = q
      ? technicianList.filter((name) => String(name).toLowerCase().includes(q))
      : technicianList.slice(0, 10);

    activeIndex = -1;

    if (currentMatches.length === 0) {
      dropdown.innerHTML = '';
      dropdown.classList.add('hidden');
      return;
    }

    dropdown.innerHTML = currentMatches
      .map((name, i) => {
        return (
          '<div class="autocomplete-item px-4 py-2.5 text-sm cursor-pointer text-slate-700 hover:bg-sky-50 transition" data-index="' +
          i +
          '" data-value="' +
          escapeHtml(name) +
          '">' +
          escapeHtml(name) +
          '</div>'
        );
      })
      .join('');
    dropdown.classList.remove('hidden');
  }

  function hideDropdown() {
    dropdown.classList.add('hidden');
    activeIndex = -1;
    currentMatches = [];
  }

  // Use mousedown so event fires before blur on input
  dropdown.addEventListener('mousedown', function (e) {
    const item = e.target.closest('[data-value]');
    if (!item) return;
    e.preventDefault();
    input.value = item.dataset.value;
    hideDropdown();
  });

  input.addEventListener('input', function () {
    renderDropdown(input.value);
  });

  input.addEventListener('focus', function () {
    renderDropdown(input.value);
  });

  input.addEventListener('blur', function () {
    setTimeout(hideDropdown, 150);
  });

  input.addEventListener('keydown', function (e) {
    if (dropdown.classList.contains('hidden') || currentMatches.length === 0) {
      if (e.key === 'ArrowDown') {
        renderDropdown(input.value);
      }
      return;
    }

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIndex = (activeIndex + 1) % currentMatches.length;
      highlightItem(activeIndex);
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIndex = (activeIndex - 1 + currentMatches.length) % currentMatches.length;
      highlightItem(activeIndex);
    } else if (e.key === 'Enter') {
      if (activeIndex >= 0 && activeIndex < currentMatches.length) {
        e.preventDefault();
        input.value = currentMatches[activeIndex];
        hideDropdown();
      }
    } else if (e.key === 'Escape') {
      e.preventDefault();
      hideDropdown();
    }
  });
}

export function navigateInventoryHandler() {
  window.location.hash = '#/inventory';
}

function updatePhotoCounter() {
  const countEl = document.getElementById('inventoryPhotoCount');
  if (!countEl) return;
  const total = _existingPhotos.length + _selectedFiles.length;
  countEl.textContent = `${total}/${IMAGE_MAX_PHOTOS} fotos selecionadas`;
}

function renderNewPhotosPreview() {
  updatePhotoCounter();
  const preview = document.getElementById('inventoryPhotoPreview');
  if (!preview) return;
  preview.innerHTML = _selectedFiles
    .map(
      (f, idx) =>
        `<span class="inline-flex items-center gap-1.5 text-xs bg-slate-100 text-slate-700 pl-2.5 pr-1.5 py-1 rounded-lg border border-slate-200">
          <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
          <span class="truncate max-w-[140px]" title="${escapeHtml(f.name)}">${escapeHtml(f.name)}</span>
          <span class="text-[10px] text-slate-400 shrink-0">(${Math.max(1, Math.round(f.size / 1024))} KB)</span>
          <button type="button" class="text-slate-400 hover:text-red-500 p-0.5 rounded cursor-pointer" data-remove-new-photo="${idx}" aria-label="Remover foto">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
          </button>
        </span>`
    )
    .join('');
}

async function renderExistingPhotos(itemId) {
  updatePhotoCounter();
  const container = document.getElementById('inventoryExistingPhotos');
  if (!container) return;

  if (!_existingPhotos.length || !itemId) {
    container.innerHTML = '';
    return;
  }

  container.innerHTML = _existingPhotos
    .map(
      (filename) =>
        `<div class="relative group w-20 h-20 rounded-xl border border-slate-200 bg-slate-100 overflow-hidden flex items-center justify-center" data-existing-photo="${escapeHtml(filename)}">
          <span class="text-[10px] text-slate-400 px-1 text-center truncate">Carregando...</span>
          <button type="button" data-remove-existing-photo="${escapeHtml(filename)}"
            class="absolute top-1 right-1 bg-red-500/90 hover:bg-red-600 text-white rounded-full p-0.5 opacity-90 hover:opacity-100 cursor-pointer transition"
            title="Remover foto salva" aria-label="Remover foto salva">
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
          </button>
        </div>`
    )
    .join('');

  for (const filename of _existingPhotos) {
    const card = container.querySelector(`[data-existing-photo="${CSS.escape ? CSS.escape(filename) : filename}"]`);
    if (!card) continue;
    try {
      const resp = await fetch(`/app/api/index.php?route=inventory&action=photo&id=${encodeURIComponent(itemId)}&file=${encodeURIComponent(filename)}`);
      if (!resp.ok) continue;
      const blob = await resp.blob();
      const objUrl = URL.createObjectURL(blob);
      const img = document.createElement('img');
      img.src = objUrl;
      img.alt = filename;
      img.className = 'w-full h-full object-cover cursor-pointer';
      img.addEventListener('click', () => window.open(objUrl, '_blank', 'noopener'));
      const placeholder = card.querySelector('span');
      if (placeholder) placeholder.replaceWith(img);
    } catch {
      // ignore thumbnail load error
    }
  }
}

export async function handleInventoryFilesSelected(incomingFiles) {
  const errEl = document.getElementById('inventoryPhotoError');
  const input = document.getElementById('inventoryPhotoInput');
  if (errEl) errEl.classList.add('hidden');
  let error = '';

  if (!incomingFiles || incomingFiles.length === 0) return;

  const totalAfter = _existingPhotos.length + _selectedFiles.length + incomingFiles.length;
  if (totalAfter > IMAGE_MAX_PHOTOS) {
    error = `Limite de ${IMAGE_MAX_PHOTOS} fotos excedido. Você já possui ${_existingPhotos.length + _selectedFiles.length}.`;
    if (errEl) {
      errEl.textContent = error;
      errEl.classList.remove('hidden');
    }
    if (input) input.value = '';
    return;
  }

  for (const f of incomingFiles) {
    if (!isImageFile(f)) {
      error = `O arquivo "${f.name}" não é uma imagem aceita (JPG, PNG, WEBP).`;
      break;
    }
  }

  if (error) {
    if (errEl) {
      errEl.textContent = error;
      errEl.classList.remove('hidden');
    }
    if (input) input.value = '';
    return;
  }

  for (const f of incomingFiles) {
    try {
      const processed = await compressImageIfNeeded(f, IMAGE_MAX_SIZE_KB);
      if (processed.size > IMAGE_MAX_SIZE_BYTES) {
        error = `A foto "${f.name}" excede ${IMAGE_MAX_SIZE_KB} KB.`;
        break;
      }
      _selectedFiles.push(processed);
    } catch {
      _selectedFiles.push(f);
    }
  }

  if (error && errEl) {
    errEl.textContent = error;
    errEl.classList.remove('hidden');
  }

  if (input) input.value = '';
  renderNewPhotosPreview();
}

function setupInventoryPhotoUpload() {
  const dropzone = document.getElementById('inventoryPhotoDropzone');
  const input = document.getElementById('inventoryPhotoInput');
  const preview = document.getElementById('inventoryPhotoPreview');
  const existing = document.getElementById('inventoryExistingPhotos');

  if (preview && !preview.dataset.bound) {
    preview.dataset.bound = '1';
    preview.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-remove-new-photo]');
      if (!btn) return;
      const idx = Number(btn.dataset.removeNewPhoto);
      if (!Number.isNaN(idx) && idx >= 0 && idx < _selectedFiles.length) {
        _selectedFiles.splice(idx, 1);
        renderNewPhotosPreview();
      }
    });
  }

  if (existing && !existing.dataset.bound) {
    existing.dataset.bound = '1';
    existing.addEventListener('click', async (e) => {
      const btn = e.target.closest('[data-remove-existing-photo]');
      if (!btn) return;
      const filename = btn.dataset.removeExistingPhoto;
      const itemId = document.getElementById('inventoryId')?.value;
      if (!filename || !itemId) return;

      const confirmed = await confirmDelete('Remover Foto', 'Tem certeza que deseja remover a foto', filename);
      if (!confirmed) return;

      try {
        const res = await fetch(
          `/app/api/index.php?route=inventory&action=delete-photo&id=${encodeURIComponent(itemId)}&file=${encodeURIComponent(filename)}`,
          { method: 'DELETE' }
        );
        const json = await res.json();
        if (json.success) {
          _existingPhotos = Array.isArray(json.data?.fotos)
            ? json.data.fotos
            : _existingPhotos.filter((f) => f !== filename);
          await renderExistingPhotos(itemId);
          showToast('Foto removida com sucesso.', 'success');
        } else {
          showToast(json.message || 'Erro ao remover foto', 'error');
        }
      } catch {
        showToast('Erro ao remover foto', 'error');
      }
    });
  }

  if (dropzone && input && !dropzone.dataset.bound) {
    dropzone.dataset.bound = '1';
    dropzone.addEventListener('click', () => input.click());

    ['dragenter', 'dragover'].forEach((evt) => {
      dropzone.addEventListener(evt, (e) => {
        e.preventDefault();
        e.stopPropagation();
        dropzone.classList.add('border-sky-500', 'bg-sky-50');
      });
    });

    ['dragleave', 'drop'].forEach((evt) => {
      dropzone.addEventListener(evt, (e) => {
        e.preventDefault();
        e.stopPropagation();
        dropzone.classList.remove('border-sky-500', 'bg-sky-50');
      });
    });

    dropzone.addEventListener('drop', async (e) => {
      const dt = e.dataTransfer;
      if (dt && dt.files && dt.files.length > 0) {
        await handleInventoryFilesSelected(Array.from(dt.files));
      }
    });
  }

  if (input && !input.dataset.bound) {
    input.dataset.bound = '1';
    input.addEventListener('change', async () => {
      const rawFiles = Array.from(input.files || []);
      await handleInventoryFilesSelected(rawFiles);
    });
  }
}

export async function loadInventoryForm() {
  const form = document.getElementById('inventoryForm');
  if (!form) return;

  const hash = window.location.hash || '';
  const queryString = hash.split('?')[1] || '';
  const params = new URLSearchParams(queryString);
  const editId = params.get('id');

  // Reset fields
  document.getElementById('inventoryId').value = '';
  document.getElementById('inventoryCategoria').value = 'ferramenta';
  document.getElementById('inventoryTecnicoNome').value = '';
  document.getElementById('inventoryMaterialNome').value = '';
  document.getElementById('inventoryModelo').value = '';
  document.getElementById('inventorySerial').value = '';
  document.getElementById('inventoryDataRetirada').value = getTodayDateString();
  document.getElementById('inventoryDataDevolucao').value = '';
  document.getElementById('inventoryObservacoes').value = '';

  _selectedFiles = [];
  _existingPhotos = [];
  const errEl = document.getElementById('inventoryPhotoError');
  if (errEl) errEl.classList.add('hidden');
  const photoInput = document.getElementById('inventoryPhotoInput');
  if (photoInput) photoInput.value = '';
  renderNewPhotosPreview();
  await renderExistingPhotos(null);
  setupInventoryPhotoUpload();

  // Setup category change handler and initial placeholders
  const categorySelect = document.getElementById('inventoryCategoria');
  if (categorySelect) {
    categorySelect.removeEventListener('change', updateCategoryPlaceholders);
    categorySelect.addEventListener('change', updateCategoryPlaceholders);
    updateCategoryPlaceholders();
  }

  // Setup navigate back / cancel buttons
  const backButtons = document.querySelectorAll('[data-action="navigate-inventory"]');
  backButtons.forEach((btn) => {
    btn.removeEventListener('click', navigateInventoryHandler);
    btn.addEventListener('click', navigateInventoryHandler);
  });

  // Load technicians and initialize autocomplete
  await fetchTechnicians();
  setupTechnicianAutocomplete();

  const titleEl = document.getElementById('inventoryFormTitle');
  const subtitleEl = document.getElementById('inventoryFormSubtitle');
  const submitBtn = document.getElementById('inventoryFormSubmit');

  if (editId) {
    if (titleEl) titleEl.textContent = 'Editar Registro de Inventário';
    if (subtitleEl) subtitleEl.textContent = 'Atualizar informações do item em custódia';
    if (submitBtn) submitBtn.textContent = 'Atualizar Registro';

    try {
      const response = await fetch('/app/api/index.php?route=inventory&action=get&id=' + encodeURIComponent(editId));
      const result = await response.json();

      if (!result.success || !result.data) {
        showToast('Erro ao carregar item de inventário', 'error');
        return;
      }

      const item = result.data;
      document.getElementById('inventoryId').value = item.id;
      document.getElementById('inventoryCategoria').value = item.categoria || 'ferramenta';
      document.getElementById('inventoryTecnicoNome').value = item.tecnico_nome || '';
      document.getElementById('inventoryMaterialNome').value = item.material_nome || '';
      document.getElementById('inventoryModelo').value = item.modelo || '';
      document.getElementById('inventorySerial').value = item.serial || '';
      document.getElementById('inventoryDataRetirada').value = item.data_retirada || '';
      document.getElementById('inventoryDataDevolucao').value = item.data_devolucao || '';
      document.getElementById('inventoryObservacoes').value = item.observacoes || '';

      _existingPhotos = Array.isArray(item.fotos) ? item.fotos : [];
      await renderExistingPhotos(item.id);
      updateCategoryPlaceholders();
    } catch (e) {
      showToast('Erro ao carregar item de inventário', 'error');
      return;
    }
  } else {
    if (titleEl) titleEl.textContent = 'Novo Registro de Inventário';
    if (subtitleEl) subtitleEl.textContent = 'Cadastrar material, ferramenta, celular ou veículo sob custódia';
    if (submitBtn) submitBtn.textContent = 'Salvar Registro';
  }

  form.removeEventListener('submit', saveInventoryForm);
  form.addEventListener('submit', saveInventoryForm);
}

export async function saveInventoryForm(e) {
  if (e && typeof e.preventDefault === 'function') {
    e.preventDefault();
  }

  const id = document.getElementById('inventoryId').value;
  const categoria = document.getElementById('inventoryCategoria').value;
  const tecnicoNome = document.getElementById('inventoryTecnicoNome').value.trim();
  const materialNome = document.getElementById('inventoryMaterialNome').value.trim();
  const modelo = document.getElementById('inventoryModelo').value.trim();
  const serial = document.getElementById('inventorySerial').value.trim();
  const dataRetirada = document.getElementById('inventoryDataRetirada').value;
  const dataDevolucao = document.getElementById('inventoryDataDevolucao').value;
  const observacoes = document.getElementById('inventoryObservacoes').value.trim();

  // Validations
  if (!categoria) {
    showToast('Selecione a categoria', 'error');
    return null;
  }
  if (!tecnicoNome) {
    showToast('Informe o técnico responsável', 'error');
    return null;
  }
  if (!materialNome) {
    showToast('Informe o material/veículo', 'error');
    return null;
  }
  if (!modelo) {
    showToast('Informe o modelo', 'error');
    return null;
  }
  if (!serial) {
    showToast('Informe o número de série ou placa', 'error');
    return null;
  }
  if (!dataRetirada) {
    showToast('Informe a data de retirada', 'error');
    return null;
  }
  if (dataDevolucao && dataDevolucao < dataRetirada) {
    showToast('A data de devolução não pode ser anterior à data de retirada', 'error');
    return null;
  }

  const isEdit = Boolean(id);
  const method = isEdit ? 'PUT' : 'POST';
  const url = '/app/api/index.php?route=inventory' + (isEdit ? '&id=' + encodeURIComponent(id) : '');

  const body = {
    categoria: categoria,
    tecnico_nome: tecnicoNome,
    material_nome: materialNome,
    modelo: modelo,
    serial: serial,
    data_retirada: dataRetirada,
    data_devolucao: dataDevolucao || null,
    observacoes: observacoes || null,
  };
  if (isEdit) {
    body.id = parseInt(id, 10);
  }

  try {
    const response = await fetch(url, {
      method: method,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body),
    });
    const result = await response.json();

    if (result.success) {
      const savedId = isEdit ? parseInt(id, 10) : (result.data && result.data.id ? parseInt(result.data.id, 10) : 0);

      if (_selectedFiles.length > 0 && savedId > 0) {
        const formData = new FormData();
        formData.append('id', String(savedId));
        _selectedFiles.forEach((f) => formData.append('fotos[]', f));

        try {
          const uploadResp = await fetch('/app/api/index.php?route=inventory&action=upload-photos', {
            method: 'POST',
            body: formData,
          });
          const uploadRes = await uploadResp.json();
          if (!uploadRes.success) {
            showToast(uploadRes.message || 'Item salvo, mas houve erro ao enviar as fotos.', 'error');
            return { ...result, photoUploadSuccess: false };
          }
          _selectedFiles = [];
        } catch {
          showToast('Item salvo, mas houve erro ao enviar as fotos.', 'error');
          return { ...result, photoUploadSuccess: false };
        }
      }

      showToast(result.message || (isEdit ? 'Item atualizado com sucesso.' : 'Item cadastrado com sucesso.'), 'success');
      window.location.hash = '#/inventory';
      return result;
    } else {
      showToast(result.message || 'Erro ao salvar item', 'error');
      return result;
    }
  } catch (err) {
    showToast('Erro ao salvar item', 'error');
    return null;
  }
}

if (typeof globalThis !== 'undefined') {
  Object.defineProperty(globalThis, 'technicianList', {
    get: function () {
      return technicianList;
    },
    set: function (v) {
      technicianList = v;
    },
    configurable: true,
  });
}
