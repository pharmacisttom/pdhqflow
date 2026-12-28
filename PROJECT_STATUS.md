# PDH QFlow v5.5 • **LIVE บน Hostinger VPS — 28 ธ.ค. 2569 09:50 น.**

> **อัปเดต 10:30 น. — เปิดเขียนกลับ “ลงทะเบียนตรวจ” 254 แล้ว:** `HIMPRO_VISIT_WRITE_ENABLED=true` + `HIMPRO_QUEUE_WRITE_ENABLED=true` + allocator/codes/mapping ครบ · `writeEnabled=true`, `missing=[]` · dry-run 254 (rollback) สำเร็จ (frequency 1, queue 268, scrqueue 95) · ดู [VISIT_WRITE_ENABLED_2026-12-28_TH.md](docs/VISIT_WRITE_ENABLED_2026-12-28_TH.md)
>
> **อัปเดต 10:48 น. — ปิดฟอร์ม HN online ชั่วคราว (SMTP ยังใช้ไม่ได้):** `CLOUD_HN_ONLINE_ENABLED=false` · หน้าเว็บซ่อนปุ่ม/ฟอร์มขอ HN+ติดตามคำขอ, API ฟอร์มตอบ 503, กระดานคิว/QR tracking ยังทำงาน · ดู [HN_ONLINE_PAUSED_2026-12-28_TH.md](docs/HN_ONLINE_PAUSED_2026-12-28_TH.md)
>
> **อัปเดต 10:59 น. — เชื่อมชื่อสิทธิ์จาก 251 `hos.insclasses`:** `pt.ptclass.ptclass` → `hos.insclasses.code` (pcucode=10832) → `insclass_name` แสดงในหน้าจองคิว/รับเข้าคิว · ตรวจ HN จริงได้ `71 = เด็กอายุ 0-12 ปี : ในเขต`, `A6 = วัคซีนตามเกณฑ์`, `88 = E-Claim` (103 ไม่มีในตาราง) · intranet tests 56/867 · ดู [INSCLASSES_LOOKUP_2026-12-28_TH.md](docs/INSCLASSES_LOOKUP_2026-12-28_TH.md)
>
> **อัปเดต 11:10 น. — วันที่แบบ พ.ศ. ฝั่งผู้ป่วย:** ฟอร์มวันเกิดเป็นตัวเลือก วัน/เดือน/ปี พ.ศ. → ส่ง ISO เดิม · หน้า review แสดง `15 สิงหาคม 2533` · public board `28 ธันวาคม 2569` · QR journey แสดงวันนัด พ.ศ. · cloud build ใหม่ upload แล้ว · ดู [THAI_DATE_BE_2026-12-28_TH.md](docs/THAI_DATE_BE_2026-12-28_TH.md)
>
> **อัปเดต 11:20 น. — แก้ “ผู้บันทึก” ตาม hosdata.user.username:** ตรวจ HIMPRO เองใช้ `opd.opd.reguser` = `hosdata.user.username` (ชื่อที่แสดง) ไม่ใช่ userlogin → ตั้ง session actor เป็น `hosdata.user.username` · แก้แถวคิวทดสอบเดิม `phartom` → `ภก.จัตุพล กันทะมูล` (240 17 audit rows + 254 reguser 1 row) · tests 56/869 · ดู [RECORDER_NAME_WRITEBACK_2026-12-28_TH.md](docs/RECORDER_NAME_WRITEBACK_2026-12-28_TH.md)
>
> **อัปเดต 14:05 น. — ปรับ CSS ใบนำทาง A5:** แก้ padding print/class collision/QR overflow · ใบนำทาง 148×210mm พอดี 1 หน้า, ขอบ 8mm, ช่อง “บันทึกเจ้าหน้าที่” ขยายเป็นพื้นที่เขียน, ตรวจ worst-case 8 steps · Playwright PDF A5 = 1 page 58,057 bytes · ดู [NAVIGATION_SHEET_LAYOUT_2026-12-28_TH.md](docs/NAVIGATION_SHEET_LAYOUT_2026-12-28_TH.md)
>
> **อัปเดต 14:25 น. — เพิ่มเมนู “คู่มือการใช้งานระบบ” + PDF:** sidebar → `#/manual` (10 หัวข้อ) · ปุ่มดาวน์โหลด `./manual/PDHQFlow-User-Manual-TH.pdf` · PDF A4 3 หน้า 226,980 bytes · Playwright: sidebar 1 link, 10 cards, URL 200 `application/pdf` · ดู [SYSTEM_USER_MANUAL_2026-12-28_TH.md](docs/SYSTEM_USER_MANUAL_2026-12-28_TH.md)

