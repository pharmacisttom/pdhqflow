# เปิดเขียนกลับ “ลงทะเบียนตรวจ” HIMPRO 254 — 28 ธ.ค. 2569 (~10:30)

## สถานะ: เปิดใช้งานแล้วบน 240

`HIMPRO_VISIT_WRITE_ENABLED=true` · `HIMPRO_QUEUE_WRITE_ENABLED=true` · `HIMPRO_WRITE_ENABLED=true` · `HIMPRO_PATIENT_WRITE_ENABLED=true`

`HimproWritePolicy::writeEnabled()` = **true**, `missing` = `[]`, point REG `missing` = `[]`

## หลักฐานจาก HIMPRO 251 (read-only) ที่ใช้กำหนดค่า

- `opd.opd.frequency` = ครั้งที่ต่อ **HN ต่อวัน** (ไม่ใช่ลำดับรวมทั้งโรงพยาบาล) — ตัวอย่างวันนี้ 250 แถว มี 18 HN ที่ frequency > 1, max 3
- `opd.oqueue.queue` = คิวรวม **ต่อ regdate ทั้งโรงพยาบาล** — วันนี้ 250 แถว, queue 1..250, DISTINCT 250 (ห้ามแยกห้อง)
- `opd.oqueue.scrqueue` = คิวคัดกรอง **ต่อ regdate + sendscrroom** — ต้องคำนวณเพิ่ม (โค้ดเดิมไม่ได้ทำ)
- `hos.status_opd` (10832): `001` = ส่งคัดกรอง, `002` = ส่งตรวจโรค
- `hos.timeperiod`: `TP0` 00:00–07:59 · `TP1` 08:00–15:59 · `TP2` 16:00–23:59
- ค่าที่ใช้จริงวันนี้ที่ `opd`: `comein IN1` (พบมากสุด), `typevisit TV1` (246/250), `oldnew PT1/PT2`, `regroom CARD1` (150), `sendScrRoom` ของ CARD1 ส่วนใหญ่ `SCR1` (86/149)
- `opd.RegNewVisit` + `hosdata.get_opd_queue_all` (254) ยืนยันกติกา frequency/queue/scrqueue ข้างต้น; dry-run แล้วพบว่า `RegNewVisit` ให้ `timereg=00:00`, `timestart=''`, `regperiod=TP0` → **ไม่เรียก procedure ตรง ๆ** แต่คำนวณ allocation เองด้วยตรรกะเดียวกัน และใส่เวลาจริง

## ค่าที่ตั้งบน 240

| ตั้งค่า | ค่า |
|---|---|
| `HIMPRO_ALLOCATOR` | `locked_max_plus_one` |
| `HIMPRO_CODE_OQUEUE_STATUS` | `001` (ส่งคัดกรอง) |
| `HIMPRO_CODE_OLDNEW` / `COMEIN` / `TYPEVISIT` | `PT2` / `IN1` / `TV1` |
| `HIMPRO_CODE_PERIOD_NIGHT/MORNING/AFTERNOON` | `TP0` / `TP1` / `TP2` |
| `HIMPRO_PERIOD_MORNING_START` / `AFTERNOON_START` | 08:00 / 16:00 |
| `HIMPRO_WRITE_DEFAULTS` | opd: encrypted/sendamp/sendpro/secret = 0, result = `RST0`; oqueue: scrqueue 0 (will be allocated), lab/xray/oper_other/refer/admit/drug/dent/bill/invested/encrypted/sendamp/sendpro = 0, death = "" |
| `service_points.REG` | `roomcode=CARD1`, `send_scr_room=SCR1`, `clinic=null` (เว้นว่างให้คัดกรองกำหนด; HIMPRO RegNewVisit ก็ใส่ clinic='') |

## โค้ดที่แก้

- `LockedMaxPlusOneAllocator` — เพิ่ม allocating `scrqueue` = MAX(scrqueue)+1 ของ `regdate + sendscrroom`
- `OpdVisitWriter` — ส่ง `sendscrroom` เข้า allocator, ใช้ `scrqueue` ที่ได้ (fallback default) และเพิ่ม `dryRun` สำหรับตรวจสอบ
- `ReceptionService` — `timereg` เป็น `H:i` (เดิม `H:i:s`)
- `Hospital::mainPdo()` — เปลี่ยน session เป็น `charset=utf8mb4` + `SET NAMES utf8mb4` (เดิม tis620 ทำให้ชื่อไทยใน opd.opd เพี้ยน/ถูกตัด)
- `HimproWritePolicy::POINT_COLUMNS` — `clinic` เป็น optional; ยังบังคับ `roomcode` + `send_scr_room`
- เทสต์ปรับ `timereg` expectation

