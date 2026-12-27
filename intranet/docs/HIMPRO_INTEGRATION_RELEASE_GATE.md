# HIMPRO — BLOCKED (เขียน 254 ยังไม่เปิด)

ตรวจ DATADICT himpro.xlsx และ schema-251 snapshot แล้ว ดู [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md) และ HIMPRO_REGISTRATION_TH.md
รอบ v5.0 พัฒนา **writer + gate + idempotency + reconcile** สำหรับ `opd.opd` + `opd.oqueue` แล้ว แต่ **ยังไม่ยืนยันวิธีออกเลขและรหัสจริงกับ HIMPRO** จึงยังไม่เปิดเขียน 254 (ค่าเริ่มต้นทุก gate = false และ `HIMPRO_ALLOCATOR` ว่าง)

| เรื่อง | ต้องยืนยันก่อนเปิด |
|---|---|
|ค้นหาและข้อมูลอ้างอิง 251|อนุมัติ SELECT, ตรวจ schema/encoding (tis620), ชนิดคอลัมน์, replica lag, กรณีซ้ำ — โค้ด reader แก้ชื่อคอลัมน์ pt.ptclass เป็น `startdate/expire/mainhos/subhos/classNo` ตาม schema-251 snapshot แล้ว|
|วิธีออก `frequency` / `queue`|ต้องยืนยันว่ามี counter/procedure/trigger หรือ MAX+1 ภายใต้ lock เดียวกัน — ระหว่างนี้ `HIMPRO_ALLOCATOR` ว่าง = ไม่เขียน; `LockedMaxPlusOneAllocator` เปิดได้ด้วย `HIMPRO_ALLOCATOR=locked_max_plus_one` เมื่อยืนยันแล้วเท่านั้น|
|`queue` นับรวมทั้งวันหรือแยกห้อง|หลักฐาน PK `(regdate, queue)` → รวมทั้งวัน; allocator ใช้ `regdate`|
|รหัส `oqueue.status`, `regperiod`, `oldnew`, `comein`, `typevisit`|ตั้ง `HIMPRO_CODE_*`; ว่าง = โหมดแมนนวล|
|`opd.opd2`|ยังไม่เขียน (`himpro.write.opd2=false`) — รอคำตอบ|
|roomcode/clinic/sendScrRoom|กรอกผ่านหน้าจัดการจุดบริการ (`service_points.roomcode/clinic/send_scr_room`)|
|บัญชี MySQL 254|ต้องมีสิทธิ์ INSERT เฉพาะ `opd.opd` (+`opd2` ถ้าตกลง) และ `opd.oqueue`; `Hospital::mainPdo()` ใช้ `HIS_MAIN_*` · **v5.2** HN writer (`Hospital::patientWriterPdo()`) ใช้ `HIS_MAIN_*` หรือสำหรับโปรไฟล์ pdhtime ใช้ `HIS_APPOINTMENT_DB_*` (fallback)|
|คอลัมน์ NOT NULL อื่น|เช่น `encrypted, sendamp, sendpro, secret, scrqueue, lab, …` ตั้งใน `HIMPRO_WRITE_DEFAULTS` (JSON) — ไม่มี = ไม่เขียน|
|ตัวอย่างโค้ดเขียน 254 (pharmnote)|ยังไม่ตรวจ|

## หลักความปลอดภัยที่บังคับในโค้ด
- การรับเข้า visit/queue เขียนได้ต่อเมื่อ `flow.live` + `HIMPRO_WRITE_ENABLED` + `HIMPRO_VISIT_WRITE_ENABLED` + `HIMPRO_QUEUE_WRITE_ENABLED` ครบ · **HN ใหม่ (v5.2)** ใช้ `flow.live` + `HIMPRO_WRITE_ENABLED` + `HIMPRO_PATIENT_WRITE_ENABLED` และต้องมี staff ยืนยันจากหน้าคำขอ HN ออนไลน์เท่านั้น
- ขาดรหัส/allocator/default/ mapping จุดบริการ → 503 ก่อนเปิด transaction · ไม่สร้าง write log
- ถ้าเขียนล้มเหลว/ไม่ชัดเจน → `himpro_write_log.status = ambiguous`, ticket `his_status=ambiguous` → **ห้ามส่งซ้ำ** จนกว่าเวชระเบียนจะ reconcile (confirmed ต้องระบุ frequency/queue; failed จึงลองใหม่ได้)
- idempotency key ต่อ ticket/attempt + payload hash — replay confirmed ได้โดยไม่เขียนซ้ำ
- ไม่เก็บ `cardid` ใน 240 หรือใน event ที่ส่งออก; ใช้เฉพาะสร้างแถว `opd.opd` ตอนเขียน
- ไม่สร้าง HN/visit จากใบนำทาง · HN ใหม่สร้างจากหน้าคำขอ HN หลัง staff confirm โดยใช้ `hosdata.docno` + `GET_LOCK('NEWHN')` ตาม `pt.NewHNV2` (ไม่ใช่ MAX+1) · เขียนเฉพาะ `pt.pt` ยังไม่เขียน `pcu.person`/`pt.ptclass`

ดูตารางคอลัมน์→แหล่งค่า และค่าตั้งค่าทั้งหมดใน [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md)
