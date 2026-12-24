import { test } from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { stripTypeScriptTypes } from "node:module";

const source = await readFile(new URL("../app/school-digital-id-runtime.ts", import.meta.url), "utf8");
const { createDigitalIdApi, digitalIdAllowed, digitalIdPrintable, digitalIdRequestKey, digitalIdForgetKey, digitalIdPdfFromPrintView } =
  await import("data:text/javascript;base64," + Buffer.from(stripTypeScriptTypes(source)).toString("base64"));
const ids = Array.from({ length: 3 }, (_, n) => "00000000-0000-4000-8000-00000000000" + (n + 1));
const base = { baseUrl: "https://example.invalid", accessToken: "synthetic-test-token", tenantId: "tenant", institutionId: "institution", campusId: "campus", academicSessionId: "session", abilities: ["tenant:access", "permission:*"] };
const pdf = "%PDF-1.4\nsynthetic";
const html = '<iframe id="digital-id-pdf" src="data:application/pdf;base64,' + btoa(pdf) + '#toolbar=0&amp;navpanes=0&amp;scrollbar=0"></iframe>';

test("M4 independently gates student/staff reads, writes and tenant context", async () => {
  const context = { ...base, abilities: ["tenant:access", "permission:sis.students.read", "permission:sis.student_id.qr.verify"] };
  assert.equal(digitalIdAllowed(context, "student"), true);
  assert.equal(digitalIdAllowed(context, "staff"), false);
  assert.equal(digitalIdAllowed(context, "student", "issue"), false);
  assert.equal(digitalIdAllowed(context, "student", "print"), false);
  assert.equal(digitalIdAllowed(context, "student", "qr.release"), false);
  assert.equal(digitalIdAllowed(context, "student", "qr.verify"), true);
  assert.equal(digitalIdAllowed({ ...base, abilities: ["permission:*"] }, "staff"), false);
  const denied = createDigitalIdApi(context, "staff", new AbortController().signal, () => { throw new Error("Request must not be sent"); });
  await assert.rejects(denied.cards(1), /Access restricted/);
  const student = createDigitalIdApi(context, "student", new AbortController().signal, () => { throw new Error("Request must not be sent"); });
  await assert.rejects(student.printView(ids[0], ids[1]), /Access restricted/);
  await assert.rejects(student.templates(), /Access restricted/);
});

for (const kind of ["student", "staff"]) {
  test("M4 " + kind + " card journey uses scoped authentication, exact replay and authorized PDF", async () => {
    const calls = [];
    const controller = new AbortController();
    const request = async (url, init) => {
      calls.push({ url, init });
      if (url.endsWith("/renders/" + ids[1] + "/print")) return new Response(html, { headers: { "Content-Type": "text/html; charset=utf-8" } });
      if (url.endsWith("/qr-release")) return Response.json({ data: { id: ids[0], qr_payload: "test-only", released_at: "2026-12-20" }, replayed: false });
      if (url.endsWith("/qr-verify")) return Response.json({valid:true});
      if (url.endsWith("/bulk-print")) return Response.json({data: [{card_id:ids[0],render_id:ids[1],status:"rendered"}]});
      if (url.endsWith("/print")) return Response.json({data:{render_id:ids[1],status:"rendered"}});
      if (url.includes("templates")) return Response.json({data: []});
      if (url.includes("?page=")) return Response.json({data: [],current_page: 2,last_page: 2});
      return Response.json({data:{id:ids[0]}, replayed:false});
    };
    const api = createDigitalIdApi(base, kind, controller.signal, request);
    assert.equal((await api.cards(2)).current_page,2);
    assert.deepEqual(await api.templates(),[]);
    await api.issue(ids[0], ids[1], "2027-12-20", "issue-key-test-only");
    await api.release(ids[0], "release-key-test-only");
    assert.equal((await api.verify("test-only")).valid,true);
    assert.equal((await api.print(ids[0],"print-key-test-only")).status,"rendered");
    await api.print(ids[0],"print-key-test-only");
    await api.bulkPrint([ids[2],ids[0]],"bulk-key-test-only");
    assert.equal(await (await api.printView(ids[0],ids[1])).text(),pdf);
    const endpoint = kind === "student" ? "/api/v1/sis/digital-id-cards" : "/api/v1/operations/staff-digital-id-cards";
    assert.equal(calls[0].url,base.baseUrl + endpoint + "?page=2");
    assert.deepEqual(JSON.parse(calls[2].init.body),{ [kind === "student" ? "student_id" : "employee_id"]:ids[0],template_id:ids[1],valid_until:"2027-12-20" });
    assert.equal(calls[5].init.headers["Idempotency-Key"],calls[6].init.headers["Idempotency-Key"]);
    assert.deepEqual(JSON.parse(calls[7].init.body),{card_ids:[ids[0],ids[2]]});
    for (const call of calls) {
      assert.equal(call.init.headers.Authorization,"Bearer " + base.accessToken);
      assert.equal(call.init.headers["X-Tenant-ID"],base.tenantId);
      assert.equal(call.init.headers["X-Institution-ID"],base.institutionId);
      assert.equal(call.init.headers["X-Campus-ID"],base.campusId);
      assert.equal(call.init.headers["X-Academic-Session-ID"],kind === "student" ? base.academicSessionId : undefined);
      assert.equal(call.init.signal,controller.signal);
      assert.equal(call.init.cache,"no-store");
      assert.equal(call.init.redirect,"error");
      assert.ok(!call.url.includes(base.accessToken));
    }
    assert.equal(calls.at(-1).init.headers.Accept,"text/html");
    await assert.rejects(api.bulkPrint([ids[0],ids[0]],"bulk-key-test-only"),/distinct/);
    await assert.rejects(api.printView("../bad",ids[1]),/valid record/);
  });
}

