// Verify the real 240 configuration: REG point + 315 weekday slots, then the
// booking screen shows the point and real available rounds for 28 Dec 2026.
import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
const COOKIE = process.env.QFLOW_SESSION_COOKIE
if (!COOKIE) throw new Error('QFLOW_SESSION_COOKIE missing')
const HN = process.env.QFLOW_REAL_HN
if (!HN) throw new Error('Set QFLOW_REAL_HN before running')

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
await ctx.addCookies([{ name: process.env.QFLOW_SESSION_NAME || 'pdhq_intranet', value: COOKIE, domain: 'localhost', path: '/' }])
const page = await ctx.newPage()
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

try {
  // Slots page for Monday 28 Dec 2026 (first weekday with rounds)
  await page.goto(BASE + '#/slots')
  await page.locator('input[aria-label="วันที่รับบริการ"]').waitFor()
  await page.locator('input[aria-label="วันที่รับบริการ"]').fill('2026-12-28')
  await page.waitForTimeout(1200)
  const slotText = await page.locator('main').innerText()
  console.log('slots page snippet', JSON.stringify(slotText.slice(0, 420)))
  console.log('bull-run rows shown?', await page.locator('main').getByText('08:00 – 09:00').count())
  await page.screenshot({ path: path.join(OUT, '24-real-slots-configured.png'), fullPage: false })

  // Booking page: point REG exists, has rounds; real HN lookup still works
  await page.goto(BASE + '#/issue')
  await page.locator('input[name=hn]').waitFor()
  await page.waitForTimeout(500)
  const opts = await page.locator('select[aria-label="จุดบริการ"] option').allInnerTexts()
  console.log('point options', JSON.stringify(opts))
  await page.locator('input[name=hn]').fill(HN)
  await page.getByRole('button', { name: /ตรวจสอบผู้ป่วย/ }).click()
  await page.locator('.sf-patient').waitFor()
  await page.locator('input[name=date]').fill('2026-12-28')
  await page.locator('select[aria-label="จุดบริการ"]').selectOption('REG')
  await page.locator('.sf-slotbtn').first().waitFor()
  console.log('slot buttons', await page.locator('.sf-slotbtn').count())
  await page.locator('.sf-slotbtn').first().click()
  await page.locator('label.sf-class').first().locator('input').check()
  await page.locator('form .sf-check input[type=checkbox][required]').check()
  await page.waitForTimeout(400)
  await page.screenshot({ path: path.join(OUT, '25-real-booking-ready.png'), fullPage: false })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'setup-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
