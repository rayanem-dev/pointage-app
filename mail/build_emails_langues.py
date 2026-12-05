# -*- coding: utf-8 -*-
"""E-mails HTML prêts à envoyer : premier contact, version direction, relance — en français, anglais et arabe.
Sortie : kit/emails/Sijil-email-<premier-contact|direction|relance>-<fr|en|ar>.html. Usage : python3 mail/build_emails_langues.py"""
import os, html
ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..'))
APP = 'https://sijil.jawladev.com/'; DEMO = APP + '?c=DEMO'; FORM = 'https://jawladev.com/#contact/sijil'; MAIL = 'sijil@jawladev.com'
IMG = os.environ.get('MAIL_IMG', APP + 'mail/img/')
NAVY, BLUE, TEAL, INK, GREY, PAPER = '#0E4377', '#16598D', '#2FB5B4', '#12263A', '#6B7785', '#F2F7F8'
e = html.escape
def manuel(lang): return f'{APP}docs/Sijil-manuel-{lang}.pdf'
def btn(label, url, bg=TEAL):
    return f'<table role="presentation" cellspacing="0" cellpadding="0" align="center" style="margin:6px auto"><tr><td bgcolor="{bg}" style="border-radius:26px"><a href="{url}" style="display:inline-block;padding:14px 30px;font:700 16px Arial,Helvetica,sans-serif;color:#ffffff;text-decoration:none">{e(label)}</a></td></tr></table>'
def block(lang, img, title, text, flip=False):
    rtl = lang == 'ar'; al = 'right' if rtl else 'left'; pad = 'padding-left:14px' if rtl else 'padding-right:14px'
    base = IMG + ('' if lang == 'fr' else lang + '/'); w = '150' if img == 'mobile.jpg' else '270'
    pic = f'<img src="{base}{img}" width="{w}" alt="{e(title)}" style="display:block;width:100%;max-width:{w}px;height:auto;border:1px solid #D9DFE5;border-radius:8px">'
    txt = f'<h3 style="margin:0 0 6px;font:700 17px Arial,Helvetica,sans-serif;color:{NAVY};text-align:{al}">{e(title)}</h3><p style="margin:0;font:15px/1.5 Arial,Helvetica,sans-serif;color:{INK};text-align:{al}">{e(text)}</p>'
    a, b = (txt, pic) if flip else (pic, txt); wa, wb = ('52%', '48%') if flip else ('48%', '52%')
    return f'<tr><td style="padding:14px 24px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td valign="middle" width="{wa}" style="{pad}">{a}</td><td valign="middle" width="{wb}">{b}</td></tr></table></td></tr>'
def card(lang, t, s):
    al = 'right' if lang == 'ar' else 'left'
    return f'<td valign="top" width="33%" style="padding:4px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="{PAPER}" style="border-radius:10px"><tr><td style="padding:12px;font:13px/1.45 Arial,Helvetica,sans-serif;color:{INK};text-align:{al}"><b style="color:{NAVY}">{e(t)}</b><br>{e(s)}</td></tr></table></td>'
