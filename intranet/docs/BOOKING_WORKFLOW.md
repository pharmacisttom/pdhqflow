# PDH QFlow — จองคิวตาม Slot → รับเข้าคิว HIMPRO

อ้างอิง `workflow_plan.md` (ผังการทำงาน จองคิวตาม Slot → รับเข้าคิว HIMPRO)
สถานะ: **เชื่อมต่อจริงแล้ว (240 qflow + อ่าน HIMPRO 251)** — อ่าน `pt.pt`/`pt.ptclass` จริง, พิมพ์ใบนำทางพร้อม QR ไปหน้าติดตามคิวสาธารณะ, จองคิว/รับเข้าคิวจริง · **การเขียน 254 ยังปิดอยู่** (ดูข้อ 7) · โปรไฟล์ lab (SQLite) ยังสลับกลับได้ด้วย `intranet/.env.lab.backup`

## 1. ผังที่ใช้อยู่

```mermaid
flowchart TD
    A["เจ้าหน้าที่ออกคิวนัดล่วงหน้า"] --> B["ค้น HN จาก 251 pt.pt + pt.ptclass (อ่านอย่างเดียว)"]
    B --> C{"มีผู้ป่วยรายเดียว และมีสิทธิ์ที่ใช้ได้ในวันนัดหรือไม่"}
    C -- "ไม่ตรง / ซ้ำ / ไม่มีสิทธิ์" --> X["หยุด ส่งเวชระเบียนตรวจสอบ"]
    C -- "ตรง + เจ้าหน้าที่ยืนยันสิทธิ์" --> D["เลือกจุดบริการ วันที่ และ Slot ที่ว่าง"]
    D --> E["บันทึกคิวใน 240 qflow: journey + ticket + QR (ยังไม่แตะ HIS)"]
    E --> F["พิมพ์ใบนำทาง A5 (มี QR)"]
    F --> G["วันนัด: ผู้ป่วยมาตาม Slot ไม่ต้องยื่นบัตรก่อน"]
    G --> H["จนท. สแกน QR หรือค้นเลขคิวที่หน้า 'รับเข้าคิว'"]
    H --> I["อ่าน pt.pt/pt.ptclass จาก 251 อีกครั้ง เปรียบเทียบกับ snapshot ตอนจอง"]
    I --> J["จนท. ยืนยันสิทธิ์แล้วกด 'รับเข้าคิว'"]
    J --> K["เขียน 254: opd.opd + opd.oqueue ใน transaction เดียว ผ่าน HimproWriteGateway (idempotent)"]
    K --> L{"ผลชัดเจนหรือไม่"}
    L -- "confirmed" --> M["ticket = WAITING · บันทึก his_frequency / his_queue · ตรวจซ้ำ 251"]
    L -- "ไม่แน่ชัด" --> N["ticket his_status = ambiguous · himpro_write_log = ambiguous · ห้ามส่งซ้ำ"]
    L -- "โหมดแมนนวล (ยังไม่ตั้งค่า/ปิด gate)" --> P["ticket = WAITING · his_status = manual (ไม่แตะ 254)"]
    M --> Q["ตึกตรวจคัดกรองตามระบบ HIMPRO · จอทีวี/QR แสดงเลขคิว HIS และสถานะ oqueue ล่าสุดที่อ่านได้"]
    N --> R["เวชระเบียนกระทบยอด: confirmed (ระบุ frequency, queue) หรือ failed (ลองใหม่ได้)"]
```

## 2. สิ่งที่เปลี่ยนจากรุ่นก่อน

