// Live check: open the exact patient QR URL on the Hostinger VPS.
// Pass the journey token in QR_TOKEN from the 240 patient_journeys row.
import { chromium } from 'playwright'
import path from 'node:path'

const token = process.env.QR_TOKEN
if (!/\S{32,}/.test(token || '')) throw new Error('QR_TOKEN required')
const url = 'https://hn.pluakdaenghospital.cloud/#/journey/' + token
const OUT = path.resolve('..', 'evidence-v5')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 420, height: 900 } })
page.setDefaultTimeout(30000)
const errors = []
const responses = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
page.on('response', async (r) => {
  if (r.url().includes('/api/v1/')) responses.push([r.status(), r.url().replace(/\?.*/, '')])
})
try {
  await page.goto(url)
  await page.waitForTimeout(4000)
  const text = await page.locator('body').innerText()
  console.log('URL hash:', (await page.evaluate(() => location.hash)).slice(0, 30) + '…')
  console.log('status text:', text.replace(/\n/g, ' | ').slice(0, 500))
  console.log('api responses:', JSON.stringify(responses))
  console.log('page errors:', JSON.stringify(errors))
  await page.screenshot({ path: path.join(OUT, '45-vps-qr-journey.png'), fullPage: true })
} catch (e) {
  console.error('FAILED', e)
  console.log('api responses:', JSON.stringify(responses))
  console.log('page errors:', JSON.stringify(errors))
  await page.screenshot({ path: path.join(OUT, '45-vps-qr-journey-failure.png'), fullPage: true }).catch(() => {})
  process.exitCode = 1
} finally {
  await browser.close()
}
