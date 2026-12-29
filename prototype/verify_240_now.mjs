import { chromium } from "playwright";
import path from "node:path";
const URL = process.env.URL_240 || "http://192.168.111.240/pdhqflow/intranet/public/";
const browser = await chromium.launch({ channel: "chrome", headless: true });
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
page.setDefaultTimeout(20000);
const errors = [], api = [];
page.on("pageerror", e => errors.push(e.message));
page.on("console", m => { if (m.type() === "error") errors.push(m.text()); });
page.on("response", r => { if (r.url().includes("api/") || r.url().includes("__qflow_route")) api.push([r.status(), r.url(), (r.headers()["content-type"] || "").split(";")[0]]); });
try {
  await page.goto(URL, { waitUntil: "domcontentloaded" });
  await page.waitForTimeout(4000);
  console.log("title=" + (await page.title()));
  console.log("text=" + (await page.locator("body").innerText()).replace(/\n/g, " | ").slice(0, 900));
  console.log("api=" + JSON.stringify(api));
  console.log("errors=" + JSON.stringify(errors));
  await page.screenshot({ path: path.resolve("..", "evidence-v5", "46-240-current.png"), fullPage: true });
} catch (e) {
  console.log("FAILED", e);
  console.log("api=" + JSON.stringify(api));
  console.log("errors=" + JSON.stringify(errors));
  await page.screenshot({ path: path.resolve("..", "evidence-v5", "46-240-current-failure.png"), fullPage: true }).catch(() => {});
  process.exitCode = 1;
} finally { await browser.close(); }
