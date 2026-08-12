"use client";

import {
  ArrowRight,
  BadgeCheck,
  BarChart3,
  BellRing,
  BookCheck,
  CalendarClock,
  Cable,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  ClipboardCheck,
  Clock3,
  DatabaseZap,
  Download,
  FileCheck2,
  FileClock,
  FileWarning,
  FileSpreadsheet,
  Filter,
  GraduationCap,
  ListChecks,
  LoaderCircle,
  LockKeyhole,
  QrCode,
  RefreshCcw,
  ScanLine,
  Search,
  Send,
  Settings2,
  ShieldCheck,
  Sparkles,
  UserCheck,
  UsersRound,
  UserRoundCheck,
  Workflow,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  AcademicAttendanceViewDocument,
  AcademicExamViewDocument,
  AcademicOperationsOverviewDocument,
  AcademicReportViewDocument,
  AcademicTimetableViewDocument,
} from "../packages/api-contracts/generated/typescript/academic-operations-client";
import type { AcademicRuntimeCredentials, ConnectedAcademicRuntime } from "./academic-operations-runtime";
import { academicIdempotencyKey, connectAcademicRuntime } from "./academic-operations-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type OperationsTab = "command" | "attendance" | "schedule" | "exams" | "reports";
type AttendanceStatus = "Present" | "Absent" | "Late" | "Excused";
type AttendanceView = "students" | "staff" | "corrections";
type ExamView = "results" | "setup" | "extensions";
type ExamState = "Marks entry" | "Moderation" | "Approved" | "Publication scheduled";
type RuntimeState = { loading: boolean; error: string };

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const tabForModule: Record<string, OperationsTab> = {
  attendance: "attendance",
  timetable: "schedule",
  examinations: "exams",
  reports: "reports",
};

const attendanceSeed = [
  { id: "ENR-0614", name: "Areeba Zahid", roll: "06-A-14", status: "Present" as AttendanceStatus, source: "QR gate + teacher", time: "07:46" },
  { id: "ENR-0607", name: "Hamza Ali", roll: "06-A-07", status: "Late" as AttendanceStatus, source: "Manual", time: "08:09" },
  { id: "ENR-0611", name: "Sara Imran", roll: "06-A-11", status: "Present" as AttendanceStatus, source: "Offline sync", time: "07:52" },
  { id: "ENR-0602", name: "Ahmed Raza", roll: "06-A-02", status: "Absent" as AttendanceStatus, source: "Manual", time: "—" },
  { id: "ENR-0618", name: "Maryam Noor", roll: "06-A-18", status: "Excused" as AttendanceStatus, source: "Approved leave", time: "—" },
  { id: "ENR-0620", name: "Zainab Khan", roll: "06-A-20", status: "Present" as AttendanceStatus, source: "QR gate + teacher", time: "07:49" },
];

const staffAttendanceSeed = [
  { id: "MEM-TEA-014", name: "Sana Riaz", role: "English Teacher", status: "Present" as AttendanceStatus, source: "Biometric", time: "07:18" },
  { id: "MEM-TEA-021", name: "Usman Tariq", role: "Mathematics Teacher", status: "Late" as AttendanceStatus, source: "QR staff gate", time: "07:42" },
  { id: "MEM-LIB-004", name: "Hira Bashir", role: "Librarian", status: "Present" as AttendanceStatus, source: "Biometric", time: "07:22" },
  { id: "MEM-OPS-009", name: "Kamran Shah", role: "Transport Coordinator", status: "Excused" as AttendanceStatus, source: "Approved leave", time: "—" },
];

const correctionSeed = [
  { id: "COR-2408", person: "Hamza Ali", detail: "Late → Present", reason: "Gate device clock was 18 minutes ahead", requestedBy: "Ms. Sana", state: "Pending", tone: "amber" },
  { id: "COR-2407", person: "Maryam Noor", detail: "Absent → Excused", reason: "Approved medical leave attached", requestedBy: "Mr. Usman", state: "Pending", tone: "amber" },
  { id: "COR-2399", person: "Sana Riaz", detail: "Late → Present", reason: "Official duty before morning register", requestedBy: "HR Desk", state: "Approved", tone: "green" },
];

const scheduleDays = [
  {
    day: "MON",
    date: "27",
    entries: [
      { time: "08:00–08:40", subject: "Mathematics", detail: "Grade 6-A · R-204", tone: "violet", state: "Scheduled" },
      { time: "09:10–09:50", subject: "Physics Lab", detail: "Grade 9-A · Lab 2", tone: "rose", state: "Conflict" },
      { time: "11:20–12:00", subject: "English", detail: "Grade 7-B · R-108", tone: "blue", state: "Substitute" },
      { time: "13:10–13:50", subject: "Computer Science", detail: "Grade 10-A · Lab 1", tone: "green", state: "Scheduled" },
    ],
  },
  {
    day: "TUE",
    date: "28",
    entries: [
      { time: "08:00–08:40", subject: "English", detail: "Grade 6-A · R-204", tone: "blue", state: "Scheduled" },
      { time: "10:10–10:50", subject: "Mathematics", detail: "Grade 8-A · R-303", tone: "violet", state: "Scheduled" },
      { time: "12:10–12:50", subject: "Biology", detail: "Grade 9-B · Lab 3", tone: "green", state: "Scheduled" },
    ],
  },
  {
    day: "WED",
    date: "29",
    entries: [
      { time: "08:50–09:30", subject: "Urdu", detail: "Grade 7-A · R-201", tone: "amber", state: "Scheduled" },
      { time: "10:10–10:50", subject: "Chemistry", detail: "Grade 10-B · Lab 2", tone: "rose", state: "Conflict" },
      { time: "13:10–13:50", subject: "Social Studies", detail: "Grade 6-B · R-205", tone: "blue", state: "Scheduled" },
    ],
  },
  {
    day: "THU",
    date: "30",
    entries: [
      { time: "08:00–08:40", subject: "Mathematics", detail: "Grade 6-A · R-204", tone: "violet", state: "Scheduled" },
      { time: "09:10–09:50", subject: "Computer Science", detail: "Grade 9-A · Lab 1", tone: "green", state: "Scheduled" },
      { time: "11:20–12:00", subject: "English", detail: "Grade 7-B · R-108", tone: "blue", state: "Scheduled" },
    ],
  },
  {
    day: "FRI",
    date: "31",
    entries: [
      { time: "08:00–08:40", subject: "Weekly Assessment", detail: "Grade 8 · Hall A", tone: "amber", state: "Scheduled" },
      { time: "09:10–09:50", subject: "Physics", detail: "Grade 10-A · R-402", tone: "rose", state: "Scheduled" },
      { time: "10:10–10:50", subject: "Art & Design", detail: "Grade 6-A · Studio", tone: "green", state: "Scheduled" },
    ],
  },
];

const examRows = [
  { name: "Grade 8 Term I", classes: "8-A · 8-B", subjects: 9, completion: 100, status: "Moderation", tone: "amber" },
  { name: "Grade 10 Pre-Board", classes: "10-A · 10-B", subjects: 11, completion: 82, status: "Marks entry", tone: "rose" },
  { name: "Grade 6 CBSE Observation", classes: "6-A · 6-B", subjects: 7, completion: 100, status: "Approved", tone: "green" },
  { name: "Middle School Weekly", classes: "7-A · 7-B", subjects: 5, completion: 64, status: "Scheduled", tone: "blue" },
];

const marksSeed = [
  { apiId: null as string | null, name: "Areeba Zahid", roll: "08-A-14", marks: "88.50", grade: "A", state: "Valid" },
  { apiId: null as string | null, name: "Hamza Ali", roll: "08-A-07", marks: "72.00", grade: "B", state: "Valid" },
  { apiId: null as string | null, name: "Sara Imran", roll: "08-A-11", marks: "91.25", grade: "A+", state: "Valid" },
  { apiId: null as string | null, name: "Ahmed Raza", roll: "08-A-02", marks: "", grade: "—", state: "Missing" },
  { apiId: null as string | null, name: "Maryam Noor", roll: "08-A-18", marks: "67.50", grade: "C+", state: "Valid" },
];

const reportLibrary = [
  { icon: UserCheck, name: "Attendance register", detail: "Daily, period or subject register", formats: "PDF · XLSX", tone: "violet" },
  { icon: CalendarClock, name: "Class timetable", detail: "Class, teacher, room or wall chart", formats: "PDF · XLSX", tone: "blue" },
  { icon: FileSpreadsheet, name: "Consolidated marksheet", detail: "Exam, class and subject matrix", formats: "XLSX · CSV", tone: "green" },
  { icon: GraduationCap, name: "Report cards", detail: "Approved result cards in bulk", formats: "PDF", tone: "amber" },
  { icon: BarChart3, name: "Merit & subject analytics", detail: "Ranks, bands and learning gaps", formats: "PDF · XLSX", tone: "rose" },
  { icon: FileCheck2, name: "Transcript", detail: "Verified multi-session history", formats: "PDF", tone: "cyan" },
];

