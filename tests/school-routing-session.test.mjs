import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [routes, session, shell, dynamicPage, rootPage, layout, styles] = await Promise.all([
  read("app/school-routes.ts"),
  read("app/school-session.tsx"),
  read("app/school-app-shell.tsx"),
  read("app/[module]/page.tsx"),
  read("app/page.tsx"),
  read("app/layout.tsx"),
  read("app/school-routes.css"),
]);

test("school modules have canonical URLs instead of state-only navigation", () => {
  for (const href of [
    "/dashboard", "/students", "/admissions", "/academics", "/attendance", "/timetable",
    "/examinations", "/finance", "/lms", "/communications", "/hr", "/library", "/transport",
    "/hostel", "/inventory", "/student-care", "/reports", "/ai", "/settings", "/teacher",
    "/student", "/parent", "/principal", "/admin",
  ]) assert.match(routes, new RegExp(`href: \\\"${href}\\\"`));
  assert.match(dynamicPage, /isSchoolRouteId\(module\)/);
  assert.match(dynamicPage, /<SchoolAppShell routeId=\{module\}/);
  assert.match(rootPage, /redirect\("\/dashboard"\)/);
});

test("one root provider owns the school session across route navigation", () => {
  assert.match(layout, /<SchoolSessionProvider>\{children\}<\/SchoolSessionProvider>/);
  assert.match(session, /device_name: "school-erp-web-shared-session"/);
  assert.match(session, /tenant_id: credentials\.tenantId\.trim\(\)/);
  assert.match(session, /issued\.tenant_id !== credentials\.tenantId\.trim\(\)/);
  assert.match(session, /new SisApiClient\(baseUrl, academicContext\)/);
  assert.match(session, /new AcademicOperationsApiClient\(baseUrl, academicContext\)/);
  assert.match(session, /new AdmissionsFinanceApiClient\(baseUrl, academicContext\)/);
  assert.match(session, /new LmsCommunicationsApiClient\(baseUrl, academicContext\)/);
  assert.match(session, /new OperationsApiClient\(baseUrl, common\)/);
  assert.match(session, /new StudentCareApiClient\(baseUrl, common\)/);
  assert.match(session, /new AnalyticsAiApiClient\(baseUrl, common\)/);
  assert.match(session, /revokeCurrent\(current\.accessToken\)/);
  assert.doesNotMatch(session, /localStorage|sessionStorage|indexedDB/i);
});

test("connected routes load live APIs under the shared context", () => {
  for (const call of [
    "sis.listStudents", "sis.getAcademicStructure", "sis.getPortalView", "academic.getOverview",
    "academic.getAttendance", "academic.getTimetable", "academic.getExamWorkspace", "academic.getReportJobs",
    "admissionsFinance.getAdmissionsOverview", "admissionsFinance.getFinanceOverview", "admissionsFinance.getFamilyAccounts",
    "learning.getLearningOverview", "learning.getLearningCourses", "learning.getCommunicationCampaigns",
    "operations.getOverview", "operations.getPeople", "operations.getLibrary", "operations.getTransport",
    "operations.getHostel", "operations.getInventory", "studentCare.getOverview", "studentCare.getFamilyServices",
    "studentCare.getSafetyReadiness", "studentCare.getWellbeingSupport", "intelligence.getOverview",
    "intelligence.getAnalytics", "intelligence.getRiskSignals", "intelligence.getAiGovernance",
  ]) assert.match(shell, new RegExp(call.replaceAll(".", "\\.")));
  assert.doesNotMatch(shell, /seedStudents|saas-control-data|dashboardKpis|mockTenant|mockPlan/i);
});

test("platform administration stays outside the tenant-bound school session", () => {
  assert.match(shell, /href="\/platform-admin"/);
  assert.doesNotMatch(routes, /id: "platform-admin"/);
  assert.match(shell, /Platform Administration/);
});

test("school shell is responsive and respects reduced motion", () => {
  assert.match(styles, /@media\(max-width:980px\)/);
  assert.match(styles, /@media\(max-width:620px\)/);
  assert.match(styles, /prefers-reduced-motion/);
});
