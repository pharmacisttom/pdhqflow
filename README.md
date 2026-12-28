**สถานะล่าสุด (27 ธ.ค. 2569)** พัฒนาตาม `workflow_plan.md` แล้ว: จองคิวตาม Slot ล่วงหน้า → ตรวจผู้ป่วย HIMPRO 251 (pt.pt / pt.ptclass) → ใบนำทาง A5 พร้อม QR → รับเข้าคิว (ตรวจซ้ำ 251 → เขียน opd.opd + opd.oqueue 254 แบบมี gate/idempotent → WAITING) และใช้ตราโรงพยาบาลปลวกแดงทั้งระบบ (login, sidebar, จอทีวี, ใบนำทาง A5, favicon/PWA, cloud) — ดู [รายละเอียด workflow](docs/BOOKING_WORKFLOW.md) และ [สถานะ/ผลทดสอบ](PROJECT_STATUS.md)

# PDH QFlow

**LIVE (28 ธ.ค. 2569):** <https://hn.pluakdaenghospital.cloud/> · กระดานคิว <https://hn.pluakdaenghospital.cloud/#/board> · admin <https://hn.pluakdaenghospital.cloud/#/admin> (Google Authenticator) — ดู [DEPLOYMENT_2026-12-28_TH.md](docs/DEPLOYMENT_2026-12-28_TH.md)

[สถานะและผลทดสอบ](PROJECT_STATUS.md) · [วิธีเปิดระบบ](docs/ADMIN_MANUAL_TH.md) · [Workflow การจองคิว](docs/BOOKING_WORKFLOW.md) · [สถาปัตยกรรม](docs/ARCHITECTURE.md) · [ข้อจำกัด HIMPRO](docs/HIMPRO_INTEGRATION_RELEASE_GATE.md)
· [นำขึ้น VPS / เชื่อม cloud API](docs/VPS_DEPLOYMENT_TH.md) · [แผนขึ้น Hostinger VPS + กระดานคิวสาธารณะ](docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md)

ตอนนี้รัน **โหมดจริง**: 240 qflow + อ่าน HIMPRO 251 (pt.pt / pt.ptclass) ที่ <http://localhost/pdhqflow/> · เข้าสู่ระบบด้วยบัญชีเจ้าหน้าที่เดิม (`phartom`) · ผู้ป่วยสแกน QR บนใบนำทาง → หน้า `/track/{token}` เช็คคิวเองได้โดยไม่ต้องล็อกอิน
ตั้งค่าเริ่มต้นบน 240 แล้ว: จุดบริการ **REG “ลงทะเบียน”** (ห้องบัตร ตึก OPD1) + **315 รอบเวลา** จ–ศ 08:00–12:00/13:00–16:00 รอบละ 10 คิว (28 ธ.ค. 2569 – 26 ก.พ. 2570) · แก้/เพิ่มได้ที่หน้าจัดการจุดบริการ/จัดการช่วงเวลา · **เปิดเขียน 254 เฉพาะ HN → `pt.pt`** (v5.2: `HIMPRO_WRITE_ENABLED` + `HIMPRO_PATIENT_WRITE_ENABLED`; ปุ่ม “เปิด HN ใหม่ใน HIMPRO + อนุมัติ”) · **visit/queue 254 ยังไม่เปิด** (โหมดแมนนวล; ดู `docs/BOOKING_WORKFLOW.md` ข้อ 7) · โปรไฟล์ทดลอง lab สำรองที่ `intranet/.env.lab.backup`

**v5.2 — เปิด HN ใหม่ใน HIMPRO:** เมื่อคำขอ HN ออนไลน์ไม่มี HN เดิมใน 251 เจ้าหน้าที่กด “เปิด HN ใหม่ใน HIMPRO + อนุมัติ” → ระบบออกเลขจาก `hosdata.docno` (`GET_LOCK('NEWHN')`) แล้ว insert `pt.pt` (ไม่เขียน `pcu.person`/`pt.ptclass`) · dry-run กับ 254 จริงแบบ rollback ผ่าน (HN 0598726) — ดู [PROJECT_STATUS.md](PROJECT_STATUS.md) และ [VPS_DEPLOYMENT_TH.md](docs/VPS_DEPLOYMENT_TH.md) ข้อ 5.1

