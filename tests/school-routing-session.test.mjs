import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (path) => readFile(new URL(path, root), "utf8");

const [routes, session, shell, dashboards, dynamicPage, rootPage, layout, styles, contextStyles, authClient] = await Promise.all([
  read("app/school-routes.ts"),
  read("app/school-session.tsx"),
  read("app/school-app-shell.tsx"),
  read("app/school-module-dashboard.tsx"),
  read("app/[module]/page.tsx"),
  read("app/page.tsx"),
  read("app/layout.tsx"),
  read("app/school-routes.css"),
  read("app/school-context.css"),
  read("packages/api-contracts/generated/typescript/authentication-client.ts"),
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
  assert.match(layout, /school-context\.css/);
  assert.match(session, /device_name: "school-erp-web-shared-session"/);
  assert.match(session, /tenant_id: selection\.tenantId\.trim\(\)/);
  assert.match(session, /issued\.tenant_id !== selection\.tenantId\.trim\(\)/);
  assert.match(session, /issued\.abilities\.includes\("tenant:access"\)/);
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

test("school login discovers authorized context instead of asking for UUIDs", () => {
  assert.match(authClient, /discoverSchoolContexts/);
  assert.match(authClient, /\/api\/v1\/auth\/school-contexts/);
  assert.match(session, /discoverSchoolContexts/);
  assert.match(session, /autoSelectSchoolContext/);
  assert.match(session, /selectionExists/);
  assert.match(shell, /SchoolContextPicker/);
  assert.match(shell, /Finding your schools/);
  assert.match(shell, /No context IDs required/);
  assert.match(shell, /Academic session/);
  assert.doesNotMatch(shell, />Tenant ID</);
  assert.doesNotMatch(shell, />Institution ID</);
  assert.doesNotMatch(shell, />Campus ID</);
  assert.doesNotMatch(shell, />Academic Session ID</);
  assert.match(shell, /mfa_enrollment_required/);
  assert.match(shell, /mfa_verification_required/);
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

test("connected school routes render domain dashboards instead of raw JSON previews", () => {
  assert.match(shell, /SchoolModuleDashboard/);
  assert.doesNotMatch(shell, /JSON\.stringify|<pre>/);
  for (const component of [
    "CommandCenter", "StudentsDashboard", "AcademicsDashboard", "AdmissionsDashboard", "FinanceDashboard",
    "AttendanceDashboard", "TimetableDashboard", "ExaminationsDashboard", "LmsDashboard",
    "CommunicationsDashboard", "HrDashboard", "LibraryDashboard", "TransportDashboard", "HostelDashboard",
    "InventoryDashboard", "StudentCareDashboard", "ReportsDashboard", "AiDashboard", "FamilyPortal",
    "TeacherPortal", "SettingsDashboard",
  ]) assert.match(dashboards, new RegExp(`function ${component}`));
  assert.match(dashboards, /Live Laravel API/);
  assert.match(dashboards, /server-authoritative permissions/);
  assert.doesNotMatch(dashboards, /JSON\.stringify|<pre>|seedStudents|saas-control-data/i);
});

test("role portals use the same live school context with portal-scoped responses", () => {
  assert.match(dashboards, /STUDENT PORTAL/);
  assert.match(dashboards, /PARENT \/ GUARDIAN PORTAL/);
  assert.match(dashboards, /TEACHER PORTAL/);
  assert.match(dashboards, /Principal command center/);
  assert.match(dashboards, /School administrator command center/);
  assert.match(dashboards, /linked identities and server permissions/i);
});

test("platform administration stays outside the tenant-bound school session", () => {
  assert.match(shell, /href="\/platform-admin"/);
  assert.doesNotMatch(routes, /id: "platform-admin"/);
  assert.match(shell, /Platform Administration/);
});

test("school shell, context selector and connected dashboards are responsive and respect reduced motion", () => {
  assert.match(styles, /@media\(max-width:980px\)/);
  assert.match(styles, /@media\(max-width:620px\)/);
  assert.match(styles, /prefers-reduced-motion/);
  assert.match(styles, /school-module-metrics/);
  assert.match(styles, /school-data-table/);
  assert.match(styles, /school-status\.positive/);
  assert.match(contextStyles, /school-context-selector-grid/);
  assert.match(contextStyles, /prefers-reduced-motion/);
});