// Print-layout verification for the real A5 patient navigation sheet on 240.
// Uses a temporary admin account created for this check only.
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'
import { PDFDocument } from 'pdf-lib'

const OUT = path.resolve('..', 'evidence-v5')
const BASE = 'http://localhost/pdhqflow/intranet/public/'
const USER = process.env.QFLOW_LAYOUT_USER
const PASS = process.env.QFLOW_LAYOUT_PASSWORD
if (!USER || !PASS) throw new Error('Set QFLOW_LAYOUT_USER / QFLOW_LAYOUT_PASSWORD to a temporary local admin account (delete it after the check).')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1100, height: 1000 } })
page.setDefaultTimeout(30000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))

try {
  await page.goto(BASE)
  await page.locator('input[name="username"]').fill(USER)
  await page.locator('input[name="password"]').fill(PASS)
  await page.getByRole('button', { name: 'เข้าสู่ระบบ' }).click()
  await page.waitForFunction(() => !!document.querySelector('.sf aside'))
  console.log('logged in (temporary layout account)')

  await page.goto(BASE + '#/queue')
  await page.getByRole('button', { name: /ใบนำทาง A5/ }).first().waitFor()
  await page.getByRole('button', { name: /ใบนำทาง A5/ }).first().click()
  await page.getByText('ใบนำทางผู้ป่วย', { exact: true }).waitFor()
  await page.locator('.sf-paper').waitFor()
  await page.waitForTimeout(800)
  console.log('print page opened: ' + page.url())

  // Print media is what the printer/PDF sees.
  await page.emulateMedia({ media: 'print' })
  await page.waitForTimeout(500)

  const metrics = await page.evaluate(() => {
    const paper = document.querySelector('.sf-paper')
    const rect = paper.getBoundingClientRect()
    const style = getComputedStyle(paper)
    const padRight = parseFloat(style.paddingRight)
    const padBottom = parseFloat(style.paddingBottom)
    const all = [...paper.querySelectorAll('*')]
    const maxRight = Math.max(...all.map((el) => el.getBoundingClientRect().right))
    const maxBottom = Math.max(...all.map((el) => el.getBoundingClientRect().bottom))
    const footer = paper.querySelector('footer').getBoundingClientRect()
    const qrText = paper.querySelector('.sf-qr > div').getBoundingClientRect()
    const clipped = all.filter((el) => el.scrollWidth > el.clientWidth + 1 && ['block', 'flex'].includes(getComputedStyle(el).display)).slice(0, 10).map((el) => el.tagName + '.' + el.className)
    return {
      paper: {
        width: rect.width, height: rect.height, left: rect.left, top: rect.top,
        scrollHeight: paper.scrollHeight, clientHeight: paper.clientHeight,
        padRight, padBottom, display: style.display,
      },
      maxRight, maxBottom,
      footer: { bottom: footer.bottom, top: footer.top },
      qrText: { left: qrText.left, right: qrText.right, width: qrText.width },
      contentRightLimit: rect.right - padRight,
      contentBottomLimit: rect.bottom - padBottom,
      clipped,
      docScrollWidth: document.documentElement.scrollWidth,
      docClientWidth: document.documentElement.clientWidth,
    }
  })
  console.log('METRICS ' + JSON.stringify(metrics))
  if (metrics.paper.height > metrics.paper.clientHeight + 1 && metrics.paper.scrollHeight > metrics.paper.clientHeight + 1) throw new Error('paper content overflows page height')
  if (metrics.paper.scrollHeight > metrics.paper.clientHeight + 1) throw new Error('paper scrollHeight exceeds clientHeight')
  if (metrics.maxRight > metrics.contentRightLimit + 1.5) throw new Error('content overflows right padding')
  if (metrics.maxBottom > metrics.contentBottomLimit + 1.5) throw new Error('content overflows bottom padding')
  if (metrics.clipped.length) throw new Error('clipped elements: ' + JSON.stringify(metrics.clipped))
  console.log('layout fits with padding: right=' + (metrics.contentRightLimit - metrics.maxRight).toFixed(1) + 'px spare, bottom=' + (metrics.contentBottomLimit - metrics.footer.bottom).toFixed(1) + 'px spare')

  await page.screenshot({ path: path.join(OUT, '43-navigation-sheet-print.png'), fullPage: true })

  const pdfPath = path.join(OUT, '43-navigation-sheet-A5.pdf')
  await page.pdf({ path: pdfPath, format: 'A5', printBackground: true, preferCSSPageSize: true, margin: { top: '0', right: '0', bottom: '0', left: '0' } })
  const pdf = await PDFDocument.load(fs.readFileSync(pdfPath))
  console.log('PDF pages=' + pdf.getPageCount() + ' size=' + fs.statSync(pdfPath).size + ' bytes')
  if (pdf.getPageCount() !== 1) throw new Error('PDF should be a single A5 page, got ' + pdf.getPageCount())

  // Worst case in the current design: up to 8 service points on the slip.
  const worst = await page.evaluate(() => {
    const steps = document.querySelector('.sf-steps')
    while (steps.children.length < 8) steps.appendChild(steps.children[0].cloneNode(true))
    const paper = document.querySelector('.sf-paper')
    const pr = paper.getBoundingClientRect()
    return { height: pr.height, scrollHeight: paper.scrollHeight, clientHeight: paper.clientHeight, footerBottom: paper.querySelector('footer').getBoundingClientRect().bottom, limit: pr.bottom - parseFloat(getComputedStyle(paper).paddingBottom) }
  })
  console.log('WORST 8-step check ' + JSON.stringify(worst))
  if (worst.scrollHeight > worst.clientHeight + 1 || worst.footerBottom > worst.limit + 1.5) throw new Error('8-step navigation sheet does not fit one A5 page')

  console.log('ERRORS ' + JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'print-layout-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS ' + JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