FOOT = {'fr': ('Sijil · Gestion du temps de travail et des rotations', 'Tous droits réservés'), 'en': ('Sijil · Working-time and rotation management', 'All rights reserved'), 'ar': ('Sijil · تسيير وقت العمل والتناوب', 'جميع الحقوق محفوظة')}
ALT_MOIS = {'fr': 'Le pointage du mois', 'en': "The month's attendance", 'ar': 'حضور الشهر'}
def page(lang, d):
    rtl = lang == 'ar'; al = 'right' if rtl else 'left'
    cta = ''.join(f'<tr><td style="padding:4px 24px">{btn(*c)}</td></tr>' for c in d['ctas'])
    cards = ''
    if d.get('cards'): cards = f'<tr><td style="padding:10px 24px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr>{"".join(card(lang, *c) for c in d["cards"])}</tr></table></td></tr>'
    box = ''
    if d.get('box'): box = f'<tr><td style="padding:12px 24px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="{NAVY}" style="border-radius:12px"><tr><td align="center" style="padding:20px;font:16px/1.5 Arial,Helvetica,sans-serif;color:#ffffff">{d["box"]}</td></tr></table></td></tr>'
    blocks = ''.join(block(lang, *b) for b in d['blocks'])
    mois = '' if d.get('nomois') else f'<tr><td style="padding:6px 24px"><img src="{IMG}{"" if lang == "fr" else lang + "/"}mois.jpg" width="552" alt="{e(ALT_MOIS[lang])}" style="display:block;width:100%;height:auto;border:1px solid #D9DFE5;border-radius:10px"></td></tr>'
    f1, f2 = FOOT[lang]
    h = f'''<!doctype html><html lang="{lang}" dir="{'rtl' if rtl else 'ltr'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{e(d["title"])}</title></head>
<body style="margin:0;padding:0;background:#E6EDF2"><span style="display:none;max-height:0;overflow:hidden;opacity:0">{e(d["pre"])}</span>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#E6EDF2"><tr><td align="center" style="padding:20px 8px">
<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;font-family:Arial,Helvetica,sans-serif">
<tr><td bgcolor="{NAVY}" style="background:{NAVY} linear-gradient(135deg,{NAVY} 0%,{BLUE} 60%,{TEAL} 100%);padding:34px 24px 30px" align="center">
<img src="{IMG}logo.png" width="64" height="64" alt="Sijil" style="display:block;margin:0 auto 12px;border-radius:14px;background:#fff;padding:6px">
<div style="font:700 13px Arial,Helvetica,sans-serif;letter-spacing:3px;color:#BFEDEC">SIJIL</div>
<h1 style="margin:10px 0 8px;font:700 27px/1.25 Arial,Helvetica,sans-serif;color:#ffffff">{e(d["hero_t"])}</h1>
<p style="margin:0;font:16px/1.5 Arial,Helvetica,sans-serif;color:#E4F3F3">{e(d["hero_s"])}</p></td></tr>
<tr><td style="padding:24px 24px 6px;font:16px/1.6 Arial,Helvetica,sans-serif;color:{INK};text-align:{al}">{d["intro"]}</td></tr>
{mois}
{blocks}
{cards}
{box}
{cta}
<tr><td style="padding:18px 24px 26px;font:15px/1.6 Arial,Helvetica,sans-serif;color:{INK};text-align:{al}">{d["sign"]}</td></tr>
<tr><td bgcolor="{NAVY}" align="center" style="padding:16px 24px;font:12px/1.5 Arial,Helvetica,sans-serif;color:#B8C8D8">{e(f1)}<br>© 2026 <a href="https://jawladev.com/" target="_blank" style="color:#B8C8D8">JawlaDev</a> — {e(f2)}<br><a href="mailto:{MAIL}" style="color:#B8C8D8">{MAIL}</a></td></tr>
</table></td></tr></table></body></html>'''
    if rtl:   # arabe : police Cairo hébergée sur le site (chargée par les messageries qui acceptent les polices web, Arial sinon)
        h = h.replace('Arial,Helvetica,sans-serif', "Cairo,Arial,Helvetica,sans-serif").replace('<title>', '<style>' + ''.join("@font-face{font-family:Cairo;font-weight:%d;src:url(%sfonts/Cairo-%d.ttf) format('truetype')}" % (w, APP, w) for w in (400, 600, 700)) + 'body,td,h1,h3,p,div,span{font-family:Cairo,Arial,Helvetica,sans-serif}</style><title>', 1)
    return h
def p(t): return f'<p style="margin:0 0 12px">{t}</p>'
SIGN = {'fr': 'Cordialement,<br><b>JawlaDev</b><br><span style="color:' + GREY + '">Sijil — Gestion du temps de travail et des rotations<br>' + MAIL + '</span>',
        'en': 'Kind regards,<br><b>JawlaDev</b><br><span style="color:' + GREY + '">Sijil — Working-time and rotation management<br>' + MAIL + '</span>',
        'ar': 'مع أطيب التحيات،<br><b>JawlaDev</b><br><span style="color:' + GREY + '">Sijil — تسيير وقت العمل والتناوب<br>' + MAIL + '</span>'}
from emails_data import DATA
if __name__ == '__main__':
    out = os.path.join(ROOT, 'kit', 'emails'); os.makedirs(out, exist_ok=True)
    for lang in ('fr', 'en', 'ar'):
        for typ in ('premier-contact', 'direction', 'relance'):
            d = DATA(lang, typ, dict(APP=APP, DEMO=DEMO, FORM=FORM, MAIL=MAIL, MANUEL=manuel(lang), SIGN=SIGN[lang], p=p, b=lambda t: f'<b>{t}</b>'))
            open(os.path.join(out, f'Sijil-email-{typ}-{lang}.html'), 'w', encoding='utf-8').write(page(lang, d))
    print('e-mails ok')
