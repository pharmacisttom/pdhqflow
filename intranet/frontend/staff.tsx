import HisMapping from "./HisMapping";
import { Account, useStaffSession } from "./account";
import { upcoming } from "./capacity";
import {
  useState,
  useEffect,
  useRef,
  type ReactNode,
  type FormEvent,
} from "react";
import { NavLink, useLocation, useNavigate, useSearchParams } from "react-router-dom";
import { useQuery, useQueryClient } from "@tanstack/react-query";
import { tableFeatures, useTable } from "@tanstack/react-table";
import { History } from "lucide-react";
import { QRCodeSVG } from "qrcode.react";
import { toast } from "sonner";
import Swal from "sweetalert2";
import {
  Activity,
  ArrowRight,
  ArrowRightLeft,
  BadgeCheck,
  BarChart3,
  BookOpen,
  CalendarDays,
  Check,
  ChevronRight,
  Clock3,
  CloudCog,
  Download,
  FolderSearch,
  Hospital,
  LayoutDashboard,
  LogOut,
  MapPinned,
  Megaphone,
  Menu,
  Monitor,
  Moon,
  Navigation,
  Pause,
  Play,
  Plus,
  Printer,
  RefreshCw,
  ScanLine,
  Search,
  ShieldCheck,
  SkipForward,
  Sun,
  Ticket,
  UserRoundCheck,
  Users,
  X,
  type LucideIcon,
} from "lucide-react";
import { api } from "./api";
import "./staff.css";

type Point = {
  code: string;
  name: string;
  room: string;
  open: boolean;
  prefix?: string;
  building?: string;
  floor?: string;
  english?: string;
  description?: string;
  roomcode?: string | null;
  clinic?: string | null;
  send_scr_room?: string | null;
  public_board?: boolean;
};
type Slot = {
  id: number;
  point: string;
  date: string;
  start: string;
  end: string;
  capacity: number;
  used: number;
  open: boolean;
  reserved: number;
  remaining?: number;
};
type TicketRow = {
  id: number;
  journey: string;
  hn: string;
  name: string;
  number: string;
  point: string;
  date: string;
  start: string;
  end: string;
  state: string;
  priority: boolean;
  version: number;
  checked_in_at?: string;
  called_at?: string;
  completed_at?: string;
  slot?: number | null;
  class_code?: string | null;
  class_listno?: number | null;
  his_status?: string | null;
  his_frequency?: number | null;
  his_queue?: number | null;
  his_oqueue_status?: string | null;
  his_written_at?: string | null;
  his_verified_at?: string | null;
  his_verify?: string | null;
  his_attempt?: number | null;
};
type Board = { tickets: TicketRow[]; points: Point[]; slots: Slot[] };
type Sheet = TicketRow & {
  room: string;
  building?: string;
  floor?: string;
  token: string;
  steps: TicketRow[];
};
type Run = (task: () => Promise<unknown>, success?: string) => Promise<void>;
const stateNames: Record<string, string> = {
  BOOKED: "จองคิวแล้ว",
  ISSUED: "ออกคิวแล้ว",
  WAITING_FOR_SLOT: "รอถึงเวลา",
  CHECKED_IN: "เช็กอินแล้ว",
  WAITING: "รอเรียก",
  CALLED: "กำลังเรียก",
  IN_SERVICE: "กำลังบริการ",
  ON_HOLD: "พักคิว",
  SKIPPED: "ข้ามคิว",
  TRANSFERRED: "ส่งต่อแล้ว",
  COMPLETED: "เสร็จสิ้น",
  NO_SHOW: "ไม่มาตามนัด",
  CANCELLED: "ยกเลิก",
};
const done = ["TRANSFERRED", "COMPLETED", "NO_SHOW", "CANCELLED"];
type PatientClass = {
  listno: number;
  ptclass: string;
  insclass_name?: string | null;
  subclass?: string | null;
  classNo?: string | null;
  startdate?: string | null;
  expire?: string | null;
  mainhos?: string | null;
  subhos?: string | null;
  class_default?: number | string | null;
};
type Patient = {
  hn: string;
  fullname: string;
  sex?: string | null;
  dob?: string | null;
  phone?: string | null;
  address?: string | null;
  classes: PatientClass[];
  ambiguous?: boolean;
  review_required?: boolean;
};
const today = () =>
  new Date().toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" });
const addDays = (date: string, days: number) => {
  const d = new Date(date + "T12:00:00+07:00");
  d.setDate(d.getDate() + days);
  return d.toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" });
};
const sexName = (s?: string | null) =>
  s === "1" ? "ชาย" : s === "2" ? "หญิง" : s ? s : "—";
const ageYears = (dob?: string | null) => {
  if (!dob) return null;
  const b = new Date(dob + "T12:00:00+07:00");
  if (isNaN(b.getTime())) return null;
  const n = new Date();
  let a = Number(n.toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" }).slice(0, 4)) -
    Number(dob.slice(0, 4));
  if (dob.slice(5) > n.toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" }).slice(5))
    a -= 1;
  return a;
};
const classActive = (c: PatientClass, date: string) =>
  (!c.startdate || c.startdate.slice(0, 10) <= date) &&
  (!c.expire || c.expire.slice(0, 10) >= date);
const hisLabel = (t: TicketRow) => {
  if (t.his_status === "confirmed")
    return (
      "บันทึก HIMPRO 254 แล้ว · ครั้งที่ " +
      t.his_frequency +
      " · คิว HIS " +
      t.his_queue +
      (t.his_verify === "matched"
        ? " · ตรวจซ้ำ 251 ตรง"
        : t.his_verify === "mismatch"
          ? " · ตรวจซ้ำ 251 ไม่ตรง"
          : t.his_verify === "pending"
            ? " · รอตรวจซ้ำ 251"
            : "")
    );
  if (t.his_status === "manual") return "รับเข้าคิวแบบแมนนวล (ยังไม่เขียน HIS 254)";
  if (t.his_status === "ambiguous")
    return "ส่งเขียน 254 ไม่แน่ชัด · รอเวชระเบียนกระทบยอด (ห้ามส่งซ้ำ)";
  if (t.his_status === "failed") return "กระทบยอดแล้วไม่พบใน HIMPRO · กดรับเข้าคิวเพื่อลองใหม่ได้";
  return "";
};
const dateThai = (date: string) =>
  new Date(date + "T12:00:00+07:00").toLocaleDateString("th-TH", {
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: "Asia/Bangkok",
  });
const range = (s: Slot | TicketRow) =>
  s.start && s.end
    ? s.start.slice(0, 5) + " – " + s.end.slice(0, 5)
    : "นอกช่วงเวลา";
const nameOf = (points: Point[], code: string) =>
  points.find((p) => p.code === code)?.name || code;
const info = (e: unknown) =>
  e instanceof Error ? e.message : "เชื่อมต่อไม่ได้ กรุณาลองใหม่";
const fields = (e: FormEvent<HTMLFormElement>) => {
  e.preventDefault();
  return Object.fromEntries(new FormData(e.currentTarget)) as Record<
    string,
    string
  >;
};
async function confirmAction(title: string, text = "", reason = false) {
  const { isConfirmed, value } = await Swal.fire({
    titleText: title,
    text,
    showCancelButton: true,
    focusCancel: true,
    confirmButtonText: "ยืนยัน",
    cancelButtonText: "ย้อนกลับ",
    confirmButtonColor: "#087f73",
    ...(reason
      ? {
          input: "text" as const,
          inputLabel: "เหตุผล (งดระบุข้อมูลส่วนตัว)",
          inputAttributes: { maxlength: "160" },
          inputValidator: (s: string) => (s.trim() ? null : "กรุณาระบุเหตุผล"),
        }
      : {}),
  });
  return isConfirmed ? (reason ? String(value).trim() : true) : false;
}
function SelectPoint({
  points,
  value,
  set,
  all = false,
  label = "จุดบริการ",
}: {
  points: Point[];
  value: string;
  set: (s: string) => void;
  all?: boolean;
  label?: string;
}) {
  return (
    <select
      aria-label={label}
      value={value}
      onChange={(e) => set(e.target.value)}
      required={!all}
    >
      {all ? (
        <option value="">ทุกจุดบริการ</option>
      ) : (
        <option value="" disabled>
          เลือกจุดบริการ
        </option>
      )}
      {points.map((p) => (
        <option key={p.code} value={p.code}>
          {p.name}
          {p.open !== undefined && !p.open ? " • ปิด" : ""}
        </option>
      ))}
    </select>
  );
}
function Empty({ children }: { children: ReactNode }) {
  return (
    <div className="sf-empty">
      <Ticket size={30} />
      {children}
    </div>
  );
}
function Status({ state }: { state: string }) {
  return (
    <span className={"sf-pill " + state}>{stateNames[state] || state}</span>
  );
}
function Clock() {
  const [now, set] = useState(new Date());
  useEffect(() => {
    const i = setInterval(() => set(new Date()), 1000);
    return () => clearInterval(i);
  }, []);
  return (
    <time>
      {now.toLocaleTimeString("th-TH", { timeZone: "Asia/Bangkok" })} น.
    </time>
  );
}
function Brand() {
  return (
    <div className="sf-brand">
      <span className="sf-brandmark">
        <img
          src="./ui/brand/pdh-logo-256.png"
          alt="ตราโรงพยาบาลปลวกแดง"
          width={46}
          height={46}
        />
      </span>
      <div>
        PDH <b>QFlow</b>
        <small>โรงพยาบาลปลวกแดง</small>
      </div>
    </div>
  );
}

function Metrics({ rows }: { rows: TicketRow[] }) {
  const list: [string, number, LucideIcon, string][] = [
    ["คิวทั้งหมด", rows.length, Ticket, "teal"],
    [
      "รอเรียก",
      rows.filter((t) => t.state === "WAITING").length,
      Clock3,
      "gold",
    ],
    [
      "กำลังเรียก / บริการ",
      rows.filter((t) => ["CALLED", "IN_SERVICE"].includes(t.state)).length,
      Activity,
      "blue",
    ],
    [
      "เสร็จสิ้น",
      rows.filter((t) => t.state === "COMPLETED").length,
      BadgeCheck,
      "lime",
    ],
  ];
  return (
    <div className="sf-metrics">
      {list.map(([s, n, I, c]) => (
        <section className={c} key={s}>
          <i>
            <I size={23} />
          </i>
          <div>
            {s}
            <strong>{n.toLocaleString("th-TH")}</strong>
          </div>
        </section>
      ))}
    </div>
  );
}

function Capacity({ slots, points }: { slots: Slot[]; points: Point[] }) {
  return (
    <section className="sf-pad">
      <h2>
        <CalendarDays /> ความจุรอบนี้และรอบถัดไป
      </h2>
      {!slots.length ? (
        <Empty>ไม่มีช่วงเวลาที่เหลือสำหรับวันนี้</Empty>
      ) : (
        slots.slice(0, 6).map((s) => {
          const pct = s.capacity
            ? Math.min(100, ((s.used + s.reserved) * 100) / s.capacity)
            : 0;
          return (
            <div className="sf-slot" key={s.id}>
              <small>
                {nameOf(points, s.point)}
                {s.reserved ? " · สำรอง " + s.reserved : ""}
              </small>
              <div className="sf-row">
                <b>{range(s)}</b>
                <span>{s.open ? s.used + " / " + s.capacity : "ปิด"}</span>
              </div>
              <div className="sf-track">
                <div
                  style={{
                    width: pct + "%",
                    background: pct >= 95 ? "#ce7422" : undefined,
                  }}
                />
              </div>
            </div>
          );
        })
      )}
    </section>
  );
}

function Issue({
  points,
  run,
  print,
  admin,
  bookingDays,
}: {
  points: Point[];
  run: Run;
  print: (t: TicketRow) => Promise<void>;
  admin: boolean;
  bookingDays: number;
}) {
  const [hnValue, changeHn] = useState("");
  const [patient, setPatient] = useState<Patient | null | undefined>(undefined);
  const [searched, setSearched] = useState("");
  const [listno, setListno] = useState<number | null>(null);
  const [point, setPoint] = useState("");
  const [date, setDate] = useState(today());
  const [slotId, setSlotId] = useState<number | null>(null);
  const [priority, setPriority] = useState(false);
  const slots = useQuery({
    queryKey: ["booking-slots", date],
    queryFn: () => api("slots?date=" + encodeURIComponent(date)),
    retry: false,
    enabled: !!date,
  });
  const slotList: Slot[] = slots.data?.slots ?? [];
  const pointSlots = slotList.filter((s) => s.point === point);
  useEffect(() => setSlotId(null), [point, date]);
  const chosenClass = patient?.classes.find((c) => c.listno === listno) || null;
  const canSubmit =
    !!patient &&
    !patient.ambiguous &&
    !!chosenClass &&
    classActive(chosenClass, date) &&
    !!point &&
    !!slotId &&
    searched === hnValue.trim();

  function lookup() {
    const hn = hnValue.trim();
    if (!hn) return;
    run(async () => {
      const result = await api("himpro/patient-lookup", { hn });
      setPatient(result.patient);
      setSearched(hn);
      setListno(
        result.patient?.classes?.length ? result.patient.classes[0].listno : null,
      );
    });
  }

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    if (!patient || !chosenClass || !slotId || !point) return;
    const { reason } = fields(e);
    run(async () => {
      const slot = pointSlots.find((s) => s.id === slotId);
      if (
        !(await confirmAction(
          "ยืนยันการจองคิว",
          patient.fullname +
            " · " +
            nameOf(points, point) +
            " · " +
            dateThai(date) +
            (slot ? " · " + range(slot) + " น." : "") +
            (priority ? " · คิวเร่งด่วน" : ""),
        ))
      )
        return;
      const row = await api("tickets", {
        hn: patient.hn,
        point,
        date,
        slot_id: slotId,
        listno: chosenClass.listno,
        verified: true,
        priority,
        reason: reason || undefined,
      });
      toast.success("จองคิว " + row.number + " แล้ว · " + dateThai(date));
      await print(row);
    });
  }

  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>
          <UserRoundCheck /> จองคิวล่วงหน้า · ลงทะเบียนรับบริการ
        </h2>
        <p>
          ตรวจสอบผู้ป่วยจาก HIMPRO 251 (pt.pt / pt.ptclass) แล้วเลือกจุดบริการ
          วันที่ และรอบเวลาที่ว่าง — ระบบบันทึกคิวใน QFlow และออก QR โดยยังไม่เขียน
          HIMPRO จนกว่าจะกด “รับเข้าคิว” ในวันนัด
        </p>
        <div className="sf-steps3">
          <span>
            <b>1</b> ตรวจสอบผู้ป่วย
          </span>
          <span>
            <b>2</b> เลือกวันและรอบเวลา
          </span>
          <span>
            <b>3</b> ยืนยันและพิมพ์ใบนำทาง
          </span>
        </div>
        {!points.some((p) => p.open) && (
          <div className="sf-alert sf-warn">
            ยังไม่มีจุดบริการที่เปิดให้จอง — ผู้ดูแลต้องเพิ่มจุดบริการที่เมนู “จัดการจุดบริการ”
            แล้วเปิดรอบเวลาที่เมนู “จัดการช่วงเวลา” (หรือใช้ “เปิดรอบเวลาหลายวันล่วงหน้า”) ก่อนออกคิว
          </div>
        )}
        <form className="sf-form" onSubmit={submit}>
          <label>
            HN · ค้นจาก HIMPRO 251
            <div className="sf-inline">
              <input
                required
                name="hn"
                placeholder="กรอก HN ตามบัตรโรงพยาบาล"
                value={hnValue}
                onChange={(e) => {
                  changeHn(e.target.value.toUpperCase());
                  setPatient(undefined);
                  setListno(null);
                  setSearched("");
                }}
                maxLength={30}
                pattern="[A-Z0-9\-]{1,30}"
              />
              <button type="button" disabled={!hnValue.trim()} onClick={lookup}>
                <Search /> ตรวจสอบผู้ป่วย
              </button>
            </div>
          </label>
          {patient === null && (
            <div className="sf-alert sf-warn">
              ไม่พบ HN นี้ใน HIMPRO 251 · กรุณาตรวจสอบกับเวชระเบียน
              (ยังไม่มีการจองคิว)
            </div>
          )}
          {patient && (
            <div className="sf-patient">
              <div className="sf-row">
                <strong>{patient.fullname}</strong>
                <span className="sf-chip">HN {patient.hn}</span>
              </div>
              <div className="sf-kv">
                <span>
                  วันเกิด{" "}
                  <b>
                    {patient.dob || "—"}
                    {ageYears(patient.dob) !== null
                      ? " (" + ageYears(patient.dob) + " ปี)"
                      : ""}
                  </b>
                </span>
                <span>
                  เพศ <b>{sexName(patient.sex)}</b>
                </span>
                <span>
                  โทรศัพท์ <b>{patient.phone || "—"}</b>
                </span>
                <span>
                  ที่อยู่ <b>{patient.address || "—"}</b>
                </span>
              </div>
              {patient.ambiguous && (
                <div className="sf-alert sf-warn">
                  พบข้อมูลผู้ป่วยซ้ำใน HIMPRO 251 ·
                  กรุณาส่งเวชระเบียนตรวจสอบ ยังไม่สามารถจองคิวได้
                </div>
              )}
              {!patient.classes.length ? (
                <div className="sf-alert sf-warn">
                  ไม่พบสิทธิ์การรักษาใน HIMPRO 251 (pt.ptclass) ·
                  กรุณาส่งเวชระเบียนตรวจสอบ
                </div>
              ) : (
                <fieldset className="sf-classes">
                  <legend>สิทธิ์การรักษาที่จะใช้ในวันนัด · pt.ptclass + hos.insclasses</legend>
                  {patient.classes.map((c) => {
                    const valid = classActive(c, date);
                    return (
                      <label
                        key={c.listno}
                        className={
                          "sf-class" +
                          (listno === c.listno ? " sf-active" : "") +
                          (valid ? "" : " sf-off")
                        }
                      >
                        <input
                          type="radio"
                          name="ptclass"
                          checked={listno === c.listno}
                          onChange={() => setListno(c.listno)}
                          disabled={!valid}
                        />
                        <span>
                          <b>{c.ptclass}</b>
                          {c.insclass_name ? " · " + c.insclass_name : ""}
                          {c.subclass ? " · " + c.subclass : ""}
                          {c.classNo ? " · เลขที่ " + c.classNo : ""}
                          <small>
                            เริ่ม {c.startdate || "—"} · หมดอายุ{" "}
                            {c.expire || "ไม่ระบุ"} · หลัก {c.mainhos || "—"} /
                            รอง {c.subhos || "—"}
                            {!valid ? " · ไม่ครอบคลุมวันที่นัด" : ""}
                          </small>
                        </span>
                      </label>
                    );
                  })}
                </fieldset>
              )}
            </div>
          )}
          <div className="sf-two">
            <label>
              จุดบริการ
              <SelectPoint
                points={points.filter((p) => p.open)}
                value={point}
                set={setPoint}
              />
            </label>
            <label>
              วันที่นัด
              <input
                type="date"
                name="date"
                required
                value={date}
                min={today()}
                max={addDays(today(), bookingDays)}
                onChange={(e) => setDate(e.target.value)}
              />
            </label>
          </div>
          <fieldset className="sf-slots">
            <legend>
              รอบเวลาที่ว่าง{" "}
              {point ? "· " + nameOf(points, point) : "· เลือกจุดบริการก่อน"}
            </legend>
            {!point ? (
              <p>เลือกจุดบริการเพื่อดูรอบว่างของวันที่นัด</p>
            ) : slots.isLoading ? (
              <p>กำลังโหลดรอบเวลา…</p>
            ) : slots.isError ? (
              <p>{info(slots.error)}</p>
            ) : pointSlots.length === 0 ? (
              <div className="sf-alert sf-warn">
                ไม่มีรอบว่างในวันที่เลือก · กรุณาเลือกวันหรือจุดบริการอื่น
              </div>
            ) : (
              <div className="sf-slotpick">
                {pointSlots.map((s) => (
                  <button
                    type="button"
                    key={s.id}
                    className={"sf-slotbtn" + (slotId === s.id ? " sf-active" : "")}
                    onClick={() => setSlotId(s.id)}
                  >
                    <b>{range(s)} น.</b>
                    <small>
                      เหลือ{" "}
                      {s.remaining ?? s.capacity - s.reserved - s.used} จาก{" "}
                      {s.capacity} คิว
                    </small>
                  </button>
                ))}
              </div>
            )}
          </fieldset>
          {admin && (
            <label className="sf-check">
              <input
                type="checkbox"
                checked={priority}
                onChange={(e) => setPriority(e.target.checked)}
              />{" "}
              คิวเร่งด่วนตามผลการคัดกรอง
            </label>
          )}
          {priority && (
            <label>
              เหตุผล
              <input required name="reason" maxLength={160} />
            </label>
          )}
          <label className="sf-check">
            <input type="checkbox" required /> ตรวจสอบชื่อ วันเกิด เพศ
            และสิทธิ์ตรงกับผู้ป่วย/เอกสารแล้ว
          </label>
          <button className="sf-main" disabled={!canSubmit}>
            <Ticket /> ยืนยันการจองคิวและพิมพ์ใบนำทาง
          </button>
        </form>
      </section>
      <section className="sf-pad">
        <h2>
          <CalendarDays /> สรุปการนัด
        </h2>
        <div className="sf-list">
          <div className="sf-row">
            ผู้ป่วย{" "}
            <b>{patient ? patient.fullname : "ยังไม่ได้ตรวจสอบ"}</b>
          </div>
          <div className="sf-row">
            จุดบริการ{" "}
            <b>{point ? nameOf(points, point) : "—"}</b>
          </div>
          <div className="sf-row">
            วันที่นัด <b>{dateThai(date)}</b>
          </div>
          <div className="sf-row">
            รอบเวลา{" "}
            <b>
              {pointSlots.find((s) => s.id === slotId)
                ? range(pointSlots.find((s) => s.id === slotId)!) + " น."
                : "—"}
            </b>
          </div>
          <div className="sf-row">
            สิทธิ์{" "}
            <b>
              {chosenClass
                ? chosenClass.ptclass +
                  (chosenClass.insclass_name ? " · " + chosenClass.insclass_name : "") +
                  (chosenClass.classNo ? " · " + chosenClass.classNo : "")
                : "—"}
            </b>
          </div>
        </div>
        <div className="sf-alert">
          หลังยืนยัน ระบบจะออกเลขคิวนัดและ QR ใบนำทางให้ผู้ป่วย
          ผู้ป่วยไม่ต้องยื่นบัตรก่อนในวันนัด — เจ้าหน้าที่สแกน QR
          หรือค้นเลขคิวที่หน้า “รับเข้าคิว” แล้วตรวจ HIMPRO 251 ซ้ำอีกครั้งก่อนกดรับเข้าคิว
        </div>
        <div className="sf-alert sf-warn">
          ยังไม่มีการเขียน visit หรือคิวลง HIMPRO 254 ในขั้นตอนการจองนี้
        </div>
      </section>
    </div>
  );
}