test("M4 render gating, key replay and safe PDF extraction", async () => {
  const card={status:"active",qr_released_at:"2026-12-20",valid_until:"2027-12-20"};
  assert.equal(digitalIdPrintable(card,"2026-12-20"),true);
  assert.equal(digitalIdPrintable({...card,qr_released_at:null},"2026-12-20"),false);
  assert.equal(digitalIdPrintable({...card,status:"replaced"},"2026-12-20"),false);
  assert.equal(digitalIdPrintable(card,"2028-01-01"),false);
  const keys=new Map();
  const first=digitalIdRequestKey(keys,"issue",ids);
  assert.equal(first,digitalIdRequestKey(keys,"issue",ids));
  assert.notEqual(first,digitalIdRequestKey(keys,"print",ids));
  digitalIdForgetKey(keys,"issue",ids);
  assert.notEqual(first,digitalIdRequestKey(keys,"issue",ids));
  assert.equal(await digitalIdPdfFromPrintView(html).text(),pdf);
  assert.throws(()=>digitalIdPdfFromPrintView('<iframe id="digital-id-pdf" src="https://example.invalid"></iframe>'),/valid PDF/);
  assert.throws(()=>digitalIdPdfFromPrintView(html.replace(btoa(pdf),btoa("<html>"))),/valid PDF/);
});

test("M4 server error and abort are propagated without leaking server bodies", async () => {
  const api=createDigitalIdApi(base,"student",new AbortController().signal,async()=>new Response("private response",{status:409}));
  await assert.rejects(api.printView(ids[0],ids[1]),error=>/release approval/.test(error.message)&&!error.message.includes("private response"));
  const controller=new AbortController();
  controller.abort();
  const aborted=createDigitalIdApi(base,"staff",controller.signal,async(_url,options)=>{options.signal.throwIfAborted();});
  await assert.rejects(aborted.cards(1),{name:"AbortError"});
});

test("M4 connected route mounts dedicated scoped workspace and does not inject print HTML", async () => {
  const shell=await readFile(new URL("../app/school-app-shell.tsx",import.meta.url),"utf8");
  const workspace=await readFile(new URL("../app/school-digital-id-workspace.tsx",import.meta.url),"utf8");
  const access=await readFile(new URL("../app/school-route-access.ts",import.meta.url),"utf8");
  assert.match(shell,/const dedicatedDigitalId = route.id === "digital-id"/);
  assert.match(shell,/dedicatedWorkspace = dedicatedDigitalId \|\|/);
  assert.match(shell,/if \(!allowed\)/);
  assert.match(shell,/if \(dedicatedDigitalId\) return <SchoolDigitalIdWorkspace key=/);
  assert.match(access,/"digital-id": \{ allOf: \["tenant:access"\]/);
  assert.match(workspace,/controller\.abort\(\)/);
  assert.match(workspace,/URL\.revokeObjectURL/);
  assert.match(workspace,/api\.printView\(/);
  assert.doesNotMatch(workspace,/dangerouslySetInnerHTML|srcDoc|localStorage|sessionStorage/);
});

test("M4 acceptance runners are wired to the real mounted workspace and native fresh-school flow", async () => {
  const read = name => readFile(new URL(name, import.meta.url), "utf8");
  const [pkg, runner, fixture, journey, fresh] = await Promise.all([
    read("../package.json"),
    read("../scripts/acceptance/m4-digital-id-browser.mjs"),
    read("../scripts/acceptance/m4-digital-id-browser/fixture.tsx"),
    read("../scripts/acceptance/m4-digital-id-browser/journey.py"),
    read("../apps/platform/tests/Feature/FreshSchoolDayOneAcceptanceTest.php"),
  ]);
  assert.equal(JSON.parse(pkg).scripts["test:m4-browser"], "node scripts/acceptance/m4-digital-id-browser.mjs");
  assert.match(runner, /await build\(/);
  assert.match(fixture, /import SchoolDigitalIdWorkspace from "\.\.\/\.\.\/\.\.\/app\/school-digital-id-workspace"/);
  assert.match(fixture, /<SchoolDigitalIdWorkspace key=\{key\} session=\{current\}/);
  for (const name of ["test_student", "test_staff", "test_read_only_and_denied", "test_school_switch_drops_pending_and_sensitive_state"]) {
    assert.match(journey, new RegExp("def " + name + "\\("));
  }
  assert.match(journey, /chromium\.launch/);
  assert.match(journey, /expect_download/);
  assert.match(journey, /ThreadingHTTPServer\(\("127\.0\.0\.1", 0\)/);
  assert.match(fresh, /\/api\/v1\/public\/self-service-signup/);
  assert.match(fresh, /\/api\/v1\/identity\/mfa\/enrollments/);
  assert.match(fresh, /\/api\/v1\/sis\/students/);
  assert.match(fresh, /\/api\/v1\/operations\/employees/);
  assert.match(fresh, /stageTemplate\(\$maker/);
  assert.match(fresh, /approveTemplate\(/);
  assert.match(fresh, /new RenderDigitalId\(/);
  assert.match(fresh, /approveRelease\(/);
  assert.match(fresh, /assertContent\(\(string\) \$pdf\)/);
  assert.doesNotMatch(fresh, /DB::table\('tenant_document_(?:templates|release_approvals|artifacts)'\)->insert/);
});
