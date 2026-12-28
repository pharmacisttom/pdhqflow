# v5.0 evidence — lab (synthetic) + real HIMPRO 251 read

**ส่วนที่ 2 — โหมดจริง (240 qflow + อ่าน HIMPRO 251):** ภาพ `21…23` มาจาก
`node prototype/verify_real_read.mjs` บนโปรไฟล์ 240 (`Intranet · 240`) พร้อม session
ชั่วคราวที่สร้างและลบหลังทดสอบ — HN จริงจาก 251 แสดงชื่อ/สิทธิ์จริง (ไม่เก็บภาพข้อมูลจริงใน repo)
ข้อมูลส่วนบุคคลแล้ว), หน้า `/track/<token>` สาธารณะเปิดได้ 200 และแสดงข้อความ “ไม่พบคิว”
สำหรับ token ที่ไม่รู้จัก · อ่าน 251 อย่างเดียว ไม่มีการเขียน 254

**ส่วนที่ 3 — ตั้งค่าจุดบริการ/รอบเวลาบน 240:** ภาพ `24…25` หลังสร้างจุดบริการ `REG`
“ลงทะเบียน” (ห้องบัตร ตึก OPD1, roomcode CARD1) และ 315 รอบเวลา (จ–ศ 08:00–12:00 /
13:00–16:00 รอบละ 10 คิว, 28 ธ.ค. 2569 – 26 ก.พ. 2570) ผ่าน API ด้วย session ชั่วคราว
(`prototype/setup_240_defaults.mjs`, `verify_240_setup.mjs`) · tickets ในฐาน 240 = 0

Captured 27 Dec 2026 from <http://localhost/pdhqflow/intranet/public/> with
`node prototype/verify_lab_workflow.mjs` (Playwright / Chrome, viewport 1440×960)
and `node prototype/verify_lab_ui2.mjs`. No HIMPRO host was contacted: lab
`.env` has `QFLOW_LAB_MODE=true`, HIMPRO flags are false and `PatientDirectory`
serves `SyntheticPatients` (HN `TEST-001` … `TEST-005`). The lab account is `lab`.

| ภาพ | สิ่งที่เห็น |
|---|---|
| 01-login.png | หน้าเข้าสู่ระบบพร้อมตราโรงพยาบาล (cover + brand) |
| 02-dashboard.png | ภาพรวมหลังเข้าสู่ระบบ (โหมดทดลอง chip + แถบข้อมูลสมมติ) |
| 03-booking-empty.png | หน้าจองคิวล่วงหน้า ยังไม่ตรวจผู้ป่วย |
| 04-booking-filled.png | ตรวจ `TEST-002` จาก (synthetic) 251 → การ์ดผู้ป่วย + 2 สิทธิ์ → เลือก DEMO / REG / วันนี้ / รอบ 00:00–24:00 |
| 05-booking-confirm.png | กล่องยืนยันการจอง |
| 06-navigation-sheet.png | ใบนำทาง A5 หลังจอง (logo/QR — ดูเพิ่มที่ 15) |
| 07-arrival-empty.png | หน้า “รับเข้าคิว · สแกน QR” |
| 08-arrival-verified.png | ตรวจ 251 ซ้ำผ่าน: ผู้ป่วย สิทธิ์ UCS/DEMO, โหมดแมนนวล |
| 09-arrival-received.png | หลังกดรับเข้าคิว → toast สำเร็จ (manual) |
| 10-queue.png | ควบคุมคิว: `REG-001` รอเรียก + “รับเข้าคิวแบบแมนนวล (ยังไม่เขียน HIS 254)” |
| 11-sync-readiness.png | ศูนย์ซิงก์: gates + readiness (รายการที่ยังขาด) |
| 12-points.png | จัดการจุดบริการ (มีช่อง regroom / clinic / sendScrRoom) |
| 13-tv.png | จอแสดงคิว (มี Brand โลโก้) |
| 14-booking-mobile.png | หน้าจองคิวที่ 390px |
| 15-sheet-with-qr.png | ใบนำทาง A5 ที่มี QR (โหมด lab: QR บรรจุ token สำหรับสแกนรับเข้าคิว) |
| 16-booking-patient-card.png | การ์ดผู้ป่วย/สิทธิ์หลังแก้เลย์เอาต์ radio |
| 17-sync-compact.png | ศูนย์ซิงก์แบบย่อ (missing list ถูกพับใน details) |
| 21-real-points-empty.png | โหมดจริง: ฐาน 240 ยังไม่มีจุดบริการ (ต้องตั้งก่อนออกคิว) |
| 22-real-sync.png | โหมดจริง: gates อ่าน 251 = เปิด, เขียน 254 = ปิด |
| 23-track-page.png | หน้าติดตามคิวสาธารณะ `/track/{token}` (ไม่ต้องล็อกอิน) กับ token ที่ไม่รู้จัก |
| 24-real-slots-configured.png | โหมดจริง: จัดการช่วงเวลา 28 ธ.ค. 2569 — 7 รอบของจุดบริการลงทะเบียน (รอบละ 10) |

**ส่วนที่ 4 — v5.1 E2E ในเครื่อง (local loopback, ข้อมูลสมมติ E2E TEST PATIENT):**

