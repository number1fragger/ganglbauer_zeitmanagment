"""README.md -> druckfertiges HTML im Stil der Ganglbauer-Dokumentation.

Aufruf: python3 readme2pdf.py <repo> <out.html>
Kennt nur, was die README verwendet: Ueberschriften, Absaetze, Listen,
Tabellen, Zitate, Bilder, eingebettetes HTML, fett, Code, Links.
"""
import html
import re
import sys
from datetime import date
from pathlib import Path

repo = Path(sys.argv[1]).resolve()
out = Path(sys.argv[2])
lines = (repo / 'README.md').read_text(encoding='utf-8').splitlines()


def slug(text: str) -> str:
    text = re.sub(r'[^\w\s-]', '', text.lower(), flags=re.UNICODE)
    return re.sub(r'\s+', '-', text.strip())


def src(path: str) -> str:
    return path if re.match(r'^[a-z]+:', path) else (repo / path).as_uri()


def inline(text: str) -> str:
    codes: list[str] = []

    def keep(m: re.Match) -> str:
        codes.append(f'<code>{html.escape(m.group(1))}</code>')
        return f'\x00{len(codes) - 1}\x00'

    text = re.sub(r'`([^`]+)`', keep, text)
    text = html.escape(text, quote=False)
    text = re.sub(r'!\[([^\]]*)\]\(([^)]+)\)', lambda m: f'<img src="{src(m.group(2))}" alt="{m.group(1)}">', text)

    def link(m: re.Match) -> str:
        label, target = m.group(1), m.group(2)
        if target.startswith('#'):
            return f'<a href="{target}">{label}</a>'
        if target.startswith('http'):
            return f'<a href="{target}">{label}</a>'
        return label  # Dateien im Repository: im PDF nur als Text

    text = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', link, text)
    text = re.sub(r'\*\*(.+?)\*\*', r'<strong>\1</strong>', text)
    text = re.sub(r'(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])', r'<em>\1</em>', text)
    return re.sub(r'\x00(\d+)\x00', lambda m: codes[int(m.group(1))], text)


def raw_html(block: str) -> str:
    return re.sub(r'src="([^"]+)"', lambda m: f'src="{src(m.group(1))}"', block)


def cells(row: str) -> list[str]:
    return [c.strip() for c in row.strip().strip('|').split('|')]


# ---- Kopf: Titel, Untertitel, Einleitung bis zum ersten Abschnitt ---------
title = lines[0].lstrip('# ').split('·')[0].strip()
sections: list[tuple[str, list[str]]] = []
intro: list[str] = []
current: list[str] | None = None
for line in lines[1:]:
    if line.startswith('## '):
        current = []
        sections.append((line[3:].strip(), current))
    elif current is None:
        intro.append(line)
    else:
        current.append(line)
sections = [(t, body) for t, body in sections if t != 'Inhalt']


