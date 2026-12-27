// One-off initial configuration of the real 240 qflow DB (local admin session):
// point REG "ลงทะเบียน" + hourly weekday slots for the next ~60 days.
import { chromium } from 'playwright'
import path from 'node:path'

const BASE = 'http://localhost/pdhqflow/intranet/public/'
const OUT = path.resolve('..', 'evidence-v5')
const COOKIE = process.env.QFLOW_SESSION_COOKIE
if (!COOKIE) throw new Error('QFLOW_SESSION_COOKIE missing')

const browser = await chromium.launch({ channel: 'chrome', headless: true })
const ctx = await browser.newContext({ viewport: { width: 1440, height: 960 } })
await ctx.addCookies([{ name: process.env.QFLOW_SESSION_NAME || 'pdhq_intranet', value: COOKIE, domain: 'localhost', path: '/' }])
const page = await ctx.newPage()
page.setDefaultTimeout(20000)
const errors = []
page.on('pageerror', (e) => errors.push('pageerror: ' + e.message))
page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()) })
page.on('response', (r) => { if (r.status() >= 400) errors.push(r.status() + ' ' + r.url()) })

async function post(pathname, body) {
  return page.evaluate(async ({ pathname, body }) => {
    const token = document.querySelector('meta[name=csrf-token]').content
    const res = await fetch('./api/v1/' + pathname, {
      method: 'POST', cache: 'no-store',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(body),
    })
    const json = await res.json().catch(() => null)
    return { status: res.status, json }
  }, { pathname, body })
}

try {
  await page.goto(BASE + '#/points')
  await page.locator('input[name=code]').waitFor()

  const point = await post('points', {
    code: 'REG', prefix: 'REG', name: 'ลงทะเบียน', room: 'ห้องบัตร ตึก OPD1',
    building: 'ตึก OPD', floor: '1', english: 'Registration',
    description: 'จุดจองคิวนัดล่วงหน้าและรับเข้าคิวผู้ป่วยนอก',
    roomcode: 'CARD1', clinic: '', send_scr_room: '', open: true,
  })
  console.log('point', point.status, JSON.stringify(point.json).slice(0, 240))

  const windows = [
    ['08:00', '09:00'], ['09:00', '10:00'], ['10:00', '11:00'], ['11:00', '12:00'],
    ['13:00', '14:00'], ['14:00', '15:00'], ['15:00', '16:00'],
  ]
  let created = 0, skipped = 0
  for (const [start, end] of windows) {
    const r = await post('slots/bulk', {
      point: 'REG', from: '2026-12-28', to: '2027-02-26',
      start, end, capacity: 10, days: [1, 2, 3, 4, 5], open: true,
    })
    console.log('slots', start, r.status, JSON.stringify(r.json))
    if (r.status !== 200) throw new Error('bulk failed ' + r.status)
    created += r.json.created; skipped += r.json.skipped
  }
  console.log('slots created', created, 'skipped', skipped)

  await page.goto(BASE + '#/slots')
  await page.waitForTimeout(1200)
  await page.screenshot({ path: path.join(OUT, '24-real-slots-configured.png'), fullPage: false })
  const summary = (await page.locator('main').innerText()).slice(0, 320)
  console.log('slots page', JSON.stringify(summary))

  await page.goto(BASE + '#/issue')
  await page.locator('input[name=hn]').waitFor()
  await page.waitForTimeout(700)
  const opts = await page.locator('select[aria-label="จุดบริการ"] option').allInnerTexts()
  console.log('point options', JSON.stringify(opts))
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'setup-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
