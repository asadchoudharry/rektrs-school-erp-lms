"use client";

import {
  BadgeCheck,
  BookOpenCheck,
  CalendarClock,
  Check,
  ChevronRight,
  ClipboardCheck,
  CloudCog,
  GraduationCap,
  MessageSquareText,
  Radio,
  RefreshCcw,
  Send,
  ShieldCheck,
  Users,
  Video,
  Workflow,
  X,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useState, type FormEvent } from "react";
import type {
  CommunicationCampaignViewDocument,
  LearningAssessmentViewDocument,
  LearningCourseListDocument,
  LearningGradebookViewDocument,
  LearningOverviewDocument,
  LiveClassViewDocument,
} from "../packages/api-contracts/generated/typescript/lms-communications-client";
import type { SisPortalViewDocument, StudentCollectionDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import {
  loadSchoolLmsWorkspaceContext,
  schoolLearningIdempotencyKey,
  sha256Hex,
  strictPercentToBasisPoints,
  type SchoolLmsWorkspaceContextDocument,
} from "./school-lms-communications-runtime";
import type { SchoolSession } from "./school-session";

type LearningRouteId = "lms" | "communications";
type LearningTab = "overview" | "courses" | "assessments" | "gradebook" | "live" | "communications" | "extensions";
type LoadState = { loading: boolean; error: string; withheld: number };
type Tone = "green" | "blue" | "amber" | "rose" | "violet";
type ItemKind = "video" | "audio" | "document" | "link" | "scorm" | "xapi" | "lti" | "text" | "interactive";

const initialLoadState: LoadState = { loading: true, error: "", withheld: 0 };
const channels = ["in_app", "email", "sms", "whatsapp", "push"] as const;

export default function SchoolLmsCommunicationsWorkspace({
  session,
  routeId,
}: {
  session: SchoolSession;
  routeId: LearningRouteId;
}) {
  const client = session.clients.learning;
  const [tab, setTab] = useState<LearningTab>(routeId === "communications" ? "communications" : "overview");
  const [loadState, setLoadState] = useState<LoadState>(initialLoadState);
  const [overview, setOverview] = useState<LearningOverviewDocument | null>(null);
  const [courses, setCourses] = useState<LearningCourseListDocument | null>(null);
  const [assessments, setAssessments] = useState<LearningAssessmentViewDocument | null>(null);
  const [gradebook, setGradebook] = useState<LearningGradebookViewDocument | null>(null);
  const [liveClasses, setLiveClasses] = useState<LiveClassViewDocument | null>(null);
  const [communications, setCommunications] = useState<CommunicationCampaignViewDocument | null>(null);
  const [workspaceContext, setWorkspaceContext] = useState<SchoolLmsWorkspaceContextDocument | null>(null);
  const [students, setStudents] = useState<StudentCollectionDocument | null>(null);
  const [portal, setPortal] = useState<SisPortalViewDocument | null>(null);
  const [busyKey, setBusyKey] = useState("");
  const [actionError, setActionError] = useState("");
  const [actionNotice, setActionNotice] = useState("");

  const staffStudentDirectory = hasPermission(session, "sis.students.read");
  const portalSelf = hasPermission(session, "sis.portal.self");

  const loadAll = useCallback(async () => {
    setLoadState((current) => ({ ...current, loading: true, error: "" }));
    const results = await Promise.allSettled([
      client.getLearningOverview(),
      client.getLearningCourses({ perPage: 100 }),
      client.getLearningAssessments(),
      client.getLearningGradebook(),
      client.getLiveClasses(),
      client.getCommunicationCampaigns(),
      loadSchoolLmsWorkspaceContext(session),
      staffStudentDirectory ? session.clients.sis.listStudents({ status: "active", perPage: 100 }) : Promise.resolve(null),
      portalSelf ? session.clients.sis.getPortalView() : Promise.resolve(null),
    ] as const);

    const [overviewResult, courseResult, assessmentResult, gradebookResult, liveResult, communicationResult, contextResult, studentResult, portalResult] = results;
    if (overviewResult.status === "fulfilled") setOverview(overviewResult.value);
    if (courseResult.status === "fulfilled") setCourses(courseResult.value);
    if (assessmentResult.status === "fulfilled") setAssessments(assessmentResult.value);
    if (gradebookResult.status === "fulfilled") setGradebook(gradebookResult.value);
    if (liveResult.status === "fulfilled") setLiveClasses(liveResult.value);
    if (communicationResult.status === "fulfilled") setCommunications(communicationResult.value);
    if (contextResult.status === "fulfilled") setWorkspaceContext(contextResult.value);
    if (studentResult.status === "fulfilled") setStudents(studentResult.value);
    if (portalResult.status === "fulfilled") setPortal(portalResult.value);

    const learningResults = results.slice(0, 7);
    const failures = learningResults.filter((result) => result.status === "rejected");
    const loaded = learningResults.length - failures.length;
    const firstFailure = failures[0];
    const error = loaded === 0 && firstFailure?.status === "rejected"
      ? firstFailure.reason instanceof Error ? firstFailure.reason.message : "No authorized learning view could be loaded."
      : "";
    setLoadState({ loading: false, error, withheld: failures.length });
  }, [client, portalSelf, session, staffStudentDirectory]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void loadAll(); }, 0);
    return () => window.clearTimeout(timer);
  }, [loadAll]);

  const capabilities = useMemo(() => ({
    ...(overview?.data.attributes.capabilities ?? {}),
    ...(assessments?.data.attributes.capabilities ?? {}),
    ...(gradebook?.data.attributes.capabilities ?? {}),
    ...(liveClasses?.data.attributes.capabilities ?? {}),
    ...(communications?.data.attributes.capabilities ?? {}),
  }), [assessments, communications, gradebook, liveClasses, overview]);

  const runAction = async (key: string, action: () => Promise<void>, notice: string) => {
    setBusyKey(key);
    setActionError("");
    setActionNotice("");
    try {
      await action();
      setActionNotice(notice);
    } catch (cause) {
      setActionError(cause instanceof Error ? cause.message : "The requested learning action failed.");
    } finally {
      setBusyKey("");
    }
  };

  if (loadState.loading && !overview && !courses && !communications) {
    return <section className="school-learning-state"><strong>Loading live learning operations…</strong><span>Only authorized tenant-scoped records will be shown.</span></section>;
  }
  if (loadState.error && !overview && !courses && !communications) {
    return <section className="school-learning-state error"><strong>Learning workspace unavailable</strong><span>{loadState.error}</span><button onClick={() => void loadAll()}>Retry</button></section>;
  }

  const extensionAvailable = Boolean(workspaceContext && (
    Object.values(workspaceContext.data.attributes.capabilities).some(Boolean)
    || workspaceContext.data.attributes.interoperability_review.length
    || workspaceContext.data.attributes.moderation_queue.length
  ));

  return <div className="school-learning-workspace">
    <header className="school-learning-hero">
      <div className="school-learning-hero-title">
        <span><GraduationCap size={21} /></span>
        <div><small>SHARED SCHOOL SESSION · LIVE TENANT DATA</small><h2>{routeId === "communications" ? "Communications operations" : "LMS & learning operations"}</h2><p>Courses, assessments, grade evidence, provider-governed live classes and consent-aware communications use the same authenticated school context.</p></div>
      </div>
      <div className="school-learning-hero-actions">
        <Status tone="green">API connected</Status>
        <button onClick={() => void loadAll()} disabled={loadState.loading}><RefreshCcw size={14} /> Refresh</button>
      </div>
    </header>

    <nav className="school-learning-tabs" aria-label="Learning workspace sections">
      <TabButton active={tab === "overview"} onClick={() => setTab("overview")} icon={<GraduationCap size={15} />} label="Overview" />
      <TabButton active={tab === "courses"} onClick={() => setTab("courses")} icon={<BookOpenCheck size={15} />} label="Courses" />
      <TabButton active={tab === "assessments"} onClick={() => setTab("assessments")} icon={<ClipboardCheck size={15} />} label="Assessments" />
      <TabButton active={tab === "gradebook"} onClick={() => setTab("gradebook")} icon={<BadgeCheck size={15} />} label="Gradebook" />
      <TabButton active={tab === "live"} onClick={() => setTab("live")} icon={<Video size={15} />} label="Live classes" />
      <TabButton active={tab === "communications"} onClick={() => setTab("communications")} icon={<MessageSquareText size={15} />} label="Communications" />
      {extensionAvailable && <TabButton active={tab === "extensions"} onClick={() => setTab("extensions")} icon={<Workflow size={15} />} label="Extensions & trust" />}
    </nav>

    <div className="school-learning-assurance"><ShieldCheck size={15} /><span><strong>Minimum-disclosure boundary</strong><small>Provider secrets, raw destinations, meeting identifiers and unrelated learners never enter this browser workspace. {loadState.withheld > 0 ? `${loadState.withheld} role-restricted view${loadState.withheld === 1 ? " was" : "s were"} withheld.` : "All requested views were authorized."}</small></span></div>
    {actionError && <div className="school-learning-alert error"><X size={15} />{actionError}</div>}
    {actionNotice && <div className="school-learning-alert success"><Check size={15} />{actionNotice}</div>}

    {tab === "overview" && <OverviewPanel overview={overview} courses={courses} assessments={assessments} liveClasses={liveClasses} communications={communications} onTab={setTab} />}
    {tab === "courses" && <CoursesPanel session={session} document={courses} students={students} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} />}
    {tab === "assessments" && <AssessmentsPanel document={assessments} portal={portal} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "gradebook" && <GradebookPanel document={gradebook} />}
    {tab === "live" && <LiveClassesPanel document={liveClasses} courses={courses} context={workspaceContext} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "communications" && <CommunicationsPanel document={communications} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "extensions" && workspaceContext && <ExtensionsPanel context={workspaceContext} courses={courses} gradebook={gradebook} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
  </div>;
}

