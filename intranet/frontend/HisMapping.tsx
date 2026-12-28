import "./his-mapping.css";
import { useState } from "react";
import { useQuery } from "@tanstack/react-query";
import { Search, RefreshCw } from "lucide-react";
import { api } from "./api";

type Entry = {
  code?: string | null;
  name?: string | null;
  roomcode?: string | null;
  roomname?: string | null;
};
type Choice = { code: string; label: string };

function options(rows: Entry[], room: boolean): Choice[] {
  const seen = new Set<string>();
  return rows.flatMap((row) => {
    const code = String((room ? row.roomcode : row.code) ?? "").trim();
    const name = String((room ? row.roomname : row.name) ?? "").trim();
    if (!code || seen.has(code)) return [];
    seen.add(code);
    return [{ code, label: name ? name + " · " + code : code }];
  });
}

function MappingSelect({
  label,
  name,
  choices,
  initial,
  loading,
  failed,
}: {
  label: string;
  name: string;
  choices: Choice[];
  initial?: string | null;
  loading: boolean;
  failed: boolean;
}) {
  const [value, setValue] = useState(initial || "");
  const [search, setSearch] = useState("");
  const selected = choices.find((c) => c.code === value);
  const query = search.trim().toLocaleLowerCase();
  const filtered = choices.filter(
    (c) =>
      !query ||
      c.label.toLocaleLowerCase().includes(query) ||
      c.code.toLocaleLowerCase().includes(query),
  );
  const visible =
    selected && !filtered.some((c) => c.code === value)
      ? [selected, ...filtered]
      : filtered;
  return (
    <div className="sf-map-select">
      <label htmlFor={name + "-search"}>{label}</label>
      <div className="sf-map-search">
        <Search size={16} />
        <input
          id={name + "-search"}
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="ค้นหาชื่อหรือรหัส"
          autoComplete="off"
        />
      </div>
      <select
        name={name}
        aria-label={label}
        value={value}
        onChange={(e) => {
          setValue(e.target.value);
          setSearch("");
        }}
        disabled={loading || failed}
      >
        <option value="">ไม่ระบุ</option>
        {value && !selected && <option value={value}>{value} · ค่าเดิม</option>}
        {visible.map((c) => (
          <option key={c.code} value={c.code}>
            {c.label}
          </option>
        ))}
      </select>
      {loading ? (
        <small>กำลังโหลดรายการ…</small>
      ) : (
        !failed && (
          <small>
            {query
              ? "พบ " + filtered.length + " รายการ"
              : choices.length + " รายการให้เลือก"}
          </small>
        )
      )}
    </div>
  );
}

export default function HisMapping({
  point,
}: {
  point?: {
    roomcode?: string | null;
    clinic?: string | null;
    send_scr_room?: string | null;
  };
}) {
  const refs = useQuery({
    queryKey: ["his-reference-choices"],
    queryFn: () => api("himpro/references"),
    staleTime: 5 * 60 * 1000,
    retry: false,
  });
  const rooms = options(refs.data?.rooms || [], true);
  const clinics = options(refs.data?.clinics || [], false);
  return (
    <fieldset className="sf-map">
      <legend>เชื่อมจุดบริการกับ HIMPRO</legend>
      <p>ค้นหาจากชื่อหรือรหัส แล้วเลือกจากรายการของโรงพยาบาล</p>
      {refs.isError && (
        <div className="sf-alert sf-warn" role="alert">
          โหลดรายการ HIMPRO ไม่สำเร็จ ค่าเดิมจะคงอยู่
          <button type="button" onClick={() => refs.refetch()}>
            <RefreshCw size={15} /> ลองใหม่
          </button>
        </div>
      )}
      <MappingSelect
        label="ห้องลงทะเบียน"
        name="roomcode"
        choices={rooms}
        initial={point?.roomcode}
        loading={refs.isLoading}
        failed={refs.isError}
      />
      <MappingSelect
        label="คลินิกปลายทาง"
        name="clinic"
        choices={clinics}
        initial={point?.clinic}
        loading={refs.isLoading}
        failed={refs.isError}
      />
      <MappingSelect
        label="ห้องคัดกรองปลายทาง"
        name="send_scr_room"
        choices={rooms}
        initial={point?.send_scr_room}
        loading={refs.isLoading}
        failed={refs.isError}
      />
      <p className="sf-map-note">
        โปรดตรวจสอบห้องและคลินิกให้ตรงกับจุดบริการก่อนบันทึก
        การเลือกนี้มีผลต่อการส่งข้อมูลรับบริการไป HIMPRO
      </p>
    </fieldset>
  );
}
