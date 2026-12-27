import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
const page = await ctx.newPage()
page.setDefaultTimeout(15000)
const errors = []
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) })
try {
  await page.goto(BASE)
  await page.locator('input[name=username]').fill('lab')
  await page.locator('input[name=password]').fill('QFlow-Lab-2026')
  await page.locator('input[name=password]').press('Enter')
  await page.locator('aside').waitFor()

  // queue detail -> reprint navigation sheet: QR now encodes the token in lab mode
  await page.goto(BASE + '#/queue')
  await page.locator('tbody tr').first().waitFor()
  await page.locator('tbody tr').first().click()
  await page.getByRole('button', { name: /ใบนำทาง A5/ }).click()
  await page.locator('.sf-paper').waitFor()
  await page.waitForTimeout(600)
  await page.screenshot({ path: path.join(OUT, '15-sheet-with-qr.png'), fullPage: false })
  console.log('qr count', await page.locator('.sf-qr svg').count())

  // booking layout after lookup (no submit)
  await page.goto(BASE + '#/issue')
  await page.locator('input[name=hn]').fill('TEST-001')
  await page.getByRole('button', { name: /ตรวจสอบผู้ป่วย/ }).click()
  await page.locator('.sf-patient').waitFor()
  await page.locator('label.sf-class').first().scrollIntoViewIfNeeded()
  await page.waitForTimeout(300)
  await page.screenshot({ path: path.join(OUT, '16-booking-patient-card.png'), fullPage: false })
  const cls = await page.locator('label.sf-class').first().evaluate((el) => getComputedStyle(el).display)
  console.log('sf-class display', cls)

  // sync page after details is closed
  await page.goto(BASE + '#/sync')
  await page.locator('h2', { hasText: 'สถานะการเชื่อมต่อ HIMPRO' }).waitFor()
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, '17-sync-compact.png'), fullPage: false })

  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'failure2.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