function OverviewPanel({ overview, courses, assessments, liveClasses, communications, onTab }: {
  overview: LearningOverviewDocument | null;
  courses: LearningCourseListDocument | null;
  assessments: LearningAssessmentViewDocument | null;
  liveClasses: LiveClassViewDocument | null;
  communications: CommunicationCampaignViewDocument | null;
  onTab: (tab: LearningTab) => void;
}) {
  if (!overview) return <Unavailable label="Learning overview is not available for this role." />;
  const data = overview.data.attributes;
  const cards = [
    ["Courses", `${data.courses.published}/${data.courses.total}`, "published", "courses" as LearningTab, BookOpenCheck],
    ["Enrollments", String(data.enrollments.active), `${formatBasisPoints(data.enrollments.average_progress_basis_points)} avg progress`, "courses" as LearningTab, Users],
    ["Assessment queue", String(data.assessments.submitted), `${data.assessments.graded} graded`, "assessments" as LearningTab, ClipboardCheck],
    ["Live classes", String(data.live_classes.scheduled), `${data.live_classes.completed} completed`, "live" as LearningTab, Video],
    ["Campaigns", String(data.communications.visible_campaigns), `${data.communications.awaiting_decision} awaiting decision`, "communications" as LearningTab, MessageSquareText],
  ] as const;
  return <div className="school-learning-stack">
    <section className="school-learning-kpis">
      {cards.map(([label, value, detail, target, Icon]) => <button key={label} onClick={() => onTab(target)}><span><Icon size={18} /></span><small>{label}</small><strong>{value}</strong><em>{detail}</em><ChevronRight size={14} /></button>)}
    </section>
    <section className="school-learning-grid two">
      <article className="school-learning-panel"><SectionHeading eyebrow="ROLE-SCOPED VIEW" title="Connected learning truth" detail={`Current role scope: ${humanize(data.role_scope)}`} /><dl className="school-learning-dl"><div><dt>Course records loaded</dt><dd>{courses?.data.length ?? 0}</dd></div><div><dt>Assignments</dt><dd>{assessments?.data.attributes.assignments.length ?? 0}</dd></div><div><dt>Live sessions</dt><dd>{liveClasses?.data.attributes.sessions.length ?? 0}</dd></div><div><dt>Communication campaigns</dt><dd>{communications?.data.attributes.campaigns.length ?? 0}</dd></div></dl></article>
      <article className="school-learning-panel"><SectionHeading eyebrow="CONTROL BOUNDARY" title="What remains server-authoritative" detail="Publication, grading versions, provider configuration, approvals and recipient resolution are enforced by Laravel." /><div className="school-learning-control-list"><span><ShieldCheck size={16} /><div><strong>Tenant + academic context</strong><small>Inherited from the one School session.</small></div></span><span><BadgeCheck size={16} /><div><strong>Maker-checker actions</strong><small>Course publication, campaigns, packages and certificates cannot be self-approved where prohibited.</small></div></span><span><CloudCog size={16} /><div><strong>External providers</strong><small>Only non-secret profile references are visible here; provider conformance remains a separate acceptance gate.</small></div></span></div></article>
    </section>
  </div>;
}

