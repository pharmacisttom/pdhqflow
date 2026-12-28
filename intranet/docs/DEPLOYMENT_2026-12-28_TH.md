# PDH QFlow — บันทึกขึ้นระบบจริง 28 ธ.ค. 2569 (Hostinger VPS)

## สถานะ: LIVE

> **อัปเดต 10:30 น. — เปิดเขียนกลับ “ลงทะเบียนตรวจ” 254 แล้ว** (`HIMPRO_VISIT_WRITE_ENABLED=true` + `HIMPRO_QUEUE_WRITE_ENABLED=true`, allocator/codes/mapping ครบ, dry-run 254 rollback สำเร็จ) — ดู [VISIT_WRITE_ENABLED_2026-12-28_TH.md](VISIT_WRITE_ENABLED_2026-12-28_TH.md)

- **Patient portal:** <https://hn.pluakdaenghospital.cloud/>
- **กระดานคิวสาธารณะ:** <https://hn.pluakdaenghospital.cloud/#/board>
- **Cloud admin (Google Authenticator):** <https://hn.pluakdaenghospital.cloud/#/admin>
- **Health:** <https://hn.pluakdaenghospital.cloud/api/v1/health> → `{"ok":true,...}` (200)
- **API กระดานคิว:** <https://hn.pluakdaenghospital.cloud/api/v1/public/board> → 200 (`points=[REG]`; ช่วงแรก counts = 0)

## เครื่องที่ใช้

