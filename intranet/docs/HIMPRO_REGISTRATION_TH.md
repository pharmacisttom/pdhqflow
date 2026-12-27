**สถานะล่าสุด (27 ธ.ค. 2569)** ใช้ flow v5.0 จองคิวตาม Slot → รับเข้าคิว HIMPRO ตาม workflow_plan.md · ขั้นตอน v4.0 ด้านล่างเป็นประวัติ (เลิกใช้แล้ว) · ดู [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md)

# การรับบัตรและการส่งข้อมูล PDH QFlow

ตรวจจาก DATADICT himpro.xlsx ในเครื่อง อ่านเฉพาะโครงสร้าง ไม่มีการอ่านผู้ป่วยจาก HIS และยังไม่ยืนยันว่า schema ตรงกับเครื่อง 251 หรือ 254

## การจองคิวและรับเข้าคิว (v5.0 — ตาม workflow_plan.md)

> รายละเอียดเชิงเทคนิค/ตารางคอลัมน์/ค่าตั้งค่า: [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md)

1. เข้า <http://localhost/pdhqflow/> ด้วยบัญชีเจ้าหน้าที่เดิม (`phartom`) — ไม่ใช้ OTP · โหมดจริงใช้ 240 qflow + อ่าน 251 (`Intranet · 240`)
2. เมนู **จองคิวล่วงหน้า** กรอก HN แล้วกด **ตรวจสอบผู้ป่วย** ระบบค้น `pt.pt` + `pt.ptclass` จาก HIMPRO 251 จริง (ก่อนออกคิวต้องมีจุดบริการ + รอบเวลาที่เปิดในหน้าจัดการจุดบริการ/จัดการช่วงเวลา) — โหมด lab ใช้ข้อมูลสมมติ `TEST-001`…`TEST-005`
   - ไม่พบ / ซ้ำ / ไม่มีสิทธิ์ / สิทธิ์ไม่ครอบคลุมวันนัด → หยุด ส่งเวชระเบียนตรวจสอบ (ยังไม่มีการจอง)
3. เลือก **สิทธิ์ (pt.ptclass)** ที่เจ้าหน้าที่ตรวจสอบแล้ว → **จุดบริการ** → **วันที่นัดล่วงหน้า** → **รอบเวลา (slot) ที่ว่าง** → ติ๊กยืนยัน → กด **ยืนยันการจองคิวและพิมพ์ใบนำทาง**
   - ระบบออกเลขคิวนัดรายวัน + QR (หมดอายุสิ้นวันถัดจากวันนัด) โดย **ยังไม่แตะ HIS** · QR = `{QFLOW_TRACK_URL|APP_URL}/track/{token}` → ผู้ป่วยสแกนดูสถานะคิวเองได้ (ไม่ล็อกอิน, ไม่มีชื่อ/HN) และเจ้าหน้าที่ใช้สแกนรับเข้าคิว
   - HN เดียวนัดได้หลายวัน แต่ห้ามซ้อนวันเดียวกัน (409)
4. **วันนัด** ผู้ป่วยมาตาม Slot โดยไม่ต้องยื่นบัตรก่อน — เจ้าหน้าที่เปิด **รับเข้าคิว · สแกน QR** สแกน QR / ค้นเลขคิว HN หรือชื่อ
5. ระบบ **ตรวจ 251 ซ้ำ** (ชื่อ วันเกิด เพศ สิทธิ์ และ cardid เมื่อจะเขียน) → ถ้าไม่ตรงหยุด · ถ้าตรงให้กด **รับเข้าคิว**
   - โหมดแมนนวล (ค่าเริ่มต้น): `state=WAITING`, `his_status=manual` — ไม่เขียน HIS
   - โหมด 254 (ตั้งค่า+gate ครบ): เขียน `opd.opd` + `opd.oqueue` ใน transaction เดียวผ่าน `HimproWriteGateway` → `WAITING`, `his_status=confirmed`, `his_frequency`, `his_queue` แล้วตรวจซ้ำ 251 (`his_verify`, `his_oqueue_status`)
   - ผลไม่ชัดเจน → `ambiguous` ใน `himpro_write_log` และบนตั๋ว · ห้ามส่งซ้ำ · เวชระเบียนกระทบยอดที่ **ศูนย์ซิงก์ข้อมูล** (confirmed ต้องกรอก frequency+queue / failed แล้วลองใหม่ได้)
