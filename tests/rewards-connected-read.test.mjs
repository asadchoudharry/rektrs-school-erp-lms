import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";
import ts from "typescript";

const read = path => readFile(new URL("../" + path, import.meta.url), "utf8");
const source = await read("packages/api-contracts/generated/typescript/rewards-client.ts");
const js = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext } }).outputText;
const { RewardsApiClient, RewardsApiError } = await import("data:text/javascript;base64," + Buffer.from(js).toString("base64"));
const context = { accessToken: "synthetic", tenantId: "tenant", institutionId: "school", campusId: "campus", academicSessionId: "session" };
test("all four read operations carry shared authorization and context", async () => {
  const calls = [];
  const client = new RewardsApiClient("https://example.test/", context, async (url, init) => {
    calls.push({ url, init }); return Response.json({ data: [] });
  });
  const controller = new AbortController();
  await client.listPoints({ page: 2, per_page: 25, student_id: "selected" }, controller.signal);
  await client.getPoint("a/b");
  await client.listBadges({ page: 1, per_page: 24, icon: "star", q: "a & b" });
  await client.getBadge("badge");
  assert.deepEqual(calls.map(c => new URL(c.url).pathname), ["/api/v1/rewards/point-entries", "/api/v1/rewards/point-entries/a%2Fb", "/api/v1/rewards/badge-definitions", "/api/v1/rewards/badge-definitions/badge"]);
  assert.equal(new URL(calls[0].url).searchParams.get("student_id"), "selected");
  assert.equal(new URL(calls[2].url).searchParams.get("q"), "a & b");
  assert.equal(calls[0].init.signal, controller.signal);
  for (const { init } of calls) {
    assert.equal(init.method, "GET"); assert.equal(init.cache, "no-store");
    assert.equal(init.headers.Authorization, "Bearer synthetic");
    assert.equal(init.headers["X-Tenant-ID"], "tenant");
    assert.equal(init.headers["X-Institution-ID"], "school");
    assert.equal(init.headers["X-Campus-ID"], "campus");
    assert.equal(init.headers["X-Academic-Session-ID"], "session");
  }
});
test("read failures never become empty success or expose raw server errors", async () => {
  for (const status of [401, 403, 404, 422, 500]) {
    const client = new RewardsApiClient("https://example.test", context, async () => Response.json({ message: "private diagnostic" }, { status }));
    await assert.rejects(client.listPoints({ page: 1, per_page: 25 }), error => error instanceof RewardsApiError && error.status === status && !error.message.includes("private diagnostic"));
  }
});
test("connected route gates and workspace state ownership", async () => {
  const [routes, access, shell, session, ui] = await Promise.all(["app/school-routes.ts","app/school-route-access.ts","app/school-app-shell.tsx","app/school-session.tsx","app/school-rewards-workspace.tsx"].map(read));
  assert.match(routes, /href: "\/rewards"/);
  assert.match(access, /rewards: \{ allOf: \["tenant:access"\]/);
  assert.match(access, /routeId === "rewards".*\["role:institution_admin", "role:teacher"\]/);
  assert.match(shell, /if \(dedicatedRewards\) return <SchoolRewardsWorkspace/);
  assert.match(session, /new RewardsApiClient\(baseUrl, academicContext\)/);
  assert.match(ui, /controller\.abort\(\)/);
  assert.match(ui, /result\?\.key === key/);
  assert.match(ui, /allowed\("rewards.points.read"\)/);
  assert.match(ui, /allowed\("rewards.badges.read"\)/);
  assert.match(ui, /getPoint\(id, signal\)/);
  assert.match(ui, /getBadge\(id, signal\)/);
  assert.match(ui, /No point entries found/);
  assert.match(ui, /No badges found/);
  assert.doesNotMatch(ui, /Janet Daniel|48\.2K|localStorage|Math\.random/);
});

test("reward student selector preserves scoped transport and contract parity", async () => {
  const calls = [];
  const client = new RewardsApiClient("https://example.test", context, async (url, init) => {
    calls.push({ url, init }); return Response.json({ data: [], links: [], meta: { current_page: 2, last_page: 2, total: 100, per_page: 100 } });
  });
  const controller = new AbortController();
  await client.listStudents(2, controller.signal);
  const { url, init } = calls[0];
  assert.equal(new URL(url).pathname, "/api/v1/rewards/students");
  assert.equal(new URL(url).searchParams.get("page"), "2");
  assert.equal(new URL(url).searchParams.get("per_page"), "100");
  assert.equal(init.signal, controller.signal);
  assert.equal(init.headers["X-Tenant-ID"], "tenant");
  assert.equal(init.headers["X-Institution-ID"], "school");
  assert.equal(init.headers["X-Campus-ID"], "campus");
  assert.equal(init.headers["X-Academic-Session-ID"], "session");
  const [contract, dart, ui] = await Promise.all(["packages/api-contracts/openapi.yaml", "apps/mobile/lib/api/generated/rewards_api.dart", "app/school-rewards-workspace.tsx"].map(read));
  assert.match(contract, /\/api\/v1\/rewards\/students:\s+get:\s+operationId: listRewardStudents/);
  assert.match(dart, /\/api\/v1\/rewards\/students/);
  assert.match(ui, /clients\.rewards\.listStudents\(studentPage, signal\)/);
  assert.match(ui, /row\.attributes\.display_name/);
  assert.doesNotMatch(ui, /student_number|given_name|family_name/);
  assert.doesNotMatch(ui, /clients\.sis\.listStudents/);
  assert.match(source, /attributes: \{ display_name: string \}/);
  assert.match(contract, /display_name: \{ type: string, minLength: 1, maxLength: 260 \}/);
  assert.match(dart, /class RewardStudent/);
  assert.match(dart, /eligibleStudents\(/);
  assert.match(dart, /displayName/);
  const controllerSource = await read("apps/platform/app/Http/Controllers/Api/V1/Rewards/RewardsQueryController.php");
  assert.match(controllerSource, /'display_name' => trim\(\$row->given_name\.\s*' '\.\$row->family_name\)/);
  const studentPickerMethod = controllerSource.slice(controllerSource.indexOf("public function students"), controllerSource.indexOf("public function leaderboard"));
  assert.doesNotMatch(studentPickerMethod, /'student_number' =>| 'given_name' =>| 'family_name' =>/);
});