def render(body: list[str]) -> str:
    parts: list[str] = []
    i = 0
    while i < len(body):
        line = body[i]
        stripped = line.strip()
        if not stripped or stripped == '---':
            i += 1
        elif stripped.startswith('<'):
            block = []
            while i < len(body) and body[i].strip():
                block.append(body[i])
                i += 1
            parts.append(raw_html('\n'.join(block)))
        elif stripped.startswith('### '):
            parts.append(f'<h3 id="{slug(stripped[4:])}">{inline(stripped[4:])}</h3>')
            i += 1
        elif stripped.startswith('|'):
            rows = []
            while i < len(body) and body[i].strip().startswith('|'):
                rows.append(cells(body[i]))
                i += 1
            # Symbolspalte (nur Emojis, keine Buchstaben) – im Druck weglassen
            if rows[0][0] == '' and not any(re.search(r'[^\W\d_]', r[0]) for r in rows[2:]):
                rows = [r[1:] for r in rows]
            head, aligns, rest = rows[0], rows[1], rows[2:]
            center = [a.startswith(':') and a.endswith(':') for a in aligns]
            th = ''.join(f'<th{" class=c" if center[k] else ""}>{inline(c)}</th>' for k, c in enumerate(head))
            trs = ''.join(
                '<tr>' + ''.join(f'<td{" class=c" if center[k] else ""}>{inline(c)}</td>' for k, c in enumerate(r)) + '</tr>'
                for r in rest
            )
            parts.append(f'<table><thead><tr>{th}</tr></thead><tbody>{trs}</tbody></table>')
        elif stripped.startswith('> '):
            block = []
            while i < len(body) and body[i].strip().startswith('>'):
                block.append(body[i].strip().lstrip('>').strip())
                i += 1
            parts.append(f'<blockquote>{inline(" ".join(block))}</blockquote>')
        elif re.match(r'^(- |\d+\. )', stripped):
            ordered = bool(re.match(r'^\d+\. ', stripped))
            items: list[list[str]] = []
            while i < len(body) and body[i].strip():
                item = body[i]
                if re.match(r'^(- |\d+\. )', item):
                    items.append([re.sub(r'^(- |\d+\. )', '', item)])
                elif re.match(r'^\s+(- )', item):
                    items[-1].append('\x01' + item.strip()[2:])
                elif items[-1][-1].startswith('\x01') and len(item) - len(item.lstrip()) >= 5:
                    items[-1][-1] += ' ' + item.strip()  # Fortsetzung des Unterpunkts
                else:
                    items[-1].append(item.strip())
                i += 1
            lis = []
            for item in items:
                main = ' '.join(x for x in item if not x.startswith('\x01'))
                subs = [x[1:] for x in item if x.startswith('\x01')]
                sub = ''.join(f'<li>{inline(s)}</li>' for s in subs)
                lis.append(f'<li>{inline(main)}{f"<ul>{sub}</ul>" if sub else ""}</li>')
            tag = 'ol' if ordered else 'ul'
            parts.append(f'<{tag}>{"".join(lis)}</{tag}>')
        else:
            block = []
            while i < len(body) and body[i].strip() and not re.match(r'^(\||>|#|- |\d+\. |<)', body[i].strip()):
                block.append(body[i].strip())
                i += 1
            text = ' '.join(block)
            if re.fullmatch(r'!\[[^\]]*\]\([^)]+\)', text):
                parts.append(f'<figure>{inline(text)}</figure>')
            else:
                parts.append(f'<p>{inline(text)}</p>')
    return '\n'.join(parts)


intro_html = render(intro)
toc = ''.join(
    f'<a href="#{slug(t)}"><span>{n:02d}</span>{html.escape(t.replace("Anleitung: ", ""))}</a>'
    for n, (t, _) in enumerate(sections, 1)
)
chapters = ''.join(
    f'<section class="chapter" id="{slug(t)}"><div class="num">{n:02d}</div><h2>{html.escape(t)}</h2>{render(body)}</section>'
    for n, (t, body) in enumerate(sections, 1)
)

