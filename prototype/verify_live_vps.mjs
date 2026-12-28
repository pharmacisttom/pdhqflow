// Live VPS verification after Hostinger deployment (28 Dec 2026).
import { chromium } from 'playwright'
import path from 'node:path'

const OUT = path.resolve('..', 'evidence-v5')
const BASE = 'https://hn.pluakdaenghospital.cloud/'
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1366, height: 900 } })
page.setDefaultTimeout(30000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

try {
  await page.goto(BASE)
  await page.getByText('ลงทะเบียนผู้ป่วยใหม่', { exact: true }).first().waitFor()
  console.log('landing OK:', (await page.locator('body').innerText()).slice(0, 80).replace(/\n/g, ' | '))
  await page.screenshot({ path: path.join(OUT, '37-live-vps-home.png'), fullPage: false })

  await page.goto(BASE + '#/board')
  await page.getByText('กระดานคิวสาธารณะ').waitFor()
  await page.locator('.cl-board-grid').waitFor()
  await page.getByText('Registration').first().waitFor()
  console.log('board OK:', (await page.locator('main').innerText()).slice(0, 200).replace(/\n/g, ' | '))
  await page.screenshot({ path: path.join(OUT, '38-live-vps-board.png'), fullPage: false })

  await page.goto(BASE + '#/admin')
  await page.getByText('กรอกรหัส 6 หลักจากแอป Google Authenticator').waitFor()
  console.log('admin form OK: Google Authenticator prompt visible')
  await page.screenshot({ path: path.join(OUT, '39-live-vps-admin-google-auth.png'), fullPage: false })

  const health = await page.evaluate(async () => (await fetch('api/v1/health')).json())
  console.log('health:', JSON.stringify(health))
  // /admin intentionally calls the dashboard once to detect "not signed in" → 403 is expected.
  console.log('ERRORS (excluding expected admin 403)', JSON.stringify(errors.filter((e) => !e.includes('admin/dashboard') && !e.includes('status of 403'))))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'live-vps-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
