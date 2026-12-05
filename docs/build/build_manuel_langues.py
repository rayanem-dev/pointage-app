# -*- coding: utf-8 -*-
"""Manuel d'utilisation en PDF, en français, anglais et arabe (kit/Sijil-manuel-<fr|en|ar>.pdf).
Usage : python3 docs/build/build_manuel_langues.py [fr en ar]   (captures : docs/captures/ pour le français, docs/captures/<lang>/ sinon)"""
import os, sys, html, copy
sys.path.insert(0, os.path.dirname(__file__)); sys.path.insert(0, os.path.join(os.path.dirname(__file__), 'trad'))
from content import M as M_FR, FEATURES as F_FR
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
LOGO = os.path.join(ROOT, 'brand', 'logo-sijil-complet.png'); FONTS = os.path.join(ROOT, 'docs', 'build', 'fonts')
VERSION = os.environ.get('SIJIL_VERSION', '3.54.0')
LAB = {
 'fr': dict(dir='ltr', title="Manuel d'utilisation", sub='Gestion du temps de travail et des rotations', ver=f'Version {VERSION} · Novembre 2026', fict="Toutes les captures d'écran utilisent une entreprise fictive (SARL Horizon Services).", toc='Sommaire', copy='© 2026 JawlaDev — Tous droits réservés', page='Page', contact='Contact : sijil@jawladev.com · https://sijil.jawladev.com/'),
 'en': dict(dir='ltr', title='User manual', sub='Working-time and rotation management', ver=f'Version {VERSION} · November 2026', fict='All screenshots use a fictional company (SARL Horizon Services).', toc='Contents', copy='© 2026 JawlaDev — All rights reserved', page='Page', contact='Contact: sijil@jawladev.com · https://sijil.jawladev.com/'),
 'ar': dict(dir='rtl', title='دليل الاستعمال', sub='تسيير وقت العمل والتناوب', ver=f'النسخة {VERSION} · نوفمبر 2026', fict='جميع لقطات الشاشة مأخوذة من مؤسسة خيالية (SARL Horizon Services).', toc='الفهرس', copy='© 2026 JawlaDev — جميع الحقوق محفوظة', page='صفحة', contact='للتواصل: sijil@jawladev.com · https://sijil.jawladev.com/'),
}
def strings(M, F):
    out = []
    for k, *r in M:
        if k in ('h1', 'h2', 'p', 'note'): out.append(r[0])
        elif k == 'ul': out += list(r[0])
        elif k == 'img': out.append(r[1])
        elif k == 'table':
            out += list(r[0])
            for row in r[1]: out += list(row)
    for a, b in F: out += [a, b]
    return out
def load(lang):
    if lang == 'fr': return M_FR, F_FR
    if lang == 'en':
        from en1 import EN1; from en2 import EN2; T = {**EN1, **EN2}
    else:
        from ar1 import AR1; from ar2 import AR2; T = {**AR1, **AR2}
    T = {(k if k < 114 else k - 2): v for k, v in T.items() if k not in (114, 115)}  # contenu interne retiré du kit (passage d'une entreprise à l'autre) : ces deux textes n'existent plus
    n = len(strings(M_FR, F_FR)); assert sorted(T) == list(range(n)), (lang, n, len(T))
    it = iter(range(n)); nx = lambda: T[next(it)]
    M = []
    for k, *r in M_FR:
        if k in ('h1', 'h2', 'p', 'note'): M.append((k, nx()))
        elif k == 'ul': M.append((k, [nx() for _ in r[0]]))
        elif k == 'img': M.append((k, r[0], nx()) + tuple(r[2:]))
        elif k == 'table':
            heads = [nx() for _ in r[0]]; rows = [[nx() for _ in row] for row in r[1]]; M.append((k, heads, rows))
        else: M.append((k, *r))
    F = [(nx(), nx()) for _ in F_FR]
    return M, F
def img_path(lang, f):
    p = os.path.join(ROOT, f)
    if lang != 'fr':
        q = os.path.join(ROOT, f.replace('docs/captures/', f'docs/captures/{lang}/', 1))
        if os.path.exists(q): return q
    return p if os.path.exists(p) else None
