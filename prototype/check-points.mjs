import { chromium } from "playwright";
import assert from "node:assert/strict";
const browser = await chromium.launch({ channel: "chrome", headless: true });
try {
  const page = await browser.newPage({
    viewport: { width: 1280, height: 900 },
  });
  await page.route("**/api/v1/**", async (route) => {
    const path = new URL(route.request().url()).pathname.split("/api/v1/")[1];
    const data =
      path === "session"
        ? { actor: "ui-test", role: "admin", live: true }
        : path === "board"
          ? {
              points: [
                {
                  code: "REG",
                  name: "ลงทะเบียน",
                  room: "ห้อง 1",
                  open: true,
                  roomcode: "R01",
                },
              ],
              slots: [],
              tickets: [],
            }
          : path === "himpro/references"
            ? {
                rooms: [
                  { roomcode: "R01", roomname: "ห้องลงทะเบียน" },
                  { roomcode: "S01", roomname: "ห้องคัดกรอง" },
                ],
                clinics: [{ code: "OPD", name: "ตรวจทั่วไป" }],
              }
            : {};
    await route.fulfill({ json: data });
  });
  await page.goto("http://localhost/pdhqflow/intranet/public/#/points");
  await page.getByRole("button", { name: "แก้ไข" }).first().click();
  await page.locator("select[name=roomcode]").waitFor();
  await page.getByPlaceholder("ค้นหาชื่อหรือรหัส").nth(2).fill("คัดกรอง");
  await page.locator("select[name=send_scr_room]").selectOption("S01");
  await page.locator("select[name=clinic]").selectOption("OPD");
  assert.equal(
    await page.locator('select[name="roomcode"]').inputValue(),
    "R01",
  );
  assert.equal(
    await page.locator('select[name="send_scr_room"]').inputValue(),
    "S01",
  );
  assert.equal(await page.locator('select[name="clinic"]').inputValue(), "OPD");
  console.log("Point selection, search and mapping passed");
} finally {
  await browser.close();
}