| เรื่อง | เดิม | ใหม่ |
|---|---|---|
| ออกคิว | Slot วันนี้เท่านั้น | เลือก **วันที่นัดล่วงหน้า** ได้ (ไม่เกิน `QFLOW_BOOKING_DAYS`, ค่าเริ่มต้น 90 วัน) และเลือกรอบเวลา (slot) ที่ว่าง |
| ตรวจก่อนออกคิว | ต้องมี visit วันนี้ใน 251 (`VisitLookup`) | ตรวจกับ **pt.pt + pt.ptclass** ผ่าน `PatientVerification` ไม่ต้องมี visit |
| HN ซ้ำ | 1 HN = 1 journey จนจบ | **หลายนัดต่างวันได้** แต่ห้ามซ้อนวันเดียวกัน — `active_key = HMAC(hn|date)` และ unique เดิม |
| QR/อายุ | 24 ชม. หลังออกคิว (หมดก่อนวันนัด) | มีอายุถึงสิ้นวันถัดจากวันนัด (`QueueEngine::expiresFor`) — ใช้ได้ทั้งจองล่วงหน้า |
| เช็กอิน | เปลี่ยน `state` ใน 240 อย่างเดียว | **“รับเข้าคิว”** ตรวจ 251 ซ้ำ → เขียน 254 (เมื่อพร้อม) → `WAITING`; ไม่มี endpoint `checkin` เดิมแล้ว (410) |
| เขียน 254 | มีแต่ Gateway ยังไม่มี writer | เพิ่ม `OpdVisitWriter` เขียน `opd.opd` + `opd.oqueue` ใน transaction เดียว + allocator/gates |
| map จุดบริการ | ไม่มี | `service_points.roomcode`, `clinic`, `send_scr_room` (+ ฟอร์มในหน้าจัดการจุดบริการ) |
| สถานะ | ไม่มีสถานะจองล่วงหน้า | เพิ่ม state `BOOKED` (จองคิวแล้ว) และคอลัมน์ HIS ต่อตั๋ว |

## 3. ตารางและสถานะใหม่ (240 qflow)

`queue_tickets` เพิ่ม

| คอลัมน์ | ความหมาย |
|---|---|
| `class_code`, `class_listno` | สิทธิ์ (pt.ptclass) ที่เจ้าหน้าที่ยืนยันตอนจอง/รับเข้า |
| `his_status` | `null` ยังไม่รับเข้า · `manual` บันทึกเฉพาะ 240 · `confirmed` เขียน 254 สำเร็จ · `ambiguous` รอเวชระเบียนกระทบยอด · `failed` กระทบยอดแล้วไม่พบ (ลองใหม่ได้) |
| `his_frequency`, `his_queue` | เลขครั้งที่ visit ของวัน และเลขคิว HIS ที่ได้จาก 254 (หรือจาก reconcile) |
| `his_written_at`, `his_attempt` | เวลาที่เขียนสำเร็จ และลำดับความพยายาม (ใช้ผูก idempotency key) |
| `his_verify`, `his_verified_at` | ผลตรวจซ้ำ 251: `pending` ยังไม่เห็น / `matched` ตรง / `mismatch` ไม่ตรง |
| `his_oqueue_status` | `oqueue.status` ล่าสุดที่อ่านได้ أثناءตรวจซ้ำ (แสดงบนจอทีวี/QR) |

`himpro_write_log` เพิ่ม `ticket_id`, `result` (JSON frequency/queue/target_ref), `reconciled_by`, `reconciled_at`

สถานะตั๋ว: `BOOKED` → (รับเข้าคิว) `WAITING` → `CALLED` → `IN_SERVICE` → `COMPLETED`/`TRANSFERRED`
· `BOOKED`/`ISSUED`/`WAITING_FOR_SLOT` ยกเลิก/ไม่มาตามนัดได้ · เฉพาะนัดวันนี้จึงจะเป็น `ISSUED`/`WAITING_FOR_SLOT`

## 4. ขั้นตอนการทำงานในโค้ด

### 4.1 จองคิว (`POST /api/v1/tickets`)

1. `PatientVerification::forBooking(hn, listno, date)` → `PatientDirectory::find()` (251 pt.pt หรือ synthetic ใน lab)
   - ไม่พบ HN → 404 · ซ้ำ → 409 · ไม่มีสิทธิ์ → 409 · `listno` ไม่ตรง → 422 · สิทธิ์ไม่ครอบคลุมวันนัด → 409
