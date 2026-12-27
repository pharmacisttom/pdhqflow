import { useState, useEffect } from "react";
import { useQuery } from "@tanstack/react-query";
import { ShieldCheck, Users } from "lucide-react";
import Swal from "sweetalert2";
import { api } from "./api";
type Run = (task: () => Promise<unknown>, success?: string) => Promise<void>;
export function useStaffSession(actor?: string) {
  useEffect(() => {
    if (!actor) return;
    let last = Date.now();
    function reset() {
      location.replace(location.pathname);
      location.reload();
    }
    function refresh() {
      if (Date.now() - last > 60000) {
        last = Date.now();
        api("activity", {}).catch(() => {});
      }
    }
    function changed(e: StorageEvent) {
      if (e.key === "staff-lock") reset();
    }
    function restore(e: PageTransitionEvent) {
      if (e.persisted) reset();
    }
    window.addEventListener("storage", changed);
    window.addEventListener("pageshow", restore);
    window.addEventListener("pointerdown", refresh);
    window.addEventListener("keydown", refresh);
    return () => {
      window.removeEventListener("storage", changed);
      window.removeEventListener("pageshow", restore);
      window.removeEventListener("pointerdown", refresh);
      window.removeEventListener("keydown", refresh);
    };
  }, [actor]);
}
export function Account({
  admin,
  actor,
  points,
  run,
}: {
  admin: boolean;
  actor: string;
  points: { code: string; name: string }[];
  run: Run;
}) {
  const [role, setRole] = useState("operator");
  const list = useQuery({
    queryKey: ["accounts", actor],
    queryFn: () => api("accounts"),
    enabled: admin,
    retry: false,
  });
  return (
    <div className="sf-grid">
      <section className="sf-pad">
        <h2>
          <ShieldCheck />
          บัญชีของฉัน · {actor}
        </h2>
        <p>เมื่อเปลี่ยนรหัสผ่าน ต้องเข้าสู่ระบบใหม่ทุกอุปกรณ์</p>
        <form
          className="sf-form"
          onSubmit={(e) => {
            e.preventDefault();
            const values = Object.fromEntries(new FormData(e.currentTarget));
            run(async () => {
              await api("password", values);
              localStorage.setItem("staff-lock", String(Date.now()));
              location.replace(location.pathname);
              location.reload();
            });
          }}
        >
          <label>
            รหัสผ่านเดิม
            <input
              required
              type="password"
              name="current_password"
              autoComplete="current-password"
            />
          </label>
          <label>
            รหัสผ่านใหม่ อย่างน้อย 12 ตัวอักษร
            <input
              required
              type="password"
              minLength={12}
              name="password"
              autoComplete="new-password"
            />
          </label>
          <label>
            ยืนยันรหัสผ่านใหม่
            <input
              required
              type="password"
              name="password_confirmation"
              autoComplete="new-password"
            />
          </label>
          <button className="sf-main">เปลี่ยนรหัสผ่าน</button>
        </form>
        {admin && (
          <>
            <h2 style={{ marginTop: 30 }}>
              <Users />
              เจ้าหน้าที่
            </h2>
            {list.isError && <p>โหลดรายชื่อไม่ได้</p>}
            {list.data?.map((a: any) => (
              <div key={a.id} className="sf-row">
                <div>
                  <b>{a.username}</b>
                  <small>
                    {a.role === "admin"
                      ? "ผู้ดูแลระบบ"
                      : a.role === "tv"
                        ? "อุปกรณ์ทีวี" + (a.point ? " · " + a.point : " · ทุกจุด")
                        : a.point}{" "}
                    ·{" "}
                    {a.active ? "ใช้งาน" : "ระงับ"}
                  </small>
                </div>
                {actor !== a.username && (
                  <button
                    onClick={() =>
                      run(async () => {
                        if (
                          (
                            await Swal.fire({
                              titleText:
                                (a.active ? "ระงับบัญชี " : "เปิดบัญชี ") +
                                a.username +
                                "?",
                              showCancelButton: true,
                              confirmButtonText: "ยืนยัน",
                              cancelButtonText: "กลับ",
                            })
                          ).isConfirmed
                        )
                          await api("accounts/" + a.id + "/access", {
                            active: !a.active,
                          });
                      })
                    }
                  >
                    {a.active ? "ระงับ" : "เปิดใช้"}
                  </button>
                )}
              </div>
            ))}
          </>
        )}
      </section>
      {admin && (
        <section className="sf-pad">
          <h2>
            <Users />
            เพิ่มบัญชีเจ้าหน้าที่
          </h2>
          <form
            className="sf-form"
            onSubmit={(e) => {
              e.preventDefault();
              const form = e.currentTarget;
              const values = Object.fromEntries(new FormData(form));
              run(async () => {
                await api("accounts", values);
                form.reset();
                setRole("operator");
              }, "เพิ่มบัญชีแล้ว");
            }}
          >
            <label>
              ชื่อผู้ใช้
              <input
                required
                name="username"
                pattern="[a-zA-Z0-9._\-]{3,50}"
                autoComplete="off"
              />
            </label>
            <label>
              รหัสผ่าน อย่างน้อย 12 ตัวอักษร
              <input
                type="password"
                required
                name="password"
                minLength={12}
                autoComplete="new-password"
              />
            </label>
            <label>
              สิทธิ์
              <select
                name="role"
                value={role}
                onChange={(e) => setRole(e.target.value)}
              >
                <option value="operator">เจ้าหน้าที่ประจำจุด</option>
                <option value="tv">อุปกรณ์ทีวีแสดงคิว</option>
                <option value="admin">ผู้ดูแลระบบ</option>
              </select>
            </label>
            {(role === "operator" || role === "tv") && (
              <label>
                {role === "tv" ? "จุดบริการ (เว้นว่างเพื่อแสดงทุกจุด)" : "จุดบริการ"}
                <select required={role === "operator"} name="point">
                  <option value="">
                    {role === "tv" ? "ทุกจุดบริการ" : "เลือกจุดบริการ"}
                  </option>
                  {points.map((p) => (
                    <option key={p.code} value={p.code}>
                      {p.name}
                    </option>
                  ))}
                </select>
              </label>
            )}
            <button className="sf-main">สร้างบัญชี</button>
          </form>
        </section>
      )}
    </div>
  );
}