function CoursesPanel({ session, document, students, capabilities, busyKey, runAction, reload }: {
  session: SchoolSession;
  document: LearningCourseListDocument | null;
  students: StudentCollectionDocument | null;
  capabilities: Record<string, boolean>;
  busyKey: string;
  runAction: (key: string, action: () => Promise<void>, notice: string) => Promise<void>;
  reload: () => Promise<void>;
}) {
  const [draft, setDraft] = useState({ code: "", title: "", summary: "", sectionTitle: "Module 1", itemTitle: "Introduction", itemKind: "text" as ItemKind });
  const [enrollment, setEnrollment] = useState({ courseId: "", studentId: "" });
  const courses = document?.data ?? [];
  const canCreate = Boolean(capabilities.create_course);
  const canPublish = Boolean(capabilities.publish_course);
  const canEnroll = Boolean(capabilities.manage_enrollments);

  useEffect(() => {
    if (!enrollment.courseId && courses.length) setEnrollment((current) => ({ ...current, courseId: courses[0].id }));
    if (!enrollment.studentId && students?.data.length) setEnrollment((current) => ({ ...current, studentId: students.data[0].id }));
  }, [courses, enrollment.courseId, enrollment.studentId, students]);

  const submitCourse = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("create-course", async () => {
      if (!draft.code.trim() || !draft.title.trim() || !draft.sectionTitle.trim() || !draft.itemTitle.trim()) throw new Error("Course code, title, section and first learning item are required.");
      await session.clients.learning.createLmsCourse({
        code: draft.code.trim(),
        title: draft.title.trim(),
        summary: draft.summary.trim() || null,
        sections: [{ title: draft.sectionTitle.trim(), items: [{ kind: draft.itemKind, title: draft.itemTitle.trim(), required: true }] }],
      });
      setDraft({ code: "", title: "", summary: "", sectionTitle: "Module 1", itemTitle: "Introduction", itemKind: "text" });
      await reload();
    }, "Course draft created from the shared School session.");
  };

  const enrollStudent = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("enroll-student", async () => {
      if (!enrollment.courseId || !enrollment.studentId) throw new Error("Choose a course and student.");
      await session.clients.learning.enrollLmsStudent(enrollment.courseId, {
        student_id: enrollment.studentId,
        enrollment_key: schoolLearningIdempotencyKey("lms-enrollment"),
      });
      await reload();
    }, "Student enrolled in the selected course.");
  };

  return <div className="school-learning-stack">
    {(canCreate || canEnroll) && <section className="school-learning-grid two">
      {canCreate && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void submitCourse(event)}><SectionHeading eyebrow="VERSIONED CONTENT" title="Create course draft" detail="The first section and learning item are created atomically; publication remains a separate authority." /><div className="school-learning-form-grid"><label><span>Course code</span><input value={draft.code} onChange={(event) => setDraft({ ...draft, code: event.target.value })} placeholder="PHY-09" /></label><label><span>Course title</span><input value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} placeholder="Physics Grade 9" /></label><label className="wide"><span>Summary</span><textarea value={draft.summary} onChange={(event) => setDraft({ ...draft, summary: event.target.value })} /></label><label><span>First section</span><input value={draft.sectionTitle} onChange={(event) => setDraft({ ...draft, sectionTitle: event.target.value })} /></label><label><span>Learning item</span><input value={draft.itemTitle} onChange={(event) => setDraft({ ...draft, itemTitle: event.target.value })} /></label><label><span>Item type</span><select value={draft.itemKind} onChange={(event) => setDraft({ ...draft, itemKind: event.target.value as ItemKind })}>{["text", "video", "audio", "document", "link", "interactive", "scorm", "xapi", "lti"].map((kind) => <option key={kind} value={kind}>{humanize(kind)}</option>)}</select></label></div><button className="school-learning-primary" disabled={busyKey === "create-course"}>{busyKey === "create-course" ? "Creating…" : "Create draft"}</button></form>}
      {canEnroll && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void enrollStudent(event)}><SectionHeading eyebrow="COHORT ENROLLMENT" title="Enroll active student" detail="Enrollment identity is generated in-browser and replay-safe; student selection is human-readable." />{students?.data.length ? <div className="school-learning-form-grid"><label className="wide"><span>Course</span><select value={enrollment.courseId} onChange={(event) => setEnrollment({ ...enrollment, courseId: event.target.value })}>{courses.map((course) => <option key={course.id} value={course.id}>{course.attributes.code} · {course.attributes.title}</option>)}</select></label><label className="wide"><span>Student</span><select value={enrollment.studentId} onChange={(event) => setEnrollment({ ...enrollment, studentId: event.target.value })}>{students.data.map((student) => <option key={student.id} value={student.id}>{student.attributes.student_number} · {student.attributes.given_name} {student.attributes.family_name ?? ""}</option>)}</select></label></div> : <div className="school-learning-boundary"><Users size={17} /><span><strong>Student directory permission required</strong><small>Enrollment authority is present, but this role cannot browse SIS students, so no raw student identifier field is exposed.</small></span></div>}<button className="school-learning-primary" disabled={!students?.data.length || busyKey === "enroll-student"}>{busyKey === "enroll-student" ? "Enrolling…" : "Enroll student"}</button></form>}
    </section>}
    <section className="school-learning-panel"><SectionHeading eyebrow="LIVE COURSE REGISTER" title="Courses & content graph" detail={`${document?.meta.total ?? courses.length} course records in the current authorized scope.`} />{courses.length ? <div className="school-learning-table"><div className="head"><span>Course</span><span>Status</span><span>Teacher</span><span>Enrollments</span><span>Progress</span><span>Content</span><span>Action</span></div>{courses.map((course) => <div className="row" key={course.id}><span><strong>{course.attributes.code}</strong><small>{course.attributes.title}</small></span><span><Status tone={course.attributes.status === "published" ? "green" : "amber"}>{humanize(course.attributes.status)}</Status></span><span>{course.attributes.teacher_name ?? "—"}</span><span>{course.attributes.enrollment_count}</span><span>{formatBasisPoints(course.attributes.average_progress_basis_points)}</span><span>{course.attributes.sections.length} section{course.attributes.sections.length === 1 ? "" : "s"}</span><span>{canPublish && course.attributes.status === "draft" ? <button className="school-learning-link" disabled={busyKey === `publish-${course.id}`} onClick={() => void runAction(`publish-${course.id}`, async () => { await session.clients.learning.publishLmsCourse(course.id); await reload(); }, "Course published after server governance checks.")}>{busyKey === `publish-${course.id}` ? "Publishing…" : "Publish"}</button> : "—"}</span></div>)}</div> : <Unavailable label="No course records are available in this role scope." />}</section>
  </div>;
}