2. `QueueEngine::issue()` เลือก/ตรวจ `slot_id` (เปิด, ตรงจุด/วัน, ยังมีที่, วันนี้ต้องยังไม่ผ่านเวลา) แล้ว `used+1`
3. สร้าง `patient_journeys` (UUID, token, hash, expires ถึงวันถัดจากวันนัด) และ `queue_tickets` (`BOOKED` ถ้านัดอนาคต, `WAITING_FOR_SLOT` ถ้ายังไม่ถึงเวลาในวันนี้, `ISSUED` อื่น ๆ)
4. บันทึก snapshot ใน `arrivals.details` (เข้ารหัสด้วย APP_KEY): `source`, `patient` (ไม่รวม cardid), `class` (ptclass, classNo, expire, mainhos, subhos), `verified_by`, `verified_at`
5. เลขคิวนัด `queue_sequences` แยกตาม `วันที่:prefix` · ไม่มี write ไป HIS

### 4.2 รับเข้าคิว (`POST /api/v1/tickets/{id}/receive`)

1. ต้องเป็นวันนัด (`date == today`) · state ต้องเป็น `BOOKED|ISSUED|WAITING_FOR_SLOT` · version ตรง
2. **ตรวจซ้ำ 251** (`ReceptionService::inspect` / `PatientVerification::inspect`): ชื่อ-สกุล, วันเกิด, เพศ, สิทธิ์ และ `cardid` ต้องมี (เฉพาะตอนจะเขียน) — เทียบกับ snapshot ตอนจอง ถ้าไม่ตรงตอบ 409 พร้อมเหตุผล
3. ถ้า `himpro_write_log` ของตั๋วนี้เป็น `ambiguous` อยู่ → 409 ห้ามส่งซ้ำ
4. โหมดแมนนวล (`writeEnabled() === false`): อัปเดต ticket → `WAITING`, `his_status=manual` (ไม่สร้าง write log)
5. โหมดเขียน 254 (gate ครบ + ตั้งค่าครบ): สร้าง payload → `HimproWriteGateway::execute('visit_create', …)` → `OpdVisitWriter::write()`
   - writer เปิด transaction บน `his_main` (PDO 254) → `allocator` → INSERT `opd.opd` + `opd.oqueue` → commit
   - confirmed → ticket `WAITING` + `his_frequency/his_queue` + audit `receive-his` + `publish` snapshot → ตรวจซ้ำ 251 (`his_verify`, `his_oqueue_status`)
   - ambiguous → `markAmbiguous` (version+1, audit `receive-ambiguous`) โดย state ยังเป็นเหมือนเดิม · ห้ามส่งซ้ำจนกว่าเวชระเบียนจะ reconcile
   - ยังไม่ตั้งค่า/ปิด gate → ไม่เรียก writer (503)
6. Idempotency key: `HMAC-SHA256("visit_create|ticket_id|วันที่|attempt")` — ถ้า confirmed แล้วเรียกซ้ำจะ replay ผลเดิมโดยไม่เรียก writer อีก

### 4.2.1 ผู้ป่วยเช็คคิวด้วย QR (ไม่ต้องล็อกอิน)

- QR บนใบนำทาง = `{QFLOW_TRACK_URL หรือ APP_URL}/track/{token}` — token สุ่ม 64 hex ต่อ journey (เก็บเป็น SHA-256)
- `GET /track/{token}` → หน้า `track.blade.php` (mobile-first, โลโก้โรงพยาบาล, อัปเดตอัตโนมัติทุก 10 วินาที)
- `GET /api/v1/track/{token}` → JSON: `number, state, point, room, building, floor, date, start, end, ahead, called, his_queue, his_oqueue_status, expires, updated` — **ไม่มีชื่อ / HN / เบอร์ / ที่อยู่**
- token ผิด, ถูก revoke หรือหมดอายุ (สิ้นวันถัดจากวันนัด) → 404 · ใช้ได้ทั้งโหมดจริงและ lab โดยไม่ต้องพึ่ง cloud/VPS
- ตั้ง base URL ของ QR ด้วย `QFLOW_TRACK_URL` ถ้าเครื่องผู้ป่วยต้องเข้าผ่าน IP/ชื่ออื่นในเครือข่าย

