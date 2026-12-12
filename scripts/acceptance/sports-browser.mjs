// Playwright acceptance for the real Sports React page using isolated synthetic API responses.
import assert from "node:assert/strict";
import { mkdir, mkdtemp, rm, writeFile } from "node:fs/promises";
import { createRequire } from "node:module";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { pathToFileURL } from "node:url";

const repoRoot = resolve(new URL("../..", import.meta.url).pathname);
const appRoot = join(repoRoot, "apps/platform");
const requireFromPlatform = createRequire(join(appRoot, "package.json"));
const vitePath = pathToFileURL(requireFromPlatform.resolve("vite")).href;
const reactPluginPath = pathToFileURL(requireFromPlatform.resolve("@vitejs/plugin-react")).href;
const tailwindPluginPath = pathToFileURL(requireFromPlatform.resolve("@tailwindcss/vite")).href;
const playwrightPath = pathToFileURL(requireFromPlatform.resolve("playwright")).href;
const [{ createServer }, reactModule, tailwindModule, { chromium }] = await Promise.all([
  import(vitePath), import(reactPluginPath), import(tailwindPluginPath), import(playwrightPath),
]);
const react = reactModule.default;
const tailwind = tailwindModule.default;
const harness = await mkdtemp(join(appRoot, "tests/.sports-browser-"));
const output = resolve(process.env.SPORTS_BROWSER_OUTPUT_DIR ?? "artifacts/sports-browser");
const tenantId = "00000000-0000-7000-8000-000000000101";
const institutionId = "00000000-0000-7000-8000-000000000102";
const campusId = "00000000-0000-7000-8000-000000000103";
const sessionId = "00000000-0000-7000-8000-000000000104";
await mkdir(output, { recursive: true });
const html = `<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sports acceptance</title></head><body><div id="app"></div><script type="module" src="/entry.tsx"></script></body></html>`;
const entry = `import "../../resources/css/app.css";
import React from "react";
import { createRoot } from "react-dom/client";
import Sports from "../../resources/js/pages/sports";
createRoot(document.getElementById("app")).render(<Sports />);
`;
const inertiaShim = `import type { AnchorHTMLAttributes, ReactNode } from "react";
export function Link({ href, children, ...props }: AnchorHTMLAttributes<HTMLAnchorElement> & { href: string; children: ReactNode }) {
  return <a href={href} {...props}>{children}</a>;
}
`;
await Promise.all([
  writeFile(join(harness, "index.html"), html),
  writeFile(join(harness, "entry.tsx"), entry),
  writeFile(join(harness, "inertia-shim.tsx"), inertiaShim),
]);

