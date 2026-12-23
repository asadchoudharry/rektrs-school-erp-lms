"use client";

import Link from "next/link";
import {
  BedDouble, BookOpenText, BusFront, CalendarDays, ChartColumn, ClipboardCheck, GraduationCap,
  HeartHandshake, LayoutDashboard, LibraryBig, LogOut, Menu, MessageCircleMore,
  Package, Settings2, ShieldCheck, Sparkles, UserRoundPlus, UsersRound, Wallet, X,
  Star as StarIcon, Utensils, type LucideIcon,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useState } from "react";
import type { SchoolTenantContextOption } from "../packages/api-contracts/generated/typescript/authentication-client";
import SchoolAcademicWorkspace from "./school-academic-workspace";
import SchoolAdmissionsFinanceWorkspace from "./school-admissions-finance-workspace";
import SchoolLmsCommunicationsWorkspace from "./school-lms-communications-workspace";
import SchoolModuleDashboard from "./school-module-dashboard";
import SchoolParentPortal from "./school-parent-portal";
import SchoolTeacherPortal from "./school-teacher-portal";
import SchoolStaffPortal from "./school-staff-portal";
import SchoolRewardsWorkspace from "./school-rewards-workspace";
import SchoolSisWorkspace from "./school-sis-workspace";
import SchoolDigitalIdWorkspace from "./school-digital-id-workspace";
import OperationsWorkspace from "./operations-workspace";
import StudentCareWorkspace from "./student-care-workspace";
import AnalyticsAiWorkspace from "./analytics-ai-workspace";
import CafeteriaWorkspace from "./cafeteria-workspace";
import { canAccessSchoolRoute, visibleSchoolRoutes } from "./school-route-access";
import { schoolRouteLoader } from "./school-route-loader";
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