- URL: **https://hn.pluakdaenghospital.cloud/** · กระดานคิว **https://hn.pluakdaenghospital.cloud/#/board** · admin **/#/admin** (Google Authenticator)
- deploy `cloud` ที่ `/var/www/pdhqflow/cloud` (Hostinger VPS 187.52.117.39, Ubuntu 24.04, PHP 8.4.26, Nginx 1.24, MySQL 8.0.46) · DNS A record + Let's Encrypt สำเร็จ
- 240 ตั้ง `CLOUD_API_URL` / `SYNC_SHARED_KEY` / `CLOUD_SYNC_ENABLED=true` + Windows Task Scheduler `PDHQFlowFlowSync` ทุกนาที (Last Result 0) · board live `stale=false`
- live tests: `/api/v1/health` 200 · `/` 200 · `/api/v1/public/board` 200 (REG counts 0) · Google Authenticator admin login 200 · Playwright live ผ่าน (ภาพ `evidence-v5/37…39`)
- ยังค้าง: SMTP (HN online OTP), visit/queue 254 manual, UAT คิวจริง, backup รายวัน, ลบ sudo ชั่วคราว — ดู [DEPLOYMENT_2026-12-28_TH.md](docs/DEPLOYMENT_2026-12-28_TH.md)

---

# PDH QFlow v5.4 • สถานะ (28 ธ.ค. 2569) — **Google Authenticator (VPS admin) + HIMPRO login (intranet) + QR ใช้ได้วันเดียว**

## สิ่งที่ทำรอบ v5.4
- **Cloud admin (`/#/admin`) เปลี่ยนจาก admin key → Google Authenticator (TOTP)**: `Totp` service, `POST /api/v1/admin/login` (ตรวจรหัส 6 หลัก + กันรหัสซ้ำ + session 8 ชม.), `admin/logout`, `CloudAdminController` รับ session หรือ legacy header · ตั้ง `CLOUD_ADMIN_TOTP_SECRET` (สร้างด้วย `php artisan cloud:admin-totp`) · หน้าจอ admin กรอกรหัส 6 หลัก
- **Intranet login = บัญชี HIMPRO (`hosdata.user` 251)**: `HimproUserAuth` ตรวจ `userlogin` + `npass` (SHA-224) + legacy password fields + `status PASS1/PASS2` + `expire` · ครั้งแรกสร้าง `staff_accounts` (master=1 → admin, อื่น ๆ → operator) · บัญชี QFlow local เดิม (phartom) ยังใช้ได้ · หน้า login แจ้ง “ชื่อผู้ใช้และรหัสผ่าน HIMPRO”
- **QR ผู้ป่วยใช้ได้ 1 วัน (เฉพาะวันนัด)**: `expiresFor(date)` = 23:59:59 ของวันนัด (ไม่บวกวัน), `/api/v1/track/{token}` + cloud `/api/v1/public/journey` บังคับ `date == วันนี้` · ไม่มีช่องกรอกรหัส/HN · ข้อความใบนำทาง/หน้า track ระบุชัด · publish payload มี `date`
- **เส้นทางปัจจุบัน + ผลทวนทุกหน้า**: [docs/CURRENT_FLOW_AND_PAGE_AUDIT_TH.md](docs/CURRENT_FLOW_AND_PAGE_AUDIT_TH.md) — flow diagram, page inventory intranet/cloud, checklist, gaps
- **อัปเดตแผน Hostinger**: `docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md` (Google Auth, HIMPRO login, SMTP เฉพาะ HN online, QR 1 วัน)
- **tests**: intranet **56 / 865** · cloud **19 / 127** (เพิ่ม HimproUserAuthTest, AdminTotpTest, 1-day token tests)
- **ยังขึ้นวันนี้ไม่ได้**: ไม่มี SSH credential ของ Hostinger VPS และ DNS `hn.pluakdaenghospital.cloud` ยัง NXDOMAIN (A record ยังไม่สร้าง) · ต้องได้ access จากผู้ดูแลก่อน

---

