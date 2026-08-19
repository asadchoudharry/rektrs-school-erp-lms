"use client";

import Link from "next/link";
import { useCallback, useEffect, useMemo, useState } from "react";
import type { SchoolTenantContextOption } from "../packages/api-contracts/generated/typescript/authentication-client";
import SchoolModuleDashboard from "./school-module-dashboard";
import {
  autoSelectSchoolContext,
  initialSchoolCredentials,
  selectionExists,
  type SchoolContextSelection,
  type SchoolSession,
  type SchoolSessionCredentials,
  useSchoolSession,
} from "./school-session";
import {
  schoolRouteById,
  schoolRouteGroups,
  schoolRoutes,
  type SchoolRouteDefinition,
  type SchoolRouteId,
} from "./school-routes";

type LoadState = { loading: boolean; error: string; data: unknown };
type LoginBusyState = "" | "discovering" | "connecting";

const emptySelection: SchoolContextSelection = {
  tenantId: "",
  institutionId: "",
  campusId: "",
  academicSessionId: "",
};

export default function SchoolAppShell({ routeId }: { routeId: SchoolRouteId }) {
  const route = schoolRouteById(routeId);
  const { session, discover, connect, disconnect } = useSchoolSession();
  const [credentials, setCredentials] = useState<SchoolSessionCredentials>(initialSchoolCredentials);
  const [contexts, setContexts] = useState<SchoolTenantContextOption[]>([]);
  const [selection, setSelection] = useState<SchoolContextSelection>(emptySelection);
  const [busy, setBusy] = useState<LoginBusyState>("");
  const [connectionError, setConnectionError] = useState("");

  const clearSensitiveLoginState = () => {
    setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
    setContexts([]);
    setSelection(emptySelection);
  };

  const beginSignIn = async () => {
    setBusy("discovering");
    setConnectionError("");
    try {
      const discovered = await discover(credentials);
      if (discovered.length === 0) throw new Error("No active school membership is available for this account.");

      const automatic = autoSelectSchoolContext(discovered);
      if (automatic) {
        setBusy("connecting");
        await connect(credentials, automatic);
        clearSensitiveLoginState();
        return;
      }

      setContexts(discovered);
      setSelection(seedSelection(discovered));
    } catch (cause) {
      setConnectionError(cause instanceof Error ? cause.message : "Unable to discover your school access.");
    } finally {
      setBusy("");
    }
  };

  const completeSignIn = async () => {
    if (!selectionExists(contexts, selection)) {
      setConnectionError("Choose a valid school, institution, campus and academic session.");
      return;
    }

    setBusy("connecting");
    setConnectionError("");
    try {
      await connect(credentials, selection);
      clearSensitiveLoginState();
    } catch (cause) {
      setConnectionError(cause instanceof Error ? cause.message : "Unable to open the selected school workspace.");
    } finally {
      setBusy("");
    }
  };

  return (
    <div className="school-app-shell">
      <aside className="school-route-sidebar">
        <Link className="school-route-brand" href="/dashboard">
          <span>SE</span><strong>School ERP + LMS</strong>
        </Link>
        {schoolRouteGroups.map((group) => (
          <div className="school-route-group" key={group}>
            <small>{group}</small>
            {schoolRoutes.filter((item) => item.group === group).map((item) => (
              <Link className={item.id === routeId ? "active" : ""} href={item.href} key={item.id}>{item.shortLabel}</Link>
            ))}
          </div>
        ))}
        <div className="school-route-platform"><Link href="/platform-admin">Platform Administration</Link></div>
      </aside>

      <main className="school-route-main">
        <header className="school-route-header">
          <div><small>{route.group}</small><h1>{route.label}</h1><p>{route.description}</p></div>
          {session ? (
            <div className="school-context-chip"><span>Connected</span><small>{short(session.tenantId)} · {short(session.campusId)} · {short(session.academicSessionId)}</small><button onClick={() => void disconnect()}>Sign out</button></div>
          ) : <span className="school-disconnected-chip">School session required</span>}
        </header>

        {!session ? (
          contexts.length === 0 ? (
            <SchoolLoginCard credentials={credentials} setCredentials={setCredentials} busy={busy === "discovering"} error={connectionError} onSubmit={beginSignIn} />
          ) : (
            <SchoolContextPicker
              contexts={contexts}
              selection={selection}
              setSelection={setSelection}
              busy={busy === "connecting"}
              error={connectionError}
              onBack={() => { setContexts([]); setSelection(emptySelection); setConnectionError(""); }}
              onSubmit={completeSignIn}
            />
          )
        ) : (
          <ConnectedSchoolRoute route={route} session={session} />
        )}
      </main>
    </div>
  );
}

