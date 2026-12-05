#!/usr/bin/env python3
# -*- coding: utf-8 -*-

"""
Exportador de Escalas de Plantão (Clima, Especial, Chiller) para planilha Excel (.xlsx).
Rubble Maintenance System.
"""

import argparse
import json
import sys
from datetime import datetime
from typing import Any

import openpyxl
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter


THIN_BORDER = Border(
    left=Side(style="thin", color="CBD5E1"),
    right=Side(style="thin", color="CBD5E1"),
    top=Side(style="thin", color="CBD5E1"),
    bottom=Side(style="thin", color="CBD5E1"),
)

HEADER_FILL = PatternFill(start_color="334155", end_color="334155", fill_type="solid")
HEADER_FONT = Font(color="FFFFFF", bold=True, size=10)
ZEBRA_FILL = PatternFill(start_color="F8FAFC", end_color="F8FAFC", fill_type="solid")
WHITE_FILL = PatternFill(start_color="FFFFFF", end_color="FFFFFF", fill_type="solid")
DATA_FONT = Font(color="0F172A", size=10)

TITLE_STYLES = {
    "clima": PatternFill(start_color="1E3A8A", end_color="1E3A8A", fill_type="solid"),
    "especial": PatternFill(start_color="B45309", end_color="B45309", fill_type="solid"),
    "chiller": PatternFill(start_color="0F766E", end_color="0F766E", fill_type="solid"),
}
TITLE_FONT = Font(color="FFFFFF", bold=True, size=11)


def safe_text(value: Any) -> str:
    if value is None:
        return ""
    text = str(value).strip()
    if text and text[0] in ("=", "+", "-", "@", "\t", "\r"):
        return "'" + text
    return text


def format_date_br(iso_date: Any, short: bool = False) -> str:
    raw = str(iso_date or "").strip()
    if not raw:
        return ""
    try:
        dt = datetime.strptime(raw[:10], "%Y-%m-%d")
        return dt.strftime("%d/%m") if short else dt.strftime("%d/%m/%Y")
    except ValueError:
        return raw


def format_time_h(raw_time: Any) -> str:
    raw = str(raw_time or "").strip()
    if len(raw) >= 5 and ":" in raw:
        return f"{raw[:5]}h"
    return raw


def write_text_cell(ws: openpyxl.worksheet.worksheet.Worksheet, row: int, col: int, text: str) -> None:
    cell = ws.cell(row=row, column=col)
    cell.value = safe_text(text)
    cell.data_type = "s"


def render_block(
    ws: openpyxl.worksheet.worksheet.Worksheet,
    start_col: int,
    title: str,
    theme: str,
    headers: list[str],
    rows: list[list[str]],
    col_widths: dict[int, int],
) -> None:
    end_col = start_col + len(headers) - 1
    ws.merge_cells(start_row=1, start_column=start_col, end_row=1, end_column=end_col)
    title_cell = ws.cell(row=1, column=start_col, value=title)
    title_cell.fill = TITLE_STYLES[theme]
    title_cell.font = TITLE_FONT
    title_cell.alignment = Alignment(horizontal="center", vertical="center")
    for c in range(start_col, end_col + 1):
        ws.cell(row=1, column=c).border = THIN_BORDER
    ws.row_dimensions[1].height = 24

    ws.row_dimensions[2].height = 22
    for idx, h in enumerate(headers):
        col = start_col + idx
        cell = ws.cell(row=2, column=col)
        write_text_cell(ws, 2, col, h)
        cell.fill = HEADER_FILL
        cell.font = HEADER_FONT
        cell.border = THIN_BORDER
        cell.alignment = Alignment(horizontal="center" if idx in (0, 1) else "left", vertical="center")
        col_widths[col] = max(col_widths.get(col, 12), len(h) + 4)

    for r_idx, row_values in enumerate(rows, start=3):
        ws.row_dimensions[r_idx].height = 20
        fill = ZEBRA_FILL if r_idx % 2 == 0 else WHITE_FILL
        for c_offset, val in enumerate(row_values):
            col = start_col + c_offset
            write_text_cell(ws, r_idx, col, val)
            cell = ws.cell(row=r_idx, column=col)
            cell.fill = fill
            cell.font = DATA_FONT
            cell.border = THIN_BORDER
            cell.alignment = Alignment(
                horizontal="center" if c_offset == 1 else "left",
                vertical="center",
            )
            col_widths[col] = max(col_widths.get(col, 12), min(len(safe_text(val)) + 4, 42))


def prepare_escala_rows(items: list[dict[str, Any]]) -> list[list[str]]:
    out = []
    for item in items:
        datas = f"{format_date_br(item.get('data_inicio'))} a {format_date_br(item.get('data_fim'))}"
        out.append([
            str(item.get("periodo_label") or ""),
            datas,
            str(item.get("colaboradores_texto") or ""),
            str(item.get("contato_equipe") or ""),
        ])
    return out


def prepare_especial_rows(items: list[dict[str, Any]]) -> list[list[str]]:
    out = []
    for item in items:
        horario = f"{format_time_h(item.get('horario_inicio'))} - {format_time_h(item.get('horario_fim'))}"
        out.append([
            format_date_br(item.get("data"), short=True),
            horario,
            str(item.get("colaborador_nome") or ""),
        ])
    return out


def export_workbook(data: dict[str, Any], output_path: str) -> None:
    wb = openpyxl.Workbook()
    ws_main = wb.active
    ws_main.title = "Escalas de Plantão"
    ws_main.views.sheetView[0].showGridLines = True

    clima_rows = prepare_escala_rows(data.get("clima") or [])
    especial_rows = prepare_especial_rows(data.get("especial") or [])
    chiller_rows = prepare_escala_rows(data.get("chiller") or [])

    widths_main: dict[int, int] = {5: 4, 9: 4}
    escala_headers = ["Período", "Datas", "Colaboradores", "Contato Equipe"]
    especial_headers = ["Data", "Horário", "Colaborador"]

    render_block(ws_main, 1, "Escala Clima", "clima", escala_headers, clima_rows, widths_main)
    render_block(ws_main, 6, "Plantão Especial", "especial", especial_headers, especial_rows, widths_main)
    render_block(ws_main, 10, "Escala Chiller", "chiller", escala_headers, chiller_rows, widths_main)

    for col, w in widths_main.items():
        ws_main.column_dimensions[get_column_letter(col)].width = w
    ws_main.freeze_panes = "A3"

    # Abas individuais dedicadas
    individual_specs = [
        ("Escala Clima", "clima", escala_headers, clima_rows),
        ("Plantão Especial", "especial", especial_headers, especial_rows),
        ("Escala Chiller", "chiller", escala_headers, chiller_rows),
    ]
    for sheet_title, theme, headers, rows in individual_specs:
        ws = wb.create_sheet(title=sheet_title)
        widths: dict[int, int] = {}
        render_block(ws, 1, sheet_title, theme, headers, rows, widths)
        for col, w in widths.items():
            ws.column_dimensions[get_column_letter(col)].width = w
        ws.freeze_panes = "A3"

    wb.save(output_path)


def main() -> int:
    parser = argparse.ArgumentParser(description="Exporta Escalas de Plantão para .xlsx")
    parser.add_argument("--input", required=True, help="Caminho JSON de entrada")
    parser.add_argument("--output", required=True, help="Caminho XLSX de saída")
    args = parser.parse_args()

    with open(args.input, "r", encoding="utf-8") as fh:
        payload = json.load(fh)

    export_workbook(payload, args.output)
    return 0


if __name__ == "__main__":
    sys.exit(main())