# PDH QFlow v5.3 • สถานะ (27 ธ.ค. 2569) — **กระดานคิวสาธารณะพร้อมขึ้น Hostinger VPS**

## สิ่งที่ทำรอบ v5.3
- **หน้า `#/board`** บน cloud (responsive, ไทย/อังกฤษ, refresh 15 วินาที) — ต่อจุดบริการแสดง กำลังเรียก / กำลังให้บริการ / คิวรอ / จำนวนคิว / เสร็จสิ้นวันนี้ (+ คิว HIS)
- **API สาธารณะ** `GET /api/v1/public/board` → snapshot `queue_boards` (อ่านอย่างเดียว, `throttle:120,1`, `stale` เกิน 180 วิ) · ยังไม่มี snapshot = 404 “ยังไม่มีข้อมูลคิวที่เผยแพร่”
- **opt-in รายจุด**: migration `service_points.public_board` default **false** + checkbox ในหน้าจัดการจุดบริการ · เปิดแล้วเฉพาะ **REG** (จุดเดียวที่มี)
- **ไม่แสดงชื่อ/HN/token** — `PublicQueueBoard` ส่งเฉพาะ number/state/his_queue/counts; cloud `Bus::applyBoard()` validate และสร้าง snapshot ใหม่จาก whitelist (ตัด field แปลกปลอมทิ้ง)
- **ส่งผ่าน flow:sync เดิม**: `PublicQueueBoard::publishIfChanged()` สร้าง event `PUBLIC_QUEUE_BOARD_UPDATED` (aggregate UUID คงที่ต่อ facility, version เพิ่ม, hash กัน emit ซ้ำ) ก่อน `Bus::sync()` ในรอบเดียวกัน · มี `php artisan flow:board` แมนนวล
- **สวิตช์ฉุกเฉิน** `CLOUD_BOARD_ENABLED=false` → board 503 แต่พอร์ทัล HN ยังทำงาน · `CLOUD_PUBLIC_ENABLED=false` = ปิด cloud ทั้งหมด · `/board` redirect ไป `/#/board` · landing มีปุ่มไปกระดานคิว
- **แผนนำขึ้น Hostinger VPS**: [docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md](docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md) — phases, prerequisites, env, checklist, PDPA, rollback, communications, timeline
- **tests**: intranet **52 / 838** · cloud **16 / 116** · E2E local: flow:sync ส่ง board จริงจาก 240 → cloud สำเร็จ + ภาพ `evidence-v5/35…36-public-queue-board-*.png` (snapshot ตัวเลขสมมติ, ล้างแล้ว) · ล้าง `public_board.hash/version` cache และคืน `.env` แล้ว
- **ยังไม่ deploy Hostinger จริง** — ต้องมี SSH/access + DNS `hn.pluakdaenghospital.cloud` (NXDOMAIN) + ยืนยันว่า `pluakdaenghospital.cloud → 187.52.117.39` เป็น Hostinger VPS เครื่องที่จะใช้

---

# PDH QFlow v5.2 • สถานะ (27 ธ.ค. 2569) — **เปิด HN ใหม่ใน HIMPRO 254 ได้จริง (เขียน `pt.pt`)**

