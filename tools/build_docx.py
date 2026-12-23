"""Сборка документа для собственника из единого источника resources/content/system.json.

Требуется python-docx. Диаграммы берутся из docs/diagrams/*.png (рендер Mermaid),
скриншот дашборда - из docs/screenshots/dashboard.png (если есть).
"""

import json
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor

ROOT = Path(__file__).resolve().parent.parent
CONTENT = ROOT / "resources" / "content" / "system.json"
PNG_DIR = ROOT / "docs" / "diagrams"
SHOT = ROOT / "docs" / "screenshots" / "dashboard.png"
OUT = ROOT / "docs" / "EXPIM-архитектура-и-развитие.docx"

FONT = "Segoe UI"
INK = RGBColor(0x1F, 0x29, 0x37)
INK_SOFT = RGBColor(0x37, 0x41, 0x51)
MUTED = RGBColor(0x6B, 0x72, 0x80)
ACCENT = RGBColor(0xEF, 0x5B, 0x24)


def set_fonts(element) -> None:
    rpr = element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.append(rfonts)
    for attr in ("w:ascii", "w:hAnsi", "w:cs", "w:eastAsia"):
        rfonts.set(qn(attr), FONT)


def drop_theme_color(style) -> None:
    if style.element.rPr is not None and style.element.rPr.color is not None:
        color = style.element.rPr.color
        for attr in list(color.attrib):
            if "theme" in attr:
                del color.attrib[attr]


def setup(doc: Document) -> None:
    section = doc.sections[0]
    section.page_width = Cm(21.0)
    section.page_height = Cm(29.7)
    section.top_margin = Cm(1.8)
    section.bottom_margin = Cm(1.6)
    section.left_margin = Cm(2.0)
    section.right_margin = Cm(2.0)

    normal = doc.styles["Normal"]
    normal.font.name = FONT
    normal.font.size = Pt(10.5)
    normal.font.color.rgb = INK_SOFT
    drop_theme_color(normal)
    set_fonts(normal.element)
    normal.paragraph_format.space_after = Pt(5)
    normal.paragraph_format.line_spacing = 1.12

    h1 = doc.styles["Heading 1"]
    h1.font.name = FONT
    h1.font.size = Pt(15)
    h1.font.bold = True
    h1.font.color.rgb = INK
    drop_theme_color(h1)
    set_fonts(h1.element)
    h1.paragraph_format.space_before = Pt(14)
    h1.paragraph_format.space_after = Pt(5)
    h1.paragraph_format.keep_with_next = True

    bullet = doc.styles["List Bullet"]
    bullet.font.name = FONT
    bullet.font.size = Pt(10.5)
    bullet.font.color.rgb = INK_SOFT
    drop_theme_color(bullet)
    set_fonts(bullet.element)
    bullet.paragraph_format.space_after = Pt(3)
    bullet.paragraph_format.line_spacing = 1.1


def label(doc: Document, text: str, *, size=8.5, color=ACCENT, bold=True, space_before=12, space_after=1):
    paragraph = doc.add_paragraph()
    run = paragraph.add_run(text)
    run.font.size = Pt(size)
    run.font.color.rgb = color
    run.bold = bold
    set_fonts(run._element)
    paragraph.paragraph_format.space_before = Pt(space_before)
    paragraph.paragraph_format.space_after = Pt(space_after)
    paragraph.paragraph_format.keep_with_next = True
    return paragraph


def para(doc: Document, text: str, *, style=None, size=10.5, color=INK_SOFT, bold=False,
         italic=False, space_before=None, space_after=None, keep_with_next=False):
    paragraph = doc.add_paragraph(style=style)
    run = paragraph.add_run(text)
    run.font.size = Pt(size)
    run.font.color.rgb = color
    run.bold = bold
    run.italic = italic
    set_fonts(run._element)
    if space_before is not None:
        paragraph.paragraph_format.space_before = Pt(space_before)
    if space_after is not None:
        paragraph.paragraph_format.space_after = Pt(space_after)
    paragraph.paragraph_format.keep_with_next = keep_with_next
    return paragraph


def figure(doc: Document, path: Path, caption: str, width_in: float = 6.45) -> None:
    paragraph = doc.add_paragraph()
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    paragraph.paragraph_format.space_before = Pt(6)
    paragraph.paragraph_format.space_after = Pt(2)
    paragraph.paragraph_format.keep_with_next = True
    paragraph.add_run().add_picture(str(path), width=Inches(width_in))
    cap = para(doc, caption, size=8.5, color=MUTED, italic=True, space_after=10)
    cap.alignment = WD_ALIGN_PARAGRAPH.CENTER


def set_bottom_border(paragraph, color: str, size: int, space: int) -> None:
    p_pr = paragraph._p.get_or_add_pPr()
    p_bdr = OxmlElement("w:pBdr")
    bottom = OxmlElement("w:bottom")
    bottom.set(qn("w:val"), "single")
    bottom.set(qn("w:sz"), str(size))
    bottom.set(qn("w:space"), str(space))
    bottom.set(qn("w:color"), color)
    p_bdr.append(bottom)
    p_pr.append(p_bdr)


def add_page_field(paragraph) -> None:
    run = paragraph.add_run()
    begin = OxmlElement("w:fldChar")
    begin.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = " PAGE "
    end = OxmlElement("w:fldChar")
    end.set(qn("w:fldCharType"), "end")
    run._r.append(begin)
    run._r.append(instr)
    run._r.append(end)
    run.font.size = Pt(8)
    run.font.color.rgb = MUTED


def footer(doc: Document) -> None:
    paragraph = doc.sections[0].footer.paragraphs[0]
    paragraph.alignment = WD_ALIGN_PARAGRAPH.LEFT
    run = paragraph.add_run("EXPIM: управленческая аналитика, стр. ")
    run.font.size = Pt(8)
    run.font.color.rgb = MUTED
    set_fonts(run._element)
    add_page_field(paragraph)


def build() -> None:
    data = json.loads(CONTENT.read_text(encoding="utf-8"))
    doc = Document()
    setup(doc)
    footer(doc)

    label(doc, "EXPIM: управленческая аналитика", size=9, space_before=0, space_after=4)
    para(doc, data["title"], size=22, color=INK, bold=True, space_after=6)
    para(doc, data["lead"], size=11.5, color=INK_SOFT, space_after=4)
    divider = doc.add_paragraph()
    divider.paragraph_format.space_before = Pt(0)
    divider.paragraph_format.space_after = Pt(10)
    set_bottom_border(divider, "EF5B24", 18, 0)

    if SHOT.exists():
        figure(doc, SHOT, "Обзор на данных задания: выручка 6 900 ₽, прибыль 1 610 ₽, остатки 2 800 ₽.")

    for section in data["sections"]:
        label(doc, section["part"])
        heading = doc.add_heading(section["title"], level=1)
        set_bottom_border(heading, "E5E7EB", 6, 6)
        for block in section["blocks"]:
            kind = block["type"]
            if kind == "p":
                para(doc, block["text"])
            elif kind == "list":
                for item in block["items"]:
                    para(doc, item, style="List Bullet")
            elif kind == "image":
                image = PNG_DIR / Path(block["src"]).with_suffix(".png").name
                if not image.exists():
                    raise FileNotFoundError(f"Нет диаграммы: {image}")
                figure(doc, image, block["caption"])

    OUT.parent.mkdir(parents=True, exist_ok=True)
    doc.save(OUT)
    print(f"OK: {OUT.name} ({OUT.stat().st_size} bytes), sections={len(data['sections'])}")


if __name__ == "__main__":
    build()
