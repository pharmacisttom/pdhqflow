# PDH QFlow — เส้นทางปัจจุบัน + ผลทวนระบบทุกหน้า (28 ธ.ค. 2569)

> **อัปเดต 28 ธ.ค. 2569 ~09:50 — LIVE แล้ว** ที่ https://hn.pluakdaenghospital.cloud/ (ดู [DEPLOYMENT_2026-12-28_TH.md](DEPLOYMENT_2026-12-28_TH.md)) · `/api/v1/health` 200, `/api/v1/public/board` 200 (REG counts 0), `#/board` และ `#/admin` (Google Authenticator) ใช้งานได้ · 240 sync ผ่าน Task Scheduler ทุกนาที (Last Result 0)
>
> **อัปเดต 10:30 น.: เปิดเขียนกลับ visit+queue 254 แล้ว** (`opd.opd` + `opd.oqueue`) · readiness `write_enabled=true`, `missing=[]` · dry-run 254 (rollback) สำเร็จ · ดู [VISIT_WRITE_ENABLED_2026-12-28_TH.md](VISIT_WRITE_ENABLED_2026-12-28_TH.md)
>
> ยังค้าง: SMTP (HN online OTP), UAT คิวจริงกับ HIMPRO, backup รายวัน, ติดตามผลการเขียน 254 วันแรก

## 1. สิ่งที่เปลี่ยนในรอบนี้ (v5.4)

| เรื่อง | รายละเอียด |
|---|---|
| **Cloud admin ใช้ Google Authenticator** | หน้า `#/admin` ไม่กรอก admin key อีกต่อไป → กรอกรหัส 6 หลักจาก Google Authenticator · ตั้งค่า `CLOUD_ADMIN_TOTP_SECRET` (สร้างด้วย `php artisan cloud:admin-totp`) · `POST /api/v1/admin/login` ตรวจ TOTP แล้วออก session 8 ชั่วโมง · กันรหัสซ้ำ (`cloud_admin.last_step`) · `POST /api/v1/admin/logout` · `CLOUD_ADMIN_KEY` เป็นเพียง legacy header สำหรับ script (ถ้าเว้นว่าง = ปิด) |
| **Intranet login = บัญชี HIMPRO** | ใช้ DB 251 `hosdata.user` โดยตรง (`userlogin` + `npass` = SHA-224 hex ของรหัสผ่าน; fallback legacy plain/md5 ใน `password/netpass/netgpass`) · เช็ค `status PASS1/PASS2` และ `expire` · ผู้ใช้ HIMPRO ที่ยังไม่มีบัญชี QFlow จะถูกสร้างใน `staff_accounts` ครั้งแรก (`master=1` → admin, อื่น ๆ → operator) · บัญชี QFlow เดิมที่ไม่มีใน HIMPRO (เช่น `phartom`) ยังใช้รหัสเดิมได้ |
| **QR ผู้ป่วยใช้ได้ 1 วัน (วันนัดเท่านั้น)** | `expiresFor(date)` เปลี่ยนเป็นสิ้นวันของวันที่นัด (23:59:59 Asia/Bangkok) · `/api/v1/track/{token}` และ `POST /api/v1/public/journey` ตรวจ `date == วันนี้` ด้วย → สแกนก่อนวันนัดหรือหลังวันนัด = 404 · **ไม่มีช่องกรอกรหัส/HN** — เข้าได้ด้วยลิงก์ QR (token สุ่ม 64 hex) อย่างเดียว |
| **ข้อความใบนำทาง** | “ใช้ได้เฉพาะวันนัดจนถึง 23:59 น. · ไม่ต้องใส่รหัส” |
| เทสต์ | intranet **56 tests / 865 assertions** · cloud **19 tests / 127 assertions** |

## 2. เส้นทางปัจจุบัน (current flow)

### 2.1 เจ้าหน้าที่ → ใช้งาน intranet

```
เปิด /pdhqflow/ → หน้า login
   ├─ ใส่ username/password
   ├─ ค้นหา hosdata.user (251 read-only)
   │    ├─ พบ + npass ตรง + PASS1/PASS2 + expire ไม่ผ่าน → สร้าง staff_accounts ครั้งแรก (master→admin / อื่น→operator)
   │    └─ ไม่พบใน HIMPRO → ตรวจรหัสเดิมของ staff_accounts (bootstrap/local admin)
   └─ ผ่าน → session 8 ชม. (idle 30 นาที) → หน้าแรก / หน้าตาม role
```
- role: `admin` (ทุกเมนู), `operator` (คิว/จุดบริการ), `tv` (ดูจอแสดงคิว)
- ถ้าต้องการบังคับให้ผู้ใช้ HIMPRO เปลี่ยนรหัส/หมดสิทธิ์: ใช้ข้อมูล `hosdata.user` (source of truth)
- บัญชีที่ไม่มีใน HIMPRO (เช่น `phartom`) ยังใช้ระบบ local เดิม

