// Local UI evidence for the public queue board (#/board) with a synthetic snapshot.
import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/cloud/public/'
const OUT = path.resolve('..', 'evidence-v5')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1440, height: 1100 } })
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

try {
  await page.goto(BASE + '#/board')
  await page.getByText('กระดานคิวสาธารณะ').waitFor()
  await page.getByText('REG-103').waitFor()
  const text = await page.locator('main').innerText()
  console.log(JSON.stringify(text.slice(0, 700)))
  console.log('waiting number shown?', text.includes('REG-110'), 'completed shown?', text.includes('เสร็จสิ้นวันนี้'))
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, '35-public-queue-board-desktop.png'), fullPage: false })
  await page.setViewportSize({ width: 420, height: 900 })
  await page.waitForTimeout(300)
  await page.screenshot({ path: path.join(OUT, '36-public-queue-board-mobile.png'), fullPage: false })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'public-board-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
