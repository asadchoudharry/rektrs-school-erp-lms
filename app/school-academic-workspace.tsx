"use client";

import {
  BookOpenCheck,
  CalendarClock,
  CheckCircle2,
  CircleAlert,
  ClipboardCheck,
  FileCheck2,
  GraduationCap,
  LoaderCircle,
  LockKeyhole,
  RefreshCcw,
  ShieldCheck,
  UsersRound,
  Workflow,
} from "lucide-react";
import { FormEvent, useCallback, useEffect, useState } from "react";
import type {
  AcademicAttendanceViewDocument,
  AcademicExamViewDocument,
  AcademicOperationsCapabilities,
  AcademicOperationsOverviewDocument,
  AcademicTimetableViewDocument,
  AttendanceStatus,
} from "../packages/api-contracts/generated/typescript/academic-operations-client";
import type { AcademicStructureDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import type { SchoolRouteId } from "./school-routes";
import type { SchoolSession } from "./school-session";
import {
  academicDateInput,
  academicError,
  academicShortId,
  academicTime,
  humanizeAcademicState,
  schoolAcademicIdempotencyKey,
  schoolAcademicPermission,
} from "./school-academic-runtime";

type AcademicTab = "structure" | "attendance" | "timetable" | "exams";
type Structure = AcademicStructureDocument["data"]["attributes"];
type AttendanceView = AcademicAttendanceViewDocument["data"]["attributes"];
type TimetableView = AcademicTimetableViewDocument["data"]["attributes"];
type ExamView = AcademicExamViewDocument["data"]["attributes"];
type Overview = AcademicOperationsOverviewDocument["data"]["attributes"];
type RegisterDraft = Record<string, AttendanceStatus>;
type MarksDraft = Record<string, { marks: string; attendanceStatus: "present" | "absent" | "excused" }>;

type LoadFlags = Record<AcademicTab | "overview", boolean>;

const initialLoadFlags: LoadFlags = {
  structure: false,
  attendance: false,
  timetable: false,
  exams: false,
  overview: false,
};

const routeTab: Partial<Record<SchoolRouteId, AcademicTab>> = {
  academics: "structure",
  attendance: "attendance",
  timetable: "timetable",
  examinations: "exams",
};

const tabPermission: Record<AcademicTab, string> = {
  structure: "academics.structure.read",
  attendance: "attendance.registers.read",
  timetable: "timetable.entries.read",
  exams: "exams.read",
};

const routeCopy: Record<AcademicTab, { eyebrow: string; title: string; description: string }> = {
  structure: {
    eyebrow: "ACADEMIC STRUCTURE",
    title: "Programs, classes, sections and subject structure",
    description: "Manage the academic hierarchy for the selected campus and session without mixing attendance, timetable or examination workflows into this screen.",
  },
  attendance: {
    eyebrow: "ATTENDANCE",
    title: "Student attendance and correction workflow",
    description: "Run daily registers, review recorded attendance and process governed correction requests in one attendance-only workspace.",
  },
  timetable: {
    eyebrow: "TIMETABLE",
    title: "Schedule, conflicts and teacher substitutions",
    description: "Build the teaching schedule, inspect overlap evidence and govern replacement-teacher requests without unrelated academic tabs.",
  },
  exams: {
    eyebrow: "EXAMINATIONS",
    title: "Assessments, marks, approvals and result publication",
    description: "Operate the complete examination lifecycle from marks entry through maker-checker approval and publication.",
  },
};

export default function SchoolAcademicWorkspace({ session, routeId }: { session: SchoolSession; routeId: SchoolRouteId }) {
  const academic = session.clients.academic;
  const sis = session.clients.sis;
  const activeTab = routeTab[routeId] ?? "structure";
  const [overview, setOverview] = useState<Overview | null>(null);
  const [structure, setStructure] = useState<Structure | null>(null);
  const [attendance, setAttendance] = useState<AttendanceView | null>(null);
  const [timetable, setTimetable] = useState<TimetableView | null>(null);
  const [exams, setExams] = useState<ExamView | null>(null);
  const [loadFlags, setLoadFlags] = useState<LoadFlags>(initialLoadFlags);
  const [error, setError] = useState("");
  const [attendanceDate, setAttendanceDate] = useState(academicDateInput());
  const [attendanceSectionId, setAttendanceSectionId] = useState("");
  const [attendanceDraft, setAttendanceDraft] = useState<RegisterDraft>({});
  const [marksDraft, setMarksDraft] = useState<MarksDraft>({});

  const canRead = useCallback(
    (permission: string) => schoolAcademicPermission(session, permission),
    [session],
  );

  const setLoading = useCallback((key: keyof LoadFlags, value: boolean) => {
    setLoadFlags((current) => ({ ...current, [key]: value }));
  }, []);

  const loadOverview = useCallback(async () => {
    if (!canRead("academic_operations.overview.read")) return;
    setLoading("overview", true);
    try {
      const document = await academic.getOverview(attendanceDate);
      setOverview(document.data.attributes);
    } catch {
      // Overview is supplementary. Route-specific reads remain authoritative for the active workspace.
    } finally {
      setLoading("overview", false);
    }
  }, [academic, attendanceDate, canRead, setLoading]);

  const loadStructure = useCallback(async () => {
    if (!canRead(tabPermission.structure)) return;
    setLoading("structure", true);
    setError("");
    try {
      const [structureDocument, timetableDocument] = await Promise.all([
        sis.getAcademicStructure(),
        canRead(tabPermission.timetable) ? academic.getTimetable({ perPage: 200 }) : Promise.resolve(null),
      ]);
      setStructure(structureDocument.data.attributes);
      if (timetableDocument) setTimetable(timetableDocument.data.attributes);
    } catch (cause) {
      setError(academicError(cause, "Unable to load the academic structure."));
    } finally {
      setLoading("structure", false);
    }
  }, [academic, canRead, setLoading, sis]);

  const loadAttendance = useCallback(async (date = attendanceDate, academicSectionId = attendanceSectionId) => {
    if (!canRead(tabPermission.attendance)) return;
    setLoading("attendance", true);
    setError("");
    try {
      const document = await academic.getAttendance({
        date,
        ...(academicSectionId ? { academicSectionId } : {}),
        perPage: 100,
      });
      const next = document.data.attributes;
      setAttendance(next);
      const selectedSection = next.selected_section_id ?? next.sections[0]?.id ?? "";
      setAttendanceSectionId(selectedSection);
      const register = next.registers.find((item) => item.academic_section_id === selectedSection);
      const recorded = new Map(register?.entries.map((entry) => [entry.enrollment_id, entry.status as AttendanceStatus]) ?? []);
      setAttendanceDraft(Object.fromEntries(next.roster.map((student) => [student.enrollment_id, recorded.get(student.enrollment_id) ?? "present"])));
    } catch (cause) {
      setError(academicError(cause, "Unable to load attendance operations."));
    } finally {
      setLoading("attendance", false);
    }
  }, [academic, attendanceDate, attendanceSectionId, canRead, setLoading]);

  const loadTimetable = useCallback(async () => {
    if (!canRead(tabPermission.timetable)) return;
    setLoading("timetable", true);
    setError("");
    try {
      const document = await academic.getTimetable({ perPage: 200 });
      setTimetable(document.data.attributes);
    } catch (cause) {
      setError(academicError(cause, "Unable to load timetable operations."));
    } finally {
      setLoading("timetable", false);
    }
  }, [academic, canRead, setLoading]);

  const loadExams = useCallback(async (assessmentId?: string) => {
    if (!canRead(tabPermission.exams)) return;
    setLoading("exams", true);
    setError("");
    try {
      const document = await academic.getExamWorkspace({ ...(assessmentId ? { assessmentId } : {}), perPage: 100 });
      const next = document.data.attributes;
      setExams(next);
      setMarksDraft(Object.fromEntries(next.roster.map((row) => [row.enrollment_id, {
        marks: row.marks ?? "",
        attendanceStatus: row.attendance_status === "absent" || row.attendance_status === "excused" ? row.attendance_status : "present",
      }])));
    } catch (cause) {
      setError(academicError(cause, "Unable to load examination operations."));
    } finally {
      setLoading("exams", false);
    }
  }, [academic, canRead, setLoading]);

  const loadTab = useCallback(async (nextTab: AcademicTab) => {
    await loadOverview();
    if (nextTab === "structure") await loadStructure();
    else if (nextTab === "attendance") await loadAttendance();
    else if (nextTab === "timetable") await loadTimetable();
    else await loadExams();
  }, [loadAttendance, loadExams, loadOverview, loadStructure, loadTimetable]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void loadTab(activeTab); }, 0);
    return () => window.clearTimeout(timer);
  }, [activeTab, loadTab]);

  const currentSession = structure?.sessions.find((item) => item.id === session.academicSessionId)
    ?? structure?.sessions.find((item) => item.is_current && item.campus_id === session.campusId)
    ?? structure?.sessions[0];
  const currentCampus = structure?.campuses.find((item) => item.id === session.campusId);
  const copy = routeCopy[activeTab];

  return <div className={`school-academic-workspace route-${activeTab}`}>
    <section className="school-academic-hero">
      <div><small>{copy.eyebrow}</small><h2>{copy.title}</h2><p>{copy.description}</p></div>
      <div className="school-academic-context"><span>Academic session</span><strong>{currentSession?.name ?? academicShortId(session.academicSessionId)}</strong><small>{currentCampus?.name ?? academicShortId(session.campusId)}</small></div>
    </section>

    <section className="school-academic-metrics">
      {activeTab === "structure" && <>
        <Metric label="Programs" value={structure?.totals.programs ?? "—"} detail="academic programs" />
        <Metric label="Classes" value={structure?.totals.classes ?? "—"} detail="configured classes" />
        <Metric label="Sections" value={structure?.totals.sections ?? "—"} detail="teaching sections" />
        <Metric label="Enrollments" value={structure?.totals.active_enrollments ?? "—"} detail={structure ? `${structure.totals.capacity} total capacity` : "live structure"} />
      </>}
      {activeTab === "attendance" && <>
        <Metric label="Present" value={overview?.attendance.present ?? "—"} detail="today" />
        <Metric label="Absent" value={overview?.attendance.absent ?? "—"} detail="today" />
        <Metric label="Late" value={overview?.attendance.late ?? "—"} detail="today" />
        <Metric label="Registers" value={overview?.attendance.registers ?? attendance?.registers.length ?? "—"} detail="current attendance view" />
      </>}
      {activeTab === "timetable" && <>
        <Metric label="Entries" value={overview?.timetable.entries ?? timetable?.entries.length ?? "—"} detail="scheduled periods" />
        <Metric label="Open conflicts" value={overview?.timetable.open_conflicts ?? timetable?.conflicts.filter((item) => item.status !== "resolved").length ?? "—"} detail="requires scheduling review" />
        <Metric label="Substitutions" value={overview?.timetable.pending_substitutions ?? timetable?.substitutions.length ?? "—"} detail="replacement-teacher workflow" />
        <Metric label="Offerings" value={timetable?.offerings.length ?? "—"} detail="subject-teacher links" />
      </>}
      {activeTab === "exams" && <>
        <Metric label="Exams" value={overview?.exams.total ?? exams?.exams.length ?? "—"} detail="current session" />
        <Metric label="Awaiting marks" value={overview?.exams.awaiting_marks ?? "—"} detail="teacher action" />
        <Metric label="Awaiting approval" value={overview?.exams.awaiting_approval ?? "—"} detail="maker-checker queue" />
        <Metric label="Published" value={overview?.exams.published ?? "—"} detail="released results" />
      </>}
    </section>

    {error && <div className="school-academic-error"><CircleAlert size={17} /><span>{error}</span></div>}

    {activeTab === "structure" && <StructureTab session={session} structure={structure} timetable={timetable} loading={loadFlags.structure} onRefresh={loadStructure} />}
    {activeTab === "attendance" && <AttendanceTab session={session} view={attendance} date={attendanceDate} setDate={setAttendanceDate} sectionId={attendanceSectionId} setSectionId={setAttendanceSectionId} draft={attendanceDraft} setDraft={setAttendanceDraft} loading={loadFlags.attendance} onLoad={loadAttendance} />}
    {activeTab === "timetable" && <TimetableTab session={session} view={timetable} loading={loadFlags.timetable} onRefresh={loadTimetable} />}
    {activeTab === "exams" && <ExamsTab session={session} view={exams} marksDraft={marksDraft} setMarksDraft={setMarksDraft} loading={loadFlags.exams} onLoad={loadExams} />}
  </div>;
}

