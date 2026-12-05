// html → PDF (Chromium / Playwright). Usage : node html2pdf.js entrée.html sortie.pdf [A4|A5] [pied-de-page-texte]
let chromium; try { ({ chromium } = require('playwright')); } catch (e) { ({ chromium } = require('/opt/node-tools/node_modules/playwright')); }
const path = require('path');
(async () => {
  const [, , input, output, format = 'A4', footer = ''] = process.argv;
  const b = await chromium.launch(); const p = await b.newPage();
  await p.goto('file://' + path.resolve(input)); await p.waitForTimeout(1500);
  const opts = { path: output, format, printBackground: true, preferCSSPageSize: format === 'CSS' };
  if (format === 'CSS') delete opts.format;
  if (footer) { opts.displayHeaderFooter = true; opts.headerTemplate = '<span></span>'; opts.footerTemplate = '<div style="width:100%;font-size:8px;color:#6B7785;text-align:center;font-family:Cairo,DejaVu Sans,Arial">' + footer + ' · <span class="pageNumber"></span> / <span class="totalPages"></span></div>'; opts.margin = { top: '14mm', bottom: '16mm', left: '12mm', right: '12mm' }; }
  await p.pdf(opts); await b.close();
})();