6. จอทีวีและ QR แสดงเลขคิว HIS (`his_queue`) และสถานะ `oqueue.status` ล่าสุดที่อ่านซ้ำได้ (`his_oqueue_status`) — การ map `oqueue.status` เป็นสถานะ QFlow อัตโนมัติยังรอการยืนยันรหัส
7. **ยังไม่เปิดเขียน 254 จริง**: ต้องยืนยันคำถามข้อ 4 ของ workflow_plan.md ก่อน (allocator frequency/queue, รหัส status/period/oldnew/comein/typevisit, opd.opd2, mapping roomcode, สิทธิ์บัญชี 254, ตัวอย่าง pharmnote) ดู [HIMPRO_INTEGRATION_RELEASE_GATE.md](HIMPRO_INTEGRATION_RELEASE_GATE.md)

## เปิด HN ใหม่ใน HIMPRO 254 (v5.2) — `pt.pt`

เมื่อคำขอ HN ออนไลน์ไม่มีผู้สมัครใน 251 และเจ้าหน้าที่ตรวจสอบตัวตนแล้ว กด **เปิด HN ใหม่ใน HIMPRO + อนุมัติ** ในหน้าคำขอ HN ออนไลน์

1. `GET_LOCK('NEWHN', 5)` (ชื่อเดียวกับ `pt.NewHNV2`)
2. อ่าน `hosdata.docno` code `HN` year ปัจจุบัน → `no + 1` เติมศูนย์ด้วย `width` (ปัจจุบัน 7 → `0598726`) → `UPDATE hosdata.docno`
3. `INSERT pt.pt` (hn, regdate, cardid แบบมีขีด, pttitle/ptfname/ptlname, ptsex SX1/SX2, ptdob, ptdobtrust=AGETY1, married=MA1, ptnation=99, ptrace=99, religion=RL1, pcucode=10832, typeHn=HNTY1, timereg, user_update/carduser, updatedate/date_update, passport, encrypted/sendamp/sendpro=0)
4. commit แล้ว 기록 `himpro_write_log` operation `hn_register` (idempotency ต่อ review+version) → อนุมัติคำขอ → `HN_REGISTRATION_RESULT` → cloud

สวิตช์: `HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true` · ยังปิด `HIMPRO_VISIT_WRITE_ENABLED`/`HIMPRO_QUEUE_WRITE_ENABLED` (รับเข้าคิวยังแมนนวล) · ไม่เขียน `pcu.person`/`pt.ptclass` · credential 254 ของโปรไฟล์ `pdhtime` อ่านจาก `HIS_APPOINTMENT_DB_*` (fallback) · dry-run กับ 254 จริงแบบ rollback ผ่าน — ดู `VPS_DEPLOYMENT_TH.md` ข้อ 5.1 และ `evidence-v5/hn-254-dryrun.txt`

## ภาคผนวก: ขั้นตอน v4.0 (เลิกใช้แล้ว — เก็บไว้เป็นประวัติ)

