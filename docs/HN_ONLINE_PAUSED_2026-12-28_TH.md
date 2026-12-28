# ปิดฟอร์ม HN online ชั่วคราว — 28 ธ.ค. 2569 (~10:45)

## สาเหตุ

หน้า “ลงทะเบียนผู้ป่วยใหม่” ต้องใช้อีเมล OTP แต่ยังไม่มี SMTP ที่ใช้งานได้จริง
- `EMAIL_LIVE_SEND_ENABLED=false`, `MAIL_MAILER=log` (ตั้งใจไว้ตั้งแต่ deploy แรก)
- ลองใช้ SMTP Gmail เดิมของ `pdhadr` (`pharmacisttom@gmail.com`): Google ปฏิเสธ
  `535 Username and Password not accepted` (ทดสอบจากทั้ง 240 และ VPS)
- ไม่พบ SMTP credential อื่นที่ใช้งานได้บน VPS

## สิ่งที่ทำ (ตามที่ผู้ใช้เลือก “ปิดฟอร์ม HN online ก่อน”)

- เพิ่ม config `flow.hn_online` จาก env `CLOUD_HN_ONLINE_ENABLED` (default true)
- เพิ่ม middleware `EnsureHnOnline` ครอบทุก endpoint ของฟอร์ม HN/คำขอ:
  `auth/email/otp`, `auth/email/verify`, `registrations`, `registrations/{id}/status`,
  `registrations/{id}/additional-information`, `patient/hn`, `patient/card`
  → ตอบ **503** พร้อมข้อความ “ระบบขอ HN ออนไลน์...ปิดให้บริการชั่วคราว”
- `auth/email/clear` ยังอนุญาตให้เรียกได้ เพื่อกลับหน้าหลักได้
- เพิ่ม `GET /api/v1/portal/config` → `{"hn_online":false}` (ไม่ต้อง auth)
- Frontend: ซ่อนปุ่ม “ลงทะเบียนผู้ป่วยใหม่”, “ค้นหา HN เดิม”, “ติดตามคำขอ”
  และแสดงข้อความแจ้ง “ระบบขอ HN ออนไลน์ปิดให้บริการชั่วคราว”
  พร้อมลิงก์กระดานคิว + วิธีติดตาม QR เดิม
- ตั้งบน VPS: `CLOUD_HN_ONLINE_ENABLED=false` + `php artisan config:cache`
- Build frontend ใหม่ + upload `public/ui`
- เพิ่ม test `test_hn_online_forms_can_be_closed_without_stopping_tracking_or_board`

## ผลตรวจ live

- `/` = 200, แสดงข้อความปิดฟอร์ม; ไม่มีปุ่ม “ลงทะเบียนผู้ป่วยใหม่”
- `GET /api/v1/portal/config` → `{"hn_online":false}`
- `POST /api/v1/auth/email/otp` → **503** (ปิดที่ API จริง ไม่ได้แค่ซ่อนปุ่ม)
- `/api/v1/health` = 200 · `/api/v1/public/board` = 200 · `#/board` เปิดได้
- screenshots: `evidence-v5/40-hn-online-closed.png`
- cloud tests: **20 tests / 137 assertions** ผ่าน
- commit `f8c813a`

## เปิดคืนเมื่อพร้อม

ต้องมี SMTP ที่ส่งจริง (เช่น Gmail App Password ใหม่ของบัญชีที่ต้องการใช้ส่ง + 2FA เปิดอยู่)

1. ตั้งบน VPS `cloud/.env`:
   - `MAIL_MAILER=smtp`
   - `MAIL_HOST=...`, `MAIL_PORT=587` (หรือ 465), `MAIL_USERNAME=...`, `MAIL_PASSWORD=...`
   - `MAIL_SCHEME=smtp` (ถ้าใช้ 587 STARTTLS; หากรหัสผ่านเป็น Gmail App Password ต้องสร้างใหม่)
   - `MAIL_FROM_ADDRESS=...` (ต้องเป็น address ที่ SMTP อนุญาตให้ใช้ส่ง)
   - `EMAIL_LIVE_SEND_ENABLED=true`
2. `php artisan config:cache`
3. ทดสอบส่ง: ขอ OTP ที่หน้าเว็บจริง หรือใช้ `Mail::raw` ทดสอบไปอีเมลผู้ดูแล
4. เมื่อได้เมลจริง: `CLOUD_HN_ONLINE_ENABLED=true` → `php artisan config:cache`
5. ตรวจหน้า `#/` ว่าปุ่มฟอร์ม HN กลับมา และทดสอบ OTP 1 รอบ

> หมายเหตุ: ตอนที่ปิด หน้า QR tracking (`/#/journey/<token>`) และกระดานคิว (`/#/board`) ยังทำงานปกติ; เฉพาะฟอร์มขอดำเนินการ HN/คำขอที่ปิด
