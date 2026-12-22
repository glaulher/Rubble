import { PollingManager } from '/public/js/core/polling.js';
import { authGuard, updateUserDisplay, applyRoleVisibility, destroyTurnstile, initLogin, getUser } from '/public/js/core/auth.js';
import { initHome } from '/public/js/home/home-ui.js';
import { loadHomeForm } from '/public/js/home/form.js';
import { loadPvForm } from '/public/js/pv/form.js?v=2';
import { initPvDashboard } from '/public/js/pv/dashboard.js?v=21';
import { initPv } from '/public/js/pv/list.js?v=7';
import { loadUserForm } from '/public/js/user/form.js';
import { initUsers } from '/public/js/user/list.js';
import { loadEquipmentForm } from '/public/js/equipment/form.js';
import { initEquipmentManager } from '/public/js/equipment/list.js';
import { initPriceForm } from '/public/js/equipment-prices/form.js';
import { initPriceList } from '/public/js/equipment-prices/list.js';
import { initPreventiveCycle } from '/public/js/preventive-cycle/list.js?v=19';
import { initScm } from '/public/js/scm/scm-list.js';
import { initSc } from '/public/js/sc/list.js?v=12';
import { initEstoqueList } from '/public/js/estoque/list.js';
import { initPlannedActivity } from '/public/js/planned-activity/list.js?v=1';
import { initPlannedSummary } from '/public/js/planned-activity/summary.js';
import { initPendingTickets } from '/public/js/pending-tickets/list.js';
import { initOsDashboard } from '/public/js/os/dashboard.js';
import { initFilters } from '/public/js/filter-exchanges/list.js';
import { initPdfAudit } from '/public/js/pdf-audit/audit.js';
import { initEquipamentDashboard } from '/public/js/equipment/dashboard.js?v=3';
import { initPreventivaDashboard } from '/public/js/preventiva/dashboard.js';
import { initInventoryList } from '/public/js/inventory/list.js?v=36';
import { loadInventoryForm } from '/public/js/inventory/form.js?v=34';
import { initAdminAudit } from '/public/js/admin/audit.js';
import { initPreditivaParse } from '/public/js/preditiva-parse/preditiva-parse.js';
import { initDiarioList } from '/public/js/diario/list.js?v=69';
import { initTeams } from '/public/js/teams/list.js?v=2';
import { initPublicSign } from '/public/js/termo/public-sign.js?v=33';
import { initHoras } from '/public/js/horas/horas-ui.js?v=70';
import { initPlantao } from '/public/js/plantao/plantao-ui.js?v=8';

const VIEW_VERSION = 91;

export async function loadPage(url) {
  try {
    const response = await fetch(url);

    if (!response.ok) {
      return `<p>Erro ao carregar página</p>`;
    }

    return await response.text();
  } catch (error) {
    console.error(error);

    return `<p>Erro ao carregar página</p>`;
  }
}

