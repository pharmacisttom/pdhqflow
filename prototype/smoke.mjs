import {chromium} from 'playwright'
import {execFileSync} from 'node:child_process'
import {PDFDocument} from 'pdf-lib'
import fs from 'node:fs'
import assert from 'node:assert/strict'
const base='http://localhost/pdhqflow/'
const browser=await chromium.launch({channel:'chrome',headless:true})
const page=await browser.newPage({viewport:{width:1366,height:768}})
const c=await browser.newPage({viewport:{width:390,height:844}})
for(const p of [page,c]){
 p.setDefaultTimeout(7000)
 p.on('pageerror',e=>console.log(e.message))
 p.on('response',r=>{if(r.status()>=400)console.log(r.status(),new URL(r.url()).pathname)})
}
async function shot(p,name){
 await p.waitForTimeout(500)
 await p.evaluate(()=>document.fonts.ready)
 await p.screenshot({path:'evidence/'+name+'.png',fullPage:true})
 console.log(name,await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth))
}
const cli=(command)=>execFileSync('php',['intranet/artisan',command],{encoding:'utf8'}).trim()
const input=(p,n)=>p.locator('[name='+n+']')
const url=base+'intranet/public/',portal=base+'cloud/public/'
let token
try{
 await c.goto(portal)
 await c.getByText('ลงทะเบียนผู้ป่วยใหม่',{exact:true}).first().waitFor()
 await shot(c,'landing')
 await page.goto(url)
 await input(page,'username').waitFor()
 await shot(page,'login')
 const username=process.env.QFLOW_TEST_USER
 const password=process.env.QFLOW_TEST_PASSWORD
 assert(username && password,'Set synthetic test credentials')
 assert.equal(await input(page,'otp').count(),0)
 for(const [k,v] of Object.entries({username,password}))await input(page,k).fill(v)
 await input(page,'password').press('Enter')
 await page.locator('aside').waitFor()
 await shot(page,'dashboard')
 await c.getByText('ลงทะเบียนผู้ป่วยใหม่',{exact:true}).first().click()
 await shot(c,'registration')
 await input(c,'kind').selectOption('passport')
 const suffix=Date.now()
 for(const [k,v] of Object.entries({document:'TEST-'+suffix,country:'ZZ',name:'ผู้ทดสอบ สมมติ',dob:'1990-01-01'}))await input(c,k).fill(v)
 await input(c,'notice').check()
 await shot(c,'passport')
 const next=()=>c.locator('form .cl-cta').last().click()
 await next()
 await input(c,'email').fill('demo'+suffix+'@example.test')
 await next()
 await input(c,'code').waitFor()
 await shot(c,'otp')
 await input(c,'code').fill(await c.locator('.cl-tip b').innerText())
 await next()
 await c.getByText('ส่งคำขอ',{exact:true}).last().click()
 await c.locator('.cl-ref').waitFor()
 await shot(c,'status')
 const ref=(await c.locator('.cl-ref').innerText()).match(/[a-f0-9-]{36}/i)[0]
 console.log(cli('flow:sync'))
 await page.goto(url+'#/records')
 await page.getByLabel('ค้นหาคำขอ').fill(ref)
 await input(page,'status').waitFor()
 await shot(page,'matching')
 async function api(path,body){
 return page.evaluate(async({path,body})=>{
 const res=await fetch('./api/v1/'+path,{method:body?'POST':'GET',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:JSON.stringify(body)})
 if(!res.ok)throw Error(path+' '+res.status)
 return res.json()
 },{path,body})}
 const record=(await api('records')).find(x=>x.id===ref)
 assert(record)
 await input(page,'status').selectOption('approved')
 await input(page,'verified').check()
 await input(page,'reason').fill('Synthetic UAT')
 await page.getByText('บันทึกผลตรวจสอบ',{exact:true}).click()
 const approval=page.waitForResponse(r=>r.url().endsWith('/records/'+ref))
 await page.locator('.swal2-confirm').click()
 assert.equal((await approval).status(),200)
 console.log(cli('flow:sync'))
 await c.getByText('ตรวจสอบอีกครั้ง',{exact:true}).click()
 await c.getByText(/บัตร/).first().waitFor()
 await shot(c,'approved')
 for(const route of ['points','slots','sync','reports','audit','issue','queue','tv']){
 await page.setViewportSize(route==='tv'?{width:1920,height:1080}:route==='slots'?{width:768,height:1024}:{width:1366,height:768})
 await page.goto(url+'#/'+route)
 await page.waitForTimeout(600)
 await shot(page,route)
 }
 await page.goto(url+'#/queue')
 const printed=page.waitForResponse(r=>r.url().endsWith('/print'))
 await page.getByText('ใบนำทาง A5',{exact:true}).first().click()
 token=(await (await printed).json()).token
 await page.locator('.sf-paper').waitFor()
 await shot(page,'sheet')
 const bytes=await page.pdf({preferCSSPageSize:true,printBackground:false})
 const pdf=await PDFDocument.load(bytes)
 console.log('pages',pdf.getPageCount(),pdf.getPage(0).getSize())
 assert.equal(pdf.getPageCount(),1)
 const sheet=pdf.getPage(0)
 assert(Math.abs(sheet.getWidth()*25.4/72-148)<1&&Math.abs(sheet.getHeight()*25.4/72-210)<1)
 sheet.setSize(148*72/25.4,210*72/25.4)
 fs.writeFileSync('evidence/sample-A5.pdf',await pdf.save())
 await c.goto(portal+'#/journey/'+token)
 await c.getByText('REG-002',{exact:true}).waitFor();await shot(c,'journey')
 assert(!/DEMO-|ผู้ทดสอบ/.test(await c.locator('body').innerText()))
 console.log('completed')
} catch(e){console.log(e.message);await shot(page,'staff-debug');await shot(c,'cloud-debug');process.exitCode=1}
finally{await browser.close()}