function AssessmentsPanel({ document, portal, capabilities, busyKey, runAction, reload, client }: {
  document: LearningAssessmentViewDocument | null;
  portal: SisPortalViewDocument | null;
  capabilities: Record<string, boolean>;
  busyKey: string;
  runAction: (key: string, action: () => Promise<void>, notice: string) => Promise<void>;
  reload: () => Promise<void>;
  client: SchoolSession["clients"]["learning"];
}) {
  const [scores, setScores] = useState<Record<string, string>>({});
  const [publish, setPublish] = useState<Record<string, boolean>>({});
  if (!document) return <Unavailable label="Assessment view is not available for this role." />;
  const data = document.data.attributes;
  const linkedStudent = portal?.data.attributes.role_type === "student" ? portal.data.attributes.students[0] : null;

  return <div className="school-learning-stack">
    <section className="school-learning-grid two"><article className="school-learning-panel"><SectionHeading eyebrow="ASSIGNMENTS" title="Submission queue" detail={`${data.assignments.length} assignments · ${data.submissions.length} visible submissions`} />{data.submissions.length ? <div className="school-learning-list">{data.submissions.map((submission) => <article key={submission.id}><div><strong>{submission.student_name}</strong><small>{submission.student_number} · Attempt {submission.attempt_number} · {humanize(submission.status)}</small></div>{capabilities.grade_submission ? <div className="school-learning-grade-action"><input aria-label={`Score for ${submission.student_name}`} inputMode="decimal" placeholder="0–100" value={scores[submission.id] ?? ""} onChange={(event) => setScores({ ...scores, [submission.id]: event.target.value })} /><label><input type="checkbox" checked={publish[submission.id] ?? false} onChange={(event) => setPublish({ ...publish, [submission.id]: event.target.checked })} /> Publish</label><button disabled={busyKey === `grade-${submission.id}`} onClick={() => void runAction(`grade-${submission.id}`, async () => { const score = strictPercentToBasisPoints(scores[submission.id] ?? ""); await client.gradeLmsSubmission(submission.id, { score_basis_points: score, grading_version: submission.grading_version + 1, publish: publish[submission.id] ?? false }); await reload(); }, "Grade recorded with the next optimistic grading version.")}>{busyKey === `grade-${submission.id}` ? "Saving…" : "Grade"}</button></div> : <Status tone={submission.status === "published" ? "green" : "blue"}>{submission.score_basis_points === null ? "Submitted" : formatBasisPoints(submission.score_basis_points)}</Status>}</article>)}</div> : <Unavailable label="No assignment submissions are visible." />}</article><article className="school-learning-panel"><SectionHeading eyebrow="QUIZZES" title="Attempt evidence" detail={`${data.quizzes.length} quizzes · ${data.quiz_attempts.length} visible attempts`} />{data.quiz_attempts.length ? <div className="school-learning-list">{data.quiz_attempts.map((attempt) => <article key={attempt.id}><div><strong>{attempt.student_name}</strong><small>{attempt.student_number} · Attempt {attempt.attempt_number} · {humanize(attempt.status)}</small></div><Status tone={attempt.score_basis_points === null ? "amber" : "blue"}>{attempt.score_basis_points === null ? "In progress" : formatBasisPoints(attempt.score_basis_points)}</Status></article>)}</div> : <Unavailable label="No quiz attempts are visible." />}</article></section>
    {linkedStudent && (capabilities.submit_assignment || capabilities.submit_quiz) && <section className="school-learning-boundary"><ShieldCheck size={17} /><span><strong>Learner submission identity resolved</strong><small>{linkedStudent.attributes.student_number} · {linkedStudent.attributes.given_name}. Assignment artifacts and quiz scoring remain behind the tenant object-storage / quiz-engine boundary; this workspace does not ask learners for storage paths, hashes or self-awarded scores.</small></span></section>}
  </div>;
}