export async function router() {
  PollingManager.stopAll();

  const hash = window.location.hash;

  if (hash !== '#/login') {
    destroyTurnstile();
  }

  const app = document.getElementById("app");

  if (!authGuard()) {
    return;
  }

  updateUserDisplay();

  let html = "";

  /*
  |--------------------------------------------------------------------------
  | HOME
  |--------------------------------------------------------------------------
  */
  if (hash === "" || hash === "#/" || hash === "#/home") {
    const _homeUser = getUser();
    if (_homeUser && _homeUser.role === 'administrativo') {
      html = await loadPage("/app/Views/welcome.html?v=" + VIEW_VERSION);
    } else {
      html = await loadPage("/app/Views/home/index.html?v=" + VIEW_VERSION);
    }
  } else if (hash.startsWith("#/equipament-dashboard")) {
    /*
  |--------------------------------------------------------------------------
  | EQUIPAMENT DASHBOARD
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/equipment/dashboard.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/pv-dashboard")) {
    /*
  |--------------------------------------------------------------------------
  | PV DASHBOARD
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/pv/dashboard.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/form")) {
    /*
  |--------------------------------------------------------------------------
  | FORM
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/home/form.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/pvForm")) {
    /*
  |--------------------------------------------------------------------------
  | PV FORM
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/pv/form.html?v=" + VIEW_VERSION);
  } else if (hash === "#/pv" || hash.startsWith("#/pv?")) {
    /*
  |--------------------------------------------------------------------------
  | PV (PROPOSTA DE VENDA)
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/pv/list.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/usersForm")) {
    /*
  |--------------------------------------------------------------------------
  | USER FORM
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/user/form.html?v=" + VIEW_VERSION);
  } else if (hash === "#/users" || hash.startsWith("#/users?")) {
    /*
  |--------------------------------------------------------------------------
  | USERS
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/user/list.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/equipmentForm")) {
    /*
  |--------------------------------------------------------------------------
  | EQUIPMENT FORM
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/equipment/form.html?v=" + VIEW_VERSION);
  } else if (hash === "#/equipment-manager" || hash.startsWith("#/equipment-manager?")) {
    /*
  |--------------------------------------------------------------------------
  | EQUIPMENT MANAGER
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/equipment/list.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/equipment-prices-form")) {
    /*
  |--------------------------------------------------------------------------
  | EQUIPMENT PRICES FORM
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/equipment-prices/form.html?v=" + VIEW_VERSION);
  } else if (hash === "#/equipment-prices" || hash.startsWith("#/equipment-prices?")) {
    /*
  |--------------------------------------------------------------------------
  | EQUIPMENT PRICES
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/equipment-prices/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/preventive-cycle") {
    /*
  |--------------------------------------------------------------------------
  | PREVENTIVE CYCLE
  |--------------------------------------------------------------------------
  */
    html = await loadPage("/app/Views/preventive-cycle/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/scm") {
    /*
    |--------------------------------------------------------------------------
    | SCM
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/scm/scm.html?v=" + VIEW_VERSION);
  } else if (hash === "#/sc" || hash.startsWith("#/sc?")) {
    /*
    |--------------------------------------------------------------------------
    | SOLICITACAO DE COMPRA
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/sc/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/estoque" || hash.startsWith("#/estoque?")) {
    /*
    |--------------------------------------------------------------------------
    | ESTOQUE DE MATERIAIS
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/estoque/index.html?v=" + VIEW_VERSION);
  } else if (hash === "#/planned-activity") {
    /*
    |--------------------------------------------------------------------------
    | PLANNED ACTIVITY
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/planned-activity/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/planned-summary") {
    /*
    |--------------------------------------------------------------------------
    | PLANNED SUMMARY (Resumo de Atividades)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/planned-activity/summary.html?v=" + VIEW_VERSION);
  } else if (hash === "#/pending-tickets") {
    /*
    |--------------------------------------------------------------------------
    | PENDING TICKETS (Gestão de OS)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/pending-tickets/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/diario" || hash === "#diario" || hash.startsWith("#/diario?") || hash.startsWith("#diario?")) {
    /*
    |--------------------------------------------------------------------------
    | DIÁRIO DE ATIVIDADES
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/diario/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/os-dashboard") {
    /*
    |--------------------------------------------------------------------------
    | OS DASHBOARD (Gestão de OS KPI)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/os/dashboard.html?v=" + VIEW_VERSION);
  } else if (hash === "#/preventiva-dashboard") {
    /*
    |--------------------------------------------------------------------------
    | PREVENTIVA DASHBOARD
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/preventiva/dashboard.html?v=" + VIEW_VERSION);
  } else if (hash === "#/filter-exchanges") {
    /*
    |--------------------------------------------------------------------------
    | FILTER EXCHANGES (Troca de Filtros)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/filter-exchanges/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/pdf-audit") {
    /*
    |--------------------------------------------------------------------------
    | PDF AUDIT
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/pdf-audit/audit.html?v=" + VIEW_VERSION);
  } else if (hash === "#/preditiva-parse" || hash.startsWith("#/preditiva-parse?") || hash.startsWith("#/preditiva-parse")) {
    /*
    |--------------------------------------------------------------------------
    | PREDITIVA PARSE (INFRATEL -> PREDITIVA)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/preditiva-parse/index.html?v=" + VIEW_VERSION);
  } else if (hash === "#/horas" || hash === "#horas" || hash.startsWith("#/horas?") || hash.startsWith("#horas?")) {
    /*
    |--------------------------------------------------------------------------
    | GESTÃO DE HORAS (BANCO DE HORAS & HORAS EXTRAS)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/horas/index.html?v=" + VIEW_VERSION);
  } else if (hash === "#/plantao" || hash === "#plantao" || hash.startsWith("#/plantao?") || hash.startsWith("#plantao?")) {
    /*
    |--------------------------------------------------------------------------
    | PLANTÃO & CONTROLE DE H.E. / SOBREAVISO
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/plantao/index.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/inventoryForm") || hash.startsWith("#inventoryForm")) {
    /*
    |--------------------------------------------------------------------------
    | INVENTORY FORM
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/inventory/form.html?v=" + VIEW_VERSION);
  } else if (hash === "#/inventory" || hash === "#inventory" || hash.startsWith("#/inventory?") || hash.startsWith("#inventory?")) {
    /*
    |--------------------------------------------------------------------------
    | INVENTORY LIST
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/inventory/list.html?v=" + VIEW_VERSION);
  } else if (hash === "#/admin-audit" || hash === "#/administrativo" || hash.startsWith("#/admin-audit?") || hash.startsWith("#/administrativo?")) {
    /*
    |--------------------------------------------------------------------------
    | ADMIN AUDIT & ACCESS CONTROL
    |--------------------------------------------------------------------------
    */
    const _currentUser = getUser();
    if (!_currentUser || _currentUser.role !== 'admin') {
      window.location.hash = '#/';
      return;
    }
    html = await loadPage("/app/Views/admin/audit.html?v=" + VIEW_VERSION);
  } else if (hash === "#/teams" || hash.startsWith("#/teams?")) {
    /*
    |--------------------------------------------------------------------------
    | TEAMS (Equipes)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/teams/list.html?v=" + VIEW_VERSION);
  } else if (hash.startsWith("#/assinar-termo") || hash.startsWith("#assinar-termo") || hash.startsWith("#/termo") || hash.startsWith("#termo")) {
    /*
    |--------------------------------------------------------------------------
    | ASSINATURA PÚBLICA DE TERMO (TÉCNICO / MOBILE)
    |--------------------------------------------------------------------------
    */
    html = await loadPage("/app/Views/termo/public-sign.html?v=" + VIEW_VERSION);
  } else if (hash === "#/login") {
    html = await loadPage("/app/Views/auth/login.html?v=" + VIEW_VERSION);
  } else {
    html = `
      <div class="p-10 text-center">
        <h1 class="text-3xl font-light tracking-[0.1em] text-slate-800">
          Página não encontrada
        </h1>
      </div>
    `;
  }

  app.innerHTML = html;

  if (hash === '#/login') {
    document.documentElement.classList.remove('dark');
  }

  applyRoleVisibility();

  /*
  |--------------------------------------------------------------------------
  | INIT DAS PÁGINAS
  |--------------------------------------------------------------------------
  */
  requestAnimationFrame(() => {
    if (hash.startsWith("#/form")) {
      loadHomeForm();
    } else if (hash.startsWith("#/pvForm")) {
      loadPvForm();
    } else if (hash.startsWith("#/equipament-dashboard")) {
      initEquipamentDashboard();
    } else if (hash.startsWith("#/pv-dashboard")) {
      initPvDashboard();
    } else if (hash === "#/pv" || hash.startsWith("#/pv?")) {
      initPv();
    } else if (hash.startsWith("#/usersForm")) {
      loadUserForm();
    } else if (hash === "#/users" || hash.startsWith("#/users?")) {
      initUsers();
    } else if (hash.startsWith("#/equipmentForm")) {
      loadEquipmentForm();
    } else if (hash === "#/equipment-manager" || hash.startsWith("#/equipment-manager?")) {
      initEquipmentManager();
    } else if (hash.startsWith("#/equipment-prices-form")) {
      initPriceForm();
    } else if (hash === "#/equipment-prices" || hash.startsWith("#/equipment-prices?")) {
      initPriceList();
    } else if (hash === "#/preventive-cycle") {
      initPreventiveCycle();
    } else if (hash === "#/scm") {
      initScm();
    } else if (hash === "#/sc" || hash.startsWith("#/sc?")) {
      initSc();
    } else if (hash === "#/estoque" || hash.startsWith("#/estoque?")) {
      initEstoqueList();
    } else if (hash === "#/planned-activity") {
      initPlannedActivity();
    } else if (hash === "#/planned-summary") {
      initPlannedSummary();
    } else if (hash === "#/pending-tickets") {
      initPendingTickets();
    } else if (hash === "#/diario" || hash === "#diario" || hash.startsWith("#/diario?") || hash.startsWith("#diario?")) {
      initDiarioList();
    } else if (hash === "#/os-dashboard") {
      initOsDashboard();
    } else if (hash === "#/preventiva-dashboard") {
      initPreventivaDashboard();
    } else if (hash === "#/filter-exchanges") {
      initFilters();
    } else if (hash === "#/pdf-audit") {
      initPdfAudit();
    } else if (hash === "#/preditiva-parse" || hash.startsWith("#/preditiva-parse")) {
      initPreditivaParse();
    } else if (hash === "#/horas" || hash === "#horas" || hash.startsWith("#/horas?") || hash.startsWith("#horas?")) {
      initHoras();
    } else if (hash === "#/plantao" || hash === "#plantao" || hash.startsWith("#/plantao?") || hash.startsWith("#plantao?")) {
      initPlantao();
    } else if (hash.startsWith("#/inventoryForm") || hash.startsWith("#inventoryForm")) {
      loadInventoryForm();
    } else if (hash === "#/inventory" || hash === "#inventory" || hash.startsWith("#/inventory?") || hash.startsWith("#inventory?")) {
      initInventoryList();
    } else if (hash.startsWith("#/admin-audit") || hash.startsWith("#/administrativo")) {
      initAdminAudit();
    } else if (hash === "#/teams" || hash.startsWith("#/teams?")) {
      initTeams();
    } else if (hash.startsWith("#/assinar-termo") || hash.startsWith("#assinar-termo") || hash.startsWith("#/termo") || hash.startsWith("#termo")) {
      initPublicSign();
    } else if (hash === "#/login") {
      initLogin();
    } else {
      const _rUser = getUser();
      if (!_rUser || _rUser.role !== 'administrativo') {
        initHome();
      }
    }
  });
}

window.addEventListener("load", router);

window.addEventListener("hashchange", router);
