import React, { useEffect, useRef, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import { useForm } from "react-hook-form";
import { useQuery } from "@tanstack/react-query";
import { z } from "zod";
import { toast } from "sonner";
import { useTranslation, initReactI18next } from "react-i18next";
import i18next from "i18next";
import {
  Activity,
  ArrowLeft,
  ArrowRight,
  Check,
  ChevronRight,
  CircleHelp,
  ClipboardPlus,
  Copy,
  Globe2,
  Hospital,
  IdCard,
  Inbox,
  MapPin,
  Monitor,
  RefreshCw,
  ScanLine,
  ShieldCheck,
  Ticket,
} from "lucide-react";
import { api } from "./api";
import "./cloud.css";

const i18n = i18next.createInstance();
void i18n.use(initReactI18next).init({
  lng: "th",
  fallbackLng: "th",
  resources: {
    th: {
      translation: {
        hospital: "โรงพยาบาลปลวกแดง",
        portal: "บริการผู้ป่วยออนไลน์",
        new: "ลงทะเบียนผู้ป่วยใหม่",
        existing: "ค้นหา HN เดิม",
        status: "ติดตามคำขอ",
        id: "ข้อมูลผู้ป่วย",
        verify: "ยืนยันอีเมล",
        review: "ตรวจสอบ",
        request: "ส่งคำขอ",
        card: "บัตรประจำตัวผู้ป่วย",
        help: "คำถามที่พบบ่อย",
        back: "ย้อนกลับ",
        next: "ถัดไป",
        home: "หน้าหลัก",
      },
    },
    en: {
      translation: {
        hospital: "Pluakdaeng Hospital",
        portal: "Online patient services",
        new: "Register as a new patient",
        existing: "Find my HN",
        status: "Track a request",
        id: "Patient details",
        verify: "Verify email",
        review: "Review",
        request: "Submit request",
        card: "Patient card",
        help: "Frequently asked questions",
        back: "Back",
        next: "Continue",
        home: "Home",
      },
    },
  },
  interpolation: { escapeValue: false },
});

const THAI_MONTHS = [
  "มกราคม",
  "กุมภาพันธ์",
  "มีนาคม",
  "เมษายน",
  "พฤษภาคม",
  "มิถุนายน",
  "กรกฎาคม",
  "สิงหาคม",
  "กันยายน",
  "ตุลาคม",
  "พฤศจิกายน",
  "ธันวาคม",
];
const EN_MONTHS = [
  "January",
  "February",
  "March",
  "April",
  "May",
  "June",
  "July",
  "August",
  "September",
  "October",
  "November",
  "December",
];

function parseIsoDate(value: string) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || "");
  if (!m) return null;
  const y = Number(m[1]);
  const mo = Number(m[2]);
  const d = Number(m[3]);
  const dt = new Date(y, mo - 1, d);
  if (!y || !mo || !d || dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d)
    return null;
  return { y, m: mo, d };
}

/** Patient-facing dates always show the Buddhist Era year (พ.ศ.). */
function thaiDate(value: string | null | undefined): string {
  const p = parseIsoDate(value || "");
  if (!p) return value || "";
  return `${p.d} ${THAI_MONTHS[p.m - 1]} ${p.y + 543}`;
}