| ภาพ | สิ่งที่เห็น |
|---|---|
| 30-cloud-review-step.png | cloud portal หลังยืนยัน OTP (mock) — หน้ายืนยันตัวตนก่อนส่งคำขอ HN |
| 31-cloud-request-submitted.png | cloud ส่งคำขอ HN สำเร็จ (มีเลขอ้างอิง) |
| 32-intranet-hn-review.png | intranet “คำขอ HN ออนไลน์” แสดงคำขอที่ sync มา + ผลค้นหา 251 + ฟอร์มอนุมัติ |
| 33-intranet-hn-approved.png | อนุมัติด้วย HN `E2E-HN-0001` แล้ว (ต้นทางเป็นผู้ขอใหม่ไม่มี HN — เวชระเบียนออก HN ก่อน) |
| 34-cloud-journey-patient.png | หน้าติดตามคิวผู้ป่วย cloud (มือถือ 420px) — REG-777 รอเรียกคิว, คิวก่อนหน้า 2, คิว HIS 7·SC |

E2E: cloud submit (mock OTP) → `flow:sync` → reviews pending → approve → `flow:sync` → cloud `approved` (result_version 2) · journey projection ผ่าน `Bus::consume` แบบ synthetic · ล้างข้อมูลทดสอบออกจากฐานแล้ว และคืน `.env` เป็นโหมดจริง/cloud ปิด public ตามเดิม

**ส่วนที่ 5 — v5.2 เปิด HN ใหม่ใน HIMPRO 254 (`pt.pt`) — dry-run เท่านั้น (transaction + rollback):**

`hn-254-dryrun.txt` — รันโค้ดจริง `HimHnRegistrar` กับ 254 ด้วยข้อมูลสมมติ `นาย ทดสอบ ระบบเอชเอ็น` แล้ว rollback:
- ได้ HN ถัดไป `0598726` จาก `hosdata.docno` (code HN, year 2026, no=598725, width 7)
- `pttitle=นาย`, `ptfname=ทดสอบ`, `ptlname=ระบบเอชเอ็น` (ภาษาไทยครบหลัง `SET NAMES utf8mb4`), `ptsex=SX1`, `pcucode=10832`, `typeHn=HNTY1`
- หลัง rollback: `docno.no=598725`, `pt_count=591372`, `max_hn=0598725` เหมือนก่อนรัน (unchanged=YES) — **ไม่มีข้อมูล HN ทดสอบค้างในฐานจริง**

**ส่วนที่ 6 — v5.3 กระดานคิวสาธารณะ `#/board` (local cloud snapshot, ตัวเลขสมมติ):**

| ภาพ | สิ่งที่เห็น |
|---|---|
| 35-public-queue-board-desktop.png | กระดานคิวสาธารณะ desktop 1440px — REG “ลงทะเบียน”: กำลังเรียก REG-103, กำลังให้บริการ REG-104, รอเรียก 6 คิว, เสร็จสิ้นวันนี้ 12 |
| 36-public-queue-board-mobile.png | กระดานคิวเดียวกันบนมือถือ 420px — การ์ดคิว responsive, ตัวเลขใหญ่อ่านง่าย, มีหมายเหตุ “ไม่มีชื่อหรือ HN” |

E2E local: เปิด cloud public + intranet sync ชั่วคราว → `flow:sync` emit `PUBLIC_QUEUE_BOARD_UPDATED` → cloud `/api/v1/public/board` 200 (REG, counts 0) → เติมตัวเลขสมมติผ่าน `Bus::consume` (REG-103…110) → Playwright ตรวจข้อความ + ไม่มี console error · หลังทดสอบคืน `.env`, ลบ `queue_boards` และ cache `public_board.hash/version` แล้ว · ไม่ได้ deploy Hostinger จริง

**ส่วนที่ 7 — v5.4 auth + QR 1 วัน (tests เท่านั้น ไม่มีภาพใหม่):**

- `HimproUserAuthTest` — ตรวจ `hosdata.user.userlogin` + `npass` SHA-224, legacy password, status/expire; first HIMPRO login auto-provision `staff_accounts` (master=admin); local QFlow account ยังใช้ได้
- `AdminTotpTest` — cloud `/#/admin` ใช้ Google Authenticator: login 6 หลัก → dashboard 200, รหัสซ้ำ 409, logout → 403, secret ไม่ถูกส่งกลับ
- `ProjectionTest` / `BookingWorkflowTest` — QR/ลิงก์ใช้ได้เฉพาะวันนัด (ก่อน/หลังวันนัด 404), expiry = 23:59:59 ของวันนัด
- หน้า/เส้นทางปัจจุบัน + ผลทวนทุกหน้า: `docs/CURRENT_FLOW_AND_PAGE_AUDIT_TH.md`

**ส่วนที่ 8 — LIVE บน Hostinger VPS (28 ธ.ค. 2569 ~09:50):**

| ภาพ | สิ่งที่เห็น |
|---|---|
| 37-live-vps-home.png | หน้าแรกจริง https://hn.pluakdaenghospital.cloud/ โหลดผ่าน HTTPS (Let's Encrypt) พร้อมลิงก์ |
| 38-live-vps-board.png | กระดานคิวสาธารณะจริง `#/board` — REG “ลงทะเบียน” · 28 ธันวาคม 2569 · ยังไม่มีคิว (counts 0) |
| 39-live-vps-admin-google-auth.png | หน้า `#/admin` จริง — ฟอร์มกรอกรหัส 6 หลัก Google Authenticator (ไม่ใช้ admin key) |

Live checks: `/api/v1/health` 200 · `/` 200 · `/ui/app.js` 200 · `/api/v1/public/board` 200 (`points=[REG]`, `stale=false`) · TOTP admin login → dashboard 200 · Playwright ไม่มี console error (ยกเว้น 403 ของ dashboard ก่อน login ซึ่งคาดไว้) · รายละเอียด [DEPLOYMENT_2026-12-28_TH.md](../docs/DEPLOYMENT_2026-12-28_TH.md)

`intranet-tests.txt` = `OK (56 tests, 865 assertions)` · `cloud-tests.txt` = `OK (19 tests, 127 assertions)`
