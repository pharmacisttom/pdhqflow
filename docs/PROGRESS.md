# PDH QFlow v5.5 • LIVE — ขึ้น Hostinger VPS สำเร็จ (28 ธ.ค. 2569 ~09:50)

- https://hn.pluakdaenghospital.cloud/ · `#/board` · `#/admin` · `/api/v1/health` 200 · `/api/v1/public/board` 200 (REG, counts 0)
- `/var/www/pdhqflow` → `cloud` (git main), composer, .env production, migrations ครบ, Nginx + certbot, public/ui upload
- 240: CLOUD_API_URL/SYNC key/CLOUD_SYNC_ENABLED=true, task `PDHQFlowFlowSync` ทุกนาที Last Result 0; board heartbeat → stale=false
- live checks: Playwright landing/board/admin TOTP ผ่าน (ภาพ 37–39), admin TOTP login 200, health 200; รายละเอียด [DEPLOYMENT_2026-12-28_TH.md](DEPLOYMENT_2026-12-28_TH.md)
- ยังค้าง: SMTP (HN online), visit/queue 254 ปิด (manual), UAT คิวจริง, backup, ลบ sudoers ชั่วคราว

---

# PDH QFlow v5.4 • ความคืบหน้า (28 ธ.ค. 2569) — Google Authenticator (cloud admin) + HIMPRO login (intranet) + QR 1 วัน

- **cloud admin**: `#/admin` กรอกรหัส 6 หลัก Google Authenticator แทน admin key · `CLOUD_ADMIN_TOTP_SECRET` (`php artisan cloud:admin-totp`) · session 8 ชม. + กัน replay · `admin/login` `/admin/logout` · `CLOUD_ADMIN_KEY` optional legacy header
- **intranet login**: `HimproUserAuth` อ่าน 251 `hosdata.user` (`userlogin` + `npass`=SHA-224 + legacy fields + status/expire) · first login สร้าง staff_accounts (master→admin, else operator) · local account เดิมยังใช้ได้ · หน้า login ข้อความ HIMPRO
- **QR 1 วัน**: `expiresFor(date)`=สิ้นวันของวันนัด; `/api/v1/track` + cloud `/api/v1/public/journey` ตรวจ `date == วันนี้` → ก่อน/หลังวันนัด 404 · ไม่มีรหัส/HN search สำหรับประชาชน · ข้อความใบนำทาง “ใช้ได้เฉพาะวันนัดถึง 23:59”
- **เอกสาร**: `CURRENT_FLOW_AND_PAGE_AUDIT_TH.md` (เส้นทางปัจจุบัน + ทวนทุกหน้า), อัปเดต `HOSTINGER_VPS_GO_LIVE_PLAN_TH.md` / `VPS_DEPLOYMENT_TH.md`
- Tests: intranet **56 / 865** · cloud **19 / 127**
- **ยังไม่ deploy วันนี้เพราะไม่มี SSH Hostinger + DNS NXDOMAIN** — ต้องได้ access/record ก่อน; SMTP ยังต้องใช้เฉพาะ HN online

---

# PDH QFlow v5.3 • ความคืบหน้า (27 ธ.ค. 2569) — กระดานคิวสาธารณะสำหรับ Hostinger VPS

- **หน้า `#/board` (cloud)** + `GET /api/v1/public/board` + `/board` redirect · landing มีลิงก์ · responsive, refresh 15 วินาที, ไทย/อังกฤษ
- **ข้อมูลที่แสดง**: กำลังเรียก / กำลังให้บริการ / คิวรอ / จำนวนคิว / เสร็จสิ้นวันนี้ (+ HIS) · ไม่มีชื่อ/HN/token — cloud sanitize ซ้ำใน `Bus::applyBoard`
- **opt-in จุด**: `service_points.public_board` default false + checkbox หน้าจัดการจุดบริการ · เปิดเฉพาะ REG
- **ส่ง**: `PublicQueueBoard::build/publishIfChanged` → event `PUBLIC_QUEUE_BOARD_UPDATED` (`aggregate` UUID ต่อ facility, version, hash กันซ้ำ) → `flow:sync` ส่งในรอบเดียวกัน · `php artisan flow:board`
- **สวิตช์**: `CLOUD_BOARD_ENABLED=false` ปิดเฉพาะ board (503) · `/api/v1/public/board` 404 ก่อนมี snapshot · `stale` > 180 วิ
- **แผนขึ้น Hostinger VPS**: `docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md` (phase 0–6, env, checklist, PDPA, rollback, communications, timeline)
- Tests: intranet **52 / 838** · cloud **16 / 116** · E2E local `flow:sync` ส่ง board 240→cloud สำเร็จ · ภาพ `evidence-v5/35…36` (ตัวเลขสมมติ, ล้างแล้ว) · คืน `.env`/cache แล้ว
- ยังไม่ deploy จริง/ไม่มี SSH credential · DNS `hn.pluakdaenghospital.cloud` ยังไม่มี · ต้องยืนยันว่า 187.52.117.39 เป็น Hostinger VPS

