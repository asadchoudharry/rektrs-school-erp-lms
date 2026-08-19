"use client";

import Link from "next/link";
import { useCallback, useEffect, useMemo, useState } from "react";
import {
  initialSchoolCredentials,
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

export default function SchoolAppShell({ routeId }: { routeId: SchoolRouteId }) {
  const route = schoolRouteById(routeId);
  const { session, connect, disconnect } = useSchoolSession();
  const [credentials, setCredentials] = useState<SchoolSessionCredentials>(initialSchoolCredentials);
  const [connecting, setConnecting] = useState(false);
  const [connectionError, setConnectionError] = useState("");

  const signIn = async () => {
    setConnecting(true);
    setConnectionError("");
    try {
      await connect(credentials);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
    } catch (cause) {
      setConnectionError(cause instanceof Error ? cause.message : "Unable to connect to the School API.");
    } finally {
      setConnecting(false);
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
          <SchoolLoginCard credentials={credentials} setCredentials={setCredentials} busy={connecting} error={connectionError} onSubmit={signIn} />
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
    <div><small>ONE SHARED SCHOOL SESSION</small><h2>Connect once for every school module</h2><p>The tenant-bound token stays in memory. Students, admissions, academics, attendance, finance, LMS, operations, reports and portals reuse this same verified context.</p></div>
    <div className="school-login-grid">
      <label><span>School API URL</span><input value={credentials.baseUrl} onChange={(event) => field("baseUrl", event.target.value)} placeholder="https://staging.example.com" /></label>
      <label><span>Email</span><input type="email" autoComplete="username" value={credentials.email} onChange={(event) => field("email", event.target.value)} /></label>
      <label><span>Password</span><input type="password" autoComplete="current-password" value={credentials.password} onChange={(event) => field("password", event.target.value)} /></label>
      <label><span>MFA code</span><input inputMode="numeric" autoComplete="one-time-code" value={credentials.mfaCode ?? ""} onChange={(event) => field("mfaCode", event.target.value)} /></label>
      <label><span>Tenant ID</span><input value={credentials.tenantId} onChange={(event) => field("tenantId", event.target.value)} /></label>
      <label><span>Institution ID</span><input value={credentials.institutionId} onChange={(event) => field("institutionId", event.target.value)} /></label>
      <label><span>Campus ID</span><input value={credentials.campusId} onChange={(event) => field("campusId", event.target.value)} /></label>
      <label><span>Academic Session ID</span><input value={credentials.academicSessionId} onChange={(event) => field("academicSessionId", event.target.value)} /></label>
    </div>
    {error && <div className="school-route-error">{error}</div>}
    <button className="school-primary-button" disabled={busy} onClick={() => void onSubmit()}>{busy ? "Connecting…" : "Connect school"}</button>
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
  return <LiveRouteView route={route} data={state.data} session={session} onRefresh={load} />;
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

function LiveRouteView({ route, data, session, onRefresh }: { route: SchoolRouteDefinition; data: unknown; session: SchoolSession; onRefresh: () => Promise<void> }) {
  const summary = summarize(route.id, data);
  return <>
    <section className="school-live-banner"><div><strong>Live Laravel API</strong><span>Tenant-bound context · PostgreSQL RLS · server-authoritative permissions</span></div><button onClick={() => void onRefresh()}>Refresh</button></section>
    <section className="school-metric-grid">{summary.metrics.map((metric) => <article key={metric.label}><small>{metric.label}</small><strong>{metric.value}</strong><span>{metric.detail}</span></article>)}</section>
    <section className="school-live-panel">
      <div><small>{route.portal ? "ROLE PORTAL" : "CONNECTED MODULE"}</small><h2>{summary.title}</h2><p>{summary.description}</p></div>
      <div className="school-context-grid"><span><small>Tenant</small><strong>{short(session.tenantId)}</strong></span><span><small>Institution</small><strong>{short(session.institutionId)}</strong></span><span><small>Campus</small><strong>{short(session.campusId)}</strong></span><span><small>Session</small><strong>{short(session.academicSessionId)}</strong></span></div>
      <pre>{JSON.stringify(redactForPreview(data), null, 2)}</pre>
    </section>
  </>;
}

function summarize(routeId: SchoolRouteId, data: unknown) {
  const documents = Array.isArray(data) ? data : [data];
  const text = JSON.stringify(data ?? {});
  const count = (key: string) => (text.match(new RegExp(`\\"${key}\\"`, "g")) ?? []).length;
  return {
    title: routeId === "dashboard" || routeId === "admin" || routeId === "principal" ? "School command center" : `${schoolRouteById(routeId).label} workspace`,
    description: "This page is now driven by the shared authenticated school session. Its detailed UI can evolve without another login or API-context prompt.",
    metrics: [
      { label: "API documents", value: String(documents.length), detail: "loaded in this request" },
      { label: "Capabilities", value: String(count("capabilities")), detail: "server-issued capability sets" },
      { label: "Records detected", value: String(count("id")), detail: "response identifiers" },
      { label: "Context", value: "RLS", detail: "tenant scoped" },
    ],
  };
}

function redactForPreview(value: unknown): unknown {
  const hidden = new Set(["token", "accessToken", "password", "provider_customer_id", "provider_subscription_id", "metadata", "before", "after"]);
  if (Array.isArray(value)) return value.map(redactForPreview);
  if (value && typeof value === "object") return Object.fromEntries(Object.entries(value as Record<string, unknown>).filter(([key]) => !hidden.has(key)).map(([key, nested]) => [key, redactForPreview(nested)]));
  return value;
}

function short(value: string) { return value.length > 12 ? `${value.slice(0, 8)}…` : value; }