### 2.2 จองคิวล่วงหน้า → รับเข้าคิว (เจ้าหน้าที่)

```
/issue → ค้น HN (251) → เลือกสิทธิ์ pt.ptclass → จุดบริการ → วันที่ → รอบเวลา → ยืนยันตัวตน → BOOKED
   → พิมพ์ใบนำทาง A5 (มี QR)  ← QR ใช้ได้เฉพาะวันนัด
วันนัด: /arrival → สแกน QR หรือค้นเลขคิว/HN → ตรวจ patient (251) → เลือกสิทธิ์ → รับเข้าคิว
   ├─ โหมดแมนนวล (ค่าเริ่มต้น) → queue_tickets.state = WAITING
   └─ เปิดเขียน 254 ครบ (ยัง false) → opd.opd + opd.oqueue → WAITING / ambiguous
/queue → call-next / เรียกซ้ำ / เริ่มบริการ / ข้าม / พัก / เสร็จ / ส่งต่อ
   → outbox QUEUE_* → flow:sync → cloud projections → ผู้ป่วยเห็นผ่าน QR
```

**สถานะ 254 ปัจจุบัน:** `HIMPRO_WRITE_ENABLED=true`, `HIMPRO_PATIENT_WRITE_ENABLED=true` (เฉพาะ HN → pt.pt) · `HIMPRO_VISIT_WRITE_ENABLED=false`, `HIMPRO_QUEUE_WRITE_ENABLED=false` → visit/oqueue ยัง manual (ไม่เขียน HIMPRO)

### 2.3 ผู้ป่วย → สแกน QR → ติดตามคิว (ไม่ต้องล็อกอิน/ไม่ต้องใช้รหัส)

```
QR บนใบนำทาง = https://hn.pluakdaenghospital.cloud/#/journey/<token> (ถ้าตั้ง CLOUD_API_URL)
   ├─ ใช้ได้เฉพาะวันที่นัด (00:00–23:59:59) · หลังเที่ยงคืน/ก่อนวันนัด = 404
   ├─ token = สุ่ม 64 hex; cloud เก็บเฉพาะ sha256; ไม่มี HN/ชื่อในข้อมูลที่ส่ง
   └─ แสดง: เลขคิว · สถานะ · จุดบริการ/ห้อง · ช่วงเวลา · คิวก่อนหน้า · กำลังเรียก · คิว HIS · เวลาอัปเดต
```
- ไม่มี endpoint ค้นคิวด้วย HN/ชื่อสำหรับประชาชน; ไม่มีหน้าให้กรอกรหัส
- QR เก่า/ถูก revoke → 404
- หน้า fallback ใน 240: `/pdhqflow/intranet/public/track/<token>` (ใช้เมื่อยังไม่ตั้ง CLOUD_API_URL) — กติกาวันเดียวกันเหมือนกัน
- **คิวเป็นรายวัน (ยืนยัน 28 ธ.ค. 2569):** เลขคิวใช้ key `date:prefix` (`queue_sequences`) → ขึ้นต้นใหม่ทุกวันต่อจุด, `active_key` ของ HN ผูกกับวันที่, กระดานคิวและ dashboard นับเฉพาะ `date = วันนี้` → เมื่อข้ามวัน ทุกอย่างเริ่มรอบใหม่; QR ของเมื่อวานใช้ไม่ได้ (expires = 23:59:59 ของวันนัด)

### 2.4 กระดานคิวสาธารณะ (ทุกจุดที่เลือก)

```
240: service_points.public_board=true (ค่าเริ่มต้น false; REG=true)
   flow:sync (ทุกนาทีจาก Task Scheduler)
      ├─ PublicQueueBoard::build() — วันนี้ + จุด opt-in เท่านั้น; ได้ called/serving/waiting/counts
      ├─ hash เปลี่ยน → emit PUBLIC_QUEUE_BOARD_UPDATED (aggregate UUID ต่อ facility)
      └─ Bus::sync() → POST /api/v1/sync/exchange (HTTPS + HMAC)
VPS cloud: Bus::applyBoard() → sanitize (ตัด hn/name ฯลฯ) → queue_boards
   GET /api/v1/public/board (public, throttle 120/1)
   cloud #/board (หรือ /board → redirect) → หน้า PublicBoard
      ├─ auto refresh 15 วินาที
      └─ stale > 180 วินาที = แจ้งเตือน
```
- **ไม่มีชื่อ/HN/เบอร์/token**; ไม่มี endpoint แก้ข้อมูล
- `CLOUD_BOARD_ENABLED=false` → board 503 แต่พอร์ทัล HN ยังทำงาน; `CLOUD_PUBLIC_ENABLED=false` → ปิด cloud ทั้งหมด

