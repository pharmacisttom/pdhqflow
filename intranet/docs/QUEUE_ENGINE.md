# การทดสอบคิวภายในโรงพยาบาล

> **อัปเดต v5.0 (27 ธ.ค. 2569):** คิวเปลี่ยนเป็นจองล่วงหน้าตาม Slot → รับเข้าคิว HIMPRO · ดู [BOOKING_WORKFLOW.md](BOOKING_WORKFLOW.md)
> — `ISSUED`/`WAITING_FOR_SLOT` เดิมใช้ `checkin` ถูกแทนด้วย `BOOKED` + `receive` (รับเข้าคิว) แล้ว · endpoint `checkin` ตอบ 410

สถานะ IN_PROGRESS สำหรับข้อมูลสมมติบน SQLite ในเครื่องเท่านั้น ไม่มีการสร้าง HN, VN หรือรายการตรวจของ HIMPRO

## แบบจำลองและข้อมูล

```mermaid
erDiagram
    service_points ||--o{ service_slots : schedules
    service_points ||--o{ queue_tickets : serves
    service_slots o|--o{ queue_tickets : limits
    patient_journeys ||--|{ queue_tickets : contains
    queue_tickets o|--o{ queue_events : records
```

|ตาราง|รายละเอียดและข้อกำหนด|
|---|---|
|service_points|code และ prefix ห้ามซ้ำ ใช้ open เพื่อระงับการออกคิวใหม่ เก็บชื่อ ตึก ชั้น ห้อง และคำอธิบาย|
|service_slots|point + date + start ห้ามซ้ำ เก็บเวลาไทย HH:mm โดย 24:00 หมายถึงสิ้นวัน ความจุที่เหลือเท่ากับ capacity − reserved − used|
|queue_sequences|key เป็นวันที่และ prefix สำหรับหมายเลขรายวัน อีกหนึ่งแถว writer ควบคุมการแก้ไขพร้อมกัน|
|patient_journeys|UUID ต่อการรับบริการ เก็บ HN ชื่อ และ token แบบเข้ารหัส ใช้ active_key แบบ HMAC ป้องกัน HN ซ้ำข้ามวันจนกว่าจะปิดงาน และเก็บ hash ของ token สำหรับค้นหาใน Cloud|
|queue_tickets|หนึ่งแถวต่อขั้นตอน ใช้ journey + step และ date + number ที่ไม่ซ้ำ ระบุสถานะ version ลำดับความสำคัญ และเวลาเริ่มแต่ละกิจกรรม|
|queue_events|ประวัติการเปลี่ยนสถานะ การขอพิมพ์ และการตั้งค่า มีผู้ปฏิบัติ เวลา จุดบริการ และเหตุผลเข้ารหัส เลข version เมื่อเปลี่ยนคิวต้องไม่ซ้ำต่อ ticket|
|outbox|เหตุการณ์เข้ารหัสในธุรกรรมเดียวกับคิว ใช้ journey เป็น aggregate และ version ของ journey เรียงการปรับปรุง|

## API ภายใต้ /api/v1

ล็อกอินก่อนเรียก API, ส่ง Accept application/json และ CSRF สำหรับ POST ใช้บัญชี admin หรือ operator ตามจุดที่ได้รับมอบหมาย บทบาท admin เท่านั้นที่เปลี่ยนการตั้งค่า กำหนดคิวเร่งด่วน และยกเลิกหรือเปลี่ยน QR ได้

|Method|Path|พารามิเตอร์|
|---|---|---|
|GET|board|date แบบ YYYY-MM-DD หรือวันนี้ ส่งคืน points, slots, tickets, stats|
|GET|display|จุดบริการเปิด และคิว CALLED หรือ IN_SERVICE โดยตัดชื่อและ HN ออก|
|GET|queue-history|page สำหรับประวัติผู้ดูแล|
|POST|points|code, name, room, open และเลือกใส่ prefix, building, floor, english, description|
|POST|slots|point, date, start, end, capacity, open และเลือกใส่ reserved|
|POST|tickets|hn แบบสตริง, name, verified=true, point และเลือกใส่ priority=true พร้อม reason|
|POST|call-next|point|
|POST|tickets/{id}/{action}|version ปัจจุบัน, reason เมื่อจำเป็น และ point ปลายทางเมื่อ transfer|