1. เข้า http://localhost/pdhqflow/ ด้วยชื่อและรหัสผ่านบัญชีเจ้าหน้าที่ ไม่ใช้ OTP ผู้ดูแลเพิ่มเจ้าหน้าที่และระบุจุดบริการได้ที่ **บัญชีผู้ใช้** เมนูเดียวกันใช้เปลี่ยนรหัสผ่าน การระงับบัญชีหรือเปลี่ยนรหัสผ่านยกเลิกสิทธิ์เซสชันเดิม ระบบจำกัดการลองผิด 5 ครั้งใน 5 นาที หมดอายุเมื่อไม่มีการใช้งาน 30 นาทีหรือครบ 8 ชั่วโมง
2. เข้า **ลงทะเบียนเข้ารับบริการ** กรอก HN สมมติแล้วกด **ตรวจการยื่นบัตรวันนี้** ใช้ TEST-001 สำหรับครั้งเดียว TEST-002 สำหรับสองครั้งในวันเดียว และ TEST-003 สำหรับรายการลงทะเบียนที่ยังไม่มีคิว HIS ปุ่มนี้อ่านข้อมูลสาธิตใน VisitLookup เท่านั้น
3. เลือกครั้งที่ตรงกับเวลายื่นบัตร จุดลงทะเบียนและคลินิก ตรวจชื่อให้ตรง หากมีหลายครั้งห้ามเลือกครั้งล่าสุดอัตโนมัติ หากไม่พบให้ตรวจว่าข้อมูลยังไม่มาที่ replica หรือยังไม่ได้เปิด visit ก่อนประสานเวชระเบียน ห้ามสร้าง HN หรือ visit ซ้ำอัตโนมัติ
4. กรอกวันเกิด เพศ โทรศัพท์ และที่อยู่เฉพาะที่จำเป็น เลือกจุดบริการ ตรวจสอบตัวตนและคัดกรองตามกระบวนการของโรงพยาบาล หากมาถึงแล้วติ๊ก **เช็กอินทันทีหากถึงรอบบริการแล้ว** ระบบจัดช่องว่างและออกใบ A5 กรณีรอบอนาคตให้กลับมาเช็กอินเมื่อถึงเวลา
5. เปิด **ควบคุมคิว** เลือกคิวและ **ข้อมูลรับบริการ** เพื่อดูรายละเอียด จากนั้นเช็กอิน เรียก เริ่มบริการ เสร็จสิ้นหรือส่งต่อเมื่อได้รับอนุญาต การออกคิว QFlow ไม่ได้เปิด visit และไม่เปลี่ยนคิว HIMPRO
6. กด **ออกจากระบบ** และยืนยันก่อนเปลี่ยนผู้ใช้ ปิดจอข้อมูลเมื่อไม่มีผู้ดูแล หากลืมรหัสผ่าน ผู้ดูแลเครื่องใช้ php intranet/artisan staff:reset ชื่อผู้ใช้ จากโฟลเดอร์โครงการ ระบบถามรหัสใหม่แบบซ่อนข้อความ

## รายการที่ตรวจพบในสมุดงาน

| ชีตและแถว | ตาราง | ความหมายและข้อจำกัด |
|---|---|---|
|ptDatadict 119–175|pt.pt|hn เป็น varchar(11) เก็บเป็นข้อความ cardid 22 และ passport 50 แยกกัน pttitle 15, ptfname และ ptlname อย่างละ 30, ptsex 5, ptdob date, ptphone 15, ptaddress 50, ptvillage 3, pttambon/ptamphur/ptprovince อย่างละ 2 ห้ามตัดชื่อเพื่อให้พอดี ต้องยืนยันรหัสอ้างอิงก่อนแปลง|
|ptDatadict 133–135|pt.pt|คำอธิบาย ptnation, ptrace, religion ต้องตรวจสอบกับเจ้าของระบบก่อนจับคู่เชื้อชาติ ศาสนา สัญชาติ|
|ptDatadict 177–205|pt.pt2|ข้อมูลประกอบและประวัติ ไม่ใช้เป็นเงื่อนไขว่ามายื่นบัตร|
|ptDatadict 345–365|pt.ptclass|สิทธิ์ตามลำดับ listno มีวันเริ่มและหมดอายุ หน่วยบริการหลักและรอง ต้องยืนยันสิทธิ์ของครั้งนั้น ห้ามเลือกสิทธิ์แถวแรกเอง|
|opdDatadict 516–580|opd.opd|ใช้ pcucode + regdate + hn + frequency เป็นชุดค้นหาที่เสนอ timereg เวลาลงทะเบียนตรวจ regroom จุดยื่นบัตร reguser ผู้ลงทะเบียน clinic และ sendScrRoom ปลายทาง ptclass สิทธิ์ครั้งนี้ docno อธิบายว่า seq ไม่ยืนยันว่าเป็น VN|
|opdDatadict 582–609|opd.opd2|ข้อมูลเสริม hide, chkptclass, datechkclass, timechkclass และเวลาเริ่มสิ้นสุดบริการ ไม่อนุมานว่า hide หมายถึงยกเลิก|
|opdDatadict 661–689|opd.oqueue|queue, regroom, status, sendscrroom และ scrqueue ใช้ตรวจสถานะเสริม ไม่ใช้เลขคิวแทน HN หรือ VN|
|hos_datadict 3106–3117|hos.roomno|roomcode และ roomname ประกอบการแสดงจุดบริการ ต้องตรวจหน่วยและกลุ่มห้อง|
|hos_datadict 3208–3223|hos.status_opd|มี code, name, statustype แต่คำอธิบาย opdDatadict E670 อ้าง hos.opd_status ชื่อสลับกันและความยาวต่างกัน ห้ามเดาค่าสถานะ|

