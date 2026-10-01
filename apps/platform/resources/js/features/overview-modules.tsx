import {
  AlertTriangle,
  BadgeCheck,
  Banknote,
  BarChart3,
  BookOpen,
  Bus,
  CalendarCheck,
  GraduationCap,
  HeartHandshake,
  Library,
  MessageSquareText,
  PackageCheck,
  RefreshCcw,
  Rocket,
  ShieldCheck,
  Smartphone,
  Users,
  WalletCards,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useState, type ReactNode } from "react";

import {
  AcademicOperationsApiClient,
  type AcademicOperationsOverviewDocument,
} from "@contracts/academic-operations-client";
import {
  AdmissionsFinanceApiClient,
  type AdmissionsOverviewDocument,
  type FinanceOverviewDocument,
} from "@contracts/admissions-finance-client";
import {
  AnalyticsAiApiClient,
  type IntelligenceOverviewDocument,
} from "@contracts/analytics-ai-client";
import {
  LmsCommunicationsApiClient,
  type LearningOverviewDocument,
} from "@contracts/lms-communications-client";
import {
  MobileFoundationClient,
  type MobileOverviewDocument,
} from "@contracts/mobile-foundation-client";
import {
  OperationsApiClient,
  type OperationsOverviewDocument,
} from "@contracts/operations-client";
import {
  ReleaseReadinessClient,
  type ReleaseOverviewDocument,
} from "@contracts/release-readiness-client";
import {
  StudentCareApiClient,
  type StudentCareOverviewDocument,
} from "@contracts/student-care-client";
import {
  ErrorState,
  LoadingState,
  MetricCard,
  PageIntro,
  Panel,
  PermissionNotice,
  StatusPill,
} from "../components/school-ui";
import {
  academicScopedContext,
  can,
  canAny,
  scopedContext,
  type SchoolSession,
} from "../lib/school-session";

type LoadState<T> =
  | { status: "loading" }
  | { status: "ready"; data: T }
  | { status: "error"; message: string };

function useRemote<T>(loader: () => Promise<T>, key: string): [LoadState<T>, () => void] {
  const [nonce, setNonce] = useState(0);
  const [state, setState] = useState<LoadState<T>>({ status: "loading" });

  useEffect(() => {
    let live = true;
    setState({ status: "loading" });

    loader()
      .then((data) => live && setState({ status: "ready", data }))
      .catch((error: unknown) => {
        if (live) setState({ status: "error", message: errorMessage(error) });
      });

    return () => {
      live = false;
    };
  }, [loader, key, nonce]);

  return [state, () => setNonce((value) => value + 1)];
}

export function AcademicsModule({ session }: { session: SchoolSession }) {
  if (!session.academicSession) {
    return <AcademicSessionRequired title="Academics" />;
  }
  return <AcademicsOverview session={session} />;
}