function StructureTab({ session, structure, timetable, loading, onRefresh }: {
  session: SchoolSession;
  structure: Structure | null;
  timetable: TimetableView | null;
  loading: boolean;
  onRefresh: () => Promise<void>;
}) {
  if (!structure) return <WorkspaceCard><EmptyState icon={<BookOpenCheck size={24} />} title={loading ? "Loading academic structure…" : "No academic structure returned"} detail="The live API has not returned programs, classes and sections for this context." /><RefreshButton loading={loading} onClick={onRefresh} /></WorkspaceCard>;
  const campus = structure.campuses.find((item) => item.id === session.campusId);
  const academicSession = structure.sessions.find((item) => item.id === session.academicSessionId) ?? structure.sessions.find((item) => item.is_current);
  return <div className="school-academic-stack">
    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>ACADEMIC HIERARCHY</small><h3>{academicSession?.name ?? "Current academic session"}</h3><p>{campus?.name ?? academicShortId(session.campusId)} · programs → classes → sections</p></div><RefreshButton loading={loading} onClick={onRefresh} /></header>
      <div className="school-academic-program-grid">{structure.programs.map((program) => <article key={program.id}><span>{program.code}</span><h4>{program.name}</h4><p>{humanizeAcademicState(program.kind)}</p><div>{program.classes.map((academicClass) => <section key={academicClass.id}><strong>{academicClass.name}</strong><small>{academicClass.code} · sequence {academicClass.sequence}</small><ul>{academicClass.sections.filter((section) => section.campus_id === session.campusId).map((section) => <li key={section.id}><span>{section.name} · {section.code}</span><em>{section.active_enrollments}{section.capacity ? ` / ${section.capacity}` : ""}</em></li>)}</ul></section>)}</div></article>)}</div>
    </WorkspaceCard>
    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>SUBJECT OFFERINGS & TEACHER LINKS</small><h3>Section subject map</h3><p>{timetable ? "Read from the authorized timetable offering model." : "Timetable read permission is required to expose subject and teacher links."}</p></div><PermissionBadge allowed={Boolean(timetable)} label={timetable ? "Live offerings" : "Withheld"} /></header>
      {timetable ? <div className="school-academic-table-wrap"><table><thead><tr><th>Class / Section</th><th>Subject</th><th>Offering</th><th>Teacher link</th></tr></thead><tbody>{timetable.offerings.map((offering) => <tr key={offering.id}><td><strong>{offering.class_name}</strong><small>{offering.section_name} · {offering.section_code}</small></td><td><strong>{offering.subject_name}</strong><small>{offering.subject_code}</small></td><td>{academicShortId(offering.id)}</td><td>{offering.teacher_user_id ? academicShortId(offering.teacher_user_id) : "Unassigned"}</td></tr>)}</tbody></table>{timetable.offerings.length === 0 && <EmptyState icon={<UsersRound size={22} />} title="No subject offerings returned" detail="No live offering rows are available for this academic context." />}</div> : <Restricted detail="The current role can read academic structure but cannot read timetable offerings. No subject or teacher allocation data was broadened." />}
    </WorkspaceCard>
  </div>;
}

