// Live check: the online HN forms are temporarily closed (no SMTP) while the
// public queue board and QR tracking remain available.
import { chromium } from 'playwright'
import path from 'node:path'

const OUT = path.resolve('..', 'evidence-v5')
const BASE = 'https://hn.pluakdaenghospital.cloud/'
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1366, height: 900 } })
page.setDefaultTimeout(30000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))

try {
  await page.goto(BASE)
  await page.getByText('ระบบขอ HN ออนไลน์ปิดให้บริการชั่วคราว').waitFor()
  console.log('closed heading visible')
  console.log('new button count:', await page.getByRole('button', { name: /ลงทะเบียนผู้ป่วยใหม่/ }).count())
  console.log('notice:', (await page.locator('[role="alert"]').innerText()).replace(/\n/g, ' ').slice(0, 160))
  await page.screenshot({ path: path.join(OUT, '40-hn-online-closed.png'), fullPage: false })

  // The API is closed too (not only the button hidden).
  const apiResult = await page.evaluate(async () => {
    const t = document.querySelector('meta[name="csrf-token"]').content
    const res = await fetch('./api/v1/auth/email/otp', {
      method: 'POST', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': t },
      body: JSON.stringify({ email: 'pharmacisttom@gmail.com', locale: 'th' }),
    })
    return { status: res.status, json: await res.json().catch(() => null) }
  })
  console.log('otp endpoint:', JSON.stringify(apiResult).slice(0, 220))
  if (apiResult.status !== 503) throw new Error('expected OTP endpoint to be closed (503)')

  const cfg = await page.evaluate(async () => (await fetch('./api/v1/portal/config')).json())
  console.log('portal config:', JSON.stringify(cfg))

  await page.getByRole('button', { name: /ดูกระดานคิวรวมของโรงพยาบาล/ }).click()
  await page.locator('.cl-board-grid').waitFor()
  await page.getByText('Registration').first().waitFor()
  console.log('board still available, URL:', page.url())
  const boardDate = await page.locator('.cl-board-date').innerText()
  console.log('board date:', boardDate.split('·')[0].trim())
  if (!boardDate.includes('2569')) throw new Error('board date is not Buddhist Era')
  await page.screenshot({ path: path.join(OUT, '41-live-board-be-date.png'), fullPage: false })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'hn-closed-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