### 2.5 ขอ HN ออนไลน์

```
cloud / (เลือก “ลงทะเบียนผู้ป่วยใหม่” หรือ “ค้นหา HN เดิม”)
   → กรอกอีเมล → ขอ OTP (ยังใช้ SMTP; ยังไม่ตั้ง credential)
   → ยืนยัน OTP → กรอกข้อมูลผู้ขอ → ส่งคำขอ (status submitted)
cloud outbox → HN_REGISTRATION_REQUEST → 240 flow:sync → reviews (pending)
   → /records: ค้น 251 ด้วยเลขเอกสาร+วันเกิด (รองรับ cardid มีขีด)
       ├─ พบ: ใช้ HN เดิม → อนุมัติ
       └─ ไม่พบ: “เปิด HN ใหม่ใน HIMPRO + อนุมัติ” → GET_LOCK('NEWHN') → hosdata.docno → INSERT pt.pt
   → HN_REGISTRATION_RESULT → flow:sync → cloud อัปเดตสถานะ → ผู้ขอตรวจสอบโดยเลขอ้างอิง
```
- **ข้อจำกัด/งานค้าง:** ยังไม่มี SMTP credential → OTP ส่งอีเมลไม่ได้; การเปิด HN ใหม่ยังไม่เขียน `pcu.person` / `pt.ptclass`; ยังไม่เปิด visit/queue 254
- cloud admin ดูแดชบอร์ดผ่าน Google Authenticator (ไม่ใช่ admin key)

### 2.6 ข้อมูลอื่น ๆ

```
/sync (admin) → สถานะ readiness + outbox/ inbox + รายการ ambiguous
/audit (admin) → queue_events
/reports → สถิติคิว/เวลารอ
/points, /slots (admin) → จุดบริการ + รอบเวลา + public_board checkbox
/account → เปลี่ยนรหัสผ่าน QFlow local (สำหรับบัญชี local เดิม)
/tv → จอแสดงคิวภายใน (staff session) — มี “กำลังเรียก/ให้บริการ” ณ ปัจจุบัน
```

## 3. แผนที่หน้า (page inventory) + ผลทวน

### 3.1 Intranet (staff)

| หน้า/route | ผู้ใช้ | ตรวจกับขั้นตอนที่วางไว้ | ผล |
|---|---|---|---|
| `/` หน้าแรก (dashboard) | admin/operator | ภาพรวมคิว/สถานะ | ✅ มี |
| `/issue` จองคิวล่วงหน้า | admin/operator | HN→251→ptclass→point→date→slot→BOOKED | ✅ tested (BookingWorkflow) |
| `/arrival` รับเข้าคิว · สแกน QR | admin/operator | ค้น/สแกน → patient → รับเข้าคิว → WAITING | ✅ tested (manual + gated 254) |
| `/queue` ควบคุมคิว | admin/operator | call/recall/start/skip/hold/complete/transfer | ✅ tested |
| `/tv` จอแสดงคิว | staff session | แสดง CALLED/IN_SERVICE | ✅ มี (ต้องล็อกอิน) |
| `/records` คำขอ HN ออนไลน์ | admin | candidate 251 + ใช้ HN เดิม/เปิด HN ใหม่/pt.pt | ✅ tested; UI ใหม่ build ผ่าน |
| `/points` จัดการจุดบริการ | admin | เพิ่ม/แก้ + public_board opt-in | ✅ มี |
| `/slots` จัดการช่วงเวลา | admin | เพิ่มรอบ/bulk slots | ✅ tested (bulk) |
| `/reports` รายงาน/สถิติ | admin/operator | สถิติตามวันที่/จุด | ✅ มี |
| `/sync` ศูนย์ซิงก์ | admin | readiness, ambiguous, ประวัติ | ✅ มี (+ hn_write_enabled) |
| `/audit` ประวัติคิว | admin | queue_events | ✅ มี |
| `/account` บัญชีผู้ใช้ | admin | จัดการ accounts/role/point | ✅ มี |
| `/print` ใบนำทาง A5 | staff | QR + ข้อความใช้ได้วันนัด | ✅ existing; ข้อความอัปเดต |
| `/login` | ทุกคน | **HIMPRO hosdata.user** (หรือ local เดิม) | ✅ code + tests; ต้องลอง credentials จริง |
| `/track/{token}` (240 fallback) | ประชาชน | QR token only · เฉพาะวันนัด | ✅ tested (future/after date 404) |

### 3.2 Cloud (VPS) — public