function AttendanceTab({ session, view, date, setDate, sectionId, setSectionId, draft, setDraft, loading, onLoad }: {
  session: SchoolSession;
  view: AttendanceView | null;
  date: string;
  setDate: (value: string) => void;
  sectionId: string;
  setSectionId: (value: string) => void;
  draft: RegisterDraft;
  setDraft: React.Dispatch<React.SetStateAction<RegisterDraft>>;
  loading: boolean;
  onLoad: (date?: string, academicSectionId?: string) => Promise<void>;
}) {
  const client = session.clients.academic;
  const capabilities = view?.capabilities;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [correctionEntryId, setCorrectionEntryId] = useState("");
  const [correctionStatus, setCorrectionStatus] = useState<AttendanceStatus>("present");
  const [correctionReason, setCorrectionReason] = useState("");
  const selectedSection = view?.sections.find((section) => section.id === sectionId);
  const entries = view?.registers.flatMap((register) => register.entries) ?? [];

  const submitRegister = async () => {
    if (!view || !sectionId || !capabilities?.submit_attendance) return;
    setBusy(true); setError("");
    try {
      await client.submitAttendanceRegister({
        academic_section_id: sectionId,
        attendance_on: date,
        scope: "daily",
        entries: view.roster.map((student) => ({
          enrollment_id: student.enrollment_id,
          status: draft[student.enrollment_id] ?? "present",
          source: "manual",
        })),
      }, schoolAcademicIdempotencyKey("academic-attendance"));
      await onLoad(date, sectionId);
    } catch (cause) { setError(academicError(cause, "Unable to submit the attendance register.")); }
    finally { setBusy(false); }
  };

  const requestCorrection = async (event: FormEvent) => {
    event.preventDefault();
    if (!correctionEntryId || !correctionReason || !capabilities?.request_attendance_correction) return;
    setBusy(true); setError("");
    try {
      await client.requestAttendanceCorrection(correctionEntryId, { to_status: correctionStatus, reason: correctionReason });
      setCorrectionReason("");
      await onLoad(date, sectionId);
    } catch (cause) { setError(academicError(cause, "Unable to request the attendance correction.")); }
    finally { setBusy(false); }
  };

  const decideCorrection = async (correctionId: string, decision: "approved" | "rejected") => {
    if (!capabilities?.approve_attendance_correction) return;
    setBusy(true); setError("");
    try {
      await client.decideAttendanceCorrection(correctionId, { decision, decision_reason: `${humanizeAcademicState(decision)} by authorized checker.` });
      await onLoad(date, sectionId);
    } catch (cause) { setError(academicError(cause, "Unable to decide the attendance correction.")); }
    finally { setBusy(false); }
  };

  return <div className="school-academic-stack">
    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>STUDENT ATTENDANCE TRUTH</small><h3>{selectedSection ? `${selectedSection.class_name} · ${selectedSection.name}` : "Attendance register"}</h3><p>Daily roster, recorded source evidence and correction governance.</p></div><PermissionBadge allowed={Boolean(capabilities?.submit_attendance)} label="Submit register" /></header>
      <div className="school-academic-toolbar"><label><span>Date</span><input type="date" value={date} onChange={(event) => setDate(event.target.value)} /></label><label><span>Section</span><select value={sectionId} onChange={(event) => setSectionId(event.target.value)}><option value="">Select section</option>{view?.sections.map((section) => <option key={section.id} value={section.id}>{section.class_name} · {section.name}</option>)}</select></label><button type="button" disabled={loading} onClick={() => void onLoad(date, sectionId)}>{loading ? <LoaderCircle className="spin" size={15} /> : <RefreshCcw size={15} />} Load register</button></div>
      {error && <InlineError message={error} />}
      {view ? <div className="school-academic-table-wrap"><table><thead><tr><th>Student</th><th>Roll / Number</th><th>Status</th></tr></thead><tbody>{view.roster.map((student) => <tr key={student.enrollment_id}><td><strong>{student.name}</strong><small>{academicShortId(student.student_id)}</small></td><td>{student.roll_number ?? student.student_number}</td><td><select disabled={!capabilities?.submit_attendance || busy} value={draft[student.enrollment_id] ?? "present"} onChange={(event) => setDraft((current) => ({ ...current, [student.enrollment_id]: event.target.value as AttendanceStatus }))}><option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="excused">Excused</option></select></td></tr>)}</tbody></table>{view.roster.length === 0 && <EmptyState icon={<ClipboardCheck size={22} />} title="No roster returned" detail="Choose a section with active enrollments." />}</div> : <EmptyState icon={<ClipboardCheck size={22} />} title={loading ? "Loading attendance…" : "No attendance view loaded"} detail="Choose a date and section, then load the live register." />}
      {view && <div className="school-academic-actions"><button type="button" disabled={busy || !capabilities?.submit_attendance || !sectionId || view.roster.length === 0} onClick={() => void submitRegister()}>{busy ? "Submitting…" : "Submit attendance register"}</button></div>}
    </WorkspaceCard>

    {view && <div className="school-academic-split">
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>MAKER-CHECKER</small><h3>Attendance corrections</h3><p>Existing evidence stays immutable; corrections are requested and decided separately.</p></div><PermissionBadge allowed={Boolean(capabilities?.request_attendance_correction)} label="Request" /></header>
        <form className="school-academic-form" onSubmit={requestCorrection}><label><span>Recorded entry</span><select value={correctionEntryId} onChange={(event) => setCorrectionEntryId(event.target.value)}><option value="">Select entry</option>{entries.map((entry) => <option key={entry.id} value={entry.id}>{entry.name} · {humanizeAcademicState(entry.status)}</option>)}</select></label><label><span>Correct status</span><select value={correctionStatus} onChange={(event) => setCorrectionStatus(event.target.value as AttendanceStatus)}><option value="present">Present</option><option value="absent">Absent</option><option value="late">Late</option><option value="excused">Excused</option></select></label><label className="wide"><span>Reason</span><textarea value={correctionReason} onChange={(event) => setCorrectionReason(event.target.value)} /></label><button disabled={busy || !capabilities?.request_attendance_correction || !correctionEntryId || !correctionReason}>Request correction</button></form>
      </WorkspaceCard>
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>PENDING DECISIONS</small><h3>Correction queue</h3><p>Only separately authorized checkers can approve or reject.</p></div><PermissionBadge allowed={Boolean(capabilities?.approve_attendance_correction)} label="Checker" /></header>
        <div className="school-academic-queue">{view.corrections.map((correction) => <article key={correction.id}><span><strong>{correction.name}</strong><small>{humanizeAcademicState(correction.from_status)} → {humanizeAcademicState(correction.to_status)}</small><em>{correction.reason}</em></span><Status value={correction.status} />{capabilities?.approve_attendance_correction && correction.status === "pending" && <div><button disabled={busy} onClick={() => void decideCorrection(correction.id, "approved")}>Approve</button><button disabled={busy} onClick={() => void decideCorrection(correction.id, "rejected")}>Reject</button></div>}</article>)}{view.corrections.length === 0 && <EmptyState icon={<ShieldCheck size={22} />} title="No correction cases" detail="No attendance correction rows were returned for this view." />}</div>
      </WorkspaceCard>
    </div>}
  </div>;
}

