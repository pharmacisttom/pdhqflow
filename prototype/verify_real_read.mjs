// Verifies the real HIMPRO 251 read path in the live (240) profile.
// A short-lived admin session is injected from the caller (no password needed).
import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
const COOKIE = process.env.QFLOW_SESSION_COOKIE
const NAME = process.env.QFLOW_SESSION_NAME || 'pdhq_intranet'
const HN = process.env.QFLOW_REAL_HN
if (!HN) throw new Error('Set QFLOW_REAL_HN to a synthetic/test HN before running')
if (!COOKIE) throw new Error('QFLOW_SESSION_COOKIE missing')

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
await ctx.addCookies([{ name: NAME, value: COOKIE, domain: 'localhost', path: '/' }])
const page = await ctx.newPage()
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

try {
  await page.goto(BASE + '#/issue')
  await page.locator('input[name=hn]').waitFor()
  console.log('chip', (await page.locator('.sf-chip').first().innerText()).trim())
  await page.locator('input[name=hn]').fill(HN)
  await page.getByRole('button', { name: /ตรวจสอบผู้ป่วย/ }).click()
  await page.locator('.sf-patient').waitFor()
  const card = await page.locator('.sf-patient').innerText()
  console.log('PATIENT_CARD', JSON.stringify(card.slice(0, 500)))
  console.log('synthetic?', card.includes('ผู้ทดสอบ'))
  await page.screenshot({ path: path.join(OUT, '20-real-himpro-patient.png'), fullPage: false })

  console.log('class radios', await page.locator('label.sf-class').count())
  console.log('class text', JSON.stringify((await page.locator('label.sf-class').first().innerText()).slice(0, 200)))

  // points / slots readiness under the real 240 database
  await page.goto(BASE + '#/points')
  await page.locator('.sf-grid').first().waitFor()
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, '21-real-points-empty.png'), fullPage: false })
  console.log('points page text', JSON.stringify((await page.locator('main').innerText()).slice(0, 300)))

  await page.goto(BASE + '#/sync')
  await page.locator('h2', { hasText: 'สถานะการเชื่อมต่อ HIMPRO' }).waitFor()
  await page.waitForTimeout(500)
  console.log('read gate text', (await page.locator('main').innerText()).match(/อ่าน HIMPRO 251[^\n]*/)?.[0])
  console.log('write gate text', (await page.locator('main').innerText()).match(/เขียน HIMPRO 254[^\n]*/)?.[0])
  await page.screenshot({ path: path.join(OUT, '22-real-sync.png'), fullPage: false })

  // public tracking page with an unknown token: the page itself must load (not 503/login)
  const t = await ctx.newPage()
  const resp = await t.goto(BASE + 'track/' + 'a'.repeat(64))
  console.log('track page status', resp.status())
  await t.waitForTimeout(800)
  await t.screenshot({ path: path.join(OUT, '23-track-page.png'), fullPage: false })
  console.log('track text', JSON.stringify((await t.locator('body').innerText()).slice(0, 200)))

  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'real-read-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
