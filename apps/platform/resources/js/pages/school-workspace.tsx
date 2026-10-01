import {
  BarChart3,
  BookOpen,
  Building2,
  GraduationCap,
  HeartHandshake,
  LoaderCircle,
  LockKeyhole,
  Rocket,
  School,
  ShieldCheck,
  Smartphone,
  Users,
  WalletCards,
  Wrench,
} from "lucide-react";
import { FormEvent, useEffect, useMemo, useState } from "react";

import {
  AuthenticationClient,
  type SchoolTenantContextOption,
} from "@contracts/authentication-client";
import { AppShell, type SchoolModule } from "../components/school-ui";
import {
  AcademicsModule,
  AdmissionsFinanceModule,
  IntelligenceModule,
  LearningModule,
  MobileModule,
  OperationsModule,
  ReleaseModule,
  StudentCareModule,
} from "../features/overview-modules";
import { SisModule } from "../features/sis-module";
import {
  canAny,
  createSchoolSession,
  isTokenExpired,
  updateSchoolScope,
  type SchoolSession,
} from "../lib/school-session";

type ModuleDefinition = SchoolModule & {
  permissions: string[];
};

const MODULES: ModuleDefinition[] = [
  {
    id: "sis",
    label: "Students & SIS",
    description: "Directory, households and structure",
    icon: Users,
    permissions: ["sis.students.read", "sis.portal.self", "academics.structure.read"],
  },
  {
    id: "academics",
    label: "Academics",
    description: "Attendance, timetable and exams",
    icon: GraduationCap,
    permissions: ["academic_operations.overview.read"],
  },
  {
    id: "admissions-finance",
    label: "Admissions & finance",
    description: "Applications and family ledger",
    icon: WalletCards,
    permissions: [
      "admissions.applications.read",
      "finance.family_accounts.read",
      "finance.operations.read",
      "sis.portal.self",
    ],
  },
  {
    id: "learning",
    label: "LMS & communications",
    description: "Courses, live classes and outreach",
    icon: BookOpen,
    permissions: ["lms.overview.read"],
  },
  {
    id: "operations",
    label: "Operations",
    description: "HR, library, transport and services",
    icon: Wrench,
    permissions: ["operations.overview.read"],
  },
  {
    id: "student-care",
    label: "Student care",
    description: "Family, safety and wellbeing",
    icon: HeartHandshake,
    permissions: ["student_care.overview.read"],
  },
  {
    id: "intelligence",
    label: "Analytics & AI",
    description: "Metrics, review and extensions",
    icon: BarChart3,
    permissions: ["intelligence.overview.read"],
  },
  {
    id: "mobile",
    label: "Mobile",
    description: "Devices, sync and delivery",
    icon: Smartphone,
    permissions: ["mobile.overview.read"],
  },
  {
    id: "release",
    label: "Release & cutover",
    description: "Migration, UAT and assurance",
    icon: Rocket,
    permissions: ["release.overview.read"],
  },
];

export default function SchoolWorkspace() {
  const [session, setSession] = useState<SchoolSession | null>(null);
  const [expiredMessage, setExpiredMessage] = useState("");

  const visibleModules = useMemo(
    () => (session ? MODULES.filter((module) => canAny(session, module.permissions)) : []),
    [session],
  );

  const initialModule =
    typeof window !== "undefined"
      ? new URLSearchParams(window.location.search).get("module")
      : null;
  const [activeModule, setActiveModule] = useState(initialModule ?? "sis");

  useEffect(() => {
    if (!session) return;

    if (visibleModules.length > 0 && !visibleModules.some((module) => module.id === activeModule)) {
      setActiveModule(visibleModules[0].id);
    }
  }, [session, visibleModules, activeModule]);

  useEffect(() => {
    if (!session) return;

    const expires = Date.parse(session.expiresAt);
    if (!Number.isFinite(expires)) return;

    const remaining = Math.max(0, expires - Date.now());
    const timer = window.setTimeout(() => {
      setSession(null);
      setExpiredMessage("Your School API session expired. Sign in again to continue.");
    }, remaining);

    return () => window.clearTimeout(timer);
  }, [session]);

  const changeModule = (moduleId: string) => {
    setActiveModule(moduleId);
    const url = new URL(window.location.href);
    url.searchParams.set("module", moduleId);
    window.history.replaceState({}, "", url);
  };

  const signOut = async () => {
    if (session && !isTokenExpired(session)) {
      try {
        await new AuthenticationClient(window.location.origin).revokeCurrent(session.accessToken);
      } catch {
        // Local logout remains authoritative for this browser even if revocation cannot be confirmed.
      }
    }
    setSession(null);
  };

  if (!session) {
    return (
      <SignInExperience
        notice={expiredMessage}
        onAuthenticated={(next) => {
          setExpiredMessage("");
          setSession(next);
        }}
      />
    );
  }

  if (visibleModules.length === 0) {
    return (
      <NoWorkspaceAccess
        session={session}
        onSignOut={signOut}
      />
    );
  }

  return (
    <AppShell
      session={session}
      modules={visibleModules}
      activeModule={activeModule}
      onModuleChange={changeModule}
      onScopeChange={(scope) => setSession((current) => current ? updateSchoolScope(current, scope) : current)}
      onSignOut={signOut}
    >
      <ModuleSurface moduleId={activeModule} session={session} />
    </AppShell>
  );
}