function attendanceLabel(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function attendanceTitle(value: string): AttendanceStatus {
  const normalized = attendanceLabel(value);
  return (["Present", "Absent", "Late", "Excused"] as AttendanceStatus[]).includes(normalized as AttendanceStatus)
    ? normalized as AttendanceStatus
    : normalized === "Leave" ? "Excused" : "Present";
}

function connectedAttendanceRows(document: AcademicAttendanceViewDocument | null) {
  const attributes = document?.data.attributes;
  if (!attributes) return attendanceSeed;
  const register = attributes.registers.find((item) => item.academic_section_id === attributes.selected_section_id);
  const recorded = new Map(register?.entries.map((entry) => [entry.enrollment_id, entry]) ?? []);
  return attributes.roster.map((person) => {
    const entry = recorded.get(person.enrollment_id);
    return {
      id: person.enrollment_id,
      name: person.name,
      roll: person.roll_number ?? person.student_number,
      status: attendanceTitle(entry?.status ?? "present"),
      source: entry?.source ?? "Manual",
      time: entry?.recorded_at ? new Date(entry.recorded_at).toLocaleTimeString("en-PK", { hour: "2-digit", minute: "2-digit" }) : "—",
    };
  });
}

function connectedStaffRows(document: AcademicAttendanceViewDocument | null) {
  const register = document?.data.attributes.staff_register;
  if (!register) return staffAttendanceSeed;
  return register.entries.map((entry) => ({
    id: entry.tenant_membership_id,
    name: entry.name,
    role: entry.role_key.replaceAll("_", " "),
    status: attendanceTitle(entry.status),
    source: entry.source,
    time: new Date(entry.recorded_at).toLocaleTimeString("en-PK", { hour: "2-digit", minute: "2-digit" }),
  }));
}

function connectedCorrections(document: AcademicAttendanceViewDocument | null) {
  const corrections = document?.data.attributes.corrections;
  if (!corrections) return correctionSeed;
  return corrections.map((item) => ({
    id: item.id,
    person: item.name,
    detail: `${attendanceLabel(item.from_status)} → ${attendanceLabel(item.to_status)}`,
    reason: item.reason,
    requestedBy: "Authorized operator",
    state: attendanceLabel(item.status),
    tone: item.status === "approved" ? "green" : item.status === "rejected" ? "rose" : "amber",
  }));
}

function connectedSubstitutions(document: AcademicTimetableViewDocument | null) {
  const attributes = document?.data.attributes;
  if (!attributes) return [
    { id: "SUB-0728-01", title: "English · Grade 7-B", person: "Ms. Sana → Mr. Usman", time: "11:20", load: "4 / 8 periods", state: "Proposed" },
    { id: "SUB-0728-02", title: "Urdu · Grade 6-B", person: "Mr. Kamran → Ms. Hira", time: "09:10", load: "3 / 8 periods", state: "Proposed" },
    { id: "SUB-0728-03", title: "Biology · Grade 9-A", person: "Ms. Rabia → Pending", time: "12:10", load: "Availability required", state: "Needs assignment" },
  ];
  return attributes.substitutions.map((item) => {
    const entry = attributes.entries.find((row) => row.id === item.timetable_entry_id);
    return {
      id: item.id,
      title: `${entry?.subject_name ?? "Class"} · ${entry?.class_name ?? "Assigned class"}-${entry?.section_name ?? ""}`,
      person: `${entry?.teacher_name ?? "Assigned teacher"} → ${item.replacement_teacher_name ?? "Pending"}`,
      time: entry?.starts_at?.slice(0, 5) ?? "—",
      load: item.reason,
      state: attendanceLabel(item.status),
    };
  });
}

function connectedMarks(document: AcademicExamViewDocument | null) {
  const roster = document?.data.attributes.roster;
  if (!roster) return marksSeed;
  return roster.map((row) => ({
    apiId: row.enrollment_id as string | null,
    name: row.name,
    roll: row.roll_number ?? row.student_number,
    marks: row.marks ?? "",
    grade: row.grade_code ?? "—",
    state: row.marks === null && row.attendance_status !== "absent" ? "Missing" : "Valid",
  }));
}

function connectedExamState(document: AcademicExamViewDocument | null): ExamState {
  const attributes = document?.data.attributes;
  const assessment = attributes?.assessments.find((item) => item.id === attributes.selected_assessment_id);
  const status = attributes?.exams.find((item) => item.id === assessment?.exam_id)?.status ?? attributes?.exams[0]?.status;
  return status === "published" || status === "publication_scheduled" ? "Publication scheduled" : status === "approved" ? "Approved" : status === "moderation" || status === "locked" ? "Moderation" : "Marks entry";
}

function connectedReportJobs(document: AcademicReportViewDocument | null) {
  const jobs = document?.data.attributes.jobs;
  if (!jobs) return [
    { id: "rehearsal-1", name: "Grade 8 Term I report cards", format: "PDF", requested: "10:22", status: "Rendering", tone: "blue", checksum: "Pending", downloadable: false },
    { id: "rehearsal-2", name: "July attendance register", format: "XLSX", requested: "09:58", status: "Ready", tone: "green", checksum: "7ad9…31bf", downloadable: true },
  ];
  return jobs.map((job) => ({
    id: job.id,
    name: `${attendanceLabel(job.report_type)} · ${job.purpose}`,
    format: job.format.toUpperCase(),
    requested: new Date(job.created_at).toLocaleTimeString("en-PK", { hour: "2-digit", minute: "2-digit" }),
    status: attendanceLabel(job.status),
    tone: job.status === "ready" ? "green" : job.status === "failed" ? "rose" : job.status === "rendering" ? "blue" : "violet",
    checksum: job.artifact_checksum ? `${job.artifact_checksum.slice(0, 4)}…${job.artifact_checksum.slice(-4)}` : "Pending",
    downloadable: job.download_authorized,
  }));
}

function documentRevision(value: unknown): string {
  const serialized = JSON.stringify(value ?? null);
  let hash = 2166136261;
  for (let index = 0; index < serialized.length; index++) {
    hash ^= serialized.charCodeAt(index);
    hash = Math.imul(hash, 16777619);
  }
  return (hash >>> 0).toString(36);
}

function OpsStatus({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`ops-status ops-${tone}`}>{children}</span>;
}

function AcademicRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedAcademicRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<AcademicRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(),
    email: "",
    password: "",
    mfaCode: "",
    tenantId: "",
    institutionId: "",
    campusId: "",
    academicSessionId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;

  const update = (key: keyof AcademicRuntimeCredentials, value: string) => {
    setCredentials((current) => ({ ...current, [key]: value }));
  };
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectAcademicRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect the academic runtime." });
    }
  };

  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect academic runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><Cable size={20} /></span><div><strong>Connect academic operations</strong><small>Credentials and token remain only in memory and go directly to your Laravel API.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} placeholder="If required" /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
        <label><span>Academic session UUID</span><input required value={credentials.academicSessionId} onChange={(event) => update("academicSessionId", event.target.value)} /></label>
      </div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button className="primary" disabled={state.loading} type="submit">{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect and load academics</button></div>
    </form>
  </div>;
}

function RuntimeNotice({ runtime, state, onConnect, onRefresh }: {
  runtime: ConnectedAcademicRuntime | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => void;
}) {
  return <section className={`sis-live-state ops-runtime-state ${runtime ? "connected" : "rehearsal"}`}>
    <span>{state.loading ? <LoaderCircle className="spin" size={15} /> : runtime ? <CheckCircle2 size={15} /> : <CircleAlert size={15} />}</span>
    <strong>{runtime ? "Authenticated academic API connected" : "Connected UI ready · rehearsal rows visible"}</strong>
    <small>{state.error || (runtime ? `Role-scoped data · token expires ${runtime.expiresAt ? new Date(runtime.expiresAt).toLocaleString("en-PK") : "per server policy"}` : "Connect Laravel to replace sample rows and execute commands.")}</small>
    <button className="button secondary" disabled={state.loading} onClick={runtime ? onRefresh : onConnect}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Refresh" : "Connect"}</button>
  </section>;
}

