#!/usr/bin/env python3
# -*- coding: utf-8 -*-

"""
Exportador de inventário para planilha Excel (.xlsx) com miniaturas de fotos 100x100.
Rubble Maintenance System.
"""

import argparse
import json
import os
import shutil
import sys
import tempfile
from typing import Any

import openpyxl
from openpyxl.drawing.image import Image as OpenpyxlImage
from openpyxl.styles import Alignment, Font, PatternFill
from openpyxl.utils import get_column_letter
from PIL import Image as PILImage
from PIL import ImageOps

MAX_THUMB_SIZE = 100
PHOTO_ROW_HEIGHT_PT = 82
DEFAULT_ROW_HEIGHT_PT = 22
PHOTO_COL_WIDTH = 16

CATEGORY_LABELS = {
    "veiculo": "Veículo",
    "ferramenta": "Ferramenta",
    "material": "Material",
    "celular_ti": "Celular TI",
    "equipamento": "Equipamento",
    "outros": "Outros",
}

BASE_COLUMNS = [
    ("ID", 8),
    ("Categoria", 15),
    ("Material", 28),
    ("Modelo", 22),
    ("Serial ou Placa", 18),
    ("Técnico Responsável", 24),
    ("CC", 18),
    ("Data de Retirada", 16),
    ("Data de Devolução", 16),
    ("Status", 14),
    ("Observações", 36),
]


def safe_text(value: Any) -> str:
    """Convert arbitrary value to trimmed text."""
    if value is None:
        return ""
    return str(value).strip()


def write_safe_text_cell(ws: openpyxl.worksheet.worksheet.Worksheet, row: int, col: int, text: str) -> None:
    """Write text explicitly as string data_type to prevent Excel formula evaluation."""
    if text == "":
        cell = ws.cell(row=row, column=col, value=None)
    else:
        cell = ws.cell(row=row, column=col, value=text)
        cell.data_type = "s"
    cell.alignment = Alignment(vertical="center", wrap_text=True)


def build_photo_headers(max_photos: int) -> list[str]:
    """Return dynamic photo column headers: 'Foto' when <= 1, else 'Foto 1'..'Foto N'."""
    if max_photos <= 1:
        return ["Foto"]
    return [f"Foto {idx}" for idx in range(1, max_photos + 1)]


def prepare_thumbnail(photo_path: str, thumb_dir: str, index: int, max_size: int = MAX_THUMB_SIZE) -> tuple[str, int, int] | None:
    """
    Load an image, normalize EXIF orientation, resize proportionally within max_size x max_size
    without cropping, and save as PNG for universal Excel compatibility.
    """
    if not photo_path or not os.path.isfile(photo_path):
        return None

    try:
        with PILImage.open(photo_path) as img:
            transposed = ImageOps.exif_transpose(img)
            if transposed.mode not in ("RGB", "RGBA"):
                transposed = transposed.convert("RGBA" if "A" in transposed.getbands() else "RGB")

            resampling = getattr(PILImage, "Resampling", PILImage).LANCZOS
            transposed.thumbnail((max_size, max_size), resampling)
            width, height = transposed.size

            out_path = os.path.join(thumb_dir, f"thumb_{index}.png")
            transposed.save(out_path, format="PNG", optimize=True)
            return out_path, width, height
    except Exception:
        return None


def export_inventory_xlsx(items: list[dict[str, Any]], output_path: str) -> dict[str, int]:
    """Build an .xlsx workbook from inventory items and write it to output_path."""
    max_photos = max((len(item.get("photo_paths") or []) for item in items), default=0)
    photo_headers = build_photo_headers(max_photos)
    all_headers = [title for title, _ in BASE_COLUMNS] + photo_headers

    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = "Inventário"
    ws.freeze_panes = "A2"

    header_fill = PatternFill(start_color="0F172A", end_color="0F172A", fill_type="solid")
    header_font = Font(color="FFFFFF", bold=True, size=11)
    header_alignment = Alignment(horizontal="left", vertical="center")

    for col_idx, header_title in enumerate(all_headers, start=1):
        cell = ws.cell(row=1, column=col_idx, value=header_title)
        cell.fill = header_fill
        cell.font = header_font
        cell.alignment = header_alignment
        width = BASE_COLUMNS[col_idx - 1][1] if col_idx <= len(BASE_COLUMNS) else PHOTO_COL_WIDTH
        ws.column_dimensions[get_column_letter(col_idx)].width = width

    ws.row_dimensions[1].height = 28

    thumb_dir = tempfile.mkdtemp(prefix="rubble_inv_thumbs_")
    embedded_count = 0
    thumb_seq = 0

    try:
        for row_offset, item in enumerate(items, start=2):
            item_id = item.get("id")
            id_cell = ws.cell(row=row_offset, column=1, value=int(item_id) if item_id is not None else "")
            id_cell.alignment = Alignment(horizontal="left", vertical="center")

            raw_cat = safe_text(item.get("categoria"))
            cat_label = CATEGORY_LABELS.get(raw_cat, raw_cat)
            status_label = "Devolvido" if safe_text(item.get("status")) == "devolvido" else "Em posse"

            row_values = [
                cat_label,
                safe_text(item.get("material_nome")),
                safe_text(item.get("modelo")),
                safe_text(item.get("serial")),
                safe_text(item.get("tecnico_nome")),
                safe_text(item.get("cc")),
                safe_text(item.get("data_retirada")),
                safe_text(item.get("data_devolucao")),
                status_label,
                safe_text(item.get("observacoes")),
            ]

            for col_offset, text_val in enumerate(row_values, start=2):
                write_safe_text_cell(ws, row_offset, col_offset, text_val)

            row_has_image = False
            photo_paths = item.get("photo_paths") or []
            for photo_idx, photo_path in enumerate(photo_paths):
                thumb_seq += 1
                prepared = prepare_thumbnail(str(photo_path), thumb_dir, thumb_seq)
                if prepared is None:
                    continue
                thumb_path, width, height = prepared
                xl_img = OpenpyxlImage(thumb_path)
                xl_img.width = width
                xl_img.height = height
                col_idx = len(BASE_COLUMNS) + 1 + photo_idx
                cell_ref = f"{get_column_letter(col_idx)}{row_offset}"
                ws.add_image(xl_img, cell_ref)
                row_has_image = True
                embedded_count += 1

            ws.row_dimensions[row_offset].height = PHOTO_ROW_HEIGHT_PT if row_has_image else DEFAULT_ROW_HEIGHT_PT

        last_col_letter = get_column_letter(len(all_headers))
        last_row = max(1, len(items) + 1)
        ws.auto_filter.ref = f"A1:{last_col_letter}{last_row}"

        os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
        wb.save(output_path)
    finally:
        shutil.rmtree(thumb_dir, ignore_errors=True)

    return {"rows": len(items), "images": embedded_count, "photo_columns": len(photo_headers)}


def main() -> int:
    parser = argparse.ArgumentParser(description="Exportar inventário do Rubble para .xlsx com fotos")
    parser.add_argument("--input", required=True, help="Caminho do JSON de entrada")
    parser.add_argument("--output", required=True, help="Caminho do arquivo .xlsx de saída")
    args = parser.parse_args()

    if not os.path.isfile(args.input):
        print(f"Arquivo de entrada não encontrado: {args.input}", file=sys.stderr)
        return 1

    with open(args.input, "r", encoding="utf-8") as fp:
        payload = json.load(fp)

    items = payload.get("items") or []
    stats = export_inventory_xlsx(items, args.output)
    print(json.dumps(stats, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
