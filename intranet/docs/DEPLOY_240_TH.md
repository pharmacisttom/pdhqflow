# ติดตั้ง PDH QFlow Intranet บน Server 240

ชุดนี้ใช้ Laravel 12, PHP 8.2 ขึ้นไป, MySQL 8 และ Apache ของ XAMPP ใช้ฐาน qflow แยกจาก HIMPRO รองรับ frontend ที่ build แล้ว ชุดติดตั้งไม่มี .env, ฐาน SQLite หรือข้อมูลผู้ป่วย

## ไฟล์ในชุด

- โฟลเดอร์ `intranet/` = โค้ด runtime + `vendor` (composer --no-dev) + `public/ui` (frontend build แล้ว) + `public/manual/PDHQFlow-User-Manual-TH.pdf`
- `.env.example` = template (ไม่มี secret) · `deploy/apache-240.conf.example` · `public/.htaccess` สำหรับ Apache 240
- `SHA256SUMS.txt` = checksum ทุกไฟล์ในชุด · ห้ามนำ `.env` หรือโฟลเดอร์ `storage` ของเครื่องพัฒนาขึ้นไป

## อัปโหลดจากเครื่องพัฒนา → 240 ด้วย WinSCP

1. **สำรองก่อน:** คัดลอกโฟลเดอร์ `D:\apps\pdhqflow\intranet` เดิม (ถ้ามี) และ backup ฐาน `qflow` ด้วย mysqldump; เก็บ `.env` เดิมไว้
2. เปิด WinSCP → New Session → File protocol **SFTP** (หรือ FTP ตามที่ผู้ดูแลเปิด) · Host `192.168.111.240` (ยืนยันกับผู้ดูแล) · User/Password ของบัญชี deploy · port 22
3. ใน WinSCP แผง Local ไปที่ `D:\xampp\htdocs\pdhqflow\releases\` → เปิดโฟลเดอร์ `pdhqflow-intranet-240-<timestamp>\` 
4. แผง Remote ไปที่ `D:\apps\pdhqflow\` → สร้างโฟลเดอร์ `releases\pdhqflow-intranet-240-<timestamp>` (ถ้าต้องการเก็บของเดิม) 
5. ลาก **เฉพาะโฟลเดอร์ `intranet` จาก stage** ขึ้นไปที่ `D:\apps\pdhqflow\` (หรือ upload ZIP แล้วแตกที่ 240) — อย่าใช้ Synchronize แบบ Delete; `.env` เดิมจะไม่ถูกเขียนทับเพราะชุดไม่มี `.env`
6. ถ้าเคยมี `public/ui` เดิม ให้ลบ/rename `public\ui` เดิมก่อน แล้ว upload ใหม่ (หรือเขียนทับ) เพื่อกันไฟล์ asset เก่าค้าง; **อย่าแตะ `storage` และ `.env` เดิม**
7. ตรวจ checksum ได้จาก PowerShell บนเครื่องนี้: `Get-FileHash .\releases\pdhqflow-intranet-240-<timestamp>.zip -Algorithm SHA256` เทียบกับไฟล์ `.zip.sha256` ที่คู่กัน
8. ถ้าเป็นการติดตั้งใหม่: คัดลอก `intranet\.env.example` → `intranet\.env` แล้วกรอกค่าจริง (DB/HIS/APP_KEY) · ถ้าเป็นเครื่องเดิม: แก้ `.env` เดิมเท่าที่จำเป็น
9. หลัง upload เปิด PowerShell บน 240 (หรือ Remote Command ของ WinSCP) แล้วรันคำสั่งในหัวข้อ “คำสั่งบน 240” ด้านล่าง

### ค่าเริ่มต้นที่ปลอดภัยของ template

- `HIMPRO_WRITE_ENABLED=false`, `HIMPRO_PATIENT_WRITE_ENABLED=false`, `HIMPRO_VISIT_WRITE_ENABLED=false`, `HIMPRO_QUEUE_WRITE_ENABLED=false`, `CLOUD_SYNC_ENABLED=false`
- ห้ามเปิด write-back 254 / sync จนกว่า UAT และค่าที่ตกลงกับ HIMPRO ครบ — ถ้าต้องทำ behavior เดียวกับเครื่องพัฒนา (28 ธ.ค. 2569) ให้คัดลอกค่า `HIMPRO_ALLOCATOR`, `HIMPRO_CODE_*`, `HIMPRO_WRITE_DEFAULTS`, `HIMPRO_CODE_*` จาก `.env` ที่ผ่าน UAT แล้ว **โดยไม่คัดลอก secret ข้ามเครื่อง**

## ตรวจรับหลัง deploy: เมนู “คู่มือการใช้งานระบบ” และ PDF

หลัง deploy สำเร็จ ตรวจ `http://<host>/pdhqflow/intranet/public/#/manual` → เห็นเมนู “คู่มือการใช้งานระบบ” และปุ่มดาวน์โหลด PDF (`./manual/PDHQFlow-User-Manual-TH.pdf`) — ไฟล์ถูกคัดลอกมาใน `public/manual` ของชุดนี้แล้ว

## เตรียมเครื่อง