function OperationsCommand({ onTab, overview }: { onTab: (tab: OperationsTab) => void; overview: AcademicOperationsOverviewDocument | null }) {
  const live = overview?.data.attributes;
  const attendanceTotal = live ? live.attendance.present + live.attendance.absent + live.attendance.late + live.attendance.excused : 1548;
  const attendanceRate = attendanceTotal ? Math.round((live?.attendance.present ?? 1430) / attendanceTotal * 1000) / 10 : 0;
  const queue = [
    { icon: UserCheck, title: live ? `${live.attendance.registers} attendance registers loaded` : "Grade 7-B register missing", detail: live ? `${live.attendance.absent} absent · ${live.attendance.late} late` : "2 periods · submission closes 09:00", action: "Attendance", tab: "attendance" as OperationsTab, tone: live ? "blue" : "rose" },
    { icon: CalendarClock, title: live ? `${live.timetable.open_conflicts} timetable conflicts` : "3 timetable conflicts", detail: live ? `${live.timetable.pending_substitutions} substitutions pending` : "2 rooms · 1 teacher overlap", action: "Resolve", tab: "schedule" as OperationsTab, tone: "amber" },
    { icon: FileCheck2, title: live ? `${live.exams.awaiting_approval} exams await approval` : "Grade 8 Term I ready", detail: "Maker-checker approval required", action: "Review", tab: "exams" as OperationsTab, tone: "violet" },
    { icon: FileClock, title: live ? `${live.reports.queued_or_rendering} academic reports queued` : "28 report cards queued", detail: live ? `${live.reports.ready} artifacts ready` : "Expiry in 21 hours", action: "Jobs", tab: "reports" as OperationsTab, tone: "blue" },
  ];

  return (
    <div className="ops-command-stack">
      <section className="ops-command-grid">
        <article className="panel ops-attendance-overview">
          <div className="ops-card-heading">
            <div><small>{live ? `LIVE · ${live.as_of_date}` : "REHEARSAL · 28 JUL 2026"}</small><h2>Attendance pulse</h2><p>{live ? `${live.attendance.present} of ${attendanceTotal} visible learner entries present` : "1,430 of 1,548 students present"}</p></div>
            <OpsStatus tone="green">{attendanceRate}%</OpsStatus>
          </div>
          <div className="ops-attendance-ring">
            <div><strong>{attendanceRate}%</strong><span>Present</span></div>
          </div>
          <div className="ops-mini-legend">
            <span><i className="green" />Present <strong>{live?.attendance.present ?? 1430}</strong></span>
            <span><i className="rose" />Absent <strong>{live?.attendance.absent ?? 82}</strong></span>
            <span><i className="amber" />Late <strong>{live?.attendance.late ?? 36}</strong></span>
          </div>
          <button className="ops-card-action" onClick={() => onTab("attendance")}>Open live registers <ArrowRight size={14} /></button>
        </article>

        <article className="panel ops-week-overview">
          <div className="ops-card-heading">
            <div><small>ACADEMIC WEEK 12</small><h2>Schedule health</h2><p>386 periods · 97% staffed today</p></div>
            <CalendarClock size={20} />
          </div>
          <div className="ops-week-bars">
            {[88, 96, 82, 94, 72].map((value, index) => <span key={index}><i style={{ height: `${value}%` }} /><em>{["M", "T", "W", "T", "F"][index]}</em></span>)}
          </div>
          <div className="ops-schedule-facts">
            <span><strong>{live?.timetable.open_conflicts ?? 3}</strong><small>conflicts</small></span>
            <span><strong>{live?.timetable.pending_substitutions ?? 7}</strong><small>substitutions</small></span>
            <span><strong>84%</strong><small>room use</small></span>
          </div>
          <button className="ops-card-action" onClick={() => onTab("schedule")}>Open weekly calendar <ArrowRight size={14} /></button>
        </article>

        <article className="panel ops-result-overview">
          <div className="ops-card-heading">
            <div><small>TERM I RESULTS</small><h2>Result readiness</h2><p>Evidence-gated publication pipeline</p></div>
            <BookCheck size={20} />
          </div>
          {[
            ["Marks entered", "1,214 / 1,428", 85, "violet"],
            ["Validated", "1,187 / 1,428", 83, "blue"],
            ["Moderated", "986 / 1,428", 69, "green"],
          ].map(([label, value, progress, tone]) => <div className="ops-progress-row" key={String(label)}><span><strong>{String(label)}</strong><em>{String(value)}</em></span><i><b className={String(tone)} style={{ width: `${progress}%` }} /></i></div>)}
          <div className="ops-result-warning"><CircleAlert size={15} /><span><strong>{live ? `${live.exams.awaiting_marks} exams need marks` : "214 marks pending"}</strong><small>{live ? `${live.exams.awaiting_approval} await controller approval` : "9 subjects block final lock"}</small></span></div>
          <button className="ops-card-action" onClick={() => onTab("exams")}>Open exam control <ArrowRight size={14} /></button>
        </article>
      </section>

      <section className="panel ops-priority-queue">
        <div className="ops-section-heading"><div><h2>Priority work queue</h2><p>Campus-scoped actions ordered by risk and deadline</p></div><button><Filter size={14} /> Filter</button></div>
        <div className="ops-queue-head"><span>Work item</span><span>Evidence</span><span>State</span><span /></div>
        {queue.map((item) => {
          const Icon = item.icon;
          return <button className="ops-queue-row" key={item.title} onClick={() => onTab(item.tab)}><span><i className={item.tone}><Icon size={16} /></i><span><strong>{item.title}</strong><small>{item.detail}</small></span></span><span>Role + tenant + audit</span><OpsStatus tone={item.tone}>{item.action}</OpsStatus><ChevronRight size={15} /></button>;
        })}
      </section>
    </div>
  );
}