page = f"""<!doctype html>
<html lang="de"><head><meta charset="utf-8">
<title>Ganglbauer_Landtechnik_Dokumentation</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600&display=swap">
<style>
@page {{ size: A4; margin: 16mm 15mm 18mm; }}
:root {{ --text: #2b2f36; --muted: #6b7280; --faint: #9aa0aa; --line: #e6e8ec; --red: #b3262e; --head: #8f939a; --soft: #f5f6f8; }}
* {{ box-sizing: border-box; }}
html {{ -webkit-print-color-adjust: exact; print-color-adjust: exact; }}
body {{ margin: 0; color: var(--text); font: 10.5pt/1.6 Inter, -apple-system, 'Helvetica Neue', Arial, sans-serif; }}
.kicker {{ color: var(--red); font: 600 9pt/1 'JetBrains Mono', ui-monospace, monospace; letter-spacing: .14em; text-transform: uppercase; }}
h1 {{ margin: 10px 0 12px; color: var(--head); font: 800 30pt/1.1 Archivo, Inter, sans-serif; letter-spacing: -.01em; }}
.lead p {{ margin: 0 0 10px; font-size: 12pt; color: #3b4048; }}
.lead p:first-child strong {{ color: var(--text); }}
.lead figure {{ margin: 14px 0; }}
.meta {{ display: flex; flex-wrap: wrap; gap: 4px 22px; margin: 14px 0 0; color: var(--text); font-size: 9.5pt; }}
.meta b {{ color: var(--faint); font-weight: 600; }}
hr {{ margin: 18px 0; border: 0; border-top: 2px solid var(--line); }}
.toc-title {{ margin: 0 0 10px; font: 600 8.5pt/1 'JetBrains Mono', monospace; letter-spacing: .14em; }}
.toc {{ display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px 18px; }}
.toc a {{ color: var(--muted); text-decoration: none; font-size: 10pt; }}
.toc span {{ display: inline-block; width: 24px; color: var(--text); font: 500 8.5pt 'JetBrains Mono', monospace; }}
.chapter {{ margin-top: 30px; }}
.num, h2 {{ break-after: avoid; }}
.num {{ color: var(--red); font: 600 9pt/1 'JetBrains Mono', monospace; }}
h2 {{ margin: 6px 0 12px; color: var(--head); font: 700 19pt/1.2 Archivo, Inter, sans-serif; break-after: avoid; }}
h3 {{ margin: 20px 0 8px; color: var(--text); font: 700 12pt/1.3 Archivo, Inter, sans-serif; break-after: avoid; }}
p {{ margin: 0 0 9px; }}
a {{ color: inherit; }}
ul, ol {{ margin: 0 0 10px; padding-left: 20px; }}
li {{ margin: 3px 0; }}
li ul {{ margin: 3px 0 0; }}
code {{ padding: 1px 5px; border-radius: 4px; background: var(--soft); font: 500 9pt 'JetBrains Mono', monospace; }}
strong {{ font-weight: 600; color: #1f2329; }}
table {{ width: 100%; margin: 6px 0 14px; border-collapse: collapse; font-size: 9.5pt; break-inside: auto; }}
tr {{ break-inside: avoid; }}
th {{ padding: 6px 8px; border-bottom: 2px solid var(--line); color: var(--muted); font-weight: 600; text-align: left; }}
td {{ padding: 6px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }}
.c {{ text-align: center; }}
blockquote {{ margin: 12px 0; padding: 10px 14px; border-left: 3px solid var(--red); background: var(--soft); border-radius: 0 6px 6px 0; }}
img {{ max-width: 100%; border-radius: 6px; }}
figure {{ margin: 10px 0 14px; break-inside: avoid; }}
figure img, p > img {{ display: block; box-shadow: 0 0 0 1px var(--line); }}
section table td img {{ display: block; margin-bottom: 4px; }}
section table:has(img) td, section table:has(img) {{ border: 0; }}
sub {{ color: var(--muted); font-size: 8.5pt; }}
.chapter > table:has(img) {{ table-layout: fixed; }}
</style></head>
<body>
<div class="kicker">Ganglbauer Landtechnik · Dokumentation</div>
<h1>{html.escape(title)}</h1>
<div class="lead">{intro_html}</div>
<div class="meta"><span><b>Stand:</b> {date.today():%d.%m.%Y}</span><span><b>Arbeitszeit:</b> Mo–Do 07:30–17:00, Fr 07:30–13:15</span><span><b>Mittagspause:</b> 12:00–13:00 (Mo–Do)</span><span><b>Rollen:</b> Chef, Sekretärin, Arbeiter, Lehrling, Übersicht</span></div>
<hr>
<div class="toc-title">INHALT</div>
<nav class="toc">{toc}</nav>
{chapters}
</body></html>
"""
out.write_text(page, encoding='utf-8')
print(out, len(sections), 'Abschnitte')