### 4.3 กระทบยอด (`POST /api/v1/himpro/reconcile/{id}`)

- `confirmed` (visit_create ต้องมี `frequency` + `queue`): อัปเดต log → ticket เป็น `WAITING` + `his_status=confirmed` (ผ่าน `QueueEngine::receive` + audit)
- `failed`: ticket `his_status=failed`, `his_attempt+1`, version+1 → กดรับเข้าคิวใหม่ได้ด้วย idempotency key ใหม่ (log เดิมยังเก็บไว้)
- หน้าศูนย์ซิงก์แสดง readiness และรายการ ambiguous ให้กรอก frequency/queue

### 4.4 Endpoint ใหม่/ที่แก้

| Method | Path | หน้าที่ |
|---|---|---|
| GET | `api/v1/slots?date=&point=` | รอบเวลาที่ว่างของวัน/จุด (remaining) |
| POST | `api/v1/tickets` | จองคิว (hn, point, date, slot_id, listno, verified; priority+reason สำหรับ admin) |
| POST | `api/v1/himpro/patient-lookup` | ค้นผู้ป่วย 251 (pt.pt + pt.ptclass) ไม่คืน cardid |
| POST | `api/v1/arrival/lookup` | ค้นคิววันนี้ที่ยังไม่รับเข้า ด้วย QR token / เลขคิว / HN / ชื่อ |
| GET | `api/v1/tickets/{id}/patient?listno=` | ตรวจซ้ำ 251 + ผลเทียบ snapshot + mode (manual/himpro254) |
| POST | `api/v1/tickets/{id}/receive` | รับเข้าคิว (version, listno, reason ถ้านอกช่วง) |
| GET | `api/v1/himpro/status` | gates + counts + ambiguous + readiness (missing/points) + booking_days |
| POST | `api/v1/himpro/reconcile/{id}` | กระทบยอด (confirmed/failed) |

### 4.5 เปิด HN ใหม่จากคำขอ HN ออนไลน์ (v5.2 — `pt.pt`)

หน้าคำขอ HN ออนไลน์ (`GET/POST api/v1/records`) ใช้ `HimRegistrationReview` + `HimHnRegistrar`: ถ้า 251 ไม่พบผู้สมัคร เจ้าหน้าที่ติ๊กยืนยันตัวตน กรอกเหตุผล แล้วกด **เปิด HN ใหม่ใน HIMPRO + อนุมัติ** → `HimproWriteGateway.execute('hn_register', ...)` (idempotent) → `GET_LOCK('NEWHN',5)` → `hosdata.docno` code HN year ปัจจุบัน เพิ่ม `no` → เติมศูนย์ตาม `width` → `INSERT pt.pt` → commit → อัปเดต `reviews` เป็น approved + `HN_REGISTRATION_RESULT` เข้า outbox

- `HIMPRO_WRITE_ENABLED=true` + `HIMPRO_PATIENT_WRITE_ENABLED=true` · `HIMPRO_VISIT_WRITE_ENABLED`/`HIMPRO_QUEUE_WRITE_ENABLED` ยัง false → ใบรับเข้าคิวยังเป็น manual เหมือนเดิม
- เขียนเฉพาะ `pt.pt` (+ `hosdata.docno`) — ไม่เขียน `pcu.person` และไม่สร้าง `pt.ptclass`; ฟิลด์ที่ไม่มีในฟอร์ม (ที่อยู่/โทร) เว้นว่าง
- การ match 251 แก้ให้เทียบ `cardid` แบบไม่มีขีดด้วย (`REPLACE(cardid,'-','')`) เพราะ HIMPRO เก็บ `1-1002-00300-40-1` แต่ฟอร์มส่ง 13 หลัก
- dry-run 254 จริง (transaction+rollback) ได้ `0598726`, ภาษาไทยอ่านกลับถูกต้อง, ลำดับ/จำนวนไม่เปลี่ยน — `evidence-v5/hn-254-dryrun.txt`

## 5. คอลัมน์ที่เขียน 254 (`OpdVisitWriter`)