function TimetableTab({ session, view, loading, onRefresh }: { session: SchoolSession; view: TimetableView | null; loading: boolean; onRefresh: () => Promise<void> }) {
  const client = session.clients.academic;
  const capabilities = view?.capabilities;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [offeringId, setOfferingId] = useState("");
  const [weekday, setWeekday] = useState<1 | 2 | 3 | 4 | 5 | 6 | 7>(1);
  const [startsAt, setStartsAt] = useState("08:00");
  const [endsAt, setEndsAt] = useState("08:40");
  const [roomCode, setRoomCode] = useState("");
  const [teacherMembershipId, setTeacherMembershipId] = useState("");
  const [substitutionEntryId, setSubstitutionEntryId] = useState("");
  const [substitutionDate, setSubstitutionDate] = useState(academicDateInput());
  const [replacementMembershipId, setReplacementMembershipId] = useState("");
  const [substitutionReason, setSubstitutionReason] = useState("");
  const selectedOffering = view?.offerings.find((item) => item.id === offeringId);

  const createEntry = async (event: FormEvent) => {
    event.preventDefault();
    if (!selectedOffering || !capabilities?.manage_timetable) return;
    setBusy(true); setError("");
    try {
      await client.createTimetableEntry({ academic_section_id: selectedOffering.academic_section_id, subject_offering_id: selectedOffering.id, teacher_membership_id: teacherMembershipId || null, room_code: roomCode || null, weekday, starts_at: startsAt, ends_at: endsAt }, schoolAcademicIdempotencyKey("academic-timetable"));
      setRoomCode(""); setTeacherMembershipId("");
      await onRefresh();
    } catch (cause) { setError(academicError(cause, "Unable to create the timetable entry.")); }
    finally { setBusy(false); }
  };

  const requestSubstitution = async (event: FormEvent) => {
    event.preventDefault();
    if (!substitutionEntryId || !replacementMembershipId || !substitutionReason || !capabilities?.request_substitution) return;
    setBusy(true); setError("");
    try {
      await client.requestTimetableSubstitution(substitutionEntryId, { occurs_on: substitutionDate, replacement_teacher_membership_id: replacementMembershipId, reason: substitutionReason });
      setSubstitutionReason("");
      await onRefresh();
    } catch (cause) { setError(academicError(cause, "Unable to request the substitution.")); }
    finally { setBusy(false); }
  };

  const decideSubstitution = async (substitutionId: string, decision: "approved" | "rejected") => {
    if (!capabilities?.approve_substitution) return;
    setBusy(true); setError("");
    try {
      await client.decideTimetableSubstitution(substitutionId, { decision, decision_reason: `${humanizeAcademicState(decision)} by timetable checker.` });
      await onRefresh();
    } catch (cause) { setError(academicError(cause, "Unable to decide the substitution.")); }
    finally { setBusy(false); }
  };

  if (!view) return <WorkspaceCard><EmptyState icon={<CalendarClock size={24} />} title={loading ? "Loading timetable…" : "No timetable view returned"} detail="The live timetable API has not returned entries for this context." /><RefreshButton loading={loading} onClick={onRefresh} /></WorkspaceCard>;
  return <div className="school-academic-stack">
    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>LIVE TIMETABLE</small><h3>Entries, conflicts and teacher allocations</h3><p>Subject offerings and scheduled teacher links are read directly from the academic operations API.</p></div><RefreshButton loading={loading} onClick={onRefresh} /></header>
      {error && <InlineError message={error} />}
      <div className="school-academic-table-wrap"><table><thead><tr><th>Day / Time</th><th>Class / Section</th><th>Subject</th><th>Teacher</th><th>Room</th><th>State</th></tr></thead><tbody>{view.entries.map((entry) => <tr key={entry.id}><td><strong>{weekdayName(entry.weekday)}</strong><small>{academicTime(entry.starts_at)}–{academicTime(entry.ends_at)}</small></td><td><strong>{entry.class_name}</strong><small>{entry.section_name} · {entry.section_code}</small></td><td>{entry.subject_name ?? "General"}</td><td>{entry.teacher_name ?? "Unassigned"}</td><td>{entry.room_code ?? "—"}</td><td><Status value={entry.status} /></td></tr>)}</tbody></table>{view.entries.length === 0 && <EmptyState icon={<CalendarClock size={22} />} title="No timetable entries" detail="No scheduled periods were returned." />}</div>
    </WorkspaceCard>

    <div className="school-academic-split">
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>CONFLICT CONTROL</small><h3>Open conflict evidence</h3><p>Conflicts are server-detected; this contract exposes evidence but no client-side resolution endpoint.</p></div><strong className="school-academic-count">{view.conflicts.filter((item) => item.status !== "resolved").length}</strong></header>
        <div className="school-academic-queue">{view.conflicts.map((conflict) => <article key={conflict.id}><span><strong>{humanizeAcademicState(conflict.conflict_type)}</strong><small>{academicShortId(conflict.timetable_entry_id)} ↔ {academicShortId(conflict.conflicting_entry_id)}</small></span><Status value={conflict.status} /></article>)}{view.conflicts.length === 0 && <EmptyState icon={<CheckCircle2 size={22} />} title="No conflicts returned" detail="The current timetable read model has no conflict evidence." />}</div>
      </WorkspaceCard>
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>TEACHER ALLOCATION</small><h3>Subject offering links</h3><p>Current teacher user links are visible; dedicated subject-offering reassignment is not present in the generated API contract.</p></div></header>
        <div className="school-academic-queue">{view.offerings.slice(0, 12).map((offering) => <article key={offering.id}><span><strong>{offering.subject_name}</strong><small>{offering.class_name} · {offering.section_name}</small></span><em>{offering.teacher_user_id ? academicShortId(offering.teacher_user_id) : "Unassigned"}</em></article>)}{view.offerings.length === 0 && <EmptyState icon={<UsersRound size={22} />} title="No offerings returned" detail="No subject-teacher offering rows are available." />}</div>
      </WorkspaceCard>
    </div>

    <div className="school-academic-split">
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>SCHEDULE WRITE</small><h3>Create timetable entry</h3><p>Uses an existing subject offering and exact idempotency key.</p></div><PermissionBadge allowed={Boolean(capabilities?.manage_timetable)} label="Manage timetable" /></header>
        <form className="school-academic-form" onSubmit={createEntry}><label className="wide"><span>Subject offering</span><select value={offeringId} onChange={(event) => setOfferingId(event.target.value)}><option value="">Select offering</option>{view.offerings.map((offering) => <option key={offering.id} value={offering.id}>{offering.class_name} · {offering.section_name} · {offering.subject_name}</option>)}</select></label><label><span>Weekday</span><select value={weekday} onChange={(event) => setWeekday(Number(event.target.value) as 1 | 2 | 3 | 4 | 5 | 6 | 7)}>{[1, 2, 3, 4, 5, 6, 7].map((day) => <option key={day} value={day}>{weekdayName(day)}</option>)}</select></label><label><span>Room</span><input value={roomCode} onChange={(event) => setRoomCode(event.target.value)} /></label><label><span>Starts</span><input type="time" value={startsAt} onChange={(event) => setStartsAt(event.target.value)} /></label><label><span>Ends</span><input type="time" value={endsAt} onChange={(event) => setEndsAt(event.target.value)} /></label><label className="wide"><span>Teacher membership ID (optional)</span><input value={teacherMembershipId} onChange={(event) => setTeacherMembershipId(event.target.value)} placeholder="Only when assigning a specific membership" /></label><button disabled={busy || !capabilities?.manage_timetable || !offeringId}>Create timetable entry</button></form>
      </WorkspaceCard>
      <WorkspaceCard>
        <header className="school-academic-card-head"><div><small>SUBSTITUTION WORKFLOW</small><h3>Request replacement teacher</h3><p>Maker-checker substitution request against an existing timetable entry.</p></div><PermissionBadge allowed={Boolean(capabilities?.request_substitution)} label="Request" /></header>
        <form className="school-academic-form" onSubmit={requestSubstitution}><label className="wide"><span>Timetable entry</span><select value={substitutionEntryId} onChange={(event) => setSubstitutionEntryId(event.target.value)}><option value="">Select period</option>{view.entries.map((entry) => <option key={entry.id} value={entry.id}>{entry.class_name} · {entry.section_name} · {entry.subject_name ?? "General"} · {academicTime(entry.starts_at)}</option>)}</select></label><label><span>Occurs on</span><input type="date" value={substitutionDate} onChange={(event) => setSubstitutionDate(event.target.value)} /></label><label><span>Replacement membership ID</span><input value={replacementMembershipId} onChange={(event) => setReplacementMembershipId(event.target.value)} /></label><label className="wide"><span>Reason</span><textarea value={substitutionReason} onChange={(event) => setSubstitutionReason(event.target.value)} /></label><button disabled={busy || !capabilities?.request_substitution || !substitutionEntryId || !replacementMembershipId || !substitutionReason}>Request substitution</button></form>
      </WorkspaceCard>
    </div>

    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>SUBSTITUTION QUEUE</small><h3>Pending replacement decisions</h3><p>Approval capability stays separate from request capability.</p></div><PermissionBadge allowed={Boolean(capabilities?.approve_substitution)} label="Checker" /></header>
      <div className="school-academic-queue">{view.substitutions.map((substitution) => <article key={substitution.id}><span><strong>{academicShortId(substitution.timetable_entry_id)} · {substitution.occurs_on}</strong><small>{substitution.replacement_teacher_name ?? academicShortId(substitution.replacement_teacher_membership_id)} · {substitution.reason}</small></span><Status value={substitution.status} />{capabilities?.approve_substitution && substitution.status === "pending" && <div><button disabled={busy} onClick={() => void decideSubstitution(substitution.id, "approved")}>Approve</button><button disabled={busy} onClick={() => void decideSubstitution(substitution.id, "rejected")}>Reject</button></div>}</article>)}{view.substitutions.length === 0 && <EmptyState icon={<Workflow size={22} />} title="No substitutions returned" detail="No replacement-teacher workflow rows are available." />}</div>
    </WorkspaceCard>
  </div>;
}

