"use client";

import {
  ArrowRight,
  BadgeCheck,
  BellRing,
  BookOpenCheck,
  Cable,
  CalendarClock,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  CirclePlay,
  ClipboardCheck,
  CloudCog,
  FileCheck2,
  FileQuestion,
  GraduationCap,
  Hash,
  LockKeyhole,
  LoaderCircle,
  MessageCircleMore,
  MessageSquareText,
  MonitorPlay,
  Radio,
  RefreshCcw,
  Send,
  ShieldCheck,
  Sparkles,
  UsersRound,
  Video,
  Workflow,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  CommunicationCampaignViewDocument,
  LearningAssessmentViewDocument,
  LearningCourseListDocument,
  LearningGradebookViewDocument,
  LearningOverviewDocument,
  LiveClassViewDocument,
} from "../packages/api-contracts/generated/typescript/lms-communications-client";
import type { ConnectedLearningRuntime, LearningRuntimeCredentials } from "./lms-communications-runtime";
import { connectLearningRuntime } from "./lms-communications-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type LearningTab = "command" | "courses" | "assessments" | "gradebook" | "live" | "communications" | "extensions";
type CourseState = "Draft" | "Review ready" | "Published";
type SubmissionState = "Submitted" | "Graded" | "Published";
type RuntimeState = { loading: boolean; error: string };

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const tabForModule: Record<string, LearningTab> = {
  lms: "command",
  "live-classes": "live",
  communications: "communications",
};

const courseSeed: Array<{
  id: string;
  code: string;
  title: string;
  grade: string;
  teacher: string;
  sections: number;
  items: number;
  enrolled: number;
  progress: number;
  state: CourseState;
}> = [
  { id: "course-01", code: "PHY-9-MOTION", title: "Physics · Motion & Force", grade: "Grade 9", teacher: "Ayesha Iqbal", sections: 6, items: 24, enrolled: 38, progress: 74, state: "Published" },
  { id: "course-02", code: "ENG-8-WRITE", title: "English · Creative Writing", grade: "Grade 8", teacher: "Usman Tariq", sections: 5, items: 18, enrolled: 42, progress: 68, state: "Review ready" },
  { id: "course-03", code: "MAT-10-ALG", title: "Mathematics · Algebra II", grade: "Grade 10", teacher: "Fatima Noor", sections: 7, items: 31, enrolled: 36, progress: 81, state: "Published" },
  { id: "course-04", code: "SCI-6-LIFE", title: "General Science · Living Systems", grade: "Grade 6", teacher: "Hamza Ali", sections: 4, items: 16, enrolled: 45, progress: 0, state: "Draft" },
];

const submissionSeed: Array<{
  id: string;
  learner: string;
  activity: string;
  course: string;
  attempt: number;
  checksum: string;
  score: number | null;
  state: SubmissionState;
}> = [
  { id: "SUB-2418", learner: "Maryam Noor", activity: "Motion investigation", course: "Physics · Grade 9", attempt: 1, checksum: "8f3a…10cc", score: null, state: "Submitted" },
  { id: "SUB-2417", learner: "Ahmed Raza", activity: "Character perspective", course: "English · Grade 8", attempt: 2, checksum: "b171…2d8f", score: 8700, state: "Graded" },
  { id: "SUB-2416", learner: "Hafsa Iqbal", activity: "Quadratic functions", course: "Mathematics · Grade 10", attempt: 1, checksum: "2c8e…11a4", score: 9400, state: "Published" },
  { id: "SUB-2415", learner: "Areeba Zahid", activity: "Force diagram quiz", course: "Physics · Grade 9", attempt: 1, checksum: "09db…47e2", score: 8200, state: "Graded" },
];

const sessions = [
  { id: "LIVE-182", time: "10:30–11:15", title: "Physics revision · Motion", audience: "Grade 9 · 38 learners", provider: "Zoom", attendance: "34 / 38", status: "Starting soon", tone: "violet" },
  { id: "LIVE-183", time: "12:00–12:45", title: "Creative writing workshop", audience: "Grade 8 · 42 learners", provider: "Google Meet", attendance: "—", status: "Scheduled", tone: "blue" },
  { id: "LIVE-179", time: "08:30–09:15", title: "Algebra problem clinic", audience: "Grade 10 · 36 learners", provider: "BigBlueButton", attendance: "32 / 36", status: "Evidence ready", tone: "green" },
];