### opd.opd

| คอลัมน์ | แหล่งค่า |
|---|---|
| pcucode | `flow.facility` (HIS_PCUCODE = 10832) |
| regdate | วันที่กดรับเข้า (วันนี้ เวลาไทย) |
| hn | จากคิว |
| frequency | allocator (`LockedMaxPlusOneAllocator` หรือตัวที่ยืนยัน) |
| timereg / timestart | เวลาที่กดรับ `H:i:s` / `H:i` |
| regperiod | `himpro.codes.period_*` ตามเวลากับ `himpro.periods` (08:00/16:00) |
| regroom / clinic / sendScrRoom | `service_points.roomcode` / `.clinic` / `.send_scr_room` |
| fullname, cardid, yage, mage, dage | pt.pt ณ เวลารับ (คำนวณอายุจาก ptdob; ไม่เก็บ cardid ใน 240/event) |
| ptclass, noptclass, class_expire, hospmain, hospsub | แถว pt.ptclass ที่ยืนยัน: `ptclass`, `classNo`, `expire`, `mainhos`, `subhos` |
| oldnew, comein, typevisit, reguser | `himpro.codes.*` และชื่อผู้ใช้เจ้าหน้าที่ |
| encrypted, sendamp, sendpro, secret | `himpro.write.defaults.opd.*` (ต้องยืนยันจาก schema 254) |

> หมายเหตุ: ชื่อคอลัมน์ pt.ptclass อิง schema-251 snapshot: `startdate, expire, mainhos, subhos, classNo, subclass` (ไม่ใช่ date_start/date_expire แบบโค้ดเดิม)

### opd.oqueue

| คอลัมน์ | แหล่งค่า |
|---|---|
| pcucode, regdate, hn, frequency, queue | จาก visit เดียวกัน / allocator |
| regroom, sendscrroom, status | mapping จุดบริการ และ `himpro.codes.status` |
| scrqueue, lab, xray, oper_other, refer, admit, drug, dent, bill, death, invested, encrypted, sendamp, sendpro | `himpro.write.defaults.oqueue.*` (ต้องยืนยัน — NOT NULL ใน schema 251) |

**ไม่เขียน `opd.opd2`** จนกว่าจะตอบคำถามข้อ 4 ใน workflow_plan.md (ยังไม่มีข้อมูลยืนยัน)

## 6. ค่าตั้งค่า (`.env`)

| ตัวแปร | ค่า | หมายเหตุ |
|---|---|---|
| `QFLOW_BOOKING_DAYS` | 90 | จองล่วงหน้าได้กี่วัน |
| `HIMPRO_WRITE_ENABLED` | false | gate หลัก |
| `HIMPRO_VISIT_WRITE_ENABLED` | false | gate เขียน visit |
| `HIMPRO_QUEUE_WRITE_ENABLED` | false | gate เขียนคิว (ต้องเปิดคู่กับ visit สำหรับ visit_create) |
| `HIMPRO_ALLOCATOR` | ว่าง | `locked_max_plus_one` **เฉพาะเมื่อ HIMPRO ยืนยันแล้วเท่านั้น** |
| `HIMPRO_WRITE_DEFAULTS` | `{}` | JSON: `{"opd":{"encrypted":0,"sendamp":0,"sendpro":0,"secret":0},"oqueue":{"scrqueue":0,"lab":0,...,"death":""}}` |
| `HIMPRO_CODE_STATUS` | ว่าง | รหัส `oqueue.status` ที่หมายถึงรอคัดกรอง |
| `HIMPRO_CODE_OLDNEW`, `HIMPRO_CODE_COMEIN`, `HIMPRO_CODE_TYPEVISIT` | ว่าง | รหัสตามที่ HIMPRO ใช้ |
| `HIMPRO_CODE_PERIOD_MORNING/AFTERNOON/NIGHT` | ว่าง | รหัสเวร |
| `HIMPRO_PERIOD_MORNING_START` / `..._AFTERNOON_START` | 08:00 / 16:00 | ขอบเขตเวร (ก่อน 08:00 = ดึก) |
| `QFLOW_LAB_MODE` | true (lab) | ใช้ SQLite + ผู้ป่วยสมมติเท่านั้น (ตรวจใน AppServiceProvider) |
| `QFLOW_LAB_PASSWORD` | QFlow-Lab-2026 | รหัสของบัญชี `lab` ที่ LabDemoSeeder สร้าง (เฉพาะ lab) |
| `QFLOW_TRACK_URL` | APP_URL | base URL ที่ใส่ใน QR ของใบนำทาง (ค่าเริ่มต้น `http://localhost/pdhqflow/intranet/public`) |