---

# PDH QFlow v5.2 • ความคืบหน้า (27 ธ.ค. 2569) — เปิด HN ใหม่ใน HIMPRO 254 (`pt.pt`)

- **HimHnRegistrar**: `GET_LOCK('NEWHN',5)` → `hosdata.docno` code HN/year 2026 no=598725 width 7 → no+1 = 0598726 → UPDATE → `INSERT pt.pt` → commit (ตามแบบ `pt.NewHNV2`) · cardid มีขีด · pttitle/fname/lname แยกจากชื่อ · ptsex SX1/SX2 · ptdobtrust AGETY1 · married MA1 · ptnation/ptrace 99 · religion RL1 · pcucode 10832 · typeHn HNTY1 · encrypted/sendamp/sendpro 0 · passport
- **สวิตช์**: เปิด `HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true` · visit/queue ยัง false · 254 cred ใช้ `HIS_APPOINTMENT_DB_*` (fallback) · ต้อง `SET NAMES utf8mb4` (254 เป็น tis620 → ชื่อไทยโดนตัด)
- **UI/flow**: ปุ่ม “เปิด HN ใหม่ใน HIMPRO + อนุมัติ” ในหน้าคำขอ HN ออนไลน์ (เฉพาะเมื่อไม่มี candidate) → gateway `hn_register` idempotent (write log นอก transaction review) → review approved → `HN_REGISTRATION_RESULT` → cloud · readiness hn_write_enabled ในหน้าซิงก์
- **fix matching**: 251 cardid มีขีด → ใช้ `REPLACE(cardid,'-','') = ?` ให้ฟอร์ม 13 หลักหาเจอ
- **dry-run 254 จริง (rollback)**: ได้ 0598726, ไทยอ่านกลับถูก, docno/จำนวน pt.pt ไม่เปลี่ยน — `evidence-v5/hn-254-dryrun.txt`
- Tests: intranet **49 / 813** · cloud **13 / 95** · ยังไม่ commit HN ทดสอบจริงลง 254 · ยังไม่เขียน pcu.person/pt.ptclass · visit/queue ยัง manual

---

# PDH QFlow v5.1 • ความคืบหน้า (27 ธ.ค. 2569) — เตรียมขึ้น VPS + HN ออนไลน์

- **cloud พร้อมขึ้น internet**: `CLOUD_PUBLIC_ENABLED=true` ปลดล็อก route (เดิม 503), production guard (https/debug off/MySQL/key≥32), `/api/v1/health`, sync exchange ใช้ HMAC ได้จริง
- **OTP ทางอีเมลจริง**: `CLOUD_OTP_MOCK=false` → ส่งรหัสผ่าน SMTP (`EMAIL_LIVE_SEND_ENABLED=true`) ไม่คืนรหัสใน API · frontend มีสถานะ “ส่งรหัสไปอีเมลแล้ว”
- **intranet → VPS API**: `Bus::sync` ใช้ HTTPS+HMAC (`SYNC_SHARED_KEY`), `CLOUD_API_URL`, `flow:sync` นอก testing, scheduler ทุกนาทีเมื่อ `CLOUD_SYNC_ENABLED=true`; QR ชี้ cloud `#/journey/{token}` เมื่อตั้ง `CLOUD_API_URL`
- **คำขอ HN ออนไลน์ (live)**: หน้า “คำขอ HN ออนไลน์” + `GET/POST api/v1/records` (admin) · ค้น 251 candidates · review / more / approve(HN) / reject · กันเอกสารซ้ำ · ผลกลับ cloud รอบถัดไป
- **E2E local bridge ผ่าน**: cloud submit (mock OTP) → flow:sync → reviews pending → อนุมัติ E2E-HN-0001 → flow:sync → cloud approved · journey page แสดงคิว HIS 7·SC · ล้างข้อมูลทดสอบแล้ว
- **ไฟล์ขึ้น VPS**: `cloud/deploy/target.env.example`, `intranet/deploy/target.env.example`, `cloud/deploy/nginx-pdhqflow.conf`, [VPS_DEPLOYMENT_TH.md](VPS_DEPLOYMENT_TH.md)
- Tests: intranet **44 / 773** · cloud **13 / 95** · ยังไม่ deploy จริง (ไม่มี SSH credential / DNS ยังไม่มี) · ยังไม่เปิด 254 · HN ใหม่ออกที่ HIMPRO ก่อนแล้วนำ HN มากรอกอนุมัติ