const server = await createServer({
  configFile: false,
  root: harness,
  plugins: [react(), tailwind()],
  resolve: { alias: { "@inertiajs/react": join(harness, "inertia-shim.tsx") } },
  server: { host: "127.0.0.1", port: 0, strictPort: false, fs: { allow: [repoRoot, appRoot, harness] } },
});
let browser;
const captures = [];
try {
  await server.listen();
  const address = server.httpServer.address();
  assert.ok(address && typeof address === "object");
  const base = "http://127.0.0.1:" + address.port;
  browser = await chromium.launch({ headless: true });

  for (const account of [
    { role: "ADMIN", email: "sports-admin@example.com" },
    { role: "MANAGER", email: "sports-manager@example.com" },
    { role: "COACH", email: "sports-coach@example.com" },
  ]) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const sports = [];
    let updateVersionSeen = false;
    let idempotencySeen = true;
    let deleteAttempts = 0;
    try {
      const page = await context.newPage();
      await page.route("**/api/v1/**", async route => {
        const request = route.request();
        const url = new URL(request.url());
        const method = request.method();
        const json = async (body, status = 200) => route.fulfill({ status, contentType: "application/json", body: JSON.stringify(body) });
        if (url.pathname === "/api/v1/auth/school-contexts") {
          return json({ data: { attributes: { contexts: [{
            tenant: { id: tenantId, name: "Synthetic Sports School" },
            membership: { access_state: "ready" },
            institutions: [{ id: institutionId, name: "Synthetic Institution", campuses: [{
              id: campusId, name: "Synthetic Campus", academic_sessions: [{ id: sessionId, is_current: true }],
            }] }],
          }] } } });
        }
        if (url.pathname === "/api/v1/auth/tokens") {
          const abilities = account.role === "COACH"
            ? ["tenant:access", "role:sports_coach", "permission:sports.registers.read"]
            : account.role === "MANAGER"
              ? ["tenant:access", "role:sports_register_manager", "permission:sports.registers.read", "permission:sports.registers.create", "permission:sports.registers.update", "permission:sports.registers.delete"]
              : ["tenant:access", "role:administrator", "permission:*"];
          return json({ data: { attributes: { token: "", tenant_id: tenantId, abilities } } });
        }
        if (url.pathname === "/api/v1/auth/token" && method === "DELETE") return json({ data: { revoked: true } });
        if (!url.pathname.startsWith("/api/v1/sports/")) return route.fulfill({ status: 404 });
        const parts = url.pathname.slice("/api/v1/sports/".length).split("/");
        const register = parts[0];
        const id = parts[1];
        if (method !== "GET") idempotencySeen = idempotencySeen && Boolean(request.headers()["idempotency-key"]);
        if (register === "sports" && method === "POST") {
          const payload = request.postDataJSON();
          sports.push({ id: "synthetic-sport-1", name: payload.name, version: 1 });
          return json({ data: sports[0] }, 201);
        }
        if (register === "sports" && method === "PATCH" && id) {
          const payload = request.postDataJSON();
          updateVersionSeen = payload.version === 1;
          sports[0] = { ...sports[0], name: payload.name, version: 2 };
          return json({ data: sports[0] });
        }
        if (register === "sports" && method === "DELETE" && id) {
          deleteAttempts += 1;
          if (deleteAttempts === 1) return json({ message: "Record has active dependencies." }, 409);
          sports.splice(0, sports.length);
          return json({ data: { deleted: true } });
        }
        if (method === "GET" && register === "sports" && id) return json({ data: sports.find(row => row.id === id) ?? null });
        if (method === "GET") {
          const rows = register === "sports" ? sports : [];
          const perPage = Number(url.searchParams.get("per_page") ?? 25);
          const pageNumber = Number(url.searchParams.get("page") ?? 1);
          const filter = url.searchParams.get("name");
          const filtered = filter ? rows.filter(row => row.name.toLowerCase().includes(filter.toLowerCase())) : rows;
          const data = filtered.slice((pageNumber - 1) * perPage, pageNumber * perPage);
          return json({ data, meta: { page: pageNumber, per_page: perPage, total: filtered.length } });
        }
        return json({ data: {} });
      });

      await page.goto(base);
      await page.getByLabel("Email", { exact: true }).fill(account.email);
      await page.getByLabel("Password", { exact: true }).fill("synthetic-placeholder");
      await page.getByRole("button", { name: "Find school", exact: true }).click();
      await page.getByRole("button", { name: "Sign in", exact: true }).click();
      await page.getByRole("heading", { name: "Sports Management", exact: true }).waitFor();

      const navigation = page.getByRole("navigation", { name: "Sports registers", exact: true });
      for (const label of ["Sports", "Teams", "Assign students", "Assign coaches", "Sporting events", "Competitions", "Practice schedule", "Achievements", "Venues"]) {
        await navigation.getByRole("button", { name: label }).click();
      }
      await navigation.getByRole("button", { name: "Sports" }).click();

      const canWrite = account.role !== "COACH";
      assert.equal(await page.getByRole("button", { name: "Add record", exact: true }).count(), canWrite ? 1 : 0);
      if (account.role === "COACH") {
        assert.equal(await page.getByRole("button", { name: "Edit", exact: true }).count(), 0);
        assert.equal(await page.getByRole("button", { name: "Delete", exact: true }).count(), 0);
      }
      if (account.role === "MANAGER") {
        assert.match(await page.locator("body").innerText(), /No records match your filters/);
        await page.getByRole("button", { name: "Add record", exact: true }).click();
        const createDialog = page.getByRole("dialog");
        await createDialog.getByLabel("Name", { exact: true }).fill("M2 Synthetic Sport");
        await createDialog.getByRole("button", { name: "Save", exact: true }).click();
        await page.getByText("M2 Synthetic Sport", { exact: true }).waitFor();

        await page.getByLabel("Name", { exact: true }).fill("M2 Synthetic Sport");
        await page.getByRole("button", { name: "Apply filters", exact: true }).click();
        await page.getByText("M2 Synthetic Sport", { exact: true }).waitFor();

        let row = page.getByRole("row").filter({ hasText: "M2 Synthetic Sport" });
        await row.getByRole("button", { name: "Edit", exact: true }).click();
        const editDialog = page.getByRole("dialog");
        await editDialog.getByLabel("Name", { exact: true }).fill("M2 Synthetic Sport Updated");
        await editDialog.getByRole("button", { name: "Save", exact: true }).click();
        await page.getByText("M2 Synthetic Sport Updated", { exact: true }).waitFor();
        assert.equal(updateVersionSeen, true, "Optimistic version must be submitted on edit.");

        row = page.getByRole("row").filter({ hasText: "M2 Synthetic Sport Updated" });
        await row.getByRole("button", { name: "Delete", exact: true }).click();
        await page.getByRole("dialog").getByRole("button", { name: "Yes, delete", exact: true }).click();
        await page.getByText("Record has active dependencies.", { exact: true }).waitFor();
        await page.getByRole("dialog").getByRole("button", { name: "Yes, delete", exact: true }).click();
        await page.getByText("M2 Synthetic Sport Updated", { exact: true }).waitFor({ state: "detached" });
        assert.equal(idempotencySeen, true, "Mutations must carry idempotency keys.");
      }

      await page.screenshot({ path: join(output, account.role.toLowerCase() + "-desktop.png"), fullPage: true });
      captures.push(account.role.toLowerCase() + "-desktop.png");
      await page.setViewportSize({ width: 390, height: 844 });
      await page.screenshot({ path: join(output, account.role.toLowerCase() + "-mobile.png"), fullPage: true });
      captures.push(account.role.toLowerCase() + "-mobile.png");
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth) <= 390, "Mobile Sports layout must not overflow.");
    } finally {
      await context.close();
    }
  }

  let referenceCapture = "unavailable";
  try {
    const referencePage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const response = await referencePage.goto("https://staging.iqrs.edu.pk/preskool-preview/sports.html", { timeout: 20000, waitUntil: "domcontentloaded" });
    if (response?.ok()) {
      await referencePage.screenshot({ path: join(output, "preskool-sports-reference.png"), fullPage: true });
      captures.push("preskool-sports-reference.png");
      referenceCapture = "captured";
    }
    await referencePage.close();
  } catch {
    referenceCapture = "unavailable";
  }

  await writeFile(join(output, "sports-browser-evidence.json"), JSON.stringify({
    roles: ["ADMIN", "MANAGER", "COACH"],
    rolePermissionAssertions: "PASS",
    nineRegisterNavigation: "PASS",
    managerCreateSearchEditOptimisticLockDeleteConflict: "PASS",
    idempotencyHeaderAssertions: "PASS",
    mobile390Viewport: "PASS",
    preskoolReferenceCapture: referenceCapture,
    visualParity: "CAPTURED_FOR_REVIEW",
    captures,
  }, null, 2));
  console.log("Sports browser acceptance PASS: 3 roles, 9 registers, manager CRUD/conflict, idempotency and 390px viewport.");
} finally {
  if (browser) await browser.close();
  await server.close();
  await rm(harness, { recursive: true, force: true });
}