function ExamsTab({ session, view, marksDraft, setMarksDraft, loading, onLoad }: {
  session: SchoolSession;
  view: ExamView | null;
  marksDraft: MarksDraft;
  setMarksDraft: React.Dispatch<React.SetStateAction<MarksDraft>>;
  loading: boolean;
  onLoad: (assessmentId?: string) => Promise<void>;
}) {
  const client = session.clients.academic;
  const capabilities = view?.capabilities;
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [assessmentId, setAssessmentId] = useState(view?.selected_assessment_id ?? "");
  const selectedAssessmentId = assessmentId || view?.selected_assessment_id || view?.assessments[0]?.id || "";
  const selectedAssessment = view?.assessments.find((item) => item.id === selectedAssessmentId);
  const selectedExam = view?.exams.find((exam) => exam.id === selectedAssessment?.exam_id) ?? view?.exams[0];

  const loadAssessment = async () => {
    if (!selectedAssessmentId) return;
    setAssessmentId(selectedAssessmentId);
    await onLoad(selectedAssessmentId);
  };

  const saveMarks = async () => {
    if (!selectedAssessmentId || !view || !capabilities?.enter_marks) return;
    setBusy(true); setError("");
    try {
      await client.recordAssessmentMarks(selectedAssessmentId, {
        results: view.roster.map((row) => ({
          enrollment_id: row.enrollment_id,
          marks: marksDraft[row.enrollment_id]?.attendanceStatus === "present" ? (marksDraft[row.enrollment_id]?.marks || null) : null,
          attendance_status: marksDraft[row.enrollment_id]?.attendanceStatus ?? "present",
        })),
      });
      await onLoad(selectedAssessmentId);
    } catch (cause) { setError(academicError(cause, "Unable to save assessment marks.")); }
    finally { setBusy(false); }
  };

  const examCommand = async (command: "lock" | "approve" | "publish") => {
    if (!selectedExam) return;
    setBusy(true); setError("");
    try {
      if (command === "lock") await client.lockExamResults(selectedExam.id);
      else if (command === "approve") await client.approveExamResults(selectedExam.id);
      else await client.publishExamResults(selectedExam.id, { audience: "students_and_guardians", delivery_channels: ["portal", "mobile_push"] });
      await onLoad(selectedAssessmentId || undefined);
    } catch (cause) { setError(academicError(cause, `Unable to ${command} examination results.`)); }
    finally { setBusy(false); }
  };

  if (!view) return <WorkspaceCard><EmptyState icon={<GraduationCap size={24} />} title={loading ? "Loading examinations…" : "No examination workspace returned"} detail="The live exam API has not returned setup or result rows." /><RefreshButton loading={loading} onClick={() => onLoad()} /></WorkspaceCard>;
  return <div className="school-academic-stack">
    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>EXAMINATION CONTROL</small><h3>Setup, marks, lock, approval and publication</h3><p>Result progression follows the server-authoritative capability and state machine.</p></div><RefreshButton loading={loading} onClick={() => onLoad(selectedAssessmentId || undefined)} /></header>
      {error && <InlineError message={error} />}
      <div className="school-academic-exam-grid">{view.exams.map((exam) => <article key={exam.id}><div><strong>{exam.name}</strong><small>{exam.code} · {humanizeAcademicState(exam.exam_type)}</small></div><Status value={exam.status} /><p>{exam.starts_on} → {exam.ends_on}</p><span>Setup v{exam.setup_version}</span></article>)}</div>
    </WorkspaceCard>

    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>ASSESSMENT MARKS</small><h3>{selectedAssessment?.title ?? "Select assessment"}</h3><p>{selectedAssessment ? `${selectedAssessment.class_name} · ${selectedAssessment.section_name} · ${selectedAssessment.subject_name}` : "Load an assessment roster to enter marks."}</p></div><PermissionBadge allowed={Boolean(capabilities?.enter_marks)} label="Marks entry" /></header>
      <div className="school-academic-toolbar"><label className="grow"><span>Assessment</span><select value={selectedAssessmentId} onChange={(event) => setAssessmentId(event.target.value)}><option value="">Select assessment</option>{view.assessments.map((assessment) => <option key={assessment.id} value={assessment.id}>{assessment.class_name} · {assessment.section_name} · {assessment.subject_name} · {assessment.title}</option>)}</select></label><button type="button" disabled={!selectedAssessmentId || loading} onClick={() => void loadAssessment()}>Load roster</button></div>
      <div className="school-academic-table-wrap"><table><thead><tr><th>Student</th><th>Roll / Number</th><th>Attendance</th><th>Marks</th><th>Grade</th><th>State</th></tr></thead><tbody>{view.roster.map((row) => <tr key={row.enrollment_id}><td><strong>{row.name}</strong><small>{academicShortId(row.enrollment_id)}</small></td><td>{row.roll_number ?? row.student_number}</td><td><select disabled={!capabilities?.enter_marks || busy} value={marksDraft[row.enrollment_id]?.attendanceStatus ?? "present"} onChange={(event) => setMarksDraft((current) => ({ ...current, [row.enrollment_id]: { marks: current[row.enrollment_id]?.marks ?? "", attendanceStatus: event.target.value as "present" | "absent" | "excused" } }))}><option value="present">Present</option><option value="absent">Absent</option><option value="excused">Excused</option></select></td><td><input disabled={!capabilities?.enter_marks || busy || marksDraft[row.enrollment_id]?.attendanceStatus !== "present"} value={marksDraft[row.enrollment_id]?.marks ?? ""} onChange={(event) => setMarksDraft((current) => ({ ...current, [row.enrollment_id]: { marks: event.target.value, attendanceStatus: current[row.enrollment_id]?.attendanceStatus ?? "present" } }))} /></td><td>{row.grade_code ?? "—"}</td><td><Status value={row.status ?? "pending"} /></td></tr>)}</tbody></table>{view.roster.length === 0 && <EmptyState icon={<FileCheck2 size={22} />} title="No assessment roster loaded" detail="Choose an assessment and load its authorized roster." />}</div>
      <div className="school-academic-actions"><button type="button" disabled={busy || !capabilities?.enter_marks || !selectedAssessmentId || view.roster.length === 0} onClick={() => void saveMarks()}>{busy ? "Saving…" : "Save assessment marks"}</button></div>
    </WorkspaceCard>

    <WorkspaceCard>
      <header className="school-academic-card-head"><div><small>RESULT STATE MACHINE</small><h3>{selectedExam?.name ?? "Exam result controls"}</h3><p>Marks lock, approval and publication are separate server capabilities.</p></div>{selectedExam && <Status value={selectedExam.status} />}</header>
      <div className="school-academic-command-grid"><CommandButton icon={<LockKeyhole size={18} />} label="Lock marks" detail="Freeze marks before approval" allowed={Boolean(capabilities?.lock_marks)} disabled={busy || !selectedExam} onClick={() => void examCommand("lock")} /><CommandButton icon={<ShieldCheck size={18} />} label="Approve results" detail="Authorized result approval" allowed={Boolean(capabilities?.approve_results)} disabled={busy || !selectedExam} onClick={() => void examCommand("approve")} /><CommandButton icon={<GraduationCap size={18} />} label="Publish results" detail="Portal + mobile publication" allowed={Boolean(capabilities?.publish_results)} disabled={busy || !selectedExam} onClick={() => void examCommand("publish")} /></div>
    </WorkspaceCard>
  </div>;
}

