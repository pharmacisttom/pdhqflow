# เพิ่มเมนู “คู่มือการใช้งานระบบ” + PDF — 28 ธ.ค. 2569 (~14:25)

## สิ่งที่เพิ่ม

- Sidebar (intranet 240) มีเมนู **“คู่มือการใช้งานระบบ”** (ไอคอน BookOpen) ระหว่าง “ประวัติการจัดการคิว” และ “บัญชีผู้ใช้”
- Route: `#/manual` → หน้า `Manual` (ทุกบทบาทที่เข้า intranet ได้; ไม่ใช่ admin-only)
- หน้า `/manual` มี 10 หัวข้อแบบการ์ด 2 คอลัมน์บนจอ:
  01 เข้าสู่ระบบและภาพรวม
  02 จองคิวนัดล่วงหน้า
  03 ใบนำทางผู้ป่วย A5 และ QR
  04 รับเข้าคิวในวันนัด (เขียน HIMPRO 254)
  05 ควบคุมคิวและจอแสดงคิว
  06 กระดานคิวสาธารณะ
  07 จุดบริการ/ช่วงเวลา
  08 คำขอ HN ออนไลน์และการซิงก์
  09 รายงาน/ประวัติ/บัญชี
  10 ปัญหาที่พบบ่อยและความปลอดภัย
- ปุ่ม **ดาวน์โหลดคู่มือ (PDF)** ที่ส่วนหัวหน้า:
  - URL static: `./manual/PDHQFlow-User-Manual-TH.pdf` (จากหน้าเว็บ)
  - ไฟล์: `intranet/public/manual/PDHQFlow-User-Manual-TH.pdf`
  - สำเนา: `docs/PDHQFlow-User-Manual-TH.pdf`
- PDF สร้างจากหน้าคู่มือเดียวกันด้วย Playwright `page.pdf()` — A4, 3 หน้า, 226,980 bytes, 595×841.9 pt/หน้า
- PDF ไม่มีข้อมูลผู้ป่วย (คู่มือทั่วไป), แสดงหัวข้อ/ขั้นตอนครบ 10 ข้อ

## ไฟล์ที่แก้

- `intranet/frontend/staff.tsx` — เพิ่ม import `BookOpen, Download`, component `Manual`, link `/manual`, content branch และ exclude `/manual` จากการโหลด board
- `intranet/frontend/staff.css` — style `.sf-manual*` (hero, cards, download, responsive) + print card rules
- `prototype/verify_manual.mjs` — Playwright ตรวจ sidebar/page + generate PDF (อ่าน credential จาก env `QFLOW_LAYOUT_USER`/`QFLOW_LAYOUT_PASSWORD`)

## ตรวจสอบ (Playwright กับ 240 จริง, บัญชี admin ชั่วคราว)

- sidebar link “คู่มือการใช้งานระบบ” = 1 รายการ, คลิกแล้วเข้า `#/manual` ได้
- หน้า manual: `h2` = “คู่มือการใช้งานระบบ PDH QFlow”, `.sf-manual-card` = 10 การ์ด
- `download` href = `./manual/PDHQFlow-User-Manual-TH.pdf`
- fetch URL → 200 `application/pdf`, length = 226,980 ตรงกับไฟล์
- PDF = 3 หน้า A4; ไม่มี console error
- ภาพหลักฐาน: `evidence-v5/44-manual-page.png`, `44b-manual-print-preview.png`
- บัญชี `manualtest` ถูกลบหลังทดสอบ; staff_accounts เหลือ 1 (phartom)

## วิธีอัปเดตคู่มือในอนาคต

1. แก้เนื้อหาใน `Manual` (`intranet/frontend/staff.tsx`)
2. `cd intranet/frontend && npm run build` แล้ว copy `dist/*` → `intranet/public/ui`
3. สร้าง temp admin + รัน `QFLOW_LAYOUT_USER=... QFLOW_LAYOUT_PASSWORD=... node prototype/verify_manual.mjs` (สร้าง PDF ใหม่ + ตรวจ)
4. ลบ temp admin; commit `staff.tsx`, `staff.css`, `public/manual/PDHQFlow-User-Manual-TH.pdf`, `docs/PDHQFlow-User-Manual-TH.pdf`

## หมายเหตุ

- หน้า `/manual` ต้อง login (อยู่ใน shell intranet) — PDF static เข้าถึงได้จาก URL ของไฟล์
- เนื้อหาอัปเดตตามสถานะปัจจุบัน: 254 visit write เปิดแล้ว, HN online ยังปิดรอ SMTP, วันที่ผู้ป่วยแสดง พ.ศ., ใบนำทาง A5 1 หน้า
- build ใหม่: app.js 472,054 bytes · app.css 26,803 bytes
