# PDH QFlow — นำขึ้น internet (VPS cloud) + เชื่อม intranet 240 ด้วย API

สถานะ 27 ธ.ค. 2569: **โค้ด/ค่าตั้งค่า/เอกสารพร้อมขึ้น VPS แล้ว** แต่ยังไม่ได้ deploy จริง
เพราะ (1) ยังไม่มี SSH credential ของ VPS ในเครื่องนี้ (ลอง `root@187.52.117.39` แล้วถูกปฏิเสธ publickey/password)
และ (2) ยังไม่มี DNS record ของ `hn.pluakdaenghospital.cloud` (ตรวจได้ NXDOMAIN; `pluakdaenghospital.cloud` ชี้ไป 187.52.117.39)

## ภาพรวม

```
มือถือผู้ป่วย ──HTTPS──► https://hn.pluakdaenghospital.cloud   (VPS: Laravel cloud + public/ui)
                                   ▲  projections (เลขคิว/สถานะ/คิว HIS ตาม token)
                                   │  POST /api/v1/sync/exchange  (HMAC-SHA256, JSON)
                          intranet 240 (Laravel + public/ui + MySQL qflow)
                                   ├─ อ่าน HIMPRO 251 (pt.pt / pt.ptclass) แบบ read-only
                                   └─ outbox: HN request / queue snapshot / HN result
```

- ผู้ป่วยเช็คคิวจาก QR บนใบนำทาง → `https://hn.pluakdaenghospital.cloud/#/journey/{token}` (cloud UI เดิม + เพิ่มแสดงคิว HIS)
- ถ้ายังไม่ตั้ง `CLOUD_API_URL` ระบบจะใช้หน้า `…/intranet/public/track/{token}` ในเครื่องแทน (เฉพาะ localhost)
- ผู้ขอ HN: cloud เก็บคำขอ + ส่ง OTP ทางอีเมล → intranet ดึงด้วย `flow:sync` → เจ้าหน้าที่ตรวจ 251 + อนุมัติ → ผลกลับ cloud → ผู้ขอเห็นสถานะ/HN
- Cloud ไม่ต่อ HIS โดยตรง; ไม่เปิด MySQL/แอป 240 สู่อินเทอร์เน็ต

## 1. DNS (ต้องทำก่อน)

สร้าง A record: `hn.pluakdaenghospital.cloud` → `187.52.117.39` (ค่าเดียวกับ `pluakdaenghospital.cloud`)
ตรวจ: `dig +short hn.pluakdaenghospital.cloud`

## 2. เตรียม VPS (Ubuntu + Nginx + PHP-FPM)

ตัวอย่าง (ตรวจเวอร์ชัน PHP ที่มีในเครื่องก่อน — เครื่องเดียวกันมี php8.4-fpm):

```bash
sudo apt update
sudo apt install -y nginx mysql-server php8.4-fpm php8.4-cli php8.4-mysql php8.4-mbstring php8.4-xml php8.4-curl php8.4-zip php8.4-gd composer certbot python3-certbot-nginx
sudo mkdir -p /var/www/pdhqflow/cloud
sudo chown -R $USER:www-data /var/www/pdhqflow
```

อัปโหลดเฉพาะโฟลเดอร์ `cloud/` (ไม่รวม `.env`, `vendor`, `node_modules`, `storage/logs/*`, `database/*.sqlite`):
เช่น `rsync -av --exclude .env --exclude vendor --exclude node_modules --exclude 'storage/logs/*' --exclude '*.sqlite' ./cloud/ <user>@187.52.117.39:/var/www/pdhqflow/cloud/`

บน VPS:

```bash
cd /var/www/pdhqflow/cloud
composer install --no-dev --optimize-autoloader
cp deploy/target.env.example .env
php artisan key:generate          # ครั้งแรกเท่านั้น (ห้าม regenerate ถ้ามีข้อมูลจริงแล้ว)
# แก้ .env: DB_*, SYNC_SHARED_KEY, CLOUD_ADMIN_KEY, MAIL_* (ดูข้อ 3)
php artisan migrate --force       # สร้างตาราง cloud (registration_*, outbox/inbox/projections …)
php artisan config:cache && php artisan route:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

### MySQL

```sql
CREATE DATABASE pdhhn_cloud_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'pdhqflow_cloud'@'localhost' IDENTIFIED BY 'รหัสผ่านที่คาดเดายาก';
GRANT ALL PRIVILEGES ON pdhhn_cloud_db.* TO 'pdhqflow_cloud'@'localhost';
FLUSH PRIVILEGES;
```

### Nginx + HTTPS

```bash
sudo cp deploy/nginx-pdhqflow.conf /etc/nginx/sites-available/pdhqflow-cloud
sudo ln -s /etc/nginx/sites-available/pdhqflow-cloud /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d hn.pluakdaenghospital.cloud
```

- ปรับ `fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;` ให้ตรง PHP-FPM ของเครื่อง
- Nginx ปฏิเสธไฟล์ `.env/.git/*.sqlite/*.md` และปิด `/storage/`; `public/` เท่านั้นคือ document root
- ตรวจ: `curl -s https://hn.pluakdaenghospital.cloud/api/v1/health` → `{"ok":true,...}`

## 3. `.env` ของ cloud (จาก `cloud/deploy/target.env.example`)

ค่าที่ต้องกำหนดเอง:

| คีย์ | ค่า |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://hn.pluakdaenghospital.cloud` |
| `CLOUD_PUBLIC_ENABLED` | `true` → เปิด route ทั้งหมด (ถ้า false จะได้ 503 ทุก path) |
| `CLOUD_SYNC_ENABLED` | `true` → เปิด `/api/v1/sync/exchange` |
| `SYNC_SHARED_KEY` | สุ่ม ≥32 ตัวอักษร (`php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`) ใช้ค่าเดียวกับ intranet |
| `CLOUD_ADMIN_KEY` | กุญแจแดชบอร์ดผู้ดูแล `/api/v1/admin/dashboard` (คนละค่ากับ SYNC) |
| `CLOUD_OTP_MOCK` | **false** — ไม่คืนรหัส OTP ใน API |
| `EMAIL_LIVE_SEND_ENABLED` | `true` + `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT=587`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME=smtp`, `MAIL_FROM_ADDRESS` |
| `SESSION_SECURE_COOKIE` | `true` (HTTPS) |

AppServiceProvider จะไม่ยอม boot นอก local/testing ถ้า: `CLOUD_PUBLIC_ENABLED` ไม่ใช่ true, `APP_DEBUG=true`, ใช้ sqlite, `APP_URL` ไม่ใช่ https หรือ `SYNC_SHARED_KEY` สั้นกว่า 32 ตัว

> OTP: local/testing ยังคืน `mockCode` ให้ทดสอบ; บน VPS `CLOUD_OTP_MOCK=false` → ส่งรหัส 6 หลักทางอีเมลจริง (SMTP) และไม่คืนรหัสใน response · ต้องตั้ง SMTP ให้ถูกก่อน ผู้ขอจะขอ OTP ไม่ได้ถ้าส่งเมลไม่สำเร็จ (503)

## 4. ตั้งค่า intranet 240 ให้ชี้ VPS

แก้ `intranet/.env` (ดู `intranet/deploy/target.env.example` ถ้าย้ายขึ้นเซิร์ฟเวอร์ 240 จริง):

```
CLOUD_API_URL=https://hn.pluakdaenghospital.cloud
CLOUD_PUBLIC_URL=https://hn.pluakdaenghospital.cloud
SYNC_SHARED_KEY=<ค่าเดียวกับ VPS>
CLOUD_SYNC_ENABLED=true
```

- `CLOUD_API_URL` ทำให้ QR บนใบนำทางชี้ไป cloud (`…/#/journey/{token}`) — ใบที่พิมพ์ก่อนหน้ายังใช้ลิงก์ intranet track เดิมได้ (ถ้าเครื่องนั้นเข้า localhost ได้) จึงควรพิมพ์ใหม่หลังตั้งค่า
- `flow:sync` ใช้ `SYNC_SHARED_KEY` เซ็นต์ request (`X-Signature: HMAC-SHA256("request\n"+body)`) → response ผูก nonce; ถ้า URL ไม่ใช่ https และไม่ใช่ localhost จะปฏิเสธ
- หลังแก้: `php intranet/artisan config:clear` แล้ว `php intranet/artisan flow:sync` → ควรได้ JSON `{"pending":...,"sent":...,"received":...,"last":...}`
- ตั้งเวลาทุกนาที (Windows Task Scheduler บน 240): Program `D:\xampp\php\php.exe`, Arguments `D:\xampp\htdocs\pdhqflow\intranet\artisan schedule:run` ทุก 1 นาที
  (หรือรัน `php intranet/artisan schedule:work` ทิ้งไว้) · cron บน Linux: `* * * * * php /path/intranet/artisan schedule:run`
- ตรวจว่า `flow.sync_enabled=true` แล้ว scheduler จะลงทะเบียน `flow:sync` รายนาที (ไม่ลงทะเบียนถ้า false)
- ระหว่างที่ยังไม่เปิด VPS ให้ `CLOUD_SYNC_ENABLED=false` เหมือนเดิม — ระบบจองคิว/อ่าน 251/หน้า track ในเครื่องทำงานปกติ

## 5. ลำดับทดสอบเมื่อ VPS ออนไลน์

1. `curl https://hn.pluakdaenghospital.cloud/api/v1/health` → ok
2. เปิด `https://hn.pluakdaenghospital.cloud` → หน้า patient portal (ไม่ใช่ 503)
3. ขอ OTP ด้วยอีเมลจริง → ตรวจว่ามีเมลเข้า + `/api/v1/auth/email/verify` ผ่าน (ไม่ต้องมี mockCode)
4. กรอกคำขอ HN ใหม่ → สถานะ submitted → รัน `php intranet/artisan flow:sync` → เปิด intranet **คำขอ HN ออนไลน์** เห็นคำขอ
5. เปิดคำขอ: ระบบค้น `pt.pt` 251 ด้วยเลขเอกสาร+วันเกิดให้ (candidate) · เลือก **ใช้ HN นี้** → อนุมัติ · ถ้าไม่พบ HN: กรอกเหตุผล ติ๊กยืนยัน แล้วกด **เปิด HN ใหม่ใน HIMPRO + อนุมัติ** (ระบบออก HN จาก `hosdata.docno` และ insert `pt.pt` ให้ ดูข้อ 5.1)
6. `flow:sync` อีกครั้ง → cloud สถานะ approved → ผู้ขอกดตรวจสอบเห็น HN
7. จองคิวใน intranet (เช่น HN จริง + REG/28-12-2026) → `flow:sync` → เปิด QR (cloud URL) → เห็นเลขคิว/สถานะ/คิว HIS
8. รับเข้าคิว/เรียกคิว → `flow:sync` → หน้าจอผู้ป่วยอัปเดต

## 6. ความปลอดภัย / ข้อควรระวัง

- เก็บ `SYNC_SHARED_KEY`, `CLOUD_ADMIN_KEY`, `APP_KEY`, DB password, SMTP password ใน `.env` เท่านั้น (ไม่เข้า git; ไฟล์ `.env` ถูก ignore)
- Cloud ไม่มี endpoint แก้ข้อมูลคิว/ผู้ป่วย — มีแค่ public journey (ต้องมี token), registration (OTP), health, admin dashboard (key) และ sync exchange (HMAC)
- Token QR = สุ่ม 64 hex; เก็บเฉพาะ SHA-256; revoke/หมดอายุ → 404. aggregate ของ event คือ journey UUID ไม่มีชื่อ/HN
- `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS เท่านั้น; จำกัด rate limit ที่มีอยู่ (throttle)
- สำรอง DB cloud (`mysqldump pdhhn_cloud_db`) และ 240 qflow เป็นประจำ; ทดสอบ restore ก่อนเปิดจริง
- เปิดเขียน 254 เฉพาะ **HN/patient** (`HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true`) — ยังไม่เปิด visit/queue (`HIMPRO_VISIT_WRITE_ENABLED` / `HIMPRO_QUEUE_WRITE_ENABLED` = false) จึงยังรับเข้าคิวแบบแมนนวล
- เมื่อมี SSH credential/DNS แล้ว ผมสามารถ deploy ตามเอกสารนี้ต่อได้ (หรือผู้ดูแล VPS รันตามข้อ 2–4)

## 5.1 เปิด HN ใหม่ใน HIMPRO 254 (pt.pt) — v5.2

ทำตามวิธีของ HIMPRO (`pt.NewHNV2`): จองลำดับด้วย `GET_LOCK('NEWHN',5)` → อ่าน/เพิ่ม `hosdata.docno` (code `HN`, year ปีปัจจุบัน, `no` + 1, เติมศูนย์ตาม `width`) → `INSERT pt.pt` → commit ใน transaction เดียวกัน

คอลัมน์ที่เขียน: `regdate, hn, cardid` (รูปแบบมีขีด `1-1002-00300-40-1`), `pttitle/ptfname/ptlname` แยกจากชื่อในคำขอ, `ptsex` SX1/SX2 ตามคำนำหน้า, `ptdob`, `ptdobtrust=AGETY1`, `married=MA1`, `ptnation=99`, `ptrace=99`, `religion=RL1`, `pcucode` (10832), `typeHn=HNTY1`, `timereg`, `user_update/carduser`, `updatedate/date_update`, `passport` (กรณีไม่ใช่บัตร/id), `encrypted=0, sendamp=0, sendpro=0`

- สวิตช์: `HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true` · **อย่าเปิด** `HIMPRO_VISIT_WRITE_ENABLED` / `HIMPRO_QUEUE_WRITE_ENABLED` จนกว่าจะยืนยัน 7 ข้อใน `BOOKING_WORKFLOW.md` ข้อ 7
- credential 254: โปรไฟล์ `pdhtime` ใช้ `HIS_APPOINTMENT_DB_*` จาก `pdhtime/.env` (fallback เมื่อไม่มี `HIS_MAIN_*`) · dedicated ตั้ง `HIS_MAIN_HOST=192.168.111.254`, `HIS_MAIN_USERNAME`, `HIS_MAIN_PASSWORD` ใน `intranet/.env`
- ทุกครั้งที่ออก HN จะมี `himpro_write_log.operation = hn_register` แบบ idempotent ต่อ `review + version` — ถ้า result เป็น ambiguous: ตรวจใน HIMPRO ว่าระบบออก HN หรือยัง, รอ 251 sync แล้วใช้ candidate / ตรวจสอบกับเวชระเบียน ก่อนกดอนุมัติซ้ำ
- ระบบเขียนเฉพาะ `pt.pt` (+ เลขลำดับ `hosdata.docno`) — **ไม่เขียน `pcu.person`** และไม่สร้างสิทธิ์ `pt.ptclass` (ยังไม่เปิด visit) · ข้อมูลที่ไม่มีในฟอร์มออนไลน์ (ที่อยู่/โทร/อาชีพ) ปล่อยว่างให้เวชระเบียนเติมภายหลัง
- ทดสอบ dry-run กับ 254 จริงแล้ว (transaction + rollback): ได้เลขถัดไป `0598726`, ชื่อไทยอ่านกลับถูกต้อง, `docno.no=598725` และจำนวน/pt.pt ไม่เปลี่ยน — ดู `evidence-v5/hn-254-dryrun.txt`
- ก่อนเปิดใช้ครั้งแรก/หลังเปลี่ยน credential: `php tools/dryrun_hn_register.php` (ใช้ข้อมูลสมมติและ **rollback** ทุกครั้ง; ต้องมี `HIMPRO_WRITE_ENABLED` + `HIMPRO_PATIENT_WRITE_ENABLED` = true) → ต้องได้ `unchanged=YES`

## 5.2 กระดานคิวสาธารณะ (v5.3) — แผนขึ้น Hostinger VPS

รายละเอียดแผน/checklist/rollback/PDPA อยู่ใน [HOSTINGER_VPS_GO_LIVE_PLAN_TH.md](HOSTINGER_VPS_GO_LIVE_PLAN_TH.md)

- URL: `https://hn.pluakdaenghospital.cloud/#/board` (`/board` redirect มาที่นี่)
- แสดงเฉพาะจุดบริการที่ `service_points.public_board = true` (ค่าเริ่มต้น false; REG เปิดแล้ว) · **ไม่แสดงชื่อ/HN/token**
- ข้อมูล: กำลังเรียก · กำลังให้บริการ · รายการคิวที่รอ · จำนวนคิว · จำนวนเสร็จสิ้นวันนี้ (+ คิว HIS ถ้ามี) · refresh 15 วินาที
- ตั้งค่า: VPS `.env` `CLOUD_BOARD_ENABLED=true` (สวิตช์ปิดกระดานคิวอย่างเดียว โดยพอร์ทัล HN ยังใช้ได้); 240 ตั้ง `CLOUD_SYNC_ENABLED=true` + `CLOUD_API_URL`
- ทุกนาที `flow:sync` จะ build snapshot (`PublicQueueBoard`) → emit `PUBLIC_QUEUE_BOARD_UPDATED` → cloud เก็บ `queue_boards` → `GET /api/v1/public/board`
- ตรวจ: `curl https://hn…/api/v1/public/board` → `board.points[].called/serving/waiting` · `stale=false`; ถ้ายังไม่มี snapshot = 404
- ตั้งจุดที่แสดง: intranet → จัดการจุดบริการ → “แสดงจุดนี้บนกระดานคิวสาธารณะ (ไม่แสดงชื่อ/HN)”
- Rollback เร็ว: `CLOUD_BOARD_ENABLED=false` → `php artisan config:cache` (board 503, cloud อื่นทำงานต่อ)
- เทสต์: cloud 16/116 · intranet 52/838 · หลักฐาน UI `evidence-v5/35…36-public-queue-board-*.png`

## 5.3 Login หลังอัปเดต v5.4

- **Cloud admin** `/#/admin`: ใช้ **Google Authenticator** — สร้าง secret ด้วย `php artisan cloud:admin-totp` → ใส่ `CLOUD_ADMIN_TOTP_SECRET=` ใน cloud `.env` → `php artisan config:cache` → สแกน/เพิ่ม setup key ในแอป Google Authenticator → กรอกรหัส 6 หลักที่ `/#/admin`
  - `CLOUD_ADMIN_SESSION_MINUTES=480` (ค่าเริ่มต้น 8 ชม.) · กันใช้รหัสซ้ำ · `POST /api/v1/admin/login`, `admin/logout`
  - `CLOUD_ADMIN_KEY` ไม่ต้องตั้ง — ถ้าตั้งไว้จะใช้เป็น header `X-Cloud-Admin-Key` สำหรับ script เท่านั้น
- **Intranet**: ใช้บัญชี **HIMPRO** จาก 251 `hosdata.user` (`userlogin` + `npass` = SHA-224 hex; เช็ค `status`/`expire`) · ครั้งแรกจะสร้าง `staff_accounts` ให้ (`master=1` → admin, อื่น ๆ → operator; admin ไปกำหนด point/สิทธิ์เพิ่มได้) · บัญชี QFlow local เดิมที่ไม่มีใน HIMPRO (เช่น `phartom`) ยังใช้รหัสเดิมได้
- ถ้าล็อกอิน HIMPRO ไม่ผ่านให้ตรวจ: username ตัวพิมพ์เล็ก/ใหญ่, รหัสผ่านเดียวกับ HIMPRO, `status=PASS1/PASS2`, `expire` ไม่หมดอายุ, และ 251 reachable จาก 240
- **QR ผู้ป่วย**: ใช้ได้เฉพาะวันนัดจนถึง 23:59:59 น. — `expiresFor(date)=endOfDay(date)` + `/api/v1/track`, `/api/v1/public/journey` ตรวจ `date == วันนี้` · ไม่มีช่องกรอกรหัส/HN
- **SMTP** ยังจำเป็นเฉพาะ OTP ของพอร์ทัล HN ออนไลน์ (ไม่เกี่ยวกับ admin login)
- รายละเอียดทุกหน้า/เส้นทาง: [CURRENT_FLOW_AND_PAGE_AUDIT_TH.md](CURRENT_FLOW_AND_PAGE_AUDIT_TH.md)

## 7. ไฟล์ที่เกี่ยวข้อง

| ไฟล์ | หน้าที่ |
|---|---|
| `cloud/deploy/target.env.example` | env ผลิตจริงของ cloud (public, sync, SMTP) |
| `intranet/deploy/target.env.example` | env ผลิตจริงของ intranet 240 (รวม CLOUD_API_URL, SYNC key) |
| `cloud/deploy/nginx-pdhqflow.conf` | Nginx + TLS sample สำหรับ `hn.pluakdaenghospital.cloud` |
| `cloud/config/flow.php` | `public`, `sync_enabled`, `otp_mock`, `email_live`, `key`, `admin_key` |
| `intranet/config/flow.php` | `cloud_url`, `cloud_public`, `sync_enabled`, `key`, `track` |
| `intranet/app/Services/Bus.php` | HTTPS + HMAC sync ไป `/api/v1/sync/exchange` |
| `intranet/app/Services/HimRegistrationReview.php` | ตรวจ/อนุมัติคำขอ HN + ค้น 251 (live) |
| `intranet/resources/views/track.blade.php` | หน้า track สาธารณะในเครื่อง (fallback เมื่อไม่มี CLOUD_API_URL) |
| `intranet/app/Services/PublicQueueBoard.php` | สร้าง snapshot คิวสาธารณะจากจุดที่ opt-in + emit เมื่อเปลี่ยน |
| `cloud/app/Http/Controllers/PublicBoardController.php` | `GET /api/v1/public/board` |
| `cloud/frontend/cloud.tsx` | หน้า `#/board` (PublicBoard) |
| `docs/HOSTINGER_VPS_GO_LIVE_PLAN_TH.md` | แผนขึ้น Hostinger VPS + checklist + rollback |