function AttendanceWorkspace({ runtime, document, setDocument, state, onConnect }: {
  runtime: ConnectedAcademicRuntime | null;
  document: AcademicAttendanceViewDocument | null;
  setDocument: (value: AcademicAttendanceViewDocument) => void;
  state: RuntimeState;
  onConnect: () => void;
}) {
  const [rows, setRows] = useState(() => connectedAttendanceRows(document));
  const [staffRows, setStaffRows] = useState(() => connectedStaffRows(document));
  const [view, setView] = useState<AttendanceView>("students");
  const [corrections, setCorrections] = useState(() => connectedCorrections(document));
  const [query, setQuery] = useState("");
  const [submitted, setSubmitted] = useState(false);
  const [commandError, setCommandError] = useState("");
  const [commandBusy, setCommandBusy] = useState(false);
  const attributes = document?.data.attributes;

  const refresh = useCallback(async (academicSectionId = attributes?.selected_section_id ?? undefined) => {
    if (!runtime) return;
    setCommandError("");
    try {
      setDocument(await runtime.client.getAttendance({ academicSectionId: academicSectionId ?? undefined, perPage: 100 }));
    } catch (cause) {
      setCommandError(cause instanceof Error ? cause.message : "Unable to refresh attendance.");
    }
  }, [attributes?.selected_section_id, runtime, setDocument]);

  const activeRows = view === "staff" ? staffRows : rows;
  const filtered = activeRows.filter((row) => `${row.name} ${"roll" in row ? row.roll : row.role}`.toLowerCase().includes(query.toLowerCase()));
  const counts = rows.reduce<Record<AttendanceStatus, number>>((result, row) => {
    result[row.status]++;
    return result;
  }, { Present: 0, Absent: 0, Late: 0, Excused: 0 });

  const updateStatus = (id: string, status: AttendanceStatus) => {
    setSubmitted(false);
    if (view === "staff") {
      setStaffRows((current) => current.map((row) => row.id === id ? { ...row, status, source: "Manual" } : row));
    } else {
      setRows((current) => current.map((row) => row.id === id ? { ...row, status, source: "Manual" } : row));
    }
  };

  const submitRegister = async () => {
    if (!runtime || !attributes?.selected_section_id) {
      onConnect();
      return;
    }
    if (!attributes.capabilities.submit_attendance) {
      setCommandError("This role can read the register but cannot submit attendance.");
      return;
    }
    setCommandBusy(true);
    setCommandError("");
    try {
      await runtime.client.submitAttendanceRegister({
        academic_section_id: attributes.selected_section_id,
        attendance_on: attributes.date,
        scope: "daily",
        entries: rows.map((row) => ({
          enrollment_id: row.id,
          status: row.status.toLowerCase() as "present" | "absent" | "late" | "excused",
          source: "manual",
        })),
      }, academicIdempotencyKey("attendance-register"));
      setSubmitted(true);
      await refresh();
    } catch (cause) {
      setCommandError(cause instanceof Error ? cause.message : "Unable to submit attendance.");
    } finally {
      setCommandBusy(false);
    }
  };

  const decideCorrection = async (id: string, decision: "approved" | "rejected") => {
    if (!runtime || !attributes?.capabilities.approve_attendance_correction) {
      setCommandError("A connected checker with correction approval permission is required.");
      return;
    }
    setCommandBusy(true);
    setCommandError("");
    try {
      await runtime.client.decideAttendanceCorrection(id, { decision, decision_reason: "Evidence reviewed in the academic operations workspace." });
      await refresh();
    } catch (cause) {
      setCommandError(cause instanceof Error ? cause.message : "Unable to decide the correction.");
    } finally {
      setCommandBusy(false);
    }
  };

  return (
    <div className="ops-attendance-stack">
      <RuntimeNotice runtime={runtime} state={{ ...state, error: commandError || state.error }} onConnect={onConnect} onRefresh={() => void refresh()} />
      <nav className="ops-subtabs" aria-label="Attendance workspaces">
        {[
          ["students", UserCheck, "Learner registers", attributes ? attributes.roster.length : "1,548"],
          ["staff", UsersRound, "Staff attendance", attributes?.staff_register?.entries.length ?? "186"],
          ["corrections", ClipboardCheck, "Correction approvals", corrections.filter((item) => item.state === "Pending").length],
        ].map(([id, Icon, label, count]) => {
          const IconComponent = Icon as typeof UserCheck;
          return <button className={view === id ? "active" : ""} key={String(id)} onClick={() => { setView(id as AttendanceView); setQuery(""); setSubmitted(false); }}><IconComponent size={15} /><span>{String(label)}</span><em>{String(count)}</em></button>;
        })}
      </nav>

      <section className="ops-attendance-kpis">
        {[
          ["Learner present", "1,430", "92.4% campus", "green", UserRoundCheck],
          ["Staff present", "174", "93.5% campus", "blue", UsersRound],
          ["Device events", "1,282", "0 duplicate imports", "violet", QrCode],
          ["Open corrections", String(corrections.filter((item) => item.state === "Pending").length).padStart(2, "0"), "Maker-checker queue", "amber", ClipboardCheck],
        ].map(([label, value, detail, tone, Icon]) => {
          const IconComponent = Icon as typeof UserRoundCheck;
          return <article className="panel" key={String(label)}><span className={String(tone)}><IconComponent size={18} /></span><div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div></article>;
        })}
      </section>

      {view !== "corrections" && <section className="panel ops-register">
        <div className="ops-section-heading ops-register-heading">
          <div><small>{view === "staff" ? "CURRENT CAMPUS · STAFF REGISTER" : `${attributes?.sections.find((section) => section.id === attributes.selected_section_id)?.class_name ?? "GRADE 6"}-${attributes?.sections.find((section) => section.id === attributes.selected_section_id)?.name ?? "A"} · DAILY REGISTER`}</small><h2>{view === "staff" ? "Staff attendance" : "Morning attendance"}</h2><p>{attributes?.date ?? "Tuesday, 28 July 2026"} · role-scoped register</p></div>
          <div><OpsStatus tone={runtime ? "green" : "violet"}><QrCode size={13} /> {runtime ? "Connected evidence" : "Device sync rehearsal"}</OpsStatus><button className="button primary" disabled={commandBusy || view === "staff"} onClick={() => void submitRegister()}>{commandBusy ? <LoaderCircle className="spin" size={14} /> : <Send size={14} />} Submit {view === "staff" ? "staff " : ""}register</button></div>
        </div>
        <div className="ops-register-tools">
          <label><Search size={15} /><input aria-label="Search attendance register" placeholder={view === "staff" ? "Search staff member or role" : "Search student or roll number"} value={query} onChange={(event) => setQuery(event.target.value)} /></label>
          <span><ScanLine size={15} /> {view === "staff" ? "2 biometric/QR events reconciled" : "4 QR/offline events reconciled"}</span>
          <button><RefreshCcw size={14} /> Sync events</button>
          {runtime && view === "students" && <select aria-label="Select attendance section" value={attributes?.selected_section_id ?? ""} onChange={(event) => void refresh(event.target.value)}>{attributes?.sections.map((section) => <option key={section.id} value={section.id}>{section.class_name} · {section.name}</option>)}</select>}
        </div>
        <div className="ops-register-head"><span>{view === "staff" ? "Staff member" : "Student"}</span><span>Source</span><span>Recorded</span><span>Status</span></div>
        {filtered.map((row) => <div className="ops-register-row" key={row.id}><span><i>{row.name.split(" ").map((part) => part[0]).join("").slice(0, 2)}</i><span><strong>{row.name}</strong><small>{"roll" in row ? `${row.roll} · ${row.id}` : `${row.role} · ${row.id}`}</small></span></span><span>{row.source}</span><span>{row.time}</span><span className="ops-attendance-options">{(["Present", "Absent", "Late", "Excused"] as AttendanceStatus[]).map((status) => <button aria-label={`Mark ${row.name} ${status}`} className={`${row.status === status ? "active" : ""} status-${status.toLowerCase()}`} key={status} onClick={() => updateStatus(row.id, status)}>{status[0]}</button>)}</span></div>)}
        <footer className="ops-register-footer"><span><ShieldCheck size={14} /> Every post-submission correction requires reason, separate approval and immutable evidence.</span><strong>{filtered.length} visible · {view === "staff" ? staffRows.filter((row) => row.status === "Present").length : counts.Present} present</strong></footer>
      </section>}

      {view === "corrections" && <section className="panel ops-governance-board">
        <div className="ops-section-heading"><div><small>ATTENDANCE GOVERNANCE</small><h2>Correction approval queue</h2><p>Original entries stay immutable until a different authorized actor approves the change.</p></div><OpsStatus tone="amber">{corrections.filter((item) => item.state === "Pending").length} pending</OpsStatus></div>
        <div className="ops-review-head"><span>Person & requested change</span><span>Reason</span><span>Requested by</span><span>Decision</span></div>
        {corrections.map((item) => <div className="ops-review-row" key={item.id}><span><i className={item.state === "Approved" ? "green" : "amber"}>{item.state === "Approved" ? <BadgeCheck size={16} /> : <FileWarning size={16} />}</i><span><strong>{item.person}</strong><small>{item.detail} · {item.id}</small></span></span><span>{item.reason}</span><span>{item.requestedBy}</span><span>{item.state === "Pending" ? <span className="ops-decision-actions"><button disabled={commandBusy} onClick={() => runtime ? void decideCorrection(item.id, "rejected") : setCorrections((current) => current.map((row) => row.id === item.id ? { ...row, state: "Rejected", tone: "rose" } : row))}>Reject</button><button className="approve" disabled={commandBusy} onClick={() => runtime ? void decideCorrection(item.id, "approved") : setCorrections((current) => current.map((row) => row.id === item.id ? { ...row, state: "Approved", tone: "green" } : row))}>Approve</button></span> : <OpsStatus tone={item.tone}>{item.state}</OpsStatus>}</span></div>)}
        <footer className="ops-register-footer"><span><Workflow size={14} /> Request → maker-checker decision → register totals recalculated → audit event.</span><strong>No silent overwrite</strong></footer>
      </section>}

      {submitted && <section className="panel ops-success-banner"><CheckCircle2 size={18} /><span><strong>{view === "staff" ? "Staff register" : "Learner register"} {runtime ? "committed successfully" : "staged successfully"}</strong><small>{runtime ? "The Laravel action accepted the tenant-scoped idempotent command and the register was reloaded." : "Idempotency, membership and source-event checks will run when connected."}</small></span><OpsStatus tone="green">{runtime ? "API confirmed" : "Ready for API"}</OpsStatus></section>}
    </div>
  );
}