## Dry-run กับ 254 จริง (transaction + rollback)

ใช้ผู้ป่วย HN จริง (ไม่เปิดเผยชื่อ/HN) ผ่าน `OpdVisitWriter` dryRun และ `Hospital::mainPdo()`:
- ผล: `frequency=1`, `queue=268`, `scrqueue=95`
- ตรวจหลัง rollback: `opd.opd` ของ HN/วันนั้น = **0 rows** (ไม่มีการเขียนค้าง)
- การทดสอบก่อนหน้านี้ด้วย `opd.RegNewVisit` ให้ queue 259/scrqueue 93 — ค่าต่างกันเพราะจำนวนคิวเพิ่มระหว่างวัน; ยืนยันว่าคิวรวมทั้งวันจริง

## ผลเมื่อผู้ป่วยมาถึง

```
/arrival → สแกน QR/ค้นคิว → ตรวจ 251 → เลือกสิทธิ์ → กด “รับเข้าคิว”
  → ReceptionService::receive() เรียก HimproWriteGateway('visit_create')
     → INSERT opd.opd + opd.oqueue ใน transaction เดียว (idempotent log)
     → frequency = ครั้งที่ของ HN วันนั้น, queue = คิวรวมวันนั้น, scrqueue = คิวคัดกรอง
  → ticket: his_status=confirmed, his_frequency, his_queue, state=WAITING
  → recheck 251 → his_verify=matched, his_oqueue_status=<status ของ oqueue>
```
จึงทำให้ผู้ป่วยปรากฏในทะเบียนตรวจของ HIMPRO (opd.opd/opd.oqueue) แล้วไปต่อยังจุดคัดกรอง/ห้องตรวจตามขั้นตอน HIMPRO ปกติ

## ความเสี่ยง/ข้อสมมติที่ต้องติดตามวันแรก

- `status=001` เลือกตาม “ส่งคัดกรอง”; `RegNewVisit` ใช้ 002 — ต้องติดตามว่า workflow HIMPRO ต้องการ 001 หรือ 002; เปลี่ยนได้ที่ `HIMPRO_CODE_OQUEUE_STATUS`
- `oldnew=PT2` ค่าคงที่ — กรณีผู้ป่วยใหม่ที่ยังไม่มี visit HIMPRO อาจควรเป็น PT1 (ยังไม่ได้คำนวณต่อผู้ป่วย)
- `clinic` เว้นว่าง; `typevisit TV1` จากค่าที่ใช้มากสุด; `comein IN1`
- **まだไม่เขียน `opd.opd2`** (ตามข้อ 4 เดิม)
- Allocator ใช้ `SELECT ... FOR UPDATE`; แต่ HIMPRO desk อาจเขียนคิวพร้อมกันโดยไม่ล็อกแบบเดียวกัน → ถ้าเกิด `ambiguous` ให้เวชระเบียนกระทบยอด (`/sync`) ตามขั้นตอน
- ต้อง UAT คิวจริงอย่างน้อย 1 ราย: รับเข้าคิว → ตรวจใน HIMPRO ว่า `opd.opd/opd.oqueue` ปรากฏ frequency/queue/scrqueue ถูกต้อง → ตรวจ 251 recheck matched → ไปหน้าจอคัดกรอง/ห้องตรวจได้

## Rollback ทันที

บน 240:
```
HIMPRO_VISIT_WRITE_ENABLED=false
HIMPRO_QUEUE_WRITE_ENABLED=false
php artisan config:clear
```
→ “รับเข้าคิว” กลับเป็น manual (ไม่เขียน 254) โดยไม่กระทบ HN→pt.pt

## Tests

- intranet **56 tests / 865 assertions** ผ่านหลังแก้
- (cloud ไม่เปลี่ยน — 19/127)

> ดูต่อ: `docs/CURRENT_FLOW_AND_PAGE_AUDIT_TH.md`, `docs/DEPLOYMENT_2026-12-28_TH.md`
