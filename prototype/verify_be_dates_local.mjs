// Local-only browser check: BE date-of-birth picker and BE review date.
// Requires the local cloud env temporarily enabling CLOUD_PUBLIC_ENABLED=true.
import { chromium } from 'playwright'
import path from 'node:path'

const OUT = path.resolve('..', 'evidence-v5')
const BASE = 'http://localhost/pdhqflow/cloud/public/'
const browser = await chromium.launch({ channel: 'chrome', headless: true })
const page = await browser.newPage({ viewport: { width: 1000, height: 1100 } })
page.setDefaultTimeout(30000)
const errors = []
page.on('pageerror', (e) => errors.push(e.message))

try {
  await page.goto(BASE)
  await page.getByRole('button', { name: /ลงทะเบียนผู้ป่วยใหม่/ }).waitFor()
  await page.getByRole('button', { name: /ลงทะเบียนผู้ป่วยใหม่/ }).click()
  const day = page.getByLabel('วันเกิด - วัน')
  await day.waitFor()
  console.log('BE DOB selects visible:', await day.locator('option').count(), 'day options')
  await day.selectOption('15')
  await page.getByLabel('วันเกิด - เดือน').selectOption('8')
  await page.getByLabel('วันเกิด - ปี พ.ศ.').selectOption('2533')
  await page.getByLabel(/เลขประจำตัว 13 หลัก/).fill('1234567890123')
  await page.getByLabel(/ชื่อและนามสกุลตามเอกสาร/).fill('ทดสอบ ระบบ')
  await page.locator('input[type="checkbox"]').check()
  await page.screenshot({ path: path.join(OUT, '42a-dob-be-input-local.png'), fullPage: true })
  await page.getByRole('button', { name: /ถัดไป/ }).click()
  await page.getByText('อีเมลสำหรับรับรหัสยืนยัน').waitFor()
  console.log('step 2 reached after BE DOB selection → ISO accepted')

  await page.getByLabel('อีเมลสำหรับรับรหัสยืนยัน').fill('be-date-test@example.test')
  await page.getByRole('button', { name: /ขอรหัส OTP/ }).click()
  const code = (await page.locator('.cl-tip b').first().innerText()).trim()
  console.log('local mock OTP received:', /^\d{6}$/.test(code))
  await page.locator('input[autocomplete="one-time-code"]').fill(code)
  await page.getByRole('button', { name: /ถัดไป/ }).click()
  await page.getByText('15 สิงหาคม 2533').waitFor()
  const text = await page.locator('main').innerText()
  console.log('review contains BE date:', text.includes('15 สิงหาคม 2533'))
  if (!text.includes('15 สิงหาคม 2533')) throw new Error('BE DOB missing on review step')
  if (text.includes('1990-08-15') || text.includes('1990-08-15')) throw new Error('raw ISO date leaked')
  await page.screenshot({ path: path.join(OUT, '42b-dob-be-review-local.png'), fullPage: true })
  console.log('ERRORS', JSON.stringify(errors))
} catch (e) {
  console.error('FAILED', e)
  await page.screenshot({ path: path.join(OUT, 'be-dates-local-failure.png'), fullPage: true }).catch(() => {})
  console.log('ERRORS', JSON.stringify(errors))
  process.exitCode = 1
} finally {
  await browser.close()
}