function ScheduleWorkspace({ runtime, document, setDocument, state, onConnect }: {
  runtime: ConnectedAcademicRuntime | null;
  document: AcademicTimetableViewDocument | null;
  setDocument: (value: AcademicTimetableViewDocument) => void;
  state: RuntimeState;
  onConnect: () => void;
}) {
  const [resolved, setResolved] = useState<string[]>([]);
  const [substitutions, setSubstitutions] = useState(() => connectedSubstitutions(document));
  const [draft, setDraft] = useState({ offeringId: document?.data.attributes.offerings[0]?.id ?? "", weekday: 1, startsAt: "08:00", endsAt: "08:40", roomCode: "" });
  const [command, setCommand] = useState(emptyRuntimeState);
  const attributes = document?.data.attributes;
  const refresh = useCallback(async () => {
    if (!runtime) return;
    setCommand({ loading: true, error: "" });
    try {
      const next = await runtime.client.getTimetable({ perPage: 100 });
      setDocument(next);
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to refresh the timetable." });
    }
  }, [runtime, setDocument]);


  const calendarDays = attributes ? [1, 2, 3, 4, 5].map((weekday) => ({
    day: ["MON", "TUE", "WED", "THU", "FRI"][weekday - 1],
    date: String(weekday),
    entries: attributes.entries.filter((entry) => entry.weekday === weekday).map((entry) => ({
      time: `${entry.starts_at.slice(0, 5)}–${entry.ends_at.slice(0, 5)}`,
      subject: entry.subject_name ?? "Unassigned subject",
      detail: `${entry.class_name}-${entry.section_name} · ${entry.room_code ?? "Room pending"}`,
      tone: entry.status === "conflict" ? "rose" : weekday % 2 ? "violet" : "blue",
      state: attendanceLabel(entry.status),
    })),
  })) : scheduleDays;
  const conflictKey = (day: string, subject: string) => `${day}-${subject}`;

  const createEntry = async () => {
    if (!runtime) { onConnect(); return; }
    const offering = attributes?.offerings.find((item) => item.id === draft.offeringId);
    if (!offering || !attributes?.capabilities.manage_timetable) {
      setCommand({ loading: false, error: "An authorized timetable manager and subject offering are required." });
      return;
    }
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.createTimetableEntry({
        academic_section_id: offering.academic_section_id,
        subject_offering_id: offering.id,
        weekday: draft.weekday as 1 | 2 | 3 | 4 | 5 | 6 | 7,
        starts_at: draft.startsAt,
        ends_at: draft.endsAt,
        room_code: draft.roomCode || null,
      }, academicIdempotencyKey("timetable-entry"));
      await refresh();
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to create the timetable entry." });
    }
  };

  const decideSubstitution = async (id: string, decision: "approved" | "rejected") => {
    if (!runtime || !attributes?.capabilities.approve_substitution) {
      setCommand({ loading: false, error: "A connected checker with substitution approval permission is required." });
      return;
    }
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.decideTimetableSubstitution(id, { decision, decision_reason: "Availability and workload evidence reviewed." });
      await refresh();
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to decide the substitution." });
    }
  };

  return (
    <div className="ops-schedule-stack">
      <RuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void refresh()} />
      <section className="panel ops-calendar">
        <div className="ops-section-heading">
          <div><small>27–31 JULY 2026</small><h2>Conflict-aware timetable</h2><p>Classes, teachers, rooms, substitutions and shared resources</p></div>
          <div className="ops-calendar-controls"><button>Today</button><button>‹</button><button>›</button><span><button>Day</button><button className="active">Week</button></span></div>
        </div>
        <div className="ops-calendar-grid">
          {calendarDays.map((column) => <div className="ops-calendar-day" key={column.day}><header><span>{column.day}</span><strong>{column.date}</strong></header><div>{column.entries.map((entry) => {
            const key = conflictKey(column.day, entry.subject);
            const state = resolved.includes(key) && entry.state === "Conflict" ? "Resolved" : entry.state;
            return <button className={`ops-calendar-event ${entry.tone} ${state === "Conflict" ? "has-conflict" : ""}`} key={`${entry.time}-${entry.subject}`}><small>{entry.time}</small><strong>{entry.subject}</strong><span>{entry.detail}</span><em>{state}</em></button>;
          })}</div></div>)}
        </div>
      </section>

      {runtime && <section className="panel ops-connected-composer">
        <div className="ops-section-heading"><div><h2>Schedule a period</h2><p>Connected command · overlap detection remains server-authoritative</p></div><OpsStatus tone={attributes?.capabilities.manage_timetable ? "green" : "amber"}>{attributes?.role_scope ?? "role"} scope</OpsStatus></div>
        <div className="ops-form-grid">
          <label><span>Subject offering</span><select value={draft.offeringId} onChange={(event) => setDraft((current) => ({ ...current, offeringId: event.target.value }))}>{attributes?.offerings.map((offering) => <option value={offering.id} key={offering.id}>{offering.class_name}-{offering.section_name} · {offering.subject_name}</option>)}</select></label>
          <label><span>Weekday</span><select value={draft.weekday} onChange={(event) => setDraft((current) => ({ ...current, weekday: Number(event.target.value) }))}>{["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"].map((day, index) => <option value={index + 1} key={day}>{day}</option>)}</select></label>
          <label><span>Starts</span><input type="time" value={draft.startsAt} onChange={(event) => setDraft((current) => ({ ...current, startsAt: event.target.value }))} /></label>
          <label><span>Ends</span><input type="time" value={draft.endsAt} onChange={(event) => setDraft((current) => ({ ...current, endsAt: event.target.value }))} /></label>
          <label><span>Room</span><input value={draft.roomCode} onChange={(event) => setDraft((current) => ({ ...current, roomCode: event.target.value }))} placeholder="Optional" /></label>
        </div>
        <button className="button primary" disabled={command.loading || !attributes?.capabilities.manage_timetable} onClick={() => void createEntry()}>{command.loading ? <LoaderCircle className="spin" size={14} /> : <CalendarClock size={14} />} Validate and schedule</button>
      </section>}

      <section className="ops-schedule-bottom">
        <article className="panel ops-conflicts">
          <div className="ops-section-heading"><div><h2>Conflict review</h2><p>Blocking overlaps stay visible until explicitly resolved</p></div><OpsStatus tone="rose">{attributes ? attributes.conflicts.filter((item) => item.status === "open").length : Math.max(0, 2 - resolved.length)} open</OpsStatus></div>
          {(attributes ? attributes.conflicts.map((item) => {
            const entry = attributes.entries.find((row) => row.id === item.timetable_entry_id);
            return { key: item.id, title: `${entry?.subject_name ?? "Timetable entry"} · ${entry?.class_name ?? "Class"}-${entry?.section_name ?? ""}`, detail: `${item.conflict_type.replaceAll("_", " ")} · ${entry?.starts_at?.slice(0, 5) ?? ""}`, type: attendanceLabel(item.conflict_type) };
          }) : [
            { key: "MON-Physics Lab", title: "Physics Lab · Grade 9-A", detail: "Lab 2 already reserved · 09:10–09:50", type: "Room overlap" },
            { key: "WED-Chemistry", title: "Chemistry · Grade 10-B", detail: "Teacher assigned to Grade 8-A · 10:10–10:50", type: "Teacher overlap" },
          ]).map((conflict) => {
            const done = resolved.includes(conflict.key);
            return <div className="ops-conflict-row" key={conflict.key}><span className={done ? "green" : "rose"}>{done ? <Check size={16} /> : <CircleAlert size={16} />}</span><span><strong>{conflict.title}</strong><small>{conflict.detail}</small></span><OpsStatus tone={done ? "green" : "rose"}>{done ? "Resolved" : conflict.type}</OpsStatus><button disabled={done || Boolean(runtime)} onClick={() => setResolved((items) => [...items, conflict.key])}>{runtime ? "Server action required" : done ? "Recorded" : "Resolve"}</button></div>;
          })}
        </article>
        <article className="panel ops-substitutions">
          <div className="ops-section-heading"><div><h2>Substitution approval desk</h2><p>Availability, workload, approval and notification evidence</p></div><Sparkles size={18} /></div>
          {substitutions.map((item) => <div className="ops-substitution-row" key={item.id}><span><strong>{item.title}</strong><small>{item.person} · {item.load}</small></span><em>{item.time}</em>{item.state === "Proposed" ? <span className="ops-decision-actions"><button disabled={command.loading} onClick={() => runtime ? void decideSubstitution(item.id, "rejected") : setSubstitutions((current) => current.map((row) => row.id === item.id ? { ...row, state: "Rejected" } : row))}>Reject</button><button className="approve" disabled={command.loading} onClick={() => runtime ? void decideSubstitution(item.id, "approved") : setSubstitutions((current) => current.map((row) => row.id === item.id ? { ...row, state: "Approved" } : row))}>Approve</button></span> : <OpsStatus tone={item.state === "Approved" ? "green" : item.state === "Rejected" ? "rose" : "amber"}>{item.state}</OpsStatus>}</div>)}
          <footer className="ops-inline-proof"><BellRing size={14} /><span>Approved decisions create outbox events for both teachers and the affected class.</span></footer>
        </article>
      </section>
    </div>
  );
}

