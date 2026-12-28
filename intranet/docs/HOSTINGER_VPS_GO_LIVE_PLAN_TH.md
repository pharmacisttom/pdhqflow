# แผนนำ “กระดานคิวสาธารณะ” ขึ้น Hostinger VPS ของโรงพยาบาลปลวกแดง

สถานะ 28 ธ.ค. 2569 ~09:50 — **LIVE แล้ว** ที่ https://hn.pluakdaenghospital.cloud/ (ดู [DEPLOYMENT_2026-12-28_TH.md](DEPLOYMENT_2026-12-28_TH.md))
(DNS A record + Let's Encrypt + deploy cloud + intranet sync + Task Scheduler ทำงานแล้ว)

> **อัปเดต 28 ธ.ค. 2569 (v5.4) — ก่อน go-live:**
> - **Cloud admin dashboard** (`/#/admin`) ใช้ **Google Authenticator** แทน admin key → ตั้ง `CLOUD_ADMIN_TOTP_SECRET` (สร้างด้วย `php artisan cloud:admin-totp`) · `CLOUD_ADMIN_KEY` เป็น legacy script header เท่านั้น
> - **Intranet login** ใช้ **`hosdata.user` ของ HIMPRO ที่ 251** (`userlogin` + `npass` SHA-224; ตรวจ status/expire) — ผู้ใช้ HIMPRO ครั้งแรกจะถูกสร้าง staff_accounts (master → admin, อื่น → operator); บัญชี QFlow local เดิม (เช่น phartom) ยังใช้ได้
> - **SMTP** เหลือใช้เฉพาะ email OTP ของพอร์ทัลขอ HN ออนไลน์ — ถ้ายังไม่มี credential ให้เลื่อน HN online ไปก่อน แต่ **กระดานคิว/QR tracking ใช้ได้ทันทีไม่ต้องมี SMTP**
> - **QR ผู้ป่วยใช้ได้เฉพาะวันนัด (1 วัน)** ถึง 23:59:59 น. · ไม่ต้องใส่รหัส · เข้าผ่าน QR token เท่านั้น · ก่อน/หลังวันนัด = 404
> - รายละเอียดเส้นทาง/ผลทวนทุกหน้า: [CURRENT_FLOW_AND_PAGE_AUDIT_TH.md](CURRENT_FLOW_AND_PAGE_AUDIT_TH.md)

## 1. เป้าหมาย / ผลลัพธ์

เปิดหน้าเว็บสาธารณะให้ประชาชนและญาติเห็น **สถานะคิววันนี้ของทุกจุดบริการที่โรงพยาบาลเลือกเปิดเผย** ได้จากมือถือหรือจอทีวี โดยไม่ต้องล็อกอิน

- URL: **`https://hn.pluakdaenghospital.cloud/#/board`** (มี route `https://…/board` ที่ redirect เข้าด้วย)
- หน้าเว็บ: Cloud SPA เดิม (ภาษาไทย/อังกฤษ, responsive, refresh อัตโนมัติทุก 15 วินาที)
- เนื้อหา: ต่อจุดบริการ = กำลังเรียก / กำลังให้บริการ / คิวที่รอ / จำนวนคิว / จำนวนเสร็จสิ้นวันนี้
  (หมายเลขคิว + คิว HIS ถ้ามี) · วันที่ · เวลาอัปเดตล่าสุด
- **ไม่แสดง**: ชื่อ, HN, token QR, journey, เบอร์โทร, วันเกิด, เวลานัด/ประวัติการรักษา
- **ไม่เปิดทุกจุดอัตโนมัติ**: ต้องตั้ง `service_points.public_board = true` (“แสดงจุดนี้บนกระดานคิวสาธารณะ”) เป็นรายจุด — ค่าเริ่มต้น false
- จุดที่เปิดอยู่ตอนนี้: **REG “ลงทะเบียน”** จุดเดียว (ห้องบัตร ตึก OPD1) เพราะยังเป็นจุดบริการเดียวของ QFlow

## 2. สถาปัตยกรรม / เส้นทางข้อมูล

```
240 qflow (LAN)                                        Hostinger VPS (internet)
┌─────────────────────────────┐   ทุกนาที (scheduler)   ┌────────────────────────────────────┐
│ flow:sync                   │  HTTPS + HMAC-SHA256   │ Laravel cloud                      │
│  PublicQueueBoard::build    │ ─────────────────────► │  POST /api/v1/sync/exchange         │
│  เฉพาะ public_board=true    │  POST /api/v1/sync/exchange│  Bus::consume PUBLIC_QUEUE_BOARD_UPDATED │
│  outbox (เข้ารหัส)          │ ◄───────────────────── │  queue_boards (sanitised snapshot)  │
│ flow:sync เดิม + board      │      ack + events      │  GET /api/v1/public/board (public)   │
└─────────────────────────────┘                        │  /#/board (public SPA)               │
                                                       └────────────────────────────────────┘
                                                                  ▲ HTTPS
                                                        มือถือ / จอทีวี / เว็บไซต์โรงพยาบาล
```

- ข้อมูลไหลจาก 240 → VPS ผ่าน `flow:sync` เดิม (HTTPS, HMAC, nonce, version, inbox/outbox)
- Event ใหม่: `PUBLIC_QUEUE_BOARD_UPDATED` — `aggregate` คงที่ต่อหน่วยบริการ (`00000000-0000-4000-8000-000000010832`)
- VPS ตรวจ payload และสร้าง snapshot ใหม่จากฟิลด์ที่อนุญาตเท่านั้น (ตัดชื่อ/HN ใด ๆ ทิ้ง) แล้วเก็บในตาราง `queue_boards`
- `GET /api/v1/public/board` เป็น public อ่านอย่างเดียว, `throttle:120,1`, `Cache-Control: max-age=5` และมี `stale` (เกิน 180 วินาที)
- **กรณีไม่มีข้อมูล** `GET /api/v1/public/board` = 404 “ยังไม่มีข้อมูลคิวที่เผยแพร่” (หน้าเว็บจะแสดงข้อความและลองใหม่)

## 3. สิ่งที่เตรียมไว้แล้วใน repo (v5.3)

| ส่วน | ไฟล์/กลไก |
|---|---|
| ตั้งค่าจุดที่แสดง | `service_points.public_board` (migration `2026_12_27_000002_public_board.php`) + checkbox ในหน้าจัดการจุดบริการ |
| สร้าง snapshot | `intranet/app/Services/PublicQueueBoard.php` — `build()` / `publishIfChanged()` (เฉพาะจุดที่ opt-in; ไม่มี HN/ชื่อ; hash เทียบเพื่อไม่ emit ซ้ำ; version เพิ่มขึ้น) |
| ส่งขึ้น cloud | `flow:sync` เรียก `publishIfChanged()` ก่อน `Bus::sync()` → event เข้า outbox และถูกส่งในรอบนั้น · มี `php artisan flow:board` สำหรับดู/manual |
| รับที่ cloud | `cloud/app/Services/Bus.php::applyBoard()` — validation + sanitisation → `queue_boards` (UUID aggregate, version, stamp) |
| API สาธารณะ | `cloud/app/Http/Controllers/PublicBoardController.php`, `GET /api/v1/public/board` |
| หน้าเว็บ | `cloud/frontend/cloud.tsx` `PublicBoard` (`#/board`), ลิงก์ในหน้าแรก, `cloud.css`; `/board` redirect ไป `/#/board` |
| สวิตช์ฉุกเฉิน | `CLOUD_BOARD_ENABLED=false` → `/api/v1/public/board` = 503 แต่พอร์ทัล HN/จองคิวยังทำงาน |
| เทสต์ | `cloud/tests/Feature/PublicBoardTest.php` (16/116 tests รวมของเดิม) · `intranet/tests/Feature/PublicQueueBoardTest.php` (52/838 tests รวมของเดิม) |
| หลักฐาน UI | `evidence-v5/35-public-queue-board-desktop.png`, `36-public-queue-board-mobile.png` (snapshot สมมติใน cloud local; ล้างออกแล้ว) |

### สถานะเครื่องนี้หลังทดสอบ
- `.env` 240 กลับเป็นโหมดจริง (`CLOUD_SYNC_ENABLED=false`, ชี้ 240/251 พร้อมเปิด HN → pt.pt)
- `.env` cloud local ยังปิด public (`CLOUD_PUBLIC_ENABLED` ไม่ได้ตั้ง) — ต้องตั้งบน VPS ตามข้อ 5
- ข้อมูล snapshot คิวสมมติใน cloud sqlite และ cache `public_board.hash/version` ถูกล้างแล้ว
- migration บน 240 เพิ่มคอลัมน์ `public_board` แล้ว และตั้ง REG = true

## 4. สิ่งที่ต้องได้รับ/ตัดสินใจก่อนเริ่ม (Owner: โรงพยาบาล)

| รายการ | รายละเอียด | ผู้รับผิดชอบ |
|---|---|---|
| Hostinger VPS | Public IP, SSH user/key (แนะนำ key), port, OS/แผงควบคุม, firewall, PHP/MySQL ที่มี | ผู้ดูแล VPS |
| DNS | สร้าง A record `hn.pluakdaenghospital.cloud` → IP ของ Hostinger VPS (TTL 300) · ปัจจุบัน `pluakdaenghospital.cloud` ชี้ 187.52.117.39 — **ต้องยืนยันว่าเป็น Hostinger เครื่องที่จะใช้หรือไม่** | ผู้ดูแลโดเมน |
| Domain อีกทางเลือก | ถ้าจะใช้ subdomain อื่น เช่น `queue.pluakdaenghospital.cloud` ต้องตกลงชื่อและแก้ `APP_URL`, `CLOUD_API_URL`, `CLOUD_PUBLIC_URL` ให้ตรงกัน | โรงพยาบาล + dev |
| SMTP | host/port/user/password/from สำหรับ OTP ของพอร์ทัล HN ออนไลน์ (ไม่ใช้กับ admin — admin ใช้ Google Authenticator; ถ้ายังไม่มีให้เลื่อนเฉพาะฟีเจอร์ HN online) | ผู้ดูแลอีเมล |
| ฐานข้อมูล | MySQL database + user เฉพาะ cloud (เช่น `pdhhn_cloud_db`) | ผู้ดูแล VPS |
| จุดที่แสดงบนกระดาน | อนุมัติรายชื่อจุด (เริ่มต้น REG เท่านั้น) · **ห้ามเปิดจุดที่เปิดเผยอาการ/การรักษา เช่น คลินิกเฉพาะโรค** เว้นแต่ผ่านการประเมิน PDPA | เวชระเบียน + IT |
| ช่วงเวลา go-live | วัน/เวลา + ช่วงทดลองก่อนเปิดประชาชน (แนะนำ 1–2 วัน ทดลองกับ REG) | ผู้บริหาร/เวชระเบียน |
| ช่องทางประชาสัมพันธ์ | เว็บไซต์โรงพยาบาล, LINE OA, ป้าย QR, จอทีวี, เฟซบุ๊ก | ประชาสัมพันธ์ |

## 5. แผนดำเนินงาน (6 ระยะ)

### Phase 0 — เตรียมการ (0.5–1 วัน)
- รวบรวม access ตามข้อ 4; ทดสอบ SSH เข้า Hostinger และยืนยัน IP จริง
- ประชุมสั้น: รายชื่อจุดที่เปิด, ข้อความ PDPA, วัน go-live
- สำรองฐานข้อมูล 240 (`qflow`) และ cloud ปัจจุบัน; เก็บ `.env` สำรอง
- เกณฑ์ผ่าน: ได้ credential, DNS plan, รายชื่อจุด, ผู้อนุมัติ

### Phase 1 — วางฐาน VPS (1–2 วัน)
- ตรวจ OS/PHP-FPM: ต้องมี PHP ≥ 8.2 (แนะนำ 8.4) + extensions: mysql, mbstring, xml, curl, zip, gd, sqlite3, opcache
- `sudo mkdir -p /var/www/pdhqflow/cloud`, อัปโหลด `cloud/` (ไม่รวม `.env`, vendor, node_modules, sqlite)
- `composer install --no-dev --optimize-autoloader`
- สร้าง MySQL DB/user: `pdhhn_cloud_db` + `pdhqflow_cloud`@localhost
- คัดลอก `cloud/deploy/target.env.example` → `.env` แล้วตั้งค่าตามข้อ 6; `php artisan key:generate` (ครั้งแรก)
- `php artisan migrate --force`; `php artisan config:cache`; `php artisan route:cache`
- Nginx: `cloud/deploy/nginx-pdhqflow.conf` → sites-available/enabled, `nginx -t`, reload; `certbot --nginx -d hn.pluakdaenghospital.cloud`
- `chown -R www-data:www-data storage bootstrap/cache`; ตรวจ HTTPS + `/api/v1/health`
- เกณฑ์ผ่าน: `https://hn…/api/v1/health` = 200; หน้าเว็บโหลดได้ (ยังเป็น 503 ถ้ายังไม่ตั้ง `CLOUD_PUBLIC_ENABLED=true` — ขั้นถัดไป)

### Phase 2 — เปิด cloud + กระดานคิว (0.5–1 วัน)
- ตั้ง `.env` บน VPS:
  ```
  APP_ENV=production  APP_DEBUG=false  APP_URL=https://hn.pluakdaenghospital.cloud
  CLOUD_PUBLIC_ENABLED=true  CLOUD_SYNC_ENABLED=true  CLOUD_BOARD_ENABLED=true
  CLOUD_OTP_MOCK=false  EMAIL_LIVE_SEND_ENABLED=true  MAIL_*=…
  SYNC_SHARED_KEY=<สุ่ม ≥32 ตัวอักษร>
  CLOUD_ADMIN_TOTP_SECRET=<จาก php artisan cloud:admin-totp>
  CLOUD_ADMIN_SESSION_MINUTES=480
  SESSION_SECURE_COOKIE=true
  ```
- `php artisan config:cache && php artisan route:cache` ; `curl …/api/v1/health` = 200
- ตรวจ `https://hn…/#/board` แสดง “ยังไม่มีข้อมูลคิวที่เผยแพร่” (404) — ถูกต้องก่อนเชื่อม 240
- เปิด `GET /api/v1/public/board` ให้ public; ไม่มี CORS เพิ่มเติม (หน้าเว็บอยู่ origin เดียวกัน; ถ้า embed iframe จากเว็บโรงพยาบาลจะแสดงได้)
- เกณฑ์ผ่าน: cloud เปิด / OTP/HN portal ยังทำงาน / ยังไม่มีข้อมูลคิวก็แสดงข้อความสุภาพ

### Phase 3 — เชื่อม 240 → VPS (0.5 วัน)
- แก้ `intranet/.env` (สำรองก่อน):
  ```
  CLOUD_API_URL=https://hn.pluakdaenghospital.cloud
  CLOUD_PUBLIC_URL=https://hn.pluakdaenghospital.cloud
  SYNC_SHARED_KEY=<ค่าเดียวกับ VPS>
  CLOUD_SYNC_ENABLED=true
  ```
- `php intranet/artisan config:clear`
- ทดสอบแมนนวล: `php intranet/artisan flow:board` → ต้องเห็น `queued: true` ครั้งแรก; `php intranet/artisan flow:sync` → ต้องเห็น `queue-board: queued` และ `sent ≥ 1`
- ตั้ง Windows Task Scheduler บน 240 รายนาที: `D:\xampp\php\php.exe D:\xampp\htdocs\pdhqflow\intranet\artisan schedule:run`
  (หรือ `schedule:work`; ต้องมี `CLOUD_SYNC_ENABLED=true` จึงลงทะเบียน `flow:sync` รายนาที)
- ตรวจ `curl https://hn…/api/v1/public/board` = 200 และมี points `[REG]`
- เกณฑ์ผ่าน: ข้อมูลขึ้น VPS ภายใน ≤ 1 นาที + refresh 15 วินาที; ไม่มี HN/ชื่อใน JSON

### Phase 4 — UAT / ทดลองกับประชาชน (1–2 วัน)
- ตั้งจุดทดสอบ 1 จุด (REG) มีคิวสมมติ/คิวจริงไม่กี่ราย
- ทดสอบ: สร้าง/รับเข้าคิว → รอเรียก → เรียกคิว → ให้บริการ → เสร็จสิ้น แล้วดูว่ากระดานเปลี่ยนตามภายใน 1–2 นาที
- ตรวจบนมือถือ (Android/iOS), จอทีวี (Full HD), แท็บเล็ต; ตรวจภาษาไทย; ตรวจว่าเลขอัปเดตเปลี่ยน
- ทดสอบ `CLOUD_BOARD_ENABLED=false` → 503 เฉพาะ API กระดาน และพอร์ทัล HN ยังใช้ได้; เปิดกลับ
- เก็บ feedback เจ้าหน้าที่หน้าเคาน์เตอร์ + ประชาชน; ปรับขนาดตัวอักษร/จำนวนคิวที่แสดง
- เกณฑ์ผ่าน: checklist ข้อ 7 ผ่านทั้งหมด; ผู้อนุมัติเซ็นต์เปิดใช้

### Phase 5 — Go-live (วันเปิดใช้)
- ประกาศ URL + QR บนหน้าเว็บโรงพยาบาล, LINE OA, ป้ายประชาสัมพันธ์, จอทีวี
- ข้อความแนะนำ: “ดูหมายเลขคิววันนี้ได้ที่ https://hn…/#/board · แสดงเฉพาะหมายเลขคิว ไม่มีชื่อ/HN · หากไม่พบคิวของท่าน กรุณาสอบถามเจ้าหน้าที่”
- ติดตาม log Nginx/PHP และ cloud admin dashboard ช่วงเช้าที่มีผู้ใช้มาก
- เกณฑ์ผ่าน: ประชาชนใช้งานได้จริง > 1 ชั่วโมง, ไม่มี error ระดับ 5xx, ข้อมูลตรงกับหน้างาน

### Phase 6 — ติดตามผล 7 วันแรก
- ตรวจว่า `flow:sync` ทำงานทุกนาที (ดู `pending`, `failed`, `sent`, `received` และ cloud dashboard)
- ตรวจ `stale=true` / 404 ซ้ำ ๆ; ตรวจขนาด log; ตรวจ backup VPS
- เก็บสถิติการเข้าชม (ถ้ามี) + ข้อเสนอแนะ; ตัดสินใจขยายจุดบริการ/เปิด embed TV เพิ่ม
- เกณฑ์ผ่าน: ไม่มีข้อมูลล่าช้าเกิน 5 นาทีในเวลาทำการ; ไม่มี incident ข้อมูลส่วนบุคคล

## 6. ค่าตั้งค่าที่ต้องใช้

### Cloud VPS (`.`env`) — จาก `cloud/deploy/target.env.example`
| คีย์ | ค่า |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | `https://hn.pluakdaenghospital.cloud` |
| `CLOUD_PUBLIC_ENABLED` | `true` (ถ้า false = 503 ทั้งระบบ) |
| `CLOUD_SYNC_ENABLED` | `true` (เปิด `/api/v1/sync/exchange`) |
| `CLOUD_BOARD_ENABLED` | `true` (สวิตช์ปิดกระดานคิวอย่างเดียว) |
| `SYNC_SHARED_KEY` | ค่าเดียวกับ 240, สุ่ม ≥32 ตัวอักษร |
| `CLOUD_ADMIN_TOTP_SECRET` | Google Authenticator ของ admin (ไม่ใช่รหัสผ่าน) — `php artisan cloud:admin-totp` · `CLOUD_ADMIN_SESSION_MINUTES=480` |
| `CLOUD_ADMIN_KEY` | ไม่ต้อง 설정 (legacy header สำหรับ script ที่มีอยู่เท่านั้น) |
| `CLOUD_OTP_MOCK` | `false` · `EMAIL_LIVE_SEND_ENABLED=true` + `MAIL_*` |
| `SESSION_SECURE_COOKIE` | `true` |

### Intranet 240 (`.env`)
| คีย์ | ค่า |
|---|---|
| `CLOUD_API_URL` | `https://hn.pluakdaenghospital.cloud` |
| `CLOUD_PUBLIC_URL` | `https://hn.pluakdaenghospital.cloud` (ทำให้ QR ผู้ป่วยชี้ cloud journey) |
| `SYNC_SHARED_KEY` | ค่าเดียวกับ VPS |
| `CLOUD_SYNC_ENABLED` | `true` |
| `HIMPRO_READ_ENABLED` | `true` (ของเดิม) |
| `HIMPRO_WRITE_ENABLED`, `HIMPRO_PATIENT_WRITE_ENABLED` | `true` (HN → pt.pt ของเดิม) |
| `HIMPRO_VISIT_WRITE_ENABLED`, `HIMPRO_QUEUE_WRITE_ENABLED` | `false` (ยังไม่เปิด) |

### ตั้งค่าจุดแสดงคิว
- intranet → **จัดการจุดบริการ** → เปิด “แสดงจุดนี้บนกระดานคิวสาธารณะ (ไม่แสดงชื่อ/HN)”
  → `service_points.public_board=true` · ปิดได้ทุกเมื่อ; snapshot ถัดไปจะไม่รวมจุดนั้น
- ค่าเริ่มต้น = false (ปลอดภัย); REG ถูกตั้ง true แล้ว

## 7. Go-live checklist (ต้องผ่านก่อนประกาศประชาชน)

- [ ] DNS `hn.pluakdaenghospital.cloud` ชี้ Hostinger VPS (ตรวจ `dig +short`)
- [ ] HTTPS ใช้งานได้ (ใบรับรองไม่เตือน), HTTP → HTTPS redirect
- [ ] `/api/v1/health` = 200, `APP_DEBUG=false`, `CLOUD_OTP_MOCK=false`
- [ ] `/api/v1/public/board` = 200 หลัง sync; points = จุดที่อนุมัติเท่านั้น
- [ ] ตรวจ JSON ด้วยตา/`grep`: **ไม่มี** `hn`, `name` ของผู้ป่วย, `token`, `journey`, `phone`, `dob`
- [ ] ทดสอบคิว 1 ราย: WAITING → CALLED → IN_SERVICE → COMPLETED ปรากฏบนจอภายใน 1–2 นาที
- [ ] มือถือ + จอทีวี + แท็บเล็ต แสดงผลถูกต้อง, ตัวอักษรอ่านง่าย
- [ ] `CLOUD_BOARD_ENABLED=false` → `/api/v1/public/board` 503 แต่พอร์ทัล HN ยังใช้ได้; เปิดกลับ `true`
- [ ] ปิด `public_board` ของจุดที่ไม่อนุมัติ → หายจาก board รอบถัดไป
- [ ] Backup VPS/240 และทดสอบ restore ล่าสุด; `.env` ไม่อยู่ใน git
- [ ] ข้อความ PDPA / ป้ายประชาสัมพันธ์ / URL / QR พร้อม
- [ ] มีผู้อนุมัติเปิดใช้ + เบอร์ติดต่อเหตุฉุกเฉิน

## 8. ความเป็นส่วนตัว (PDPA) — ต้องพิจารณาก่อนเปิด

- ข้อมูลที่เผยแพร่ = **หมายเลขคิว + จำนวนคิว** เท่านั้น; ไม่มีชื่อ/HN/เลขบัตร/เบอร์โทร/ประวัติ
- ความเสี่ยง residual: หมายเลขคิวในคลินิกขนาดเล็กหรือคลินิกเฉพาะโรคอาจทำให้เดาตัวบุคคลได้ → **ต้อง opt-in รายจุด** และหลีกเลี่ยงคลินิกอ่อนไหว
- หน้าเว็บมีข้อความ “แสดงเฉพาะหมายเลขคิวและจำนวนคิว ไม่มีชื่อหรือ HN”
- ควรมีประกาศโรงพยาบาลเรื่องวัตถุประสงค์/ระยะเวลาเก็บ; `queue_boards` เก็บ snapshot ล่าสุดเท่านั้น (แทนที่ทุกครั้ง, ไม่เก็บประวัติ)
- จำกัด `CLOUD_ADMIN_TOTP_SECRET`/`SYNC_SHARED_KEY`; ห้าม commit `.env`; จำกัดสิทธิ์ DB · intranet ใช้บัญชี HIMPRO (hosdata.user) และ role/point ใน staff_accounts
- หากมีข้อร้องเรียน/ต้องปิด: ใช้ `CLOUD_BOARD_ENABLED=false` ได้ทันทีโดยไม่กระทบพอร์ทัล HN

## 9. การติดตาม / ปฏิบัติการ

- Cloud: `https://hn…/api/v1/health`, `https://hn…/api/v1/public/board` (ดู `stale`), admin dashboard (`X-Cloud-Admin-Key`)
- 240: ผล `flow:sync` (`pending`, `failed`, `sent`, `received`) · log `storage/logs/laravel.log` · Task Scheduler history
- สัญญาณเตือน: `stale=true` เกิน 5 นาทีในเวลาทำการ, 404/503, outbox failed, sync failed, certificate expiry, disk
- Backup: mysqldump `pdhhn_cloud_db` + `qflow` รายวัน, เก็บนอกเครื่อง, ทดสอบ restore รายเดือน
- อัปเดต VPS: security patches เดือนละครั้งในช่วงนอกเวลา; ตรวจ `nginx -t` ก่อน reload

## 10. Rollback / Incident (ทำได้ทันที)

| ต้องการ | วิธี | ผลกระทบ |
|---|---|---|
| ซ่อนกระดานคิวทั้งกระดาน | VPS `.env`: `CLOUD_BOARD_ENABLED=false` → `php artisan config:cache` | API board 503; พอร์ทัล HN/จองคิวทำงานต่อ |
| ซ่อนจุดเดียว | intranet ตั้งค่า `public_board=false` (หรือ SQL update) | จุดนั้นหายใน snapshot ถัดไป (≤1 นาที) |
| หยุด sync ทั้งหมด | 240: `CLOUD_SYNC_ENABLED=false` + `schedule:run` จะไม่เรียก flow:sync | HN result/คิว patient journey ก็หยุดไปด้วย — ใช้ชั่วคราว |
| ปิดระบบทั้ง cloud | `CLOUD_PUBLIC_ENABLED=false` | 503 ทุก path (รวม HN portal) |
| code ถอยหลัง | `git revert <commit>` หรือ deploy commit ก่อนหน้า + `php artisan config:cache` | ขึ้นกับ commit |
| ฐานข้อมูลเสีย | restore mysqldump ล่าสุด; `queue_boards` จะเริ่มว่างจน sync ถัดไป | board 404/ว่างชั่วคราว |

## 11. การสื่อสารสู่ประชาชน

- URL หลัก: `https://hn.pluakdaenghospital.cloud/#/board`
- ลิงก์ย่อ/QR: ชี้ไป URL เดียวกัน (สร้าง QR แปะหน้าเวชระเบียน/จุดบริการ)
- ใส่ปุ่ม “ดูกระดานคิวรวมของโรงพยาบาล” ในหน้าเว็บโรงพยาบาล (หรือ iframe)
- ข้อความ: “อัปเดตอัตโนมัติทุก 15 วินาที · ข้อมูลจากระบบคิวของโรงพยาบาล · หากไม่พบคิวของท่าน กรุณาสอบถามเจ้าหน้าที่”
- ช่องทาง: เว็บไซต์, LINE OA, เฟซบุ๊ก, ป้ายหน้าห้องบัตร, จอทีวี (ใช้ URL เดียวกันได้)

## 12. Roles & timeline สรุป

| ระยะ | เวลา | เจ้าภาพ | ผ่านเกณฑ์ |
|---|---|---|---|
| 0 เตรียม/access | 0.5–1 วัน | IT + dev | ได้ VPS/SSH, DNS, รายชื่อจุด |
| 1 ฐาน VPS | 1–2 วัน | ผู้ดูแล VPS | health 200, HTTPS |
| 2 เปิด cloud | 0.5–1 วัน | dev + VPS | board 404-first, portal ทำงาน |
| 3 เชื่อม 240 | 0.5 วัน | dev + IT | flow:sync ส่ง board สำเร็จ |
| 4 UAT | 1–2 วัน | เวชระเบียน + IT | checklist ครบ |
| 5 Go-live | 1 วัน | ประชาสัมพันธ์ + IT | ใช้งานจริง, ไม่มี 5xx |
| 6 ติดตาม | 7 วัน | IT | ไม่มี stale/incident |

รวมเวลาเตรียม ~4–6 วันทำการ ก่อนเปิดประชาชน

## 13. สิ่งที่ยังติด / ต้องตอบกลับ

1. Hostinger VPS public IP + SSH credential (user/key หรือ password) · OS/แผงควบคุม
2. `hn.pluakdaenghospital.cloud` DNS A record → IP ใด (ต้องเป็น Hostinger VPS เครื่องเดียวกับ cloud)
3. Google Authenticator ของ admin (สร้าง secret เองได้ด้วย `php artisan cloud:admin-totp`) + SMTP credential เฉพาะถ้าจะเปิด HN online
4. รายชื่อจุดบริการที่อนุมัติให้แสดง (มีเพียง REG ตอนนี้) + ผู้อนุมัติ PDPA
5. วัน/เวลาทดลองและ go-live
6. ต้องการให้ embed iframe ในเว็บไซต์/LINE หรือให้ประชาชนเปิดลิงก์โดยตรง

> เทคนิคการ deploy cloud เต็มรูปแบบ: [VPS_DEPLOYMENT_TH.md](VPS_DEPLOYMENT_TH.md) · งานเปิด HN ใน HIMPRO: [HIMPRO_REGISTRATION_TH.md](HIMPRO_REGISTRATION_TH.md)