function ModuleSurface({
  moduleId,
  session,
}: {
  moduleId: string;
  session: SchoolSession;
}) {
  switch (moduleId) {
    case "sis":
      return <SisModule session={session} />;
    case "academics":
      return <AcademicsModule session={session} />;
    case "admissions-finance":
      return <AdmissionsFinanceModule session={session} />;
    case "learning":
      return <LearningModule session={session} />;
    case "operations":
      return <OperationsModule session={session} />;
    case "student-care":
      return <StudentCareModule session={session} />;
    case "intelligence":
      return <IntelligenceModule session={session} />;
    case "mobile":
      return <MobileModule session={session} />;
    case "release":
      return <ReleaseModule session={session} />;
    default:
      return <SisModule session={session} />;
  }
}

function SignInExperience({
  notice,
  onAuthenticated,
}: {
  notice: string;
  onAuthenticated: (session: SchoolSession) => void;
}) {
  const [step, setStep] = useState<"credentials" | "scope">("credentials");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [contexts, setContexts] = useState<SchoolTenantContextOption[]>([]);
  const [tenantId, setTenantId] = useState("");
  const [institutionId, setInstitutionId] = useState("");
  const [campusId, setCampusId] = useState("");
  const [academicSessionId, setAcademicSessionId] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const selectedContext = contexts.find((item) => item.tenant.id === tenantId) ?? contexts[0] ?? null;
  const selectedInstitution =
    selectedContext?.institutions.find((item) => item.id === institutionId) ??
    selectedContext?.institutions[0] ??
    null;
  const selectedCampus =
    selectedInstitution?.campuses.find((item) => item.id === campusId) ??
    selectedInstitution?.campuses[0] ??
    null;
  const selectedSession =
    selectedCampus?.academic_sessions.find((item) => item.id === academicSessionId) ??
    selectedCampus?.academic_sessions.find((item) => item.is_current) ??
    selectedCampus?.academic_sessions[0] ??
    null;

  useEffect(() => {
    if (!selectedContext) return;
    if (tenantId !== selectedContext.tenant.id) setTenantId(selectedContext.tenant.id);
    if (selectedInstitution && institutionId !== selectedInstitution.id) setInstitutionId(selectedInstitution.id);
    if (selectedCampus && campusId !== selectedCampus.id) setCampusId(selectedCampus.id);
    if (selectedSession && academicSessionId !== selectedSession.id) setAcademicSessionId(selectedSession.id);
  }, [
    selectedContext,
    selectedInstitution,
    selectedCampus,
    selectedSession,
    tenantId,
    institutionId,
    campusId,
    academicSessionId,
  ]);

  const discover = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      const client = new AuthenticationClient(window.location.origin);
      const result = await client.discoverSchoolContexts({
        email: email.trim().toLowerCase(),
        password,
      });
      const ready = result.filter((context) => context.membership.access_state === "ready");
      setContexts(result);

      if (ready.length === 0) {
        setError("Your school membership requires MFA enrollment or verification before the operational workspace can be opened.");
        return;
      }

      const first = ready[0];
      setTenantId(first.tenant.id);
      setInstitutionId(first.institutions[0]?.id ?? "");
      setCampusId(first.institutions[0]?.campuses[0]?.id ?? "");
      const campus = first.institutions[0]?.campuses[0];
      setAcademicSessionId(
        campus?.academic_sessions.find((item) => item.is_current)?.id ??
        campus?.academic_sessions[0]?.id ??
        "",
      );
      setStep("scope");
    } catch (reason) {
      setError(
        reason instanceof Error
          ? reason.message
          : "School context discovery failed. Check your credentials and try again.",
      );
    } finally {
      setBusy(false);
    }
  };

  const authenticate = async (event: FormEvent) => {
    event.preventDefault();
    if (!selectedContext || !selectedInstitution || !selectedCampus) {
      setError("Select an available institution and campus.");
      return;
    }
    if (selectedContext.membership.access_state !== "ready") {
      setError("This membership requires MFA completion before school access.");
      return;
    }

    setBusy(true);
    setError("");
    try {
      const client = new AuthenticationClient(window.location.origin);
      const token = await client.issueToken({
        email: email.trim().toLowerCase(),
        password,
        device_name: "rektrs-school-web",
        tenant_id: selectedContext.tenant.id,
      });

      const next = createSchoolSession({
        token,
        email: email.trim().toLowerCase(),
        context: selectedContext,
        institutionId: selectedInstitution.id,
        campusId: selectedCampus.id,
        academicSessionId: selectedSession?.id ?? null,
      });
      setPassword("");
      onAuthenticated(next);
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : "Unable to open the school workspace.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <main className="min-h-screen bg-surface-canvas px-4 py-6 sm:px-6 lg:grid lg:grid-cols-[minmax(320px,0.8fr)_minmax(560px,1.2fr)] lg:gap-8 lg:px-8 lg:py-8">
      <section className="relative hidden overflow-hidden rounded-3xl bg-surface-inverse p-9 text-white lg:flex lg:flex-col lg:justify-between">
        <div className="absolute -right-28 -top-24 size-72 rounded-full bg-brand-500/30 blur-3xl" />
        <div className="absolute -bottom-24 -left-20 size-64 rounded-full bg-blue-500/15 blur-3xl" />
        <div className="relative">
          <div className="flex items-center gap-3">
            <span className="grid size-11 place-items-center rounded-xl bg-white/10 ring-1 ring-white/15">
              <School size={22} />
            </span>
            <div>
              <p className="text-lg font-bold">REKTRS</p>
              <p className="text-xs uppercase tracking-[0.18em] text-white/55">School ERP + LMS</p>
            </div>
          </div>
          <h1 className="mt-16 max-w-xl text-4xl font-bold leading-tight tracking-tight">
            One operational workspace for the whole school.
          </h1>
          <p className="mt-5 max-w-lg text-sm leading-7 text-white/65">
            Student information, academics, finance, learning, operations and release governance remain scoped to the school context and permissions returned by the API.
          </p>
        </div>

        <div className="relative grid gap-3 sm:grid-cols-2">
          {[
            ["Tenant scoped", "Every request carries the selected tenant, institution and campus context."],
            ["Permission aware", "Navigation is derived from the token permissions rather than prototype visibility."],
            ["No demo fallback", "Operational screens do not replace failed API reads with rehearsal records."],
            ["Memory-only token", "The browser does not persist the issued access token to local storage."],
          ].map(([title, copy]) => (
            <div key={title} className="rounded-2xl border border-white/10 bg-white/[0.055] p-4">
              <p className="text-sm font-semibold">{title}</p>
              <p className="mt-1.5 text-xs leading-5 text-white/55">{copy}</p>
            </div>
          ))}
        </div>
      </section>

      <section className="flex items-center justify-center">
        <div className="w-full max-w-2xl rounded-3xl border border-border-default bg-surface-panel p-5 shadow-[0_18px_50px_rgba(23,24,39,0.08)] sm:p-8">
          <div className="flex items-center gap-3 lg:hidden">
            <span className="grid size-10 place-items-center rounded-xl bg-brand-600 text-white">
              <School size={20} />
            </span>
            <div>
              <p className="font-bold">REKTRS School</p>
              <p className="text-xs text-text-muted">Operational workspace</p>
            </div>
          </div>

          {step === "credentials" ? (
            <form onSubmit={discover} className="mt-8 lg:mt-0">
              <p className="text-xs font-bold uppercase tracking-[0.16em] text-brand-600">Secure school access</p>
              <h2 className="mt-2 text-3xl font-bold tracking-tight">Sign in</h2>
              <p className="mt-2 text-sm leading-6 text-text-secondary">
                Your credentials are used to discover authorized school contexts and are not retained by the discovery endpoint.
              </p>

              {notice && (
                <div className="mt-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                  {notice}
                </div>
              )}

              <div className="mt-7 grid gap-4">
                <Field label="Email">
                  <input
                    required
                    type="email"
                    autoComplete="username"
                    value={email}
                    onChange={(event) => setEmail(event.target.value)}
                    className="rektrs-input"
                    placeholder="you@school.edu"
                  />
                </Field>
                <Field label="Password">
                  <input
                    required
                    type="password"
                    autoComplete="current-password"
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                    className="rektrs-input"
                    placeholder="Your password"
                  />
                </Field>
              </div>

              {error && <InlineError>{error}</InlineError>}

              <button
                type="submit"
                disabled={busy}
                className="mt-6 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-60"
              >
                {busy ? <LoaderCircle className="animate-spin" size={17} /> : <LockKeyhole size={17} />}
                Discover my school
              </button>
            </form>
          ) : (
            <form onSubmit={authenticate}>
              <button
                type="button"
                onClick={() => {
                  setStep("credentials");
                  setContexts([]);
                  setError("");
                }}
                className="text-xs font-semibold text-brand-600 hover:text-brand-700"
              >
                ← Use different credentials
              </button>
              <h2 className="mt-4 text-3xl font-bold tracking-tight">Choose your school scope</h2>
              <p className="mt-2 text-sm leading-6 text-text-secondary">
                Select the institution, campus and academic session you are working in. You can change scope after signing in.
              </p>

              <div className="mt-6 space-y-3">
                {contexts.map((context) => {
                  const ready = context.membership.access_state === "ready";
                  const selected = context.tenant.id === selectedContext?.tenant.id;
                  return (
                    <button
                      key={context.tenant.id}
                      type="button"
                      disabled={!ready}
                      onClick={() => {
                        setTenantId(context.tenant.id);
                        const institution = context.institutions[0];
                        setInstitutionId(institution?.id ?? "");
                        const campus = institution?.campuses[0];
                        setCampusId(campus?.id ?? "");
                        setAcademicSessionId(
                          campus?.academic_sessions.find((item) => item.is_current)?.id ??
                          campus?.academic_sessions[0]?.id ??
                          "",
                        );
                      }}
                      className={[
                        "flex w-full items-start gap-4 rounded-2xl border p-4 text-left transition",
                        selected
                          ? "border-brand-500 bg-brand-50 ring-2 ring-brand-100"
                          : "border-border-default bg-white hover:bg-surface-subtle",
                        !ready ? "cursor-not-allowed opacity-55" : "",
                      ].join(" ")}
                    >
                      <span className="grid size-10 shrink-0 place-items-center rounded-xl bg-white text-brand-600 shadow-sm">
                        <Building2 size={19} />
                      </span>
                      <span className="min-w-0 flex-1">
                        <span className="flex flex-wrap items-center gap-2">
                          <span className="truncate text-sm font-semibold">{context.tenant.name}</span>
                          <span className="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-text-muted">
                            {context.membership.role_key.replaceAll("_", " ")}
                          </span>
                        </span>
                        <span className="mt-1 block text-xs text-text-muted">
                          {context.institutions.length} institution{context.institutions.length === 1 ? "" : "s"} · {context.tenant.locale} · {context.tenant.currency}
                        </span>
                        {!ready && (
                          <span className="mt-2 block text-xs font-medium text-amber-700">
                            MFA completion required before operational access.
                          </span>
                        )}
                      </span>
                    </button>
                  );
                })}
              </div>

              {selectedContext && selectedContext.membership.access_state === "ready" && (
                <div className="mt-5 grid gap-4 rounded-2xl border border-border-default bg-surface-subtle p-4 sm:grid-cols-2">
                  <Field label="Institution">
                    <select
                      className="rektrs-input"
                      value={selectedInstitution?.id ?? ""}
                      onChange={(event) => {
                        const institution = selectedContext.institutions.find((item) => item.id === event.target.value);
                        setInstitutionId(event.target.value);
                        const campus = institution?.campuses[0];
                        setCampusId(campus?.id ?? "");
                        setAcademicSessionId(
                          campus?.academic_sessions.find((item) => item.is_current)?.id ??
                          campus?.academic_sessions[0]?.id ??
                          "",
                        );
                      }}
                    >
                      {selectedContext.institutions.map((institution) => (
                        <option key={institution.id} value={institution.id}>{institution.name}</option>
                      ))}
                    </select>
                  </Field>

                  <Field label="Campus">
                    <select
                      className="rektrs-input"
                      value={selectedCampus?.id ?? ""}
                      onChange={(event) => {
                        const campus = selectedInstitution?.campuses.find((item) => item.id === event.target.value);
                        setCampusId(event.target.value);
                        setAcademicSessionId(
                          campus?.academic_sessions.find((item) => item.is_current)?.id ??
                          campus?.academic_sessions[0]?.id ??
                          "",
                        );
                      }}
                    >
                      {(selectedInstitution?.campuses ?? []).map((campus) => (
                        <option key={campus.id} value={campus.id}>{campus.code} · {campus.name}</option>
                      ))}
                    </select>
                  </Field>

                  <Field label="Academic session">
                    <select
                      className="rektrs-input"
                      value={selectedSession?.id ?? ""}
                      onChange={(event) => setAcademicSessionId(event.target.value)}
                      disabled={(selectedCampus?.academic_sessions.length ?? 0) === 0}
                    >
                      {(selectedCampus?.academic_sessions ?? []).map((academicSession) => (
                        <option key={academicSession.id} value={academicSession.id}>
                          {academicSession.code}{academicSession.is_current ? " · Current" : ""}
                        </option>
                      ))}
                      {(selectedCampus?.academic_sessions.length ?? 0) === 0 && <option value="">No active session</option>}
                    </select>
                  </Field>

                  <div className="flex items-end">
                    <div className="w-full rounded-xl border border-border-default bg-white px-4 py-3">
                      <div className="flex items-center gap-2 text-xs font-semibold text-text-primary">
                        <ShieldCheck className="text-brand-600" size={15} />
                        Access ready
                      </div>
                      <p className="mt-1 text-xs text-text-muted">Token remains in browser memory only.</p>
                    </div>
                  </div>
                </div>
              )}

              {error && <InlineError>{error}</InlineError>}

              <button
                type="submit"
                disabled={busy || !selectedContext || selectedContext.membership.access_state !== "ready"}
                className="mt-6 inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700 disabled:cursor-not-allowed disabled:opacity-60"
              >
                {busy ? <LoaderCircle className="animate-spin" size={17} /> : <School size={17} />}
                Open school workspace
              </button>
            </form>
          )}
        </div>
      </section>
    </main>
  );
}