function Metric({ label, value, detail }: { label: string; value: string | number; detail: string }) {
  return <article><small>{label}</small><strong>{value}</strong><span>{detail}</span></article>;
}

function WorkspaceCard({ children }: { children: React.ReactNode }) {
  return <section className="school-academic-card">{children}</section>;
}

function RefreshButton({ loading, onClick }: { loading: boolean; onClick: () => Promise<void> }) {
  return <button type="button" disabled={loading} onClick={() => void onClick()}>{loading ? <LoaderCircle className="spin" size={15} /> : <RefreshCcw size={15} />}{loading ? "Loading…" : "Refresh"}</button>;
}

function PermissionBadge({ allowed, label }: { allowed: boolean; label: string }) {
  return <span className={`school-academic-permission ${allowed ? "allowed" : "blocked"}`}>{allowed ? <CheckCircle2 size={13} /> : <CircleAlert size={13} />}{label}</span>;
}

function Status({ value }: { value: string }) {
  const normalized = value.toLowerCase();
  const tone = normalized.includes("active") || normalized.includes("approved") || normalized.includes("published") || normalized.includes("ready") || normalized.includes("resolved") ? "positive" : normalized.includes("pending") || normalized.includes("await") || normalized.includes("planning") || normalized.includes("draft") ? "warning" : normalized.includes("rejected") || normalized.includes("conflict") || normalized.includes("failed") ? "negative" : "neutral";
  return <span className={`school-academic-status ${tone}`}>{humanizeAcademicState(value)}</span>;
}

function EmptyState({ icon, title, detail }: { icon: React.ReactNode; title: string; detail: string }) {
  return <div className="school-academic-empty">{icon}<strong>{title}</strong><span>{detail}</span></div>;
}

function Restricted({ detail }: { detail: string }) {
  return <div className="school-academic-restricted"><ShieldCheck size={22} /><span><strong>Minimum-disclosure boundary</strong><small>{detail}</small></span></div>;
}

function InlineError({ message }: { message: string }) {
  return <div className="school-academic-inline-error"><CircleAlert size={15} /><span>{message}</span></div>;
}

function CommandButton({ icon, label, detail, allowed, disabled, onClick }: { icon: React.ReactNode; label: string; detail: string; allowed: boolean; disabled: boolean; onClick: () => void }) {
  return <button type="button" disabled={disabled || !allowed} onClick={onClick}>{icon}<span><strong>{label}</strong><small>{allowed ? detail : "Permission not issued"}</small></span></button>;
}

function weekdayName(day: number): string {
  return ["", "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"][day] ?? `Day ${day}`;
}

function capability(capabilities: AcademicOperationsCapabilities | undefined, key: keyof AcademicOperationsCapabilities): boolean {
  return Boolean(capabilities?.[key]);
}

void capability;
