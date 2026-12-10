"use client";

import { BadgeCheck, BookOpenCheck, ClipboardCheck, CloudCog, GraduationCap, MessageSquareText, Radio, RefreshCcw, ShieldCheck, Users, Video, Workflow, LockKeyhole, Plus } from "lucide-react";
import { useCallback, useEffect, useMemo, useState, type FormEvent, type ReactNode } from "react";
import type { CommunicationCampaignViewDocument, CommunicationTemplate, LearningAssessmentViewDocument, LearningCourseListDocument, LearningGradebookViewDocument, LearningOverviewDocument, LiveClassViewDocument } from "../packages/api-contracts/generated/typescript/lms-communications-client";
import type { SisPortalViewDocument, StudentCollectionDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import { loadSchoolLmsWorkspaceContext, schoolLearningIdempotencyKey, sha256Hex, strictPercentToBasisPoints, type SchoolLmsWorkspaceContextDocument } from "./school-lms-communications-runtime";
import type { SchoolSession } from "./school-session";

type LearningRouteId = "lms" | "communications";
type LearningTab = "overview" | "courses" | "assessments" | "gradebook" | "live" | "communications" | "extensions";
type ItemKind = "video" | "audio" | "document" | "link" | "scorm" | "xapi" | "lti" | "text" | "interactive";
type CapabilityMap = Record<string, boolean>;
type ActionRunner = (key: string, action: () => Promise<void>, notice: string) => Promise<void>;

export default function SchoolLmsCommunicationsWorkspace({ session, routeId }: { session: SchoolSession; routeId: LearningRouteId }) {
  const client = session.clients.learning;
  const [tab, setTab] = useState<LearningTab>(routeId === "communications" ? "communications" : "overview");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [withheld, setWithheld] = useState(0);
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
  const [notice, setNotice] = useState("");
  const [actionError, setActionError] = useState("");

  const staffStudentDirectory = hasPermission(session, "sis.students.read");
  const portalSelf = hasPermission(session, "sis.portal.self");

  const loadAll = useCallback(async () => {
    setLoading(true);
    setError("");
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
    const [a, b, c, d, e, f, g, h, i] = results;
    if (a.status === "fulfilled") setOverview(a.value);
    if (b.status === "fulfilled") setCourses(b.value);
    if (c.status === "fulfilled") setAssessments(c.value);
    if (d.status === "fulfilled") setGradebook(d.value);
    if (e.status === "fulfilled") setLiveClasses(e.value);
    if (f.status === "fulfilled") setCommunications(f.value);
    if (g.status === "fulfilled") setWorkspaceContext(g.value);
    if (h.status === "fulfilled") setStudents(h.value);
    if (i.status === "fulfilled") setPortal(i.value);
    const core = results.slice(0, 7);
    const failures = core.filter((result) => result.status === "rejected");
    setWithheld(failures.length);
    if (failures.length === core.length) {
      const first = failures[0];
      setError(first?.status === "rejected" && first.reason instanceof Error ? first.reason.message : "No authorized learning view could be loaded.");
    }
    setLoading(false);
  }, [client, portalSelf, session, staffStudentDirectory]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void loadAll(); }, 0);
    return () => window.clearTimeout(timer);
  }, [loadAll]);

  const capabilities = useMemo<CapabilityMap>(() => ({
    ...(overview?.data.attributes.capabilities ?? {}),
    ...(assessments?.data.attributes.capabilities ?? {}),
    ...(gradebook?.data.attributes.capabilities ?? {}),
    ...(liveClasses?.data.attributes.capabilities ?? {}),
    ...(communications?.data.attributes.capabilities ?? {}),
  }), [assessments, communications, gradebook, liveClasses, overview]);

  const runAction: ActionRunner = async (key, action, success) => {
    setBusyKey(key);
    setNotice("");
    setActionError("");
    try {
      await action();
      setNotice(success);
    } catch (cause) {
      setActionError(cause instanceof Error ? cause.message : "The requested learning action failed.");
    } finally {
      setBusyKey("");
    }
  };

  if (loading && !overview && !courses && !communications) return <State title="Loading live learning operations…" detail="Only authorized tenant-scoped records will be shown." />;
  if (error && !overview && !courses && !communications) return <State title="Learning workspace unavailable" detail={error} action={<button onClick={() => void loadAll()}>Retry</button>} />;

  const extensionAvailable = Boolean(workspaceContext && (Object.values(workspaceContext.data.attributes.capabilities).some(Boolean) || workspaceContext.data.attributes.interoperability_review.length || workspaceContext.data.attributes.moderation_queue.length));

  return <div className="school-learning-workspace">
    <header className="school-learning-hero"><div className="school-learning-hero-title"><span><GraduationCap size={21} /></span><div><small>SHARED SCHOOL SESSION · LIVE TENANT DATA</small><h2>{routeId === "communications" ? "Communications operations" : "LMS & learning operations"}</h2><p>Courses, assessment evidence, live classes and consent-aware communications use the same authenticated school context.</p></div></div><div className="school-learning-hero-actions"><Status tone="green">API connected</Status><button disabled={loading} onClick={() => void loadAll()}><RefreshCcw size={14} /> Refresh</button></div></header>
    <nav className="school-learning-tabs" aria-label="Learning workspace sections">
      <Tab active={tab === "overview"} onClick={() => setTab("overview")} icon={<GraduationCap size={15} />}>Overview</Tab>
      <Tab active={tab === "courses"} onClick={() => setTab("courses")} icon={<BookOpenCheck size={15} />}>Courses</Tab>
      <Tab active={tab === "assessments"} onClick={() => setTab("assessments")} icon={<ClipboardCheck size={15} />}>Assessments</Tab>
      <Tab active={tab === "gradebook"} onClick={() => setTab("gradebook")} icon={<BadgeCheck size={15} />}>Gradebook</Tab>
      <Tab active={tab === "live"} onClick={() => setTab("live")} icon={<Video size={15} />}>Live classes</Tab>
      <Tab active={tab === "communications"} onClick={() => setTab("communications")} icon={<MessageSquareText size={15} />}>Communications</Tab>
      {extensionAvailable && <Tab active={tab === "extensions"} onClick={() => setTab("extensions")} icon={<Workflow size={15} />}>Extensions & trust</Tab>}
    </nav>
    <div className="school-learning-assurance"><ShieldCheck size={15} /><span><strong>Minimum-disclosure boundary</strong><small>Provider secrets, raw destinations, meeting identifiers and unrelated learners never enter this browser workspace. {withheld ? `${withheld} role-restricted view${withheld === 1 ? " was" : "s were"} withheld.` : "All requested views were authorized."}</small></span></div>
    {actionError && <div className="school-learning-alert error">{actionError}</div>}
    {notice && <div className="school-learning-alert success">{notice}</div>}
    {tab === "overview" && <Overview overview={overview} onTab={setTab} />}
    {tab === "courses" && <Courses session={session} document={courses} students={students} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} />}
    {tab === "assessments" && <Assessments document={assessments} portal={portal} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "gradebook" && <Gradebook document={gradebook} />}
    {tab === "live" && <LiveClasses document={liveClasses} courses={courses} context={workspaceContext} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "communications" && <Communications session={session} document={communications} capabilities={capabilities} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
    {tab === "extensions" && workspaceContext && <Extensions context={workspaceContext} courses={courses} gradebook={gradebook} busyKey={busyKey} runAction={runAction} reload={loadAll} client={client} />}
  </div>;
}