หน้าศูนย์ซิงก์ → “ความพร้อมเขียน visit + คิว 254” แสดงรายการที่ยังขาดทั้งหมด (key เช่น `code.status`, `default.opd.secret`, `mapping.roomcode`)

## 7. สิ่งที่ต้องยืนยันก่อนเปิดเขียน 254 จริง (ยังค้างจาก workflow_plan.md)

1. **วิธีออกเลข frequency และ queue ของ HIMPRO** — ยังไม่ยืนยัน · โค้ดไม่ยอมเขียนถ้า `HIMPRO_ALLOCATOR` ว่าง · `LockedMaxPlusOneAllocator` มีไว้ให้ใช้เมื่อยืนยันว่า HIMPRO ล็อกแบบเดียวกัน (SELECT … FOR UPDATE) เท่านั้น
2. **queue นับรวมทั้งวันหรือแยกห้อง** — หลักฐาน PK `(regdate, queue)` ของ 251 บ่งชี้ว่านับรวมทั้งวัน · allocator ใช้ `regdate` (ยังต้องยืนยัน)
3. **รหัส oqueue.status / regperiod / oldnew / comein / typevisit** — ตั้งผ่าน env ข้างต้น
4. **ต้องเขียน opd.opd2 หรือไม่** — ยังไม่เขียน
5. **roomcode/clinic/sendScrRoom ของแต่ละจุดบริการ** — กรอกผ่านหน้าจัดการจุดบริการ (lab ใส่ค่าตัวอย่างไว้เท่านั้น)
6. **บัญชี MySQL บน 254 ที่มีสิทธิ์ INSERT เฉพาะ opd.opd / opd.opd2 / opd.oqueue** — ยังไม่ตรวจ; `Hospital::mainPdo()` ใช้ `HIS_MAIN_*`
7. **ตัวอย่างโค้ดเขียน 254 ใน pharmnote** — ยังไม่ตรวจ

## 8. โหมดจริง (ค่าเริ่มต้นปัจจุบัน) และโหมดทดลอง

### 8.1 โหมดจริง — 240 qflow + อ่าน HIMPRO 251

