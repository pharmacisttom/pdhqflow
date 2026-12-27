import { Account, useStaffSession } from "./account";
import { upcoming } from "./capacity";
import {
  useState,
  useEffect,
  useRef,
  type ReactNode,
  type FormEvent,
} from "react";
import { NavLink, useLocation, useNavigate } from "react-router-dom";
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
  CalendarDays,
  Check,
  ChevronRight,
  Clock3,
  CloudCog,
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
const today = () =>
  new Date().toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" });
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
      <span>
        <Navigation size={23} fill="currentColor" />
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
  slots,
  run,
  print,
  admin,
}: {
  points: Point[];
  slots: Slot[];
  run: Run;
  print: (t: TicketRow) => Promise<void>;
  admin: boolean;
}) {
  const [point, setPoint] = useState(""),
    [priority, setPriority] = useState(false);
  const navigate = useNavigate();
  const [hnValue, changeHn] = useState(""),
    [fullName, rename] = useState(""),
    [found, show] = useState<any[]>(),
    [visit, selectVisit] = useState("");
  function submit(e: FormEvent<HTMLFormElement>) {
    const { hn, name, reason, phone, address, dob, sex, checkin } = fields(e);
    run(async () => {
      if (
        !(await confirmAction(
          "ยืนยันออกคิว",
          nameOf(points, point) +
            (priority ? " • คิวเร่งด่วน" : " • จัดช่วงเวลาแรกที่ว่าง"),
        ))
      )
        return;
      const row = await api("tickets", {
        hn: hn.trim(),
        visit_key: visit || null,
        phone,
        address,
        dob,
        sex,
        checkin: !!checkin,
        name: name.trim(),
        point,
        verified: true,
        priority,
        reason,
      });
      toast.success("ออกคิว " + row.number + " แล้ว");
      navigate("/queue");
      await print(row);
    });
  }
  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>
          <UserRoundCheck /> ข้อมูลผู้เข้ารับบริการ
        </h2>
        <p>ระบุ HN และเลือกครั้งที่ลงทะเบียนตรวจวันนี้ก่อนออกคิว</p>
        <form className="sf-form" onSubmit={submit}>
          <label>
            HN ที่ตรวจสอบแล้ว
            <input
              required
              name="hn"
              placeholder="ระบุ HN ตามบัตรโรงพยาบาล"
              value={hnValue}
              onChange={(e) => {
                changeHn(e.target.value.toUpperCase());
                show(undefined);
                selectVisit("");
                rename("");
              }}
              maxLength={11}
              pattern="[A-Z0-9\-]{1,11}"
            />
          </label>
          <button
            type="button"
            disabled={!hnValue.trim()}
            onClick={() =>
              run(async () => {
                const result = await api("visits/lookup", {
                  hn: hnValue.trim(),
                });
                show(result.visits);
                selectVisit("");
                rename("");
              })
            }
          >
            <Search />
            ตรวจการยื่นบัตรวันนี้ · HIMPRO
          </button>
          {found && (
            <div className="sf-list">
              {found.length === 0 ? (
                <p>
                  ไม่พบรายการวันนี้ โปรดตรวจสอบกับเวชระเบียน อาจมีความล่าช้าในการส่งข้อมูล
                </p>
              ) : (
                found.map(({ visit: v, key, used, review_required }) => (
                  <button
                    key={key}
                    type="button"
                    disabled={used || review_required}
                    className={key === visit ? "sf-main" : ""}
                    onClick={() => {
                      selectVisit(key);
                      rename(v.fullname);
                    }}
                  >
                    ครั้งที่ {v.frequency} · {v.timereg} · {v.regroom} → {v.clinic}{" "}
                    ·{" "}
                    {v.queue_count > 1
                      ? "หลายคิว HIS"
                      : v.queue
                        ? "คิว HIS " + v.queue
                        : "ไม่พบคิว HIS"}{" "}
                    {review_required
                      ? "· ต้องตรวจสอบกับเวชระเบียน"
                      : used
                        ? "· ออกคิวแล้ว"
                        : key === visit
                          ? "✓"
                          : ""}
                  </button>
                ))
              )}
            </div>
          )}
          <label>
            ชื่อและนามสกุล
            <input
              required
              name="name"
              placeholder="แสดงหลังเลือกครั้งรับบริการ"
              value={fullName}
              readOnly
              onChange={(e) => rename(e.target.value)}
              maxLength={220}
            />
          </label>
          <details>
            <summary>ข้อมูลพื้นฐานเพิ่มเติม · เก็บเฉพาะภายใน</summary>
            <label>
              วันเกิด
              <input type="date" name="dob" max={today()} />
            </label>
            <label>
              เพศ
              <select name="sex">
                <option value="">ไม่ระบุ</option>
                <option>ชาย</option>
                <option>หญิง</option>
                <option>อื่นๆ</option>
              </select>
            </label>
            <label>
              โทรศัพท์
              <input type="tel" name="phone" maxLength={15} />
            </label>
            <label>
              ที่อยู่
              <input name="address" maxLength={50} />
            </label>
          </details>
          <label>
            จุดบริการ
            <SelectPoint
              points={points.filter((p) => p.open)}
              value={point}
              set={setPoint}
            />
          </label>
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
            <input type="checkbox" required /> ตรวจสอบตัวตนและคัดกรองเบื้องต้นแล้ว
          </label>
          <label className="sf-check">
            <input type="checkbox" name="checkin" />
            เช็กอินทันทีหากถึงรอบบริการแล้ว
          </label>
          <button className="sf-main" disabled={!visit}>
            <Ticket /> ออกคิวและดูใบนำทาง
          </button>
        </form>
      </section>
      <Capacity
        points={points}
        slots={upcoming(slots).filter((s) => !point || s.point === point)}
      />
    </div>
  );
}

