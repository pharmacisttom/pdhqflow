import { chromium } from 'playwright'
const tokens = JSON.parse(process.env.QR_TOKENS_JSON || '{}')
const browser = await chromium.launch({ channel: 'chrome', headless: true })
try {
  const page = await browser.newPage({ viewport: { width: 420, height: 900 } })
  page.setDefaultTimeout(20000)
  for (const [id, token] of Object.entries(tokens)) {
    const errors = []
    const api = []
    let journeyBody = ''
    const onRespBody = async (r) => { if (r.url().includes('/api/v1/public/journey')) journeyBody = await r.text() }
    const onErr = (e) => errors.push(e.message)
    const onResp = (r) => { if (r.url().includes('/api/v1/public/journey')) api.push(r.status()) }
    page.on('pageerror', onErr)
    page.on('response', onResp)
    page.on('response', onRespBody)
    await page.goto('https://hn.pluakdaenghospital.cloud/#/journey/' + token)
    await page.waitForTimeout(2500)
    const txt = (await page.locator('body').innerText()).replace(/\n/g, ' | ')
    console.log(id, 'API=' + JSON.stringify(api), '| ' + txt.slice(0, 220))
    if (journeyBody) {
      try { const d = JSON.parse(journeyBody); console.log('  keys=' + Object.keys(d).join(',') + ' checked=' + d.checked + ' updated=' + d.updated) } catch {}
    }
    console.log('  errors=' + JSON.stringify(errors))
    page.off('pageerror', onErr)
    page.off('response', onResp)
    page.off('response', onRespBody)
  }
} finally { await browser.close() }