function GradebookPanel({ document }: { document: LearningGradebookViewDocument | null }) {
  if (!document) return <Unavailable label="Gradebook view is not available for this role." />;
  const entries = document.data.attributes.entries;
  return <section className="school-learning-panel"><SectionHeading eyebrow="VERSIONED SCORE EVIDENCE" title="Course gradebook" detail="Published entries are the trusted prerequisite for certificate issuance; score transport remains integer basis points." />{entries.length ? <div className="school-learning-table"><div className="head gradebook"><span>Student</span><span>Course</span><span>Source</span><span>Score</span><span>Version</span><span>Status</span></div>{entries.map((entry) => <div className="row gradebook" key={entry.id}><span><strong>{entry.student_name}</strong><small>{entry.student_number}</small></span><span>{entry.course_code} · {entry.course_title}</span><span>{humanize(entry.source_type)}</span><span><strong>{formatBasisPoints(entry.score_basis_points)}</strong></span><span>v{entry.grading_version}</span><span><Status tone={entry.status === "published" ? "green" : "amber"}>{humanize(entry.status)}</Status></span></div>)}</div> : <Unavailable label="No gradebook entries are visible for the current scope." />}</section>;
}

function LiveClassesPanel({ document, courses, context, busyKey, runAction, reload, client }: {
  document: LiveClassViewDocument | null;
  courses: LearningCourseListDocument | null;
  context: SchoolLmsWorkspaceContextDocument | null;
  busyKey: string;
  runAction: (key: string, action: () => Promise<void>, notice: string) => Promise<void>;
  reload: () => Promise<void>;
  client: SchoolSession["clients"]["learning"];
}) {
  const providers = context?.data.attributes.provider_profiles ?? [];
  const courseRows = courses?.data ?? [];
  const canSchedule = Boolean(context?.data.attributes.capabilities.schedule_live_class);
  const [form, setForm] = useState({ providerId: "", courseId: "", title: "", timezone: "Asia/Karachi", startsAt: "", endsAt: "", joinPolicy: "enrolled_only", recordingPolicy: "disabled" });
  useEffect(() => {
    if (!form.providerId && providers.length) setForm((current) => ({ ...current, providerId: providers[0].id }));
    if (!form.courseId && courseRows.length) setForm((current) => ({ ...current, courseId: courseRows[0].id }));
  }, [courseRows, form.courseId, form.providerId, providers]);

  const schedule = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("schedule-live", async () => {
      const provider = providers.find((item) => item.id === form.providerId);
      if (!provider || !form.courseId || !form.title.trim()) throw new Error("Choose an enabled provider, course and class title.");
      await client.scheduleLiveClass({
        live_provider_profile_id: provider.id,
        lms_course_id: form.courseId,
        external_event_key: schoolLearningIdempotencyKey("live-class"),
        provider: provider.provider,
        title: form.title.trim(),
        timezone: form.timezone,
        starts_at: toIso(form.startsAt, "Start time"),
        ends_at: toIso(form.endsAt, "End time"),
        join_policy: form.joinPolicy as "enrolled_only" | "section_only" | "invited_only" | "staff_only",
        recording_policy: form.recordingPolicy as "disabled" | "teacher_only" | "enrolled_until_expiry",
      });
      setForm((current) => ({ ...current, title: "", startsAt: "", endsAt: "" }));
      await reload();
    }, "Live class scheduled against the selected non-secret provider profile.");
  };

  return <div className="school-learning-stack">
    {canSchedule && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void schedule(event)}><SectionHeading eyebrow="PROVIDER-ISOLATED SCHEDULING" title="Schedule live class" detail="The browser receives only enabled provider profile references; provider credentials and meeting IDs stay server-side." />{providers.length ? <div className="school-learning-form-grid"><label><span>Provider</span><select value={form.providerId} onChange={(event) => setForm({ ...form, providerId: event.target.value })}>{providers.map((provider) => <option key={provider.id} value={provider.id}>{providerLabel(provider.provider)} · config v{provider.configuration_version}</option>)}</select></label><label><span>Course audience</span><select value={form.courseId} onChange={(event) => setForm({ ...form, courseId: event.target.value })}>{courseRows.map((course) => <option key={course.id} value={course.id}>{course.attributes.code} · {course.attributes.title}</option>)}</select></label><label className="wide"><span>Session title</span><input value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} /></label><label><span>Starts</span><input type="datetime-local" value={form.startsAt} onChange={(event) => setForm({ ...form, startsAt: event.target.value })} /></label><label><span>Ends</span><input type="datetime-local" value={form.endsAt} onChange={(event) => setForm({ ...form, endsAt: event.target.value })} /></label><label><span>Timezone</span><input value={form.timezone} onChange={(event) => setForm({ ...form, timezone: event.target.value })} /></label><label><span>Join policy</span><select value={form.joinPolicy} onChange={(event) => setForm({ ...form, joinPolicy: event.target.value })}><option value="enrolled_only">Enrolled only</option><option value="invited_only">Invited only</option><option value="staff_only">Staff only</option></select></label><label><span>Recording policy</span><select value={form.recordingPolicy} onChange={(event) => setForm({ ...form, recordingPolicy: event.target.value })}><option value="disabled">Disabled</option><option value="teacher_only">Teacher only</option><option value="enrolled_until_expiry">Enrolled until expiry</option></select></label></div> : <div className="school-learning-boundary"><CloudCog size={17} /><span><strong>No enabled provider profile</strong><small>Bind and verify an official Zoom, Google Meet or BigBlueButton profile through secret references before scheduling. No credential field is exposed here.</small></span></div>}<button className="school-learning-primary" disabled={!providers.length || !courseRows.length || busyKey === "schedule-live"}>{busyKey === "schedule-live" ? "Scheduling…" : "Schedule class"}</button></form>}
    <section className="school-learning-panel"><SectionHeading eyebrow="LIVE SESSION REGISTER" title="Sessions & attendance evidence" detail="Join/leave evidence is aggregated without exposing meeting IDs or participant hashes." />{document?.data.attributes.sessions.length ? <div className="school-learning-list">{document.data.attributes.sessions.map((item) => <article key={item.id}><span className="school-learning-list-icon"><Radio size={16} /></span><div><strong>{item.title}</strong><small>{providerLabel(item.provider)} · {formatDateTime(item.starts_at)} · {item.course_code ?? item.section_code ?? "Scoped audience"}</small></div><div className="school-learning-list-metric"><strong>{item.attendance.joined_events}</strong><small>join events</small></div><Status tone={item.status === "completed" ? "green" : "blue"}>{humanize(item.status)}</Status></article>)}</div> : <Unavailable label="No live sessions are visible for this role." />}</section>
  </div>;
}

