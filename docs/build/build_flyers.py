# -*- coding: utf-8 -*-
"""Flyer A5 et dépliant A4 (PDF, QR code vers https://sijil.jawladev.com/) en français, anglais et arabe.
Sortie : kit/Sijil-flyer-<lang>.pdf et kit/Sijil-depliant-<lang>.pdf.  Usage : python3 docs/build/build_flyers.py [fr en ar]"""
import os, sys, subprocess, html
import segno
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..')); KIT = os.path.join(ROOT, 'kit'); os.makedirs(KIT, exist_ok=True)
APP = 'https://sijil.jawladev.com/'; FORM = 'https://jawladev.com/#contact/sijil'; MAIL = 'sijil@jawladev.com'; LOGO = os.path.join(ROOT, 'brand', 'logo-sijil-complet.png'); FONTS = os.path.join(ROOT, 'docs', 'build', 'fonts')
e = html.escape
def qr(url): return segno.make(url, error='m').png_data_uri(scale=10, border=2)
def cap(lang, name):
    for p in ([os.path.join(ROOT, 'docs', 'captures', lang, name)] if lang != 'fr' else []) + [os.path.join(ROOT, 'docs', 'captures', name)]:
        if os.path.exists(p): return 'file://' + p
    return ''
T = {
 'fr': dict(dir='ltr', copy='© 2026 JawlaDev — Tous droits réservés', name='Gestion du temps de travail et des rotations',
   pos="Gestion du temps de travail qui prend en charge les rotations ; gère la mise à disposition du personnel et du matériel de prestation de services, de A à Z : du bordereau des prix jusqu'à l'attachement et à la facture.",
   head='Du bordereau des prix à la facture, sans ressaisie', demo='Essai immédiat : identifiant <b>demo</b>, mot de passe <b>demo</b>', scan='Scannez pour ouvrir Sijil', contact='Contact', form='Formulaire',
   bullets=['<b>Rotations</b> 28/28, 14/14, 6/2… : prévisions automatiques, soldes, jours fériés', '<b>Personnel et matériel</b> (camions, rétrochargeurs, 4x4) pointés dans la même grille', '<b>Bordereau des prix lu automatiquement</b>, puis attachement et facture (module optionnel)', '<b>Demandes et documents</b> du personnel au même endroit, rangés automatiquement', '<b>Compte client</b> en lecture seule, avec remarques sur chaque jour', 'Français, arabe, anglais · mode sombre · installable sur téléphone'],
   dep=dict(p1t='Sijil', p1s='Tout le temps de travail, de A à Z', p2t='Ce que Sijil sait faire', p3t='Pour chaque profil', p4t='De A à Z', p5t='Vos données', p6t='Essayez maintenant',
     profils=[('Agent', 'sa situation du jour, son pointage, ses demandes et ses documents'), ('Responsable d’équipe', 'pointe son équipe, groupe les demandes, dépose les documents'), ('Administrateur', 'contrats, attachements, factures, droits, sauvegardes'), ('Client', 'suit le pointage et les attachements de son contrat, laisse des remarques')],
     etapes=['Bordereau des prix lu automatiquement', 'Contrat et effectifs bornés', 'Agents et véhicules', 'Pointage jour après jour', 'Attachement validé', 'Facture (module optionnel)'],
     feats=['Pointage T / R / ABS en un clic', 'Pointage automatique chaque jour', 'Vues 1, 3, 6 et 12 mois', 'Jours fériés algériens', 'Demandes groupées pour l’équipe', 'Documents rangés et renommés', 'Tableau de bord par rôle', 'Import / export des agents', 'Documents RH établis par Sijil', 'Sauvegarde en un fichier', 'Plusieurs entreprises', 'Trois langues, mode sombre'],
     secu=['Un espace de données par entreprise', 'Mots de passe jamais stockés en clair', 'Droits par profil : chacun ne voit que son périmètre', 'Renseignements RH réservés à l’administrateur', 'Sauvegarde complète téléchargeable'])),
 'en': dict(dir='ltr', copy='© 2026 JawlaDev — All rights reserved', name='Working-time and rotation management',
   pos='Working-time management that handles rotations; manages the provision of staff and equipment for service contracts, from A to Z: from the price schedule to the statement of quantities and the invoice.',
   head='From the price schedule to the invoice, no re-keying', demo='Instant trial: identifier <b>demo</b>, password <b>demo</b>', scan='Scan to open Sijil', contact='Contact', form='Form',
   bullets=['<b>Rotations</b> 28/28, 14/14, 6/2…: automatic forecasts, balances, public holidays', '<b>Staff and equipment</b> (trucks, backhoe loaders, 4x4) recorded in the same grid', '<b>Price schedule read automatically</b>, then statement and invoice (optional module)', '<b>Requests and documents</b> in one place, filed automatically', 'Read-only <b>client account</b>, with remarks on each day', 'French, Arabic, English · dark mode · installable on a phone'],
   dep=dict(p1t='Sijil', p1s='All working time, from A to Z', p2t='What Sijil can do', p3t='For every profile', p4t='From A to Z', p5t='Your data', p6t='Try it now',
     profils=[('Agent', 'their situation for the day, attendance, requests and documents'), ('Team manager', 'records their team, groups requests, uploads documents'), ('Administrator', 'contracts, statements, invoices, rights, backups'), ('Client', 'follows the attendance and statements of their contract, leaves remarks')],
     etapes=['Price schedule read automatically', 'Contract and capped headcount', 'Agents and vehicles', 'Attendance, day by day', 'Validated statement', 'Invoice (optional module)'],
     feats=['T / R / ABS attendance in one click', 'Automatic daily attendance', '1, 3, 6 and 12-month views', 'Algerian public holidays', 'Grouped requests for the team', 'Documents filed and renamed', 'Dashboard by role', 'Agent import / export', 'HR documents drawn up by Sijil', 'Backup in a single file', 'Several companies', 'Three languages, dark mode'],
     secu=['One data space per company', 'Passwords never stored in clear', 'Rights by profile: everyone sees only their scope', 'HR information reserved for the administrator', 'Full backup you can download'])),
 'ar': dict(dir='rtl', copy='© 2026 JawlaDev — جميع الحقوق محفوظة', name='تسيير وقت العمل والتناوب',
   pos='تسيير وقت العمل مع نظام التناوب؛ ويسيّر تقديم الأعوان والعتاد في إطار عقود الخدمات من الألف إلى الياء: من جدول الأسعار إلى كشف الإنجاز والفاتورة.',
   head='تسيير وقت العمل للمستخدمين بنظام المناوبة', demo='تجربة فورية: المعرّف <b>demo</b> وكلمة المرور <b>demo</b>', scan='امسحوا الرمز لفتح Sijil', contact='للتواصل', form='النموذج',
   bullets=['<b>التناوب</b> 28/28 و14/14 و6/2…: توقعات تلقائية وأرصدة وعطل رسمية', '<b>الأعوان والعتاد</b> (شاحنات وحفّارات ومركبات 4x4) في الجدول نفسه', '<b>جدول الأسعار يُقرأ تلقائيًا</b>، ثم كشف الإنجاز والفاتورة (وحدة اختيارية)', '<b>الطلبات والوثائق</b> في مكان واحد وتُصنَّف تلقائيًا', '<b>حساب زبون</b> للاطلاع فقط مع ملاحظات على كل يوم', 'الفرنسية والعربية والإنجليزية · وضع داكن · قابل للتثبيت على الهاتف'],
   dep=dict(p1t='Sijil', p1s='كل وقت العمل، من الألف إلى الياء', p2t='ما يستطيعه Sijil', p3t='لكل صنف', p4t='من الألف إلى الياء', p5t='بياناتكم', p6t='جرّبوا الآن',
     profils=[('عون', 'وضعيته اليومية وحضوره وطلباته ووثائقه'), ('رئيس الفريق', 'يسجّل حضور فريقه ويجمّع الطلبات ويودع الوثائق'), ('مسؤول', 'العقود وكشوف الإنجاز والفواتير والصلاحيات والنسخ الاحتياطية'), ('زبون', 'يتابع حضور عقده وكشوف الإنجاز ويترك ملاحظات')],
     etapes=['جدول الأسعار يُقرأ تلقائيًا', 'عقد وتعداد محدَّد', 'الأعوان والمركبات', 'الحضور يومًا بيوم', 'كشف إنجاز معتمد', 'الفاتورة (وحدة اختيارية)'],
     feats=['حضور T / R / ABS بنقرة', 'حضور تلقائي كل يوم', 'عروض شهر و3 و6 و12 شهرًا', 'العطل الرسمية الجزائرية', 'طلبات جماعية للفريق', 'وثائق تُصنَّف وتُعاد تسميتها', 'لوحة متابعة حسب الصنف', 'استيراد / تصدير الأعوان', 'وثائق الموارد البشرية يحرّرها Sijil', 'نسخ احتياطي في ملف واحد', 'عدة مؤسسات', 'ثلاث لغات ووضع داكن'],
     secu=['فضاء بيانات لكل مؤسسة', 'كلمات المرور لا تُحفظ بوضوح أبدًا', 'صلاحيات حسب الصنف: لكلٍّ نطاقه', 'معلومات الموارد البشرية للمسؤول وحده', 'نسخة احتياطية كاملة قابلة للتنزيل'])),
}
BASE = '''*{box-sizing:border-box;margin:0}body{font:9.6pt/1.45 %(font)s;color:#12263A;direction:%(dir)s}.logo{height:11mm}h1,h2,h3{color:#0E4377}b{color:#0E4377}
.chk li{list-style:none;margin:0 0 1.6mm;padding-%(al2)s:5mm;position:relative}.chk li:before{content:'✔';color:#2FB5B4;position:absolute;%(al2)s:0}ul{padding:0}
.qr{width:%(qrw)smm;height:%(qrw)smm;image-rendering:pixelated}.foot{font-size:7pt;color:#6B7785;text-align:center}.demo{background:#E4F3F3;border-%(al)s:1.2mm solid #2FB5B4;padding:2mm 3mm;border-radius:1mm;margin:2.5mm 0}
.shot{width:100%%;border:.2mm solid #D9DFE5;border-radius:1mm;display:block}.ct{direction:ltr;text-align:%(al)s;font-size:8.4pt;color:#16598D}'''
def css(L, qrw):
    rtl = L['dir'] == 'rtl'
    face = ''.join(f"@font-face{{font-family:'Cairo';font-weight:{w};src:url('file://{FONTS}/Cairo-{w}.ttf')}}" for w in (400, 600, 700)) if rtl else ''   # arabe : police Cairo (docs/build/fonts, OFL)
    return face + BASE % dict(font='"Cairo","DejaVu Sans",Arial,sans-serif' if rtl else '"Liberation Sans","DejaVu Sans",Arial,sans-serif', dir=L['dir'], al='right' if rtl else 'left', al2='right' if rtl else 'left', qrw=qrw)
