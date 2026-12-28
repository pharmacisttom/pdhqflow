# ปรับ layout ใบนำทางผู้ป่วย A5 — 28 ธ.ค. 2569 (~14:05)

## สาเหตุที่ข้อมูลไม่พอดี

1. `@media print` เดิมตั้ง `padding: 0 !important` ให้ `.sf-paper` และพึ่ง `@page margin` อย่างเดียว → ใน print preview/driver ที่ไม่ใช้ @page margin เนื้อหาจะชิดขอบ/ถูกตัดด้านขวา (หัวเรื่องและข้อความ QR ยาวเกินขอบ)
2. เราเคยใส่ class `sf-patient` ให้บล็อกผู้ป่วยบนใบนำทาง แต่ `sf-patient` มี CSS เดิมของหน้าจอ (`display:grid; padding:14px; margin-top:16px; border...`) → บล็อกผู้ป่วยกลายเป็นกล่องใหญ่ ทำให้ความสูงเกิน A5 (793.7px) และ PDF แตกเป็น 2 หน้า
3. บล็อก QR ไม่มี `min-width:0` ให้ flex child → ข้อความยาวดันความกว้างจนล้นขอบขวา

## CSS/JSX ที่แก้

- เปลี่ยน class บล็อกผู้ป่วยบนใบนำทางเป็น **`sf-slip-patient`** (ไม่ชน CSS เดิม)
- `@page { size: A5 portrait; margin: 0; }` + กำหนด padding ภายใน `.sf-paper` เอง: **7mm 8mm 6mm**
- `.sf-paper` เป็น flex column; footer อยู่ล่างสุด (`margin-top:auto`)
- ช่อง **“บันทึกเจ้าหน้าที่”** `flex:1 1 auto; min-height:15mm` → ขยายเป็นพื้นที่เขียนที่เหลือของหน้า
- ลดขนาด/ระยะให้อ่านง่าย:
  - h1 19pt, ชื่อ-วันที่ 10.5pt, guide 10pt
  - queue 31pt, เวลา 16.5pt, slip padding 2.6mm
  - QR 27mm; ข้อความ QR 9.3pt + `min-width:0` + gap 4mm
  - steps 9.6pt gap แคบลง; note 8.7pt
  - footer 8.5pt + เส้นคั่น
- `@media print` override padding/width หลัง rule เดิม (ไม่ให้ `padding:0!important` ทับ)
- `print-color-adjust: exact`

## Playwright ตรวจใบนำทางจริง (240, คิวทดสอบ)

- ใช้บัญชี admin ชั่วคราว (สร้างเฉพาะทดสอบ และ**ลบออกแล้ว** หลังตรวจ) → เปิด `/queue` → กด “ใบนำทาง A5” → `/print`
- ตรวจด้วย `emulateMedia('print')`:
  - `.sf-paper` = **559.36 × 793.69 px** (=148×210mm), `scrollHeight = clientHeight = 794`
  - เนื้อหาไม่เกิน padding: maxRight=529.125 (limit 529.123), footerBottom=771.016 (limit 771.010)
  - ไม่มี element ใด `scrollWidth > clientWidth`
  - `page.pdf(format:A5, preferCSSPageSize:true)` = **1 หน้า**, 58,057 bytes
  - ทดสอบ worst-case โดยเพิ่ม steps เป็น 8 รายการใน DOM → ยังพอดี 1 หน้า (scrollHeight=794)
- หลักฐาน PDF/ภาพของคิวทดสอบมีชื่อ/HN จริง จึง**ไม่ commit** (ลบออกแล้ว); ตัวเลขผลตรวจอยู่ในเอกสารนี้
- ไฟล์ทดสอบ: `prototype/verify_print_sheet.mjs` — อ่าน user/password จาก env `QFLOW_LAYOUT_USER`/`QFLOW_LAYOUT_PASSWORD` (ไม่เก็บรหัสในสคริปต์)

## ผลกับผู้ใช้

- กด **Ctrl+F5** ที่หน้า print/queue เพื่อโหลด CSS ใหม่
- ใบนำทางเป็น A5 1 หน้า, มีขอบ 8mm, เนื้อหาอ่านง่าย ไม่ล้นขวา/ล่าง, มีพื้นที่ “บันทึกเจ้าหน้าที่” เพิ่ม
- ไม่มีการแก้ข้อมูลผู้ป่วย/คิว; build ใหม่อยู่ที่ `intranet/public/ui` (app.css 24,593 bytes)