def build_html(lang, path):
    L = LAB[lang]; M, F = load(lang); esc = html.escape; rtl = L['dir'] == 'rtl'; al = 'right' if rtl else 'left'
    font = '"Cairo","DejaVu Sans",Arial,sans-serif' if rtl else '"Liberation Sans","DejaVu Sans",Arial,sans-serif'   # arabe : police Cairo (docs/build/fonts, OFL)
    face = ("@font-face{font-family:'Cairo';font-weight:400;src:url('file://" + FONTS + "/Cairo-400.ttf')}@font-face{font-family:'Cairo';font-weight:600;src:url('file://" + FONTS + "/Cairo-600.ttf')}@font-face{font-family:'Cairo';font-weight:700;src:url('file://" + FONTS + "/Cairo-700.ttf')}") if rtl else ''
    css = face + f'''@page{{size:A4;margin:18mm 17mm 20mm}}*{{box-sizing:border-box}}body{{font:10.4pt/1.6 {font};color:#12263A;margin:0}}
h1{{font-size:21pt;color:#0E4377;margin:0 0 8mm;padding-bottom:3mm;border-bottom:3px solid #2FB5B4;page-break-before:always}}h1.first{{page-break-before:avoid}}
h2{{font-size:14pt;color:#16598D;margin:7mm 0 2.5mm;page-break-after:avoid}}p{{margin:0 0 3mm;text-align:{al}}}
figure{{margin:3mm 0 5mm;text-align:center;page-break-inside:avoid}}figure img{{max-width:100%;border:1px solid #D9DFE5;border-radius:3px}}figcaption{{font-size:8.6pt;color:#6B7785;margin-top:1.5mm}}
.note{{background:#E4F3F3;border-{al}:4px solid #2FB5B4;padding:3mm 4mm;border-radius:2px;margin:3mm 0 5mm}}
table{{border-collapse:collapse;width:100%;margin:2mm 0 5mm}}th{{background:#16598D;color:#fff;text-align:{al};padding:2mm 3mm}}td{{padding:2mm 3mm;border:1px solid #D9DFE5;vertical-align:top;text-align:{al}}}tr{{page-break-inside:avoid}}
.feat td:first-child{{color:#0E4377;width:36%;font-weight:700}}.feat tr:nth-child(odd) td{{background:#F2F7F8}}ul{{padding-{al}:6mm}}
.cover{{height:250mm;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center}}.cover img{{width:62mm;margin-bottom:14mm}}.cover h1{{border:0;font-size:32pt;margin:0 0 4mm;page-break-before:avoid}}
.cover .sub{{font-size:17pt;color:#2FB5B4;font-weight:700;margin-bottom:5mm}}.cover .ver{{color:#6B7785}}.cover .fict{{margin-top:26mm;font-size:9pt;color:#6B7785;font-style:italic}}.cover .ct{{margin-top:6mm;font-size:10pt;color:#16598D;direction:ltr}}
.toc{{page-break-before:always}}.toc h1{{page-break-before:avoid}}.toc .l1{{font-weight:700;color:#0E4377;margin-top:2.2mm;font-size:11pt;line-height:1.3}}.toc .l2{{margin-{al}:8mm;font-size:9pt;line-height:1.3}}'''
    o = [f'<!doctype html><html lang="{lang}" dir="{L["dir"]}"><head><meta charset="utf-8"><title>Sijil — {esc(L["title"])}</title><style>{css}</style></head><body>']
    o.append(f'<div class="cover"><img src="file://{LOGO}"><h1>{esc(L["title"])}</h1><div class="sub">{esc(L["sub"])}</div><div class="ver">{esc(L["ver"])}</div><div class="fict">{esc(L["fict"])}</div><div class="ct">{esc(L["contact"])}</div></div>')
    o.append(f'<div class="toc"><h1>{esc(L["toc"])}</h1>')
    for k, *r in M:
        if k == 'h1': o.append(f'<div class="l1">{esc(r[0])}</div>')
        elif k == 'h2': o.append(f'<div class="l2">{esc(r[0])}</div>')
    o.append('</div>')
    for k, *r in M:
        if k == 'h1': o.append(f'<h1>{esc(r[0])}</h1>')
        elif k == 'h2': o.append(f'<h2>{esc(r[0])}</h2>')
        elif k == 'p': o.append(f'<p>{esc(r[0])}</p>')
        elif k == 'ul': o.append('<ul>' + ''.join(f'<li>{esc(x)}</li>' for x in r[0]) + '</ul>')
        elif k == 'note': o.append(f'<div class="note">ℹ&nbsp; {esc(r[0])}</div>')
        elif k == 'img':
            p = img_path(lang, r[0])
            if not p or '96-accueil' in r[0]: continue
            w = r[2] if len(r) > 2 else 15.5
            o.append(f'<figure><img src="file://{p}" style="width:{w * 0.97}cm"><figcaption>{esc(r[1])}</figcaption></figure>')
        elif k == 'table':
            o.append('<table><tr>' + ''.join(f'<th>{esc(x)}</th>' for x in r[0]) + '</tr>' + ''.join('<tr>' + ''.join(f'<td>{esc(v)}</td>' for v in row) + '</tr>' for row in r[1]) + '</table>')
        elif k == 'feat':
            o.append('<table class="feat">' + ''.join(f'<tr><td>✔ {esc(a)}</td><td>{esc(b)}</td></tr>' for a, b in F) + '</table>')
    o.append('</body></html>'); open(path, 'w', encoding='utf-8').write('\n'.join(o))
if __name__ == '__main__':
    langs = sys.argv[1:] or ['fr', 'en', 'ar']; os.makedirs('/tmp/manuels', exist_ok=True)
    for lg in langs: build_html(lg, f'/tmp/manuels/{lg}.html'); print('html', lg)
