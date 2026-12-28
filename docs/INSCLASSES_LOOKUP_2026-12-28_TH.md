# เชื่อมชื่อสิทธิ์จาก 251 hos.insclasses — 28 ธ.ค. 2569 (~10:59)

## ตารางจริงบน 251

ผู้ใช้เรียกว่า `hos.inclasses` แต่ชื่อจริงบน 251 คือ **`hos.insclasses`** (มี s)
Primary key: `pcucode` + `code` (char 3) · มีคอลัมน์ `Name` (Thai TIS-620) · 130 แถว
รหัสใน `pt.ptclass.ptclass` จับกับ `hos.insclasses.code` ของ `pcucode` = `flow.facility` (10832)

## สิ่งที่แก้

- `HimproPatientReader` รับ `$facility` (optional) แล้ว `LEFT JOIN hos.insclasses ic
  ON ic.code = p.ptclass AND ic.pcucode = ?`
  → ส่ง `insclass_name` (decode TIS-620 → UTF-8 ผ่าน `text()`) มากับแต่ละ `pt.ptclass`
  · ถ้าไม่ส่ง facility หรือไม่มีตาราง (unit test) จะ fallback เป็นการอ่าน pt.ptclass เดิม
- `Hospital::patientByHn()`, `patientForWrite()`, `matchRegistration()` ส่ง
  `config('flow.facility')` เข้า reader
- Frontend `staff.tsx` แสดงชื่อสิทธิ์ต่อจากรหัสใน:
  - หน้าจองคิว `/issue` (การ์ดสิทธิ์ + สรุปการนัด)
  - หน้าจอ “รับเข้าคิว” (การเลือกสิทธิ์)
  - ข้อความยืนยันก่อนรับเข้าคิว
  - legend ระบุ `pt.ptclass + hos.insclasses`
- Build frontend ใหม่ → `intranet/public/ui` (app.js 458,891 bytes; local web 200)
- เพิ่ม `hos_insclasses` ใน HimproIntegrationTest + assert `insclass_name` และ fallback null เมื่อไม่มี facility

## ตรวจกับ 251 จริง (HN 0577834)

| listno | ptclass | insclass_name |
|---|---|---|
| 1 | 71 | เด็กอายุ 0-12 ปี : ในเขต |
| 2 | A6 | วัคซีนตามเกณฑ์ |
| 3 | 103 | **null** (ไม่พบ code 103 ใน hos.insclasses) → แสดงรหัสอย่างเดียว |
| 4 | 88 | E-Claim |

> เป็นการอ่าน 251 เท่านั้น ไม่มีการแก้ข้อมูล 251; ไม่มีชื่อ/HN ไปที่ใด

## Tests / build

- intranet **56 tests / 867 assertions** ผ่าน
- `npm run build` (intranet) ผ่าน — `tsc && vite build`; app.js 458,891 bytes
- `http://localhost/pdhqflow/intranet/public/ui/app.js` → 200 และมี `insclass_name`
- **ต้อง hard refresh** หน้า `/issue` (Ctrl+F5) เพื่อโหลด app.js ใหม่

## หมายเหตุ

- ถ้า code สิทธิ์ไม่มีใน hos.insclasses (เช่น 103) ชื่อจะเป็น null → UI แสดงรหัสโดยไม่ทำให้หน้า error
- การ join ใช้ `pcucode` ตาม `flow.facility` ป้องกันรหัสความหมายต่างกันข้ามหน่วยบริการ
