// E2E part 1 (local bridge only): submit online HN request on the cloud portal with mock OTP.
import { chromium } from 'playwright'
import path from 'node:path'
import fs from 'node:fs'

const portal = 'http://localhost/pdhqflow/cloud/public/'
const OUT = path.resolve('..', 'evidence-v5')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const c = await browser.newPage({ viewport: { width: 1366, height: 900 } })
c.setDefaultTimeout(20000)
const errors = []
c.on('pageerror', (e) => errors.push(e.message))
c.on('console', (m) => { if (m.type() === 'error') errors.push(m.text()) })
const input = (n) => c.locator('[name=' + n + ']')
try {
  await c.goto(portal)
  await c.getByText('ลงทะเบียนผู้ป่วยใหม่', { exact: true }).first().waitFor()
  await c.getByText('ลงทะเบียนผู้ป่วยใหม่', { exact: true }).first().click()

  await input('kind').selectOption('passport')
  const suffix = Date.now()
  const docId = 'E2E-PASS-' + suffix
  await input('document').fill(docId)
  await input('country').fill('ZZ')
  await input('name').fill('E2E TEST PATIENT')
  await input('dob').fill('1990-01-01')
  await input('notice').check()
  const next = () => c.locator('form .cl-cta').last().click()
  await next()

  await input('email').fill('e2e' + suffix + '@example.test')
  await next()
  await input('code').waitFor()
  const code = await c.locator('.cl-tip b').innerText()
  console.log('mock otp shown', code.length === 6)
  await input('code').fill(code)
  await next()

  await c.getByText('ส่งคำขอ', { exact: true }).last().waitFor()
  await c.screenshot({ path: path.join(OUT, '30-cloud-review-step.png'), fullPage: false })
  await c.getByText('ส่งคำขอ', { exact: true }).last().click()
  await c.locator('.cl-ref').waitFor()
  const refText = await c.locator('.cl-ref').innerText()
  const ref = refText.match(/[a-f0-9-]{36}/i)[0]
  fs.writeFileSync(path.resolve('..', 'tools', '.e2e_ref.txt'), ref + '\n' + docId + '\n', 'utf8')
  console.log('REF', ref, 'DOC', docId)
  await c.screenshot({ path: path.join(OUT, '31-cloud-request-submitted.png'), fullPage: false })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await c.screenshot({ path: path.join(OUT, 'cloud-e2e-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