function Overview({ overview, onTab }: { overview: LearningOverviewDocument | null; onTab: (tab: LearningTab) => void }) {
  if (!overview) return <Empty>No learning overview is available for this role.</Empty>;
  const data = overview.data.attributes;
  const cards: Array<[string, string, string, LearningTab, ReactNode]> = [
    ["Courses", `${data.courses.published}/${data.courses.total}`, "published", "courses", <BookOpenCheck key="courses" size={18} />],
    ["Enrollments", String(data.enrollments.active), `${percent(data.enrollments.average_progress_basis_points)} average progress`, "courses", <Users key="enrollments" size={18} />],
    ["Submissions", String(data.assessments.submitted), `${data.assessments.graded} graded`, "assessments", <ClipboardCheck key="assessment" size={18} />],
    ["Live classes", String(data.live_classes.scheduled), `${data.live_classes.completed} completed`, "live", <Video key="live" size={18} />],
    ["Campaigns", String(data.communications.visible_campaigns), `${data.communications.awaiting_decision} awaiting decision`, "communications", <MessageSquareText key="comms" size={18} />],
  ];
  return <section className="school-learning-kpis">{cards.map(([label, value, detail, target, icon]) => <button key={label} onClick={() => onTab(target)}><span>{icon}</span><small>{label}</small><strong>{value}</strong><em>{detail}</em></button>)}</section>;
}

function Courses({ session, document, students, capabilities, busyKey, runAction, reload }: { session: SchoolSession; document: LearningCourseListDocument | null; students: StudentCollectionDocument | null; capabilities: CapabilityMap; busyKey: string; runAction: ActionRunner; reload: () => Promise<void> }) {
  const [draft, setDraft] = useState({ code: "", title: "", summary: "", sectionTitle: "Module 1", itemTitle: "Introduction", itemKind: "text" as ItemKind });
  const [enrollment, setEnrollment] = useState({ courseId: "", studentId: "" });
  const rows = document?.data ?? [];
  const selectedCourseId = enrollment.courseId || rows[0]?.id || "";
  const selectedStudentId = enrollment.studentId || students?.data[0]?.id || "";

  const createCourse = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("create-course", async () => {
      if (!draft.code.trim() || !draft.title.trim() || !draft.sectionTitle.trim() || !draft.itemTitle.trim()) throw new Error("Course code, title, section and first learning item are required.");
      await session.clients.learning.createLmsCourse({ code: draft.code.trim(), title: draft.title.trim(), summary: draft.summary.trim() || null, sections: [{ title: draft.sectionTitle.trim(), items: [{ kind: draft.itemKind, title: draft.itemTitle.trim(), required: true }] }] });
      setDraft({ code: "", title: "", summary: "", sectionTitle: "Module 1", itemTitle: "Introduction", itemKind: "text" });
      await reload();
    }, "Course draft created from the shared School session.");
  };
  const enroll = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("enroll-student", async () => {
      if (!selectedCourseId || !selectedStudentId) throw new Error("Choose a course and active student.");
      await session.clients.learning.enrollLmsStudent(selectedCourseId, { student_id: selectedStudentId, enrollment_key: schoolLearningIdempotencyKey("lms-enrollment") });
      await reload();
    }, "Student enrolled in the selected course.");
  };

  return <div className="school-learning-stack">
    {(capabilities.create_course || capabilities.manage_enrollments) && <section className="school-learning-grid two">
      {capabilities.create_course && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void createCourse(event)}><Heading eyebrow="VERSIONED CONTENT" title="Create course draft" detail="The first section and learning item are created atomically; publication remains a separate authority." /><div className="school-learning-form-grid"><Field label="Course code"><input value={draft.code} onChange={(event) => setDraft({ ...draft, code: event.target.value })} /></Field><Field label="Course title"><input value={draft.title} onChange={(event) => setDraft({ ...draft, title: event.target.value })} /></Field><Field wide label="Summary"><textarea value={draft.summary} onChange={(event) => setDraft({ ...draft, summary: event.target.value })} /></Field><Field label="First section"><input value={draft.sectionTitle} onChange={(event) => setDraft({ ...draft, sectionTitle: event.target.value })} /></Field><Field label="Learning item"><input value={draft.itemTitle} onChange={(event) => setDraft({ ...draft, itemTitle: event.target.value })} /></Field><Field label="Item type"><select value={draft.itemKind} onChange={(event) => setDraft({ ...draft, itemKind: event.target.value as ItemKind })}>{["text", "video", "audio", "document", "link", "interactive", "scorm", "xapi", "lti"].map((kind) => <option key={kind} value={kind}>{humanize(kind)}</option>)}</select></Field></div><Primary busy={busyKey === "create-course"}>Create draft</Primary></form>}
      {capabilities.manage_enrollments && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void enroll(event)}><Heading eyebrow="COHORT ENROLLMENT" title="Enroll active student" detail="Student and course choices are human-readable; replay identity is generated automatically." />{students?.data.length ? <div className="school-learning-form-grid"><Field wide label="Course"><select value={selectedCourseId} onChange={(event) => setEnrollment({ ...enrollment, courseId: event.target.value })}>{rows.map((course) => <option key={course.id} value={course.id}>{course.attributes.code} · {course.attributes.title}</option>)}</select></Field><Field wide label="Student"><select value={selectedStudentId} onChange={(event) => setEnrollment({ ...enrollment, studentId: event.target.value })}>{students.data.map((student) => <option key={student.id} value={student.id}>{student.attributes.student_number} · {student.attributes.given_name} {student.attributes.family_name ?? ""}</option>)}</select></Field></div> : <Boundary title="Student directory permission required">Enrollment authority exists, but this role cannot browse SIS students, so no raw student identifier field is exposed.</Boundary>}<Primary busy={busyKey === "enroll-student"} disabled={!students?.data.length}>Enroll student</Primary></form>}
    </section>}
    <section className="school-learning-panel"><Heading eyebrow="LIVE COURSE REGISTER" title="Courses & content graph" detail={`${document?.meta.total ?? rows.length} course records in the current role scope.`} />{rows.length ? <div className="school-learning-list">{rows.map((course) => <article key={course.id}><div><strong>{course.attributes.code} · {course.attributes.title}</strong><small>{course.attributes.teacher_name ?? "Unassigned teacher"} · {course.attributes.enrollment_count} enrollments · {percent(course.attributes.average_progress_basis_points)} progress · {course.attributes.sections.length} sections</small></div><Status tone={course.attributes.status === "published" ? "green" : "amber"}>{humanize(course.attributes.status)}</Status>{capabilities.publish_course && course.attributes.status === "draft" && <button className="school-learning-link" disabled={busyKey === `publish-${course.id}`} onClick={() => void runAction(`publish-${course.id}`, async () => { await session.clients.learning.publishLmsCourse(course.id); await reload(); }, "Course published after server governance checks.")}>Publish</button>}</article>)}</div> : <Empty>No courses are visible for this role.</Empty>}</section>
  </div>;
}