function ExamsWorkspace({ runtime, document, setDocument, state, onConnect }: {
  runtime: ConnectedAcademicRuntime | null;
  document: AcademicExamViewDocument | null;
  setDocument: (value: AcademicExamViewDocument) => void;
  state: RuntimeState;
  onConnect: () => void;
}) {
  const [examView, setExamView] = useState<ExamView>("results");
  const [examState, setExamState] = useState<ExamState>(() => connectedExamState(document));
  const [marks, setMarks] = useState(() => connectedMarks(document));
  const [setupRecorded, setSetupRecorded] = useState(false);
  const [extensionEvidence, setExtensionEvidence] = useState<Record<string, boolean>>({});
  const [command, setCommand] = useState(emptyRuntimeState);
  const attributes = document?.data.attributes;
  const selectedAssessment = attributes?.assessments.find((assessment) => assessment.id === attributes.selected_assessment_id);
  const selectedExam = attributes?.exams.find((exam) => exam.id === selectedAssessment?.exam_id) ?? attributes?.exams[0];

  const refresh = useCallback(async (assessmentId = attributes?.selected_assessment_id ?? undefined) => {
    if (!runtime) return;
    setCommand({ loading: true, error: "" });
    try {
      setDocument(await runtime.client.getExamWorkspace({ assessmentId: assessmentId ?? undefined, perPage: 100 }));
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to refresh exams." });
    }
  }, [attributes?.selected_assessment_id, runtime, setDocument]);

  const missing = marks.filter((row) => row.marks === "").length;
  const next = async () => {
    if (!runtime) {
      if (examState === "Marks entry" && missing === 0) setExamState("Moderation");
      else if (examState === "Moderation") setExamState("Approved");
      else if (examState === "Approved") setExamState("Publication scheduled");
      return;
    }
    if (!selectedExam || !selectedAssessment) {
      setCommand({ loading: false, error: "Select an authorized exam assessment first." });
      return;
    }
    setCommand({ loading: true, error: "" });
    try {
      if (examState === "Marks entry") {
        if (!attributes?.capabilities.enter_marks || !attributes.capabilities.lock_marks) throw new Error("This role cannot enter and lock marks.");
        await runtime.client.recordAssessmentMarks(selectedAssessment.id, {
          results: marks.map((row) => ({
            enrollment_id: row.apiId as string,
            marks: row.marks || null,
            attendance_status: row.marks ? "present" : "absent",
          })),
        });
        await runtime.client.lockExamResults(selectedExam.id);
      } else if (examState === "Moderation") {
        if (!attributes?.capabilities.approve_results) throw new Error("Reconnect as a different authorized examination controller to approve results.");
        await runtime.client.approveExamResults(selectedExam.id);
      } else if (examState === "Approved") {
        if (!attributes?.capabilities.publish_results) throw new Error("This role cannot publish results.");
        await runtime.client.publishExamResults(selectedExam.id, { audience: "students_and_guardians", delivery_channels: ["portal"] });
      }
      await refresh(selectedAssessment.id);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to advance the result workflow." });
    }
  };
  const buttonLabel = examState === "Marks entry" ? "Lock marks for moderation" : examState === "Moderation" ? "Approve as controller" : examState === "Approved" ? "Schedule publication" : "Publication scheduled";

  const updateMark = (name: string, value: string) => {
    if (!/^\d{0,3}(?:\.\d{0,2})?$/.test(value)) return;
    const number = Number(value || 0);
    const grade = value === "" ? "—" : number >= 90 ? "A+" : number >= 80 ? "A" : number >= 70 ? "B" : number >= 60 ? "C+" : "F";
    setMarks((rows) => rows.map((row) => row.name === name ? { ...row, marks: value, grade, state: value === "" ? "Missing" : "Valid" } : row));
  };

  return (
    <div className="ops-exam-stack">
      <RuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void refresh()} />
      <nav className="ops-subtabs" aria-label="Examination workspaces">
        {[
          ["results", BookCheck, "Marks & publication", attributes?.exams.length ?? "7"],
          ["setup", Settings2, "Exam setup", attributes?.assessments.length ?? "4"],
          ["extensions", DatabaseZap, "CBSE & online", "12"],
        ].map(([id, Icon, label, count]) => {
          const IconComponent = Icon as typeof BookCheck;
          return <button className={examView === id ? "active" : ""} key={String(id)} onClick={() => setExamView(id as ExamView)}><IconComponent size={15} /><span>{String(label)}</span><em>{String(count)}</em></button>;
        })}
      </nav>

      {examView === "results" && <>
      <section className="ops-exam-kpis">
        {[
          ["Result completion", "86%", "Term I", "violet"],
          ["Marks pending", "214", "9 subjects", "rose"],
          ["Online exams", "12", "4 scheduled", "blue"],
          ["Approvals", "7", "Controller queue", "amber"],
        ].map(([label, value, detail, tone]) => <article className="panel" key={label}><span className={tone}><BookCheck size={18} /></span><div><small>{label}</small><strong>{value}</strong><em>{detail}</em></div></article>)}
      </section>

      <section className="ops-exam-layout">
        <article className="panel ops-exam-register">
          <div className="ops-section-heading"><div><h2>Exam register</h2><p>Setup, marks readiness, moderation and publication state</p></div><button><Filter size={14} /> Term I</button></div>
          <div className="ops-exam-head"><span>Exam</span><span>Subjects</span><span>Completion</span><span>Status</span></div>
          {(attributes ? attributes.exams.map((exam) => {
            const assessments = attributes.assessments.filter((assessment) => assessment.exam_id === exam.id);
            const resultCount = assessments.reduce((total, item) => total + Number(item.result_count), 0);
            const completed = assessments.reduce((total, item) => total + Number(item.completed_result_count), 0);
            const completion = resultCount ? Math.round(completed / resultCount * 100) : 0;
            return { name: exam.name, classes: `${exam.code} · ${exam.exam_type}`, subjects: assessments.length, completion, status: attendanceLabel(exam.status), tone: exam.status === "published" ? "green" : exam.status === "approved" ? "blue" : "amber" };
          }) : examRows).map((exam) => <button className="ops-exam-row" key={exam.name}><span><strong>{exam.name}</strong><small>{exam.classes}</small></span><span>{exam.subjects}</span><span><i><b style={{ width: `${exam.completion}%` }} /></i><em>{exam.completion}%</em></span><OpsStatus tone={exam.tone}>{exam.status}</OpsStatus><ChevronRight size={14} /></button>)}
        </article>
        <aside className="panel ops-approval-pipeline">
          <div className="ops-section-heading"><div><h2>Publication control</h2><p>{selectedExam?.name ?? "Grade 8 Term I"}</p></div><LockKeyhole size={18} /></div>
          {[
            ["01", "Marks entry", "Teacher · versioned rows"],
            ["02", "Moderation", "Marks lock · no missing rows"],
            ["03", "Approval", "Different examination controller"],
            ["04", "Publication", "Scheduled portal delivery"],
          ].map(([step, label, detail], index) => {
            const states: ExamState[] = ["Marks entry", "Moderation", "Approved", "Publication scheduled"];
            const activeIndex = states.indexOf(examState);
            return <span className={index <= activeIndex ? "complete" : ""} key={step}><em>{index < activeIndex ? <Check size={13} /> : step}</em><span><strong>{label}</strong><small>{detail}</small></span></span>;
          })}
          <button className="button primary" disabled={command.loading || examState === "Publication scheduled" || (examState === "Marks entry" && missing > 0)} onClick={() => void next()}>{command.loading ? <LoaderCircle className="spin" size={14} /> : buttonLabel} {!command.loading && <ArrowRight size={14} />}</button>
          {missing > 0 && examState === "Marks entry" && <small className="ops-pipeline-block"><CircleAlert size={13} /> {missing} missing mark blocks the lock.</small>}
        </aside>
      </section>

      <section className="panel ops-marks-entry">
        <div className="ops-section-heading"><div><small>{selectedAssessment ? `${selectedAssessment.class_name}-${selectedAssessment.section_name} · ${selectedAssessment.subject_name} · ${(selectedAssessment.maximum_marks_scaled / 100).toFixed(2)} MARKS` : "GRADE 8-A · MATHEMATICS · 100 MARKS"}</small><h2>Validated marks entry</h2><p>Two-decimal fixed-point calculation; no floating-point grade drift</p></div><div>{runtime && <select aria-label="Select assessment" value={attributes?.selected_assessment_id ?? ""} onChange={(event) => void refresh(event.target.value)}>{attributes?.assessments.map((assessment) => <option value={assessment.id} key={assessment.id}>{assessment.class_name}-{assessment.section_name} · {assessment.subject_name}</option>)}</select>}<OpsStatus tone="violet">{examState}</OpsStatus></div></div>
        <div className="ops-marks-head"><span>Student</span><span>Marks</span><span>Grade</span><span>Validation</span></div>
        {marks.map((row) => <div className="ops-marks-row" key={row.apiId ?? row.name}><span><strong>{row.name}</strong><small>{row.roll}</small></span><label><input aria-label={`Marks for ${row.name}`} disabled={examState !== "Marks entry"} placeholder="0.00" value={row.marks} onChange={(event) => updateMark(row.name, event.target.value)} /><em>/ {selectedAssessment ? (selectedAssessment.maximum_marks_scaled / 100).toFixed(2) : "100.00"}</em></label><strong>{row.grade}</strong><OpsStatus tone={row.state === "Valid" ? "green" : "rose"}>{row.state}</OpsStatus></div>)}
      </section>
      </>}

      {examView === "setup" && <section className="ops-setup-layout">
        <article className="panel ops-exam-setup">
          <div className="ops-section-heading"><div><small>TERM I · 2026–27</small><h2>Exam setup composer</h2><p>One governed definition for dates, grade scale, assessments, rooms and board extensions.</p></div><OpsStatus tone={setupRecorded ? "green" : "violet"}>{setupRecorded ? "Setup staged" : "Draft v1"}</OpsStatus></div>
          <div className="ops-form-grid">
            <label><span>Exam name</span><input defaultValue="Grade 8 Term I" aria-label="Exam name" /></label>
            <label><span>Exam code</span><input defaultValue="G08-T1-2026" aria-label="Exam code" /></label>
            <label><span>Type</span><select defaultValue="term" aria-label="Exam type"><option value="term">Term</option><option value="cbse">CBSE</option><option value="online">Online</option><option value="practical">Practical</option></select></label>
            <label><span>Grade scale</span><select defaultValue="standard" aria-label="Grade scale"><option value="standard">Standard A+–F</option><option value="board">Board scale</option></select></label>
            <label><span>Starts</span><input type="date" defaultValue="2026-09-14" aria-label="Exam start date" /></label>
            <label><span>Ends</span><input type="date" defaultValue="2026-09-25" aria-label="Exam end date" /></label>
          </div>
          <div className="ops-assessment-plan">
            <div><span><strong>Mathematics</strong><small>Grade 8-A · 100.00 marks · Pass 40.00</small></span><OpsStatus tone="green">14 Sep · Hall A</OpsStatus></div>
            <div><span><strong>Science</strong><small>Grade 8-A · 100.00 marks · Pass 40.00</small></span><OpsStatus tone="green">16 Sep · Lab 2</OpsStatus></div>
            <div><span><strong>English</strong><small>Grade 8-A · 100.00 marks · Pass 40.00</small></span><OpsStatus tone="blue">18 Sep · Hall A</OpsStatus></div>
          </div>
          <button className="button primary ops-wide-action" onClick={() => setSetupRecorded(true)}><CheckCircle2 size={15} /> {runtime ? "Prepare setup draft (assessment selection required)" : "Validate and stage exam setup"}</button>
        </article>
        <aside className="panel ops-setup-checks">
          <div className="ops-section-heading"><div><h2>Setup controls</h2><p>Required before marks entry opens</p></div><ShieldCheck size={18} /></div>
          {[
            ["Fixed-point marks", "Decimal strings convert to scaled integers"],
            ["Date boundaries", "Assessment slots stay inside exam dates"],
            ["Section & subject identity", "No ambiguous legacy joins"],
            ["Grade-scale coverage", "No gaps or overlapping bands"],
            ["Versioned setup", "Published setup cannot be silently edited"],
          ].map(([title, detail]) => <span key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></span>)}
        </aside>
      </section>}

      {examView === "extensions" && <section className="ops-extension-grid">
        {[
          { id: "cbse", icon: ClipboardCheck, title: "CBSE competency observations", detail: "Competency code, achievement level and evidence remain an extension over the shared result core.", status: "18 observations", tone: "violet" },
          { id: "online", icon: DatabaseZap, title: "Online assessment attempts", detail: "Replay-safe attempt number, submission hash, timing and proctor evidence stay separate from marks.", status: "12 active exams", tone: "blue" },
        ].map((extension) => {
          const Icon = extension.icon;
          const recorded = extensionEvidence[extension.id];
          return <article className="panel ops-extension-card" key={extension.id}><header><span className={extension.tone}><Icon size={19} /></span><OpsStatus tone={recorded ? "green" : extension.tone}>{recorded ? "Evidence staged" : extension.status}</OpsStatus></header><h2>{extension.title}</h2><p>{extension.detail}</p><div className="ops-extension-facts"><span><strong>Tenant scoped</strong><small>Forced RLS</small></span><span><strong>Versioned</strong><small>No overwrite</small></span><span><strong>Audited</strong><small>Actor + evidence</small></span></div><button onClick={() => setExtensionEvidence((current) => ({ ...current, [extension.id]: true }))}>{recorded ? <CheckCircle2 size={14} /> : <ArrowRight size={14} />} {recorded ? "Evidence recorded" : "Record sample evidence"}</button></article>;
        })}
        <article className="panel ops-evidence-ledger">
          <div className="ops-section-heading"><div><h2>Adapter evidence ledger</h2><p>Shared exam identity with provider-specific proof</p></div><ListChecks size={18} /></div>
          {[
            ["CBSE · Science observation", "Competency SCI-OBS-06", "Ready", "green"],
            ["Online · Mathematics quiz", "Attempt 1 · hash verified", "Submitted", "blue"],
            ["Online · English assessment", "Proctor evidence missing", "Blocked", "rose"],
          ].map(([title, detail, state, tone]) => <span key={title}><i className={tone}><FileCheck2 size={15} /></i><span><strong>{title}</strong><small>{detail}</small></span><OpsStatus tone={tone}>{state}</OpsStatus></span>)}
        </article>
      </section>}
    </div>
  );
}