function SchoolLoginCard({ credentials, setCredentials, busy, error, onSubmit }: {
  credentials: SchoolSessionCredentials;
  setCredentials: React.Dispatch<React.SetStateAction<SchoolSessionCredentials>>;
  busy: boolean;
  error: string;
  onSubmit: () => Promise<void>;
}) {
  const field = (key: keyof SchoolSessionCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  return <section className="school-login-card">
    <div><small>ONE SHARED SCHOOL SESSION</small><h2>Sign in to your school workspace</h2><p>Enter your account once. The server resolves your permitted school, institution, campus and current academic session without asking for UUIDs.</p></div>
    <div className="school-login-grid">
      <label className="school-login-wide"><span>School API URL</span><input value={credentials.baseUrl} onChange={(event) => field("baseUrl", event.target.value)} placeholder="https://staging.example.com" /></label>
      <label><span>Email</span><input type="email" autoComplete="username" value={credentials.email} onChange={(event) => field("email", event.target.value)} /></label>
      <label><span>Password</span><input type="password" autoComplete="current-password" value={credentials.password} onChange={(event) => field("password", event.target.value)} /></label>
      <label><span>MFA code</span><input inputMode="numeric" autoComplete="one-time-code" value={credentials.mfaCode ?? ""} onChange={(event) => field("mfaCode", event.target.value)} placeholder="If required" /></label>
    </div>
    <div className="school-login-assurance"><strong>No context IDs required</strong><span>Credentials and access tokens stay in browser memory only; tenant permissions remain server-authoritative.</span></div>
    {error && <div className="school-route-error">{error}</div>}
    <button className="school-primary-button" disabled={busy} onClick={() => void onSubmit()}>{busy ? "Finding your schools…" : "Continue"}</button>
  </section>;
}

function SchoolContextPicker({ contexts, selection, setSelection, busy, error, onBack, onSubmit }: {
  contexts: SchoolTenantContextOption[];
  selection: SchoolContextSelection;
  setSelection: React.Dispatch<React.SetStateAction<SchoolContextSelection>>;
  busy: boolean;
  error: string;
  onBack: () => void;
  onSubmit: () => Promise<void>;
}) {
  const readyContexts = contexts.filter((context) => context.membership.access_state === "ready");
  const selectedContext = readyContexts.find((context) => context.tenant.id === selection.tenantId);
  const institutions = selectedContext?.institutions ?? [];
  const selectedInstitution = institutions.find((institution) => institution.id === selection.institutionId);
  const campuses = selectedInstitution?.campuses ?? [];
  const selectedCampus = campuses.find((campus) => campus.id === selection.campusId);
  const sessions = selectedCampus?.academic_sessions ?? [];
  const blocked = contexts.filter((context) => context.membership.access_state !== "ready");

  const selectTenant = (tenantId: string) => {
    const context = readyContexts.find((item) => item.tenant.id === tenantId);
    const institution = context?.institutions[0];
    const campus = institution?.campuses[0];
    const academicSession = preferredSession(campus?.academic_sessions ?? []);
    setSelection({
      tenantId,
      institutionId: institution?.id ?? "",
      campusId: campus?.id ?? "",
      academicSessionId: academicSession?.id ?? "",
    });
  };
  const selectInstitution = (institutionId: string) => {
    const institution = institutions.find((item) => item.id === institutionId);
    const campus = institution?.campuses[0];
    const academicSession = preferredSession(campus?.academic_sessions ?? []);
    setSelection((current) => ({ ...current, institutionId, campusId: campus?.id ?? "", academicSessionId: academicSession?.id ?? "" }));
  };
  const selectCampus = (campusId: string) => {
    const campus = campuses.find((item) => item.id === campusId);
    const academicSession = preferredSession(campus?.academic_sessions ?? []);
    setSelection((current) => ({ ...current, campusId, academicSessionId: academicSession?.id ?? "" }));
  };

  return <section className="school-login-card school-context-picker">
    <div><small>AUTHORIZED SCHOOL CONTEXT</small><h2>Choose where you want to work</h2><p>Only active memberships returned after credential verification are available. A single unambiguous context is opened automatically.</p></div>
    {readyContexts.length > 0 ? <div className="school-context-selector-grid">
      <label><span>School</span><select value={selection.tenantId} onChange={(event) => selectTenant(event.target.value)}>{readyContexts.map((context) => <option key={context.tenant.id} value={context.tenant.id}>{context.tenant.name} · {humanizeRole(context.membership.role_key)}</option>)}</select></label>
      <label><span>Institution</span><select value={selection.institutionId} onChange={(event) => selectInstitution(event.target.value)}>{institutions.map((institution) => <option key={institution.id} value={institution.id}>{institution.name}</option>)}</select></label>
      <label><span>Campus</span><select value={selection.campusId} onChange={(event) => selectCampus(event.target.value)}>{campuses.map((campus) => <option key={campus.id} value={campus.id}>{campus.name} ({campus.code})</option>)}</select></label>
      <label><span>Academic session</span><select value={selection.academicSessionId} onChange={(event) => setSelection((current) => ({ ...current, academicSessionId: event.target.value }))}>{sessions.map((academicSession) => <option key={academicSession.id} value={academicSession.id}>{academicSession.name}{academicSession.is_current ? " · Current" : ""}</option>)}</select></label>
    </div> : <div className="school-route-error"><strong>No membership is ready for school access.</strong><span>Complete the required MFA setup or ask an administrator to activate your membership.</span></div>}

    {blocked.length > 0 && <div className="school-context-blocked"><strong>Additional memberships need attention</strong>{blocked.map((context) => <span key={context.tenant.id}>{context.tenant.name}: {accessStateLabel(context.membership.access_state)}</span>)}</div>}
    {error && <div className="school-route-error">{error}</div>}
    <div className="school-context-actions"><button className="school-secondary-button" type="button" onClick={onBack}>Back</button><button className="school-primary-button" disabled={busy || readyContexts.length === 0} onClick={() => void onSubmit()}>{busy ? "Opening workspace…" : "Open school workspace"}</button></div>
  </section>;
}

function ConnectedSchoolRoute({ route, session }: { route: SchoolRouteDefinition; session: SchoolSession }) {
  const [state, setState] = useState<LoadState>({ loading: true, error: "", data: null });
  const loader = useMemo(() => routeLoader(route.id, session), [route.id, session]);
  const load = useCallback(async () => {
    setState((current) => ({ ...current, loading: true, error: "" }));
    try {
      const data = await loader();
      setState({ loading: false, error: "", data });
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to load this workspace.", data: null });
    }
  }, [loader]);
  useEffect(() => {
    const timer = window.setTimeout(() => { void load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [load]);

  if (state.loading) return <section className="school-loading-card"><strong>Loading live school data…</strong><span>{route.label}</span></section>;
  if (state.error) return <section className="school-route-error"><strong>Live API request failed</strong><span>{state.error}</span><button onClick={() => void load()}>Retry</button></section>;
  return <SchoolModuleDashboard route={route} data={state.data} session={session} onRefresh={load} />;
}

function routeLoader(routeId: SchoolRouteId, session: SchoolSession): () => Promise<unknown> {
  const { sis, academic, admissionsFinance, learning, operations, studentCare, intelligence } = session.clients;
  switch (routeId) {
    case "students": return () => sis.listStudents({ perPage: 100 });
    case "academics": return () => sis.getAcademicStructure();
    case "admissions": return () => Promise.all([admissionsFinance.getAdmissionsOverview(), admissionsFinance.getAdmissionApplications({ perPage: 50 })]);
    case "finance": return () => Promise.all([admissionsFinance.getFinanceOverview(), admissionsFinance.getFamilyAccounts({ perPage: 50 })]);
    case "attendance": return () => Promise.all([academic.getOverview(), academic.getAttendance({ perPage: 100 })]);
    case "timetable": return () => Promise.all([academic.getOverview(), academic.getTimetable({ perPage: 100 })]);
    case "examinations": return () => Promise.all([academic.getOverview(), academic.getExamWorkspace({ perPage: 100 })]);
    case "lms": return () => Promise.all([learning.getLearningOverview(), learning.getLearningCourses({ perPage: 50 }), learning.getLearningAssessments()]);
    case "communications": return () => Promise.all([learning.getLearningOverview(), learning.getCommunicationCampaigns()]);
    case "hr": return () => Promise.all([operations.getOverview(), operations.getPeople({ perPage: 100 })]);
    case "library": return () => Promise.all([operations.getOverview(), operations.getLibrary({ perPage: 100 })]);
    case "transport": return () => Promise.all([operations.getOverview(), operations.getTransport()]);
    case "hostel": return () => Promise.all([operations.getOverview(), operations.getHostel()]);
    case "inventory": return () => Promise.all([operations.getOverview(), operations.getInventory({ perPage: 100 })]);
    case "student-care": return () => Promise.all([studentCare.getOverview(), studentCare.getFamilyServices({ perPage: 50 }), studentCare.getSafetyReadiness(), studentCare.getWellbeingSupport()]);
    case "reports": return () => Promise.all([academic.getReportJobs({ perPage: 100 }), intelligence.getAnalytics()]);
    case "ai": return () => Promise.all([intelligence.getOverview(), intelligence.getRiskSignals(), intelligence.getAiGovernance()]);
    case "student":
    case "parent": return () => Promise.all([sis.getPortalView(), learning.getLearningOverview(), admissionsFinance.getFinanceOverview(), studentCare.getOverview()]);
    case "teacher": return () => Promise.all([academic.getOverview(), academic.getAttendance({ perPage: 50 }), academic.getTimetable({ perPage: 50 }), learning.getLearningOverview()]);
    case "principal":
    case "admin":
    case "dashboard": return () => Promise.all([sis.listStudents({ perPage: 1 }), academic.getOverview(), admissionsFinance.getAdmissionsOverview(), admissionsFinance.getFinanceOverview(), learning.getLearningOverview(), operations.getOverview(), studentCare.getOverview()]);
    case "settings": return async () => ({ context: { tenantId: session.tenantId, institutionId: session.institutionId, campusId: session.campusId, academicSessionId: session.academicSessionId }, abilities: session.abilities, expiresAt: session.expiresAt });
  }
}

function seedSelection(contexts: SchoolTenantContextOption[]): SchoolContextSelection {
  const context = contexts.find((item) => item.membership.access_state === "ready");
  const institution = context?.institutions[0];
  const campus = institution?.campuses[0];
  const academicSession = preferredSession(campus?.academic_sessions ?? []);
  return {
    tenantId: context?.tenant.id ?? "",
    institutionId: institution?.id ?? "",
    campusId: campus?.id ?? "",
    academicSessionId: academicSession?.id ?? "",
  };
}

function preferredSession(sessions: SchoolTenantContextOption["institutions"][number]["campuses"][number]["academic_sessions"]) {
  return sessions.find((session) => session.is_current) ?? sessions[0];
}

function humanizeRole(value: string) { return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase()); }
function accessStateLabel(value: SchoolTenantContextOption["membership"]["access_state"]) {
  if (value === "mfa_enrollment_required") return "MFA enrollment required";
  if (value === "mfa_verification_required") return "MFA verification required";
  return "Ready";
}
function short(value: string) { return value.length > 12 ? `${value.slice(0, 8)}…` : value; }