const routeIcons: Partial<Record<SchoolRouteId, LucideIcon>> = {
  dashboard: LayoutDashboard,
  students: UsersRound,
  rewards: StarIcon,
  admissions: UserRoundPlus,
  academics: GraduationCap,
  attendance: ClipboardCheck,
  timetable: CalendarDays,
  examinations: BookOpenText,
  finance: Wallet,
  lms: BookOpenText,
  communications: MessageCircleMore,
  hr: UsersRound,
  library: LibraryBig,
  transport: BusFront,
  hostel: BedDouble,
  inventory: Package,
  cafeteria: Utensils,
  "student-care": HeartHandshake,
  reports: ChartColumn,
  ai: Sparkles,
  settings: Settings2,
  teacher: GraduationCap,
  student: UsersRound,
  parent: UsersRound,
  principal: ShieldCheck,
  admin: Settings2,
};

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
  const [mobileNavOpen, setMobileNavOpen] = useState(false);
  const navigationRoutes = session ? visibleSchoolRoutes(session.abilities) : schoolRoutes;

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
      {mobileNavOpen && <button className="school-sidebar-backdrop" type="button" aria-label="Close school navigation" onClick={() => setMobileNavOpen(false)} />}
      <aside className={mobileNavOpen ? "school-route-sidebar is-open" : "school-route-sidebar"} aria-label="School navigation">
        <div className="school-sidebar-brand-row">
          <Link className="school-route-brand" href="/dashboard" onClick={() => setMobileNavOpen(false)}>
            <span className="school-brand-symbol"><GraduationCap size={22} aria-hidden="true" /></span>
            <span className="school-brand-copy"><strong>REKTRS</strong><small>SCHOOL ERP + LMS</small></span>
          </Link>
          <button className="school-sidebar-close" type="button" aria-label="Close navigation" onClick={() => setMobileNavOpen(false)}><X size={20} /></button>
        </div>
        <div className="school-sidebar-context">
          <span className="school-sidebar-school-icon"><GraduationCap size={19} aria-hidden="true" /></span>
          <span><strong>School workspace</strong><small>{session ? "Authorized school session" : "Sign in to get started"}</small></span>
          <span className={session ? "school-sidebar-live-dot" : "school-sidebar-offline-dot"} aria-label={session ? "Session connected" : "Session disconnected"} />
        </div>
        <nav className="school-sidebar-nav" aria-label="ERP modules">
          {schoolRouteGroups.map((group) => {
            const groupRoutes = navigationRoutes.filter((item) => item.group === group);
            if (groupRoutes.length === 0) return null;
            return (
              <div className="school-route-group" key={group}>
                <small>{group}</small>
                {groupRoutes.map((item) => {
                  const Icon = routeIcons[item.id] ?? LayoutDashboard;
                  return (
                    <Link
                      className={item.id === routeId ? "active" : ""}
                      href={item.href}
                      key={item.id}
                      aria-current={item.id === routeId ? "page" : undefined}
                      onClick={() => setMobileNavOpen(false)}
                    >
                      <Icon size={17} strokeWidth={1.9} aria-hidden="true" />
                      <span>{item.shortLabel}</span>
                    </Link>
                  );
                })}
              </div>
            );
          })}
          {(!session || session.abilities.includes("platform:operator")) && (
            <div className="school-route-platform"><Link href="/platform-admin"><ShieldCheck size={17} aria-hidden="true" />Platform Administration</Link></div>
          )}
        </nav>
        <div className="school-sidebar-footer">
          <ShieldCheck size={17} aria-hidden="true" />
          <div><strong>Secure school context</strong><small>Role-based access · tenant isolated</small></div>
        </div>
      </aside>

      <main className="school-route-main">
        <div className="school-mobile-topbar">
          <button type="button" aria-label="Open school navigation" aria-expanded={mobileNavOpen} onClick={() => setMobileNavOpen(true)}><Menu size={21}/></button>
          <strong>REKTRS <span>School ERP</span></strong>
        </div>
        <header className="school-route-header">
          <div className="school-route-heading">
            <div className="school-route-breadcrumb"><span>Workspace</span><span aria-hidden="true">/</span><span>{route.group}</span></div>
            <h1>{route.label}</h1><p>{route.description}</p>
          </div>
          {session ? (
            <div className="school-context-chip">
              <div className="school-context-state"><span className="school-context-state-dot" />Connected to school</div>
              <small>Authenticated · live school data</small>
              <button type="button" onClick={() => void disconnect()}><LogOut size={14} aria-hidden="true" />Sign out</button>
            </div>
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
      <label><span>Email</span><input type="email" autoComplete="username" value={credentials.email} onChange={(event) => field("email", event.target.value)} /></label>
      <label><span>Password</span><input type="password" autoComplete="current-password" value={credentials.password} onChange={(event) => field("password", event.target.value)} /></label>
      <label><span>Authenticator code</span><input inputMode="numeric" autoComplete="one-time-code" maxLength={6} value={credentials.mfaCode ?? ""} onChange={(event) => field("mfaCode", event.target.value.replace(/[^0-9]/g, "").slice(0, 6))} placeholder="6 digits (if enabled)" /><small>Required for school owners and admins; leave blank for roles without MFA.</small></label>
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

    {blocked.length > 0 && <div className="school-context-blocked"><strong>Additional memberships need attention</strong>{blocked.map((context) => <span key={context.tenant.id}>{context.tenant.name}: {accessStateLabel(context.membership.access_state)}</span>)}{blocked.some(context => context.membership.role_key === "tenant_owner" && context.membership.access_state === "mfa_enrollment_required") && <Link href="/school-owner/mfa">Set up school owner authenticator</Link>}</div>}
    {error && <div className="school-route-error">{error}</div>}
    <div className="school-context-actions"><button className="school-secondary-button" type="button" onClick={onBack}>Back</button><button className="school-primary-button" disabled={busy || readyContexts.length === 0} onClick={() => void onSubmit()}>{busy ? "Opening workspace…" : "Open school workspace"}</button></div>
  </section>;
}

function ConnectedSchoolRoute({ route, session }: { route: SchoolRouteDefinition; session: SchoolSession }) {
  const allowed = canAccessSchoolRoute(route.id, session.abilities);
  const dedicatedRewards = route.id === "rewards";
  const dedicatedSis = route.id === "students";
  const dedicatedDigitalId = route.id === "digital-id";
  const dedicatedAcademic = route.id === "academics" || route.id === "attendance" || route.id === "timetable" || route.id === "examinations";
  const dedicatedAdmissionsFinance = route.id === "admissions" || route.id === "finance";
  const dedicatedLearning = route.id === "lms" || route.id === "communications";
  const dedicatedOperations = route.id === "hr" || route.id === "library" || route.id === "transport" || route.id === "hostel" || route.id === "inventory";
  const dedicatedStudentCare = route.id === "student-care";
  const dedicatedIntelligence = route.id === "ai";
  const dedicatedCafeteria = route.id === "cafeteria";
  const dedicatedParent = route.id === "parent";
  const dedicatedTeacher = route.id === "teacher";
  const dedicatedStaff = route.id === "staff";
  const dedicatedWorkspace = dedicatedDigitalId || dedicatedStaff || dedicatedTeacher || dedicatedRewards || dedicatedParent || dedicatedSis || dedicatedAcademic || dedicatedAdmissionsFinance || dedicatedLearning || dedicatedOperations || dedicatedStudentCare || dedicatedIntelligence || dedicatedCafeteria;
  const [state, setState] = useState<LoadState>({ loading: true, error: "", data: null });
  const loader = useMemo(() => dedicatedWorkspace ? async () => null : schoolRouteLoader(route.id, session), [dedicatedWorkspace, route.id, session]);
  const load = useCallback(async () => {
    if (!allowed || dedicatedWorkspace) return;
    setState((current) => ({ ...current, loading: true, error: "" }));
    try {
      const data = await loader();
      setState({ loading: false, error: "", data });
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to load this workspace.", data: null });
    }
  }, [allowed, dedicatedWorkspace, loader]);
  useEffect(() => {
    if (!allowed || dedicatedWorkspace) return;
    const timer = window.setTimeout(() => { void load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [allowed, dedicatedWorkspace, load]);

  if (!allowed) return <section className="school-route-error school-access-restricted"><strong>Access restricted</strong><span>This workspace is not included in the permissions issued for your current school role. No module API request was sent.</span><Link href="/dashboard">Return to dashboard</Link></section>;
  if (dedicatedRewards) return <SchoolRewardsWorkspace key={[session.tenantId, session.institutionId, session.campusId, session.academicSessionId, session.accessToken].join(":")} session={session} />;
  if (dedicatedParent) return <SchoolParentPortal session={session} />;
  if (dedicatedTeacher) return <SchoolTeacherPortal session={session} />;
  if (dedicatedStaff) return <SchoolStaffPortal session={session} />;
  if (dedicatedDigitalId) return <SchoolDigitalIdWorkspace key={[session.tenantId, session.institutionId, session.campusId, session.academicSessionId, session.abilities.join(",")].join("|")} session={session} />;
  if (dedicatedSis) return <SchoolSisWorkspace session={session} />;
  if (dedicatedAcademic) return <SchoolAcademicWorkspace session={session} routeId={route.id} />;
  if (dedicatedAdmissionsFinance) return <SchoolAdmissionsFinanceWorkspace session={session} routeId={route.id} />;
  if (dedicatedLearning) return <SchoolLmsCommunicationsWorkspace session={session} routeId={route.id} />;
  if (dedicatedOperations) return <OperationsWorkspace activeModule={route.id} />;
  if (dedicatedStudentCare) return <StudentCareWorkspace activeModule={route.id} />;
  if (dedicatedIntelligence) return <AnalyticsAiWorkspace activeModule={route.id} />;
  if (dedicatedCafeteria) return <CafeteriaWorkspace session={session} />;
  if (state.loading) return <section className="school-loading-card school-dashboard-loading" role="status" aria-live="polite">
    <strong>Loading live school data…</strong><span>Retrieving authorized {route.label.toLowerCase()} information.</span>
    <div className="school-loading-metrics" aria-hidden="true">{[0, 1, 2, 3].map(i => <div className="school-loading-shimmer" key={i} />)}</div>
  </section>;
  if (state.error) return <section className="school-route-error school-dashboard-error" role="alert">
    <strong>Live API request failed</strong>
    <span>We could not retrieve the latest school data. No information has been replaced with sample records.</span>
    <span className="school-error-detail">{state.error}</span>
    <button type="button" onClick={() => void load()}>Retry school data</button>
  </section>;
  return <SchoolModuleDashboard route={route} data={state.data} session={session} onRefresh={load} />;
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
