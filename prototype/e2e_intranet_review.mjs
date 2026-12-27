// E2E part 2: intranet HN review screen → approve the request pulled from cloud.
import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
const COOKIE = process.env.QFLOW_SESSION_COOKIE
const HN = process.env.E2E_HN || 'E2E-HN-0001'
if (!COOKIE) throw new Error('QFLOW_SESSION_COOKIE missing')

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
await ctx.addCookies([{ name: process.env.QFLOW_SESSION_NAME || 'pdhq_intranet', value: COOKIE, domain: 'localhost', path: '/' }])
const page = await ctx.newPage()
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

try {
  await page.goto(BASE + '#/records')
  await page.locator('.sf-result', { hasText: 'E2E TEST PATIENT' }).first().waitFor()
  await page.locator('.sf-result', { hasText: 'E2E TEST PATIENT' }).first().click()
  await page.locator('.sf-detail').waitFor()
  await page.locator('.sf-detail').getByText('ผลค้นหา HIMPRO 251').waitFor()
  await page.waitForTimeout(400)
  console.log('detail snippet', JSON.stringify((await page.locator('.sf-detail').innerText()).slice(0, 320)))
  await page.screenshot({ path: path.join(OUT, '32-intranet-hn-review.png'), fullPage: false })

  await page.locator('.sf-detail input[aria-label="HN ที่อนุมัติ"]').fill(HN)
  await page.locator('.sf-detail input[placeholder^="เช่น ตรวจบัตร"]').fill('ตรวจเอกสารยืนยันตัวตนกับผู้ขอแล้ว (E2E)')
  await page.locator('.sf-detail input[type=checkbox]').check()
  await page.locator('.sf-detail button.sf-main', { hasText: 'อนุมัติ' }).click()
  await page.locator('.swal2-confirm').waitFor()
  await page.locator('.swal2-confirm').click()
  await page.waitForTimeout(1500)
  await page.screenshot({ path: path.join(OUT, '33-intranet-hn-approved.png'), fullPage: false })
  const detail = await page.locator('.sf-detail').innerText()
  console.log('approved shown?', detail.includes('อนุมัติแล้ว'), detail.includes(HN))
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'intranet-e2e-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
