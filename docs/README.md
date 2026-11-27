# Documentation de Sijil

Livrables du kit commercial (dossier `../kit/`, en français, anglais et arabe) :
- `Sijil-manuel-<fr|en|ar>.pdf` : manuel d'utilisation avec captures d'écran.
- `emails/Sijil-email-<premier-contact|direction|relance>-<fr|en|ar>.html` : e-mails HTML prêts à envoyer.
- `Sijil-flyer-<lang>.pdf` (A5) et `Sijil-depliant-<lang>.pdf` (A4 paysage, 3 volets) : QR code vers https://sijil.jawladev.com/.
- La présentation (`docs/Sijil-Presentation.pptx`) est copiée dans la vitrine par l'autre session.

Sources et scripts :
- `captures/` (français), `captures/en/`, `captures/ar/` : captures d'une **entreprise fictive** (SARL Horizon Services). Aucune donnée réelle.
- `build/content.py` : texte français du manuel ; `build/trad/` : traductions anglaise et arabe (une entrée par texte, dans l'ordre) ; `build/build_manuel_langues.py`, `build/build_flyers.py`, `build/build_deck.py`, `build/images.py`, `build/html2pdf.js` ; `../mail/build_emails_langues.py` + `../mail/emails_data.py`.
- `Securite.md` : revue de sécurité (interne).

Régénérer : captures (voir `../CLAUDE.md`), `SIJIL_LANG=en|ar` pour les langues, puis `images.py`, `build_manuel_langues.py` + `html2pdf.js`, `build_flyers.py`, `build_emails_langues.py`.