function AcademicsOverview({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new AcademicOperationsApiClient(window.location.origin, academicScopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<AcademicOperationsOverviewDocument>(
    load,
    scopeKey(session),
  );

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Academic operations"
      eyebrow="Teaching & learning"
      description="Attendance, timetable, examinations and report readiness for the selected academic session."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Attendance registers" value={a.attendance.registers} icon={CalendarCheck} tone="brand" />
              <MetricCard label="Present" value={a.attendance.present} icon={Users} tone="success" />
              <MetricCard label="Open timetable conflicts" value={a.timetable.open_conflicts} icon={AlertTriangle} tone={a.timetable.open_conflicts ? "warning" : "neutral"} />
              <MetricCard label="Exams awaiting approval" value={a.exams.awaiting_approval} icon={GraduationCap} tone={a.exams.awaiting_approval ? "warning" : "neutral"} />
            </Metrics>
            <SummaryPanel
              title="Session control"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["As of", formatDate(a.as_of_date)],
                ["Pending substitutions", a.timetable.pending_substitutions],
                ["Published exams", a.exams.published],
                ["Reports ready", a.reports.ready],
                ["Reports queued / rendering", a.reports.queued_or_rendering],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function AdmissionsFinanceModule({ session }: { session: SchoolSession }) {
  if (!session.academicSession) {
    return <AcademicSessionRequired title="Admissions & finance" />;
  }
  return <AdmissionsFinanceOverview session={session} />;
}

function AdmissionsFinanceOverview({ session }: { session: SchoolSession }) {
  const admissionsAllowed = can(session, "admissions.applications.read");
  const financeAllowed = canAny(session, [
    "finance.family_accounts.read",
    "finance.operations.read",
    "sis.portal.self",
  ]);

  const client = useMemo(
    () => new AdmissionsFinanceApiClient(window.location.origin, academicScopedContext(session)),
    [session],
  );
  const load = useCallback(async () => {
    const [admissions, finance] = await Promise.all([
      admissionsAllowed ? client.getAdmissionsOverview() : Promise.resolve(null),
      financeAllowed ? client.getFinanceOverview() : Promise.resolve(null),
    ]);
    return { admissions, finance };
  }, [client, admissionsAllowed, financeAllowed]);
  const [state, retry] = useRemote<{
    admissions: AdmissionsOverviewDocument | null;
    finance: FinanceOverviewDocument | null;
  }>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Admissions & finance"
      eyebrow="Enrollment to family ledger"
      description="Application pipeline and family financial position within the current institution and campus scope."
      render={({ admissions, finance }) => {
        const admission = admissions?.data.attributes;
        const money = finance?.data.attributes;
        return (
          <>
            {!admission && !money && (
              <PermissionNotice>
                This role does not expose admissions or family-finance overview data in the active scope.
              </PermissionNotice>
            )}
            <Metrics>
              {admission && (
                <>
                  <MetricCard label="Applications" value={admission.total} icon={GraduationCap} tone="brand" />
                  <MetricCard label="Submitted · 7 days" value={admission.submitted_last_7_days} icon={CalendarCheck} tone="info" />
                  <MetricCard label="Decision ready" value={admission.decision_ready} icon={BadgeCheck} tone={admission.decision_ready ? "warning" : "success"} />
                </>
              )}
              {money && (
                <>
                  <MetricCard label="Family accounts" value={money.family_accounts} icon={WalletCards} tone="neutral" />
                  <MetricCard label="Open balance" value={formatMoney(session, money.open_minor)} icon={Banknote} tone={money.open_minor > 0 ? "warning" : "success"} />
                  <MetricCard label="Collected" value={formatMoney(session, money.collected_minor)} icon={Banknote} tone="success" />
                  <MetricCard label="Overdue documents" value={money.overdue_documents} icon={AlertTriangle} tone={money.overdue_documents ? "danger" : "neutral"} />
                </>
              )}
            </Metrics>
            {(admission || money) && (
              <SummaryPanel
                title="Operational snapshot"
                rows={[
                  ["Admissions role scope", admission ? titleCase(admission.role_scope) : "Not permitted"],
                  ["Finance role scope", money ? titleCase(money.role_scope) : "Not permitted"],
                  ["Invoices", money?.invoices ?? "—"],
                  ["Pending adjustments", money?.pending_adjustments ?? "—"],
                  ["Billed", money ? formatMoney(session, money.billed_minor) : "—"],
                ]}
              />
            )}
          </>
        );
      }}
    />
  );
}

export function LearningModule({ session }: { session: SchoolSession }) {
  if (!session.academicSession) return <AcademicSessionRequired title="LMS & communications" />;
  return <LearningOverview session={session} />;
}

function LearningOverview({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new LmsCommunicationsApiClient(window.location.origin, academicScopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getLearningOverview(), [client]);
  const [state, retry] = useRemote<LearningOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Learning & communications"
      eyebrow="LMS, live classes and outreach"
      description="Course delivery, assessment throughput, live sessions and governed communication activity."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Published courses" value={a.courses.published} hint={`${a.courses.total} total`} icon={BookOpen} tone="brand" />
              <MetricCard label="Active enrollments" value={a.enrollments.active} icon={Users} tone="success" />
              <MetricCard label="Submitted assessments" value={a.assessments.submitted} hint={`${a.assessments.graded} graded`} icon={BadgeCheck} tone="info" />
              <MetricCard label="Scheduled live classes" value={a.live_classes.scheduled} icon={CalendarCheck} tone="neutral" />
              <MetricCard label="Visible campaigns" value={a.communications.visible_campaigns} icon={MessageSquareText} tone="neutral" />
              <MetricCard label="Awaiting campaign decision" value={a.communications.awaiting_decision} icon={ShieldCheck} tone={a.communications.awaiting_decision ? "warning" : "success"} />
            </Metrics>
            <SummaryPanel
              title="Learning scope"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["Completed enrollments", a.enrollments.completed],
                ["Average progress", formatBasisPoints(a.enrollments.average_progress_basis_points)],
                ["Completed live classes", a.live_classes.completed],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function OperationsModule({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new OperationsApiClient(window.location.origin, scopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<OperationsOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="School operations"
      eyebrow="People, assets and services"
      description="Institution operations across HR, library, transport, hostel, inventory and front office."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Active employees" value={a.people.active_employees} icon={Users} tone="brand" />
              <MetricCard label="Pending leave" value={a.people.pending_leave} icon={CalendarCheck} tone={a.people.pending_leave ? "warning" : "neutral"} />
              <MetricCard label="Open library loans" value={a.library.loans_open} icon={Library} tone="info" />
              <MetricCard label="Active routes" value={a.transport.active_routes} icon={Bus} tone="neutral" />
              <MetricCard label="Inventory below reorder" value={a.inventory.below_reorder} icon={PackageCheck} tone={a.inventory.below_reorder ? "warning" : "success"} />
              <MetricCard label="Visitors on campus" value={a.front_office.on_campus} icon={ShieldCheck} tone="neutral" />
            </Metrics>
            <SummaryPanel
              title="Operations controls"
              rows={[
                ["Payroll in review", a.people.payroll_review],
                ["Library overdue", a.library.overdue],
                ["Assigned riders", a.transport.assigned_riders],
                ["Active hostel residents", a.hostel.active_residents],
                ["Requisitions for review", a.inventory.review_requisitions],
                ["Open service tickets", a.front_office.open_tickets],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function StudentCareModule({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new StudentCareApiClient(window.location.origin, scopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<StudentCareOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Family, safety & wellbeing"
      eyebrow="Student care"
      description="Minimum-disclosure family service, campus safety and learner wellbeing signals."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Open family requests" value={a.family.open_requests} icon={HeartHandshake} tone="brand" />
              <MetricCard label="Appointments due" value={a.family.appointments_due} icon={CalendarCheck} tone="info" />
              <MetricCard label="Active safety incidents" value={a.safety.active_incidents} icon={ShieldCheck} tone={a.safety.critical_incidents ? "danger" : "neutral"} />
              <MetricCard label="Critical incidents" value={a.safety.critical_incidents} icon={AlertTriangle} tone={a.safety.critical_incidents ? "danger" : "success"} />
              <MetricCard label="Clinic follow-ups" value={a.wellbeing.clinic_follow_ups} icon={HeartHandshake} tone="warning" />
              <MetricCard label="Active support plans" value={a.wellbeing.active_plans} icon={BadgeCheck} tone="success" />
            </Metrics>
            <SummaryPanel
              title="Privacy-aware care scope"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["Open complaints", a.family.open_complaints],
                ["Scheduled drills", a.safety.scheduled_drills],
                ["Behaviour review", a.wellbeing.behaviour_review],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function IntelligenceModule({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new AnalyticsAiApiClient(window.location.origin, scopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<IntelligenceOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Analytics, AI & extensions"
      eyebrow="Governed intelligence"
      description="Aggregate analytics, human-review queues, approved AI profiles and extension governance."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Published metrics" value={a.analytics.published_metrics} icon={BarChart3} tone="brand" />
              <MetricCard label="Stale snapshots" value={a.analytics.stale_snapshots} icon={RefreshCcw} tone={a.analytics.stale_snapshots ? "warning" : "success"} />
              <MetricCard label="Pending risk signals" value={a.human_review.pending_signals} icon={ShieldCheck} tone={a.human_review.pending_signals ? "warning" : "neutral"} />
              <MetricCard label="Approved AI profiles" value={a.ai.approved_profiles} icon={BadgeCheck} tone="info" />
              <MetricCard label="Open AI circuits" value={a.ai.open_circuits} icon={AlertTriangle} tone={a.ai.open_circuits ? "danger" : "success"} />
              <MetricCard label="Active extensions" value={a.extensions.active_installations} icon={PackageCheck} tone="success" />
            </Metrics>
            <SummaryPanel
              title="Governance snapshot"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["Current snapshots", a.analytics.current_snapshots],
                ["Monitored signals", a.human_review.monitored_signals],
                ["AI runs in window", a.ai.runs_in_window],
                ["Pending installations", a.extensions.pending_installations],
                ["Quarantined packages", a.extensions.quarantined_packages],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function MobileModule({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () => new MobileFoundationClient(window.location.origin, scopedContext(session)),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<MobileOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Mobile foundation"
      eyebrow="Device & sync control"
      description="Signed-in user device installations, sync state, delivery controls and verified mobile journeys."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Active installations" value={a.installations.active} icon={Smartphone} tone="brand" />
              <MetricCard label="Trusted devices" value={a.installations.trusted} icon={ShieldCheck} tone="success" />
              <MetricCard label="Conflicted commands" value={a.sync.conflicted_commands} icon={AlertTriangle} tone={a.sync.conflicted_commands ? "danger" : "success"} />
              <MetricCard label="Queued commands" value={a.sync.queued_commands} icon={RefreshCcw} tone="neutral" />
              <MetricCard label="Accepted journeys" value={a.journeys.accepted} icon={BadgeCheck} tone="info" />
              <MetricCard label="Runtime verified" value={a.journeys.runtime_verified} icon={BadgeCheck} tone="success" />
            </Metrics>
            <SummaryPanel
              title="Delivery state"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["Latest server sequence", a.sync.latest_server_sequence],
                ["Push subscriptions", a.delivery.active_push_subscriptions],
                ["Pending handoffs", a.delivery.pending_handoffs],
                ["Quarantined media", a.delivery.quarantined_media],
                ["Queued background jobs", a.delivery.queued_background_jobs],
              ]}
            />
          </>
        );
      }}
    />
  );
}

export function ReleaseModule({ session }: { session: SchoolSession }) {
  const client = useMemo(
    () =>
      new ReleaseReadinessClient(window.location.origin, {
        accessToken: session.accessToken,
        tenantId: session.context.tenant.id,
        institutionId: session.institution.id,
        campusId: session.campus.id,
      }),
    [session],
  );
  const load = useCallback(() => client.getOverview(), [client]);
  const [state, retry] = useRemote<ReleaseOverviewDocument>(load, scopeKey(session));

  return (
    <OverviewBoundary
      state={state}
      retry={retry}
      title="Release & cutover"
      eyebrow="Production governance"
      description="Migration, assurance, UAT and cutover evidence. This surface reports authoritative gates and never converts repository progress into production acceptance."
      render={(document) => {
        const a = document.data.attributes;
        return (
          <>
            <Metrics>
              <MetricCard label="Migration rehearsals" value={a.migration.rehearsals} icon={RefreshCcw} tone="brand" />
              <MetricCard label="Migration blockers" value={a.migration.blocking_items} icon={AlertTriangle} tone={a.migration.blocking_items ? "danger" : "success"} />
              <MetricCard label="Passed evidence runs" value={a.assurance.passed_evidence_runs} icon={BadgeCheck} tone="success" />
              <MetricCard label="Passed restore drills" value={a.assurance.passed_restore_drills} icon={ShieldCheck} tone="info" />
              <MetricCard label="UAT cohorts signed" value={`${a.uat.signed_cohorts} / ${a.uat.required_cohorts}`} icon={Users} tone={a.uat.signed_cohorts === a.uat.required_cohorts ? "success" : "warning"} />
              <MetricCard label="Approved candidates" value={a.cutover.approved_candidates} icon={Rocket} tone="brand" />
            </Metrics>
            <SummaryPanel
              title="Cutover truth"
              rows={[
                ["Role scope", titleCase(a.role_scope)],
                ["Blocking UAT defects", a.uat.blocking_defects],
                ["Cutover plans", a.cutover.plans],
                ["Go decisions", a.cutover.go_decisions],
                ["Candidates", a.cutover.candidates],
              ]}
              trailing={
                <div className="flex flex-wrap gap-2">
                  {Object.entries(a.runtime_gate).map(([gate, status]) => (
                    <StatusPill key={gate} tone={status === "passed" ? "success" : "warning"}>
                      {titleCase(gate)} · {titleCase(status)}
                    </StatusPill>
                  ))}
                </div>
              }
            />
          </>
        );
      }}
    />
  );
}

function OverviewBoundary<T>({
  state,
  retry,
  eyebrow,
  title,
  description,
  render,
}: {
  state: LoadState<T>;
  retry: () => void;
  eyebrow: string;
  title: string;
  description: string;
  render: (data: T) => ReactNode;
}) {
  return (
    <>
      <PageIntro
        eyebrow={eyebrow}
        title={title}
        description={description}
        actions={
          <button
            type="button"
            onClick={retry}
            className="inline-flex h-10 items-center gap-2 rounded-lg border border-border-default bg-white px-4 text-sm font-semibold text-text-secondary hover:bg-surface-subtle"
          >
            <RefreshCcw size={15} />
            Refresh
          </button>
        }
      />
      {state.status === "loading" && (
        <Panel><LoadingState /></Panel>
      )}
      {state.status === "error" && (
        <Panel><ErrorState message={state.message} onRetry={retry} /></Panel>
      )}
      {state.status === "ready" && render(state.data)}
    </>
  );
}

function Metrics({ children }: { children: ReactNode }) {
  return <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">{children}</div>;
}

function SummaryPanel({
  title,
  rows,
  trailing,
}: {
  title: string;
  rows: Array<[string, ReactNode]>;
  trailing?: ReactNode;
}) {
  return (
    <Panel title={title} className="mt-5">
      <div className="grid gap-px bg-border-default sm:grid-cols-2 xl:grid-cols-3">
        {rows.map(([label, value]) => (
          <div key={label} className="bg-surface-panel px-5 py-4">
            <p className="text-xs font-medium text-text-muted">{label}</p>
            <p className="mt-1.5 text-sm font-semibold text-text-primary">{value}</p>
          </div>
        ))}
      </div>
      {trailing && <div className="border-t border-border-default px-5 py-4">{trailing}</div>}
    </Panel>
  );
}

function AcademicSessionRequired({ title }: { title: string }) {
  return (
    <>
      <PageIntro
        eyebrow="Academic context required"
        title={title}
        description="Select an active academic session in the school scope before opening this workspace."
      />
      <PermissionNotice>
        No academic session is available for the selected campus. The frontend will not invent a session identifier or show rehearsal data.
      </PermissionNotice>
    </>
  );
}

function scopeKey(session: SchoolSession): string {
  return [
    session.context.tenant.id,
    session.institution.id,
    session.campus.id,
    session.academicSession?.id ?? "none",
  ].join(":");
}

function formatMoney(session: SchoolSession, minor: number): string {
  const locale = session.context.tenant.locale || "en-PK";
  const currency = session.context.tenant.currency || "PKR";
  return new Intl.NumberFormat(locale, {
    style: "currency",
    currency,
    maximumFractionDigits: 2,
  }).format(minor / 100);
}

function formatBasisPoints(value: number): string {
  return `${(value / 100).toFixed(1)}%`;
}

function formatDate(value: string): string {
  const date = new Date(`${value}T00:00:00Z`);
  return Number.isNaN(date.valueOf())
    ? value
    : new Intl.DateTimeFormat("en-PK", { day: "2-digit", month: "short", year: "numeric", timeZone: "UTC" }).format(date);
}

function titleCase(value: string): string {
  return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : "The School API returned an unexpected error.";
}