function Assessments({ document, portal, capabilities, busyKey, runAction, reload, client }: { document: LearningAssessmentViewDocument | null; portal: SisPortalViewDocument | null; capabilities: CapabilityMap; busyKey: string; runAction: ActionRunner; reload: () => Promise<void>; client: SchoolSession["clients"]["learning"] }) {
  const [scores, setScores] = useState<Record<string, string>>({});
  const [publish, setPublish] = useState<Record<string, boolean>>({});
  if (!document) return <Empty>Assessment view is not available for this role.</Empty>;
  const data = document.data.attributes;
  const linkedStudent = portal?.data.attributes.role_type === "student" ? portal.data.attributes.students[0] : null;
  return <div className="school-learning-stack"><section className="school-learning-grid two"><article className="school-learning-panel"><Heading eyebrow="ASSIGNMENTS" title="Submission queue" detail={`${data.assignments.length} assignments · ${data.submissions.length} visible submissions`} />{data.submissions.length ? <div className="school-learning-list">{data.submissions.map((submission) => <article key={submission.id}><div><strong>{submission.student_name}</strong><small>{submission.student_number} · Attempt {submission.attempt_number} · {humanize(submission.status)}</small></div>{capabilities.grade_submission ? <div className="school-learning-grade-action"><input aria-label={`Score for ${submission.student_name}`} inputMode="decimal" placeholder="0–100" value={scores[submission.id] ?? ""} onChange={(event) => setScores({ ...scores, [submission.id]: event.target.value })} /><label><input type="checkbox" checked={publish[submission.id] ?? false} onChange={(event) => setPublish({ ...publish, [submission.id]: event.target.checked })} /> Publish</label><button disabled={busyKey === `grade-${submission.id}`} onClick={() => void runAction(`grade-${submission.id}`, async () => { await client.gradeLmsSubmission(submission.id, { score_basis_points: strictPercentToBasisPoints(scores[submission.id] ?? ""), grading_version: submission.grading_version + 1, publish: publish[submission.id] ?? false }); await reload(); }, "Grade recorded with the next optimistic grading version.")}>Grade</button></div> : <Status tone="blue">{submission.score_basis_points === null ? "Submitted" : percent(submission.score_basis_points)}</Status>}</article>)}</div> : <Empty>No assignment submissions are visible.</Empty>}</article><article className="school-learning-panel"><Heading eyebrow="QUIZZES" title="Attempt evidence" detail={`${data.quizzes.length} quizzes · ${data.quiz_attempts.length} attempts`} />{data.quiz_attempts.length ? <div className="school-learning-list">{data.quiz_attempts.map((attempt) => <article key={attempt.id}><div><strong>{attempt.student_name}</strong><small>{attempt.student_number} · Attempt {attempt.attempt_number} · {humanize(attempt.status)}</small></div><Status tone={attempt.score_basis_points === null ? "amber" : "blue"}>{attempt.score_basis_points === null ? "In progress" : percent(attempt.score_basis_points)}</Status></article>)}</div> : <Empty>No quiz attempts are visible.</Empty>}</article></section>{linkedStudent && (capabilities.submit_assignment || capabilities.submit_quiz) && <Boundary title="Learner submission identity resolved">{linkedStudent.attributes.student_number} · {linkedStudent.attributes.given_name}. Assignment artifacts and quiz scoring remain behind the object-storage / quiz-engine boundary; this workspace does not ask learners for storage paths, hashes or self-awarded scores.</Boundary>}</div>;
}

function Gradebook({ document }: { document: LearningGradebookViewDocument | null }) {
  if (!document) return <Empty>Gradebook view is not available for this role.</Empty>;
  return <section className="school-learning-panel"><Heading eyebrow="VERSIONED SCORE EVIDENCE" title="Course gradebook" detail="Published gradebook evidence is the trusted prerequisite for certificate issuance; score transport remains integer basis points." />{document.data.attributes.entries.length ? <div className="school-learning-list">{document.data.attributes.entries.map((entry) => <article key={entry.id}><div><strong>{entry.student_number} · {entry.student_name}</strong><small>{entry.course_code} · {entry.course_title} · {humanize(entry.source_type)} · grading v{entry.grading_version}</small></div><strong>{percent(entry.score_basis_points)}</strong><Status tone={entry.status === "published" ? "green" : "amber"}>{humanize(entry.status)}</Status></article>)}</div> : <Empty>No gradebook entries are visible.</Empty>}</section>;
}