function CommunicationsPanel({ document, capabilities, busyKey, runAction, reload, client }: {
  document: CommunicationCampaignViewDocument | null;
  capabilities: Record<string, boolean>;
  busyKey: string;
  runAction: (key: string, action: () => Promise<void>, notice: string) => Promise<void>;
  reload: () => Promise<void>;
  client: SchoolSession["clients"]["learning"];
}) {
  const [form, setForm] = useState({ name: "", kind: "announcement", templateKey: "", contentEvidence: "", consentBasis: "contract", timezone: "Asia/Karachi", quietStart: "20:00", quietEnd: "08:00", scheduledFor: "", channels: ["in_app"] as string[] });
  const canCreate = Boolean(capabilities.create_campaign);
  const canApprove = Boolean(capabilities.approve_campaign);
  const toggleChannel = (channel: string) => setForm((current) => ({ ...current, channels: current.channels.includes(channel) ? current.channels.filter((item) => item !== channel) : [...current.channels, channel] }));
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("create-campaign", async () => {
      if (!form.name.trim() || !form.templateKey.trim() || !form.contentEvidence.trim()) throw new Error("Campaign name, approved template key and content evidence are required.");
      if (!form.channels.length) throw new Error("Select at least one delivery channel.");
      const contentChecksum = await sha256Hex(`${form.templateKey.trim()}\n${form.contentEvidence.trim()}`);
      await client.createCommunicationCampaign({
        name: form.name.trim(),
        kind: form.kind as "announcement" | "course_update" | "absence" | "result" | "emergency",
        template_key: form.templateKey.trim(),
        content_checksum: contentChecksum,
        channels: form.channels as Array<"in_app" | "email" | "sms" | "whatsapp" | "push">,
        audience_filters: {},
        consent_basis: form.consentBasis as "contract" | "legitimate_interest" | "explicit_consent" | "vital_interest",
        timezone: form.timezone,
        quiet_hours_start: form.quietStart || null,
        quiet_hours_end: form.quietEnd || null,
        scheduled_for: toIso(form.scheduledFor, "Scheduled time"),
      });
      setForm((current) => ({ ...current, name: "", contentEvidence: "", scheduledFor: "" }));
      await reload();
    }, "Communication campaign created as a governed draft; raw destinations were never entered.");
  };

  return <div className="school-learning-stack">
    {canCreate && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void submit(event)}><SectionHeading eyebrow="CONSENT + QUIET HOURS" title="Create governed campaign" detail="Content evidence is hashed in browser memory; audience destinations are resolved and hashed by server workers after approval." /><div className="school-learning-form-grid"><label><span>Campaign name</span><input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} /></label><label><span>Kind</span><select value={form.kind} onChange={(event) => setForm({ ...form, kind: event.target.value })}>{["announcement", "course_update", "absence", "result", "emergency"].map((kind) => <option key={kind} value={kind}>{humanize(kind)}</option>)}</select></label><label><span>Approved template key</span><input value={form.templateKey} onChange={(event) => setForm({ ...form, templateKey: event.target.value })} placeholder="course-update-v3" /></label><label><span>Consent basis</span><select value={form.consentBasis} onChange={(event) => setForm({ ...form, consentBasis: event.target.value })}><option value="contract">Contract</option><option value="legitimate_interest">Legitimate interest</option><option value="explicit_consent">Explicit consent</option><option value="vital_interest">Vital interest</option></select></label><label className="wide"><span>Content evidence</span><textarea value={form.contentEvidence} onChange={(event) => setForm({ ...form, contentEvidence: event.target.value })} placeholder="Approved message content used only to generate the checksum for this request." /></label><label><span>Scheduled for</span><input type="datetime-local" value={form.scheduledFor} onChange={(event) => setForm({ ...form, scheduledFor: event.target.value })} /></label><label><span>Timezone</span><input value={form.timezone} onChange={(event) => setForm({ ...form, timezone: event.target.value })} /></label><label><span>Quiet hours start</span><input type="time" value={form.quietStart} onChange={(event) => setForm({ ...form, quietStart: event.target.value })} /></label><label><span>Quiet hours end</span><input type="time" value={form.quietEnd} onChange={(event) => setForm({ ...form, quietEnd: event.target.value })} /></label><fieldset className="wide"><legend>Channels</legend><div className="school-learning-checks">{channels.map((channel) => <label key={channel}><input type="checkbox" checked={form.channels.includes(channel)} onChange={() => toggleChannel(channel)} /> {humanize(channel)}</label>)}</div></fieldset></div><button className="school-learning-primary" disabled={busyKey === "create-campaign"}>{busyKey === "create-campaign" ? "Creating…" : "Create campaign draft"}</button></form>}
    <section className="school-learning-panel"><SectionHeading eyebrow="DELIVERY GOVERNANCE" title="Campaigns & receipts" detail="Delivery summaries are aggregate evidence; no phone number, email address or provider message identifier is returned." />{document?.data.attributes.campaigns.length ? <div className="school-learning-list campaigns">{document.data.attributes.campaigns.map((campaign) => <article key={campaign.id}><div><strong>{campaign.name}</strong><small>{humanize(campaign.kind)} · {campaign.channels.map(humanize).join(" · ")} · {humanize(campaign.consent_basis)}</small><em>{campaign.delivery_summary.map((summary) => `${humanize(summary.channel)} ${humanize(summary.status)} ${summary.count}`).join(" · ") || "No delivery receipts yet"}</em></div><Status tone={campaign.status === "approved" || campaign.status === "scheduled" ? "green" : campaign.status === "draft" ? "amber" : "blue"}>{humanize(campaign.status)}</Status>{canApprove && campaign.status === "draft" && <span className="school-learning-inline-actions"><button disabled={busyKey === `approve-campaign-${campaign.id}`} onClick={() => void runAction(`approve-campaign-${campaign.id}`, async () => { await client.decideCommunicationCampaign(campaign.id, "approved"); await reload(); }, "Campaign approved by the current authorized checker.")}>Approve</button><button className="danger" disabled={busyKey === `reject-campaign-${campaign.id}`} onClick={() => void runAction(`reject-campaign-${campaign.id}`, async () => { await client.decideCommunicationCampaign(campaign.id, "rejected"); await reload(); }, "Campaign rejected and retained as governance evidence.")}>Reject</button></span>}</article>)}</div> : <Unavailable label="No communication campaigns are visible for this role." />}</section>
  </div>;
}

