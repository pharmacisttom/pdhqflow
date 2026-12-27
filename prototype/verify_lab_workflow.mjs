// Browser verification of the lab workflow: login → booking → navigation sheet
// → arrival re-check → receive → queue → sync readiness. Synthetic data only.
import { chromium } from 'playwright'
import fs from 'node:fs'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
fs.mkdirSync(OUT, { recursive: true })
const USER = process.env.QFLOW_LAB_USER || 'lab'
const PASS = process.env.QFLOW_LAB_PASSWORD || 'QFlow-Lab-2026'
const HN = process.env.QFLOW_TEST_HN || 'TEST-002'
const PATIENT_NAME = process.env.QFLOW_TEST_NAME || 'ผู้ทดสอบ สอง'

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
const page = await ctx.newPage()
page.setDefaultTimeout(15000)
const errors = []
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

async function shot(name, p = page, full = true) {
  await p.waitForTimeout(350)
  await p.evaluate(() => document.fonts.ready)
  await p.screenshot({ path: path.join(OUT, name + '.png'), fullPage: full })
  console.log('shot', name)
}

try {
  await page.goto(BASE)
  await page.locator('input[name=username]').waitFor()
  await shot('01-login')
  await page.locator('input[name=username]').fill(USER)
  await page.locator('input[name=password]').fill(PASS)
  await page.locator('input[name=password]').press('Enter')
  await page.locator('aside').waitFor()
  await page.waitForTimeout(800)
  await shot('02-dashboard')

  await page.goto(BASE + '#/issue')
  await page.locator('input[name=hn]').waitFor()
  await shot('03-booking-empty')

  await page.locator('input[name=hn]').fill(HN)
  await page.getByRole('button', { name: /ตรวจสอบผู้ป่วย/ }).click()
  await page.locator('.sf-patient').waitFor()
  await page.locator('.sf-patient').getByText(PATIENT_NAME).waitFor()
  console.log('patient card loaded')

  await page.locator('select[aria-label="จุดบริการ"]').selectOption('REG')
  await page.locator('.sf-slotbtn').first().waitFor()
  console.log('slots:', await page.locator('.sf-slotbtn').count())
  await page.locator('.sf-slotbtn').first().click()
  const demoClass = page.locator('label.sf-class', { hasText: 'DEMO' }).locator('input')
  if (await demoClass.count()) await demoClass.check()
  await page.locator('form .sf-check input[type=checkbox][required]').check()
  await shot('04-booking-filled')

  await page.getByRole('button', { name: /ยืนยันการจองคิว/ }).click()
  await page.locator('.swal2-confirm').waitFor()
  await shot('05-booking-confirm', page, false)
  await page.locator('.swal2-confirm').click()
  await page.locator('.sf-paper').waitFor()
  await shot('06-navigation-sheet')
  console.log('booked & navigation sheet shown')

  await page.goto(BASE + '#/arrival')
  await page.locator('h2', { hasText: 'รับเข้าคิว' }).waitFor()
  await page.waitForTimeout(700)
  await shot('07-arrival-empty')
  const incoming = page.locator('.sf-box .sf-result').first()
  if (await incoming.count()) await incoming.click()
  else {
    await page.locator('.sf-form input').first().fill(HN)
    await page.getByRole('button', { name: 'ค้นหา' }).click()
    await page.locator('.sf-list .sf-result').first().waitFor()
    await page.locator('.sf-list .sf-result').first().click()
  }
  await page.locator('.sf-detail .sf-patient').waitFor()
  await page.waitForTimeout(500)
  await shot('08-arrival-verified')

  await page.locator('.sf-detail').getByRole('button', { name: /รับเข้าคิว/ }).click()
  await page.locator('.swal2-confirm').waitFor()
  await page.locator('.swal2-confirm').click()
  await page.waitForTimeout(1200)
  await shot('09-arrival-received')
  console.log('received')

  await page.goto(BASE + '#/queue')
  await page.locator('.sf-heading h1').waitFor()
  await page.waitForTimeout(600)
  await shot('10-queue')
  // open the most recent (non-terminal) row detail if not auto-selected
  console.log('queue rows:', await page.locator('tbody tr').count())

  await page.goto(BASE + '#/sync')
  await page.locator('h2', { hasText: 'สถานะการเชื่อมต่อ HIMPRO' }).waitFor()
  await page.waitForTimeout(600)
  await shot('11-sync-readiness')

  await page.goto(BASE + '#/points')
  await page.locator('.sf-grid').first().waitFor();
  await page.waitForTimeout(500)
  await shot('12-points')

  await page.goto(BASE + '#/tv')
  await page.waitForTimeout(500)
  await shot('13-tv')

  // mobile booking layout
  const mobile = await ctx.newPage()
  await mobile.setViewportSize({ width: 390, height: 844 })
  await mobile.goto(BASE + '#/issue')
  await mobile.locator('input[name=hn]').waitFor()
  await mobile.waitForTimeout(500)
  await shot('14-booking-mobile', mobile)

  console.log('ERRORS', JSON.stringify(errors, null, 2))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors, null, 2))
  process.exitCode = 1
} finally {
  await browser.close()
}