function ReportsWorkspace({ runtime, document, setDocument, state, onConnect }: {
  runtime: ConnectedAcademicRuntime | null;
  document: AcademicReportViewDocument | null;
  setDocument: (value: AcademicReportViewDocument) => void;
  state: RuntimeState;
  onConnect: () => void;
}) {
  const [acknowledged, setAcknowledged] = useState<string[]>(["Areeba Zahid"]);
  const [jobs, setJobs] = useState(() => connectedReportJobs(document));
  const [command, setCommand] = useState(emptyRuntimeState);
  const attributes = document?.data.attributes;

  const refreshJobs = useCallback(async () => {
    if (!runtime) {
      setJobs((current) => current.map((job) => job.status === "Rendering" || job.status === "Queued" ? { ...job, status: "Ready", tone: "green", checksum: "b5e2…8a10", downloadable: true } : job));
      return;
    }
    setCommand({ loading: true, error: "" });
    try {
      setDocument(await runtime.client.getReportJobs({ perPage: 100 }));
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to refresh report jobs." });
    }
  }, [runtime, setDocument]);


  const queueReport = async (name: string, formats: string) => {
    if (!runtime) {
      setJobs((current) => [{ id: `rehearsal-${Date.now()}`, name, format: formats.split(" · ")[0], requested: "Now", status: "Queued", tone: "violet", checksum: "Pending", downloadable: false }, ...current]);
      return;
    }
    if (!attributes?.capabilities.queue_report) {
      setCommand({ loading: false, error: "This connected role cannot export academic reports." });
      return;
    }
    const typeMap: Record<string, "attendance_register" | "class_timetable" | "marksheet" | "report_card" | "transcript" | "merit_list"> = {
      "Attendance register": "attendance_register",
      "Class timetable": "class_timetable",
      "Consolidated marksheet": "marksheet",
      "Report cards": "report_card",
      "Merit & subject analytics": "merit_list",
      Transcript: "transcript",
    };
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.queueAcademicReport({
        report_type: typeMap[name] ?? "marksheet",
        format: formats.split(" · ")[0].toLowerCase() as "pdf" | "xlsx" | "csv",
        purpose: `Authorized ${name.toLowerCase()} review`,
        filters: { academic_session_id: runtime.context.academicSessionId },
      });
      await refreshJobs();
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to queue the report." });
    }
  };

  return (
    <div className="ops-report-stack">
      <RuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void refreshJobs()} />
      <section className="ops-report-grid">
        {reportLibrary.map((report) => {
          const Icon = report.icon;
          return <article className="panel" key={report.name}><span className={report.tone}><Icon size={19} /></span><div><strong>{report.name}</strong><p>{report.detail}</p><small>{report.formats}</small></div><button disabled={command.loading} onClick={() => void queueReport(report.name, report.formats)}>Queue report <ArrowRight size={13} /></button></article>;
        })}
      </section>
      <section className="ops-report-bottom">
        <article className="panel ops-report-jobs">
          <div className="ops-section-heading"><div><h2>Report worker queue</h2><p>Purpose-limited exports, checksummed artifacts and automatic 24-hour expiry</p></div><button disabled={command.loading} onClick={() => void refreshJobs()}>{command.loading ? <LoaderCircle className="spin" size={14} /> : <RefreshCcw size={14} />} Refresh</button></div>
          <div className="ops-job-head"><span>Report</span><span>Format</span><span>Requested</span><span>Status</span><span /></div>
          {jobs.map((job) => <div className="ops-job-row" key={job.id}><span><strong>{job.name}</strong><small>Current campus · SHA-256 {job.checksum}</small></span><span>{job.format}</span><span>{job.requested}</span><OpsStatus tone={job.tone}>{job.status}</OpsStatus><button aria-label={`Download ${job.name}`} disabled={!job.downloadable}><Download size={14} /></button></div>)}
        </article>
        <aside className="panel ops-report-governance">
          <div className="ops-section-heading"><div><h2>Export governance</h2><p>Applied to every report job</p></div><ShieldCheck size={18} /></div>
          {[
            ["Authorized fields only", "Role and purpose filters"],
            ["Asynchronous generation", "No browser-held bulk data"],
            ["Short-lived artifacts", "24-hour expiry"],
            ["Immutable audit evidence", "Requester, purpose and filters"],
            ["Tenant-isolated storage", "No cross-campus leakage"],
          ].map(([title, detail]) => <span key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></span>)}
        </aside>
      </section>
      <section className="ops-completion-grid">
        <article className="panel ops-result-receipts">
          <div className="ops-section-heading"><div><h2>Result acknowledgement</h2><p>Student and guardian delivery receipts</p></div><OpsStatus tone="violet">{acknowledged.length}/3 received</OpsStatus></div>
          {[
            ["Areeba Zahid", "Guardian portal", "Delivered 10:42"],
            ["Hamza Ali", "Student mobile", "Delivered 10:44"],
            ["Sara Imran", "Guardian email", "Delivered 10:46"],
          ].map(([name, channel, detail]) => {
            const received = acknowledged.includes(name);
            return <button key={name} onClick={() => !received && setAcknowledged((current) => [...current, name])}><span className={received ? "green" : "amber"}>{received ? <BadgeCheck size={16} /> : <Clock3 size={16} />}</span><span><strong>{name}</strong><small>{channel} · {detail}</small></span><OpsStatus tone={received ? "green" : "amber"}>{received ? "Acknowledged" : "Record receipt"}</OpsStatus></button>;
          })}
        </article>
        <article className="panel ops-worker-pipeline">
          <div className="ops-section-heading"><div><h2>Worker evidence</h2><p>Source-complete report lifecycle</p></div><Workflow size={18} /></div>
          {[
            ["01", "Authorized request", "Purpose + role + tenant filters"],
            ["02", "Queued rendering", "Dedicated academic-reports queue"],
            ["03", "Integrity proof", "Checksum, MIME and byte count"],
            ["04", "Expiry", "Artifact removed after retention window"],
          ].map(([step, title, detail]) => <span key={step}><em>{step}</em><span><strong>{title}</strong><small>{detail}</small></span><CheckCircle2 size={15} /></span>)}
        </article>
      </section>
    </div>
  );
}