## สิ่งที่ทำรอบ v5.2 (ตามภาพหน้าจอ HIMPRO “จุดจัดการผู้ป่วย”)
- **`HimHnRegistrar`**: เปิด HN ใหม่ด้วยกลไกเดียวกับ `pt.NewHNV2` — `GET_LOCK('NEWHN',5)` → `hosdata.docno` (code HN, year 2026, `no=598725`, width 7) → `no+1` = **HN 0598726** → UPDATE docno → `INSERT pt.pt` → commit transaction
- คอลัมน์ `pt.pt`: `cardid` แบบมีขีด (`1-1002-00300-40-1`), `pttitle/ptfname/ptlname` แยกคำนำหน้าจากชื่อ, `ptsex` SX1/SX2 ตามคำนำหน้า, `ptdob`, `ptdobtrust=AGETY1`, `married=MA1`, `ptnation=99`, `ptrace=99`, `religion=RL1`, `pcucode=10832`, `typeHn=HNTY1`, `timereg`, `user_update/carduser`, `updatedate/date_update`, `passport`, `encrypted=0/sendamp=0/sendpro=0`
- **สวิตช์เปิดแล้ว**: `HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true` (254 credential จาก `HIS_APPOINTMENT_DB_*` ของ pdhtime) · **`HIMPRO_VISIT_WRITE_ENABLED`/`HIMPRO_QUEUE_WRITE_ENABLED` ยัง false** → รับเข้าคิวยัง manual
- **หน้าคำขอ HN ออนไลน์**: เมื่อ 251 ไม่พบ candidate → กรอกเหตุผล ติ๊กยืนยัน → ปุ่ม **“เปิด HN ใหม่ใน HIMPRO + อนุมัติ”** → `HimproWriteGateway('hn_register')` idempotent ต่อ review+version (write log อยู่นอก transaction ของ review) → `reviews` approved + `HN_REGISTRATION_RESULT` เข้า outbox → cloud
- **แก้ candidate matching**: 251 เก็บ `cardid` เป็น `1-1002-00300-40-1` แต่ฟอร์มส่ง 13 หลัก → ใช้ `REPLACE(cardid,'-','') = ?` (เดิมจะหาไม่เจอ)
- **แก้ภาษาไทย**: 254 บังคับ `@@character_set_client=tis620` แม้ DSN ระบุ utf8mb4 → เรียก `SET NAMES utf8mb4` หลัง connect (เดิมชื่อไทยถูกตัดท้าย/เพี้ยน)
- `himpro_write_log` operation `hn_register` (confirmed) · readiness `hn_write_enabled` แสดงในหน้าศูนย์ซิงก์
- **ทดสอบ dry-run กับ 254 จริงแบบ transaction + rollback**: ได้ `0598726`, `pttitle=นาย`, ชื่อไทยอ่านกลับถูกต้อง, `docno.no=598725` และจำนวน `pt.pt`=591372 ไม่เปลี่ยน — `evidence-v5/hn-254-dryrun.txt` (ยังไม่ได้ commit HN ทดสอบลงฐานจริง)
- **เทสต์**: intranet **49 tests / 813 assertions** · cloud **13 / 95** (เพิ่ม `HnRegistrarTest` 4 tests + open-HN approve in gateway)
- ยังไม่เขียน `pcu.person`/`pt.ptclass` และยังไม่เปิด visit/queue — HN ใหม่จะได้ HN แต่ยังไม่มีสิทธิ์คิว (`ptclass`) จนเวชระเบียน registering visit ตามปกติ

---

# PDH QFlow v5.1 • สถานะ (27 ธ.ค. 2569) — เตรียมขึ้น internet (VPS) + ลงทะเบียนขอ HN ออนไลน์

โค้ด/ค่าตั้งค่า/เอกสารสำหรับ VPS พร้อมแล้ว — **ยังไม่ได้ deploy จริง** (ไม่มี SSH credential; DNS `hn.pluakdaenghospital.cloud` ยัง NXDOMAIN) ดู [docs/VPS_DEPLOYMENT_TH.md](docs/VPS_DEPLOYMENT_TH.md)

