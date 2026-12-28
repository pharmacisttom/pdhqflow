# แก้ “ผู้บันทึก” ให้ตรง hosdata.user.username — 28 ธ.ค. 2569 (~11:20)

## สิ่งที่ตรวจพบ

- คิวทดสอบจริง 1 ใบ (ticket id 1) ถูกเขียน 254 สำเร็จ (`his_status=confirmed`, `his_queue=282`, `his_frequency=1`)
- แต่ `opd.opd.reguser` ที่ระบบเขียนเป็น **`phartom`** (login name) — ไม่เหมือนข้อมูล HIMPRO
- ตรวจข้อมูล `opd.opd` วันนี้ของ HIMPRO เอง: 312 แถวจาก 313 ตรงกับ **`hosdata.user.username`** (ชื่อที่แสดง เช่น `ภก.จัตุพล กันทะมูล`) และมีเพียง 1 แถว (ของ QFlow) ที่ตรงกับ userlogin
- `hosdata.user` ของ login `PHARTOM` มี `username` = **`ภก.จัตุพล กันทะมูล`**
- สรุป: HIMPRO ใช้ **hosdata.user.username** เป็น `reguser` (ชื่อผู้บันทึก) ไม่ใช่ userlogin

## โค้ดที่แก้

- `HimproUserAuth::find()` — select `username` เพิ่ม
- `StaffAuth::login()` — ตั้ง `session.actor` เป็น `hosdata.user.username` (fallback userlogin ถ้า display ว่าง)
- `StaffAuth::valid()` — session เดิมที่ยังเป็น login name จะถูก resolve เป็น display name ครั้งเดียวด้วย `himpro_actor_resolved`; ลำดับสิทธิ์ (`role`, `point`) ยังซิงก์จาก staff_accounts ตามเดิม
- `ReceptionService` ใช้ `session('actor')` เป็น `opd.opd.reguser` อยู่แล้ว → จึงได้ชื่อ hosdata.user.username โดยไม่ต้องแก้ payload
- ฟังก์ชันอื่นที่ใช้ session actor (`queue_events.actor`, `arrivals.actor`, `himpro_write_log.actor`) ได้ชื่อเดียวกัน

## แก้ข้อมูลของคิวทดสอบที่ผ่านมา (one-off)

- 240: `arrivals.actor` 1 · `himpro_write_log.actor` 1 · `queue_events.actor` 15 แถว → `ภก.จัตุพล กันทะมูล`
- 254: `opd.opd.reguser` ของคิวที่ QFlow สร้างวันนี้ 1 แถว → `ภก.จัตุพล กันทะมูล` (ตรวจ update = exactly 1 row, transaction)
- ตรวจหลังแก้: `opd.opd` วันนี้มี reguser นี้ 1 แถว; ไม่มี `phartom` ค้าง

## ผลตรวจ

- intranet tests: **56 tests / 869 assertions** ผ่าน
- `HimproUserAuth::find('phartom')` → `PHARTOM` + `username` = `ภก.จัตุพล กันทะมูล` (UTF-8 18 ตัวอักษร)
- หลัง deploy: refresh หน้า 240 — session เดิมจะถูกเปลี่ยน actor เป็นชื่อจาก hosdata.user อัตโนมัติ; ถ้ายังเห็นชื่อเดิมให้ logout → login
- คิวต่อไป: `opd.opd.reguser` จะเป็นชื่อเดียวกับ hosdata.user.username ทันที

## หมายเหตุ

- `staff_accounts.username` ยังเป็น lowercase (`phartom`) ตามเดิม เพื่อใช้ login lookup/unique; ไม่ได้เปลี่ยนเป็นชื่อไทย
- การแก้ใช้ฟังก์ชัน `username` (ชื่อที่ HIMPRO แสดง) ไม่ใช่ `userlogin` — ตามหลักฐานจากข้อมูล 312/313 แถว