function LiveClasses({ document, courses, context, busyKey, runAction, reload, client }: { document: LiveClassViewDocument | null; courses: LearningCourseListDocument | null; context: SchoolLmsWorkspaceContextDocument | null; busyKey: string; runAction: ActionRunner; reload: () => Promise<void>; client: SchoolSession["clients"]["learning"] }) {
  const [form, setForm] = useState({ providerId: "", courseId: "", title: "", timezone: "Asia/Karachi", startsAt: "", endsAt: "", joinPolicy: "enrolled_only", recordingPolicy: "disabled" });
  const providers = context?.data.attributes.provider_profiles ?? [];
  const rows = courses?.data ?? [];
  const providerId = form.providerId || providers[0]?.id || "";
  const courseId = form.courseId || rows[0]?.id || "";
  const schedule = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("schedule-live", async () => {
      const provider = providers.find((item) => item.id === providerId);
      if (!provider || !courseId || !form.title.trim()) throw new Error("Choose an enabled provider, course and session title.");
      await client.scheduleLiveClass({ live_provider_profile_id: provider.id, lms_course_id: courseId, external_event_key: schoolLearningIdempotencyKey("live-class"), provider: provider.provider, title: form.title.trim(), timezone: form.timezone, starts_at: toIso(form.startsAt, "Start time"), ends_at: toIso(form.endsAt, "End time"), join_policy: form.joinPolicy as "enrolled_only" | "section_only" | "invited_only" | "staff_only", recording_policy: form.recordingPolicy as "disabled" | "teacher_only" | "enrolled_until_expiry" });
      setForm((current) => ({ ...current, title: "", startsAt: "", endsAt: "" }));
      await reload();
    }, "Live class scheduled against the selected non-secret provider profile.");
  };
  return <div className="school-learning-stack">{context?.data.attributes.capabilities.schedule_live_class && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void schedule(event)}><Heading eyebrow="PROVIDER-ISOLATED SCHEDULING" title="Schedule live class" detail="The browser receives only enabled provider profile references; provider credentials and meeting IDs stay server-side." />{providers.length ? <div className="school-learning-form-grid"><Field label="Provider"><select value={providerId} onChange={(event) => setForm({ ...form, providerId: event.target.value })}>{providers.map((provider) => <option key={provider.id} value={provider.id}>{providerLabel(provider.provider)} · config v{provider.configuration_version}</option>)}</select></Field><Field label="Course"><select value={courseId} onChange={(event) => setForm({ ...form, courseId: event.target.value })}>{rows.map((course) => <option key={course.id} value={course.id}>{course.attributes.code} · {course.attributes.title}</option>)}</select></Field><Field wide label="Session title"><input value={form.title} onChange={(event) => setForm({ ...form, title: event.target.value })} /></Field><Field label="Starts"><input type="datetime-local" value={form.startsAt} onChange={(event) => setForm({ ...form, startsAt: event.target.value })} /></Field><Field label="Ends"><input type="datetime-local" value={form.endsAt} onChange={(event) => setForm({ ...form, endsAt: event.target.value })} /></Field><Field label="Timezone"><input value={form.timezone} onChange={(event) => setForm({ ...form, timezone: event.target.value })} /></Field><Field label="Join policy"><select value={form.joinPolicy} onChange={(event) => setForm({ ...form, joinPolicy: event.target.value })}><option value="enrolled_only">Enrolled only</option><option value="invited_only">Invited only</option><option value="staff_only">Staff only</option></select></Field><Field label="Recording"><select value={form.recordingPolicy} onChange={(event) => setForm({ ...form, recordingPolicy: event.target.value })}><option value="disabled">Disabled</option><option value="teacher_only">Teacher only</option><option value="enrolled_until_expiry">Enrolled until expiry</option></select></Field></div> : <Boundary title="No enabled provider profile">Bind and verify an official Zoom, Google Meet or BigBlueButton profile through secret references before scheduling. No credential field is exposed here.</Boundary>}<Primary busy={busyKey === "schedule-live"} disabled={!providers.length || !rows.length}>Schedule class</Primary></form>}<section className="school-learning-panel"><Heading eyebrow="LIVE SESSION REGISTER" title="Sessions & attendance evidence" detail="Join/leave evidence is aggregated without exposing meeting IDs or participant hashes." />{document?.data.attributes.sessions.length ? <div className="school-learning-list">{document.data.attributes.sessions.map((item) => <article key={item.id}><span className="school-learning-list-icon"><Radio size={16} /></span><div><strong>{item.title}</strong><small>{providerLabel(item.provider)} · {dateTime(item.starts_at)} · {item.course_code ?? item.section_code ?? "Scoped audience"}</small></div><strong>{item.attendance.joined_events} joins</strong><Status tone={item.status === "completed" ? "green" : "blue"}>{humanize(item.status)}</Status></article>)}</div> : <Empty>No live sessions are visible.</Empty>}</section></div>;
}

