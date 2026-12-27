// E2E part 3: patient opens the cloud journey page from the QR token (no login).
import { chromium } from 'playwright'
import path from 'node:path'
import fs from 'node:fs'

const OUT = path.resolve('..', 'evidence-v5')
const token = fs.readFileSync(path.resolve('..', 'tools', '.e2e_journey.txt'), 'utf8').split(/\r?\n/)[0]
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 420, height: 900 } })
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
try {
  await page.goto('http://localhost/pdhqflow/cloud/public/#/journey/' + token)
  await page.getByText('ติดตามคิวของฉัน').waitFor()
  await page.getByText('REG-777').waitFor()
  const text = await page.locator('main').innerText()
  console.log(JSON.stringify(text.slice(0, 500)))
  console.log('HIS queue shown?', text.includes('7'))
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, '34-cloud-journey-patient.png'), fullPage: false })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'cloud-journey-failure.png'), fullPage: true }).catch(() => {})
  process.exitCode = 1
} finally {
  await browser.close()
}
