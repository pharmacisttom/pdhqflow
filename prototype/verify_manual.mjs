// Browser check for the new intranet "คู่มือการใช้งานระบบ" sidebar item/page.
// Also generates the downloadable A4 PDF from the same rendered manual.
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { PDFDocument } from 'pdf-lib'

const ROOT = path.resolve('..')
const OUT = path.join(ROOT, 'evidence-v5')
const BASE = 'http://localhost/pdhqflow/intranet/public/'
const USER = process.env.QFLOW_LAYOUT_USER
const PASS = process.env.QFLOW_LAYOUT_PASSWORD
if (!USER || !PASS) throw new Error('Set QFLOW_LAYOUT_USER / QFLOW_LAYOUT_PASSWORD to a temporary local admin account.')

const pdfPath = path.join(ROOT, 'intranet', 'public', 'manual', 'PDHQFlow-User-Manual-TH.pdf')
fs.mkdirSync(path.dirname(pdfPath), { recursive: true })

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } })
page.setDefaultTimeout(30000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))

try {
  await page.goto(BASE)
  await page.locator('input[name="username"]').fill(USER)
  await page.locator('input[name="password"]').fill(PASS)
  await page.getByRole('button', { name: 'เข้าสู่ระบบ' }).click()
  await page.waitForFunction(() => !!document.querySelector('.sf aside'))

  const sidebarLink = page.getByRole('link', { name: /คู่มือการใช้งานระบบ/ })
  console.log('sidebar manual link:', await sidebarLink.count())
  if (await sidebarLink.count() !== 1) throw new Error('manual sidebar link not found exactly once')
  await sidebarLink.click()
  await page.locator('.sf-manual').waitFor()
  const title = await page.locator('.sf-manual h2').innerText()
  const cards = await page.locator('.sf-manual-card').count()
  const download = page.locator('.sf-manual-download')
  const href = await download.getAttribute('href')
  console.log('manual loaded:', title, '| cards=' + cards, '| download=' + href)
  if (!title.includes('คู่มือการใช้งานระบบ')) throw new Error('manual title missing')
  if (cards !== 10) throw new Error('expected 10 manual sections, got ' + cards)
  if (!href || !href.endsWith('PDHQFlow-User-Manual-TH.pdf')) throw new Error('PDF download href missing')
  await page.screenshot({ path: path.join(OUT, '44-manual-page.png'), fullPage: false })

  // Print a clean A4 manual from the same content. Override the A5 slip print
  // rules which otherwise force the whole body to a 148mm-wide page.
  await page.addStyleTag({
    content: [
      '@page { size: A4; margin: 15mm 14mm 16mm; }',
      'html, body { width: auto !important; }',
      // A5-slip print CSS hides any shell without .sf-paper; the manual is printed from its own page.
      '.sf.sf-shell { display: block !important; }',
      '.sf, .sf .sf-work, .sf .sf-work main { background: #fff !important; color: #123142 !important; }',
      '.sf .sf-work main { display: block !important; width: 100% !important; max-width: none !important; margin: 0 !important; padding: 0 !important; }',
      '.sf .sf-manual { max-width: none !important; gap: 6mm !important; }',
      '.sf .sf-manual-hero { padding: 0 0 4mm !important; border: 0 !important; border-bottom: 1px solid #9fc7c0 !important; border-radius: 0 !important; background: #fff !important; }',
      '.sf .sf-manual-hero .sf-chip { display: inline-flex !important; margin-bottom: 2mm !important; }',
      '.sf .sf-manual-mark, .sf .sf-manual-download { display: none !important; }',
      '.sf .sf-manual-grid { display: block !important; }',
      '.sf .sf-manual-card { margin: 0 0 4mm !important; padding: 0 !important; border: 0 !important; border-radius: 0 !important; background: #fff !important; break-inside: avoid; }',
      '.sf .sf-manual-title > span { min-width: 24px !important; height: 24px !important; border-radius: 6px !important; font-size: 10pt !important; }',
      '.sf .sf-manual-card h3 { font-size: 13pt !important; }',
      '.sf .sf-manual-card ol, .sf .sf-manual-card ul { font-size: 10.5pt !important; line-height: 1.62 !important; }',
      '.sf .sf-manual-note { font-size: 9.5pt !important; padding: 5px 8px !important; }',
      '.sf .sf-manual-footer { margin-top: 4mm !important; }',
    ].join('\n'),
  })
  await page.emulateMedia({ media: 'print' })
  await page.pdf({
    path: pdfPath,
    format: 'A4',
    printBackground: true,
    preferCSSPageSize: true,
  })
  const pdf = await PDFDocument.load(fs.readFileSync(pdfPath))
  const first = pdf.getPage(0)
  console.log('manual PDF pages=' + pdf.getPageCount() + ' size=' + fs.statSync(pdfPath).size + ' bytes, first page=' + first.getWidth().toFixed(1) + 'x' + first.getHeight().toFixed(1))
  if (pdf.getPageCount() < 2) throw new Error('manual PDF unexpectedly short')
  fs.copyFileSync(pdfPath, path.join(ROOT, 'docs', 'PDHQFlow-User-Manual-TH.pdf'))
  await page.screenshot({ path: path.join(OUT, '44b-manual-print-preview.png'), fullPage: false })

  // The static download URL must serve the generated PDF.
  const served = await page.evaluate(async () => {
    const r = await fetch('./manual/PDHQFlow-User-Manual-TH.pdf', { cache: 'no-store' })
    return { status: r.status, type: r.headers.get('content-type'), len: (await r.arrayBuffer()).byteLength }
  })
  console.log('download URL check: ' + JSON.stringify(served))
  if (served.status !== 200 || served.len !== fs.statSync(pdfPath).size) throw new Error('served PDF does not match generated file')

  console.log('ERRORS ' + JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'manual-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS ' + JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