- `intranet/.env` = โปรไฟล์ 240: `DB_CONNECTION=mysql`, `DB_DATABASE=qflow`, `QFLOW_PROFILE=pdhtime`, `QFLOW_INTRANET_ENABLED=true`, `HIMPRO_READ_ENABLED=true`, `HIMPRO_WRITE_*` = false
- migration ล่าสุดรันบน 240 qflow แล้ว (10 migrations; เพิ่ม `service_points.roomcode/clinic/send_scr_room`, คอลัมน์ HIS บน `queue_tickets`, `himpro_write_log.ticket_id/result/...`)
- `PatientDirectory` (synthetic=false เพราะ `QFLOW_LAB_MODE` ไม่ได้เปิด) → `Hospital::patientByHn()` → PDO READ ONLY ไป 251 → `pt.pt` + `pt.ptclass`
- **Thai text**: คอลัมน์ tis620 บน 251 ส่ง byte เดิมมา → `HimproPatientReader` แปลง TIS-620 → UTF-8, แปลง `SX1/SX2` → `1/2`, และถือ `0000-00-00` เป็น "ไม่ระบุวัน" (ไม่หมดอายุ)
- พิสูจน์กับ HN จริงจาก 251 (ไม่ระบุชื่อ/เลขในเอกสาร): 4 สิทธิ์จาก `pt.ptclass` (ไม่ใช่ `ผู้ทดสอบ …`), `Intranet · 240`, ไม่มี console error (`prototype/verify_real_read.mjs`, ภาพ `evidence-v5/21…23`)
- **ตั้งค่าจุดบริการ/รอบเวลาเริ่มต้นบน 240 แล้ว (27 ธ.ค. 2569)**: จุดบริการ `REG` “ลงทะเบียน” ห้องบัตร ตึก OPD1 (prefix `REG`, `roomcode=CARD1`; `clinic`/`send_scr_room` เว้นว่างจนกว่าจะยืนยันกับ HIMPRO 254) · รอบเวลา จ–ศ 08:00–12:00 และ 13:00–16:00 (7 รอบ/วัน รอบละ 10 คิว) วันที่ 28 ธ.ค. 2569 – 26 ก.พ. 2570 = **45 วัน 315 รอบ** · แก้/เพิ่มได้ที่หน้าจัดการจุดบริการ–จัดการช่วงเวลา (`POST /api/v1/slots/bulk`)
- บัญชีเจ้าหน้าที่คือบัญชีเดิม `phartom` (admin) — ถ้าลืมรหัส: `D:\xampp\php\php.exe intranet\artisan staff:reset phartom` (ถามรหัสใหม่แบบซ่อนข้อความ)
- **ไม่เขียน 254**: ทุก gate ยัง false และ `HIMPRO_ALLOCATOR` ว่าง → รับเข้าคิวเป็นโหมดแมนนวล (`his_status=manual`) เหมือนเดิม

### 8.2 โหมดทดลอง (lab, SQLite) — เก็บไว้สำหรับทดสอบ

- สำรองไว้ที่ `intranet/.env.lab.backup` (สลับกลับได้โดยผู้ดูแล; อย่าใช้ข้อมูลจริงในโหมดนี้)
- seed: `php intranet/artisan db:seed --class=LabDemoSeeder --force` (mapping ตัวอย่าง, รอบเวลา 14 วัน, รอบ 00:00–24:00 ของวันนี้, บัญชี `lab` / `QFlow-Lab-2026`)
- ผู้ป่วยสมมติ: `TEST-001` (DEMO), `TEST-002` (2 สิทธิ์ UCS/DEMO), `TEST-003` (ไม่มีสิทธิ์ → หยุด), `TEST-004` (ซ้ำ → หยุด), `TEST-005` (สิทธิ์หมดอายุ → หยุด)
- ภาพ/สคริปต์ lab เดิม (`prototype/verify_lab_workflow.mjs`, `evidence-v5/01…17`) ยังใช้ได้เมื่อสลับ env กลับเป็น lab

## 9. การทดสอบ

- `php intranet/vendor/bin/phpunit` → **40 tests, 741 assertions**
  - `BookingWorkflowTest` 13 tests: จองล่วงหน้า/ห้ามซ้อนวัน, validation, ผู้ป่วย/สิทธิ์, lookup ช่องทาง QR/เลขคิว/HN/ชื่อ, ตรวจซ้ำแล้วชื่อเปลี่ยน → หยุด, เขียน 254 สำเร็จ (ตรวจทุกคอลัมน์), readiness, ambiguous → reconcile, failed → retry, gateway replay, **ติดตามคิวสาธารณะ (ไม่มี HN/ชื่อ; revoke → 404)**, **สร้างรอบเวลาหลายวัน**
  - `HimproIntegrationTest` เพิ่ม test แปลง TIS-620 / zero date / SX1→1
  - เดิมผ่านทั้งหมด (Queue, Extended, Staff, Himpro, VisitReader, Envelope, Review, Race)
- `prototype/verify_lab_workflow.mjs` (Playwright, lab) → login → จองคิว → ใบนำทาง A5 (QR) → รับเข้าคิว → queue → sync; ไม่มี console error
- `prototype/verify_real_read.mjs` (Playwright, live 240) → HN จริงจาก 251 อ่านได้, หน้า track เปิดได้, ไม่มี console error
- ภาพหลักฐาน: `evidence-v5/`