function Communications({ session, document, capabilities, busyKey, runAction, reload, client }: { session: SchoolSession; document: CommunicationCampaignViewDocument | null; capabilities: CapabilityMap; busyKey: string; runAction: ActionRunner; reload: () => Promise<void>; client: SchoolSession["clients"]["learning"] }) {
  const [templates, setTemplates] = useState<CommunicationTemplate[]>([]);
  const [receipts, setReceipts] = useState<import('../packages/api-contracts/generated/typescript/lms-communications-client').CommunicationDeliveryReceipt[]>([]);
  const [receiptState, setReceiptState] = useState({ loading: false, error: '' });
  const [templateState, setTemplateState] = useState({ loading: false, error: "" });
  const [profile, setProfile] = useState<{ id: string; mode: "sandbox"; status: string; verified_at: string | null; has_credentials: boolean; configuration_version: number } | null>(null);
  const [serviceActors, setServiceActors] = useState<Array<{ id: string; label: string }>>([]);
  const [credentialForm, setCredentialForm] = useState({ merchant: "", token: "", serviceActorId: "" });
  const [templateForm, setTemplateForm] = useState({ key: "", body: "" });
  const [editing, setEditing] = useState<{ id: string; body: string } | null>(null);
  const [form, setForm] = useState({ name: "", kind: "announcement", templateKey: "", consentBasis: "contract", timezone: "Asia/Karachi", quietStart: "20:00", quietEnd: "08:00", scheduledFor: "", channels: ["sms"] as string[] });
  const toggle = (channel: string) => setForm((current) => ({ ...current, channels: current.channels.includes(channel) ? current.channels.filter((item) => item !== channel) : [...current.channels, channel] }));
  const refreshReceipts = useCallback(async () => {
    if (!hasPermission(session, "communications.delivery_receipts.read")) return;
    setReceiptState({ loading: true, error: '' });
    try {
      const campaigns = (document?.data.attributes.campaigns ?? []).slice(0, 25);
      const pages = await Promise.all(campaigns.map((campaign) => client.getCommunicationDeliveryReceipts({ campaignId: campaign.id, perPage: 100 })));
      setReceipts(pages.flatMap((page) => page.data));
      setReceiptState({ loading: false, error: '' });
    } catch (cause) { setReceiptState({ loading: false, error: cause instanceof Error ? cause.message : 'Delivery receipts could not be loaded.' }); }
  }, [client, document, session]);
  useEffect(() => { void refreshReceipts(); }, [refreshReceipts]);
  const refreshAdmin = useCallback(async () => {
    setTemplateState({ loading: true, error: "" });
    const canReadTemplates = capabilities.manage_templates || capabilities.publish_templates;
    const canReadProvider = capabilities.manage_providers && capabilities.manage_finance_gateways;
    const [templateResult, profileResult] = await Promise.allSettled([
      canReadTemplates ? client.getCommunicationTemplates() : Promise.resolve({ data: [] as CommunicationTemplate[] }),
      canReadProvider ? client.getSendqonSandboxProfile() : Promise.resolve({ data: { profile: null, service_actors: [] as Array<{ id: string; label: string }> } }),
    ]);
    if (templateResult.status === "fulfilled") setTemplates(templateResult.value.data);
    if (profileResult.status === "fulfilled") {
      setProfile(profileResult.value.data.profile);
      setServiceActors(profileResult.value.data.service_actors);
    }
    const failures = [templateResult, profileResult].filter((result) => result.status === "rejected");
    setTemplateState({
      loading: false,
      error: failures.length ? "Some communication settings are unavailable to this role. Authorized sections remain usable." : "",
    });
  }, [capabilities.manage_finance_gateways, capabilities.manage_providers, capabilities.manage_templates, capabilities.publish_templates, client]);
  useEffect(() => { void refreshAdmin(); }, [refreshAdmin]);
  const createTemplate = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("create-sms-template", async () => {
      if (!templateForm.key.trim() || !templateForm.body.trim()) throw new Error("Template key and message body are required.");
      await client.createCommunicationTemplate({ template_key: templateForm.key.trim(), channel: "sms", body: templateForm.body.trim() });
      setTemplateForm({ key: "", body: "" });
      await refreshAdmin();
    }, "Encrypted SMS template saved as draft. A different authorized checker must publish it.");
  };
  const saveTemplate = async (event: FormEvent) => {
    event.preventDefault();
    if (!editing || !templates.some((item) => item.id === editing.id && item.can_edit)) return;
    const draft = editing;
    await runAction("update-template-" + draft.id, async () => {
      if (!draft.body.trim()) throw new Error("Template body is required.");
      await client.updateCommunicationTemplate(draft.id, { body: draft.body.trim() });
      setEditing(null);
      await refreshAdmin();
    }, "Draft template updated.");
  };
  const publishTemplate = (id: string) => runAction("publish-template-" + id, async () => {
    await client.publishCommunicationTemplate(id);
    await refreshAdmin();
  }, "Template published by a separate authorized checker.");
  const provision = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("provision-sendqon-sandbox", async () => {
      if (credentialForm.token.trim().length < 16 || !credentialForm.merchant.trim() || !credentialForm.serviceActorId) throw new Error("Enter the tenant Sendqon API token, workspace reference and select the dedicated gateway worker.");
      const result = await client.provisionSendqonSandbox({ api_token: credentialForm.token, merchant_reference: credentialForm.merchant.trim(), service_actor_id: credentialForm.serviceActorId });
      setProfile(result.data);
      setCredentialForm({ merchant: "", token: "", serviceActorId: "" });
    }, "Sandbox credentials encrypted and saved. The profile remains disabled; no production activation or send is enabled.");
  };
  const createCampaign = async (event: FormEvent) => {
    event.preventDefault();
    await runAction("create-campaign", async () => {
      const template = templates.find((item) => item.template_key === form.templateKey && item.channel === "sms" && item.status === "published");
      if (!form.name.trim() || !template || !form.channels.length) throw new Error("Choose a published SMS template and complete campaign details.");
      await client.createCommunicationCampaign({
        name: form.name.trim(), kind: form.kind as "announcement" | "course_update" | "absence" | "result" | "emergency",
        template_key: template.template_key, content_checksum: template.content_checksum, channels: ["sms"],
        audience_filters: {}, consent_basis: form.consentBasis as "contract" | "legitimate_interest" | "explicit_consent" | "vital_interest",
        timezone: form.timezone, quiet_hours_start: form.quietStart || null, quiet_hours_end: form.quietEnd || null,
        scheduled_for: toIso(form.scheduledFor, "Scheduled time"),
      });
      setForm((current) => ({ ...current, name: "", scheduledFor: "" }));
      await reload();
    }, "Campaign created as a governed draft using a published SMS template.");
  };
  return <div className="school-learning-stack">
    <section className="school-learning-panel">
      <Heading eyebrow="SENDQON · TENANT INTEGRATION" title="SMS provider settings" detail="Each school provisions its own Sendqon credentials. This slice stores sandbox credentials only; production activation is owner-gated." />
      <div className="school-learning-list">
        <article><div><strong>Sendqon SMS · Sandbox</strong><small>{profile && profile.has_credentials ? "Tenant credentials are stored encrypted." : "No tenant Sendqon credentials configured."} Provider: Sendqon only.</small></div><Status tone={profile && profile.status === "active" ? "green" : "amber"}>{profile ? profile.status : "Not configured"}</Status><span><LockKeyhole size={16}/></span></article>
      </div>
      {capabilities.manage_providers && capabilities.manage_finance_gateways && <form className="school-learning-form" onSubmit={(event) => void provision(event)}>
        <div className="school-learning-form-grid">
          <Field label="Sendqon workspace reference"><input required value={credentialForm.merchant} onChange={(event) => setCredentialForm({ ...credentialForm, merchant: event.target.value })} autoComplete="off" /></Field>
          <Field label="Sendqon API token"><input required type="password" value={credentialForm.token} onChange={(event) => setCredentialForm({ ...credentialForm, token: event.target.value })} autoComplete="new-password" /></Field>
          <Field label="Dedicated gateway worker"><select required value={credentialForm.serviceActorId} onChange={(event) => setCredentialForm({ ...credentialForm, serviceActorId: event.target.value })}><option value="">Select authorized worker</option>{serviceActors.map((actor) => <option key={actor.id} value={actor.id}>{actor.label}</option>)}</select></Field>
        </div>
        <div className="school-learning-state"><strong>Sandbox-only provisioning</strong><small>Credentials are submitted directly to the tenant API and encrypted at rest. Saving rotates and disables the profile. No test send, production activation, default credential or fallback is performed.</small></div>
        <Primary busy={busyKey === "provision-sendqon-sandbox"}>Save sandbox credentials</Primary>
      </form>}
    </section>
    <section className="school-learning-panel">
      <Heading eyebrow="MESSAGE LIBRARY · SMS" title="Template administration" detail="Draft templates are encrypted at rest. Publishing requires a different authorized checker. Published templates become selectable for SMS campaigns." />
      {templateState.error && <div className="school-learning-state error">{templateState.error}</div>}
      {templateState.loading && <div className="school-learning-empty">Loading tenant templates…</div>}
      {capabilities.manage_templates && <form className="school-learning-form" onSubmit={(event) => void createTemplate(event)}>
        <div className="school-learning-form-grid">
          <Field label="Template key"><input required value={templateForm.key} onChange={(event) => setTemplateForm({ ...templateForm, key: event.target.value })} placeholder="fee-reminder" /></Field>
          <Field label="Channel"><select value="sms" disabled><option value="sms">SMS · Sendqon</option></select></Field>
          <Field wide label="Message body"><textarea required maxLength={1000} value={templateForm.body} onChange={(event) => setTemplateForm({ ...templateForm, body: event.target.value })} /></Field>
        </div>
        <Primary busy={busyKey === "create-sms-template"}><Plus size={14}/> Save template draft</Primary>
      </form>}
      {templates.length ? <div className="school-learning-list campaigns">{templates.map((template) => <article key={template.id}>
        <div><strong>{template.template_key} · {template.channel.toUpperCase()}</strong><small>{template.body} · Version {template.version}</small></div>
        <Status tone={template.status === "published" ? "green" : "amber"}>{template.status}</Status>
        <span className="school-learning-inline-actions">
          {template.can_edit && <button disabled={Boolean(busyKey) || templateState.loading} onClick={() => setEditing({ id: template.id, body: template.body })}>Edit</button>}
          {template.can_publish && <button disabled={Boolean(busyKey) || templateState.loading || editing?.id === template.id} onClick={() => void publishTemplate(template.id)}>Publish</button>}
        </span>
      </article>)}</div> : <Empty>No SMS templates configured for this tenant.</Empty>}
      {editing && templates.some((item) => item.id === editing.id && item.can_edit) && <form className="school-learning-form" onSubmit={(event) => void saveTemplate(event)}>
        <Field wide label="Edit draft message"><textarea required maxLength={1000} value={editing.body} disabled={Boolean(busyKey)} onChange={(event) => setEditing({ ...editing, body: event.target.value })} /></Field>
        <div className="school-learning-inline-actions"><button type="submit" disabled={Boolean(busyKey) || templateState.loading || !editing.body.trim()}>Save draft</button><button type="button" disabled={Boolean(busyKey)} onClick={() => setEditing(null)}>Cancel</button></div>
      </form>}
    </section>
    {capabilities.create_campaign && <form className="school-learning-panel school-learning-form" onSubmit={(event) => void createCampaign(event)}>
      <Heading eyebrow="CONSENT + QUIET HOURS" title="Create governed campaign" detail="Select a published SMS template. Recipients are resolved only by the tenant-scoped worker after maker-checker approval." />
      <div className="school-learning-form-grid">
        <Field label="Campaign name"><input value={form.name} onChange={(event) => setForm({ ...form, name: event.target.value })} /></Field>
        <Field label="Kind"><select value={form.kind} onChange={(event) => setForm({ ...form, kind: event.target.value })}>{["announcement", "course_update", "absence", "result", "emergency"].map((kind) => <option key={kind} value={kind}>{humanize(kind)}</option>)}</select></Field>
        <Field label="Published SMS template"><select required value={form.templateKey} onChange={(event) => setForm({ ...form, templateKey: event.target.value })}><option value="">Select published template</option>{templates.filter((item) => item.status === "published" && item.channel === "sms").map((item) => <option key={item.id} value={item.template_key}>{item.template_key} · v{item.version}</option>)}</select></Field>
        <Field label="Consent basis"><select value={form.consentBasis} onChange={(event) => setForm({ ...form, consentBasis: event.target.value })}><option value="contract">Contract</option><option value="legitimate_interest">Legitimate interest</option><option value="explicit_consent">Explicit consent</option><option value="vital_interest">Vital interest</option></select></Field>
        <Field label="Scheduled for"><input required type="datetime-local" value={form.scheduledFor} onChange={(event) => setForm({ ...form, scheduledFor: event.target.value })} /></Field>
        <Field label="Timezone"><input required value={form.timezone} onChange={(event) => setForm({ ...form, timezone: event.target.value })} /></Field>
        <Field label="Quiet hours start"><input type="time" value={form.quietStart} onChange={(event) => setForm({ ...form, quietStart: event.target.value })} /></Field>
        <Field label="Quiet hours end"><input type="time" value={form.quietEnd} onChange={(event) => setForm({ ...form, quietEnd: event.target.value })} /></Field>
        <div className="wide school-learning-checks">{["sms"].map((channel) => <label key={channel}><input type="checkbox" checked={form.channels.includes(channel)} onChange={() => toggle(channel)} /> {humanize(channel)}</label>)}</div>
      </div>
      <Primary busy={busyKey === "create-campaign"}>Create campaign draft</Primary>
    </form>}
    <section className="school-learning-panel">
      <Heading eyebrow="DELIVERY RECEIPTS" title="Per-message provider receipts" detail="Tenant-scoped Sendqon receipt status; raw callback payloads, provider message IDs and recipient destinations remain server-side." />
      <div className="school-learning-inline-actions"><button type="button" disabled={receiptState.loading} onClick={() => void refreshReceipts()}>Refresh receipts</button><span>{receipts.length} receipts loaded</span></div>
      {receiptState.error && <div className="school-learning-state error">{receiptState.error}</div>}
      {receiptState.loading && <div className="school-learning-empty">Loading delivery receipts…</div>}
      {!receiptState.loading && receipts.length === 0 && <Empty>No delivery receipts are available in this tenant scope.</Empty>}
      {receipts.length > 0 && <div className="school-learning-list campaigns">{receipts.map((receipt) => <article key={receipt.id}><div><strong>{receipt.campaign_name}</strong><small>Delivery {receipt.delivery_id.slice(0, 8)} · {dateTime(receipt.received_at)} · {receipt.provider}</small></div><Status tone={receipt.status === "delivered" ? "green" : receipt.status === "failed" ? "amber" : "blue"}>{humanize(receipt.status)}</Status><small>{receipt.failure_code ?? receipt.delivery_status}</small></article>)}</div>}
    </section>
    <section className="school-learning-panel">
      <Heading eyebrow="DELIVERY GOVERNANCE" title="Campaigns & receipts" detail="Delivery summaries are aggregate evidence; raw addresses and provider message IDs are never shown." />
      {document?.data.attributes.campaigns.length ? <div className="school-learning-list campaigns">{document.data.attributes.campaigns.map((campaign) => <article key={campaign.id}><div><strong>{campaign.name}</strong><small>{humanize(campaign.kind)} · {campaign.channels.map(humanize).join(" · ")} · {campaign.delivery_summary.map((item) => humanize(item.channel) + " " + humanize(item.status) + " " + item.count).join(" · ") || "No receipts yet"}</small></div><Status tone={campaign.status === "draft" ? "amber" : "green"}>{humanize(campaign.status)}</Status>{capabilities.approve_campaign && campaign.status === "draft" && <span className="school-learning-inline-actions"><button disabled={busyKey.includes(campaign.id)} onClick={() => void runAction("approve-" + campaign.id, async () => { await client.decideCommunicationCampaign(campaign.id, "approved"); await reload(); }, "Campaign approved by the authorized checker.")}>Approve</button><button className="danger" disabled={busyKey.includes(campaign.id)} onClick={() => void runAction("reject-" + campaign.id, async () => { await client.decideCommunicationCampaign(campaign.id, "rejected"); await reload(); }, "Campaign rejected and retained as governance evidence.")}>Reject</button></span>}</article>)}</div> : <Empty>No campaigns are visible for this role.</Empty>}
    </section>
  </div>;
}
function Extensions({ context, courses, gradebook, busyKey, runAction, reload, client }: { context: SchoolLmsWorkspaceContextDocument; courses: LearningCourseListDocument | null; gradebook: LearningGradebookViewDocument | null; busyKey: string; runAction: ActionRunner; reload: () => Promise<void>; client: SchoolSession["clients"]["learning"] }) {
  const attrs = context.data.attributes;
  const publishedEvidence = gradebook?.data.attributes.entries.filter((entry) => entry.status === "published") ?? [];
  const [templateChoice, setTemplateChoice] = useState("");
  const [evidenceChoice, setEvidenceChoice] = useState("");
  const templateId = templateChoice || attrs.certificate_templates[0]?.id || "";
  const evidenceId = evidenceChoice || publishedEvidence[0]?.id || "";
  const publishedCourseIds = new Set((courses?.data ?? []).filter((course) => course.attributes.status === "published").map((course) => course.id));
  const decidePackage = (id: string, decision: "approved" | "rejected") => runAction(`package-${decision}-${id}`, async () => { await client.decideLmsInteroperabilityPackage(id, decision); await reload(); }, `Interoperability package ${decision}.`);
  const moderate = (post: SchoolLmsWorkspaceContextDocument["data"]["attributes"]["moderation_queue"][number], decision: "visible" | "hidden" | "rejected") => runAction(`moderate-${decision}-${post.id}`, async () => { await client.moderateLearningDiscussionPost(post.id, { event_key: schoolLearningIdempotencyKey("discussion-moderation"), decision, reason_code: "policy_review", evidence_checksum: await sha256Hex(`${post.id}
${post.moderation_status}
${post.body_excerpt}
${decision}`) }); await reload(); }, `Discussion decision '${decision}' recorded.`);
  const issue = () => runAction("issue-certificate", async () => {
    const template = attrs.certificate_templates.find((item) => item.id === templateId);
    const evidence = publishedEvidence.find((item) => item.id === evidenceId);
    if (!template || !evidence || !publishedCourseIds.has(evidence.lms_course_id)) throw new Error("Choose a published template and published gradebook evidence.");
    const issuanceKey = schoolLearningIdempotencyKey("certificate");
    await client.issueLearningCertificate(template.id, evidence.lms_course_id, { student_id: evidence.student_id, issuance_key: issuanceKey, verification_hash: await sha256Hex(`${issuanceKey}
${evidence.student_id}
${evidence.lms_course_id}`), evidence_checksum: await sha256Hex(`${evidence.id}
${evidence.student_id}
${evidence.lms_course_id}
${evidence.score_basis_points}
${evidence.grading_version}`) });
    await reload();
  }, "Certificate issuance queued from published gradebook evidence.");

  return <div className="school-learning-stack"><section className="school-learning-grid two"><article className="school-learning-panel"><Heading eyebrow="SCORM TRUST DESK" title="Interoperability review" detail="Review-ready metadata only; package paths and manifest evidence remain server-side." />{attrs.interoperability_review.length ? <div className="school-learning-list">{attrs.interoperability_review.map((item) => <article key={item.id}><div><strong>{item.course_code} · {item.course_title}</strong><small>{item.standard} {item.standard_version} · {item.package_key}</small></div><Status tone="amber">Review ready</Status><span className="school-learning-inline-actions"><button onClick={() => void decidePackage(item.id, "approved")}>Approve</button><button className="danger" onClick={() => void decidePackage(item.id, "rejected")}>Reject</button></span></article>)}</div> : <Empty>No interoperability package is waiting for review. Browser package upload is withheld until tenant object storage is bound.</Empty>}</article><article className="school-learning-panel"><Heading eyebrow="LTI + XAPI" title="Verified adapter boundary" detail="Nonce, JWT, actor hash and statement hash controls are not exposed as manual forms." /><div className="school-learning-control-list">{attrs.lti_tools.length ? attrs.lti_tools.map((tool) => <span key={tool.id}><CloudCog size={16} /><div><strong>{tool.tool_key}</strong><small>Enabled & verified · {tool.scopes.length} declared scopes</small></div></span>) : <span><CloudCog size={16} /><div><strong>No verified LTI tool</strong><small>Official OIDC/JWT/JWKS binding remains an external provider acceptance gate.</small></div></span>}<span><Radio size={16} /><div><strong>xAPI adapter</strong><small>{attrs.capabilities.ingest_xapi ? "Authorized for pseudonymous statement ingestion." : "Not authorized for this role."}</small></div></span></div></article></section><section className="school-learning-grid two"><article className="school-learning-panel"><Heading eyebrow="HUMAN GOVERNANCE" title="Discussion moderation" detail="Decisions append evidence and never expose author identifiers." />{attrs.moderation_queue.length ? <div className="school-learning-list moderation">{attrs.moderation_queue.map((post) => <article key={post.id}><div><strong>{post.discussion_title}</strong><small>{post.course_code} · {post.course_title}</small><em>{post.body_excerpt}</em></div><Status tone="blue">{humanize(post.moderation_status)}</Status><span className="school-learning-inline-actions"><button onClick={() => void moderate(post, "visible")}>Keep</button><button onClick={() => void moderate(post, "hidden")}>Hide</button><button className="danger" onClick={() => void moderate(post, "rejected")}>Reject</button></span></article>)}</div> : <Empty>No discussion posts are available to this moderator.</Empty>}</article><article className="school-learning-panel school-learning-form"><Heading eyebrow="VERIFIABLE ACHIEVEMENT" title="Certificate issuance" detail="A published template and published gradebook evidence are mandatory; maker-checker is enforced by the server." />{attrs.certificate_templates.length && publishedEvidence.length ? <><div className="school-learning-form-grid"><Field wide label="Template"><select value={templateId} onChange={(event) => setTemplateChoice(event.target.value)}>{attrs.certificate_templates.map((template) => <option key={template.id} value={template.id}>{template.title} · v{template.version}</option>)}</select></Field><Field wide label="Published gradebook evidence"><select value={evidenceId} onChange={(event) => setEvidenceChoice(event.target.value)}>{publishedEvidence.map((entry) => <option key={entry.id} value={entry.id}>{entry.student_number} · {entry.student_name} · {entry.course_code} · {percent(entry.score_basis_points)}</option>)}</select></Field></div><button className="school-learning-primary" disabled={busyKey === "issue-certificate"} onClick={() => void issue()}>Issue verified certificate</button></> : <Boundary title="Certificate prerequisites unavailable">Published template and published gradebook evidence must both exist in this institution/session.</Boundary>}</article></section><section className="school-learning-panel"><Heading eyebrow="WORKER BOUNDARIES" title="Realtime and provider-owned execution" detail="Realtime events, LTI launches, xAPI ingestion and channel delivery are not converted into raw technical-hash forms." /><div className="school-learning-control-list horizontal"><span><ShieldCheck size={16} /><div><strong>Realtime queue</strong><small>{attrs.capabilities.queue_realtime ? "Authorized worker boundary ready" : "Not authorized for this role"}</small></div></span><span><CloudCog size={16} /><div><strong>Provider conformance</strong><small>Official sandbox receipts and credentials remain external acceptance evidence.</small></div></span></div></section></div>;
}