## สิ่งที่ทำรอบ v5.1
- **Cloud พร้อมขึ้น internet**: เปิด route ด้วย `CLOUD_PUBLIC_ENABLED=true` (เดิม 503 ทุก path), AppServiceProvider ตรวจ production (https, debug off, MySQL, key ≥32), `GET /api/v1/health`, sync exchange HMAC ใช้ได้จริง
- **OTP ทางอีเมลจริง**: `CLOUD_OTP_MOCK=false` → ส่งรหัส 6 หลักผ่าน SMTP (`EMAIL_LIVE_SEND_ENABLED=true`) และไม่คืนรหัสใน API · frontend รองรับข้อความ “ส่งรหัสไปอีเมลแล้ว” · local/testing ยังใช้ mockCode ได้
- **API sync ไป VPS**: intranet `Bus::sync` ใช้ HTTPS + HMAC (`SYNC_SHARED_KEY`), `CLOUD_API_URL`; `flow:sync` ทำงานนอก testing; scheduler รายนาทีเมื่อ `CLOUD_SYNC_ENABLED=true`; ปฏิเสธ http remote
- **QR ผู้ป่วยบน internet**: ตั้ง `CLOUD_API_URL` → QR = `https://hn…/#/journey/{token}` (cloud UI แสดงคิว HIS ที่ส่งมา) · ไม่ตั้ง → ใช้ `/track/{token}` ในเครื่องเหมือนเดิม
- **คำขอ HN ออนไลน์ (live)**: หน้า “คำขอ HN ออนไลน์” + `GET/POST api/v1/records` สำหรับ admin · ค้น `pt.pt` 251 ด้วยเลขเอกสาร+วันเกิด (candidates) · เริ่มตรวจสอบ / ขอข้อมูลเพิ่มเติม / อนุมัติด้วย HN / ปฏิเสธ · กันเอกสารเดิมอนุมัติซ้ำ · ผลเข้ารอบ `flow:sync` ถัดไป
- **E2E local bridge ผ่าน**: cloud request (mock OTP) → `flow:sync` → reviews pending → อนุมัติด้วย `E2E-HN-0001` → `flow:sync` → cloud status `approved` · journey page แสดงคิว HIS 7·SC · ล้างข้อมูลทดสอบออกจากฐานแล้ว
- **ไฟล์ deploy**: `cloud/deploy/target.env.example`, `intranet/deploy/target.env.example`, `cloud/deploy/nginx-pdhqflow.conf`, [docs/VPS_DEPLOYMENT_TH.md](docs/VPS_DEPLOYMENT_TH.md)
- **เทสต์**: intranet **44 tests / 773 assertions** · cloud **13 tests / 95 assertions** (เพิ่ม HN review live, sync HTTPS, OTP mail, production OTP)

## ยังค้างก่อนเปิดจริง
- Deploy cloud บน VPS ตามคู่มือ (ต้องมี SSH credential + สร้าง DNS A record) · ตั้ง SMTP จริง · ตั้ง `SYNC_SHARED_KEY`/`CLOUD_ADMIN_KEY` ให้ตรงกันสองฝั่ง · เปิด `CLOUD_SYNC_ENABLED=true` บน 240
- ยังไม่เปิดเขียน HIMPRO 254 (โหมดแมนนวล) · **HN ใหม่ไม่มีการ generate อัตโนมัติ** — เวชระเบียนออก HN ใน HIMPRO ก่อน แล้วนำ HN มากรอกในหน้าอนุมัติ
- cloud local ยังปิด public (`CLOUD_PUBLIC_ENABLED` ไม่ได้ตั้ง) จนกว่าจะ deploy

---

# PDH QFlow v5.0 • สถานะ (27 ธ.ค. 2569)

พัฒนาต่อตาม `workflow_plan.md` — **จองคิวตาม Slot → รับเข้าคิว HIMPRO** และใช้ตราโรงพยาบาลปลวกแดงทั้งระบบ · **เชื่อมต่อจริงแล้ว: 240 qflow + อ่าน HIMPRO 251 (pt.pt/pt.ptclass)**
รายละเอียด کامل: [docs/BOOKING_WORKFLOW.md](docs/BOOKING_WORKFLOW.md)

