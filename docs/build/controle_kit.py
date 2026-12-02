# -*- coding: utf-8 -*-
"""Contrôle du kit avant livraison : extrait le texte de tous les fichiers de kit/ (pdf, html, pptx), vérifie par grep l'absence de
github.io, de numéros de téléphone, de gmail, de noms réels et de Google Apps Script, la présence de https://sijil.jawladev.com/, et décode les QR codes.
Usage : PYTHONPATH=/tmp/pylibs python3 docs/build/controle_kit.py"""
import os, re, subprocess, glob, html, sys, tempfile
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); KIT = os.path.join(ROOT, 'kit')
INTERDITS = [('github.io', r'github\.io'), ('raw.githubusercontent', r'raw\.githubusercontent'), ('gmail', r'gmail'), ('whatsapp', r'whatsapp'),
  ('téléphone', r'(?<!\d)(?:\+?213|0)[ .\-]?[567](?:[ .\-]?\d){8}(?!\d)|(?<!\d)0\d(?:[ .\-]?\d{2}){4}(?!\d)'), ('Apps Script / Google', r'apps ?script|google|drive|classeur'),
  ('ancienne signature', r'rayane'), ('contenu interne (console / éditeur / licences)', r'console|éditeur|editeur|publisher|licen[cs]e|licence|mode support|support mode|prospect|abonné|subscriber|الناشر|التراخيص|وضع الدعم|لوحة التحكم|الزبائن \(الناشر'), ('noms réels', r'energie du sud|énergie du sud|sonelgaz|sonatrach|naftal|cosider')]
def texte(path):
    if path.endswith('.pdf'): return subprocess.run(['pdftotext', '-layout', path, '-'], capture_output=True, text=True).stdout
    if path.endswith('.html'): return html.unescape(re.sub(r'<[^>]+>', ' ', open(path, encoding='utf-8').read())) + '\n' + '\n'.join(re.findall(r'(?:href|src)="([^"]+)"', open(path, encoding='utf-8').read()))
    if path.endswith('.pptx'):
        from pptx import Presentation
        t = []
        for s in Presentation(path).slides:
            for sh in s.shapes:
                if sh.has_text_frame: t.append(sh.text_frame.text)
            if s.has_notes_slide: t.append(s.notes_slide.notes_text_frame.text)
        return '\n'.join(t)
    return ''
def meta(path):
    if path.endswith('.pdf'): return subprocess.run(['pdfinfo', path], capture_output=True, text=True).stdout
    return ''
ok = True; total_app = 0; fichiers = sorted(glob.glob(os.path.join(KIT, '**', '*.*'), recursive=True)) + [os.path.join(ROOT, 'docs', 'Sijil-Presentation.pptx')]
for f in fichiers:
    if not f.endswith(('.pdf', '.html', '.pptx')): continue
    t = texte(f) + '\n' + meta(f); rel = os.path.relpath(f, ROOT); bad = []
    for nom, pat in INTERDITS:
        m = re.findall(pat, t, re.I)
        if m: bad.append(f'{nom}: {m[:3]}')
    n = len(re.findall(r'https://sijil\.jawladev\.com/', t)); total_app += n
    print(('OK  ' if not bad else 'KO  ') + rel + f'  (sijil.jawladev.com ×{n})' + ('' if not bad else '  → ' + '; '.join(bad)))
    ok = ok and not bad
# QR codes
import cv2
for f in sorted(glob.glob(os.path.join(KIT, '*flyer*.pdf')) + glob.glob(os.path.join(KIT, '*depliant*.pdf'))):
    d = tempfile.mkdtemp(); subprocess.run(['pdftoppm', '-r', '220', '-png', f, os.path.join(d, 'p')], check=True); vus = set()
    for png in sorted(glob.glob(os.path.join(d, 'p*.png'))):
        img = cv2.imread(png); det = cv2.QRCodeDetector(); r = det.detectAndDecodeMulti(img)
        for v in (r[1] if r and r[0] else []): 
            if v: vus.add(v)
        if not vus:
            v, _, _ = det.detectAndDecode(img)
            if v: vus.add(v)
    bon = vus == {'https://sijil.jawladev.com/'}; ok = ok and bon
    print(('OK  ' if bon else 'KO  ') + os.path.relpath(f, ROOT) + '  QR décodé : ' + ', '.join(sorted(vus)))
print('Au moins une occurrence de https://sijil.jawladev.com/ :', total_app > 0); ok = ok and total_app > 0
print('RÉSULTAT :', 'TOUT EST BON' if ok else 'À CORRIGER'); sys.exit(0 if ok else 1)