export default function AcademicOperationsWorkspace({
  activeModule,
  onOpenDelivery,
}: {
  activeModule: string;
  onOpenDelivery: () => void;
}) {
  const [tab, setTab] = useState<OperationsTab>(tabForModule[activeModule] ?? "command");
  const [runtime, setRuntime] = useState<ConnectedAcademicRuntime | null>(null);
  const [runtimeOpen, setRuntimeOpen] = useState(false);
  const [runtimeState, setRuntimeState] = useState(emptyRuntimeState);
  const [overview, setOverview] = useState<AcademicOperationsOverviewDocument | null>(null);
  const [attendanceDocument, setAttendanceDocument] = useState<AcademicAttendanceViewDocument | null>(null);
  const [timetableDocument, setTimetableDocument] = useState<AcademicTimetableViewDocument | null>(null);
  const [examDocument, setExamDocument] = useState<AcademicExamViewDocument | null>(null);
  const [reportDocument, setReportDocument] = useState<AcademicReportViewDocument | null>(null);
  const currentLabel = useMemo(() => ({
    command: "Operations command",
    attendance: "Attendance",
    schedule: "Timetable",
    exams: "Examinations",
    reports: "Reports",
  }[tab]), [tab]);

  const loadAll = useCallback(async (activeRuntime = runtime) => {
    if (!activeRuntime) return;
    setRuntimeState({ loading: true, error: "" });
    try {
      const [nextOverview, nextAttendance, nextTimetable, nextExams, nextReports] = await Promise.all([
        activeRuntime.client.getOverview(),
        activeRuntime.client.getAttendance({ perPage: 100 }),
        activeRuntime.client.getTimetable({ perPage: 100 }),
        activeRuntime.client.getExamWorkspace({ perPage: 100 }),
        activeRuntime.client.getReportJobs({ perPage: 100 }),
      ]);
      setOverview(nextOverview);
      setAttendanceDocument(nextAttendance);
      setTimetableDocument(nextTimetable);
      setExamDocument(nextExams);
      setReportDocument(nextReports);
      setRuntimeState(emptyRuntimeState);
    } catch (cause) {
      setRuntimeState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to load academic operations." });
      throw cause;
    }
  }, [runtime]);

  const acceptRuntime = async (connected: ConnectedAcademicRuntime) => {
    await loadAll(connected);
    setRuntime(connected);
  };

  return (
    <>
      <header className="ops-heading">
        <div>
          <div className="ops-eyebrow"><span>Phase 4</span><ChevronRight size={13} /><span>Academic operations</span></div>
          <h1>{currentLabel}</h1>
          <p>One evidence-driven workspace for attendance, scheduling, examinations, grading, result publication and authorized reporting.</p>
        </div>
        <div><OpsStatus tone={runtime ? "green" : "amber"}>{runtime ? `${overview?.data.attributes.role_scope ?? "Role"} API connected` : "Connected UI ready"}</OpsStatus><button className="button secondary" onClick={() => setRuntimeOpen(true)}>{runtime ? <RefreshCcw size={15} /> : <Cable size={15} />} {runtime ? "Change operator" : "Connect academics"}</button><button className="button secondary" onClick={onOpenDelivery}>View delivery evidence <ArrowRight size={15} /></button></div>
      </header>

      <nav className="ops-tabs" aria-label="Academic operations sections">
        {[
          ["command", Sparkles, "Command"],
          ["attendance", UserCheck, "Attendance"],
          ["schedule", CalendarClock, "Timetable"],
          ["exams", BookCheck, "Exams & results"],
          ["reports", BarChart3, "Reports"],
        ].map(([id, Icon, label]) => {
          const IconComponent = Icon as typeof Sparkles;
          return <button className={tab === id ? "active" : ""} key={String(id)} onClick={() => setTab(id as OperationsTab)}><IconComponent size={16} /><span>{String(label)}</span>{id === "schedule" && <em>2</em>}{id === "exams" && <em>7</em>}</button>;
        })}
      </nav>

      <section className={`ops-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Evidence boundary:</strong> {runtime ? "this session reads and writes the authenticated Laravel API with server-authoritative role and tenant scope. PostgreSQL/Valkey acceptance and approved Smart School reconciliation remain separate external gates." : "visible records are clearly labelled rehearsal data until a Laravel runtime is connected. Read adapters and command wiring exist, but runtime and approved-data acceptance remain open."}</span></section>

      {runtimeState.error && tab === "command" && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeState.error}</span></div>}
      {tab === "command" && <OperationsCommand onTab={setTab} overview={overview} />}
      {tab === "attendance" && <AttendanceWorkspace key={documentRevision(attendanceDocument)} runtime={runtime} document={attendanceDocument} setDocument={setAttendanceDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} />}
      {tab === "schedule" && <ScheduleWorkspace key={documentRevision(timetableDocument)} runtime={runtime} document={timetableDocument} setDocument={setTimetableDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} />}
      {tab === "exams" && <ExamsWorkspace key={documentRevision(examDocument)} runtime={runtime} document={examDocument} setDocument={setExamDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} />}
      {tab === "reports" && <ReportsWorkspace key={documentRevision(reportDocument)} runtime={runtime} document={reportDocument} setDocument={setReportDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} />}
      <AcademicRuntimeModal open={runtimeOpen} onClose={() => setRuntimeOpen(false)} onConnected={acceptRuntime} />
    </>
  );
}