## สิ่งที่ส่งมอบรอบนี้
- จองคิวนัดล่วงหน้าได้ถึง 90 วัน เลือกจุด/วันที่/รอบเวลา (slot) ที่ว่าง; HN เดียวนัดหลายวันได้ แต่ห้ามซ้อนวันเดียวกัน (`active_key = HMAC(hn|date)`)
- ตรวจก่อนจองกับ 251 `pt.pt` + `pt.ptclass` (เลิกใช้ `VisitLookup` ที่ต้องมี visit วันนี้); เจ้าหน้าที่เลือกสิทธิ์ (listno) และระบบเก็บ snapshot เข้ารหัสใน `arrivals.details` (ไม่เก็บ cardid)
- หน้า **รับเข้าคิว · สแกน QR**: ค้นด้วย QR token / เลขคิว / HN / ชื่อ · ตรวจ 251 ซ้ำ (ชื่อ วันเกิด เพศ สิทธิ์) · ถ้าไม่ตรงหยุดให้เวชระเบียนตรวจสอบ · ปุ่ม “รับเข้าคิว” → `WAITING`
- `OpdVisitWriter` เขียน `opd.opd` + `opd.oqueue` ใน transaction เดียวผ่าน `HimproWriteGateway` (idempotency key ต่อ ticket/attempt; replay ได้) · เพดาน gate `HIMPRO_WRITE/VISIT_WRITE/QUEUE_WRITE` · ambiguous → `markAmbiguous` ห้ามส่งซ้ำ + reconcile โดย admin (confirmed ต้องระบุ frequency/queue; failed ลองใหม่ได้)
- mapping จุดบริการ → `service_points.roomcode/clinic/send_scr_room` + ฟอร์มหน้าจัดการจุดบริการ; หน้าศูนย์ซิงก์แสดง readiness (missing keys / mapping ต่อจุด) และกระทบยอด
- สถานะ `BOOKED` · คอลัมน์ HIS ต่อตั๋ว (`his_status`, `his_frequency`, `his_queue`, `his_verify`, `his_oqueue_status`, `class_code`, `class_listno`, …) · QR มีอายุถึงสิ้นวันถัดจากวันนัด
- **โลโก้โรงพยาบาล** (`assets/brand/pdh-logo.jpg`, sha256 `9be97759…b810`): login cover, sidebar/header, จอทีวี, ใบนำทาง A5, favicon/apple-touch/PWA manifest ทั้ง intranet + cloud (ไฟล์ที่สร้างใน `assets/brand/generated/` และ `*/frontend/public/brand/`)
- **โหมดจริง (ค่าเริ่มต้น)**: `intranet/.env` = 240 (`DB_CONNECTION=mysql`, `QFLOW_PROFILE=pdhtime`, `QFLOW_INTRANET_ENABLED=true`, `HIMPRO_READ_ENABLED=true`) · รัน 2 migrations บน 240 qflow แล้ว (ทั้งหมด 10) · `PatientDirectory` อ่าน 251 จริงผ่าน PDO READ ONLY
  - แปลง Thai TIS-620 → UTF-8, `SX1/SX2` → `1/2`, และ `0000-00-00` เป็น “ไม่ระบุวัน” · พิสูจน์กับ HN จริงจาก 251: ชื่อจริง + 4 สิทธิ์ (`prototype/verify_real_read.mjs`)
  - **ตั้งค่าจุดบริการ/รอบเวลาเริ่มต้นบน 240 แล้ว**: `REG` “ลงทะเบียน” (ห้องบัตร ตึก OPD1, `roomcode=CARD1`) + รอบ จ–ศ 08:00–12:00/13:00–16:00 รอบละ 10 คิว วันที่ 28 ธ.ค. 2569 – 26 ก.พ. 2570 = 45 วัน 315 รอบ (ใช้ `POST api/v1/slots/bulk`; ภาพ `evidence-v5/24…25`)
- **ผู้ป่วยเช็คคิวจริงด้วย QR**: `GET /track/{token}` + `GET api/v1/track/{token}` (ไม่ต้องล็อกอิน ไม่มีชื่อ/HN) · QR ในใบนำทางชี้ `{QFLOW_TRACK_URL|APP_URL}/track/{token}` · revoke/หมดอายุ → 404 · อัปเดตเองทุก 10 วินาที
- โหมดทดลอง lab เก็บไว้ที่ `intranet/.env.lab.backup` (SQLite + `QFLOW_LAB_MODE=true` + `SyntheticPatients` + บัญชี `lab` / `QFlow-Lab-2026`) — ใช้สำหรับทดสอบเท่านั้น
- **ยังไม่เปิดเขียน 254**: gates = false และ `HIMPRO_ALLOCATOR` ว่าง → “รับเข้าคิว” เป็นโหมดแมนนวล · ต้องยืนยันคำถาม 7 ข้อใน `docs/BOOKING_WORKFLOW.md` ข้อ 7 ก่อน (allocator, รหัส, default คอลัมน์ NOT NULL, opd2, mapping, สิทธิ์บัญชี 254)

## ผลทดสอบรอบนี้
|คำสั่ง|ผล|
|---|---|
|`php intranet/vendor/bin/phpunit`|**40 tests, 741 assertions** — รวม `BookingWorkflowTest` 13 tests (จองล่วงหน้า, ซ้ำวัน, สิทธิ์, QR lookup, ตรวจซ้ำไม่ตรง, เขียน 254 สำเร็จทุกคอลัมน์, readiness, ambiguous→reconcile, failed→retry, gateway replay, ติดตามคิวสาธารณะ, สร้างรอบเวลาหลายวัน) + TIS-620/zero-date/sex test|
|`php cloud/vendor/bin/phpunit`|12 tests, 89 assertions|
|`npm run build` intranet + cloud|ผ่านทั้งคู่ (tsc + vite)|
|`node prototype/verify_lab_workflow.mjs`|ผ่านครบ login → จอง TEST-002 → ใบนำทาง A5 (มี QR) → รับเข้าคิว → queue → sync; console error 0 · ภาพ `evidence-v5/`|
|`node prototype/verify_lab_ui2.mjs`|ตรวจใบนำทางซ้ำที่มี QR, เลย์เอาต์คลาสสิทธิ์, หน้าศูนย์ซิงก์แบบย่อ|
|`node prototype/verify_real_read.mjs`|โหมดจริง: HN จริง → ข้อมูลจริงจาก 251 (ไม่ใช่ `ผู้ทดสอบ`), `Intranet · 240`, หน้า track 200, console error 0|