function Queue({
  board,
  control,
  run,
  print,
  admin,
}: {
  board: Board;
  control: boolean;
  run: Run;
  print: (t: TicketRow) => Promise<void>;
  admin: boolean;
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
          : key === "transfer"
            ? nameOf(points, dest)
            : nameOf(points, t.point),
        ask,
      );
      if (!reply) return;
      const updated = await api("tickets/" + t.id + "/" + key, {
        version: t.version,
        ...(ask ? { reason: reply } : {}),
        ...(key === "transfer" ? { point: dest } : {}),
      });
      if (key === "transfer") {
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
        </p>
        <div className="sf-actions">
          {is("ISSUED", "WAITING_FOR_SLOT") &&
            btn("checkin", "เช็กอิน", UserRoundCheck, false, true)}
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
                const data = await api("tickets/" + t.id + "/arrival");
                const v = data.visit,
                  b = data.basic;
                const message = data.found
                  ? [
                      v
                        ? "ยื่นบัตร · ครั้งที่ " +
                          v.frequency +
                          " · " +
                          v.timereg +
                          " · " +
                          v.regroom +
                          " → " +
                          v.clinic
                        : "เจ้าหน้าที่บันทึกเอง",
                      "วันเกิด " + (b.dob || "—") + " · เพศ " + (b.sex || "—"),
                      "โทรศัพท์ " + (b.phone || "—"),
                      "ที่อยู่ " + (b.address || "—"),
                      "บันทึกโดย " + data.actor + " · " + data.created,
                    ].join("\n")
                  : "ไม่มีข้อมูลเพิ่มเติมสำหรับคิวนี้";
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
            <Plus /> ลงทะเบียนเข้ารับบริการ
          </button>
        </div>
      </div>
      <Metrics rows={rows} />
      <div className="sf-grid">
        <section>
          <div className="sf-pad">
            <div className="sf-row">
              <h2>
                <Users /> รายการคิววันนี้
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
          : {}),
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
        <div className="sf-list">
          {(slots
            ? board.slots.filter((x) => !point || x.point === point)
            : board.points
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
        <form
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
          <button className="sf-main">บันทึก</button>
          {edit && (
            <button type="button" onClick={() => choose(undefined)}>
              ยกเลิกการแก้ไข
            </button>
          )}
        </form>
      </section>
    </div>
  );
}

function Reports({ board, day }: { board: Board; day: string }) {
  const [point, set] = useState("");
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
    </>
  );
}

