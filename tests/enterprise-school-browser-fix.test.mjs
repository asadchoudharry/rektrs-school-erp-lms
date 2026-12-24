import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { spawnSync } from "node:child_process";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");
const connectedClients = [
  "sis-client.ts",
  "academic-operations-client.ts",
  "admissions-finance-client.ts",
  "lms-communications-client.ts",
  "operations-client.ts",
  "student-care-client.ts",
  "analytics-ai-client.ts",
  "mobile-foundation-client.ts",
];

test("all connected API clients bind browser fetch to globalThis and preserve injectable transports", async () => {
  for (const name of connectedClients) {
    const file = await read("packages/api-contracts/generated/typescript/" + name);
    assert.match(file, /private readonly transport:/, name);
    assert.match(file, /= \(input, init\) => globalThis\.fetch\(input, init\)/, name);
    assert.doesNotMatch(file, /= fetch\b/, name);
    assert.match(file, /this\.transport\(/, name);
  }
});

test("browser-style unbound fetch rejection no longer breaks connected school reads", () => {
  const script = String.raw`
    import assert from 'node:assert/strict';
    import { SisApiClient } from './packages/api-contracts/generated/typescript/sis-client.ts';
    import { AcademicOperationsApiClient } from './packages/api-contracts/generated/typescript/academic-operations-client.ts';
    import { AdmissionsFinanceApiClient } from './packages/api-contracts/generated/typescript/admissions-finance-client.ts';
    import { LmsCommunicationsApiClient } from './packages/api-contracts/generated/typescript/lms-communications-client.ts';
    import { OperationsApiClient } from './packages/api-contracts/generated/typescript/operations-client.ts';
    import { StudentCareApiClient } from './packages/api-contracts/generated/typescript/student-care-client.ts';
    import { AnalyticsAiApiClient } from './packages/api-contracts/generated/typescript/analytics-ai-client.ts';
    import { MobileFoundationClient } from './packages/api-contracts/generated/typescript/mobile-foundation-client.ts';
    const ctx = {accessToken: 'synthetic-token', tenantId:'t', institutionId:'i', campusId:'c', academicSessionId:'s'};
    const records = [];
    globalThis.fetch = function(input, init) {
      if (this !== globalThis) throw new TypeError('Illegal invocation');
      assert.equal(init.headers.Authorization, 'Bearer synthetic-token');
      assert.equal(init.headers['X-Tenant-ID'], 't');
      records.push({input,init});
      return Promise.resolve(new Response(JSON.stringify({data:{attributes:{}},meta:{total:0}}), {status:200,headers:{'Content-Type':'application/json'}}));
    };
    await Promise.all([
      new SisApiClient('https://school.test',ctx).listStudents({perPage:1}),
      new AcademicOperationsApiClient('https://school.test',ctx).getOverview(),
      new AdmissionsFinanceApiClient('https://school.test',ctx).getAdmissionsOverview(),
      new LmsCommunicationsApiClient('https://school.test',ctx).getLearningOverview(),
      new OperationsApiClient('https://school.test',ctx).getOverview(),
      new StudentCareApiClient('https://school.test',ctx).getOverview(),
      new AnalyticsAiApiClient('https://school.test',ctx).getOverview(),
      new MobileFoundationClient('https://school.test',ctx).getOverview(),
    ]);
    assert.equal(records.length,8);
    console.log('All eight school clients executed a browser-safe request');
  `;
  const result = spawnSync(process.execPath, ["--experimental-transform-types", "--input-type=module", "-e", script], {
    cwd: root,
    encoding: "utf8",
  });
  assert.equal(result.status, 0, result.stdout + "\n" + result.stderr);
});

test("premium school shell keeps role filtering, one authenticated session and genuine data", async () => {
  const [shell, dashboard, styles, layout, routeAccess, loader] = await Promise.all([
    read("app/school-app-shell.tsx"),
    read("app/school-module-dashboard.tsx"),
    read("app/school-enterprise.css"),
    read("app/layout.tsx"),
    read("app/school-route-access.ts"),
    read("app/school-route-loader.ts"),
  ]);
  assert.match(layout, /school-enterprise\.css/);
  assert.match(shell, /school-route-sidebar/);
  assert.match(shell, /school-sidebar-nav/);
  assert.match(shell, /aria-current=/);
  assert.match(shell, /aria-expanded=/);
  assert.match(shell, /school-sidebar-backdrop/);
  assert.match(shell, /visibleSchoolRoutes\(session\.abilities\)/);
  assert.match(shell, /canAccessSchoolRoute\(route\.id, session\.abilities\)/);
  assert.match(shell, /<ConnectedSchoolRoute route=\{route\} session=\{session\} \/>/);
  assert.match(styles, /school-dashboard-hero/);
  assert.match(styles, /@media\(max-width:990px\)/);
  assert.match(styles, /prefers-reduced-motion/);
  assert.match(dashboard, /verified = \(index: number, value: ReactNode\)/);
  assert.match(dashboard, /QuickLinks abilities=\{session\.abilities\}/);
  assert.match(dashboard, /canAccessSchoolRoute\(id, abilities\)/);
  assert.match(routeAccess, /schoolRouteAccess/);
  assert.match(loader, /whenAllowed\(allowed\("sis\.students\.read"\)/);
  assert.doesNotMatch(shell + dashboard, /mockStudent|demoStudent|seedStudents|localStorage|sessionStorage/);
});