1. สำรองระบบเดิมและฐาน qflow ก่อนอัปเดต หากมีระบบใช้งานอยู่ให้ตรวจรุ่นและ migration ปัจจุบันก่อน ห้ามนำ SQL รุ่น lab มา import ทับ
2. แตกไฟล์ในโฟลเดอร์แอป เช่น D:\apps\pdhqflow\intranet เก็บนอก htdocs ให้สิทธิ์อ่านโค้ดแก่ Apache และให้สิทธิ์เขียนเฉพาะ storage และ bootstrap/cache แก่บัญชีบริการ
3. ตรวจ D:\xampp\php\php.exe -v และ php -m ต้องมี pdo_mysql, openssl, mbstring, curl, fileinfo, intl, xml และ zip ตรวจ Apache เปิด rewrite_module และ headers_module
4. คัดลอก deploy/target.env.example เป็น .env ในโฟลเดอร์ intranet ตั้ง DB_HOST, DB_PORT, DB_DATABASE=qflow, DB_USERNAME และ DB_PASSWORD ด้วยบัญชีเฉพาะ qflow ตั้ง HIS_PCUCODE และ HIMPRO_READ_* ของบัญชี SELECT บน 251 ตามที่โรงพยาบาลกำหนด ห้ามนำไฟล์ .env ของเครื่องพัฒนาขึ้นไป
5. กำหนด APP_URL และ QFLOW_TRACK_URL ตามชื่อ HTTPS ที่ใช้งานจริง ตั้ง APP_KEY ใหม่ด้วย php artisan key:generate เฉพาะการติดตั้งใหม่ หากมีข้อมูลเดิมต้องใช้ APP_KEY เดิมที่เข้ารหัสข้อมูลนั้น เก็บกุญแจในที่ปลอดภัย
6. เริ่มด้วย HIMPRO_WRITE_ENABLED, HIMPRO_PATIENT_WRITE_ENABLED, HIMPRO_VISIT_WRITE_ENABLED, HIMPRO_QUEUE_WRITE_ENABLED และ CLOUD_SYNC_ENABLED เป็น false ค่า QFLOW_INTRANET_ENABLED=true ใช้ร่วมกับ HIMPRO_READ_ENABLED=true และ APP_DEBUG=false

## คำสั่งบน 240

เปิด PowerShell ในโฟลเดอร์ intranet และใช้ PHP ของ XAMPP

    D:\xampp\php\php.exe artisan package:discover --ansi
    D:\xampp\php\php.exe artisan config:clear
    D:\xampp\php\php.exe artisan migrate:status
    D:\xampp\php\php.exe artisan migrate --force
    D:\xampp\php\php.exe artisan staff:init
    D:\xampp\php\php.exe artisan config:cache
    D:\xampp\php\php.exe artisan view:cache

migrate ใช้หลังสำรองและอนุมัติการเปลี่ยน schema แล้วเท่านั้น staff:init ใช้เมื่อยังไม่มีบัญชีเจ้าหน้าที่ ระบบถามชื่อและรหัสผ่านแบบซ่อนข้อความ ห้ามใช้ db:seed กับฐานจริง

## Apache และเครือข่าย

ใช้ deploy/apache-240.conf.example เป็นตัวอย่าง Alias ชี้เฉพาะ public ปรับ path และวงเครือข่ายให้ตรงเครื่องจริง เปิด TLS ของโรงพยาบาลก่อนใช้ SESSION_SECURE_COOKIE=true ตรวจ httpd -t แล้วจึง reload Apache ตามขั้นตอนผู้ดูแล ห้ามเปิด MySQL หรือโฟลเดอร์แอปทั้งหมดสู่ภายนอก

## ตรวจรับ

เข้าสู่ระบบ เพิ่มจุดบริการและช่วงเวลาจริง เลือกห้องและคลินิกจาก HIMPRO ตรวจการค้นหา HN ตามสิทธิ์เจ้าหน้าที่ ตรวจออกคิวและพิมพ์ A5 ด้วยกระบวนการ UAT ที่โรงพยาบาลอนุมัติ ตรวจบันทึก audit และสำรองฐานก่อนเปิดใช้เต็มรูปแบบ

การส่ง VPS ต้องมีปลายทาง HTTPS และ SYNC_SHARED_KEY ตรงกันทั้งสองฝั่ง ตั้ง CLOUD_API_URL, CLOUD_PUBLIC_URL และ CLOUD_SYNC_ENABLED=true เมื่อ Cloud พร้อม จัด Windows Task Scheduler ให้รัน php artisan schedule:run ทุกนาทีด้วยบัญชีบริการที่มีสิทธิ์จำกัด ตรวจ flow:sync และสถานะ outbox หลังเปิดใช้

การเขียน HIMPRO 254 ต้องยืนยัน allocator รหัสสถานะ ค่าเริ่มต้น และกระบวนการกระทบยอดกับเจ้าของ HIS ก่อนเปิดแต่ละ flag การติดตั้งนี้ยังไม่กำหนดค่าดังกล่าว

## ย้อนกลับ

หยุดงานซิงก์และปิดรับรายการ เก็บสำรองฐานและ APP_KEY ก่อนสลับกลับรุ่นก่อนหน้า ตรวจ migration compatibility ก่อนคืนฐาน ห้ามรัน migrate:fresh หรือ rollback บนฐานจริงโดยไม่มีแผนที่อนุมัติ