def flyer(lang):
    L = T[lang]; c = css(L, 26)
    s = f'''<!doctype html><html lang="{lang}" dir="{L['dir']}"><head><meta charset="utf-8"><style>@page{{size:148mm 210mm;margin:0}}{c}
.pg{{width:148mm;height:209mm;padding:8mm 10mm 6mm;display:flex;flex-direction:column;overflow:hidden}}.top{{display:flex;justify-content:space-between;align-items:center;border-bottom:.8mm solid #2FB5B4;padding-bottom:3mm}}
h1{{font-size:19pt;line-height:1.2;margin:5mm 0 2mm}}.pos{{font-size:9pt;color:#4A5A6A;margin-bottom:3mm}}.grow{{flex:1}}.row{{display:flex;gap:5mm;align-items:center;margin-top:2mm}}</style></head><body><div class="pg">
<div class="top"><img class="logo" src="file://{LOGO}"><span style="font-size:8.5pt;color:#16598D;font-weight:700">{e(L['name'])}</span></div>
<h1>{e(L['head'])}</h1><div class="pos">{e(L['pos'])}</div>
<img class="shot" src="{cap(lang, '12-global-mois.png')}" style="max-height:44mm;object-fit:cover;object-position:top">
<ul class="chk" style="margin-top:3.5mm;font-size:9.2pt">{''.join(f'<li>{b}</li>' for b in L['bullets'])}</ul><div class="demo">{L['demo']}</div><div class="grow"></div>
<div class="row"><img class="qr" src="{qr(APP)}"><div><div style="font-weight:700;color:#0E4377">{e(L['scan'])}</div><div class="ct" style="font-weight:700;font-size:10.5pt">https://sijil.jawladev.com/</div><div class="ct">{MAIL}<br>{e(L['form'])} : jawladev.com/#contact/sijil</div></div></div>
<div class="foot" style="margin-top:3mm">{e(L['copy'])} · <span style="direction:ltr;unicode-bidi:embed">https://jawladev.com/</span></div></div></body></html>'''
    return s