function LearnStatus({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`learn-status learn-${tone}`}>{children}</span>;
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function LearningRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedLearningRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<LearningRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "", academicSessionId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;
  const update = (key: keyof LearningRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectLearningRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect learning operations." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect LMS and communications runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><Cable size={20} /></span><div><strong>Connect LMS & communications</strong><small>Credentials and token stay only in memory and go directly to your Laravel API.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
        <label className="wide"><span>Academic session UUID</span><input required value={credentials.academicSessionId} onChange={(event) => update("academicSessionId", event.target.value)} /></label>
      </div>
      <div className="sis-form-notice"><LockKeyhole size={16} /><span>No credential or access token is written to local storage, session storage, source files or the hosted review record.</span></div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button disabled={state.loading}>{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect authorized role</button></div>
    </form>
  </div>;
}

function ConnectedLearningCommand({ overview, onTab }: { overview: LearningOverviewDocument; onTab: (tab: LearningTab) => void }) {
  const data = overview.data.attributes;
  const progress = Math.round(data.enrollments.average_progress_basis_points / 100);
  return <div className="learn-stack">
    <section className="learn-kpis">
      {[
        [BookOpenCheck, "Visible courses", data.courses.total, `${data.courses.published} published`, "violet"],
        [UsersRound, "Active enrollments", data.enrollments.active, `${data.enrollments.completed} completed`, "blue"],
        [ClipboardCheck, "Need grading", data.assessments.submitted, `${data.assessments.graded} graded`, "amber"],
        [Video, "Live schedule", data.live_classes.scheduled, `${data.live_classes.completed} completed`, "green"],
      ].map(([Icon, label, value, detail, tone]) => {
        const IconComponent = Icon as typeof BookOpenCheck;
        return <article className="panel" key={String(label)}><span className={String(tone)}><IconComponent size={19} /></span><div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div></article>;
      })}
    </section>
    <section className="learn-command-grid">
      <article className="panel learn-progress-card"><header><div><small>{data.role_scope.toUpperCase()} ROLE VIEW</small><h2>Connected learning progress</h2><p>Only records authorized for this account are included.</p></div><LearnStatus tone="green">API connected</LearnStatus></header><div className="learn-progress-visual"><div className="learn-ring"><span><strong>{progress}%</strong><small>progress</small></span></div><div><span className="learn-progress-row"><span><small>Course completion</small><strong>{progress}%</strong></span><i><b className="violet" style={{ width: `${progress}%` }} /></i></span><span className="learn-progress-row"><span><small>Visible campaigns</small><strong>{data.communications.visible_campaigns}</strong></span><i><b className="green" style={{ width: `${Math.min(100, data.communications.visible_campaigns * 8)}%` }} /></i></span></div></div><button onClick={() => onTab("courses")}>Open authorized courses <ArrowRight size={14} /></button></article>
      <article className="panel learn-action-queue"><header><div><h2>Role-scoped work queue</h2><p>Connected counts never fall back to sample records</p></div><Workflow size={19} /></header>{[
        [FileCheck2, `${data.assessments.submitted} submissions await action`, "Versioned grading evidence", "assessments", "amber"],
        [CalendarClock, `${data.live_classes.scheduled} live sessions visible`, "No raw meeting IDs disclosed", "live", "blue"],
        [BellRing, `${data.communications.awaiting_decision} campaigns await decision`, "Recipient destinations remain hidden", "communications", "green"],
      ].map(([Icon, label, detail, target, tone]) => { const IconComponent = Icon as typeof FileCheck2; return <button key={String(label)} onClick={() => onTab(target as LearningTab)}><span className={String(tone)}><IconComponent size={17} /></span><span><strong>{String(label)}</strong><small>{String(detail)}</small></span><ChevronRight size={15} /></button>; })}</article>
    </section>
  </div>;
}

function ConnectedCourses({ document, runtime, onRefresh }: { document: LearningCourseListDocument; runtime: ConnectedLearningRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const canPublish = Boolean(document.data[0]?.attributes.role_scope && document.data.length) && document.data.some(() => true);
  const publish = async (courseId: string) => {
    setState({ loading: true, error: "" });
    try { await runtime.client.publishLmsCourse(courseId); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Course publication failed." }); }
  };
  return <div className="learn-stack"><section className="panel learn-course-studio"><div className="learn-section-heading"><div><small>CONNECTED COURSE CATALOG</small><h2>Authorized courses</h2><p>Student and guardian views contain published enrolled courses only; teacher views contain assigned courses only.</p></div><LearnStatus tone="green">{document.meta.total} visible</LearnStatus></div>{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<div className="learn-course-grid">{document.data.map(({ id, attributes }) => { const items = attributes.sections.reduce((total, section) => total + section.items.length, 0); const progress = Math.round(attributes.average_progress_basis_points / 100); return <article key={id}><header><span><BookOpenCheck size={19} /></span><LearnStatus tone={attributes.status === "published" ? "green" : "amber"}>{titleCase(attributes.status)}</LearnStatus></header><small>{attributes.code} · VERSION {attributes.version}</small><h3>{attributes.title}</h3><p>{attributes.subject_name ?? "General learning"} · {attributes.teacher_name ?? titleCase(attributes.role_scope)}</p><div><span><strong>{attributes.sections.length}</strong><small>sections</small></span><span><strong>{items}</strong><small>items</small></span><span><strong>{attributes.enrollment_count}</strong><small>learners</small></span></div><span className="learn-course-progress"><span><small>Average progress</small><strong>{progress}%</strong></span><i><b style={{ width: `${progress}%` }} /></i></span>{attributes.status !== "published" ? <button disabled={!canPublish || state.loading} onClick={() => publish(id)}>Publish as authorized checker <ChevronRight size={14} /></button> : <button className="secondary" disabled>Published curriculum <Check size={14} /></button>}</article>; })}{document.data.length === 0 && <div className="fin-empty-state"><BookOpenCheck size={22} /><strong>No courses visible</strong><small>This authorized role has no course enrollment or assignment in the selected session.</small></div>}</div></section></div>;
}

function ConnectedAssessments({ document, runtime, onRefresh }: { document: LearningAssessmentViewDocument; runtime: ConnectedLearningRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const assignments = new Map(document.data.attributes.assignments.map((item) => [item.id, item]));
  const canGrade = Boolean(document.data.attributes.capabilities.grade_submission);
  const grade = async (submission: LearningAssessmentViewDocument["data"]["attributes"]["submissions"][number]) => {
    setState({ loading: true, error: "" });
    try { await runtime.client.gradeLmsSubmission(submission.id, { score_basis_points: submission.score_basis_points ?? 8800, grading_version: submission.grading_version, publish: submission.status === "graded" }); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Submission grading failed." }); }
  };
  return <div className="learn-stack"><section className="learn-assessment-grid"><article className="panel learn-submission-queue"><div className="learn-section-heading"><div><small>ROLE-SCOPED ASSESSMENTS</small><h2>Assignments & grading</h2><p>Students and guardians see linked attempts only; teachers see assigned-course work.</p></div><LearnStatus tone={document.data.attributes.submissions.some((item) => item.status === "submitted") ? "amber" : "green"}>{document.data.attributes.submissions.length} visible</LearnStatus></div>{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<div className="learn-table-head"><span>Learner / activity</span><span>Evidence</span><span>Score</span><span>Status</span><span>Action</span></div>{document.data.attributes.submissions.map((item) => { const assignment = assignments.get(item.lms_assignment_id); return <div className="learn-submission-row" key={item.id}><span><strong>{item.student_name}</strong><small>{assignment?.title ?? "Assignment"} · {assignment?.course_title ?? "Course"}</small></span><span><strong>Attempt {item.attempt_number}</strong><small><Hash size={11} /> {item.artifact_checksum ? `${item.artifact_checksum.slice(0, 8)}…` : "No artifact"}</small></span><span><strong>{item.score_basis_points === null ? "—" : `${Math.round(item.score_basis_points / 100)}%`}</strong><small>version {item.grading_version}</small></span><LearnStatus tone={item.status === "published" ? "green" : item.status === "graded" ? "blue" : "amber"}>{titleCase(item.status)}</LearnStatus><button disabled={!canGrade || item.status === "published" || state.loading} onClick={() => grade(item)}>{canGrade ? (item.status === "graded" ? "Publish" : "Grade") : "Read only"} <ChevronRight size={13} /></button></div>; })}{document.data.attributes.submissions.length === 0 && <div className="fin-empty-state"><ClipboardCheck size={22} /><strong>No submissions visible</strong><small>No linked learner attempt or assigned-course grading item is available.</small></div>}</article><aside className="learn-assessment-side"><article className="panel"><div className="learn-section-heading"><div><h2>Quiz attempts</h2><p>{document.data.attributes.quizzes.length} quizzes · {document.data.attributes.quiz_attempts.length} attempts</p></div><FileQuestion size={18} /></div>{document.data.attributes.quiz_attempts.slice(0, 5).map((attempt) => <span key={attempt.id}><CheckCircle2 size={14} /><span><small>{attempt.student_name} · Attempt {attempt.attempt_number}</small><strong>{attempt.score_basis_points === null ? titleCase(attempt.status) : `${Math.round(attempt.score_basis_points / 100)}%`}</strong></span></span>)}</article></aside></section></div>;
}

function ConnectedGradebook({ document }: { document: LearningGradebookViewDocument }) {
  return <div className="learn-stack"><section className="panel learn-gradebook"><div className="learn-section-heading"><div><small>CONNECTED GRADEBOOK EVIDENCE</small><h2>{titleCase(document.data.attributes.role_scope)} gradebook</h2><p>Only authorized learner-course entries are returned; publication remains version governed.</p></div><LearnStatus tone="green">{document.data.attributes.entries.length} entries</LearnStatus></div><div className="learn-grade-head"><span>Learner</span><span>Source</span><span>Version</span><span>Status</span><span>Course grade</span><span>Sync</span></div>{document.data.attributes.entries.map((entry) => { const score = Math.round(entry.score_basis_points / 100); return <div className="learn-grade-row" key={entry.id}><span><i>{entry.student_name.split(" ").map((part) => part[0]).join("").slice(0, 2)}</i><strong>{entry.student_name}</strong></span><span>{titleCase(entry.source_type)}</span><span>{entry.grading_version}</span><span>{titleCase(entry.status)}</span><span><strong>{score}%</strong><i><b style={{ width: `${score}%` }} /></i></span><LearnStatus tone={entry.status === "published" ? "green" : "blue"}>{entry.status === "published" ? "Published" : "LMS only"}</LearnStatus></div>; })}{document.data.attributes.entries.length === 0 && <div className="fin-empty-state"><BadgeCheck size={22} /><strong>No gradebook entries visible</strong><small>Published or draft evidence will appear only inside the authorized learner/course scope.</small></div>}<footer><ShieldCheck size={14} /> Raw artifacts and unrelated learners are excluded from this response.</footer></section></div>;
}

function ConnectedLiveClasses({ document }: { document: LiveClassViewDocument }) {
  return <div className="learn-stack"><section className="learn-live-grid"><article className="panel learn-session-list"><div className="learn-section-heading"><div><small>CONNECTED LIVE SCHEDULE</small><h2>Authorized sessions</h2><p>Meeting secrets and raw provider identifiers are never returned.</p></div><LearnStatus tone="green">{document.data.attributes.sessions.length} visible</LearnStatus></div>{document.data.attributes.sessions.map((session) => <span key={session.id}><i><CirclePlay size={18} /></i><span><small>{new Date(session.starts_at).toLocaleString("en-PK", { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" })} · {titleCase(session.provider)}</small><strong>{session.title}</strong><em>{session.course_title ?? session.section_name ?? titleCase(session.join_policy)}</em></span><span><small>Join events</small><strong>{session.attendance.joined_events}</strong></span><LearnStatus tone={session.status === "completed" ? "green" : "blue"}>{titleCase(session.status)}</LearnStatus><button disabled aria-label="Provider link withheld"><LockKeyhole size={14} /></button></span>)}{document.data.attributes.sessions.length === 0 && <div className="fin-empty-state"><Video size={22} /><strong>No live classes visible</strong><small>No enrolled, linked or teacher-assigned session exists in this scope.</small></div>}</article><aside className="learn-live-proof"><article className="panel learn-recording-policy"><ShieldCheck size={18} /><span><strong>Minimum disclosure</strong><small>Provider secrets, meeting IDs, join links, participant hashes and recordings remain outside this read model.</small></span></article></aside></section></div>;
}

function ConnectedCommunications({ document, runtime, onRefresh }: { document: CommunicationCampaignViewDocument; runtime: ConnectedLearningRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const canApprove = Boolean(document.data.attributes.capabilities.approve_campaign);
  const decide = async (id: string) => { setState({ loading: true, error: "" }); try { await runtime.client.decideCommunicationCampaign(id, "approved"); await onRefresh(); setState(emptyRuntimeState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Campaign approval failed." }); } };
  return <div className="learn-stack"><section className="learn-communications-grid"><article className="panel learn-campaign-studio"><div className="learn-section-heading"><div><small>CONNECTED CAMPAIGN INBOX</small><h2>{titleCase(document.data.attributes.role_scope)} communications</h2><p>Only campaigns addressed to this role are visible; destinations and provider IDs stay hashed and hidden.</p></div><LearnStatus tone="green">{document.data.attributes.campaigns.length} visible</LearnStatus></div>{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}{document.data.attributes.campaigns.map((campaign) => <div className="learn-campaign-preview" key={campaign.id}><span><MessageSquareText size={22} /></span><div><small>{titleCase(campaign.kind)} · {campaign.channels.map(titleCase).join(" · ")}</small><h3>{campaign.name}</h3><p>Template {campaign.template_key} · {titleCase(campaign.consent_basis)} · {campaign.delivery_summary.reduce((sum, item) => sum + item.count, 0)} scoped deliveries</p></div><LearnStatus tone={campaign.status === "approved" || campaign.status === "scheduled" ? "green" : "amber"}>{titleCase(campaign.status)}</LearnStatus>{campaign.status === "draft" && <button disabled={!canApprove || state.loading} onClick={() => decide(campaign.id)}>{canApprove ? "Approve" : "Read only"}</button>}</div>)}{document.data.attributes.campaigns.length === 0 && <div className="fin-empty-state"><BellRing size={22} /><strong>No campaigns visible</strong><small>No delivery is addressed to this learner, guardian or teacher account.</small></div>}</article><aside className="learn-channel-side"><article className="panel"><div className="learn-section-heading"><div><h2>Delivery evidence</h2><p>Aggregate receipts only</p></div><Send size={18} /></div>{document.data.attributes.campaigns.flatMap((campaign) => campaign.delivery_summary).slice(0, 8).map((item, index) => <span key={`${item.channel}-${item.status}-${index}`}><i className={item.status === "failed" ? "amber" : "green"} /><span><strong>{titleCase(item.channel)}</strong><small>{titleCase(item.status)}</small></span><em>{item.count}</em></span>)}</article></aside></section></div>;
}

function ConnectedUnavailable({ state, onConnect }: { state: RuntimeState; onConnect: () => void }) {
  return <div className="fin-empty-state panel"><ShieldCheck size={24} /><strong>{state.loading ? "Loading authorized learning view…" : "This role cannot open this view"}</strong><small>{state.error || "The API withheld this section. No rehearsal records were substituted."}</small><button onClick={onConnect}>{state.loading ? <LoaderCircle className="spin" size={15} /> : <Cable size={15} />} Change authorized role</button></div>;
}

function LearningCommand({ onTab }: { onTab: (tab: LearningTab) => void }) {
  return (
    <div className="learn-stack">
      <section className="learn-kpis">
        {[
          [BookOpenCheck, "Active courses", "84", "12 published this term", "violet"],
          [UsersRound, "Enrollments", "2,968", "96.4% active", "blue"],
          [ClipboardCheck, "Need grading", "143", "27 due today", "amber"],
          [Video, "Live today", "18", "6 currently active", "green"],
        ].map(([Icon, label, value, detail, tone]) => {
          const IconComponent = Icon as typeof BookOpenCheck;
          return (
            <article className="panel" key={String(label)}>
              <span className={String(tone)}><IconComponent size={19} /></span>
              <div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div>
            </article>
          );
        })}
      </section>

      <section className="learn-command-grid">
        <article className="panel learn-progress-card">
          <header><div><small>LEARNING HEALTH · TERM I</small><h2>Course engagement</h2><p>Completion and activity evidence across published cohorts</p></div><LearnStatus tone="green">Healthy</LearnStatus></header>
          <div className="learn-progress-visual">
            <div className="learn-ring"><span><strong>71%</strong><small>completion</small></span></div>
            <div>
              {[
                ["Content reached", 89, "violet"],
                ["Assignments on time", 76, "blue"],
                ["Quiz mastery", 68, "green"],
                ["Live participation", 84, "amber"],
              ].map(([label, value, tone]) => (
                <span className="learn-progress-row" key={String(label)}>
                  <span><small>{String(label)}</small><strong>{String(value)}%</strong></span>
                  <i><b className={String(tone)} style={{ width: `${value}%` }} /></i>
                </span>
              ))}
            </div>
          </div>
          <button onClick={() => onTab("courses")}>Open course studio <ArrowRight size={14} /></button>
        </article>

        <article className="panel learn-live-now">
          <header><div><small>LIVE NOW</small><h2>Grade 9 Physics revision</h2><p>Zoom · Motion and force · 34 present</p></div><span><Radio size={18} /> Live</span></header>
          <div className="learn-live-stage">
            <span><MonitorPlay size={31} /></span>
            <div><strong>38 invited</strong><small>89% verified attendance</small></div>
            <div><strong>41 min</strong><small>provider event window</small></div>
          </div>
          <div className="learn-avatar-row"><span>MN</span><span>AR</span><span>HI</span><span>AZ</span><span>+30</span></div>
          <button onClick={() => onTab("live")}>Open live control <ArrowRight size={14} /></button>
        </article>

        <article className="panel learn-action-queue">
          <header><div><h2>Learning operations queue</h2><p>Evidence-backed work requiring action</p></div><Workflow size={19} /></header>
          {[
            [FileCheck2, "32 submissions await grading", "Physics · Motion investigation", "Grade", "assessments", "amber"],
            [BookOpenCheck, "English course ready to publish", "Different author and publisher required", "Publish", "courses", "violet"],
            [CalendarClock, "2 live sessions need provider check", "Credentials referenced, never stored", "Review", "live", "blue"],
            [BellRing, "Course update campaign needs approval", "WhatsApp + push · 76 recipients", "Approve", "communications", "green"],
          ].map(([Icon, title, detail, action, target, tone]) => {
            const IconComponent = Icon as typeof FileCheck2;
            return (
              <button key={String(title)} onClick={() => onTab(target as LearningTab)}>
                <span className={String(tone)}><IconComponent size={17} /></span>
                <span><strong>{String(title)}</strong><small>{String(detail)}</small></span>
                <LearnStatus tone={String(tone)}>{String(action)}</LearnStatus>
                <ChevronRight size={15} />
              </button>
            );
          })}
        </article>
      </section>
    </div>
  );
}

function CourseStudio() {
  const [courses, setCourses] = useState(courseSeed);
  const [enrolled, setEnrolled] = useState(false);

  const advance = (id: string) => {
    setCourses((current) => current.map((course) => {
      if (course.id !== id) return course;
      return {
        ...course,
        state: course.state === "Draft" ? "Review ready" : "Published",
        enrolled: course.state === "Review ready" ? Math.max(course.enrolled, 42) : course.enrolled,
      };
    }));
  };

  return (
    <div className="learn-stack">
      <section className="panel learn-course-studio">
        <div className="learn-section-heading">
          <div><small>VERSIONED CONTENT GRAPH</small><h2>Versioned course studio</h2><p>Ordered sections, checksum-bound learning items, release policy and separate publication authority.</p></div>
          <button><Sparkles size={15} /> New course draft</button>
        </div>
        <div className="learn-course-grid">
          {courses.map((course) => (
            <article key={course.id}>
              <header>
                <span><BookOpenCheck size={19} /></span>
                <LearnStatus tone={course.state === "Published" ? "green" : course.state === "Review ready" ? "amber" : "violet"}>{course.state}</LearnStatus>
              </header>
              <small>{course.code} · VERSION 1</small>
              <h3>{course.title}</h3>
              <p>{course.grade} · {course.teacher}</p>
              <div><span><strong>{course.sections}</strong><small>sections</small></span><span><strong>{course.items}</strong><small>items</small></span><span><strong>{course.enrolled}</strong><small>learners</small></span></div>
              <span className="learn-course-progress"><span><small>Average progress</small><strong>{course.progress}%</strong></span><i><b style={{ width: `${course.progress}%` }} /></i></span>
              {course.state !== "Published" ? (
                <button onClick={() => advance(course.id)}>
                  {course.state === "Draft" ? "Send for review" : "Publish as checker"} <ChevronRight size={14} />
                </button>
              ) : <button className="secondary">Open curriculum <ChevronRight size={14} /></button>}
            </article>
          ))}
        </div>
      </section>

      <section className="learn-course-bottom">
        <article className="panel learn-curriculum">
          <div className="learn-section-heading"><div><h2>Physics · Motion & Force</h2><p>6 sections · 24 checksum-bound items</p></div><LearnStatus tone="green">Published v1</LearnStatus></div>
          {[
            ["01", "Motion fundamentals", "Video · reading · diagnostic quiz", "Released"],
            ["02", "Velocity and acceleration", "Interactive · worked examples · quiz", "Released"],
            ["03", "Forces and free-body diagrams", "Video · worksheet · assignment", "Released"],
            ["04", "Momentum", "Reading · simulation · reflection", "29 Jul"],
          ].map(([order, title, items, release]) => (
            <span key={order}><i>{order}</i><span><strong>{title}</strong><small>{items}</small></span><LearnStatus tone={release === "Released" ? "green" : "blue"}>{release}</LearnStatus></span>
          ))}
        </article>
        <article className="panel learn-enrollment-card">
          <div className="learn-section-heading"><div><h2>Cohort enrollment</h2><p>Idempotent learner-course identity</p></div><UsersRound size={18} /></div>
          <span><small>Target</small><strong>Grade 9 · Section A</strong></span>
          <span><small>Eligible learners</small><strong>38 active students</strong></span>
          <span><small>Enrollment key</small><strong>PHY9-2026-SECTION-A</strong></span>
          <span><small>Duplicates</small><strong>0 · replay safe</strong></span>
          <button disabled={enrolled} onClick={() => setEnrolled(true)}>{enrolled ? <><Check size={14} /> Cohort enrolled</> : <>Enroll published course <ChevronRight size={14} /></>}</button>
        </article>
      </section>
    </div>
  );
}

function AssessmentsWorkspace() {
  const [items, setItems] = useState(submissionSeed);
  const grade = (id: string) => {
    setItems((current) => current.map((item) => {
      if (item.id !== id) return item;
      if (item.state === "Submitted") return { ...item, state: "Graded", score: 8800 };
      if (item.state === "Graded") return { ...item, state: "Published" };
      return item;
    }));
  };

  return (
    <div className="learn-stack">
      <section className="learn-assessment-grid">
        <article className="panel learn-submission-queue">
          <div className="learn-section-heading"><div><small>ATTEMPT-SAFE ASSESSMENT</small><h2>Assessment & grading queue</h2><p>Assignment artifacts and quiz responses retain identity, checksum and grading version.</p></div><LearnStatus tone="amber">143 pending</LearnStatus></div>
          <div className="learn-table-head"><span>Learner / activity</span><span>Evidence</span><span>Score</span><span>Status</span><span>Action</span></div>
          {items.map((item) => (
            <div className="learn-submission-row" key={item.id}>
              <span><strong>{item.learner}</strong><small>{item.activity} · {item.course}</small></span>
              <span><strong>Attempt {item.attempt}</strong><small><Hash size={11} /> {item.checksum}</small></span>
              <span><strong>{item.score === null ? "—" : `${(item.score / 100).toFixed(0)}%`}</strong><small>basis points</small></span>
              <LearnStatus tone={item.state === "Published" ? "green" : item.state === "Graded" ? "blue" : "amber"}>{item.state}</LearnStatus>
              <button disabled={item.state === "Published"} onClick={() => grade(item.id)}>{item.state === "Submitted" ? "Grade" : item.state === "Graded" ? "Publish" : "Synced"} <ChevronRight size={13} /></button>
            </div>
          ))}
        </article>
        <aside className="learn-assessment-side">
          <article className="panel">
            <div className="learn-section-heading"><div><h2>Quiz controls</h2><p>Motion diagnostic · 10 questions</p></div><FileQuestion size={18} /></div>
            {[
              ["Question snapshot", "Checksum locked"],
              ["Attempts", "1 of 2 allowed"],
              ["Randomization", "Question + option order"],
              ["Score rule", "70% mastery"],
              ["Offline replay", "Idempotency required"],
            ].map(([label, value]) => <span key={label}><CheckCircle2 size={14} /><span><small>{label}</small><strong>{value}</strong></span></span>)}
            <button>Open question evidence <ChevronRight size={14} /></button>
          </article>
          <article className="panel learn-rubric-card">
            <span><BadgeCheck size={18} /></span>
            <div><small>RUBRIC VERSION 3</small><h3>Human-approved grading</h3><p>AI may suggest rubric evidence; only an authorized teacher records or publishes a score.</p></div>
          </article>
        </aside>
      </section>
    </div>
  );
}

function GradebookWorkspace() {
  const [synced, setSynced] = useState(false);
  return (
    <div className="learn-stack">
      <section className="panel learn-gradebook">
        <div className="learn-section-heading"><div><small>ACADEMIC SYNC BOUNDARY</small><h2>Course gradebook</h2><p>Versioned LMS evidence remains separate until an authorized publication enters Academic Operations.</p></div><button disabled={synced} onClick={() => setSynced(true)}>{synced ? <><Check size={14} /> Sync evidence ready</> : <><RefreshCcw size={14} /> Prepare gradebook sync</>}</button></div>
        <div className="learn-grade-head"><span>Learner</span><span>Assignment</span><span>Quiz</span><span>Live</span><span>Course grade</span><span>Sync</span></div>
        {[
          ["Maryam Noor", 88, 91, 95, 90, "Ready"],
          ["Ahmed Raza", 87, 76, 84, 82, "Ready"],
          ["Hafsa Iqbal", 94, 92, 89, 93, "Published"],
          ["Areeba Zahid", 82, 88, 91, 86, "Review"],
          ["Usman Ali", 71, 69, 76, 71, "Review"],
        ].map(([name, assignment, quiz, live, overall, status]) => (
          <div className="learn-grade-row" key={String(name)}>
            <span><i>{String(name).split(" ").map((part) => part[0]).join("")}</i><strong>{String(name)}</strong></span>
            <span>{String(assignment)}%</span><span>{String(quiz)}%</span><span>{String(live)}%</span>
            <span><strong>{String(overall)}%</strong><i><b style={{ width: `${overall}%` }} /></i></span>
            <LearnStatus tone={status === "Published" ? "green" : status === "Ready" ? "blue" : "amber"}>{String(status)}</LearnStatus>
          </div>
        ))}
        <footer><ShieldCheck size={14} /> Score fields are integer basis points. Published Academic Operations results remain maker-checker governed.</footer>
      </section>
    </div>
  );
}

function LiveClassWorkspace() {
  const [scheduled, setScheduled] = useState(false);
  const [attendanceReady, setAttendanceReady] = useState(false);
  return (
    <div className="learn-stack">
      <section className="panel learn-provider-panel">
        <div className="learn-section-heading"><div><small>SECRET-REFERENCE PROVIDERS</small><h2>Live provider control</h2><p>Each provider has explicit capabilities, isolated credentials and replay-safe event ingestion.</p></div><LearnStatus tone="blue">3 adapters</LearnStatus></div>
        <div className="learn-provider-grid">
          {[
            ["Zoom", "OAuth server-to-server", "Meetings · recordings · webhooks", "Verified", "green"],
            ["Google Meet", "Workspace conference API", "Meetings · attendance reports", "Binding needed", "amber"],
            ["BigBlueButton", "Signed checksum adapter", "Rooms · recordings · analytics", "Ready", "blue"],
          ].map(([provider, auth, capabilities, status, tone]) => (
            <article key={provider}><span><CloudCog size={18} /></span><div><strong>{provider}</strong><small>{auth}</small><em>{capabilities}</em></div><LearnStatus tone={tone}>{status}</LearnStatus></article>
          ))}
        </div>
        <footer><LockKeyhole size={14} /> Provider secrets never enter application tables; only secret references and verification evidence are stored.</footer>
      </section>
      <section className="learn-live-grid">
        <article className="panel learn-session-list">
          <div className="learn-section-heading"><div><h2>Today&apos;s sessions</h2><p>Timezone-safe schedule · audience conflict checks</p></div><button onClick={() => setScheduled(true)}>{scheduled ? <><Check size={14} /> Session staged</> : <>Schedule live class <CalendarClock size={14} /></>}</button></div>
          {sessions.map((session) => (
            <span key={session.id}>
              <i><CirclePlay size={18} /></i>
              <span><small>{session.time} · {session.provider}</small><strong>{session.title}</strong><em>{session.audience}</em></span>
              <span><small>Attendance</small><strong>{session.attendance}</strong></span>
              <LearnStatus tone={session.tone}>{session.status}</LearnStatus>
              <button><ChevronRight size={15} /></button>
            </span>
          ))}
        </article>
        <aside className="learn-live-proof">
          <article className="panel">
            <div className="learn-section-heading"><div><h2>Attendance evidence</h2><p>Provider join/leave events</p></div><Radio size={18} /></div>
            <div className="learn-attendance-number"><strong>89%</strong><small>34 of 38 verified</small></div>
            {[
              ["Matched student", "34"],
              ["Guest review", "1"],
              ["Duplicate events", "0"],
              ["Payload checksums", "72 / 72"],
            ].map(([label, value]) => <span key={label}><small>{label}</small><strong>{value}</strong></span>)}
            <button disabled={attendanceReady} onClick={() => setAttendanceReady(true)}>{attendanceReady ? "Academic attendance link ready" : "Reconcile event evidence"} <ChevronRight size={14} /></button>
          </article>
          <article className="panel learn-recording-policy"><ShieldCheck size={18} /><span><strong>Recording policy</strong><small>Enrolled learners only · expires after 14 days · publication approval required.</small></span></article>
        </aside>
      </section>
    </div>
  );
}

function CommunicationsWorkspace() {
  const [campaignState, setCampaignState] = useState<"Draft" | "Scheduled">("Draft");
  const [emergencyState, setEmergencyState] = useState<"Ready" | "Acknowledged">("Ready");
  return (
    <div className="learn-stack">
      <section className="learn-communications-grid">
        <article className="panel learn-campaign-studio">
          <div className="learn-section-heading"><div><small>AUDIENCE + CONSENT + QUIET HOURS</small><h2>Consent-aware communication</h2><p>One governed campaign fans out to channel-specific deliveries without persisting raw destinations.</p></div><LearnStatus tone={campaignState === "Scheduled" ? "green" : "amber"}>{campaignState}</LearnStatus></div>
          <div className="learn-campaign-preview">
            <span><MessageSquareText size={22} /></span>
            <div><small>COURSE UPDATE · PHYSICS GRADE 9</small><h3>New momentum lesson is ready</h3><p>Section 4 is available now. Complete the simulation before Friday&apos;s live revision class.</p></div>
          </div>
          <div className="learn-campaign-rules">
            {[
              ["Audience", "Grade 9 Physics · 38 learners + guardians"],
              ["Channels", "In-app · push · WhatsApp"],
              ["Consent", "Contract + channel preference"],
              ["Quiet hours", "20:00–08:00 Asia/Karachi"],
              ["Evidence", "Content and destination hashes"],
            ].map(([label, value]) => <span key={label}><small>{label}</small><strong>{value}</strong></span>)}
          </div>
          <button disabled={campaignState === "Scheduled"} onClick={() => setCampaignState("Scheduled")}>{campaignState === "Draft" ? "Approve as separate actor" : "Campaign scheduled"} <ChevronRight size={14} /></button>
        </article>
        <aside className="learn-channel-side">
          <article className="panel">
            <div className="learn-section-heading"><div><h2>Channel health</h2><p>Last 24 hours · 2,486 deliveries</p></div><Send size={18} /></div>
            {[
              ["In-app", "99.8%", "1,284", "green"],
              ["Push", "98.6%", "714", "green"],
              ["WhatsApp", "96.9%", "392", "blue"],
              ["SMS", "94.2%", "96", "amber"],
            ].map(([channel, rate, count, tone]) => <span key={channel}><i className={tone} /><span><strong>{channel}</strong><small>{count} deliveries</small></span><em>{rate}</em></span>)}
          </article>
          <article className="panel learn-emergency-card">
            <header><span><BellRing size={18} /></span><LearnStatus tone={emergencyState === "Acknowledged" ? "green" : "rose"}>{emergencyState}</LearnStatus></header>
            <h3>Emergency contact test</h3><p>18 failed destinations require follow-up. Vital-interest policy still retains acknowledgement evidence.</p>
            <button disabled={emergencyState === "Acknowledged"} onClick={() => setEmergencyState("Acknowledged")}>{emergencyState === "Ready" ? "Record escalation review" : "Review recorded"} <ChevronRight size={14} /></button>
          </article>
        </aside>
      </section>
      <section className="learn-delivery-strip">
        {[
          [MessageCircleMore, "Discussions", "Course-scoped moderation", "12 active"],
          [BellRing, "Announcements", "Versioned publication", "7 scheduled"],
          [Send, "Delivery receipts", "Sent · delivered · read", "97.8%"],
        ].map(([Icon, title, detail, value]) => {
          const IconComponent = Icon as typeof MessageCircleMore;
          return <article className="panel" key={String(title)}><span><IconComponent size={18} /></span><div><strong>{String(title)}</strong><small>{String(detail)}</small></div><LearnStatus tone="blue">{String(value)}</LearnStatus></article>;
        })}
      </section>
    </div>
  );
}

function LearningExtensionsWorkspace() {
  const [packageState, setPackageState] = useState<"Review ready" | "Approved">("Review ready");
  const [moderationState, setModerationState] = useState<"Needs review" | "Visible">("Needs review");
  const [certificateState, setCertificateState] = useState<"Eligible" | "Issued">("Eligible");
  const [workerState, setWorkerState] = useState<"Queued" | "Delivered">("Queued");

  return (
    <div className="learn-stack">
      <section className="learn-extension-grid">
        <article className="panel learn-interop-card">
          <div className="learn-section-heading">
            <div><small>SCORM · XAPI · LTI 1.3</small><h2>Learning interoperability</h2><p>Quarantined packages, pseudonymous statements and nonce-protected tool launches.</p></div>
            <LearnStatus tone={packageState === "Approved" ? "green" : "amber"}>{packageState}</LearnStatus>
          </div>
          <div className="learn-interop-profiles">
            {[
              ["SCORM 2004", "Package v1", "Manifest + archive evidence", packageState, "violet"],
              ["xAPI 1.0.3", "1,842 statements", "Actor/object hashes · replay safe", "Healthy", "green"],
              ["LTI 1.3", "2 verified tools", "OIDC · JWT · JWKS · nonce", "Enabled", "blue"],
            ].map(([profile, volume, boundary, state, tone]) => (
              <span key={profile}>
                <i className={tone}><CloudCog size={17} /></i>
                <span><strong>{profile}</strong><small>{volume} · {boundary}</small></span>
                <LearnStatus tone={tone}>{state}</LearnStatus>
              </span>
            ))}
          </div>
          <div className="learn-evidence-path">
            <LockKeyhole size={16} />
            <span><strong>Tenant-isolated artifact boundary</strong><small>tenants/•••/learning/packages · checksum locked · active content quarantined</small></span>
          </div>
          <button disabled={packageState === "Approved"} onClick={() => setPackageState("Approved")}>
            {packageState === "Approved" ? <><Check size={14} /> Package approved</> : <>Approve as separate actor <ChevronRight size={14} /></>}
          </button>
        </article>

        <article className="panel learn-trust-card">
          <div className="learn-section-heading"><div><small>VERIFIABLE ACHIEVEMENT</small><h2>Certificate trust desk</h2><p>Published gradebook evidence, separate issuer and revocable verification hash.</p></div><BadgeCheck size={19} /></div>
          <div className="learn-certificate-preview">
            <span><GraduationCap size={24} /></span>
            <div><small>COURSE COMPLETION</small><strong>Physics · Motion & Force</strong><em>Evidence 91% · Template v3</em></div>
            <LearnStatus tone={certificateState === "Issued" ? "green" : "blue"}>{certificateState}</LearnStatus>
          </div>
          {[
            ["Gradebook evidence", "Published · checksum matched"],
            ["Issuer separation", "Maker ≠ checker"],
            ["Verification", "Public hash only"],
            ["Artifact policy", "Credential record · isolated"],
          ].map(([label, value]) => <span className="learn-trust-row" key={label}><small>{label}</small><strong>{value}</strong></span>)}
          <button disabled={certificateState === "Issued"} onClick={() => setCertificateState("Issued")}>
            {certificateState === "Issued" ? "Certificate issued" : "Issue verified certificate"} <ChevronRight size={14} />
          </button>
        </article>
      </section>

      <section className="learn-extension-bottom">
        <article className="panel learn-moderation-queue">
          <div className="learn-section-heading"><div><h2>Discussion moderation</h2><p>Append-only decisions with author separation</p></div><LearnStatus tone={moderationState === "Visible" ? "green" : "amber"}>4 queued</LearnStatus></div>
          <div>
            <span><i>MN</i><span><strong>Momentum reflection · Physics 9</strong><small>Potential external link · evidence checksum 7c2a…f110</small></span></span>
            <LearnStatus tone={moderationState === "Visible" ? "green" : "amber"}>{moderationState}</LearnStatus>
            <button disabled={moderationState === "Visible"} onClick={() => setModerationState("Visible")}>{moderationState === "Visible" ? "Decision recorded" : "Approve visible"}</button>
          </div>
          <div>
            <span><i>AR</i><span><strong>Algebra help thread · Grade 10</strong><small>Teacher response requested · no personal identifiers detected</small></span></span>
            <LearnStatus tone="blue">Visible</LearnStatus>
            <button disabled>Moderated</button>
          </div>
        </article>

        <article className="panel learn-worker-card">
          <div className="learn-section-heading"><div><h2>Delivery workers</h2><p>Realtime and channel receipts</p></div><Workflow size={18} /></div>
          {[
            ["Realtime events", "Course enrollment audience", "10 min expiry", workerState],
            ["WhatsApp campaign", "Quiet-hours released", "Attempt 1 / 4", workerState],
            ["Certificate renderer", "Tenant artifact path", "Checksum ready", certificateState === "Issued" ? "Ready" : "Queued"],
          ].map(([label, policy, detail, status]) => (
            <span key={label}><i className={status === "Delivered" || status === "Ready" ? "green" : "blue"} /><span><strong>{label}</strong><small>{policy} · {detail}</small></span><LearnStatus tone={status === "Delivered" || status === "Ready" ? "green" : "blue"}>{status}</LearnStatus></span>
          ))}
          <button disabled={workerState === "Delivered"} onClick={() => setWorkerState("Delivered")}>
            {workerState === "Delivered" ? <><Check size={14} /> Receipts recorded</> : <><Send size={14} /> Run governed delivery</>}
          </button>
        </article>
      </section>
    </div>
  );
}

export default function LmsCommunicationsWorkspace({
  activeModule,
  onOpenDelivery,
}: {
  activeModule: string;
  onOpenDelivery: () => void;
}) {
  const [tab, setTab] = useState<LearningTab>(tabForModule[activeModule] ?? "command");
  const [runtime, setRuntime] = useState<ConnectedLearningRuntime | null>(null);
  const [runtimeOpen, setRuntimeOpen] = useState(false);
  const [runtimeState, setRuntimeState] = useState(emptyRuntimeState);
  const [overview, setOverview] = useState<LearningOverviewDocument | null>(null);
  const [courseDocument, setCourseDocument] = useState<LearningCourseListDocument | null>(null);
  const [assessmentDocument, setAssessmentDocument] = useState<LearningAssessmentViewDocument | null>(null);
  const [gradebookDocument, setGradebookDocument] = useState<LearningGradebookViewDocument | null>(null);
  const [liveDocument, setLiveDocument] = useState<LiveClassViewDocument | null>(null);
  const [communicationDocument, setCommunicationDocument] = useState<CommunicationCampaignViewDocument | null>(null);
  const tabs = useMemo(() => [
    ["command", GraduationCap, "Learning command"],
    ["courses", BookOpenCheck, "Courses"],
    ["assessments", ClipboardCheck, "Assessments"],
    ["gradebook", BadgeCheck, "Gradebook"],
    ["live", Video, "Live classes"],
    ["communications", MessageSquareText, "Communications"],
    ["extensions", Workflow, "Extensions & trust"],
  ] as const, []);

  const loadAll = useCallback(async (activeRuntime: ConnectedLearningRuntime) => {
    setRuntimeState({ loading: true, error: "" });
    const results = await Promise.allSettled([
      activeRuntime.client.getLearningOverview(),
      activeRuntime.client.getLearningCourses({ perPage: 100 }),
      activeRuntime.client.getLearningAssessments(),
      activeRuntime.client.getLearningGradebook(),
      activeRuntime.client.getLiveClasses(),
      activeRuntime.client.getCommunicationCampaigns(),
    ] as const);
    let loaded = 0;
    const accept = <T,>(result: PromiseSettledResult<T>, setter: (value: T) => void) => {
      if (result.status === "fulfilled") { setter(result.value); loaded++; }
    };
    accept(results[0], setOverview);
    accept(results[1], setCourseDocument);
    accept(results[2], setAssessmentDocument);
    accept(results[3], setGradebookDocument);
    accept(results[4], setLiveDocument);
    accept(results[5], setCommunicationDocument);
    if (loaded === 0) {
      const failure = results.find((result) => result.status === "rejected");
      const message = failure?.status === "rejected" && failure.reason instanceof Error ? failure.reason.message : "No authorized learning view could be loaded.";
      setRuntimeState({ loading: false, error: message });
      throw new Error(message);
    }
    const denied = results.filter((result) => result.status === "rejected").length;
    setRuntimeState({ loading: false, error: denied ? `${denied} role-restricted learning views were withheld; authorized views are connected.` : "" });
  }, []);

  const acceptRuntime = async (connected: ConnectedLearningRuntime) => {
    setOverview(null); setCourseDocument(null); setAssessmentDocument(null); setGradebookDocument(null); setLiveDocument(null); setCommunicationDocument(null);
    await loadAll(connected);
    setRuntime(connected);
  };
  const refreshOverview = async () => { if (runtime) setOverview(await runtime.client.getLearningOverview()); };
  const refreshCourses = async () => { if (runtime) { setCourseDocument(await runtime.client.getLearningCourses({ perPage: 100 })); await refreshOverview(); } };
  const refreshAssessments = async () => { if (runtime) { setAssessmentDocument(await runtime.client.getLearningAssessments()); setGradebookDocument(await runtime.client.getLearningGradebook()); await refreshOverview(); } };
  const refreshCommunications = async () => { if (runtime) { setCommunicationDocument(await runtime.client.getCommunicationCampaigns()); await refreshOverview(); } };

  return (
    <>
      <header className="learn-heading">
        <div><span><GraduationCap size={22} /></span><div><div className="learn-eyebrow">Phase 6 · learning delivery and engagement <i /> Allahabad Campus</div><h1>LMS, live classes & communications</h1><p>Versioned courses, attempt-safe assessments, gradebook evidence, provider-isolated live teaching and consent-aware engagement.</p></div></div>
        <div><LearnStatus tone={runtime ? "green" : "amber"}>{runtime ? `${overview?.data.attributes.role_scope ?? "Role"} API connected` : "Connected UI ready"}</LearnStatus><button onClick={() => setRuntimeOpen(true)}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Change role" : "Connect runtime"}</button><button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={14} /></button></div>
      </header>
      <nav className="learn-tabs" aria-label="Learning operations sections">
        {tabs.map(([id, Icon, label]) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={16} /><span>{label}</span>{id === "assessments" && <em>143</em>}{id === "live" && <em>6</em>}</button>)}
      </nav>
      <section className={`learn-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Evidence-first learning boundary</strong><small>{runtime ? "Authenticated role-scoped reads are active; provider secrets, raw destinations and unrelated learners remain withheld. PostgreSQL/Valkey/provider acceptance stays external." : "Visible records are rehearsal data until Laravel is connected. Course versions, attempts, scores, provider events and receipts never silently overwrite history."}</small></span></section>
      {runtimeState.error && tab === "command" && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeState.error}</span></div>}
      {tab === "command" && (runtime ? (overview ? <ConnectedLearningCommand overview={overview} onTab={setTab} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <LearningCommand onTab={setTab} />)}
      {tab === "courses" && (runtime ? (courseDocument ? <ConnectedCourses key={JSON.stringify(courseDocument.data.map((row) => [row.id, row.attributes.status]))} document={courseDocument} runtime={runtime} onRefresh={refreshCourses} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <CourseStudio />)}
      {tab === "assessments" && (runtime ? (assessmentDocument ? <ConnectedAssessments key={JSON.stringify(assessmentDocument.data.attributes.submissions.map((row) => [row.id, row.status, row.grading_version]))} document={assessmentDocument} runtime={runtime} onRefresh={refreshAssessments} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <AssessmentsWorkspace />)}
      {tab === "gradebook" && (runtime ? (gradebookDocument ? <ConnectedGradebook document={gradebookDocument} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <GradebookWorkspace />)}
      {tab === "live" && (runtime ? (liveDocument ? <ConnectedLiveClasses document={liveDocument} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <LiveClassWorkspace />)}
      {tab === "communications" && (runtime ? (communicationDocument ? <ConnectedCommunications key={JSON.stringify(communicationDocument.data.attributes.campaigns.map((row) => [row.id, row.status]))} document={communicationDocument} runtime={runtime} onRefresh={refreshCommunications} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <CommunicationsWorkspace />)}
      {tab === "extensions" && <LearningExtensionsWorkspace />}
      <LearningRuntimeModal open={runtimeOpen} onClose={() => setRuntimeOpen(false)} onConnected={acceptRuntime} />
    </>
  );
}