---

# PDH QFlow v5.0 • ความคืบหน้า (27 ธ.ค. 2569)

- ทำตาม `workflow_plan.md`: จองคิวตาม Slot ล่วงหน้า → ตรวจ `pt.pt`/`pt.ptclass` → QR ใบนำทาง → รับเข้าคิว (ตรวจ 251 ซ้ำ → เขียน `opd.opd` + `opd.oqueue` 254 ผ่าน `OpdVisitWriter`/`HimproWriteGateway` แบบ idempotent เมื่อ gate/ค่าตั้งค่าครบ; ไม่งั้นโหมดแมนนวล) → `WAITING`
- เพิ่มหน้า “จองคิวล่วงหน้า” แบบเลือกวัน/รอบเวลา/สิทธิ์, หน้า “รับเข้าคิว · สแกน QR”, หน้าศูนย์ซิงก์แสดง readiness/ambiguous reconcile, mapping HIS ในจุดบริการ
- ใช้ตราโรงพยาบาลปลวกแดงทั้งระบบ (login, sidebar, TV, ใบนำทาง A5, favicon/PWA, cloud)
- **ต่อระบบจริง**: สลับ `intranet/.env` กลับเป็น 240 (`mysql qflow`, `QFLOW_INTRANET_ENABLED=true`, `HIMPRO_READ_ENABLED=true`) + รัน 2 migrations บน 240 · อ่าน 251 `pt.pt`/`pt.ptclass` จริง (แปลง TIS-620→UTF-8, SX1/SX2→1/2, zero date→null) · พิสูจน์ HN จริงได้ข้อมูลจริง
- **ผู้ป่วยเช็คคิวจริงด้วย QR**: หน้า public `GET /track/{token}` (ไม่ต้องล็อกอิน ไม่มีชื่อ/HN, อัปเดตทุก 10 วิ) + `GET api/v1/track/{token}` · QR ในใบนำทางชี้ `{QFLOW_TRACK_URL|APP_URL}/track/{token}` · revoke/หมดอายุ 404
- **เปิดรอบเวลาหลายวันล่วงหน้า**: `POST api/v1/slots/bulk` + ฟอร์มในหน้าจัดการช่วงเวลา (เลือกวันในสัปดาห์/ช่วงวัน/เวลา/ความจุ, ข้ามรอบซ้อน) · **ตั้งค่าเริ่มต้นบน 240 แล้ว**: จุดบริการ `REG` “ลงทะเบียน” (ห้องบัตร ตึก OPD1, roomcode CARD1) + 315 รอบเวลา (จ–ศ 08:00–12:00/13:00–16:00 รอบละ 10 คิว, 28 ธ.ค. 2569 – 26 ก.พ. 2570, 45 วัน)
- ทดสอบ: intranet **40 tests / 741 assertions** · cloud 12 tests / 89 assertions · Playwright lab workflow + `verify_real_read.mjs` (โหมดจริง) ผ่าน · ภาพ `evidence-v5/`
- รายละเอียด/ค่าตั้งค่า/รายการที่ยังต้องยืนยันก่อนเปิด 254 จริง: [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md)
- ข้อจำกัด: อ่าน 251 จริงทดสอบแล้ว แต่ **ยังไม่ทดสอบเขียน 254 จริง** (gate ปิด/โหมดแมนนวล) · `opd.opd2` ยังไม่เขียน · ต้องยืนยัน allocator frequency/queue และรหัส HIMPRO ก่อน · cloud/VPS ยังไม่เปิด
- โปรไฟล์ lab (SQLite) สำรองไว้ที่ `intranet/.env.lab.backup`

---

# PDH QFlow v4.0 • สถานะการพัฒนาในเครื่อง (ประวัติ)

**สถานะล่าสุด** ยกเลิกข้อมูลจำลองในหน้าบริการแล้ว ดู REAL_DATA.md ในโฟลเดอร์ docs คำแนะนำการสาธิตเดิมด้านล่างใช้สำหรับประวัติการพัฒนาเท่านั้น

เปิด [เจ้าหน้าที่](http://localhost/pdhqflow/) และ [ผู้ป่วย](http://localhost/pdhqflow/cloud/public/) หลังเปิด XAMPP Apache ใช้บัญชีเจ้าหน้าที่ถาวร ไม่ต้องใช้ OTP ใน Intranet อ่าน HIMPRO_REGISTRATION_TH.md ใน docs [คู่มือ](ADMIN_MANUAL_TH.md)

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