function Queue({
  board,
  control,
  run,
  print,
  admin,
  day,
}: {
  board: Board;
  control: boolean;
  run: Run;
  print: (t: TicketRow) => Promise<void>;
  admin: boolean;
  day: string;
}) {
  const { points, tickets, slots } = board;
  const [point, setPoint] = useState(""),
    [find, setFind] = useState(""),
    [filter, setFilter] = useState(""),
    [selected, select] = useState<number>(),
    [dest, setDest] = useState("");
  const rows = tickets.filter((t) => !point || t.point === point);
  const visible = rows.filter(
    (t) =>
      (!filter || filter === t.state) &&
      [t.number, t.hn, t.name].some((x) =>
        x?.toLowerCase().includes(find.toLowerCase().trim()),
      ),
  );
  const row =
    visible.find((t) => t.id === selected) ||
    visible.find((t) => !done.includes(t.state)) ||
    visible[0];
  const navigate = useNavigate();
  function act(t: TicketRow, key: string, label: string, reason = false) {
    run(async () => {
      const earlyLate =
        key === "checkin" &&
        t.start &&
        t.end &&
        (() => {
          const now = new Date()
            .toLocaleTimeString("en-GB", { timeZone: "Asia/Bangkok" })
            .slice(0, 5);
          return now < t.start || now >= t.end;
        })();
      const ask = reason || !!earlyLate;
      const reply = await confirmAction(
        label + " • " + t.number,
        earlyLate
          ? "มาถึงนอกช่วงเวลาที่กำหนด"
          : key === "transfer" || key === "parallel"
            ? nameOf(points, dest)
            : nameOf(points, t.point),
        ask,
      );
      if (!reply) return;
      const updated = await api("tickets/" + t.id + "/" + key, {
        version: t.version,
        ...(ask ? { reason: reply } : {}),
        ...(key === "transfer" || key === "parallel" ? { point: dest } : {}),
      });
      if (key === "transfer" || key === "parallel") {
        setPoint("");
        setDest("");
        setFilter("");
        setFind("");
      }
      select(updated.id || t.id);
      toast.success(label + " สำเร็จ");
    });
  }
  function actions(t: TicketRow) {
    const is = (...s: string[]) => s.includes(t.state);
    const btn = (
      key: string,
      label: string,
      I: LucideIcon,
      reason = false,
      main = false,
    ) => (
      <button
        className={main ? "sf-main" : ""}
        onClick={() => act(t, key, label, reason)}
      >
        <I />
        {label}
      </button>
    );
    return (
      <section className="sf-pad sf-detail">
        <div className="sf-row">
          <strong>{t.number}</strong>
          <Status state={t.state} />
        </div>
        <h3>{t.name}</h3>
        <p>
          HN {t.hn} · {nameOf(points, t.point)}
          <br />
          {range(t)} น.
          {t.his_status ? (
            <>
              <br />
              <span className={"sf-his " + (t.his_status || "")}>{hisLabel(t)}</span>
            </>
          ) : null}
        </p>
        <div className="sf-actions">
          {is("BOOKED", "ISSUED", "WAITING_FOR_SLOT") &&
            (t.date === today() ? (
              <button
                className="sf-main"
                onClick={() => navigate("/arrival?ticket=" + t.id)}
              >
                <ScanLine /> รับเข้าคิว
              </button>
            ) : (
              <small>
                นัดวันที่ {dateThai(t.date)} · ยังไม่ถึงวันนัด
                (รับเข้าคิวได้ในวันที่นัด)
              </small>
            ))}
          {is("WAITING") && btn("call", "เรียกคิว", Megaphone, false, true)}
          {is("CALLED") && (
            <>
              {btn("start", "เริ่มบริการ", Play, false, true)}
              {btn("recall", "เรียกซ้ำ", Megaphone)}
            </>
          )}
          {is("CALLED", "WAITING") && (
            <>
              {btn("hold", "พักคิว", Pause, true)}
              {btn("skip", "ข้ามคิว", SkipForward, true)}
            </>
          )}
          {is("ON_HOLD", "SKIPPED") &&
            btn("restore", "กลับเข้าคิว", RefreshCw, false, true)}
          {is("IN_SERVICE") && btn("complete", "เสร็จสิ้น", Check, false, true)}
          <button
            onClick={() =>
              run(async () => {
                const data = await api("tickets/" + t.id + "/patient");
                const p = data.patient,
                  b = data.booked,
                  c = data.booked.class || {};
                const message = [
                  "HN " + data.hn,
                  p ? p.fullname + " · " + sexName(p.sex) + " · เกิด " + (p.dob || "—") : "ไม่พบผู้ป่วยใน HIMPRO 251",
                  "สิทธิ์ที่ยืนยัน " + (c.ptclass || "—") + (c.insclass_name ? " · " + c.insclass_name : "") + (c.classNo ? " · " + c.classNo : "") + " · หมดอายุ " + (c.expire || "—"),
                  "ยืนยันตัวตนโดย " + (b.verified_by || "—") + " · " + (b.verified_at || ""),
                  "ตรวจซ้ำ HIMPRO 251: " + (data.ok ? "ตรง" : data.reasons.join(" · ")),
                  data.mode === "himpro254" ? "โหมดรับเข้าคิว: เขียน HIMPRO 254" : "โหมดรับเข้าคิว: แมนนวล (ยังไม่เขียน HIS 254)",
                  t.his_status ? hisLabel(t) : "",
                ]
                  .filter(Boolean)
                  .join("\n");
                await Swal.fire({
                  titleText: "ข้อมูลรับบริการ " + t.number,
                  text: message,
                  confirmButtonText: "ปิด",
                  confirmButtonColor: "#087f73",
                  timer: 60000,
                });
              })
            }
          >
            <UserRoundCheck />
            ข้อมูลรับบริการ
          </button>
          <button onClick={() => run(() => print(t))}>
            <Printer /> ใบนำทาง A5
          </button>
        </div>
        {is("IN_SERVICE") && (
          <div className="sf-box">
            <h3>ส่งต่อตามคำสั่งที่ได้รับ</h3>
            <SelectPoint
              points={points.filter((p) => p.open)}
              value={dest}
              set={setDest}
              label="จุดบริการถัดไป"
            />
            <button
              disabled={!dest}
              onClick={() => act(t, "transfer", "ส่งต่อ", true)}
            >
              <ArrowRightLeft /> ส่งต่อ
            </button>
          </div>
        )}
        {!done.includes(t.state) && (
          <div className="sf-box">
            <h3>เพิ่มขั้นตอนขนาน</h3>
            <SelectPoint
              points={points.filter(
                (p) =>
                  p.open &&
                  !tickets.some(
                    (x) =>
                      x.journey === t.journey &&
                      x.point === p.code &&
                      !done.includes(x.state),
                  ),
              )}
              value={dest}
              set={setDest}
              label="จุดบริการเพิ่มเติม"
            />
            <button
              disabled={!dest}
              onClick={() => act(t, "parallel", "เพิ่มขั้นตอนขนาน", true)}
            >
              <ArrowRightLeft /> ออกคิวขนาน
            </button>
          </div>
        )}
        <details>
          <summary>เส้นทางผู้ป่วย</summary>
          {tickets
            .filter((x) => x.journey === t.journey)
            .sort((a, b) => a.id - b.id)
            .map((x) => (
              <p key={x.id}>
                {x.number} · {nameOf(points, x.point)}
                <br />
                <Status state={x.state} />
              </p>
            ))}
        </details>
        {!done.includes(t.state) && (
          <details>
            <summary>จัดการเพิ่มเติม</summary>
            <div className="sf-actions">
              {is("ISSUED", "WAITING_FOR_SLOT", "SKIPPED", "CALLED") &&
                btn("absent", "ไม่มาตามนัด", Clock3, true)}
              {!is("IN_SERVICE") && btn("cancel", "ยกเลิกคิว", X, true)}
              {admin && (
                <>
                  {btn("revoke", "ระงับ QR", X, true)}
                  {btn("replace", "เปลี่ยน QR", RefreshCw, true)}
                </>
              )}
            </div>
          </details>
        )}
      </section>
    );
  }
  return (
    <>
      <div className="sf-row sf-toolbar">
        <SelectPoint
          points={points}
          value={point}
          set={(p) => {
            setPoint(p);
            select(undefined);
          }}
          all
        />
        <div className="sf-actions">
          {control && (
            <button
              disabled={!point}
              title="เลือกจุดบริการก่อนเรียกคิว"
              onClick={() =>
                run(async () => {
                  const t = await api("call-next", { point });
                  setFilter("");
                  setFind("");
                  select(t.id);
                  toast.success("เรียก " + t.number);
                })
              }
            >
              <Megaphone /> เรียกคิวถัดไป
            </button>
          )}
          <button className="sf-main" onClick={() => navigate("/issue")}>
            <Plus /> จองคิว / ลงทะเบียนรับบริการ
          </button>
        </div>
      </div>
      <Metrics rows={rows} />
      <div className="sf-grid">
        <section>
          <div className="sf-pad">
            <div className="sf-row">
              <h2>
                <Users /> รายการคิว {day === today() ? "วันนี้" : dateThai(day)}
              </h2>
              <small>{visible.length} รายการ</small>
            </div>
            <div className="sf-filters">
              <div className="sf-search">
                <Search />
                <input
                  aria-label="ค้นหาคิว"
                  value={find}
                  placeholder="ค้นหาเลขคิว HN หรือชื่อ"
                  onChange={(e) => setFind(e.target.value)}
                />
              </div>
              <select
                aria-label="กรองสถานะ"
                value={filter}
                onChange={(e) => setFilter(e.target.value)}
              >
                <option value="">ทุกสถานะ</option>
                {Object.entries(stateNames).map(([s, n]) => (
                  <option value={s} key={s}>
                    {n}
                  </option>
                ))}
              </select>
            </div>
          </div>
          {!visible.length ? (
            <Empty>ไม่พบคิวในรายการนี้</Empty>
          ) : (
            <div className="sf-scroll">
              <table>
                <thead>
                  <tr>
                    <th>เลขคิว</th>
                    <th>จุดบริการ</th>
                    <th>ช่วงเวลา</th>
                    <th>สถานะ</th>
                    <th />
                  </tr>
                </thead>
                <tbody>
                  {visible.map((t) => (
                    <tr
                      key={t.id}
                      className={control && row?.id === t.id ? "sf-active" : ""}
                      onClick={() => {
                        select(t.id);
                        setDest("");
                        if (!control) navigate("/queue");
                      }}
                    >
                      <td>
                        <button className="sf-number">
                          {t.number}
                          {!!t.priority && " ⚡"}
                        </button>
                      </td>
                      <td>{nameOf(points, t.point)}</td>
                      <td>{range(t)}</td>
                      <td>
                        <Status state={t.state} />
                      </td>
                      <td>
                        <ChevronRight />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
        {control && row ? (
          actions(row)
        ) : (
          <Capacity
            points={points}
            slots={upcoming(slots).filter((s) => !point || s.point === point)}
          />
        )}
      </div>
    </>
  );
}

function Settings({
  board,
  run,
  slots,
  day,
}: {
  board: Board;
  run: Run;
  slots: boolean;
  day: string;
}) {
  const [point, set] = useState(""),
    [edit, choose] = useState<Point | Slot>(),
    [version, reset] = useState(0);
  const [filter, setFilter] = useState("");
  const formRef = useRef<HTMLFormElement>(null);
  const p = edit as Point | undefined,
    s = edit as Slot | undefined;
  function submit(e: FormEvent<HTMLFormElement>) {
    const f = fields(e);
    run(async () => {
      if (!(await confirmAction("บันทึกการตั้งค่า"))) return;
      if (!f.prefix) delete f.prefix;
      await api(slots ? "slots" : "points", {
        ...f,
        open: !!f.open,
        ...(slots
          ? {
              point,
              capacity: Number(f.capacity),
              reserved: Number(f.reserved),
              id: s?.id,
            }
          : { public_board: !!f.public_board }),
      });
      choose(undefined);
      reset((v) => v + 1);
      toast.success("บันทึกแล้ว");
    });
  }
  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>{slots ? "ตารางวันที่ " + dateThai(day) : "จุดบริการทั้งหมด"}</h2>
        {slots && (
          <SelectPoint
            points={board.points}
            all
            value={point}
            set={(x) => {
              set(x);
              choose(undefined);
            }}
          />
        )}
        {!slots && (
          <div className="sf-map-search">
            <Search size={16} />
            <input
              type="search"
              aria-label="ค้นหาจุดบริการ"
              placeholder="ค้นหาชื่อ รหัส หรือห้องบริการ"
              value={filter}
              onChange={(e) => setFilter(e.target.value)}
            />
          </div>
        )}
        <div className="sf-list">
          {(slots
            ? board.slots.filter((x) => !point || x.point === point)
            : board.points.filter(x => [x.name,x.code,x.room].some(v=>String(v).toLocaleLowerCase().includes(filter.trim().toLocaleLowerCase())))
          ).map((item) => (
            <div className="sf-row" key={"id" in item ? item.id : item.code}>
              <div>
                {"id" in item ? (
                  <>
                    <b>{range(item)}</b>
                    <small>
                      {nameOf(board.points, item.point)} · จัดสรร {item.used} /{" "}
                      {item.capacity}
                    </small>
                  </>
                ) : (
                  <>
                    <b>{item.name}</b>
                    <small>
                      {item.code} · {item.room}
                    </small>
                  </>
                )}
              </div>
              <div className="sf-actions">
                <Status state={item.open ? "เปิด" : "ปิด"} />
                <button
                  onClick={() => {
                    choose(item);
                    if (!slots) requestAnimationFrame(()=>{formRef.current?.scrollIntoView({behavior:"smooth",block:"start"});});
                    if ("point" in item) set(item.point);
                  }}
                >
                  แก้ไข
                </button>
              </div>
            </div>
          ))}
        </div>
      </section>
      <section className="sf-pad">
        <h2>
          {edit ? "แก้ไข" : "เพิ่ม"}
          {slots ? "ช่วงเวลา" : "จุดบริการ"}
        </h2>
        <form ref={formRef}
          key={version + ":" + (s?.id || p?.code || "new")}
          className="sf-form"
          onSubmit={submit}
        >
          {slots ? (
            <>
              <label>
                จุดบริการ
                <SelectPoint
                  points={board.points}
                  value={point}
                  set={(x) => {
                    set(x);
                    choose(undefined);
                  }}
                />
              </label>
              <label>
                วันที่
                <input
                  required
                  type="date"
                  name="date"
                  defaultValue={s?.date || day}
                  min={today()}
                  readOnly
                />
              </label>
              <label>
                เริ่ม
                <input
                  required
                  type="time"
                  name="start"
                  defaultValue={s?.start?.slice(0, 5)}
                  readOnly={!!s}
                />
              </label>
              <label>
                สิ้นสุด
                <input
                  required
                  type="time"
                  name="end"
                  defaultValue={s?.end?.slice(0, 5)}
                />
              </label>
              <label>
                จำนวนคิวสูงสุด
                <input
                  required
                  type="number"
                  min={Math.max(1, s?.used || 0)}
                  name="capacity"
                  defaultValue={s?.capacity || 20}
                />
              </label>
              <label>
                จำนวนสำรอง
                <input
                  required
                  type="number"
                  min={0}
                  name="reserved"
                  defaultValue={s?.reserved || 0}
                />
              </label>
            </>
          ) : (
            <>
              <label>
                รหัสจุดบริการ
                <input
                  required
                  name="code"
                  pattern="[A-Z][A-Z0-9]{0,11}"
                  readOnly={!!p}
                  placeholder="เช่น REG"
                  defaultValue={p?.code}
                />
              </label>
              <label>
                คำนำหน้าคิว
                <input
                  name="prefix"
                  pattern="[A-Z][A-Z0-9]{0,11}"
                  readOnly={!!p}
                  placeholder="ค่าเริ่มต้นตามรหัส"
                  defaultValue={p?.prefix}
                />
              </label>
              <label>
                ชื่อจุดบริการ
                <input required name="name" defaultValue={p?.name} />
              </label>
              <label>
                ห้องหรือช่องบริการ
                <input required name="room" defaultValue={p?.room} />
              </label>
              <label>
                อาคาร
                <input name="building" defaultValue={p?.building || ""} />
              </label>
              <label>
                ชั้น
                <input name="floor" defaultValue={p?.floor || ""} />
              </label>
              <label>
                ชื่อภาษาอังกฤษ
                <input name="english" defaultValue={p?.english || ""} />
              </label>
              <label>
                คำอธิบาย
                <input name="description" defaultValue={p?.description || ""} />
              </label>
              <HisMapping point={p} />
            </>
          )}
          <label className="sf-check">
            <input
              type="checkbox"
              name="open"
              defaultChecked={edit ? !!edit.open : true}
            />{" "}
            เปิดให้บริการ
          </label>
          {!slots && (
            <label className="sf-check">
              <input
                type="checkbox"
                name="public_board"
                defaultChecked={!!p?.public_board}
              />{" "}
              แสดงจุดนี้บนกระดานคิวสาธารณะ (ไม่แสดงชื่อ/HN)
            </label>
          )}
          <button className="sf-main">บันทึก</button>
          {edit && (
            <button type="button" onClick={() => choose(undefined)}>
              ยกเลิกการแก้ไข
            </button>
          )}
        </form>
      </section>
      {slots && <BulkSlots points={board.points} run={run} day={day} />}
    </div>
  );
}

function BulkSlots({
  points,
  run,
  day,
}: {
  points: Point[];
  run: Run;
  day: string;
}) {
  const [point, setPoint] = useState("");
  const [days, setDays] = useState<number[]>([1, 2, 3, 4, 5]);
  const weekdays: [number, string][] = [
    [1, "จันทร์"],
    [2, "อังคาร"],
    [3, "พุธ"],
    [4, "พฤหัสบดี"],
    [5, "ศุกร์"],
    [6, "เสาร์"],
    [7, "อาทิตย์"],
  ];
  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = fields(e);
    run(async () => {
      if (
        !(await confirmAction(
          "สร้างรอบเวลาหลายวัน",
          nameOf(points, point) +
            " · " +
            f.from +
            " ถึง " +
            f.to +
            " · " +
            f.start +
            "–" +
            f.end +
            " · " +
            f.capacity +
            " คิว/รอบ",
        ))
      )
        return;
      const r = await api("slots/bulk", {
        point,
        from: f.from,
        to: f.to,
        start: f.start,
        end: f.end,
        capacity: Number(f.capacity),
        days,
        open: true,
      });
      toast.success(
        "สร้างรอบเวลา " +
          r.created +
          " รอบ" +
          (r.skipped ? " · ข้าม " + r.skipped + " วันที่เวลาซ้อนอยู่" : ""),
      );
    });
  }
  return (
    <section className="sf-pad" style={{ gridColumn: "1 / -1" }}>
      <h2>
        <CalendarDays /> เปิดรอบเวลาหลายวันล่วงหน้า
      </h2>
      <p>
        เพิ่มรอบเวลาให้จุดบริการตามช่วงวันที่และวันในสัปดาห์ที่เลือก ·
        ระบบข้ามวันที่มีรอบเวลาซ้อนอยู่แล้ว
      </p>
      <form className="sf-form sf-bulk" onSubmit={submit}>
        <div className="sf-two">
          <label>
            จุดบริการ
            <SelectPoint points={points} value={point} set={setPoint} />
          </label>
          <label>
            จำนวนคิวสูงสุดต่อรอบ
            <input required type="number" min={1} name="capacity" defaultValue={20} />
          </label>
        </div>
        <div className="sf-two">
          <label>
            ตั้งแต่วันที่
            <input required type="date" name="from" defaultValue={day} min={today()} />
          </label>
          <label>
            ถึงวันที่
            <input
              required
              type="date"
              name="to"
              defaultValue={addDays(day, 13)}
              min={today()}
            />
          </label>
        </div>
        <div className="sf-two">
          <label>
            เริ่ม
            <input required type="time" name="start" defaultValue="08:00" />
          </label>
          <label>
            สิ้นสุด
            <input required type="time" name="end" defaultValue="16:00" />
          </label>
        </div>
        <fieldset className="sf-slots">
          <legend>วันที่เปิดให้บริการในสัปดาห์</legend>
          <div className="sf-weekdays">
            {weekdays.map(([n, label]) => (
              <label key={n} className="sf-check">
                <input
                  type="checkbox"
                  checked={days.includes(n)}
                  onChange={(e) =>
                    setDays(
                      e.target.checked
                        ? [...days, n].sort((a, b) => a - b)
                        : days.filter((x) => x !== n),
                    )
                  }
                />
                {label}
              </label>
            ))}
          </div>
        </fieldset>
        <button className="sf-main" disabled={!point || days.length === 0}>
          <CalendarDays /> สร้างรอบเวลาตามช่วงที่เลือก
        </button>
      </form>
    </section>
  );
}

function Reports({ board, day }: { board: Board; day: string }) {
  const [point, set] = useState("");
  const [from, setFrom] = useState(day);
  const [to, setTo] = useState(day);
  const agg = useQuery({
    queryKey: ["reports", from, to, point],
    queryFn: () =>
      api(
        "reports?from=" +
          encodeURIComponent(from) +
          "&to=" +
          encodeURIComponent(to) +
          (point ? "&point=" + encodeURIComponent(point) : ""),
      ),
    retry: false,
  });
  const rows = board.tickets.filter((t) => !point || t.point === point);
  const times = rows
    .filter((t) => t.checked_in_at && t.called_at)
    .map(
      (t) =>
        (Date.parse(t.called_at!.replace(" ", "T")) -
          Date.parse(t.checked_in_at!.replace(" ", "T"))) /
        60000,
    )
    .filter((x) => x >= 0)
    .sort((a, b) => a - b);
  const n = times.length;
  const chart = useRef<HTMLDivElement>(null);
  useEffect(() => {
    let cancelled = false,
      dispose = () => {};
    import("echarts").then((ec) => {
      if (cancelled || !chart.current) return;
      const points = board.points.filter((p) => !point || p.code === point);
      const instance = ec.init(chart.current);
      const observer = new ResizeObserver(() => instance.resize());
      observer.observe(chart.current);
      instance.setOption({
        grid: { left: 12, right: 30, top: 20, bottom: 16, containLabel: true },
        xAxis: { type: "value", minInterval: 1 },
        yAxis: {
          type: "category",
          axisLabel: { fontFamily: "Noto Sans Thai", color: "#64748b" },
          data: points.map((p) => p.name),
        },
        series: [
          {
            type: "bar",
            barMaxWidth: 30,
            itemStyle: { color: "#128579", borderRadius: [0, 6, 6, 0] },
            label: { show: true, position: "right", color: "#64748b" },
            data: points.map(
              (p) => rows.filter((t) => t.point === p.code).length,
            ),
          },
        ],
      });
      dispose = () => {
        observer.disconnect();
        instance.dispose();
      };
    });
    return () => {
      cancelled = true;
      dispose();
    };
  }, [board, point]);
  function download() {
    const csv = [
      "point,tickets,completed,no_show",
      ...board.points
        .filter((p) => !point || p.code === point)
        .map((p) => {
          const group = rows.filter((t) => t.point === p.code);
          return [
            p.code,
            group.length,
            group.filter((t) => t.state === "COMPLETED").length,
            group.filter((t) => t.state === "NO_SHOW").length,
          ].join(",");
        }),
    ].join("\r\n");
    const a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob([csv], { type: "text/csv" }));
    a.download = "pdhqflow-" + day + ".csv";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
  }
  return (
    <>
      <div className="sf-row sf-toolbar">
        <SelectPoint points={board.points} value={point} set={set} all />
        <button onClick={download}>ส่งออกข้อมูลสรุป CSV</button>
      </div>
      <Metrics rows={rows} />
      <div className="sf-grid">
        <section className="sf-pad">
          <h2>จำนวนคิวตามจุดบริการ</h2>
          <div
            ref={chart}
            style={{ height: Math.max(260, board.points.length * 50) }}
          />
        </section>
        <section className="sf-pad">
          <h2>เวลารอเรียก (นาที)</h2>
          <small>จากเวลาเช็กอินถึงเวลาเรียกคิวล่าสุด · {n} รายการ</small>
          <div className="sf-list">
            {[
              ["เฉลี่ย", n ? times.reduce((s, t) => s + t, 0) / n : null],
              [
                "มัธยฐาน",
                n
                  ? (times[Math.floor(n / 2)] +
                      times[Math.floor((n - 1) / 2)]) /
                    2
                  : null,
              ],
              ["P90", times[Math.ceil(n * 0.9) - 1]],
              [
                "ไม่มาตามนัด (%)",
                rows.length
                  ? (rows.filter((t) => t.state === "NO_SHOW").length * 100) /
                    rows.length
                  : null,
              ],
            ].map(([label, value]) => (
              <div className="sf-row" key={label}>
                {label}
                <b>{typeof value === "number" ? value.toFixed(1) : "—"}</b>
              </div>
            ))}
          </div>
        </section>
      </div>
      <section className="sf-pad" style={{ marginTop: 18 }}>
        <div className="sf-row">
          <h2>รายงานรวมตามช่วงวันที่</h2>
          <div className="sf-row" style={{ gap: 8 }}>
            <input
              type="date"
              value={from}
              max={to}
              onChange={(e) => setFrom(e.target.value)}
            />
            <span>ถึง</span>
            <input
              type="date"
              value={to}
              min={from}
              onChange={(e) => setTo(e.target.value)}
            />
            {agg.data && (
              <button
                onClick={() => {
                  const csv = [
                    "point,name,total,completed,no_show,cancelled,transferred,mean_wait_min",
                    ...agg.data.byPoint.map((p: any) =>
                      [
                        p.code,
                        '"' + String(p.name).replace(/"/g, '""') + '"',
                        p.total,
                        p.completed,
                        p.no_show,
                        p.cancelled,
                        p.transferred,
                        p.mean_wait_min ?? "",
                      ].join(","),
                    ),
                  ].join("\r\n");
                  const a = document.createElement("a");
                  a.href = URL.createObjectURL(
                    new Blob([csv], { type: "text/csv" }),
                  );
                  a.download = `pdhqflow-report-${from}-${to}.csv`;
                  a.click();
                  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
                }}
              >
                ส่งออกรายงานรวม CSV
              </button>
            )}
          </div>
        </div>
        {agg.isLoading ? (
          <p>กำลังโหลดรายงานรวม…</p>
        ) : agg.isError || !agg.data ? (
          <p>ไม่สามารถโหลดรายงานรวมได้</p>
        ) : (
          <>
            <div className="sf-list">
              <div className="sf-row">
                ทั้งหมด <b>{agg.data.summary.total}</b>
              </div>
              <div className="sf-row">
                เสร็จสิ้น <b>{agg.data.summary.completed}</b>
              </div>
              <div className="sf-row">
                ส่งต่อ <b>{agg.data.summary.transferred}</b>
              </div>
              <div className="sf-row">
                ไม่มาตามนัด <b>{agg.data.summary.no_show}</b>
              </div>
              <div className="sf-row">
                ยกเลิก <b>{agg.data.summary.cancelled}</b>
              </div>
              <div className="sf-row">
                รอเฉลี่ย (นาที){" "}
                <b>{agg.data.summary.mean_wait_min ?? "—"}</b>
              </div>
            </div>
            <div className="sf-table" style={{ marginTop: 12 }}>
              <table>
                <thead>
                  <tr>
                    <th>จุดบริการ</th>
                    <th>ทั้งหมด</th>
                    <th>เสร็จสิ้น</th>
                    <th>ไม่มา</th>
                    <th>ยกเลิก</th>
                    <th>ส่งต่อ</th>
                    <th>รอเฉลี่ย (นาที)</th>
                  </tr>
                </thead>
                <tbody>
                  {agg.data.byPoint.map((p: any) => (
                    <tr key={p.code}>
                      <td>
                        {p.code} · {p.name}
                      </td>
                      <td>{p.total}</td>
                      <td>{p.completed}</td>
                      <td>{p.no_show}</td>
                      <td>{p.cancelled}</td>
                      <td>{p.transferred}</td>
                      <td>{p.mean_wait_min ?? "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        )}
      </section>
    </>
  );
}

type HnCandidate = { hn: string; fullname?: string; dob?: string };
type HnRecord = {
  id: string;
  status: string;
  version: number;
  hn?: string | null;
  profile: {
    name?: string;
    kind?: string;
    purpose?: string;
    dob?: string;
    document?: string;
    country?: string;
    guardian?: string;
    additional?: string;
  };
  candidates: { matches: HnCandidate[]; ambiguous?: boolean } | HnCandidate[];
};
const recordStatus: Record<string, string> = {
  pending: "รอตรวจสอบ",
  review: "กำลังตรวจสอบ",
  more: "ขอข้อมูลเพิ่มเติม",
  approved: "อนุมัติแล้ว",
  rejected: "ปฏิเสธ",
};
const kindNames: Record<string, string> = {
  thai: "บัตรประชาชนไทย",
  nonthai: "เลขประจำตัวคนต่างด้าว",
  pink: "บัตรสีชมพู",
  passport: "หนังสือเดินทาง",
  certificate: "หนังสือรับรองบุคคล",
  other: "เอกสารอื่น",
  none: "ไม่มีเอกสาร",
};
const normalizeRecords = (raw: any): HnRecord[] => {
  const list = Array.isArray(raw) ? raw : raw?.records || [];
  return list.map((r: any) => ({
    id: r.id,
    status: r.status,
    version: r.version,
    hn: r.hn ?? null,
    profile: r.profile ?? r,
    candidates: Array.isArray(r.candidates)
      ? {
          matches: r.candidates.map((c: any) =>
            typeof c === "string" ? { hn: c } : c,
          ),
        }
      : r.candidates || { matches: [] },
  }));
};

function Records({ run }: { run: Run }) {
  const q = useQuery({
    queryKey: ["hn-records"],
    queryFn: () => api("records"),
    retry: false,
    refetchInterval: 15000,
  });
  const himpro = useQuery({
    queryKey: ["himpro-status"],
    queryFn: () => api("himpro/status"),
    retry: false,
  });
  const hnWrite = Boolean(
    himpro.data?.gates?.live &&
      himpro.data?.gates?.write &&
      himpro.data?.gates?.patient_write,
  );
  const records = normalizeRecords(q.data);
  const [selId, setSel] = useState("");
  const [hn, setHn] = useState("");
  const [reason, setReason] = useState("");
  const [verified, setVerified] = useState(false);
  const sel =
    records.find((r) => r.id === selId) ||
    records.find((r) => r.status === "pending" || r.status === "review") ||
    records[0];
  const matches: HnCandidate[] = Array.isArray(sel?.candidates)
    ? sel!.candidates
    : sel?.candidates?.matches || [];

  useEffect(() => {
    setHn(matches[0]?.hn || "");
    setReason("");
    setVerified(false);
  }, [sel?.id, sel?.version]);

  function decide(
    id: string,
    version: number,
    status: string,
    extra: Record<string, unknown> = {},
  ) {
    return api("records/" + id, { status, version, ...extra });
  }
  if (q.isError) return <p>{info(q.error)}</p>;
  if (q.isLoading)
    return <div className="sf-loading">กำลังโหลดคำขอ HN…</div>;
  if (!records.length)
    return (
      <Empty>
        ยังไม่มีคำขอ HN ออนไลน์จากผู้ป่วย
        <br />
        คำขอจะเข้ามาที่นี่หลังซิงก์จาก VPS (ศูนย์ซิงก์ข้อมูล → ซิงก์)
      </Empty>
    );
  const done = sel && !["pending", "review"].includes(sel.status);
  return (
    <div className="sf-grid">
      <section>
        <div className="sf-pad">
          <div className="sf-row">
            <h2>
              <FolderSearch /> คำขอ HN ออนไลน์
            </h2>
            <small>
              {records.filter((r) => ["pending", "review"].includes(r.status)).length}{" "}
              รอตรวจ · {records.length} รายการ
            </small>
          </div>
        </div>
        <div className="sf-list" style={{ margin: 0 }}>
          {records.map((r) => (
            <button
              key={r.id}
              type="button"
              className={"sf-result" + (sel?.id === r.id ? " sf-active" : "")}
              onClick={() => setSel(r.id)}
            >
              <b>{r.profile.name || "ไม่ระบุชื่อ"}</b>
              <span>
                {kindNames[r.profile.kind || ""] || r.profile.kind} · เกิด{" "}
                {r.profile.dob || "—"} ·{" "}
                {r.profile.purpose === "new" ? "ขอ HN ใหม่" : "ค้นหา HN เดิม"}
              </span>
              <small>
                {recordStatus[r.status] || r.status}
                {r.hn ? " · HN " + r.hn : ""}
              </small>
            </button>
          ))}
        </div>
      </section>
      {sel && (
        <section className="sf-pad sf-detail">
          <div className="sf-row">
            <strong>{sel.profile.name}</strong>
            <span className="sf-chip">
              {recordStatus[sel.status] || sel.status}
            </span>
          </div>
          <p>
            คำขอ {sel.id}
            <br />
            {sel.hn ? "HN " + sel.hn : "ยังไม่มี HN"}
          </p>
          <div className="sf-list">
            <div className="sf-row">
              วัตถุประสงค์{" "}
              <b>
                {sel.profile.purpose === "new"
                  ? "ขอ HN ใหม่ (ยังไม่มี HN)"
                  : "ค้นหา HN เดิม"}
              </b>
            </div>
            <div className="sf-row">
              วันเกิด <b>{sel.profile.dob || "—"}</b>
            </div>
            <div className="sf-row">
              เอกสาร{" "}
              <b>
                {kindNames[sel.profile.kind || ""] || sel.profile.kind}{" "}
                {sel.profile.document || ""}
              </b>
            </div>
            {sel.profile.country && (
              <div className="sf-row">
                ประเทศ <b>{sel.profile.country}</b>
              </div>
            )}
            {sel.profile.guardian && (
              <div className="sf-row">
                ผู้ปกครอง <b>{sel.profile.guardian}</b>
              </div>
            )}
            {sel.profile.additional && (
              <div className="sf-row">
                ข้อมูลเพิ่มเติม <b>{sel.profile.additional}</b>
              </div>
            )}
          </div>
          <div className="sf-box">
            <h3>ผลค้นหา HIMPRO 251 (pt.pt)</h3>
            {matches.length === 0 ? (
              <div className="sf-alert sf-warn">
                ไม่พบผู้ป่วยที่ตรงกับเลขเอกสาร + วันเกิดใน 251
                (หรือประเภทเอกสารนี้ค้นอัตโนมัติไม่ได้) — ตรวจสอบตัวตนกับเวชระเบียนแล้ว
                เปิด HN ใหม่ใน HIMPRO (hosdata.docno → pt.pt) หรือนำ HN ที่ออกแล้วมากรอกเพื่ออนุมัติ
              </div>
            ) : (
              <div className="sf-list">
                {matches.map((c) => (
                  <div className="sf-row" key={c.hn}>
                    <div>
                      <b>HN {c.hn}</b>
                      <small>
                        {c.fullname || "—"} · เกิด {c.dob || "—"}
                      </small>
                    </div>
                    <button
                      type="button"
                      onClick={() => setHn(c.hn)}
                    >
                      ใช้ HN นี้
                    </button>
                  </div>
                ))}
                {matches.length > 1 && (
                  <div className="sf-alert sf-warn">
                    พบผู้สมัครมากกว่า 1 ราย — ต้องตรวจสอบตัวตนก่อนอนุมัติ
                  </div>
                )}
              </div>
            )}
          </div>
          {done ? (
            <div className="sf-alert">
              ดำเนินการแล้ว: {recordStatus[sel.status] || sel.status}
              {sel.hn ? " · HN " + sel.hn : ""}
            </div>
          ) : (
            <>
              <div className="sf-box">
                <h3>อนุมัติด้วย HN</h3>
                <input
                  aria-label="HN ที่อนุมัติ"
                  value={hn}
                  onChange={(e) => setHn(e.target.value.toUpperCase())}
                  placeholder="HN จาก HIMPRO 251"
                  maxLength={32}
                />
                <label>
                  เหตุผล / บันทึกการตรวจสอบ
                  <input
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                    placeholder="เช่น ตรวจบัตรประชาชนตรงกับทะเบียนแล้ว"
                    maxLength={250}
                  />
                </label>
                <label className="sf-check">
                  <input
                    type="checkbox"
                    checked={verified}
                    onChange={(e) => setVerified(e.target.checked)}
                  />{" "}
                  ยืนยันตัวตนจากเอกสาร/หลักฐานแล้ว
                </label>
                <button
                  className="sf-main"
                  disabled={!hn.trim() || !verified || !reason.trim()}
                  onClick={() =>
                    run(async () => {
                      if (
                        !(await confirmAction(
                          "อนุมัติคำขอ HN",
                          "HN " + hn.trim() + " · " + sel.profile.name,
                        ))
                      )
                        return;
                      await decide(sel.id, sel.version, "approved", {
                        verified: true,
                        hn: hn.trim(),
                        reason: reason.trim(),
                      });
                    }, "อนุมัติแล้ว · จะแจ้งผู้ขอในรอบซิงก์ถัดไป")
                  }
                >
                  <BadgeCheck /> อนุมัติ
                </button>
                {matches.length === 0 && (
                  <button
                    className="sf-main"
                    disabled={!verified || !reason.trim() || !hnWrite}
                    onClick={() =>
                      run(async () => {
                        if (
                          !(await confirmAction(
                            "เปิด HN ใหม่ใน HIMPRO 254",
                            "ระบบจะออก HN จากลำดับ hosdata.docno และบันทึกผู้ป่วยใหม่ลง pt.pt · " +
                              sel.profile.name,
                          ))
                        )
                          return;
                        await decide(sel.id, sel.version, "approved", {
                          verified: true,
                          open_hn: true,
                          reason: reason.trim(),
                        });
                      }, "เปิด HN และอนุมัติแล้ว · จะแจ้งผู้ขอในรอบซิงก์ถัดไป")
                    }
                  >
                    <BadgeCheck /> เปิด HN ใหม่ใน HIMPRO + อนุมัติ
                  </button>
                )}
                {matches.length === 0 && !hnWrite && (
                  <p>
                    ยังไม่เปิดสวิตช์เขียน HN (HIMPRO_WRITE_ENABLED +
                    HIMPRO_PATIENT_WRITE_ENABLED)
                  </p>
                )}
              </div>
              <div className="sf-actions">
                <button
                  onClick={() =>
                    run(
                      () => decide(sel.id, sel.version, "review"),
                      "อัปเดตสถานะเป็นกำลังตรวจสอบแล้ว",
                    )
                  }
                >
                  กำลังตรวจสอบ
                </button>
                <button
                  onClick={() =>
                    run(async () => {
                      const why = await confirmAction(
                        "ขอข้อมูลเพิ่มเติมจากผู้ขอ",
                        "ผู้ขอจะเห็นสถานะขอข้อมูลเพิ่มเติมและกรอกข้อมูลได้ทางหน้าเว็บ",
                        true,
                      );
                      if (!why) return;
                      await decide(sel.id, sel.version, "more", { reason: why });
                    }, "ขอข้อมูลเพิ่มเติมแล้ว")
                  }
                >
                  ขอข้อมูลเพิ่มเติม
                </button>
                <button
                  onClick={() =>
                    run(async () => {
                      const why = await confirmAction(
                        "ปฏิเสธคำขอ HN",
                        "ระบุเหตุผลสำหรับบันทึกการตรวจสอบ",
                        true,
                      );
                      if (!why) return;
                      await decide(sel.id, sel.version, "rejected", {
                        reason: why,
                      });
                    }, "ปฏิเสธคำขอแล้ว")
                  }
                >
                  <X /> ปฏิเสธ
                </button>
                <button onClick={() => q.refetch()}>
                  <RefreshCw /> รีเฟรช
                </button>
              </div>
            </>
          )}
        </section>
      )}
    </div>
  );
}
type AuditRow = {
  actor: string;
  point: string;
  ticket: number;
  created_at: string;
  action: string;
  previous: string;
  state: string;
};
const features = tableFeatures({});
const columns: { accessorKey: keyof AuditRow; header: string }[] =
  Object.entries({
    created_at: "วันเวลา",
    actor: "เจ้าหน้าที่",
    point: "จุดบริการ",
    ticket: "ลำดับคิวในระบบ",
    action: "การทำรายการ",
    previous: "สถานะเดิม",
    state: "สถานะใหม่",
  }).map(([key, header]) => ({ accessorKey: key as keyof AuditRow, header }));
const emptyAudit: AuditRow[] = [];
function Audit() {
  const [page, setPage] = useState(1);
  const { data, error } = useQuery({
    queryKey: ["audit", page],
    queryFn: () => api("queue-history?page=" + page),
    retry: false,
  });
  const table = useTable({
    features,
    columns,
    data: (data?.data as AuditRow[]) || emptyAudit,
  });
  if (error) return <p>{info(error)}</p>;
  if (!data) return <p>กำลังโหลด…</p>;
  return (
    <section>
      <div className="sf-pad sf-row">
        <h2>ประวัติการจัดการคิว</h2>
        <div className="sf-actions">
          <button disabled={page <= 1} onClick={() => setPage(page - 1)}>
            ก่อนหน้า
          </button>
          {page} / {data.last_page}
          <button
            disabled={page >= data.last_page}
            onClick={() => setPage(page + 1)}
          >
            ถัดไป
          </button>
        </div>
      </div>
      <div className="sf-scroll">
        <table>
          <thead>
            <tr>
              {columns.map((c) => (
                <th key={String(c.header)}>{String(c.header)}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {table.getRowModel().rows.map((row) => (
              <tr key={row.id}>
                {row.getAllCells().map((cell) => (
                  <td key={cell.id}>{String(cell.getValue() ?? "—")}</td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}
function readinessLabel(key: string) {
  const map: Record<string, string> = {
    "gate.live": "โหมด Intranet จริง (QFLOW_INTRANET_ENABLED)",
    "gate.write": "สวิตช์เขียน HIMPRO (HIMPRO_WRITE_ENABLED)",
    "gate.visit_write": "สวิตช์เขียน Visit 254 (HIMPRO_VISIT_WRITE_ENABLED)",
    "gate.queue_write": "สวิตช์เขียนคิว 254 (HIMPRO_QUEUE_WRITE_ENABLED)",
    facility: "รหัสหน่วยบริการ HIS_PCUCODE",
    allocator: "วิธีออกเลข frequency/queue ที่ยืนยันแล้ว (HIMPRO_ALLOCATOR)",
    "code.status": "รหัส oqueue.status (รอคัดกรอง)",
    "code.oldnew": "รหัส oldnew",
    "code.comein": "รหัส comein",
    "code.typevisit": "รหัส typevisit",
    "code.period_morning": "รหัสเวรเช้า",
    "code.period_afternoon": "รหัสเวรบ่าย",
    "code.period_night": "รหัสเวรดึก",
    "mapping.roomcode": "roomcode (regroom)",
    "mapping.clinic": "clinic",
    "mapping.send_scr_room": "sendScrRoom",
  };
  if (key.startsWith("default."))
    return "ค่าเริ่มต้นคอลัมน์ " + key.slice(8) + " (HIMPRO_WRITE_DEFAULTS)";
  return map[key] || key;
}

function Sync({ run }: { run: Run }) {
  const { data, error } = useQuery({
    queryKey: ["sync"],
    queryFn: () => api("sync"),
    refetchInterval: 15000,
    retry: false,
  });
  const himpro = useQuery({
    queryKey: ["himpro-status"],
    queryFn: () => api("himpro/status"),
    refetchInterval: 15000,
    retry: false,
  });
  if (error) return <p>{info(error)}</p>;
  if (!data) return <p>กำลังโหลด…</p>;
  const g = himpro.data?.gates;
  const ready = himpro.data?.readiness;
  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>
          <CloudCog /> สถานะการส่งข้อมูลขึ้น VPS
        </h2>
        <p>ยังไม่ได้เปิดการส่งข้อมูลออกนอกโรงพยาบาล</p>
        <div className="sf-list">
          {[
            ["รอส่ง", data.pending],
            ["ส่งแล้ว", data.sent],
            ["รับแล้ว", data.received],
            ["ส่งไม่สำเร็จ", data.failed],
            ["ล่าสุด", data.last || "—"],
          ].map(([s, v]) => (
            <div className="sf-row" key={s}>
              {s}
              <b>{v}</b>
            </div>
          ))}
        </div>
      </section>
      <section className="sf-pad">
        <h2>
          <ShieldCheck /> สถานะการเชื่อมต่อ HIMPRO (251 / 254)
        </h2>
        {!g ? (
          <p>{himpro.isError ? info(himpro.error) : "กำลังโหลด…"}</p>
        ) : (
          <>
            <div className="sf-list">
              {[
                ["รหัสหน่วยบริการ", g.facility || "—"],
                ["โหมด Intranet จริง", g.live ? "เปิด" : "ปิด"],
                ["อ่าน HIMPRO 251", g.read ? "เปิด" : "ปิด (รอรับรอง)"],
                ["เขียน HIMPRO 254", g.write ? "เปิด" : "ปิด (รอรับรอง)"],
                ["เขียน HN (254)", g.patient_write ? "เปิด" : "ปิด"],
                ["เขียน Visit (254)", g.visit_write ? "เปิด" : "ปิด"],
                ["เขียนคิว (254)", g.queue_write ? "เปิด" : "ปิด"],
              ].map(([label, val]) => (
                <div className="sf-row" key={String(label)}>
                  {label}
                  <b>{String(val)}</b>
                </div>
              ))}
            </div>
            {ready && (
              <div style={{ marginTop: 16 }}>
                <h3>ความพร้อมเขียน visit + คิว 254</h3>
                <div
                  className={
                    "sf-alert " + (ready.hn_write_enabled ? "" : "sf-warn")
                  }
                >
                  {ready.hn_write_enabled
                    ? "เปิด HN ใหม่ใน HIMPRO 254: เปิดแล้ว (hosdata.docno → pt.pt)"
                    : "เปิด HN ใหม่ใน HIMPRO 254: ปิด"}
                </div>
                <div className={"sf-alert " + (ready.write_enabled ? "" : "sf-warn")}>
                  {ready.write_enabled
                    ? ready.missing.length === 0
                      ? "โหมดเขียน 254: เปิดแล้ว (ตั้งค่าครบ)"
                      : "เปิดสวิตช์แล้วแต่ยังตั้งค่าไม่ครบ — ระบบจะไม่เขียน 254"
                    : "โหมดแมนนวล: ยังไม่เขียน HIMPRO 254 — กดรับเข้าคิวแล้วบันทึกเฉพาะคิวใน QFlow (240)"}
                </div>
                {ready.missing.length > 0 && (
                  <details>
                    <summary>
                      <b>ยังขาดค่าตั้งต่อไปนี้ ({ready.missing.length})</b>
                    </summary>
                    <ul className="sf-missing">
                      {ready.missing.map((k: string) => (
                        <li key={k}>
                          <code>{k}</code> {readinessLabel(k)}
                        </li>
                      ))}
                    </ul>
                  </details>
                )}
                {ready.points
                  .filter((p: any) => p.missing.length > 0)
                  .map((p: any) => (
                    <div key={p.code}>
                      <b>
                        {p.code} · {p.name}
                      </b>{" "}
                      — ยังไม่ได้แมป:{" "}
                      {p.missing.map((k: string) => readinessLabel(k)).join(", ")}
                    </div>
                  ))}
              </div>
            )}
            {!!himpro.data?.ambiguous?.length && (
              <div style={{ marginTop: 14 }}>
                <h3>รายการเขียน 254 ที่ไม่แน่ชัด · รอเวชระเบียนกระทบยอด</h3>
                {himpro.data.ambiguous.map((item: any) => (
                  <div className="sf-row" key={item.id}>
                    <div>
                      <b>
                        {item.operation} #{item.id}
                        {item.ticket_id ? " · คิว #" + item.ticket_id : ""}
                      </b>
                      <small>
                        {item.error || item.correlation} · {item.created_at}
                      </small>
                    </div>
                    <div className="sf-actions">
                      <button
                        onClick={() =>
                          run(async () => {
                            let payload: any = null;
                            if (item.operation === "visit_create") {
                              const { value, isConfirmed } = await Swal.fire({
                                titleText: "ยืนยันผลจาก HIMPRO 254",
                                html:
                                  '<p>ตรวจใน HIMPRO 254 แล้วกรอกข้อมูลที่พบจริง</p>' +
                                  '<input id="rc-ref" class="swal2-input" placeholder="รหัสอ้างอิงของ visit">' +
                                  '<input id="rc-freq" class="swal2-input" type="number" min="1" placeholder="frequency (ครั้งที่ของวัน)">' +
                                  '<input id="rc-queue" class="swal2-input" type="number" min="1" placeholder="queue (เลขคิว HIS)">',
                                focusConfirm: false,
                                showCancelButton: true,
                                confirmButtonText: "บันทึกผลยืนยัน",
                                cancelButtonText: "ย้อนกลับ",
                                preConfirm: () => {
                                  const ref = (
                                    document.getElementById(
                                      "rc-ref",
                                    ) as HTMLInputElement
                                  ).value.trim();
                                  const f = Number(
                                    (
                                      document.getElementById(
                                        "rc-freq",
                                      ) as HTMLInputElement
                                    ).value,
                                  );
                                  const q = Number(
                                    (
                                      document.getElementById(
                                        "rc-queue",
                                      ) as HTMLInputElement
                                    ).value,
                                  );
                                  if (!ref || !f || !q) {
                                    Swal.showValidationMessage(
                                      "กรอกรหัสอ้างอิง frequency และ queue ให้ครบ",
                                    );
                                    return false;
                                  }
                                  return { ref, frequency: f, queue: q };
                                },
                              });
                              if (!isConfirmed || !value) return;
                              payload = {
                                status: "confirmed",
                                target_ref: value.ref,
                                frequency: value.frequency,
                                queue: value.queue,
                              };
                            } else {
                              const ref = await confirmAction(
                                "ยืนยันผลใน HIMPRO",
                                "ระบุรหัสอ้างอิงที่บันทึกสำเร็จ (เช่น HN หรือ VN)",
                                true,
                              );
                              if (!ref) return;
                              payload = { status: "confirmed", target_ref: ref };
                            }
                            await api("himpro/reconcile/" + item.id, payload);
                          }, "บันทึกผลตรวจสอบแล้ว")
                        }
                      >
                        ยืนยันแล้ว
                      </button>
                      <button
                        onClick={() =>
                          run(async () => {
                            if (
                              !(await confirmAction(
                                "ยืนยันว่าเขียน HIMPRO 254 ไม่สำเร็จ",
                                "คิวจะกลับมาให้ลองรับเข้าคิวใหม่ด้วยเลขรายการใหม่",
                              ))
                            )
                              return;
                            await api("himpro/reconcile/" + item.id, {
                              status: "failed",
                            });
                          }, "บันทึกสถานะล้มเหลวแล้ว")
                        }
                      >
                        ล้มเหลว
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}
          </>
        )}
      </section>
    </div>
  );
}

function TV({
  tvOnly,
  defaultPoint,
  onLogout,
}: {
  tvOnly?: boolean;
  defaultPoint?: string | null;
  onLogout?: () => void;
}) {
  const { data, isError } = useQuery({
    queryKey: ["display"],
    queryFn: () => api("display"),
    refetchInterval: 4000,
    retry: false,
  });
  const [point, set] = useState(defaultPoint || "");
  const calls =
    data?.calls.filter((t: TicketRow) => !point || point === t.point) || [];
  return (
    <main className="sf-tv">
      <div className="sf-row">
        <Brand />
        <Clock />
      </div>
      <div className="sf-row sf-tv-control">
        {data && !defaultPoint && (
          <SelectPoint points={data.points} value={point} set={set} all />
        )}
        <button
          onClick={() =>
            document.documentElement
              .requestFullscreen()
              .catch(() => toast.error("ไม่สามารถเปิดเต็มจอ"))
          }
        >
          เต็มจอ
        </button>
        {tvOnly ? (
          <button onClick={onLogout}>ออกจากระบบ</button>
        ) : (
          <NavLink to="/">กลับหน้าหลัก</NavLink>
        )}
      </div>
      <h1>กำลังเรียกคิว · Now calling</h1>
      {isError ? (
        <p>ขาดการเชื่อมต่อ กำลังลองใหม่…</p>
      ) : !calls.length ? (
        <p>กรุณารอเรียกคิว</p>
      ) : (
        calls.slice(0, 5).map((t: any, i: number) => (
          <div className="sf-call" key={i}>
            <strong>{t.number}</strong>
            <span>
              {nameOf(data.points, t.point)}
              {t.his_queue ? (
                <small>
                  คิว HIS {t.his_queue}
                  {t.his_oqueue_status ? " · สถานะ oqueue " + t.his_oqueue_status : ""}
                </small>
              ) : null}
            </span>
            <b>{t.room}</b>
          </div>
        ))
      )}
    </main>
  );
}

function NavigationSheet({
  sheet: t,
  cloud,
  track,
  points,
}: {
  sheet: Sheet;
  cloud?: string;
  track?: string;
  points: Point[];
}) {
  const navigate = useNavigate();
  const viewer = cloud || track || "";
  const trackUrl = t.token
    ? cloud
      ? cloud.replace(/\/+$/, "") + "/#/journey/" + t.token
      : track
        ? track + "/track/" + t.token
        : t.token
    : "";
  return (
    <>
      <div className="sf-actions sf-toolbar">
        <button onClick={() => navigate("/queue")}>กลับหน้าคิว</button>
        <button className="sf-main" onClick={() => window.print()}>
          <Printer /> พิมพ์ / บันทึก PDF
        </button>
      </div>
      <div className="sf-paper-view">
        <article className="sf-paper">
          <header className="sf-paper-head">
            <img
              className="sf-paper-logo"
              src="./ui/brand/pdh-logo-96.png"
              alt="ตราโรงพยาบาลปลวกแดง"
            />
            <div className="sf-paper-title">
              <b>โรงพยาบาลปลวกแดง · จังหวัดระยอง</b>
              <small>PDH QFlow · ใบนำทางผู้ป่วย / Patient navigation sheet</small>
            </div>
            <span>{dateThai(t.date)}</span>
          </header>
          <h1>ใบนำทางผู้ป่วย</h1>
          <div className="sf-slip-patient">
            วันที่รับบริการ {dateThai(t.date)}
            <br />
            ชื่อ <b>{t.name}</b>
            <br />
            HN <b>{t.hn}</b>
          </div>
          <div className="sf-slip">
            <strong>{t.number}</strong>
            <b>
              {range(t)}
              {t.start ? " น." : ""}
            </b>
            <div>
              {[
                nameOf(points, t.point),
                t.building,
                t.floor && "ชั้น " + t.floor,
                t.room,
              ]
                .filter(Boolean)
                .join(" · ")}
            </div>
          </div>
          <p className="sf-guide">
            กรุณามาตามวันและช่วงเวลาที่กำหนด · สแกน QR เพื่อติดตามสถานะคิวก่อนมาถึงได้ ·
            นำใบนี้มาให้เจ้าหน้าที่สแกน QR ที่จุด “รับเข้าคิว” โดยไม่ต้องยื่นบัตรก่อน ·
            เจ้าหน้าที่จะตรวจสอบข้อมูลกับ HIMPRO และออกคิว HIS ให้
          </p>
          <h3>รายการจุดบริการ</h3>
          <div className="sf-steps">
            {t.steps.slice(0, 8).map((s, i) => (
              <div key={i}>
                □ {nameOf(points, s.point)} · {s.number}
              </div>
            ))}
          </div>
          {t.steps.length > 8 && <small>ตรวจสอบจุดบริการเพิ่มเติมกับเจ้าหน้าที่</small>}
          <div className="sf-note">บันทึกเจ้าหน้าที่</div>
          <div className="sf-qr">
            {t.token ? (
              <QRCodeSVG
                size={114}
                marginSize={4}
                level="M"
                value={trackUrl}
              />
            ) : (
              <b>ติดตามที่จุดบริการ</b>
            )}
            <div>
              <b>
                {viewer
                  ? "สแกนเพื่อติดตามสถานะคิว"
                  : "ให้เจ้าหน้าที่สแกน QR นี้ที่จุด “รับเข้าคิว”"}
              </b>
              <br />
              {viewer
                ? "QR นี้ใช้ทั้งติดตามสถานะและให้เจ้าหน้าที่สแกนรับเข้าคิว · ใช้ได้เฉพาะวันนัดจนถึง 23:59 น. · ไม่ต้องใส่รหัส · เก็บเป็นความลับ"
                : "QR นี้ใช้สำหรับสแกนรับเข้าคิวในวันนัด · เก็บเป็นความลับ · ห้ามส่งต่อ"}
              <br />
              สอบถามเจ้าหน้าที่หากทำเอกสารสูญหาย
            </div>
          </div>
          <footer>อ้างอิง {t.journey} · A5 v4.0</footer>
        </article>
      </div>
    </>
  );
}

function Login({ run, busy }: { run: Run; busy: boolean }) {
  return (
    <div className="sf-login">
      <div className="sf-cover">
        <Brand />
        <div className="sf-hero-logo">
          <img
            src="./ui/brand/pdh-logo-transparent-256.png"
            alt="ตราโรงพยาบาลปลวกแดง"
          />
        </div>
        <div className="sf-intro">
          <span>SMART PATIENT NAVIGATION</span>
          <h1>
            ระบบจัดการคิว
            <br />
            และเส้นทางผู้ป่วย
          </h1>
          <p>โรงพยาบาลปลวกแดง จังหวัดระยอง</p>
        </div>
        <svg
          className="sf-route"
          viewBox="0 0 520 216"
          fill="none"
          aria-hidden="true"
        >
          <defs>
            <pattern
              id="mesh"
              width="26"
              height="26"
              patternUnits="userSpaceOnUse"
            >
              <circle cx="2" cy="2" r="1.6" fill="#ffffff" opacity=".16" />
            </pattern>
          </defs>
          <rect width="520" height="216" fill="url(#mesh)" />
          <path
            d="M0 158H133Q156 158 156 135V75Q156 52 179 52H289Q312 52 312 75V135Q312 158 335 158H393Q416 158 416 135V75Q416 52 439 52H520"
            stroke="#87e8c8"
            strokeWidth="5"
          />
          {[
            [54, 158],
            [236, 52],
            [366, 158],
            [470, 52],
          ].map(([cx, cy], i) => (
            <g key={cx} transform={"translate(" + cx + "," + cy + ")"}>
              <circle r="30" fill="#0e5958" stroke="#87e8c8" strokeWidth="3" />
              {[Ticket, UserRoundCheck, Hospital, BadgeCheck].map(
                (I, j) =>
                  i === j && (
                    <I
                      key={j}
                      x={-13}
                      y={-13}
                      width="26"
                      height="26"
                      stroke="#fff"
                    />
                  ),
              )}
            </g>
          ))}
        </svg>
        <small>PDH QFlow &nbsp; / &nbsp; Intranet v4.0</small>
      </div>
      <div className="sf-credentials">
        <div>
          <span className="sf-chip">
            <ShieldCheck /> สำหรับเจ้าหน้าที่
          </span>
          <h1>เข้าสู่ระบบ</h1>
          <p>ใช้ชื่อผู้ใช้และรหัสผ่าน HIMPRO ของโรงพยาบาล (หรือบัญชี QFlow เดิม)</p>
          <form
            className="sf-form"
            onSubmit={(e) => {
              const data = fields(e);
              run(async () => {
                const auth = await api("login", data);
                localStorage.setItem("staff-lock", String(Date.now()));
                return auth;
              });
            }}
          >
            <label>
              ชื่อผู้ใช้งาน
              <input
                required
                autoComplete="username"
                name="username"
                placeholder="กรอกชื่อผู้ใช้งาน"
              />
            </label>
            <label>
              รหัสผ่าน
              <input
                required
                autoComplete="current-password"
                type="password"
                name="password"
                placeholder="กรอกรหัสผ่าน"
              />
            </label>
            <button disabled={busy} className="sf-main">
              {busy ? "กำลังตรวจสอบ…" : "เข้าสู่ระบบ"}
              <ArrowRight />
            </button>
          </form>
          <small>สำหรับเจ้าหน้าที่ที่ได้รับอนุญาตเท่านั้น · ยืนยันตัวตนกับ HIMPRO hosdata.user</small>
        </div>
      </div>
    </div>
  );
}

function Arrival({
  board,
  points,
  run,
  print,
}: {
  board: Board;
  points: Point[];
  run: Run;
  print: (t: TicketRow) => Promise<void>;
}) {
  const [params, setParams] = useSearchParams();
  const ticketParam = params.get("ticket");
  const [q, setQ] = useState("");
  const [matches, setMatches] = useState<TicketRow[] | null>(null);
  const [via, setVia] = useState<"qr" | "search" | null>(null);
  const [chosen, setChosen] = useState<TicketRow | null>(null);
  const [listno, setListno] = useState<number | null>(null);
  const [reason, setReason] = useState("");
  const [scanning, setScanning] = useState(false);
  const videoRef = useRef<HTMLVideoElement>(null);
  const incoming = board.tickets.filter((t) =>
    ["BOOKED", "ISSUED", "WAITING_FOR_SLOT"].includes(t.state),
  );
  const current = chosen
    ? [...board.tickets, ...(matches || [])].find((t) => t.id === chosen.id) ||
      chosen
    : null;
  const inspect = useQuery({
    queryKey: ["arrival-inspect", current?.id, listno],
    enabled: !!current,
    queryFn: () =>
      api(
        "tickets/" +
          current!.id +
          "/patient" +
          (listno ? "?listno=" + listno : ""),
      ),
    retry: false,
  });
  const effectiveListno = listno ?? inspect.data?.listno ?? null;
  const nowHM = new Date().toLocaleTimeString("en-GB", {
    timeZone: "Asia/Bangkok",
  }).slice(0, 5);
  const outside = !!current && !!current.start &&
    (nowHM < current.start || nowHM >= (current.end || "24:00"));

  useEffect(() => {
    if (!ticketParam) return;
    const t = board.tickets.find((x) => x.id === Number(ticketParam));
    if (t && chosen?.id !== t.id) {
      setChosen(t);
      setListno(null);
      setReason("");
    }
  }, [ticketParam, board.tickets]);

  function pick(t: TicketRow) {
    setChosen(t);
    setListno(null);
    setReason("");
    setParams({ ticket: String(t.id) });
  }

  function search(raw?: string) {
    const value = (raw ?? q).trim();
    if (!value) return;
    run(async () => {
      const res = await api("arrival/lookup", { q: value });
      setMatches(res.matches);
      setVia(res.via);
      if (res.matches.length === 1) pick(res.matches[0]);
      else {
        setChosen(null);
        setParams({});
      }
    });
  }

  useEffect(() => {
    if (!scanning) return;
    let cancelled = false,
      timer: any,
      stream: MediaStream | undefined;
    (async () => {
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: "environment" },
        });
        if (cancelled || !videoRef.current) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }
        videoRef.current.srcObject = stream;
        await videoRef.current.play();
        const B: any = (window as any).BarcodeDetector;
        if (!B) {
          toast.error(
            "เบราว์เซอร์นี้ไม่รองรับการสแกนด้วยกล้อง — ใช้เครื่องอ่าน QR แบบ USB หรือพิมพ์เลขคิว",
          );
          setScanning(false);
          return;
        }
        const det = new B({ formats: ["qr_code"] });
        const tick = async () => {
          if (cancelled) return;
          try {
            const codes = await det.detect(videoRef.current);
            if (codes.length) {
              const raw = codes[0].rawValue;
              setScanning(false);
              search(String(raw));
              return;
            }
          } catch {}
          timer = setTimeout(tick, 350);
        };
        timer = setTimeout(tick, 500);
      } catch {
        if (!cancelled) {
          toast.error("เปิดกล้องไม่สำเร็จ");
          setScanning(false);
        }
      }
    })();
    return () => {
      cancelled = true;
      clearTimeout(timer);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, [scanning]);

  function receive() {
    if (!current || !inspect.data) return;
    const d = inspect.data;
    run(async () => {
      if (!d.ok) {
        toast.error(d.reasons.join(" · "));
        return;
      }
      if (
        !(await confirmAction(
          "รับเข้าคิว " + current.number,
          d.patient.fullname +
            " · " +
            nameOf(points, current.point) +
            (d.class ? " · สิทธิ์ " + d.class.ptclass : ""),
        ))
      )
        return;
      const res = await api("tickets/" + current.id + "/receive", {
        version: d.ticket.version,
        listno: effectiveListno,
        reason: reason.trim() || undefined,
      });
      if (res.his_status === "ambiguous") {
        toast.warning(
          "ส่งเขียน HIMPRO 254 ไม่แน่ชัด · รอเวชระเบียนกระทบยอด (ห้ามส่งซ้ำ)",
        );
      } else if (res.his_status === "confirmed") {
        toast.success(
          "รับเข้าคิวแล้ว · คิว HIS " + res.his_queue + " · ครั้งที่ " +
            res.his_frequency,
        );
      } else {
        toast.success("รับเข้าคิวแล้ว (โหมดแมนนวล · ยังไม่เขียน HIS 254)");
      }
      setChosen(null);
      setListno(null);
      setMatches(null);
      setParams({});
    });
  }

  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>
          <ScanLine /> รับเข้าคิว · สแกน QR หรือค้นเลขคิว
        </h2>
        <p>
          ผู้ป่วยมาถึงตามช่วงเวลา Slot โดยไม่ต้องยื่นบัตรก่อน ·
          เจ้าหน้าที่สแกน QR บนใบนำทางหรือค้นเลขคิว แล้วตรวจ HIMPRO 251
          ซ้ำอีกครั้งก่อนกด “รับเข้าคิว”
        </p>
        <form
          className="sf-form"
          onSubmit={(e) => {
            e.preventDefault();
            search();
          }}
        >
          <label>
            สแกน QR / กรอกเลขคิว HN หรือชื่อ
            <div className="sf-inline">
              <input
                autoFocus
                value={q}
                onChange={(e) => setQ(e.target.value)}
                placeholder="เช่น REG-001, TEST-001 หรือวางลิงก์ QR จากใบนำทาง"
                maxLength={600}
              />
              <button className="sf-main" type="submit">
                <Search /> ค้นหา
              </button>
              <button
                type="button"
                onClick={() => setScanning(!scanning)}
              >
                <ScanLine /> {scanning ? "หยุดกล้อง" : "สแกนด้วยกล้อง"}
              </button>
            </div>
          </label>
        </form>
        {scanning && (
          <div className="sf-camera">
            <video ref={videoRef} muted playsInline />
          </div>
        )}
        {matches && (
          <div className="sf-list">
            <p>
              {via === "qr" ? "พบจาก QR" : "ผลการค้นหา"} · {matches.length}{" "}
              รายการ (คิวที่ยังไม่ได้รับเข้า)
            </p>
            {matches.length === 0 && (
              <div className="sf-alert sf-warn">
                ไม่พบคิวที่ยังไม่ได้รับเข้าในวันนี้ ·
                ตรวจเลขคิว/วันที่นัด หรือใช้เครื่องอ่าน QR แบบ USB
              </div>
            )}
            {matches.map((t) => (
              <button
                key={t.id}
                type="button"
                className={"sf-result" + (chosen?.id === t.id ? " sf-active" : "")}
                onClick={() => pick(t)}
              >
                <b>{t.number}</b>
                <span>
                  {t.name} · HN {t.hn}
                </span>
                <small>
                  {nameOf(points, t.point)} · {range(t)} น. ·{" "}
                  {stateNames[t.state] || t.state}
                </small>
              </button>
            ))}
          </div>
        )}
        {!chosen && incoming.length > 0 && (
          <div className="sf-box">
            <h3>คิวที่รอรับเข้าในวันนี้ · {incoming.length} รายการ</h3>
            <div className="sf-list">
              {incoming.map((t) => (
                <button
                  key={t.id}
                  type="button"
                  className="sf-result"
                  onClick={() => pick(t)}
                >
                  <b>{t.number}</b>
                  <span>
                    {t.name} · HN {t.hn}
                  </span>
                  <small>
                    {nameOf(points, t.point)} · {range(t)} น. ·{" "}
                    {stateNames[t.state] || t.state}
                  </small>
                </button>
              ))}
            </div>
          </div>
        )}
      </section>
      {current && (
        <section className="sf-pad sf-detail">
          <div className="sf-row">
            <strong>{current.number}</strong>
            <Status state={current.state} />
          </div>
          <h3>{current.name}</h3>
          <p>
            HN {current.hn} · {nameOf(points, current.point)}
            <br />
            {range(current)} น. · {dateThai(current.date)}
          </p>
          {inspect.isLoading ? (
            <p>กำลังตรวจสอบ HIMPRO 251 ซ้ำ…</p>
          ) : inspect.isError ? (
            <div className="sf-alert sf-warn">{info(inspect.error)}</div>
          ) : inspect.data ? (
            (() => {
              const d = inspect.data;
              const p = d.patient;
              return (
                <>
                  {!d.ok && (
                    <div className="sf-alert sf-warn">
                      <b>หยุด — ข้อมูลไม่ตรงกับที่ลงทะเบียน</b>
                      <br />
                      {d.reasons.join(" · ")}
                      <br />
                      กรุณาส่งเวชระเบียนตรวจสอบ
                    </div>
                  )}
                  <div className="sf-patient">
                    <div className="sf-row">
                      <strong>{p ? p.fullname : "ไม่พบผู้ป่วย"}</strong>
                      <span className="sf-chip">HN {d.hn}</span>
                    </div>
                    {p && (
                      <div className="sf-kv">
                        <span>
                          วันเกิด{" "}
                          <b>
                            {p.dob || "—"}
                            {ageYears(p.dob) !== null
                              ? " (" + ageYears(p.dob) + " ปี)"
                              : ""}
                          </b>
                        </span>
                        <span>
                          เพศ <b>{sexName(p.sex)}</b>
                        </span>
                        <span>
                          โทรศัพท์ <b>{p.phone || "—"}</b>
                        </span>
                      </div>
                    )}
                    <small>
                      ยืนยันตัวตนตอนจอง{" "}
                      {d.booked.verified_by || "—"} ·{" "}
                      {d.booked.verified_at
                        ? new Date(d.booked.verified_at).toLocaleString("th-TH", {
                            timeZone: "Asia/Bangkok",
                          })
                        : "—"}{" "}
                      · ชื่อที่ยืนยัน{" "}
                      {d.booked.patient?.fullname || "—"}
                    </small>
                  </div>
                  {p && p.classes.length > 0 && (
                    <fieldset className="sf-classes">
                      <legend>สิทธิ์ที่เจ้าหน้าที่ยืนยันวันนี้ · HIMPRO 251</legend>
                      {p.classes.map((c: PatientClass) => {
                        const valid = classActive(c, today());
                        return (
                          <label
                            key={c.listno}
                            className={
                              "sf-class" +
                              (effectiveListno === c.listno ? " sf-active" : "") +
                              (valid ? "" : " sf-off")
                            }
                          >
                            <input
                              type="radio"
                              name="arrival-class"
                              checked={effectiveListno === c.listno}
                              onChange={() => setListno(c.listno)}
                              disabled={!valid}
                            />
                            <span>
                              <b>{c.ptclass}</b>
                              {c.insclass_name ? " · " + c.insclass_name : ""}
                              {c.subclass ? " · " + c.subclass : ""}
                              {c.classNo ? " · เลขที่ " + c.classNo : ""}
                              <small>
                                เริ่ม {c.startdate || "—"} · หมดอายุ{" "}
                                {c.expire || "ไม่ระบุ"} · หลัก {c.mainhos || "—"}{" "}
                                / รอง {c.subhos || "—"}
                                {!valid ? " · ไม่ครอบคลุมวันนี้" : ""}
                              </small>
                            </span>
                          </label>
                        );
                      })}
                    </fieldset>
                  )}
                  {outside && (
                    <label>
                      รับเข้านอกช่วงเวลานัด · เหตุผล
                      <input
                        required
                        value={reason}
                        onChange={(e) => setReason(e.target.value)}
                        maxLength={160}
                        placeholder="เช่น ผู้ป่วยมาสาย / เรียกตามคิว"
                      />
                    </label>
                  )}
                  <div className="sf-alert">
                    {d.mode === "himpro254"
                      ? "โหมด: เขียน opd.opd + opd.oqueue (HIMPRO 254) แบบ transaction เดียว ผ่าน HimproWriteGateway"
                      : "โหมดแมนนวล: ยังไม่เปิดเขียน HIMPRO 254 — บันทึกเฉพาะคิวใน QFlow (240)"}
                  </div>
                  <div className="sf-actions">
                    <button
                      className="sf-main"
                      disabled={!d.ok || inspect.isFetching || (outside && !reason.trim())}
                      onClick={receive}
                    >
                      <UserRoundCheck /> รับเข้าคิว
                    </button>
                    <button onClick={() => run(() => print(current))}>
                      <Printer /> ใบนำทาง A5
                    </button>
                  </div>
                </>
              );
            })()
          ) : null}
        </section>
      )}
    </div>
  );
}

function Manual() {
  const sections = [
    {
      no: "01",
      title: "เข้าสู่ระบบและภาพรวม",
      steps: [
        "เปิดระบบที่ http://localhost/pdhqflow/intranet/public/ (หรือ URL ของหน่วยงาน) แล้วเข้าสู่ระบบด้วย username และรหัสผ่านของ HIMPRO hosdata.user — ระบบตรวจบัญชีจาก 251 แบบอ่านอย่างเดียว",
        "เมนูด้านซ้ายใช้สลับหน้า; ชื่อผู้ใช้ด้านขวาเป็นชื่อจาก hosdata.user.username ซึ่งเป็นชื่อเดียวกับที่ระบบเขียนเป็น reguser ใน HIMPRO 254",
        "บัญชีสำหรับจอทีวีจะเห็นเฉพาะจอแสดงคิว; ออกจากระบบด้วยปุ่มด้านล่างซ้าย",
      ],
      note: "ข้อมูลผู้ป่วยใน 240 และ 251 เป็นข้อมูลจริง — ห้ามเปิดเผย HN ชื่อ หรือ QR ให้ผู้อื่น",
    },
    {
      no: "02",
      title: "จองคิวนัดล่วงหน้า",
      steps: [
        "เปิดเมนู จองคิวล่วงหน้า → กรอก HN → กด ตรวจสอบผู้ป่วย ระบบอ่าน pt.pt และ pt.ptclass จาก HIMPRO 251",
        "ถ้าไม่พบ HN / พบข้อมูลซ้ำ / ไม่มีสิทธิ์หรือสิทธิ์ไม่ครอบคลุมวันนัด ระบบจะหยุด — แจ้งเวชระเบียนตรวจสอบ",
        "เลือกสิทธิ์การรักษาที่ถูกต้อง (แสดงรหัสและชื่อจาก hos.insclasses) → จุดบริการ → วันที่นัด → รอบเวลาว่าง",
        "ติ๊กยืนยันว่าตรวจสอบชื่อ วันเกิด เพศ และสิทธิ์แล้ว → ยืนยันการจองคิวและพิมพ์ใบนำทาง",
        "ระบบออกเลขคิวรายวัน เช่น REG-001 และสถานะเป็น BOOKED · HN เดียวกันมีนัดซ้อนวันเดียวกันไม่ได้",
      ],
      note: "จองล่วงหน้าได้ไม่เกิน 90 วัน (ค่าตามที่ตั้ง) · สิทธิ์ที่ยังไม่เริ่มหรือหมดอายุจะถูกปิด",
    },
    {
      no: "03",
      title: "ใบนำทางผู้ป่วย A5 และ QR",
      points: [
        "ใบนำทางเป็น A5 1 หน้า มีเลขคิว วัน-เวลานัด จุดบริการ และ QR; กด พิมพ์ / บันทึก PDF ได้ที่หน้าใบนำทาง",
        "QR ใช้ได้ถึง 23:59 น. ของวันนัดเท่านั้น และใช้ติดตามสถานะคิวก่อนมาถึงได้",
        "ถ้าใบนำทางสูญหาย ให้ยกเลิก QR เดิมและสร้าง QR ใหม่ที่หน้าควบคุมคิว · ห้ามส่งต่อ QR ให้ผู้อื่น",
      ],
      note: "ถ้าหน้าใบนำทางยังแสดง layout ไม่ตรง ให้กด Ctrl+F5 เพื่อโหลด CSS ล่าสุด",
    },
    {
      no: "04",
      title: "รับเข้าคิวในวันนัด (เขียน HIMPRO 254)",
      steps: [
        "เมนู รับเข้าคิว · สแกน QR → สแกน QR ด้วยกล้อง/USB หรือค้นหาเลขคิว, HN, ชื่อ หรือเลือกจากคิวรอรับเข้าวันนี้",
        "ระบบตรวจ 251 ซ้ำ (ชื่อ วันเกิด เพศ สิทธิ์) เทียบกับข้อมูลตอนจอง; ถ้าไม่ตรงจะปิดปุ่มรับเข้า → ส่งเวชระเบียน",
        "เลือกสิทธิ์ที่ใช้จริง → ตรวจช่วงเวลา (ถ้านอกเวลาต้องระบุเหตุผล) → กด รับเข้าคิว",
        "ระบบเขียน opd.opd + opd.oqueue ใน HIMPRO 254 (frequency, queue, scrqueue) โดย reguser = ชื่อจาก hosdata.user.username และเปลี่ยนคิวเป็น WAITING",
        "หลังสำเร็จ ระบบตรวจซ้ำและแสดงเลขคิว HIS/ครั้งที่; ถ้าไม่แน่ชัดจะแสดง ambiguous → ห้ามส่งซ้ำ ให้ไป ศูนย์ซิงก์ข้อมูล เพื่อกระทบยอด",
      ],
      note: "คิวที่รับเข้าแล้วจะแสดง his_queue และ his_frequency; ผู้ป่วยไปต่อจุดคัดกรอง/ห้องตรวจตามขั้นตอน HIMPRO",
    },
    {
      no: "05",
      title: "ควบคุมคิวและจอแสดงคิว",
      points: [
        "หน้าควบคุมคิว: เรียกคิว → รับบริการ → พัก/ข้าม/ส่งต่อ → เสร็จสิ้น/ไม่มาตามนัด/ยกเลิก ตามขั้นตอนหน้างาน",
        "ปุ่ม พิมพ์ ใบนำทาง A5 ใช้พิมพ์ซ้ำ; การยกเลิกหรือเปลี่ยน QR ใช้ตัวเลือกในคิว",
        "จอแสดงคิวสำหรับทีวีและหน้าติดตามคิวผู้ป่วย (QR) อัปเดตอัตโนมัติ — ไม่มีชื่อหรือ HN ในหน้าสาธารณะ",
      ],
    },
    {
      no: "06",
      title: "กระดานคิวสาธารณะ",
      points: [
        "URL: https://hn.pluakdaenghospital.cloud/#/board — แสดงจุดบริการที่เปิดไว้ เฉพาะเลขคิวและจำนวนคิว",
        "เปิด/ปิดการแสดงจุดที่ จัดการจุดบริการ → แก้ไข → แสดงจุดนี้บนกระดานคิวสาธารณะ",
        "240 ส่งข้อมูลขึ้น VPS ทุกนาทีผ่าน flow:sync; ถ้า stale=true ให้ตรวจการซิงก์ที่ศูนย์ซิงก์ข้อมูล",
      ],
    },
    {
      no: "07",
      title: "จัดการจุดบริการและช่วงเวลา (ผู้ดูแล)",
      steps: [
        "จัดการจุดบริการ → แก้ไข: ชื่อ/ห้อง/อาคาร/ชั้น, roomcode, send_scr_room, clinic (ไม่บังคับ) และเปิด/ปิดจุดบริการ",
        "จัดการช่วงเวลา: เลือกวันที่ → ตั้งจุดบริการ จำนวนคิวต่อรอบ วันที่เริ่ม–สิ้นสุด และช่วงเวลา → สร้างรอบเวลาหลายวัน",
        "แก้ไข/ปิดรายรอบได้จากตาราง; ระบบข้ามรอบเวลาที่ซ้อนอยู่แล้ว",
      ],
      note: "ค่าห้องและ send_scr_room มีผลต่อการเขียน HIMPRO 254 — ต้องตรงกับข้อมูลที่ตกลงกับ HIMPRO",
    },
    {
      no: "08",
      title: "คำขอ HN ออนไลน์และการซิงก์",
      points: [
        "คำขอ HN จากผู้ป่วย (hn.pluakdaenghospital.cloud) ถูกซิงก์เข้าหน้า คำขอ HN ออนไลน์; เจ้าหน้าที่ตรวจสอบและอนุมัติ/ขอข้อมูลเพิ่ม",
        "ระบบมีคิวซิงก์อัตโนมัติทุกนาที (Task Scheduler) — ดูสถานะที่ ศูนย์ซิงก์ข้อมูล",
        "สถานะ 28 ธ.ค. 2569: ฟอร์ม HN online ปิดชั่วคราว (ยังไม่มี SMTP ที่ใช้งานได้) — เมื่อเปิดจะใช้ OTP ทางอีเมล",
      ],
    },
    {
      no: "09",
      title: "รายงาน ประวัติ และบัญชีผู้ใช้",
      points: [
        "รายงานและสถิติ: เลือกวันที่เพื่อดูภาพรวม",
        "ประวัติการจัดการคิว: ตรวจสอบว่าใครทำอะไรกับคิวใด (actor = ชื่อผู้ใช้จาก hosdata.user.username)",
        "บัญชีผู้ใช้: เปลี่ยนรหัสผ่าน/จัดการสิทธิ์ (ตามสิทธิ์ผู้ดูแล) — บัญชีผูกกับ HIMPRO hosdata.user",
      ],
    },
    {
      no: "10",
      title: "ปัญหาที่พบบ่อยและความปลอดภัย",
      points: [
        "เข้าสู่ระบบไม่ได้: ตรวจ username/รหัสผ่าน HIMPRO, สถานะบัญชี และวันหมดอายุ",
        "ไม่พบสิทธิ์/หลายสิทธิ์: ตรวจ pt.ptclass กับเวชระเบียน; ระบบให้เลือกเฉพาะสิทธิ์ที่ครอบคลุมวันนัด",
        "QR หมดอายุ/404: QR ใช้ได้ถึง 23:59 ของวันนัด; ตรวจว่าอยู่ในวันที่นัด หรือออก QR ใหม่",
        "คิว HIS ไม่แสดง: ตรวจ his_status / ศูนย์ซิงก์; ambiguous ให้กระทบยอดก่อน",
        "ความปลอดภัย: เก็บข้อมูลผู้ป่วยเป็นความลับ, อย่าแชร์ QR/HN/ชื่อ, ออกจากระบบเมื่อเลิกใช้",
      ],
    },
  ];

  return (
    <div className="sf-manual">
      <section className="sf-manual-hero">
        <div>
          <span className="sf-chip">
            <BookOpen size={15} /> คู่มือเจ้าหน้าที่ · อัปเดต 28 ธันวาคม 2569
          </span>
          <h2>คู่มือการใช้งานระบบ PDH QFlow</h2>
          <p>
            เริ่มต้นใช้งาน จองคิว รับเข้าคิว ใบนำทาง QR การตั้งค่าจุดบริการ
            และแก้ปัญหาที่พบบ่อยสำหรับเจ้าหน้าที่โรงพยาบาลปลวกแดง
          </p>
          <a
            className="sf-manual-download"
            href="./manual/PDHQFlow-User-Manual-TH.pdf"
            download="PDHQFlow-User-Manual-TH.pdf"
          >
            <Download size={18} />
            ดาวน์โหลดคู่มือ (PDF)
          </a>
        </div>
        <BookOpen className="sf-manual-mark" aria-hidden="true" />
      </section>

      <div className="sf-manual-grid">
        {sections.map((s) => (
          <section className="sf-manual-card" key={s.no}>
            <div className="sf-manual-title">
              <span>{s.no}</span>
              <h3>{s.title}</h3>
            </div>
            {s.steps && (
              <ol>
                {s.steps.map((step) => (
                  <li key={step}>{step}</li>
                ))}
              </ol>
            )}
            {s.points && (
              <ul>
                {s.points.map((point) => (
                  <li key={point}>{point}</li>
                ))}
              </ul>
            )}
            {s.note && <p className="sf-manual-note">{s.note}</p>}
          </section>
        ))}
      </div>
      <p className="sf-manual-footer">
        PDH QFlow · คู่มือการใช้งานระบบ · เอกสารสำหรับเจ้าหน้าที่ ·
        กรุณาตรวจสอบไฟล์ PDF ฉบับล่าสุดก่อนนำไปพิมพ์
      </p>
    </div>
  );
}

const links: [string, string, LucideIcon, boolean?][] = [
  ["/", "ภาพรวมระบบ", LayoutDashboard],
  ["/issue", "จองคิวล่วงหน้า", UserRoundCheck],
  ["/arrival", "รับเข้าคิว · สแกน QR", ScanLine],
  ["/records", "คำขอ HN ออนไลน์", FolderSearch, true],
  ["/queue", "ควบคุมคิว", Ticket],
  ["/tv", "จอแสดงคิว", Monitor],
  ["/points", "จัดการจุดบริการ", MapPinned, true],
  ["/slots", "จัดการช่วงเวลา", CalendarDays, true],
  ["/reports", "รายงานและสถิติ", BarChart3],
  ["/sync", "ศูนย์ซิงก์ข้อมูล", CloudCog, true],
  ["/audit", "ประวัติการจัดการคิว", History, true],
  ["/manual", "คู่มือการใช้งานระบบ", BookOpen],
  ["/account", "บัญชีผู้ใช้", ShieldCheck],
];
export default function Staff() {
  const path = useLocation().pathname,
    navigate = useNavigate(),
    client = useQueryClient();
  const [busy, setBusy] = useState(false),
    [open, toggle] = useState(false),
    [dark, theme] = useState(false),
    [collapsed, collapse] = useState(false),
    [filter, search] = useState(""),
    [sheet, setSheet] = useState<Sheet>();
  const session = useQuery({
    queryKey: ["staff-session"],
    queryFn: () => api("session"),
    retry: false,
    refetchInterval: 60000,
  });
  const user = session.data,
    admin = user?.role === "admin",
    tv = user?.role === "tv";
  useStaffSession(user?.actor);
  const [date, setDate] = useState("");
  const dated = path === "/slots" || path === "/reports" || path === "/queue";
  const day =
    dated && date && (path !== "/slots" || date >= today()) ? date : today();
  const board = useQuery<Board>({
    queryKey: ["board", user?.actor, day],
    queryFn: () => api(day === today() ? "board" : "board?date=" + day),
    enabled:
      !!user?.actor &&
      !tv &&
      !["/tv", "/records", "/sync", "/audit", "/manual"].includes(path),
    retry: false,
    refetchInterval: 10000,
  });
  useEffect(() => {
    toggle(false);
    window.scrollTo(0, 0);
    if (path !== "/print" || !user?.actor) setSheet(undefined);
  }, [path, user?.actor]);
  const run: Run = async (task, msg) => {
    if (busy) return;
    setBusy(true);
    try {
      await task();
      if (msg) toast.success(msg);
    } catch (e) {
      toast.error(info(e));
    } finally {
      await client.invalidateQueries();
      setBusy(false);
    }
  };
  async function print(t: TicketRow) {
    const data = await api("tickets/" + t.id + "/print", {
      version: t.version,
    });
    setSheet(data);
    navigate("/print");
  }
  if (session.isError)
    return (
      <div className="sf">
        <Empty>
          {info(session.error)}
          <button onClick={() => session.refetch()}>ลองใหม่</button>
        </Empty>
      </div>
    );
  if (!user)
    return (
      <div className="sf">
        <Empty>กำลังเชื่อมต่อ…</Empty>
      </div>
    );
  if (!user.actor)
    return (
      <div className="sf">
        <Login run={run} busy={busy} />
      </div>
    );
  if (tv)
    return (
      <div className="sf">
        <TV
          tvOnly
          defaultPoint={user.point}
          onLogout={() => run(() => api("logout", {}))}
        />
      </div>
    );
  if (path === "/tv")
    return (
      <div className="sf">
        <TV />
      </div>
    );
  const current = links.find(([url]) => url === path);
  const data = board.data;
  let content: ReactNode;
  if (current?.[3] && !admin) content = <Empty>ไม่มีสิทธิ์เข้าถึง</Empty>;
  else if (path === "/records") content = <Records run={run} />;
  else if (path === "/sync") content = <Sync run={run} />;
  else if (path === "/audit") content = <Audit />;
  else if (path === "/manual") content = <Manual />;
  else if (board.isError)
    content = (
      <Empty>
        {info(board.error)}
        <button onClick={() => board.refetch()}>ลองใหม่</button>
      </Empty>
    );
  else if (!data) content = <div className="sf-loading">กำลังโหลดข้อมูล…</div>;
  else if (path === "/account")
    content = (
      <Account
        run={run}
        admin={admin}
        actor={user.actor}
        points={data.points}
      />
    );
  else if (path === "/issue" && !user.live && !user.lab)
    content = <Empty>ยังไม่เปิดรับข้อมูลผู้ป่วย รอเชื่อมต่อฐาน qflow และ HIMPRO</Empty>;
  else if (path === "/issue")
    content = (
      <Issue
        points={data.points}
        run={run}
        print={print}
        admin={admin}
        bookingDays={user.bookingDays || 90}
      />
    );
  else if (path === "/arrival")
    content = (
      <Arrival board={data} points={data.points} run={run} print={print} />
    );
  else if (path === "/slots" || path === "/points")
    content = (
      <Settings
        key={path + day}
        day={day}
        board={data}
        run={run}
        slots={path === "/slots"}
      />
    );
  else if (path === "/reports") content = <Reports board={data} day={day} />;
  else if (path === "/print")
    content = sheet ? (
      <NavigationSheet sheet={sheet} cloud={user.cloud} track={user.track} points={data.points} />
    ) : (
      <Empty>
        เลือกคิวเพื่อเปิดใบนำทาง<NavLink to="/queue">ไปหน้าคิว</NavLink>
      </Empty>
    );
  else
    content = (
      <Queue
        board={data}
        control={path === "/queue"}
        run={run}
        print={print}
        admin={admin}
        day={day}
      />
    );
  const title = path === "/print" ? "ใบนำทาง A5" : current?.[1] || "ภาพรวมระบบ";
  return (
    <div
      className={
        "sf sf-shell" +
        (dark ? " sf-dark" : "") +
        (open ? " sf-open" : "") +
        (collapsed ? " sf-narrow" : "")
      }
      onKeyDown={(e) => {
        if (e.key === "Escape") toggle(false);
      }}
    >
      {open && (
        <button
          aria-label="ปิดเมนู"
          className="sf-backdrop"
          onClick={() => toggle(false)}
        />
      )}
      <aside>
        <Brand />
        <div className="sf-search">
          <Search />
          <input
            placeholder="ค้นหาเมนู"
            aria-label="ค้นหาเมนู"
            value={filter}
            onChange={(e) => search(e.target.value)}
          />
        </div>
        <nav>
          {links
            .filter(
              ([, s, , restricted]) =>
                (admin || !restricted) &&
                s.toLowerCase().includes(filter.toLowerCase()),
            )
            .map(([url, s, I]) => (
              <NavLink
                key={url}
                to={url}
                title={s}
                onClick={() => toggle(false)}
                end
              >
                <I />
                <span>{s}</span>
              </NavLink>
            ))}
        </nav>
        <button
          className="sf-logout"
          onClick={() =>
            run(async () => {
              if (!(await confirmAction("ออกจากระบบหรือไม่"))) return;
              await api("logout", {});
              localStorage.setItem("staff-lock", String(Date.now()));
              await client.cancelQueries();
              client.setQueryData(["staff-session"], { actor: null });
              client.removeQueries({
                predicate: (q) => q.queryKey[0] !== "staff-session",
              });
              setSheet(undefined);
              navigate("/");
            })
          }
        >
          <LogOut />
          <span>ออกจากระบบ</span>
        </button>
      </aside>
      <div className="sf-work">
        <header className="sf-top">
          <button
            aria-label="เมนู"
            onClick={() =>
              matchMedia("(max-width: 960px)").matches
                ? toggle(!open)
                : collapse(!collapsed)
            }
          >
            <Menu />
          </button>
          <div className="sf-crumb">
            PDH QFlow <ChevronRight /> {title}
          </div>
          <span className="sf-chip">
            {user.live
              ? "Intranet · 240"
              : user.lab
                ? "โหมดทดลอง · ข้อมูลสมมติ"
                : "รอเชื่อมต่อ 240"}
          </span>
          <button aria-label="สลับโหมดสี" onClick={() => theme(!dark)}>
            {dark ? <Sun /> : <Moon />}
          </button>
          <b>{user.actor}</b>
        </header>
        <main aria-busy={busy}>
          <div className="sf-row sf-heading">
            <h1>{title}</h1>
            {dated ? (
              <label>
                วันที่รับบริการ{" "}
                <input
                  aria-label="วันที่รับบริการ"
                  type="date"
                  min={path === "/slots" ? today() : undefined}
                  value={day}
                  onChange={(e) => setDate(e.target.value)}
                />
              </label>
            ) : (
              <small>
                <CalendarDays /> {dateThai(today())} · <Clock />
              </small>
            )}
          </div>
          {user.lab && (
            <div className="sf-alert sf-warn" style={{ marginBottom: 14 }}>
              โหมดทดลองในเครื่อง · ข้อมูลผู้ป่วยสมมติเท่านั้น ·
              ไม่เชื่อมต่อ HIMPRO จริงและไม่เขียน 254
            </div>
          )}
          <fieldset disabled={busy}>{content}</fieldset>
        </main>
      </div>
    </div>
  );
}