def depliant(lang):
    L = T[lang]; D = L['dep']; c = css(L, 30)
    def panel(inner, cls=''): return f'<div class="pn {cls}">{inner}</div>'
    p1 = panel(f'<img class="logo" style="height:16mm" src="file://{LOGO}"><h1 style="font-size:20pt;margin:8mm 0 3mm">{e(L["head"])}</h1><div style="font-size:9.6pt;color:#4A5A6A">{e(L["pos"])}</div><img class="shot" style="margin-top:6mm" src="{cap(lang, "60-agent-accueil.png")}"><div class="demo" style="margin-top:5mm">{L["demo"]}</div>', 'cov')
    p2 = panel(f'<h2>{e(D["p2t"])}</h2><ul class="chk" style="margin-top:3mm">{"".join(f"<li>{e(x)}</li>" for x in D["feats"])}</ul><img class="shot" style="margin-top:3mm" src="{cap(lang, "11-completer.png")}">')
    p3 = panel(f'<h2>{e(D["p3t"])}</h2>' + ''.join(f'<p style="margin:2.5mm 0"><b>{e(a)}</b> — {e(t)}</p>' for a, t in D['profils']) + f'<img class="shot" style="margin-top:3mm" src="{cap(lang, "80-client-pointage.png")}">')
    p4 = panel(f'<h2>{e(D["p4t"])}</h2><ol style="margin-top:3mm;padding-{"right" if L["dir"] == "rtl" else "left"}:5mm">' + ''.join(f'<li style="margin:0 0 2.2mm"><b>{e(x)}</b></li>' for x in D['etapes']) + f'</ol><img class="shot" style="margin-top:3mm" src="{cap(lang, "50-exports.png")}">')
    p5 = panel(f'<h2>{e(D["p5t"])}</h2><ul class="chk" style="margin-top:3mm">{"".join(f"<li>{e(x)}</li>" for x in D["secu"])}</ul><img class="shot" style="margin-top:4mm" src="{cap(lang, "15-materiel-pointage.png")}">')
    p6 = panel(f'<h2>{e(D["p6t"])}</h2><div class="demo" style="margin-top:3mm">{L["demo"]}</div><div style="text-align:center;margin:6mm 0 3mm"><img class="qr" src="{qr(APP)}"></div><div style="text-align:center;font-weight:700;color:#0E4377">{e(L["scan"])}</div><div class="ct" style="text-align:center;font-weight:700;font-size:11pt;margin-top:2mm">https://sijil.jawladev.com/</div><div class="ct" style="text-align:center;margin-top:3mm">{MAIL}<br>{e(L["form"])} : jawladev.com/#contact/sijil</div><div class="foot" style="margin-top:8mm">{e(L["copy"])}<br><span style="direction:ltr;unicode-bidi:embed">https://jawladev.com/</span></div>', 'last')
    # dépliant en 3 volets : page 1 = extérieur (volet rabattu, dos, couverture), page 2 = intérieur
    page1 = p5 + p6 + p1 if L['dir'] == 'ltr' else p1 + p6 + p5
    page2 = p2 + p3 + p4 if L['dir'] == 'ltr' else p4 + p3 + p2
    return f'''<!doctype html><html lang="{lang}" dir="ltr"><head><meta charset="utf-8"><style>@page{{size:297mm 210mm;margin:0}}{c}
.sheet{{width:297mm;height:210mm;display:flex;page-break-after:always;overflow:hidden}}.pn{{flex:0 0 99mm;width:99mm;min-width:0;max-width:99mm;height:210mm;padding:10mm 8mm 8mm;direction:{L['dir']};overflow:hidden}}.pn:nth-child(odd){{background:#fff}}.pn:nth-child(even){{background:#F7FAFB}}
.pn h2{{font-size:13.5pt;border-bottom:.6mm solid #2FB5B4;padding-bottom:1.5mm}}.cov h1{{line-height:1.2}}</style></head><body><div class="sheet">{page1}</div><div class="sheet">{page2}</div></body></html>'''
if __name__ == '__main__':
    for lg in (sys.argv[1:] or ['fr', 'en', 'ar']):
        for kind, fn in (('flyer', flyer), ('depliant', depliant)):
            hp = f'/tmp/{kind}-{lg}.html'; open(hp, 'w', encoding='utf-8').write(fn(lg))
            out = os.path.join(KIT, f'Sijil-{kind}-{lg}.pdf')
            subprocess.run(['node', os.path.join(os.path.dirname(__file__), 'html2pdf.js'), hp, out, 'CSS'], check=True); print(out)
