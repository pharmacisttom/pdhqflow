# แก้หน้า Index of /pdhqflow บน 240

ภาพแสดงว่า Apache เปิดรายการโฟลเดอร์โครงการอยู่ ให้ปิดการเข้าถึงโครงการจากภายนอกระหว่างแก้ไข เพราะไฟล์ตั้งค่าและ log อาจถูกเปิดเผย

## กรณีติดตั้งใน htdocs ตามภาพ

1. สำรองไฟล์เดิมบน 240 แล้วคัดลอก `intranet/deploy/root-htdocs-240.htaccess` ไปเป็น `D:\xampp\htdocs\pdhqflow\.htaccess` ปรับ subnet ในไฟล์ให้ตรงเครือข่ายโรงพยาบาล
2. คัดลอก `intranet/deploy/public-240.htaccess` ไปเป็น `D:\xampp\htdocs\pdhqflow\intranet\public\.htaccess` หากเส้นทางติดตั้งจริงต่างกันให้ปรับตามจริง
3. ตรวจ Apache เปิด `rewrite_module` และ `headers_module` และอนุญาต `.htaccess` ด้วย `AllowOverride FileInfo Options AuthConfig` ใน Directory ของโครงการ ตัวอย่างอยู่ที่ `deploy/apache-htdocs-240.conf.example` ตรวจด้วย `D:\xampp\apache\bin\httpd.exe -t` แล้ว restart Apache ผ่าน XAMPP เมื่อ config ผ่าน
4. เปิด `/pdhqflow/intranet/public/` โดยตรง ตรวจ `.env` ของ Laravel, vendor, PHP extensions และฐาน qflow ตามคู่มือติดตั้ง หากเป็น 500 ให้ตรวจ `intranet/storage/logs` และ Apache error log โดยไม่เผยแพร่รหัสผ่าน
5. ตรวจ `/pdhqflow/` ต้อง redirect ไป public และ `/pdhqflow/.env`, `/pdhqflow/README.md`, `/pdhqflow/intranet/.env` ต้องได้ 403 หรือ 404 ตรวจจากเครื่องลูกข่ายในเครือข่ายด้วย

ใช้ HTTPS ของโรงพยาบาลสำหรับ login หากทดสอบ HTTP ชั่วคราว ค่า SESSION_SECURE_COOKIE=true จะทำให้เบราว์เซอร์ไม่ส่ง session cookie ให้ใช้ HTTPS ก่อนเปิดใช้งานจริง

หากไฟล์ลับเคยเข้าถึงได้ ให้แจ้งผู้ดูแลความปลอดภัย ตรวจ access log และเปลี่ยนรหัสผ่าน/คีย์ที่อาจรั่วตามขั้นตอนโรงพยาบาล การเปลี่ยน APP_KEY ต้องวางแผนผลกระทบกับข้อมูลเข้ารหัสเดิม