function isoFromBE(day: string, month: string, yearBE: string): string {
  const d = Number(day);
  const m = Number(month);
  const y = Number(yearBE) - 543;
  if (!d || !m || !y) return "";
  const iso = `${y}-${String(m).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
  return parseIsoDate(iso) ? iso : "";
}

function daysInMonth(month: string, yearBE: string): number {
  if (!month) return 31;
  const y = yearBE ? Number(yearBE) - 543 : 2000;
  return new Date(y, Number(month), 0).getDate();
}

function ThaiDobInput({
  value,
  onChange,
  l,
}: {
  value: string;
  onChange: (iso: string) => void;
  l: (a: string, b: string) => string;
}) {
  const [day, setDay] = useState("");
  const [month, setMonth] = useState("");
  const [year, setYear] = useState("");
  const sent = useRef("");

  // Sync only when the form value changed outside this component. Internally,
  // partial/invalid selections stay visible until the patient completes them.
  useEffect(() => {
    if (value === sent.current) return;
    const p = parseIsoDate(value);
    if (p) {
      setDay(String(p.d));
      setMonth(String(p.m));
      setYear(String(p.y + 543));
    } else {
      setDay("");
      setMonth("");
      setYear("");
    }
    sent.current = value;
  }, [value]);

  const today = new Date().toLocaleDateString("sv-SE", { timeZone: "Asia/Bangkok" });
  const years: number[] = [];
  for (let y = Number(today.slice(0, 4)) + 543; y >= 2393; y--) years.push(y);
  const days = daysInMonth(month, year);

  function choose(next: { day?: string; month?: string; year?: string }) {
    let d = next.day ?? day;
    const m = next.month ?? month;
    const y = next.year ?? year;
    if (d && Number(d) > daysInMonth(m, y)) d = "";
    setDay(d);
    setMonth(m);
    setYear(y);
    let iso = isoFromBE(d, m, y);
    if (iso && iso > today) iso = "";
    if (iso !== sent.current) {
      sent.current = iso;
      onChange(iso);
    }
  }

  return (
    <div className="cl-dob-parts">
      <select
        aria-label={l("วันเกิด - วัน", "Birth day")}
        value={day}
        onChange={(e) => choose({ day: e.target.value })}
      >
        <option value="">{l("วัน", "Day")}</option>
        {Array.from({ length: days }, (_, i) => i + 1).map((d) => (
          <option key={d} value={d}>
            {d}
          </option>
        ))}
      </select>
      <select
        aria-label={l("วันเกิด - เดือน", "Birth month")}
        value={month}
        onChange={(e) => choose({ month: e.target.value })}
      >
        <option value="">{l("เดือน", "Month")}</option>
        {THAI_MONTHS.map((name, i) => (
          <option key={name} value={i + 1}>
            {l(name, EN_MONTHS[i])}
          </option>
        ))}
      </select>
      <select
        aria-label={l("วันเกิด - ปี พ.ศ.", "Birth year (B.E.)")}
        value={year}
        onChange={(e) => choose({ year: e.target.value })}
      >
        <option value="">{l("ปี (พ.ศ.)", "Year (B.E.)")}</option>
        {years.map((y) => (
          <option key={y} value={y}>
            {y}
          </option>
        ))}
      </select>
    </div>
  );
}

function Building() {
  return (
    <svg
      className="cl-art"
      viewBox="0 0 488 270"
      fill="none"
      aria-hidden="true"
    >
      <defs>
        <pattern
          id="windows"
          width="24"
          height="30"
          patternUnits="userSpaceOnUse"
        >
          <rect x="4" y="4" width="14" height="19" rx="2" fill="#72bcbd" />
          <path d="M4 10H18" stroke="#388b95" strokeWidth="2" />
        </pattern>
        <g id="tree">
          <path
            d="M1 68C-21 68 -18 36 -9 11Q0 -11 9 11C18 36 21 68 1 68"
            fill="currentColor"
          />
          <path
            d="M0 31V82M0 52L-7 43M0 44L6 35"
            stroke="#15565b"
            strokeWidth="2.7"
            strokeLinecap="round"
          />
        </g>
      </defs>
      <circle cx="264" cy="178" r="163" fill="#bce8dd" />
      <circle cx="383" cy="72" r="39" fill="#ffd899" />
      <path
        d="M52 103h95M100 103a25 25 0 0 0-50 0M307 46h47M34 136h38"
        stroke="#fff"
        strokeWidth="10"
        strokeLinecap="round"
      />
      <path
        d="M127 59q9 -9 17 0q7 -10 17 0M395 116q10 -9 17 0q7 -10 17 0"
        stroke="#418d8a"
        strokeWidth="3"
        strokeLinecap="round"
      />
      <path d="M11 240Q63 163 125 198T265 193T482 241" fill="#69bfa4" />
      <rect x="82" y="131" width="320" height="110" fill="#f6fffe" />
      <rect x="93" y="146" width="298" height="84" fill="url(#windows)" />
      <rect x="76" y="126" width="332" height="10" rx="2" fill="#208884" />
      <rect x="170" y="78" width="151" height="164" fill="#d6f0eb" />
      <rect x="183" y="78" width="125" height="164" fill="white" />
      <rect x="164" y="72" width="163" height="10" rx="2" fill="#135d67" />
      <path d="M245 94v32m-16 -16h32" stroke="#06927e" strokeWidth="11" />
      <rect x="196" y="139" width="98" height="39" fill="#96d7cd" />
      <path d="M218 139v40m27-40v40m27-40v40" stroke="white" strokeWidth="5" />
      <rect x="209" y="195" width="72" height="46" fill="#306773" />
      <path
        d="M245 195v46M185 198v43m120-43v43"
        stroke="#99cfc9"
        strokeWidth="5"
      />
      <rect x="170" y="184" width="151" height="14" rx="2" fill="#128477" />
      <use
        href="#tree"
        transform="translate(55 145) scale(1.2)"
        color="#429b82"
      />
      <use
        href="#tree"
        transform="translate(80 178) scale(.8)"
        color="#0e7368"
      />
      <use
        href="#tree"
        transform="translate(425 123) scale(1.45)"
        color="#20826c"
      />
      <use href="#tree" transform="translate(396 166)" color="#44a18a" />
      <path
        d="M21 243H464"
        stroke="#267f79"
        strokeWidth="4"
        strokeLinecap="round"
      />
      <path d="M210 245H279L318 270H171Z" fill="#c6e6dd" />
    </svg>
  );
}

type BoardItem = { number: string; his_queue?: number | null };
type BoardTicket = BoardItem & {
  state: string;
  start?: string | null;
  end?: string | null;
  priority?: boolean;
};
type BoardPoint = {
  code: string;
  name: string;
  room?: string | null;
  building?: string | null;
  floor?: string | null;
  english?: string | null;
  counts: { waiting: number; called: number; serving: number; completed: number };
  called: BoardItem[];
  serving: BoardItem[];
  waiting: BoardItem[];
  state_counts?: Record<string, number>;
  tickets?: BoardTicket[];
};
type Board = {
  facility: string;
  hospital: string;
  date: string;
  generated_at: number;
  points: BoardPoint[];
};

const BOARD_STATES: [string, string, string][] = [
  ["CALLED", "กำลังเรียก", "Now calling"],
  ["IN_SERVICE", "กำลังรับบริการ", "In service"],
  ["WAITING", "รอเรียก", "Waiting"],
  ["WAITING_FOR_SLOT", "รอถึงช่วงเวลา", "Awaiting slot"],
  ["BOOKED", "จองคิวแล้ว", "Booked"],
  ["ISSUED", "ออกคิวแล้ว", "Issued"],
  ["ON_HOLD", "พักคิว", "On hold"],
  ["SKIPPED", "ข้ามคิว", "Skipped"],
  ["TRANSFERRED", "ส่งต่อ", "Transferred"],
  ["COMPLETED", "เสร็จสิ้น", "Completed"],
  ["NO_SHOW", "ไม่มาตามนัด", "No show"],
  ["CANCELLED", "ยกเลิก", "Cancelled"],
];

function PublicBoard({ l }: { l: (a: string, b: string) => string }) {
  const q = useQuery({
    queryKey: ["public-board"],
    queryFn: () => api("public/board"),
    refetchInterval: 15000,
    retry: false,
  });
  const b: Board | undefined = q.data?.board;
  const boardTime = q.data?.checked || q.data?.updated;
  const updated = boardTime
    ? new Date(boardTime * 1000).toLocaleTimeString("th-TH", {
        hour: "2-digit",
        minute: "2-digit",
      })
    : "";
  const err = q.error instanceof Error ? q.error.message : "";

  return (
    <section className="cl-panel cl-board">
      <div className="cl-board-top">
        <div>
          <p className="cl-kicker">
            <Monitor size={18} /> {l("กระดานคิวสาธารณะ", "Public queue board")}
          </p>
          <h1>{b?.hospital || l("โรงพยาบาลปลวกแดง", "Pluakdaeng Hospital")}</h1>
          <p className="cl-board-date">
            {b?.date ? thaiDate(b.date) : ""}
            {updated ? " · " + l("อัปเดต ", "Updated ") + updated : ""}
          </p>
        </div>
        <button className="cl-lang" onClick={() => q.refetch()}>
          <RefreshCw size={16} /> {l("รีเฟรช", "Refresh")}
        </button>
      </div>
      {q.isLoading ? (
        <p role="status">…</p>
      ) : q.isError ? (
        <p role="alert">
          {err || l("ยังไม่มีข้อมูลคิวที่เผยแพร่", "No published queue data yet.")}
        </p>
      ) : !b || !b.points?.length ? (
        <p role="alert">
          {l(
            "ยังไม่มีจุดบริการที่เปิดแสดงคิวสาธารณะ",
            "No service points are published yet.",
          )}
        </p>
      ) : (
        <>
          {q.data?.stale && (
            <div className="cl-tip">
              <RefreshCw size={16} />{" "}
              {l(
                "ข้อมูลอาจไม่ใช่ล่าสุด โปรดตรวจสอบที่จุดบริการ",
                "The board may be stale. Please check at the service desk.",
              )}
            </div>
          )}
          <div className="cl-board-points">
            {b.points.map((p) => {
              const tickets: BoardTicket[] = p.tickets ?? [
                ...p.called.map((i) => ({ ...i, state: "CALLED" })),
                ...p.serving.map((i) => ({ ...i, state: "IN_SERVICE" })),
                ...p.waiting.map((i) => ({ ...i, state: "WAITING" })),
              ];
              const stateCounts: Record<string, number> = p.state_counts ?? {
                CALLED: p.counts.called,
                IN_SERVICE: p.counts.serving,
                WAITING: p.counts.waiting,
                COMPLETED: p.counts.completed,
              };
              const slotCounts = new Map<string, number>();
              for (const ticket of tickets) {
                if (ticket.start && ticket.end) {
                  const key = ticket.start + "–" + ticket.end;
                  slotCounts.set(key, (slotCounts.get(key) ?? 0) + 1);
                }
              }
              const stateLabel = (state: string) => {
                const found = BOARD_STATES.find(([code]) => code === state);
                return found ? l(found[1], found[2]) : state;
              };
              return (
                <article key={p.code} className="cl-board-point">
                  <div className="cl-board-pointhead">
                    <div>
                      <h2>{p.name}</h2>
                      <small>
                        {[
                          p.english || p.code,
                          p.room,
                          p.building,
                          p.floor ? l("ชั้น ", "Floor ") + p.floor : "",
                        ]
                          .filter(Boolean)
                          .join(" · ")}
                      </small>
                    </div>
                    <div className="cl-board-live">
                      <div>
                        <small>{l("กำลังเรียก", "Now calling")}</small>
                        <strong>
                          {p.called.length
                            ? p.called.map((i) => i.number).join(", ")
                            : "—"}
                        </strong>
                      </div>
                      <div>
                        <small>{l("กำลังให้บริการ", "In service")}</small>
                        <strong>
                          {p.serving.length
                            ? p.serving.map((i) => i.number).join(", ")
                            : "—"}
                        </strong>
                      </div>
                    </div>
                  </div>
                  <div
                    className="cl-statecounts"
                    aria-label={l("สถานะคิวทั้งหมดวันนี้", "All queue statuses today")}
                  >
                    {BOARD_STATES.map(([code, th, en]) => {
                      const count = stateCounts[code] ?? 0;
                      return (
                        <div
                          key={code}
                          className={`cl-statecount cl-state-${code.toLowerCase()}${count ? " has" : " zero"}`}
                        >
                          <span>{l(th, en)}</span>
                          <b>{count}</b>
                        </div>
                      );
                    })}
                  </div>
                  {slotCounts.size > 0 && (
                    <div className="cl-slotrow">
                      <span className="cl-slotrow-label">
                        {l("ช่วงเวลาวันนี้", "Today's time slots")}
                      </span>
                      <div className="cl-slotpills">
                        {[...slotCounts.entries()].map(([slot, count]) => (
                          <span key={slot} className="cl-slotpill">
                            {slot}
                            <b>{count}</b>
                          </span>
                        ))}
                      </div>
                    </div>
                  )}
                  <div className="cl-qtablewrap">
                    {tickets.length === 0 ? (
                      <p className="cl-qempty">
                        {l(
                          "ยังไม่มีคิวในระบบวันนี้",
                          "No queue tickets today yet.",
                        )}
                      </p>
                    ) : (
                      <table className="cl-qtable">
                        <thead>
                          <tr>
                            <th>{l("คิว", "Queue")}</th>
                            <th>{l("ช่วงเวลา", "Time slot")}</th>
                            <th>{l("สถานะ", "Status")}</th>
                            <th>{l("คิว HIS", "HIS queue")}</th>
                          </tr>
                        </thead>
                        <tbody>
                          {tickets.map((ticket, index) => (
                            <tr
                              key={ticket.number + "-" + index}
                              className={`cl-qrow-${ticket.state.toLowerCase()}`}
                            >
                              <td>
                                <strong>{ticket.number}</strong>
                              </td>
                              <td>
                                {ticket.start && ticket.end
                                  ? ticket.start + "–" + ticket.end
                                  : "—"}
                              </td>
                              <td>
                                <span
                                  className={`cl-statusbadge cl-state-${ticket.state.toLowerCase()}`}
                                >
                                  {stateLabel(ticket.state)}
                                </span>
                              </td>
                              <td>
                                {ticket.his_queue == null
                                  ? "—"
                                  : ticket.his_queue}
                              </td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    )}
                  </div>
                </article>
              );
            })}
          </div>
        </>
      )}
      <p className="cl-board-note">
        {l(
          "แสดงเลขคิว ช่วงเวลา และสถานะของคิววันนี้ — ไม่มีชื่อหรือ HN · อัปเดตทุก 15 วินาที",
          "Queue numbers, time slots and statuses for today — no names or HN. Refreshes every 15 seconds.",
        )}
      </p>
    </section>
  );
}

const kinds = [
  "thai",
  "nonthai",
  "pink",
  "passport",
  "certificate",
  "other",
  "none",
];
type Form = {
  purpose: string;
  kind: string;
  name: string;
  document: string;
  country: string;
  dob: string;
  guardian: string;
  email: string;
  reference: string;
  locale: string;
  notice: boolean;
  code: string;
  additional: string;
};
const initial: Form = {
  purpose: "new",
  kind: "thai",
  name: "",
  document: "",
  country: "",
  dob: "",
  guardian: "",
  email: "",
  reference: "",
  locale: "th",
  notice: false,
  code: "",
  additional: "",
};
export default function Cloud() {
  const { t, i18n: lang } = useTranslation(undefined, { i18n });
  const th = lang.language === "th";
  const l = (a: string, b: string) => (th ? a : b);
  const { pathname } = useLocation();
  const nav = useNavigate();
  const { register, watch, setValue, reset, handleSubmit } = useForm<Form>({
    defaultValues: initial,
  });
  const v = watch();
  const [step, setStep] = useState(0);
  const [mock, setMock] = useState("");
  const [otpSent, setOtpSent] = useState(false);
  const [busy, setBusy] = useState(false);
  const [msg, setMsg] = useState("");
  const [hn, setHn] = useState("");
  const adminMode = pathname === "/admin";
  const boardMode = pathname === "/board";
  const [adminKey, setAdminKey] = useState(
    () => (sessionStorage.getItem("pdh-cloud-admin") === "1" ? "1" : ""),
  );
  const [adminInput, setAdminInput] = useState("");
  const adminDash = useQuery({
    queryKey: ["cloud-admin"],
    enabled: adminMode,
    queryFn: () => api("admin/dashboard"),
    retry: false,
    refetchInterval: 15000,
  });
  const token = pathname.startsWith("/journey/") ? pathname.slice(9) : "";
  const cacheKey = token ? "pdh-qr-" + token.slice(0, 16) : "";
  const [offline, setOffline] = useState(!navigator.onLine);
  useEffect(() => {
    const on = () => setOffline(false);
    const off = () => setOffline(true);
    window.addEventListener("online", on);
    window.addEventListener("offline", off);
    return () => {
      window.removeEventListener("online", on);
      window.removeEventListener("offline", off);
    };
  }, []);
  const track = useQuery({
    queryKey: ["journey", token],
    enabled: !!token,
    queryFn: async () => {
      try {
        const data = await api("public/journey", { token });
        try {
          localStorage.setItem(
            cacheKey,
            JSON.stringify({ data, cachedAt: Math.floor(Date.now() / 1000) }),
          );
        } catch {}
        return { ...data, _offline: false };
      } catch (e: any) {
        if (e?.status === 404 || e?.status === 403 || e?.status === 422) {
          try {
            localStorage.removeItem(cacheKey);
          } catch {}
          throw e;
        }
        try {
          const raw = localStorage.getItem(cacheKey);
          if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed?.data && parsed.data.expires > Date.now() / 1000) {
              return { ...parsed.data, _offline: true, _cachedAt: parsed.cachedAt };
            }
          }
        } catch {}
        throw e;
      }
    },
    retry: false,
    refetchInterval: offline ? false : 15000,
  });
  useEffect(() => {
    if (!offline && token) {
      void track.refetch();
    }
  }, [offline, token]);
  const status = useQuery({
    queryKey: ["request", v.reference],
    enabled: step === 4,
    queryFn: () => api("registrations/" + v.reference + "/status"),
    retry: false,
    refetchInterval: 15000,
  });
  const lookup = v.purpose === "status";
  const portalConfig = useQuery({
    queryKey: ["portal-config"],
    queryFn: () => api("portal/config"),
    retry: false,
  });
  const hnOnline = portalConfig.data?.hn_online === true;
  const international = ["passport", "certificate", "other"].includes(v.kind);
  const id13 = ["thai", "nonthai", "pink"].includes(v.kind);
  const ageDate = new Date();
  ageDate.setFullYear(ageDate.getFullYear() - 18);
  const guardian = !!v.dob && v.dob > ageDate.toISOString().slice(0, 10);
  const names = [
    l("บัตรประชาชนไทย", "Thai national ID"),
    l("เลขประจำตัวคนต่างด้าว", "Non-Thai ID"),
    l("บัตรสีชมพู", "Pink card"),
    l("หนังสือเดินทาง", "Passport"),
    l("หนังสือรับรองบุคคล", "Certificate of identity"),
    l("เอกสารอื่น", "Other document"),
    l("ไม่มีเอกสาร • ให้เจ้าหน้าที่ตรวจสอบ", "No document • staff review"),
  ];
  const states: Record<string, string> = {
    submitted: l("รับคำขอแล้ว", "Request received"),
    review: l("กำลังตรวจสอบ", "Under review"),
    more: l("ต้องการข้อมูลเพิ่มเติม", "More information needed"),
    approved: l("อนุมัติแล้ว", "Approved"),
    rejected: l("กรุณาติดต่อเวชระเบียน", "Contact medical records"),
    ISSUED: l("ออกคิวแล้ว", "Issued"),
    BOOKED: l("จองคิวแล้ว", "Booked"),
    WAITING_FOR_SLOT: l("รอถึงช่วงเวลา", "Awaiting time slot"),
    CHECKED_IN: l("เช็กอินแล้ว", "Checked in"),
    WAITING: l("รอเรียกคิว", "Waiting"),
    CALLED: l("ถึงคิวของคุณแล้ว", "Your turn"),
    IN_SERVICE: l("กำลังรับบริการ", "In service"),
    ON_HOLD: l("พักคิว", "On hold"),
    SKIPPED: l("ข้ามคิว", "Skipped"),
    TRANSFERRED: l("ส่งต่อ", "Transferred"),
    COMPLETED: l("เสร็จสิ้น", "Completed"),
    NO_SHOW: l("ไม่มาตามเวลา", "No show"),
    CANCELLED: l("ยกเลิก", "Cancelled"),
  };
  useEffect(() => {
    document.documentElement.lang = lang.language;
    document.title = t("portal") + " • PDH";
  }, [lang.language, t]);
  useEffect(() => {
    window.scrollTo(0, 0);
    setMsg("");
  }, [step]);
  const begin = (purpose: string) => {
    reset({ ...initial, purpose, locale: lang.language });
    setHn("");
    setStep(purpose === "status" ? 2 : 1);
  };
  const run = async (fn: () => Promise<void>) => {
    if (busy) return;
    setBusy(true);
    setMsg("");
    try {
      await fn();
    } catch (e) {
      setMsg(
        e instanceof Error
          ? e.message
          : l("เกิดข้อผิดพลาด โปรดลองอีกครั้ง", "Please try again"),
      );
    } finally {
      setBusy(false);
    }
  };
  const home = () => {
    setOtpSent(false);
    setMock("");
    if (step >= 2) {
      void run(async () => {
        await api("auth/email/clear", {});
        window.location.replace(window.location.href.split("#")[0]);
        window.location.reload();
      });
    } else {
      setStep(0);
      reset(initial);
      nav("/");
    }
  };
  const submit = handleSubmit((data) =>
    run(async () => {
      if (step === 1) {
        if (!v.dob) {
          setMsg(l("กรุณาเลือกวันเกิด (พ.ศ.)", "Please select your date of birth."));
          return;
        }
        setStep(2);
        return;
      }
      if (step === 2 && !mock && !otpSent) {
        if (!z.string().email().safeParse(data.email).success)
          throw Error(l("กรุณากรอกอีเมลให้ถูกต้อง", "Enter a valid email address"));
        const sent = await api("auth/email/otp", {
          email: data.email,
          locale: data.locale,
        });
        if (sent.mockCode) setMock(sent.mockCode);
        else setOtpSent(true);
        return;
      }
      if (step === 2) {
        await api("auth/email/verify", {
          code: data.code,
          reference: data.reference,
        });
        setMock("");
        setOtpSent(false);
        setStep(lookup ? 4 : 3);
        return;
      }
      if (step === 3) {
        const { purpose, kind, name, dob, document, country, guardian, email } =
          data;
        const res = await api("registrations", {
          purpose,
          kind,
          name,
          dob,
          document,
          country,
          guardian,
          email,
          notice: data.notice ? "demo-v4.0" : "",
        });
        setValue("reference", res.reference);
        setStep(4);
        return;
      }
      await api("registrations/" + data.reference + "/additional-information", {
        additional: data.additional,
      });
      await status.refetch();
    }),
  );
  // A revoked link or an expired session must hide previously cached data.
  const q = track.isError ? undefined : track.data;
  const lastChecked = q?.checked ? Number(q.checked) : q?.updated;
  const stale =
    track.isError || !q?.updated || !lastChecked || Date.now() / 1000 - lastChecked > 180;
  const progress = status.isError ? undefined : status.data?.status;
  const faq = [
    [
      l("ต้องใช้เอกสารอะไรบ้าง", "Which documents do I need?"),
      l(
        "เตรียมบัตรประจำตัวหรือหนังสือเดินทางฉบับจริง กรณีไม่มีเอกสาร ให้ติดต่อเวชระเบียน",
        "Bring your original ID or passport. Without documents, contact medical records.",
      ),
    ],
    [
      l("ลงทะเบียนแล้วได้คิวเลยหรือไม่", "Does registration reserve a queue?"),
      l(
        "การขอ HN ไม่ได้จองคิว กรุณาติดต่อจุดลงทะเบียนที่โรงพยาบาลเพื่อรับใบนำทาง",
        "Registration does not book a queue. Collect your navigation sheet at the hospital.",
      ),
    ],
    [
      l("ติดตามคิวได้อย่างไร", "How can I follow my queue?"),
      l(
        "สแกน QR บนใบนำทางด้วยกล้องมือถือ เก็บใบนำทางไว้กับตัวตลอดการรับบริการ",
        "Scan the QR on your navigation sheet with your phone camera. Keep your sheet private.",
      ),
    ],
  ];
  return (
    <div className="cl">
      <header>
        <div>
          <button className="cl-brand" onClick={home}>
            <span className="cl-brandmark">
              <img
                src="./ui/brand/pdh-logo-transparent-256.png"
                alt="ตราโรงพยาบาลปลวกแดง"
                width={46}
                height={46}
              />
            </span>
            <b>
              {t("hospital")}
              <small>PDH QFLOW</small>
            </b>
          </button>
          <button
            className="cl-lang"
            onClick={() => {
              void lang.changeLanguage(th ? "en" : "th");
            }}
          >
            <Globe2 size={18} />
            {l("English", "ภาษาไทย")}
          </button>
        </div>
      </header>
      <main>
        <div className="cl-demo">
          <ShieldCheck size={16} />
          {l(
            hnOnline
              ? "โรงพยาบาลปลวกแดง · ลงทะเบียนขอ HN และติดตามคิวออนไลน์"
              : "โรงพยาบาลปลวกแดง · ตรวจสอบคิวออนไลน์",
            hnOnline
              ? "Pluakdaeng Hospital · online HN registration & queue tracking"
              : "Pluakdaeng Hospital · online queue tracking",
          )}
        </div>
        {boardMode ? (
          <PublicBoard l={l} />
        ) : adminMode ? (
          <section className="cl-panel">
            <p className="cl-kicker">
              <ShieldCheck size={18} />
              {l("แดชบอร์ดผู้ดูแล Cloud", "Cloud Admin Dashboard")}
            </p>
            {!adminDash.isSuccess ? (
              <form
                onSubmit={async (e) => {
                  e.preventDefault();
                  const k = adminInput.replace(/\D/g, "").slice(0, 6);
                  if (k.length !== 6) {
                    toast.error(
                      l(
                        "กรุณากรอกรหัส 6 หลักจาก Google Authenticator",
                        "Enter the 6-digit Google Authenticator code",
                      ),
                    );
                    return;
                  }
                  try {
                    await api("admin/login", { code: k });
                    setAdminInput("");
                    await adminDash.refetch();
                  } catch (err) {
                    toast.error(
                      err instanceof Error
                        ? err.message
                        : l("รหัสไม่ถูกต้อง", "Invalid code"),
                    );
                  }
                }}
              >
                <p>
                  {l(
                    "กรอกรหัส 6 หลักจากแอป Google Authenticator ของผู้ดูแล Cloud",
                    "Enter the 6-digit code from the Cloud administrator's Google Authenticator app.",
                  )}
                </p>
                <label>
                  {l("รหัส Google Authenticator", "Google Authenticator code")}
                  <input
                    required
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    pattern="[0-9]{6}"
                    maxLength={6}
                    value={adminInput}
                    onChange={(e) =>
                      setAdminInput(
                        e.target.value.replace(/\D/g, "").slice(0, 6),
                      )
                    }
                  />
                </label>
                <button className="cl-main" type="submit">
                  {l("ยืนยันและเข้าสู่แดชบอร์ด", "Verify and open dashboard")}
                </button>
              </form>
            ) : adminDash.isLoading ? (
              <p role="status">…</p>
            ) : adminDash.isError ? (
              <div>
                <p role="alert">
                  {l(
                    "ไม่สามารถโหลดข้อมูลได้ ตรวจสอบกุญแจผู้ดูแล",
                    "Unable to load dashboard. Verify admin key.",
                  )}
                </p>
                <button
                  className="cl-lang"
                  onClick={() => {
                    sessionStorage.removeItem("pdh-cloud-admin");
                    setAdminKey("");
                  }}
                >
                  {l("เปลี่ยนกุญแจ", "Reset Key")}
                </button>
              </div>
            ) : (
              <div>
                <div className="cl-pair">
                  <div>
                    {l("คำขอลงทะเบียนทั้งหมด", "Total Registrations")}
                    <b>{adminDash.data.registrations.total}</b>
                  </div>
                  <div>
                    {l("รอตรวจ / กำลังตรวจ", "Pending / Review")}
                    <b>
                      {adminDash.data.registrations.submitted +
                        adminDash.data.registrations.review}
                    </b>
                  </div>
                  <div>
                    {l("อนุมัติแล้ว", "Approved")}
                    <b>{adminDash.data.registrations.approved}</b>
                  </div>
                  <div>
                    {l("QR ใช้งานอยู่", "Active QR")}
                    <b>{adminDash.data.projections.active}</b>
                  </div>
                </div>
                <div className="cl-pair" style={{ marginTop: 16 }}>
                  <div>
                    {l("Outbox รอส่ง", "Outbox Pending")}
                    <b>{adminDash.data.sync.outbox_pending}</b>
                  </div>
                  <div>
                    {l("Outbox ส่งแล้ว", "Outbox Sent")}
                    <b>{adminDash.data.sync.outbox_sent}</b>
                  </div>
                  <div>
                    {l("Outbox ล้มเหลว", "Outbox Failed")}
                    <b>{adminDash.data.sync.outbox_failed}</b>
                  </div>
                  <div>
                    {l("Inbox รับแล้ว", "Inbox Received")}
                    <b>{adminDash.data.sync.inbox_total}</b>
                  </div>
                </div>
                <div style={{ marginTop: 16, display: "flex", gap: 8 }}>
                  <button
                    className="cl-lang"
                    onClick={() => adminDash.refetch()}
                  >
                    <RefreshCw size={16} />
                    {l("รีเฟรช", "Refresh")}
                  </button>
                  <button
                    className="cl-lang"
                    onClick={async () => {
                      try {
                        await api("admin/logout", {});
                      } catch {
                        // ignore: the session may already be expired
                      }
                      sessionStorage.removeItem("pdh-cloud-admin");
                      setAdminKey("");
                      window.location.reload();
                    }}
                  >
                    {l("ออกจากโหมดผู้ดูแล", "Lock")}
                  </button>
                </div>
              </div>
            )}
          </section>
        ) : token ? (
          <section className="cl-panel cl-track">
            <p className="cl-kicker">
              <Ticket />
              {l("ติดตามคิวของฉัน", "My queue")}
            </p>
            {track.isLoading ? (
              <p role="status">…</p>
            ) : track.isError ? (
              <p role="alert">
                {track.error instanceof Error && track.error.message !== "Failed to fetch"
                  ? track.error.message
                  : l(
                      "ไม่สามารถเชื่อมต่อระบบได้ กรุณาลองใหม่อีกครั้ง",
                      "Cannot reach the server. Please try again.",
                    )}
              </p>
            ) : !q || q.expires <= Date.now() / 1000 ? (
              <p role="alert">
                {l(
                  "ไม่พบคิวหรือลิงก์หมดอายุ กรุณาติดต่อเจ้าหน้าที่",
                  "Link unavailable or expired. Please contact staff.",
                )}
              </p>
            ) : (
              <>
                {(offline || q._offline) && (
                  <div role="alert">
                    {l(
                      "ออฟไลน์ — แสดงข้อมูลล่าสุดเมื่อ " +
                        new Date((q._cachedAt || q.updated) * 1000).toLocaleTimeString() +
                        " โปรดตรวจสอบหน้าจอทีวีหรือจุดบริการ",
                      "Offline — showing cached status from " +
                        new Date((q._cachedAt || q.updated) * 1000).toLocaleTimeString() +
                        ". Please check the TV display or staff counter.",
                    )}
                  </div>
                )}
                {!offline && !q._offline && stale && (
                  <div role="alert">
                    {l(
                      "ข้อมูลอาจล่าช้า โปรดตรวจสอบกับจุดบริการ",
                      "Updates delayed. Check with staff.",
                    )}
                  </div>
                )}
                <strong>{q.number}</strong>
                <h1>{states[q.state] ?? q.state}</h1>
                <p>
                  <MapPin />
                  {q.location || q.point} · {q.room}
                </p>
                {q.date ? (
                  <p>
                    {l("วันนัด ", "Appointment ")}
                    <b>{thaiDate(q.date)}</b>
                  </p>
                ) : null}
                <p>
                  {q.start} – {q.end}
                </p>
                {q.his_queue ? (
                  <p>
                    {l("คิว HIS", "HIS queue")} <b>{q.his_queue}</b>
                    {q.his_oqueue_status ? " · " + q.his_oqueue_status : ""}
                  </p>
                ) : null}
                <div className="cl-pair">
                  <div>
                    {l("คิวก่อนหน้า", "Waiting ahead")}
                    <b>{q.ahead ?? "—"}</b>
                  </div>
                  <div>
                    {l("กำลังเรียก", "Now calling")}
                    <b>{q.called || "—"}</b>
                  </div>
                </div>
                <button className="cl-lang" onClick={() => track.refetch()}>
                  <RefreshCw size={16} />
                  {l("อัปเดต", "Updated")}{" "}
                  {new Date((q.checked || q.updated) * 1000).toLocaleTimeString()}
                </button>
              </>
            )}
          </section>
        ) : step === 0 ? (
          <>
            {hnOnline && (
              <>
                <section className="cl-hero">
                  <div>
                    <p className="cl-kicker">
                      <Activity size={18} /> PDH • PATIENT PORTAL
                    </p>
                    <h1>{t("portal")}</h1>
                    <p>
                      {l(
                        "ขอเลขประจำตัวผู้ป่วย (HN) ก่อนมารับบริการ",
                        "Request a hospital number (HN) before your visit.",
                      )}
                    </p>
                    <button className="cl-cta" onClick={() => begin("new")}>
                      <ClipboardPlus />
                      {t("new")}
                      <ArrowRight size={20} />
                    </button>
                  </div>
                  <Building />
                </section>
                <section className="cl-actions">
                  {(["existing", "status"] as const).map((k, i) => (
                    <button key={k} onClick={() => begin(k)}>
                      <span>{i ? <Inbox /> : <IdCard />}</span>
                      <b>
                        {t(k)}
                        <small>
                          {i
                            ? l("ตรวจสอบผลด้วยรหัสอ้างอิง", "Use your reference code")
                            : l("สำหรับผู้ที่เคยมารับบริการ", "For returning patients")}
                        </small>
                      </b>
                      <ChevronRight />
                    </button>
                  ))}
                </section>
              </>
            )}
            <PublicBoard l={l} />
            {!hnOnline && (
              <p className="cl-tip" role="alert">
                <ShieldCheck size={16} />
                {l(
                  "ระบบขอ HN ออนไลน์ปิดให้บริการชั่วคราว · กรุณาติดต่อจุดลงทะเบียน / เวชระเบียนที่โรงพยาบาล เพื่อขอ HN หรือตรวจสอบสถานะคำขอ",
                  "Online HN requests are temporarily closed. Please contact hospital registration / medical records to request an HN or check your request.",
                )}
              </p>
            )}
            <p className="cl-tip">
              <ScanLine />
              {l(
                "มีใบนำทางแล้ว? สแกน QR บนใบนำทางเพื่อติดตามคิว",
                "Already have a navigation sheet? Scan its QR to track your queue.",
              )}
            </p>
            <section className="cl-faq">
              <h2>
                <CircleHelp />
                {t("help")}
              </h2>
              {faq.map(([title, desc]) => (
                <details key={title}>
                  <summary>{title}</summary>
                  <p>{desc}</p>
                </details>
              ))}
            </section>
          </>
        ) : (
          <section className="cl-panel">
            <button
              type="button"
              className="cl-back"
              disabled={busy}
              onClick={() => {
                if (mock || otpSent) {
                  setMock("");
                  setOtpSent(false);
                  setValue("code", "");
                } else if (step === 1 || lookup || step === 4) {
                  home();
                } else if (step === 3) {
                  setStep(1);
                } else {
                  setStep(step - 1);
                }
              }}
            >
              <ArrowLeft size={17} />
              {t(step === 4 ? "home" : "back")}
            </button>
            <h1>{t(v.purpose)}</h1>
            {!lookup && step < 4 && (
              <ol>
                {["id", "verify", "review"].map((label, i) => (
                  <li
                    key={label}
                    aria-current={step === i + 1 ? "step" : undefined}
                    className={step > i ? "active" : ""}
                  >
                    <span>{step > i + 1 ? <Check size={15} /> : i + 1}</span>
                    {t(label)}
                  </li>
                ))}
              </ol>
            )}
            <form onSubmit={submit}>
              {step === 1 && (
                <>
                  <label>
                    {l("ประเภทเอกสาร", "Document type")}
                    <select
                      {...register("kind", {
                        onChange: () => {
                          setValue("document", "");
                          setValue("country", "");
                        },
                      })}
                    >
                      {kinds.map((k, i) => (
                        <option key={k} value={k}>
                          {names[i]}
                        </option>
                      ))}
                    </select>
                  </label>
                  {v.kind !== "none" && (
                    <label>
                      {id13
                        ? l("เลขประจำตัว 13 หลัก", "13-digit ID")
                        : l("เลขที่เอกสาร", "Document number")}
                      <input
                        {...register("document")}
                        required
                        maxLength={id13 ? 13 : 60}
                        minLength={2}
                        pattern={id13 ? "[0-9]{13}" : undefined}
                        inputMode={id13 ? "numeric" : "text"}
                      />
                    </label>
                  )}
                  {international && (
                    <label>
                      {l("ประเทศที่ออกเอกสาร", "Issuing country")}
                      <input
                        {...register("country")}
                        required
                        maxLength={70}
                        minLength={2}
                      />
                    </label>
                  )}
                  <label>
                    {l(
                      "ชื่อและนามสกุลตามเอกสาร",
                      "Full name as shown on document",
                    )}
                    <input
                      {...register("name")}
                      required
                      maxLength={150}
                      minLength={2}
                    />
                  </label>
                  <label>
                    {l("วันเกิด (พ.ศ.)", "Date of birth (B.E.)")}
                    <ThaiDobInput
                      value={v.dob}
                      onChange={(iso) => {
                        setValue("dob", iso, { shouldValidate: true });
                        setValue("guardian", "");
                      }}
                      l={l}
                    />
                  </label>
                  {guardian && (
                    <label>
                      {l("ชื่อและนามสกุลผู้ปกครอง", "Guardian’s full name")}
                      <input
                        required
                        {...register("guardian")}
                        minLength={2}
                        maxLength={150}
                      />
                    </label>
                  )}
                  <label className="cl-notice">
                    <input type="checkbox" required {...register("notice")} />
                    {l(
                      "รับทราบว่าใช้ข้อมูลเพื่อให้เวชระเบียนตรวจสอบตัวตนและแจ้งผลคำขอ HN เท่านั้น",
                      "I understand these details are used only for identity review and HN notification.",
                    )}
                  </label>
                </>
              )}
              {step === 2 && (
                <>
                  {!mock && !otpSent ? (
                    <>
                      {lookup && (
                        <label>
                          {l("รหัสอ้างอิงคำขอ", "Request reference")}
                          <input
                            required
                            {...register("reference")}
                            pattern="[a-fA-F0-9]{8}(-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}"
                            maxLength={36}
                          />
                        </label>
                      )}
                      <label>
                        {l("อีเมลสำหรับรับรหัสยืนยัน", "Email for verification")}
                        <input
                          type="email"
                          placeholder="name@example.com"
                          required
                          {...register("email")}
                        />
                      </label>
                      <label>
                        {l("ภาษาสำหรับแจ้งผล", "Notification language")}
                        <select {...register("locale")}>
                          {[
                            "ไทย",
                            "English",
                            "မြန်မာ",
                            "ខ្មែរ",
                            "ລາວ",
                            "中文",
                          ].map((label, i) => (
                            <option
                              key={label}
                              value={["th", "en", "my", "km", "lo", "zh"][i]}
                            >
                              {label}
                            </option>
                          ))}
                        </select>
                      </label>
                    </>
                  ) : (
                    <>
                      <div className="cl-tip">
                        {mock ? (
                          <>
                            {l(
                              "รหัสจำลอง • ไม่ส่งอีเมลจริง",
                              "Mock code • No email sent",
                            )}{" "}
                            <b>{mock}</b>
                          </>
                        ) : (
                          l(
                            "ส่งรหัส OTP ไปที่อีเมล " + (v.email || "") + " แล้ว",
                            "We sent a 6-digit code to " + (v.email || ""),
                          )
                        )}
                      </div>
                      <label>
                        {l(
                          "รหัส OTP 6 หลัก • ใช้ได้ 5 นาที",
                          "6-digit OTP • Valid for 5 minutes",
                        )}
                        <input
                          required
                          inputMode="numeric"
                          pattern="[0-9]{6}"
                          maxLength={6}
                          autoComplete="one-time-code"
                          {...register("code")}
                        />
                      </label>
                    </>
                  )}
                  <p>
                    {l(
                      "OTP ใช้ยืนยันอีเมลเท่านั้น เจ้าหน้าที่จะตรวจสอบตัวตนแยกต่างหาก",
                      "OTP only verifies email. Staff will check your identity separately.",
                    )}
                  </p>
                </>
              )}
              {step === 3 && (
                <dl>
                  {[
                    v.name,
                    v.dob ? thaiDate(v.dob) : "",
                    names[kinds.indexOf(v.kind)],
                    v.document,
                    v.country,
                    v.guardian,
                    v.email,
                  ].map(
                    (value, i) =>
                      value && (
                        <div key={i}>
                          <dt>
                            {
                              [
                                l("ชื่อ", "Name"),
                                l("วันเกิด", "Birth date"),
                                l("เอกสาร", "Document"),
                                l("เลขที่", "Number"),
                                l("ประเทศ", "Country"),
                                l("ผู้ปกครอง", "Guardian"),
                                l("อีเมล", "Email"),
                              ][i]
                            }
                          </dt>
                          <dd>{value}</dd>
                        </div>
                      ),
                  )}
                </dl>
              )}
              {step === 4 && (
                <>
                  <h2 role="status">
                    {status.isError
                      ? l("กรุณายืนยันอีเมลอีกครั้ง", "Please verify your email again")
                      : states[progress] || "…"}
                  </h2>
                  <p>
                    {l(
                      "เก็บรหัสอ้างอิงนี้ไว้เป็นความลับเพื่อใช้ติดตามคำขอ",
                      "Save this reference privately to track your request.",
                    )}
                  </p>
                  <button
                    type="button"
                    className="cl-ref"
                    onClick={() =>
                      run(async () => {
                        await navigator.clipboard.writeText(v.reference);
                        toast.success(l("คัดลอกแล้ว", "Copied"));
                      })
                    }
                  >
                    {v.reference}
                    <Copy size={17} />
                  </button>
                  {progress === "more" && (
                    <label>
                      {l(
                        "ข้อมูลเพิ่มเติมตามที่เจ้าหน้าที่ขอ",
                        "Additional information requested by staff",
                      )}
                      <textarea
                        required
                        {...register("additional")}
                        maxLength={500}
                      />
                    </label>
                  )}
                  {progress === "approved" &&
                    (hn ? (
                      <div className="cl-hn">
                        {t("card")}
                        <b>HN {hn}</b>
                        {t("hospital")}
                      </div>
                    ) : (
                      <button
                        type="button"
                        className="cl-cta"
                        onClick={() =>
                          run(async () => setHn((await api("patient/card")).hn))
                        }
                      >
                        <IdCard />
                        {t("card")}
                      </button>
                    ))}
                  <button
                    type="button"
                    className="cl-lang"
                    onClick={() => status.refetch()}
                  >
                    <RefreshCw size={16} />
                    {l("ตรวจสอบอีกครั้ง", "Refresh")}
                  </button>
                </>
              )}
              {msg && <div role="alert">{msg}</div>}
              {(step < 4 || progress === "more") && (
                <button className="cl-cta" disabled={busy}>
                  {busy
                    ? "…"
                    : step === 2 && !mock
                      ? l("ขอรหัส OTP", "Get OTP")
                      : step >= 3
                        ? t("request")
                        : t("next")}
                  <ArrowRight size={18} />
                </button>
              )}
            </form>
          </section>
        )}
      </main>
    </div>
  );
}