function NoWorkspaceAccess({
  session,
  onSignOut,
}: {
  session: SchoolSession;
  onSignOut: () => void;
}) {
  return (
    <main className="grid min-h-screen place-items-center bg-surface-canvas p-6">
      <div className="max-w-lg rounded-3xl border border-border-default bg-white p-8 text-center shadow-[0_18px_50px_rgba(23,24,39,0.08)]">
        <span className="mx-auto grid size-12 place-items-center rounded-2xl bg-amber-50 text-amber-700">
          <ShieldCheck size={22} />
        </span>
        <h1 className="mt-5 text-2xl font-bold">No operational workspace permission</h1>
        <p className="mt-2 text-sm leading-6 text-text-secondary">
          The token for {session.context.tenant.name} is valid, but it does not expose a supported read workspace for this interface.
        </p>
        <button
          type="button"
          onClick={onSignOut}
          className="mt-6 h-10 rounded-xl bg-brand-600 px-5 text-sm font-semibold text-white"
        >
          Sign out
        </button>
      </div>
    </main>
  );
}

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <label className="block">
      <span className="mb-1.5 block text-xs font-semibold text-text-secondary">{label}</span>
      {children}
    </label>
  );
}

function InlineError({ children }: { children: React.ReactNode }) {
  return (
    <div className="mt-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm leading-6 text-rose-800" role="alert">
      {children}
    </div>
  );
}