| หน้า/route | ตรวจกับขั้นตอน | ผล |
|---|---|---|
| `/` landing | ลิงก์ลงทะเบียน HN, ติดตาม, กระดานคิว | ✅ |
| `#/journey/{token}` | QR tracking ไม่ต้องล็อกอิน, 1 วัน | ✅ tested + screenshot 34 |
| `#/board` | กระดานคิวทุกจุดที่เลือก, ไม่มีชื่อ/HN | ✅ tested + screenshot 35/36 |
| `/board` | redirect เข้า `#/board` | ✅ route added |
| `#/admin` | Google Authenticator → dashboard | ✅ code + unit tests (ยังไม่ได้ถ่ายภาพ) |
| ลงทะเบียน HN (step 1–4) | email OTP → form → submitted → status | ⚠️ ต้อง SMTP credential และ E2E จริง |

## 4. Checklist ตามแผนก่อนเปิดประชาชน (สถานะ ณ รอบนี้)

| ข้อ | สถานะ |
|---|---|
| DNS `hn.pluakdaenghospital.cloud` → Hostinger VPS | ❌ ยัง NXDOMAIN (A record ยังไม่สร้าง) |
| SSH/access Hostinger VPS | ❌ ยังไม่มี credential; ยังไม่ได้ deploy |
| โค้ด cloud พร้อม (`CLOUD_PUBLIC_ENABLED`, sync, board, TOTP) | ✅ |
| 240 ตั้ง `CLOUD_API_URL`, `SYNC_SHARED_KEY` ตาม VPS | ⏳ รอ URL/key จริง |
| `CLOUD_ADMIN_TOTP_SECRET` | ⏳ สร้างตอน deploy: `php artisan cloud:admin-totp` → ใส่ `.env` → `config:cache` |
| Intranet login HIMPRO | ✅ code; ⚠️ ต้องลองกับบัญชี HIMPRO จริง 1 บัญชี |
| กระดานคิวแสดงจุด REG | ✅ ตั้ง public_board=true |
| 1-day QR | ✅ expires endOfDay + date check; tested |
| `CLOUD_BOARD_ENABLED=false` rollback | ✅ tested (503) |
| HTTPS / Nginx / certbot | ⏳ ต้องทำบน VPS |
| Backup / monitoring | ⏳ ตามแผน |
| SMTP OTP (HN online) | ❌ ยังไม่มี credential — งานนี้ไม่เกี่ยวกับ Google Auth ของ admin |
| Visit/queue 254 write | ❌ ยังไม่เปิด (ตั้งใจ — ต้องยืนยัน 7 ข้อ) |

## 5. สิ่งที่ต้องทำทันทีเพื่อขึ้นวันนี้ (เรียงลำดับ)

1. **ส่ง Hostinger VPS public IP + SSH user/key หรือ password** (พร้อม port ถ้าไม่ใช่ 22) → ผู้ดูแล/deploy ต่อได้ทันที
2. **สร้าง DNS A record** `hn.pluakdaenghospital.cloud` → IP ของ Hostinger VPS (TTL 300) — ถ้าใช้ subdomain/ชื่ออื่น บอกด้วย
3. ยืนยันว่า `pluakdaenghospital.cloud` (187.52.117.39) เป็น Hostinger VPS เครื่องเดียวกันหรือไม่
4. ตอน deploy: รัน `php artisan migrate --force`, ตั้ง `CLOUD_ADMIN_TOTP_SECRET` (คำสั่ง `cloud:admin-totp`), `SYNC_SHARED_KEY`, `CLOUD_PUBLIC_ENABLED=true`, `CLOUD_SYNC_ENABLED=true`, `CLOUD_BOARD_ENABLED=true`; Nginx + certbot
5. ตั้ง Task Scheduler 240 รายนาที (`artisan schedule:run`) + `CLOUD_SYNC_ENABLED=true` + `SYNC_SHARED_KEY` เดียวกัน
6. ทดสอบ checklist ในแผน Hostinger (`docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md` ข้อ 7) ก่อนประกาศ URL/QR ประชาชน
7. ถ้าจะใช้ HN ออนไลน์: ส่ง SMTP credential เพิ่ม (ไม่บังคับสำหรับกระดานคิว/คิววันนี้)

## 6. หลักฐานทดสอบ

- `evidence-v5/intranet-tests.txt` = `OK (56 tests, 865 assertions)`
- `evidence-v5/cloud-tests.txt` = `OK (19 tests, 127 assertions)`
- ภาพกระดานคิว `evidence-v5/35-public-queue-board-desktop.png`, `36-public-queue-board-mobile.png`
- ภาพ journey/queue `evidence-v5/34-cloud-journey-patient.png`
- `evidence-v5/hn-254-dryrun.txt` (dry-run 254 + rollback)

> อัปเดตไฟล์นี้ทุกครั้งที่แก้ route/auth; แผน deploy เต็ม: [HOSTINGER_VPS_GO_LIVE_PLAN_TH.md](HOSTINGER_VPS_GO_LIVE_PLAN_TH.md)
