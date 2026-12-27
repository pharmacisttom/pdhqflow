const fs=require('fs')
let s=fs.readFileSync('staff.tsx','utf8').replaceAll('\r','')
function replace(x,y){if(!s.includes(x))throw Error(x);s=s.replace(x,y)}
s='import {Account,useStaffSession} from "./account"\n'+s
replace('ใช้บัญชีเจ้าหน้าที่และรหัสยืนยันขั้นที่สอง','เข้าใช้งานด้วยบัญชีเจ้าหน้าที่ของโรงพยาบาล')
let a=s.indexOf('            <label>\n              รหัสยืนยัน OTP'),b=s.indexOf('            <button disabled={busy}',a)
if(a<0||b<0)throw Error('otp')
s=s.slice(0,a)+s.slice(b)
replace('run(() => api("login", data));','run(async()=>{const auth=await api("login", data);localStorage.setItem("staff-lock",String(Date.now()));return auth});')
replace('["/audit", "ประวัติการจัดการคิว", History, true],','["/audit", "ประวัติการจัดการคิว", History, true],\n ["/account","บัญชีผู้ใช้",ShieldCheck],')
replace('const [date, setDate] = useState("");','useStaffSession(user?.actor);\n const [date, setDate] = useState("");')
replace('else if (path === "/issue")','else if(path==="/account") content=<Account run={run} admin={admin} actor={user.actor} points={data.points}/>;\n else if (path === "/issue")')
replace('await api("logout", {});','await api("logout", {}); localStorage.setItem("staff-lock",String(Date.now()));')
replace('const { hn, name, reason } = fields(e);','const { hn, name, reason,phone,address,dob,sex,checkin } = fields(e);')
replace('function submit(e: FormEvent<HTMLFormElement>) {','const [hnValue,changeHn]=useState(""), [fullName,rename]=useState(""), [found,show]=useState<any[]>(), [visit,selectVisit]=useState("");\n function submit(e: FormEvent<HTMLFormElement>) {')
replace('hn: hn.trim(),','hn: hn.trim(), visit_key:visit||null,phone,address,dob,sex,checkin:!!checkin,')
replace('placeholder="เช่น TEST-001"','placeholder="เช่น TEST-001" value={hnValue} onChange={e=>{changeHn(e.target.value.toUpperCase());show(undefined);selectVisit("");rename("")}}')
replace('          <label>\n            ชื่อและนามสกุล',`          <button type="button" disabled={!hnValue.trim()} onClick={()=>run(async()=>{
 const result=await api("visits/lookup",{hn:hnValue.trim()});show(result.visits);selectVisit("");rename("")
 })}><Search/>ตรวจการยื่นบัตรวันนี้ · จำลอง</button>
 {found&&<div className="sf-list">{found.length===0?<p>ไม่พบรายการจำลอง ตรวจสอบกับเวชระเบียนก่อนลงคิวด้วยตนเอง</p>:found.map(({visit:v,key,used})=><button key={key} type="button" disabled={used} className={key===visit?'sf-main':''} onClick={()=>{selectVisit(key);rename(v.fullname)}}>
 ครั้งที่ {v.frequency} · {v.timereg} · {v.regroom} → {v.clinic} · {v.queue?'คิว HIS '+v.queue:'ไม่พบคิว HIS'} {used?'· ออกคิวแล้ว':key===visit?'✓':''}</button>)}</div>}
          <label>
            ชื่อและนามสกุล`)
replace('placeholder="ชื่อผู้ป่วยสมมติ"','placeholder="ชื่อผู้ป่วยสมมติ" value={fullName} readOnly={!!visit} onChange={e=>rename(e.target.value)}')
replace('          <label>\n            จุดบริการ\n            <SelectPoint',`          <details><summary>ข้อมูลพื้นฐานเพิ่มเติม · เก็บเฉพาะภายใน</summary>
 <label>วันเกิด<input type="date" name="dob" max={today()}/></label>
 <label>เพศ<select name="sex"><option value="">ไม่ระบุ</option><option>ชาย</option><option>หญิง</option><option>อื่นๆ</option></select></label>
 <label>โทรศัพท์<input type="tel" name="phone" maxLength={15}/></label>
 <label>ที่อยู่<input name="address" maxLength={50}/></label>
 </details>
          <label>
            จุดบริการ
            <SelectPoint`)
replace('          <button className="sf-main">\n            <Ticket /> ออกคิว','          <label className="sf-check"><input type="checkbox" name="checkin"/>เช็กอินทันทีหากถึงรอบบริการแล้ว</label>\n          <button className="sf-main" disabled={!!found?.length&&!visit}>\n            <Ticket /> ออกคิว')
replace('เชื่อมเฉพาะ Cloud จำลอง · ปิดการอ่านและเขียน HIMPRO</p>','เชื่อมเฉพาะ Cloud จำลอง · ปิดการอ่านและเขียน HIMPRO</p><details><summary>ดูข้อมูลที่รับส่ง</summary><p>รับคำขอ HN จาก Cloud เข้าสู่เวชระเบียน ส่งผลตรวจสอบและ HN ที่อนุมัติกลับตามเลขอ้างอิง</p><p>ส่งสถานะคิว หมายเลข จุดบริการ ห้อง เวลา จำนวนคิวก่อนหน้า และรหัสแฮชสำหรับติดตาม ไม่ส่งชื่อ เลขบัตร ที่อยู่ เบอร์โทร หรือข้อมูลตรวจรักษาในรายการคิว</p></details>')
fs.writeFileSync('staff.tsx',s)
