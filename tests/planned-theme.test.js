import { describe, it, expect } from "bun:test";
import { readFileSync } from "fs";
import { resolve } from "path";

// Setup DOM/globals required by list.js
document.body.innerHTML = '<div id="plannedContent"></div><div id="plannedCounter">0 atividades</div>';
globalThis.getUser = () => ({ id: 1, nome: "Admin", role: "admin" });
globalThis.applyRoleVisibility = () => {};

import { buildPlannedCardHtml, renderPlanned } from "../public/js/planned-activity/list.js";

const ROOT = resolve(import.meta.dir, "..");

describe("Atividade Planejada — isolamento entre tema light e dark", () => {
  it("public/js/planned-activity/list.js não contém classes utilitárias dark: (regra AGENTS.md)", () => {
    const code = readFileSync(resolve(ROOT, "public/js/planned-activity/list.js"), "utf-8");
    const darkMatches = code.match(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/g) || [];
    expect(darkMatches).toEqual([]);
  });

  it("app/Views/planned-activity/list.html e summary.html não contêm classes utilitárias dark:", () => {
    const listHtml = readFileSync(resolve(ROOT, "app/Views/planned-activity/list.html"), "utf-8");
    const summaryHtml = readFileSync(resolve(ROOT, "app/Views/planned-activity/summary.html"), "utf-8");
    expect(listHtml.match(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/g) || []).toEqual([]);
    expect(summaryHtml.match(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/g) || []).toEqual([]);
  });

  it("public/js/components/team-autocomplete.js não contém classes utilitárias dark:", () => {
    const code = readFileSync(resolve(ROOT, "public/js/components/team-autocomplete.js"), "utf-8");
    const darkMatches = code.match(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/g) || [];
    expect(darkMatches).toEqual([]);
  });

  it("index.html (#planModalTemplate, #modalConfirm, #modalDeleteConfirm) não contém classes utilitárias dark:", () => {
    const html = readFileSync(resolve(ROOT, "index.html"), "utf-8");
    const darkMatches = html.match(/\bdark:[a-zA-Z0-9_\-\[\]#\/]+/g) || [];
    expect(darkMatches).toEqual([]);
  });

  it("buildPlannedCardHtml e renderPlanned não emitem classes dark: no HTML gerado", () => {
    const item = {
      id: 1,
      tipo: "preventiva",
      local: "Site Teste",
      os: "12345",
      data_planejada: "2026-12-03",
      status: "Planejado",
      equipe: "Equipe A",
      machine_count: 4,
      sla_days: 2,
      sla_day_number: 1,
      sla_feito: 0,
      sla_restam: 4,
      obs: "",
    };
    const cardHtml = buildPlannedCardHtml(item);
    expect(cardHtml).not.toMatch(/\bdark:/);

    renderPlanned([item], false);
    const contentHtml = document.getElementById("plannedContent").innerHTML;
    expect(contentHtml).not.toMatch(/\bdark:/);
  });

  it("default.css preserva cor escura do ícone '+' no botão Nova Atividade (bg-indigo-300 text-indigo-800) no modo dark", () => {
    const css = readFileSync(resolve(ROOT, "public/css/default.css"), "utf-8");
    expect(css).toMatch(/\.dark\s+\.bg-indigo-300\.text-indigo-800\s*\{[^}]*color:\s*#3730a3\s*!important/i);
  });

  it("default.css define overrides dark mode para drag-handle, progresso SLA e modais do planejamento", () => {
    const css = readFileSync(resolve(ROOT, "public/css/default.css"), "utf-8");
    expect(css).toContain(".dark .drag-handle svg");
    expect(css).toContain(".dark .sla-progress-container .bg-slate-100");
    expect(css).toContain(".dark .sla-progress-bar.bg-slate-300");
    expect(css).toContain(".dark #modalPlanActivity > div");
    expect(css).toContain(".dark #deleteConfirmOk");
  });
});