function ExtensionsPanel({ context, courses, gradebook, busyKey, runAction, reload, client }: {
  context: SchoolLmsWorkspaceContextDocument;
  courses: LearningCourseListDocument | null;
  gradebook: LearningGradebookViewDocument | null;
  busyKey: string;
  runAction: (key: string, action: () => Promise<void>, notice: string) => Promise<void>;
  reload: () => Promise<void>;
  client: SchoolSession["clients"]["learning"];
}) {
  const attrs = context.data.attributes;
  const publishedEvidence = gradebook?.data.attributes.entries.filter((entry) => entry.status === "published") ?? [];
  const [certificateTemplateId, setCertificateTemplateId] = useState(attrs.certificate_templates[0]?.id ?? "");
  const [certificateEvidenceId, setCertificateEvidenceId] = useState(publishedEvidence[0]?.id ?? "");
  const publishedCourseIds = new Set((courses?.data ?? []).filter((course) => course.attributes.status === "published").map((course) => course.id));

  useEffect(() => {
    if (!certificateTemplateId && attrs.certificate_templates.length) setCertificateTemplateId(attrs.certificate_templates[0].id);
    if (!certificateEvidenceId && publishedEvidence.length) setCertificateEvidenceId(publishedEvidence[0].id);
  }, [attrs.certificate_templates, certificateEvidenceId, certificateTemplateId, publishedEvidence]);

  const decidePackage = (packageId: string, decision: "approved" | "rejected") => runAction(`package-${decision}-${packageId}`, async () => { await client.decideLmsInteroperabilityPackage(packageId, decision); await reload(); }, `Interoperability package ${decision}; the immutable inspection evidence remains retained.`);
  const moderate = (postId: string, status: string, excerpt: string, decision: "visible" | "hidden" | "rejected") => runAction(`moderate-${decision}-${postId}`, async () => { const evidence = await sha256Hex(`${postId}\n${status}\n${excerpt}\n${decision}`); await client.moderateLearningDiscussionPost(postId, { event_key: schoolLearningIdempotencyKey("discussion-moderation"), decision, reason_code: "policy_review", evidence_checksum: evidence }); await reload(); }, `Discussion moderation decision '${decision}' recorded.`);
  const issueCertificate = () => runAction("issue-certificate", async () => {
    const template = attrs.certificate_templates.find((item) => item.id === certificateTemplateId);
    const evidence = publishedEvidence.find((item) => item.id === certificateEvidenceId);
    if (!template || !evidence || !publishedCourseIds.has(evidence.lms_course_id)) throw new Error("Choose a published certificate template and published gradebook evidence.");
    const issuanceKey = schoolLearningIdempotencyKey("certificate");
    const verificationHash = await sha256Hex(`${issuanceKey}\n${evidence.student_id}\n${evidence.lms_course_id}`);
    const evidenceChecksum = await sha256Hex(`${evidence.id}\n${evidence.student_id}\n${evidence.lms_course_id}\n${evidence.score_basis_points}\n${evidence.grading_version}`);
    await client.issueLearningCertificate(template.id, evidence.lms_course_id, { student_id: evidence.student_id, issuance_key: issuanceKey, verification_hash: verificationHash, evidence_checksum: evidenceChecksum });
    await reload();
  }, "Certificate issuance queued from published gradebook evidence.");

  return <div className="school-learning-stack">
    <section className="school-learning-grid two"><article className="school-learning-panel"><SectionHeading eyebrow="SCORM TRUST DESK" title="Interoperability review" detail="Only review-ready package metadata is shown. Artifact paths, manifests and storage credentials stay outside the browser." />{attrs.interoperability_review.length ? <div className="school-learning-list">{attrs.interoperability_review.map((item) => <article key={item.id}><div><strong>{item.course_code} · {item.course_title}</strong><small>{item.standard} {item.standard_version} · {item.package_key}</small></div><Status tone="amber">Review ready</Status>{attrs.capabilities.approve_package && <span className="school-learning-inline-actions"><button onClick={() => void decidePackage(item.id, "approved")} disabled={busyKey.includes(item.id)}>Approve</button><button className="danger" onClick={() => void decidePackage(item.id, "rejected")} disabled={busyKey.includes(item.id)}>Reject</button></span>}</article>)}</div> : <Unavailable label={attrs.capabilities.import_package ? "No package is waiting for approval. Browser upload is intentionally withheld until the tenant object-storage adapter is bound." : "No interoperability review queue is available for this role."} />}</article><article className="school-learning-panel"><SectionHeading eyebrow="LTI + XAPI" title="Verified adapter boundary" detail="Low-level nonce, JWT, actor-hash and statement-hash fields are not exposed as manual forms." /><div className="school-learning-control-list">{attrs.lti_tools.length ? attrs.lti_tools.map((tool) => <span key={tool.id}><CloudCog size={16} /><div><strong>{tool.tool_key}</strong><small>Enabled & verified · {tool.scopes.length} declared scope{tool.scopes.length === 1 ? "" : "s"}</small></div></span>) : <span><CloudCog size={16} /><div><strong>No verified LTI tool</strong><small>Official OIDC/JWT/JWKS binding remains an external provider acceptance gate.</small></div></span>}<span><Radio size={16} /><div><strong>xAPI ingestion</strong><small>{attrs.capabilities.ingest_xapi ? "Authorized adapter may ingest pseudonymous statements." : "This role cannot ingest xAPI statements."}</small></div></span></div></article></section>
    <section className="school-learning-grid two"><article className="school-learning-panel"><SectionHeading eyebrow="HUMAN GOVERNANCE" title="Discussion moderation" detail="Decisions append evidence and never expose author identifiers." />{attrs.moderation_queue.length ? <div className="school-learning-list moderation">{attrs.moderation_queue.map((post) => <article key={post.id}><div><strong>{post.discussion_title}</strong><small>{post.course_code} · {post.course_title} · {humanize(post.author_type)}</small><em>{post.body_excerpt}</em></div><Status tone={post.moderation_status === "visible" ? "green" : "amber"}>{humanize(post.moderation_status)}</Status><span className="school-learning-inline-actions"><button disabled={busyKey.includes(post.id)} onClick={() => void moderate(post.id, post.moderation_status, post.body_excerpt, "visible")}>Keep visible</button><button disabled={busyKey.includes(post.id)} onClick={() => void moderate(post.id, post.moderation_status, post.body_excerpt, "hidden")}>Hide</button><button className="danger" disabled={busyKey.includes(post.id)} onClick={() => void moderate(post.id, post.moderation_status, post.body_excerpt, "rejected")}>Reject</button></span></article>)}</div> : <Unavailable label="No discussion posts require this moderator's view." />}</article><article className="school-learning-panel school-learning-form"><SectionHeading eyebrow="VERIFIABLE ACHIEVEMENT" title="Certificate issuance" detail="Issuance is available only from published gradebook evidence and a published template; the server enforces maker-checker." />{attrs.certificate_templates.length && publishedEvidence.length ? <><div className="school-learning-form-grid"><label className="wide"><span>Certificate template</span><select value={certificateTemplateId} onChange={(event) => setCertificateTemplateId(event.target.value)}>{attrs.certificate_templates.map((template) => <option key={template.id} value={template.id}>{template.title} · v{template.version}</option>)}</select></label><label className="wide"><span>Published grade evidence</span><select value={certificateEvidenceId} onChange={(event) => setCertificateEvidenceId(event.target.value)}>{publishedEvidence.map((entry) => <option key={entry.id} value={entry.id}>{entry.student_number} · {entry.student_name} · {entry.course_code} · {formatBasisPoints(entry.score_basis_points)}</option>)}</select></label></div><button className="school-learning-primary" disabled={busyKey === "issue-certificate"} onClick={() => void issueCertificate()}>{busyKey === "issue-certificate" ? "Queueing…" : "Issue verified certificate"}</button></> : <div className="school-learning-boundary"><BadgeCheck size={17} /><span><strong>Certificate prerequisites not yet available</strong><small>A published template and published gradebook evidence must both exist in the current institution/session.</small></span></div>}</article></section>
    <section className="school-learning-panel"><SectionHeading eyebrow="REALTIME + DELIVERY WORKERS" title="Provider-owned execution boundary" detail="Realtime events, xAPI statements, LTI launches and channel delivery attempts are intentionally not represented as raw hash/credential forms." /><div className="school-learning-control-list horizontal"><span><Send size={16} /><div><strong>Realtime queue</strong><small>{attrs.capabilities.queue_realtime ? "Authorized worker boundary ready" : "Not authorized for this role"}</small></div></span><span><CloudCog size={16} /><div><strong>Provider conformance</strong><small>Sandbox receipts and official credentials remain external acceptance evidence.</small></div></span><span><ShieldCheck size={16} /><div><strong>Secret hygiene</strong><small>No secret reference value, raw destination or provider message ID is returned by workspace context.</small></div></span></div></section>
  </div>;
}