function Heading({ eyebrow, title, detail }: { eyebrow: string; title: string; detail: string }) { return <header className="school-learning-section-heading"><div><small>{eyebrow}</small><h3>{title}</h3><p>{detail}</p></div></header>; }
function Field({ label, wide = false, children }: { label: string; wide?: boolean; children: ReactNode }) { return <label className={wide ? "wide" : ""}><span>{label}</span>{children}</label>; }
function Tab({ active, onClick, icon, children }: { active: boolean; onClick: () => void; icon: ReactNode; children: ReactNode }) { return <button className={active ? "active" : ""} onClick={onClick}>{icon}<span>{children}</span></button>; }
function Status({ tone, children }: { tone: "green" | "blue" | "amber"; children: ReactNode }) { return <span className={`school-learning-status ${tone}`}>{children}</span>; }
function Empty({ children }: { children: ReactNode }) { return <div className="school-learning-empty"><ShieldCheck size={16} /><span>{children}</span></div>; }
function Boundary({ title, children }: { title: string; children: ReactNode }) { return <div className="school-learning-boundary"><ShieldCheck size={17} /><span><strong>{title}</strong><small>{children}</small></span></div>; }
function Primary({ busy, disabled = false, children }: { busy: boolean; disabled?: boolean; children: ReactNode }) { return <button className="school-learning-primary" disabled={busy || disabled}>{busy ? "Working…" : children}</button>; }
function State({ title, detail, action }: { title: string; detail: string; action?: ReactNode }) { return <section className="school-learning-state"><strong>{title}</strong><span>{detail}</span>{action}</section>; }
function hasPermission(session: SchoolSession, permission: string) { return session.abilities.includes(`permission:${permission}`); }
function percent(value: number) { return `${(value / 100).toFixed(value % 100 === 0 ? 0 : 2)}%`; }
function humanize(value: string) { return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase()); }
function providerLabel(value: string) { return value === "google_meet" ? "Google Meet" : value === "bigbluebutton" ? "BigBlueButton" : value === "zoom" ? "Zoom" : humanize(value); }
function dateTime(value: string) { const date = new Date(value); return Number.isNaN(date.getTime()) ? value : date.toLocaleString(); }
function toIso(value: string, label: string) { if (!value) throw new Error(`${label} is required.`); const date = new Date(value); if (Number.isNaN(date.getTime())) throw new Error(`${label} is invalid.`); return date.toISOString(); }