function Records({ run }: { run: Run }) {
  return <Empty>ยังไม่เปิดรับคำขอ HN จาก VPS กรุณาติดต่อเวชระเบียน</Empty>;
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
function Sync({ run }: { run: Run }) {
  const { data, error } = useQuery({
    queryKey: ["sync"],
    queryFn: () => api("sync"),
    refetchInterval: 15000,
    retry: false,
  });
  if (error) return <p>{info(error)}</p>;
  if (!data) return <p>กำลังโหลด…</p>;
  return (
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
  );
}

function TV() {
  const { data, isError } = useQuery({
    queryKey: ["display"],
    queryFn: () => api("display"),
    refetchInterval: 4000,
    retry: false,
  });
  const [point, set] = useState("");
  const calls =
    data?.calls.filter((t: TicketRow) => !point || point === t.point) || [];
  return (
    <main className="sf-tv">
      <div className="sf-row">
        <Brand />
        <Clock />
      </div>
      <div className="sf-row sf-tv-control">
        {data && (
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
        <NavLink to="/">กลับหน้าหลัก</NavLink>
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
            <span>{nameOf(data.points, t.point)}</span>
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
  points,
}: {
  sheet: Sheet;
  cloud: string;
  points: Point[];
}) {
  const navigate = useNavigate();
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
          <header>โรงพยาบาลปลวกแดง · จังหวัดระยอง</header>
          <h1>ใบนำทางผู้ป่วย</h1>
          <div>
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
          <p>กรุณามาลงทะเบียนตามช่วงเวลาที่กำหนด และนำใบนี้ติดตัวตลอดการรับบริการ</p>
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
            {t.token && cloud ? (
              <QRCodeSVG
                size={114}
                marginSize={4}
                level="M"
                value={cloud + "#/journey/" + t.token}
              />
            ) : (
              <b>ติดตามที่จุดบริการ</b>
            )}
            <div>
              <b>{cloud ? "สแกนเพื่อติดตามสถานะคิว" : "กรุณารอเรียกตามหมายเลขคิว"}</b>
              <br />
              {cloud ? "กรุณาเก็บ QR นี้เป็นความลับ" : ""}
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
          <p>เข้าใช้งานด้วยบัญชีเจ้าหน้าที่ของโรงพยาบาล</p>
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
          <small>สำหรับเจ้าหน้าที่ที่ได้รับอนุญาตเท่านั้น</small>
        </div>
      </div>
    </div>
  );
}

const links: [string, string, LucideIcon, boolean?][] = [
  ["/", "ภาพรวมระบบ", LayoutDashboard],
  ["/issue", "ลงทะเบียนเข้ารับบริการ", UserRoundCheck],
  ["/records", "คำขอ HN ออนไลน์", FolderSearch, true],
  ["/queue", "ควบคุมคิว", Ticket],
  ["/tv", "จอแสดงคิว", Monitor],
  ["/points", "จัดการจุดบริการ", MapPinned, true],
  ["/slots", "จัดการช่วงเวลา", CalendarDays, true],
  ["/reports", "รายงานและสถิติ", BarChart3],
  ["/sync", "ศูนย์ซิงก์ข้อมูล", CloudCog, true],
  ["/audit", "ประวัติการจัดการคิว", History, true],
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
    admin = user?.role === "admin";
  useStaffSession(user?.actor);
  const [date, setDate] = useState("");
  const dated = path === "/slots" || path === "/reports";
  const day =
    dated && date && (path !== "/slots" || date >= today()) ? date : today();
  const board = useQuery<Board>({
    queryKey: ["board", user?.actor, day],
    queryFn: () => api(day === today() ? "board" : "board?date=" + day),
    enabled:
      !!user?.actor && !["/tv", "/records", "/sync", "/audit"].includes(path),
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
  else if (path === "/issue" && !user.live)
    content = <Empty>ยังไม่เปิดรับข้อมูลผู้ป่วย รอเชื่อมต่อฐาน qflow และ HIMPRO</Empty>;
  else if (path === "/issue")
    content = (
      <Issue
        points={data.points}
        slots={data.slots}
        run={run}
        print={print}
        admin={admin}
      />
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
      <NavigationSheet sheet={sheet} cloud={user.cloud} points={data.points} />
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
            {user.live ? "Intranet · 240" : "รอเชื่อมต่อ 240"}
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
          <fieldset disabled={busy}>{content}</fieldset>
        </main>
      </div>
    </div>
  );
}