| รายการ | ค่า |
|---|---|
| VPS | `187.52.117.39` · `srv1902859.hstgr.cloud` · Hostinger (AS47583) |
| OS | Ubuntu 24.04.5 LTS |
| Web | Nginx 1.24.0 · PHP 8.4.26 FPM (`/run/php/php8.4-fpm.sock`) |
| DB | MySQL 8.0.46 · database `pdhqflow_cloud` · user `pdhqflow_cloud`@localhost |
| โค้ด | `/var/www/pdhqflow` (git clone `main` จาก <https://github.com/pharmacisttom/pdhqflow>) · app อยู่ `/var/www/pdhqflow/cloud` |
| ผู้ใช้ deploy | `deploy` (SSH key เฉพาะ; sudo NOPASSWD ชั่วคราว `/etc/sudoers.d/pdhqflow-deploy` ถูก**ลบแล้ว**หลัง deploy → `SUDO_REMOVED`) |
| DNS | `hn.pluakdaenghospital.cloud` A → `187.52.117.39` TTL 300 (Hostinger DNS) |
| TLS | Let's Encrypt ผ่าน `certbot --nginx -d hn.pluakdaenghospital.cloud` (auto-renew ตั้งแล้ว; `certbot renew --dry-run` ผ่าน) |
| Nginx site | `/etc/nginx/sites-available/pdhqflow-cloud` → symlink ใน sites-enabled |

## ขั้นตอนที่ทำจริง

1. SSH key (ed25519) ที่เครื่อง Admin ถูกเพิ่มใน `~/.ssh/authorized_keys` ของ `deploy`; เปิด sudo NOPASSWD ชั่วคราว
2. `git clone https://github.com/pharmacisttom/pdhqflow.git /var/www/pdhqflow` (branch `main`)
3. สร้าง DB/user MySQL: `pdhqflow_cloud` (รหัสผ่านสุ่มเก็บเฉพาะ `.env` บน VPS)
4. สร้าง `cloud/.env` production (APP_ENV=production, APP_DEBUG=false, APP_URL=https://hn..., DB, SYNC_SHARED_KEY, CLOUD_ADMIN_TOTP_SECRET, CLOUD_PUBLIC_ENABLED=true, CLOUD_SYNC_ENABLED=true, CLOUD_BOARD_ENABLED=true, CLOUD_OTP_MOCK=false)
5. `composer install --no-dev --optimize-autoloader`; `php artisan migrate --force` (6 ตาราง/ชุด migration: users/cache/jobs/bridge/registration/queue_boards + heartbeat)
6. สร้าง storage directories ที่ไม่มีใน git, `chown deploy:www-data`, `chmod g+rwX`, `setgid`; upload `public/ui` ที่ build จากเครื่อง Admin (ไฟล์ build นี้อยู่ใน `.gitignore`)
7. `config:cache`, `view:clear`; Nginx site + reload; Let's Encrypt certbot สำเร็จ
8. 240: ตั้ง `CLOUD_API_URL=https://hn...`, `CLOUD_PUBLIC_URL=https://hn...`, `SYNC_SHARED_KEY` ให้ตรงกับ `.env` บน VPS, `CLOUD_SYNC_ENABLED=true` → `config:clear` → `flow:sync` ครั้งแรก
9. Windows Task Scheduler: task **PDHQFlowFlowSync** ทุก 1 นาที → `D:\xampp\php\php.exe D:\xampp\htdocs\pdhqflow\intranet\artisan schedule:run` · รัน handheld test: Last Result 0, `last_sync=2026-12-28T09:55:42+07:00`, outbox_unacked=0
10. เพิ่ม heartbeat ของ board: `queue_boards.heartbeat` อัปเดตทุกครั้งที่ `/api/v1/sync/exchange` สำเร็จ; `stale` ใช้ heartbeat → `stale=false` หลัง `flow:sync` (แยกจาก `updated` = เวลาที่เนื้อหาการ์ดเปลี่ยน)

## ผลตรวจหลัง deploy (live)

- `GET /` = 200; `GET /ui/app.js` = 200 (432,017 bytes); `/api/v1/health` = 200
- Playwright กับเว็บจริง: landing โหลด, `#/board` แสดง REG · “ลงทะเบียน · ห้องบัตร ตึก OPD1”, `#/admin` แสดงฟอร์ม Google Authenticator, ไม่มี console error (ยกเว้น 403 ของ dashboard ที่ต้องมีอยู่ก่อน login) — ภาพ `evidence-v5/37-live-vps-home.png`, `38-live-vps-board.png`, `39-live-vps-admin-google-auth.png`
- Google Authenticator live probe: GET / → CSRF, POST `/api/v1/admin/login` ด้วยรหัส 6 หลัก → 200, GET `/api/v1/admin/dashboard` → 200 (และ 403 เมื่อไม่มี session)
- `GET /api/v1/public/board` = 200: facility 10832, hospital โรงพยาบาลปลวกแดง, date 2026-12-28, points=[REG], counts={waiting:0,called:0,serving:0,completed:0}, `stale=false`, `checked`= heartbeat
- 240 `flow:sync`: `sent` 2 ครั้งแรก (board + ... ), หลัง heartbeat fix → ส่งเฉพาะเมื่อ snapshot เปลี่ยน; `public_board.hash` เทียบโดยไม่รวม `generated_at`
- `service_points.public_board`: เปิดเฉพาะ REG; จุดอื่นไม่ได้เปิดอัตโนมัติ

## ค้าง / ต้องทำต่อ

- **SMTP:** ยังไม่ได้ตั้ง → พอร์ทัล HN ออนไลน์ยังส่ง OTP ไม่ได้ (`EMAIL_LIVE_SEND_ENABLED=false`, `MAIL_MAILER=log`); ต้องตั้ง SMTP ภายหลังถ้าจะเปิดใช้ HN online
- **Google Authenticator**: secret/OTP URI ส่งให้ Admin ทางแชทแล้ว (ไม่เก็บใน repo); ต้องเพิ่มในแอปก่อนเข้า `/#/admin`
- **Visit/queue 254:** ยังปิด (`HIMPRO_VISIT_WRITE_ENABLED=false`, `HIMPRO_QUEUE_WRITE_ENABLED=false`) — รับเข้าคิวยัง manual; HN→pt.pt เปิดอยู่
- **ราคา/ข้อมูลจริง:** ยังไม่มีคิวใน DB → board counts = 0; เมื่อมีการออกคิว/รับเข้าคิว รอบ `flow:sync` ถัดไปจะอัปเดต
- **ทดสอบกับคิวจริง**: ยังไม่ได้สร้างคิวทดสอบจริงบน 240; ต้อง UAT กับคิวแรกก่อนประกาศให้ประชาชนใช้
- **sudo ชั่วคราว:** ลบ `/etc/sudoers.d/pdhqflow-deploy` แล้ว (28 ธ.ค. 2569) — deploy ใช้ SSH key ตามปกติ ไม่มี sudo
- **Backup:** ควรตั้ง mysqldump รายวันของ `pdhqflow_cloud` + `qflow`; ยังไม่ได้ตั้งในรอบนี้
- **Playwright live error log:** ไม่มี error (402/403 expected admin ข้าม)

## ไฟล์/หลักฐาน

- `evidence-v5/37-live-vps-home.png`
- `evidence-v5/38-live-vps-board.png` (REG ว่าง — counts 0)
- `evidence-v5/39-live-vps-admin-google-auth.png`
- `evidence-v5/intranet-tests.txt` = `OK (56 tests, 865 assertions)`
- `evidence-v5/cloud-tests.txt` = `OK (19 tests, 127 assertions)`
- commit ล่าสุดขณะ deploy: `57257ad` (heartbeat) → ตามด้วย `dca6dd4` (fix hash) — VPS ควร pull ถึง `dca6dd4`

> Secrets (APP_KEY, DB_PASSWORD, SYNC_SHARED_KEY, CLOUD_ADMIN_TOTP_SECRET) อยู่ใน `/var/www/pdhqflow/cloud/.env` บน VPS และ local backup `.deploy-secrets.json` (ignored จาก git) — **ห้าม commit**