หากได้รับ 409 ให้โหลดข้อมูลล่าสุด ตรวจสถานะคิวและรอบว่างก่อนดำเนินการใหม่ ไม่ใช้การส่งซ้ำอัตโนมัติเพื่อออกคิว

## การเปลี่ยนสถานะและการจัดสรร

- เลือกรอบเปิดที่ยังไม่สิ้นสุดและมีที่เหลือ เรียงตามเวลาเริ่มของวันนั้น ผู้ดูแลสามารถระบุ priority พร้อมเหตุผลจากการคัดกรองเพื่อออกคิวโดยไม่ใช้ความจุรอบ ไม่มีการประเมินความเร่งด่วนทางคลินิกอัตโนมัติ
- BOOKED / ISSUED / WAITING_FOR_SLOT ใช้ `POST tickets/{id}/receive` (รับเข้าคิว) — ตรวจ 251 ซ้ำ → (ถ้าตั้งค่าครบ) เขียน 254 → WAITING, เก็บ checked_in_at และระบุเหตุผลเมื่อมาก่อนหรือหลังรอบ; โหมดแมนนวล sets his_status=manual
- WAITING ใช้ call เพื่อเข้า CALLED หรือ priority พร้อมเหตุผลเพื่อเลื่อนระดับ ผู้ใช้ call-next ได้คิวเร่งด่วนก่อน จากนั้นเรียงเวลาเช็กอินและ id
- CALLED ใช้ recall หรือ start เพื่อเข้า IN_SERVICE ระหว่างรอหรือถูกเรียกสามารถ hold หรือ skip พร้อมเหตุผล ใช้ restore กลับ WAITING
- IN_SERVICE ใช้ complete ปิดงาน หรือ transfer พร้อมเหตุผลเพื่อจบขั้นตอนเดิมและออกบัตรใหม่ใน journey เดิม ถ้าจุดใหม่ไม่มีรอบว่าง ธุรกรรมทั้งหมดจะย้อนกลับ
- cancel ก่อนเริ่มรับบริการ หรือ absent ตามสถานะที่อนุญาต ต้องมีเหตุผล ยกเลิกก่อนเช็กอินจะคืนความจุรอบ
- print ขอข้อมูลใบ A5 ซ้ำได้ ใช้หมายเลขและรอบแรกตลอดเส้นทาง นับเป็นคำขอพิมพ์เท่านั้น QR มีอายุ 24 ชั่วโมง ใช้ revoke หรือ replace พร้อมเหตุผลหากสูญหาย การระงับบน Cloud มีผลเมื่อซิงก์สำเร็จ
- mean, median, p90 ใน stats คำนวณนาทีจากเช็กอินถึงเริ่มบริการของขั้นตอนที่มีทั้งสองเวลา รวมช่วงพักคิว ใช้ nearest rank สำหรับ P90 ค่า ahead เฉพาะ WAITING นับผู้มีสิทธิ์ก่อนหน้า ณ จุดบริการเดียวกัน

## การทดสอบและข้อจำกัด

รัน php vendor/bin/phpunit --filter Queue ใน intranet โดยตั้ง APP_URL=http://localhost สำหรับการทดสอบ ใช้ฐานข้อมูลชั่วคราวสำหรับทดสอบแย่งรอบสุดท้ายสอง process และ SQLite หน่วยความจำสำหรับกรณีอื่น

ก่อนใช้งานจริงต้องทดสอบ MySQL และโหลดหลายจุดพร้อมกัน เพราะ writer ล็อกการเขียนทุกจุดและการเปลี่ยนคิวมีการส่ง snapshot ของผู้อื่นที่ยังเปิดอยู่ ต้องทบทวนการกำหนดสิทธิ์ส่งต่อ การเปลี่ยนรอบ การเลื่อนระดับ นโยบายฉุกเฉิน ระยะเวลาเก็บข้อมูล การลบข้อมูล การแสดงชื่อจุดบริการ และการเข้าถึงจอ TV ระบบยังไม่มีการแบ่งขั้นตอนแบบขนาน ไม่มีการจัดการอุปกรณ์แสดงผล และยังไม่มีการยืนยันตัวตนผ่าน HIS จริง ห้ามใช้ข้อมูลผู้ป่วยจริง