> อ่าน 251 จริงทดสอบแล้ว · **การเขียน 254 ยังไม่ทดสอบกับ HIS จริง** (โหมดปิด, ทดสอบด้วย PDO SQLite จำลอง schema 254 เท่านั้น) · cloud/VPS ยังไม่เปิด

---

# PDH QFlow v4.0 • สถานะการพัฒนาในเครื่อง (ประวัติ)

**สถานะล่าสุด** ยกเลิกข้อมูลจำลองในหน้าบริการแล้ว ดู REAL_DATA.md ในโฟลเดอร์ docs คำแนะนำการสาธิตเดิมด้านล่างใช้สำหรับประวัติการพัฒนาเท่านั้น

เปิด [เจ้าหน้าที่](http://localhost/pdhqflow/) และ [ผู้ป่วย](http://localhost/pdhqflow/cloud/public/) หลังเปิด XAMPP Apache ใช้บัญชีเจ้าหน้าที่ถาวร ไม่ต้องใช้ OTP ใน Intranet อ่าน HIMPRO_REGISTRATION_TH.md ใน docs [คู่มือ](docs/ADMIN_MANUAL_TH.md)

## สิ่งที่ส่งมอบ
- แอปแยกสองชุดใน cloud และ intranet แต่ละชุดมี Laravel 12, frontend React 18 TypeScript, public/ui, database/migrations, app/Services, routes, tests และ deploy แยกกัน เริ่ม Git main ทั้งคู่ ยังไม่ commit และไม่มีการ push
- โฟลเดอร์เดิมว่าง ไม่มีการแก้ pdhtime หรือ pharnote ประยุกต์แนวทางแยกฐานและเก็บไฟล์ frontend ในเครื่อง สร้างต้นแบบแยกใน prototype ใช้ integrate.ps1 รวมหน้าจอ
- contracts เป็นสัญญาร่าง 4.0 ตรวจสอบรายการ API ที่ evidence/cloud-api.txt และ evidence/intranet-api.txt
- เป้าหมาย Intranet กำหนด DB_DATABASE=qflow ใน intranet/deploy/target.env.example สำหรับ 192.168.111.240 สภาพแวดล้อมที่กำลังรันใช้ SQLite สองไฟล์ ไม่มีการสร้างตารางหรือทดสอบการเชื่อมต่อบน 240
- ไม่มีข้อมูลจริง การส่งอีเมล การเชื่อม HIS หรือ VPS โปรดใช้ข้อมูลสมมติเท่านั้น

## ผลทดสอบ
|คำสั่ง|ผลและหลักฐาน|
|---|---|
|php vendor/bin/phpunit ใน intranet|17 tests, 330 assertions รวมแย่งคิวสุดท้ายสอง process บน SQLite ดู evidence/intranet-auth-tests.txt|
|php vendor/bin/phpunit ใน cloud|11 tests, 79 assertions รวม OTP, การจำกัดผู้เข้าถึง, replay และ snapshot ผิดลำดับ ดู evidence/cloud-tests.txt|
|npm run build สอง frontend และ npm test ใน prototype|TypeScript และ Vite ผ่าน มีคำเตือนขนาด ECharts และ comment ใน dependency, Vitest 1 test|
|node prototype/smoke.mjs|Chrome ผ่าน XAMPP รับคำขอ ส่งผลอนุมัติ แสดงคิวและใบนำทาง ตรวจภาพหลายขนาดและตัวอย่าง QR ดู evidence/playwright.txt และ PNG|
|php deploy/recovery.php ในสองแอป|สร้างสำเนา SQLite ตรวจ SHA-256, integrity, foreign keys และจำนวนแถวสำคัญในสำเนาแยก|
|mysql-check.ps1|Laravel migration ใน MariaDB 10.4.32 แยกพอร์ต 43841 ทั้งหมด InnoDB 23 และ 17 ตาราง ไม่ได้ทดสอบบน 240|

PDF ทดสอบออกจาก Chromium 420 × 594.95996 pt หนึ่งหน้า ปรับ MediaBox ตัวอย่างเป็น 148 × 210 มม. ด้วย pdf-lib ยังไม่ทดสอบเครื่องพิมพ์จริง การอ่าน QR บนกระดาษ หรือทุกกรณีชื่อยาว ภาพตัวอย่างใช้ข้อมูลสังเคราะห์เท่านั้น

## งานที่เหลือ
- RC01–03 ตรวจเวอร์ชัน VPS และ 240 เมื่อได้รับอนุมัติ ทบทวนสัญญาและเพิ่ม schema เฉพาะ event, ทดสอบข้ามรุ่น ยืนยันแพ็กเกจและ accessibility
- RC04–05 เพิ่มการพิสูจน์ตัวจริง การเปลี่ยนเอกสารหลายฉบับ ภาษาที่เหลือ และการตรวจคำแปลโดยบุคลากร
- RC06–10 ทดสอบโหลดบน MariaDB, ทบทวน triage, รองรับขั้นตอนขนาน, แยกบัญชีอุปกรณ์ทีวี, ทดสอบพิมพ์ สแกน และสถานะ QR เมื่อออฟไลน์
- RC11–14 เพิ่มระบบส่งเมลและ worker จริงหลังอนุมัติ, mTLS, reconciliation, heartbeat, dashboard ผู้ดูแล Cloud และรายงานรวม ทดสอบกู้คืนครบระบบ
- RC15 ทดสอบเพิ่มให้ครบ 68 สถานการณ์ รวม MFA, PDPA, สิทธิ์, backup, offline, การเข้าถึง และทบทวนความปลอดภัยอิสระ
- RC16–19 ตรวจพจนานุกรมแล้ว รอคำอนุมัติแยกสำหรับ 251 จากนั้นตรวจ workflow 254 โดยอิสระ เตรียม pilot และขออนุมัติ production ห้ามปลดล็อกด้วยการแก้ flag อย่างเดียว

## Release gates
- CLOUD_APPLICATION_READINESS = IN_PROGRESS
- INTRANET_APPLICATION_READINESS = IN_PROGRESS
- SHARED_CONTRACT_READINESS = IN_PROGRESS
- HN_REGISTRATION_READINESS = IN_PROGRESS
- PATIENT_MATCHING_READINESS = IN_PROGRESS
- SLOT_ENGINE_READINESS = IN_PROGRESS
- QUEUE_ENGINE_READINESS = IN_PROGRESS
- A5_PRINT_READINESS = IN_PROGRESS
- QR_TRACKING_READINESS = IN_PROGRESS
- SYNC_ENGINE_READINESS = IN_PROGRESS
- SECURITY_READINESS = IN_PROGRESS
- HIMPRO_READ_READINESS = BLOCKED
- HIMPRO_HN_WRITE_READINESS = BLOCKED
- HIMPRO_VISIT_WRITE_READINESS = BLOCKED
- HIMPRO_QUEUE_WRITE_READINESS = BLOCKED
- VPS_DEPLOYMENT_READINESS = BLOCKED
- XAMPP_DEPLOYMENT_READINESS = IN_PROGRESS
- PRODUCTION_RELEASE_READINESS = NO_GO

## SQL สำหรับตรวจสอบ
ไฟล์ใน deploy ของแต่ละแอปมาจากฐานทดลองว่างหลัง migration ประกอบด้วยโครงสร้างและข้อมูลตั้งต้นของ migration และแถวคุมลำดับการเขียนกรณี Intranet เท่านั้น ไม่มี DROP TABLE ทดสอบนำกลับด้วย mysql --batch ในฐานทดลองแยกครบ 7 migration ฝั่ง Intranet และ 5 migration ฝั่ง Cloud ดู evidence/mariadb-auth.txt ห้ามนำทั้งสองไฟล์ไปรวมกัน หรือ import บน 240 ก่อนการอนุมัติและตรวจฐานเป้าหมาย