**v5.3 — กระดานคิวสาธารณะ:** `https://hn.pluakdaenghospital.cloud/#/board` แสดงสถานะคิวทุกจุดที่เลือก (`service_points.public_board=true`, เริ่มต้น REG) โดยไม่มีชื่อ/HN · sync ผ่าน `flow:sync` ทุกนาที · ปิดฉุกเฉิน `CLOUD_BOARD_ENABLED=false` · ยังไม่ deploy จริง ดู [แผน Hostinger VPS](docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md)

**เตรียมขึ้น internet (v5.1):** cloud พร้อมเปิดด้วย `CLOUD_PUBLIC_ENABLED=true` + OTP ทางอีเมลจริง + sync HTTPS/HMAC + หน้าคำขอ HN ออนไลน์ (live) — ยังไม่ได้ deploy จริง (ต้องมี SSH + DNS `hn.pluakdaenghospital.cloud`) ทำตาม [docs/VPS_DEPLOYMENT_TH.md](docs/VPS_DEPLOYMENT_TH.md)

**v5.4 — Google Authenticator (cloud admin) · HIMPRO login (intranet) · QR ใช้ได้วันเดียว · เส้นทางปัจจุบัน:** หน้า cloud `#/admin` ใช้รหัส 6 หลัก Google Authenticator (`CLOUD_ADMIN_TOTP_SECRET`); intranet login ใช้ `hosdata.user` (251) `userlogin`+`npass`; QR ผู้ป่วยใช้ได้เฉพาะวันนัดถึง 23:59 น. ไม่ต้องใส่รหัส · ดู [เส้นทางปัจจุบัน + ผลทวนทุกหน้า](docs/CURRENT_FLOW_AND_PAGE_AUDIT_TH.md) และ [แผน Hostinger](docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md)

**อัปเดต 28 ธ.ค. 10:30 — เปิดเขียนกลับ 254 visit+queue:** กด “รับเข้าคิว” เขียน `opd.opd` + `opd.oqueue` (frequency/queue/scrqueue) → `his_status=confirmed` · รายละเอียด [VISIT_WRITE_ENABLED_2026-12-28_TH.md](docs/VISIT_WRITE_ENABLED_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 10:48 — ปิดฟอร์ม HN online ชั่วคราว:** `CLOUD_HN_ONLINE_ENABLED=false` (SMTP ยังใช้ไม่ได้) · กระดานคิว/QR tracking ยังทำงาน · เปิดคืนได้เมื่อตั้ง SMTP จริง — [HN_ONLINE_PAUSED_2026-12-28_TH.md](docs/HN_ONLINE_PAUSED_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 10:59 — ชื่อสิทธิ์จาก 251 `hos.insclasses`:** จับ `pt.ptclass.ptclass` กับ `hos.insclasses.code` (pcucode 10832) → แสดง `insclass_name` ในหน้าจองคิว/รับเข้าคิว — [INSCLASSES_LOOKUP_2026-12-28_TH.md](docs/INSCLASSES_LOOKUP_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 11:10 — วันที่แบบ พ.ศ. ฝั่งผู้ป่วย:** ฟอร์มวันเกิดเลือก วัน/เดือน/ปี พ.ศ. · หน้า review/board/QR journey แสดง พ.ศ. · ต้อง Ctrl+F5 — [THAI_DATE_BE_2026-12-28_TH.md](docs/THAI_DATE_BE_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 11:20 — ผู้บันทึกต้องเป็น `hosdata.user.username`:** `Session actor` → ชื่อที่แสดงจาก hosdata.user (เช่น ภก.จัตุพล กันทะมูล) · `opd.opd.reguser` และ audit 240 ใช้ชื่อเดียวกัน · แก้คิวทดสอบเดิมแล้ว — [RECORDER_NAME_WRITEBACK_2026-12-28_TH.md](docs/RECORDER_NAME_WRITEBACK_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 14:05 — ปรับ CSS ใบนำทาง A5:** typography/margins/QR overflow · A5 1 หน้า พอดี · ช่อง “บันทึกเจ้าหน้าที่” ขยาย — [NAVIGATION_SHEET_LAYOUT_2026-12-28_TH.md](docs/NAVIGATION_SHEET_LAYOUT_2026-12-28_TH.md)

**อัปเดต 28 ธ.ค. 14:25 — เพิ่มเมนู “คู่มือการใช้งานระบบ” + ดาวน์โหลด PDF:** `#/manual` 10 หัวข้อ · [คู่มือ PDF](docs/PDHQFlow-User-Manual-TH.pdf) · [SYSTEM_USER_MANUAL_2026-12-28_TH.md](docs/SYSTEM_USER_MANUAL_2026-12-28_TH.md)