ชุดค้นหาข้างต้นยังไม่ใช่ primary key ที่รับรองแล้ว HN บางตารางยาว 15 แทน 11 ต้องรักษาเลขศูนย์นำหน้า ตรวจหน่วยบริการและวันตามเวลาไทย รวมทั้งตรวจสถานะยกเลิกและข้อมูลที่เข้ารหัสในระบบจริง ไม่ใช้ pt.lastvisitdate หรือการมี HN เพียงอย่างเดียวตัดสินการยื่นบัตร

## เส้นทาง VPS

มีสองทาง: (ก) **loopback ในเครื่อง** สำหรับ lab/testing และ (ข) **HTTPS ไป VPS จริง** — ตั้ง `CLOUD_API_URL=https://hn.pluakdaenghospital.cloud`, `SYNC_SHARED_KEY` (ค่าเดียวกับ VPS) และ `CLOUD_SYNC_ENABLED=true` แล้วสั่ง `php intranet/artisan flow:sync` หรือตั้ง scheduler รายนาที (`schedule:run` / `schedule:work`) · รายละเอียด [VPS_DEPLOYMENT_TH.md](VPS_DEPLOYMENT_TH.md)

|ทิศทาง|ข้อมูล|
|---|---|
|Cloud → Intranet ผ่านการดึงจากฝั่งโรงพยาบาล|คำขอ HN และข้อมูลผู้สมัครเพื่อจับคู่โดยเวชระเบียน ไม่มีการส่ง OTP หรือรหัสผ่านเจ้าหน้าที่|
|Intranet → Cloud สำหรับ HN|เลขอ้างอิงและสถานะ พร้อม HN เฉพาะเมื่ออนุมัติ กลไกนี้เป็นคนละรายการกับคิวสาธารณะ|
|Intranet → Cloud สำหรับคิว|UUID และรุ่นเหตุการณ์ hash ของ QR วันหมดอายุ เลขคิว ช่วงเวลา จุด ห้อง สถานะ จำนวนคนก่อนหน้า คิวที่เรียกและการเพิกถอน ต้องทบทวนการใช้รหัสจุดที่อาจเปิดเผยข้อมูลอ่อนไหวก่อนเปิดจริง|
|เฉพาะ Intranet|รายละเอียดการยื่นบัตรและข้อมูลพื้นฐานใน arrivals.details เข้ารหัสด้วย APP_KEY ไม่ขึ้น VPS ในเหตุการณ์คิว บัญชีและเหตุการณ์เข้าใช้งานอยู่ใน staff_accounts และ access_events|

**เตรียมแล้ว (v5.1):** `Bus::sync` ส่งออก HTTPS ไป POST `/api/v1/sync/exchange` ที่พอร์ต 443 ด้วย HMAC-SHA256 (`SYNC_SHARED_KEY` แยกจากคีย์จำลอง), ปฏิเสธ http remote, ตรวจใบรับรอง TLS (ค่าเริ่มต้นของ Laravel Http), ผูก response ด้วย nonce, ตรวจเวลา/nonce/เลขเหตุการณ์/รุ่น, outbox เขียนใน transaction เดียวกับคิว, ปลายทางรับซ้ำได้โดยไม่ย้อนสถานะ, ack แล้วจึงทำเครื่องหมายว่าส่งแล้ว · ไม่เปิด MySQL หรือ API ของ 240 ให้ VPS เข้ามาดึงโดยตรง

ยังต้อง deploy cloud บน VPS (DNS/SSH/SMTP) และทดสอบกับ VPS จริงก่อนเปิดใช้ — การตั้ง URL อย่างเดียวไม่ทำให้ VPS ออนไลน์ ดูขั้นตอนใน [VPS_DEPLOYMENT_TH.md](VPS_DEPLOYMENT_TH.md)