function TabButton({ active, onClick, icon, label }: { active: boolean; onClick: () => void; icon: React.ReactNode; label: string }) {
  return <button className={active ? "active" : ""} onClick={onClick}>{icon}<span>{label}</span></button>;
}

function SectionHeading({ eyebrow, title, detail }: { eyebrow: string; title: string; detail: string }) {
  return <header className="school-learning-section-heading"><div><small>{eyebrow}</small><h3>{title}</h3><p>{detail}</p></div></header>;
}

function Status({ tone, children }: { tone: Tone; children: React.ReactNode }) {
  return <span className={`school-learning-status ${tone}`}>{children}</span>;
}

function Unavailable({ label }: { label: string }) {
  return <div className="school-learning-empty"><ShieldCheck size={16} /><span>{label}</span></div>;
}

function hasPermission(session: SchoolSession, permission: string): boolean {
  return session.abilities.includes(`permission:${permission}`);
}

function formatBasisPoints(value: number): string {
  return `${(value / 100).toFixed(value % 100 === 0 ? 0 : 2)}%`;
}

function humanize(value: string): string {
  return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function providerLabel(value: string): string {
  if (value === "google_meet") return "Google Meet";
  if (value === "bigbluebutton") return "BigBlueButton";
  if (value === "zoom") return "Zoom";
  return humanize(value);
}

function formatDateTime(value: string): string {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

function toIso(value: string, label: string): string {
  if (!value) throw new Error(`${label} is required.`);
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) throw new Error(`${label} is invalid.`);
  return date.toISOString();
}
