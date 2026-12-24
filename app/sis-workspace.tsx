"use client";

import {
  ArrowRight,
  ArrowRightLeft,
  BadgeCheck,
  BookOpenCheck,
  Cable,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  Database,
  FileClock,
  Filter,
  GraduationCap,
  GitMerge,
  History,
  HousePlus,
  KeyRound,
  Link2,
  LoaderCircle,
  MoreHorizontal,
  PencilLine,
  Plus,
  RefreshCcw,
  Search,
  ShieldCheck,
  Sparkles,
  UserMinus,
  UserRoundPlus,
  UsersRound,
  X,
} from "lucide-react";
import { FormEvent, useCallback, useEffect, useMemo, useRef, useState } from "react";
import type { ConnectedSisRuntime, SisRuntimeCredentials } from "./sis-runtime";
import { connectSisRuntime, evidenceChecksum, idempotencyKey, mapStudentDocument } from "./sis-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";
import { SisApiClient } from "../packages/api-contracts/generated/typescript/sis-client";
import type {
  AcademicStructureDocument,
  EnrollStudentRequest,
  HouseholdDocument,
  SisPortalViewDocument,
  StudentDuplicateCaseDocument,
  StudentHouseholdTransferDocument,
} from "../packages/api-contracts/generated/typescript/sis-client";

type SisTab = "register" | "profiles" | "governance" | "structure" | "actions" | "portal" | "lifecycle";

type StudentRecord = {
  id: string;
  name: string;
  initials: string;
  className: string;
  roll: string;
  guardian: string;
  household: string;
  attendance: number;
  status: string;
  profile: number;
  admitted: string;
  apiId?: string;
  profileVersion?: number;
  householdId?: string | null;
  householdVersion?: number | null;
  guardianId?: string | null;
  guardianVersion?: number | null;
  enrollmentId?: string | null;
  enrollmentVersion?: number | null;
  lifecycleEnrollmentId?: string | null;
  lifecycleEnrollmentVersion?: number | null;
  lifecycleCampusId?: string | null;
  lifecycleSessionId?: string | null;
  lifecycleSectionId?: string | null;
  dateOfBirth?: string | null;
  lifecycleEvents?: Array<{ id: string; type: string; reason: string | null; occurred_at: string }>;
  source: "rehearsal" | "connected";
};

const seedStudents: StudentRecord[] = [
  { id: "IMP-2026-0142", name: "Areeba Zahid", initials: "AZ", className: "Grade 6 · A", roll: "06-A-14", guardian: "Muhammad Zahid", household: "HH-0914", attendance: 96, status: "Active", profile: 100, admitted: "08 Apr 2026", source: "rehearsal" },
  { id: "IMP-2024-0821", name: "Bilal Ahmed", initials: "BA", className: "Grade 8 · A", roll: "08-A-09", guardian: "Sadia Ahmed", household: "HH-0542", attendance: 78, status: "Transfer", profile: 92, admitted: "12 Mar 2024", source: "rehearsal" },
  { id: "IMP-2025-0630", name: "Maryam Noor", initials: "MN", className: "Grade 9 · A", roll: "09-A-03", guardian: "Noor Hassan", household: "HH-0688", attendance: 94, status: "Active", profile: 100, admitted: "20 Feb 2025", source: "rehearsal" },
  { id: "IMP-2026-0158", name: "Ahmed Raza", initials: "AR", className: "Grade 3 · B", roll: "03-B-18", guardian: "Ali Raza", household: "HH-0931", attendance: 89, status: "Review", profile: 84, admitted: "18 Apr 2026", source: "rehearsal" },
  { id: "IMP-2023-0417", name: "Hafsa Iqbal", initials: "HI", className: "Grade 10 · B", roll: "10-B-07", guardian: "Iqbal Hussain", household: "HH-0366", attendance: 91, status: "Active", profile: 96, admitted: "07 Mar 2023", source: "rehearsal" },
  { id: "IMP-2025-0712", name: "Zainab Khan", initials: "ZK", className: "Grade 7 · B", roll: "07-B-12", guardian: "Farhan Khan", household: "HH-0751", attendance: 87, status: "Active", profile: 98, admitted: "15 Mar 2025", source: "rehearsal" },
];

const classStructure = [
  { name: "Early Years", code: "EYP", classes: "KG · Prep", sections: 6, students: 178, capacity: 210, tone: "violet" },
  { name: "Primary", code: "PRI", classes: "Grades 1–5", sections: 20, students: 612, capacity: 700, tone: "blue" },
  { name: "Middle", code: "MID", classes: "Grades 6–8", sections: 13, students: 426, capacity: 455, tone: "cyan" },
  { name: "Secondary", code: "SEC", classes: "Grades 9–10", sections: 9, students: 332, capacity: 360, tone: "green" },
];

const migrationRows = [
  { source: "sessions", target: "academic_sessions", records: "12", state: "Mapped", tone: "green" },
  { source: "classes + class_sections", target: "academic_classes + academic_sections", records: "98", state: "Mapped", tone: "green" },
  { source: "students", target: "students + households + guardians", records: "1,548", state: "Rehearsal required", tone: "amber" },
  { source: "student_session", target: "enrollments", records: "1,548 active", state: "Rehearsal required", tone: "amber" },
  { source: "subject groups", target: "subject_offerings", records: "312", state: "Rule review", tone: "blue" },
  { source: "legacy primary keys", target: "legacy_record_links", records: "All rows", state: "Source complete", tone: "violet" },
];

const lifecycleActions = [
  {
    id: "promotion",
    label: "Promotion",
    icon: GraduationCap,
    tone: "violet",
    detail: "Close the current enrollment and create the next class enrollment atomically.",
    permission: "sis.students.promote",
    needsTarget: true,
  },
  {
    id: "transfer",
    label: "Transfer",
    icon: ArrowRightLeft,
    tone: "blue",
    detail: "Close the source enrollment and create the target-campus enrollment.",
    permission: "sis.students.transfer",
    needsTarget: true,
  },
  {
    id: "withdrawal",
    label: "Withdrawal",
    icon: UserMinus,
    tone: "amber",
    detail: "Close the active enrollment and preserve the learner’s full history.",
    permission: "sis.students.withdraw",
    needsTarget: false,
  },
  {
    id: "graduation",
    label: "Graduation",
    icon: BadgeCheck,
    tone: "green",
    detail: "Close the final enrollment and mark the learner as graduated.",
    permission: "sis.students.graduate",
    needsTarget: false,
  },
  {
    id: "readmission",
    label: "Re-admission",
    icon: RefreshCcw,
    tone: "violet",
    detail: "Create a new enrollment version without deleting the earlier exit.",
    permission: "sis.students.readmit",
    needsTarget: true,
  },
] as const;

function SisStatus({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`sis-status sis-${tone}`}>{children}</span>;
}

function RuntimeConnectionModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedSisRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<SisRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "", academicSessionId: "",
  });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  if (!open) return null;
  const field = (key: keyof SisRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setBusy(true);
    setError("");
    try {
      const runtime = await connectSisRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      onClose();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : "Unable to connect to the School API.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect SIS runtime">
      <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
      <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
        <div className="sis-modal-head"><span><Cable size={20} /></span><div><strong>Connect the operational SIS</strong><small>Credentials go directly to your Laravel API and remain only in memory.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
        <div className="sis-form-grid">
          <label className="wide"><span>School API URL</span><input required value={credentials.baseUrl} onChange={(event) => field("baseUrl", event.target.value)} placeholder="https://erp.yourschool.com" /></label>
          <label><span>Email</span><input required type="email" autoComplete="username" value={credentials.email} onChange={(event) => field("email", event.target.value)} /></label>
          <label><span>Password</span><input required type="password" autoComplete="current-password" value={credentials.password} onChange={(event) => field("password", event.target.value)} /></label>
          <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => field("mfaCode", event.target.value)} placeholder="If required" /></label>
          <label><span>Tenant ID</span><input required value={credentials.tenantId} onChange={(event) => field("tenantId", event.target.value)} /></label>
          <label><span>Institution ID</span><input required value={credentials.institutionId} onChange={(event) => field("institutionId", event.target.value)} /></label>
          <label><span>Campus ID</span><input required value={credentials.campusId} onChange={(event) => field("campusId", event.target.value)} /></label>
          <label className="wide"><span>Academic session ID</span><input value={credentials.academicSessionId} onChange={(event) => field("academicSessionId", event.target.value)} placeholder="Required for enrollment and lifecycle writes" /></label>
        </div>
        <div className="sis-form-notice"><KeyRound size={16} /><span>The access token is not written to local storage, source files, logs or the hosted review record. Closing or refreshing the page clears it.</span></div>
        {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
        <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button className="primary" disabled={busy} type="submit">{busy ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect and load students</button></div>
      </form>
    </div>
  );
}

function StudentModal({ open, onClose, runtime, onCreate }: {
  open: boolean;
  onClose: () => void;
  runtime: ConnectedSisRuntime;
  onCreate: (student: StudentRecord) => void;
}) {
  const [form, setForm] = useState({
    givenName: "", familyName: "", dateOfBirth: "", admittedOn: "", householdName: "", guardianGivenName: "",
    guardianEmail: "", guardianPhone: "", sectionId: "", studentSequenceId: "", householdSequenceId: "", periodKey: "2026-27", rollNumber: "",
  });
  const [busy, setBusy] = useState(false);
  const busyRef = useRef(false);
  const [enrollmentKey, setEnrollmentKey] = useState(() => idempotencyKey("sis-enrollment"));
  const [error, setError] = useState("");
  const [setupLoading, setSetupLoading] = useState(true);
  const [setupError, setSetupError] = useState("");
  const [enrollmentSetup, setEnrollmentSetup] = useState<{
    academicSessionId: string;
    sections: Array<{ id: string; label: string }>;
  } | null>(null);

  useEffect(() => {
    if (!open) return;
    let current = true;
    void runtime.client.getAcademicStructure().then((document) => {
      if (!current) return;
      const attrs = document.data.attributes;
      const session = attrs.sessions.find((item) => item.is_current && item.campus_id === runtime.context.campusId)
        ?? attrs.sessions.find((item) => item.is_current && item.campus_id === attrs.current_campus_id);
      const sections = attrs.programs.flatMap((program) => program.classes.flatMap((schoolClass) =>
        schoolClass.sections.filter((section) => section.campus_id === runtime.context.campusId)
          .map((section) => ({ id: section.id, label: schoolClass.name + " · " + section.name }))));
      if (!session || !attrs.number_sequences.student || !attrs.number_sequences.household || sections.length === 0) {
        setSetupError("Current academic session, class sections or authorized numbering setup is unavailable. Contact the school administrator.");
        return;
      }
      setEnrollmentSetup({ academicSessionId: session.id, sections });
      setForm((previous) => ({
        ...previous,
        sectionId: sections.some((section) => section.id === previous.sectionId) ? previous.sectionId : sections[0].id,
        studentSequenceId: attrs.number_sequences.student ?? "",
        householdSequenceId: attrs.number_sequences.household ?? "",
        periodKey: session.code,
      }));
    }).catch((reason: unknown) => {
      if (current) setSetupError(reason instanceof Error ? reason.message : "Unable to load school enrollment settings.");
    }).finally(() => {
      if (current) setSetupLoading(false);
    });
    return () => { current = false; };
  }, [open, runtime]);

  if (!open) return null;
  const field = (key: keyof typeof form, value: string) => {
    setForm((current) => ({ ...current, [key]: value }));
    // A changed payload is a new intention; unchanged network retries keep the same key.
    setEnrollmentKey(idempotencyKey("sis-enrollment"));
  };
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (busyRef.current) return;
    busyRef.current = true;
    setBusy(true);
    setError("");
    try {
      if (!form.guardianEmail.trim() && !form.guardianPhone.trim()) {
        throw new Error("Enter a guardian email or phone number.");
      }
      if (!enrollmentSetup || !form.sectionId || !form.studentSequenceId || !form.householdSequenceId) {
        throw new Error("School enrollment settings are not available. Refresh the form.");
      }
      const guardianContact = form.guardianEmail.trim()
        ? { guardian_email: form.guardianEmail.trim(), guardian_phone: form.guardianPhone.trim() || null }
        : { guardian_phone: form.guardianPhone.trim() };
      const enrollment: EnrollStudentRequest = {
        student_number_sequence_id: form.studentSequenceId,
        household_number_sequence_id: form.householdSequenceId,
        period_key: form.periodKey,
        given_name: form.givenName,
        family_name: form.familyName || null,
        date_of_birth: form.dateOfBirth,
        admitted_on: form.admittedOn,
        household_name: form.householdName,
        guardian_given_name: form.guardianGivenName,
        ...guardianContact,
        guardian_relationship: "guardian",
        guardian_financial_responsibility: true,
        guardian_can_pick_up: true,
        academic_section_id: form.sectionId,
        roll_number: form.rollNumber || null,
      };
      const client = new SisApiClient(runtime.baseUrl, {
        ...runtime.context,
        academicSessionId: enrollmentSetup.academicSessionId,
      });
      const result = await client.enrollStudent(enrollment, enrollmentKey);
      onCreate(mapStudentDocument(result.data) as StudentRecord);
      onClose();
    } catch (reason) {
      setError(reason instanceof Error ? reason.message : "Enrollment failed.");
    } finally {
      busyRef.current = false;
      setBusy(false);
    }
  };

  return (
    <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Enroll student">
      <button className="modal-backdrop" disabled={busy} onClick={onClose} aria-label="Close enrollment form" />
      <form className="sis-modal" onSubmit={submit}>
        <div className="sis-modal-head"><span><UserRoundPlus size={20} /></span><div><strong>Enroll a student</strong><small>Connected write · server allocates student and household numbers</small></div><button type="button" disabled={busy} onClick={onClose} aria-label="Close"><X size={18} /></button></div>
        <div className="sis-form-grid">
          <label><span>Given name</span><input required value={form.givenName} onChange={(event) => field("givenName", event.target.value)} /></label>
          <label><span>Family name</span><input value={form.familyName} onChange={(event) => field("familyName", event.target.value)} /></label>
          <label><span>Date of birth</span><input required type="date" value={form.dateOfBirth} onChange={(event) => field("dateOfBirth", event.target.value)} /></label>
          <label><span>Admitted on</span><input required type="date" value={form.admittedOn} onChange={(event) => field("admittedOn", event.target.value)} /></label>
          <label><span>Household name</span><input required value={form.householdName} onChange={(event) => field("householdName", event.target.value)} /></label>
          <label><span>Primary guardian</span><input required value={form.guardianGivenName} onChange={(event) => field("guardianGivenName", event.target.value)} /></label>
          <label><span>Guardian email</span><input type="email" value={form.guardianEmail} onChange={(event) => field("guardianEmail", event.target.value)} /></label>
          <label><span>Guardian phone</span><input value={form.guardianPhone} onChange={(event) => field("guardianPhone", event.target.value)} /></label>
          <label><span>Class and section</span><select required value={form.sectionId} onChange={(event) => field("sectionId", event.target.value)} disabled={!enrollmentSetup}>
            <option value="">Choose a section</option>
            {enrollmentSetup?.sections.map((section) => <option key={section.id} value={section.id}>{section.label}</option>)}
          </select></label>
          <label><span>Roll number</span><input value={form.rollNumber} onChange={(event) => field("rollNumber", event.target.value)} /></label>
        </div>
        <div className="sis-form-notice"><ShieldCheck size={16} /><span>Exact replay · server numbers. Duplicate identity, guardian, household, roll and scope guards execute before either server number is committed.</span></div>
        {setupLoading && <div role="status" className="sis-form-notice"><LoaderCircle className="spin" size={16} /><span>Loading current academic and numbering settings…</span></div>}
        {setupError && <div role="alert" className="sis-runtime-error"><CircleAlert size={16} /><span>{setupError}</span></div>}
        {error && <div role="alert" className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
        <div className="sis-modal-actions"><button type="button" disabled={busy} onClick={onClose}>Cancel</button><button className="primary" disabled={busy || setupLoading || !enrollmentSetup || (!form.guardianEmail && !form.guardianPhone)} type="submit">{busy ? <LoaderCircle className="spin" size={16} /> : <Plus size={16} />} Enroll student</button></div>
      </form>
    </div>
  );
}

function StudentRegister({ records, setRecords, runtime, onRequestConnection, onRefresh, onSelect, onOpenLifecycle, loading, runtimeError }: {
  records: StudentRecord[];
  setRecords: React.Dispatch<React.SetStateAction<StudentRecord[]>>;
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
  onRefresh: () => Promise<void>;
  onSelect: (student: StudentRecord) => Promise<void>;
  onOpenLifecycle: () => void;
  loading: boolean;
  runtimeError: string;
}) {
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState<string>("All");
  const [selectedId, setSelectedId] = useState(records[0]?.id ?? "");
  const [modalOpen, setModalOpen] = useState(false);

  const filtered = useMemo(
    () =>
      records.filter((student) => {
        const matchesQuery = `${student.name} ${student.id} ${student.className} ${student.guardian} ${student.household}`
          .toLowerCase()
          .includes(query.toLowerCase());
        return matchesQuery && (status === "All" || student.status === status);
      }),
    [query, records, status],
  );
  const selected = records.find((student) => student.id === selectedId) ?? records[0];

  const createStudent = (student: StudentRecord) => {
    setRecords((current) => [student, ...current]);
    setSelectedId(student.id);
    setModalOpen(false);
  };

  return (
    <>
      <section className="sis-register-layout">
        <article className="panel sis-directory">
          <div className="sis-directory-head">
            <div><h2>Student master register</h2><p>Identity, household, guardian and current enrollment context</p></div>
            <div className="sis-directory-actions">
              {runtime && <button className="button secondary" disabled={loading} onClick={() => void onRefresh()}>{loading ? <LoaderCircle className="spin" size={16} /> : <RefreshCcw size={16} />} Refresh</button>}
              <button className="button primary" onClick={() => runtime ? setModalOpen(true) : onRequestConnection()}>{runtime ? <UserRoundPlus size={16} /> : <Cable size={16} />} {runtime ? "Enroll student" : "Connect SIS"}</button>
            </div>
          </div>
          <div className={`sis-live-state ${runtime ? "connected" : "rehearsal"}`}><span>{runtime ? <CheckCircle2 size={15} /> : <CircleAlert size={15} />}</span><strong>{runtime ? "Connected to operational Laravel API" : "Rehearsal dataset"}</strong><small>{runtime ? `Token expires ${runtime.expiresAt ? new Date(runtime.expiresAt).toLocaleString("en-PK") : "per server policy"}` : "Connect a deployed runtime to read or change school records."}</small></div>
          {runtimeError && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeError}</span></div>}
          <div className="sis-directory-tools">
            <label><Search size={15} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search name, ID, class or guardian…" /></label>
            <div><Filter size={14} />{["All", "Active", "Withdrawn", "Graduated", "Inactive"].map((option) => <button className={status === option ? "active" : ""} key={option} onClick={() => setStatus(option)}>{option}</button>)}</div>
          </div>
          <div className="sis-student-list">
            <div className="sis-student-list-head"><span>Student</span><span>Enrollment</span><span>Guardian</span><span>Attendance</span><span>Status</span><span /></div>
            {filtered.map((student) => (
              <button className={selected?.id === student.id ? "selected" : ""} key={student.id} onClick={() => { setSelectedId(student.id); void onSelect(student); }}>
                <span className="sis-student-name"><i>{student.initials}</i><span><strong>{student.name}</strong><small>{student.id}</small></span></span>
                <span><strong>{student.className}</strong><small>Roll {student.roll}</small></span>
                <span><strong>{student.guardian}</strong><small>{student.household}</small></span>
                <span><strong className={student.attendance > 0 && student.attendance < 80 ? "danger" : ""}>{student.attendance ? `${student.attendance}%` : "New"}</strong><small>Current session</small></span>
                <SisStatus tone={student.status === "Active" ? "green" : student.status === "Review" ? "amber" : "blue"}>{student.status}</SisStatus>
                <ChevronRight size={15} />
              </button>
            ))}
            {filtered.length === 0 && <div className="sis-empty"><Search size={22} /><strong>No matching students</strong><span>Try a different name, ID or status.</span></div>}
          </div>
          <div className="sis-directory-foot"><span>Showing {filtered.length} {runtime ? "connected records" : "rehearsal records"}</span><button disabled={!runtime}>Export authorized fields <ArrowRight size={14} /></button></div>
        </article>

        {selected && (
          <aside className="panel sis-profile">
            <div className="sis-profile-head">
              <span>{selected.initials}</span>
              <div><h2>{selected.name}</h2><p>{selected.id}</p></div>
              <button aria-label="Student actions"><MoreHorizontal size={18} /></button>
            </div>
            <div className="sis-profile-completion"><span><strong>Profile completion</strong><em>{selected.profile}%</em></span><i><b style={{ width: `${selected.profile}%` }} /></i></div>
            <div className="sis-profile-facts">
              <span><small>Current enrollment</small><strong>{selected.className}</strong></span>
              <span><small>Roll number</small><strong>{selected.roll}</strong></span>
              <span><small>Household</small><strong>{selected.household}</strong></span>
              <span><small>Primary guardian</small><strong>{selected.guardian}</strong></span>
              <span><small>Admitted</small><strong>{selected.admitted}</strong></span>
              <span><small>Student state</small><SisStatus tone={selected.status === "Active" ? "green" : "amber"}>{selected.status}</SisStatus></span>
            </div>
            <div className="sis-profile-timeline">
              <h3>Lifecycle evidence</h3>
              {selected.source === "connected" && selected.lifecycleEvents?.length ? selected.lifecycleEvents.slice(0, 3).map((event) => <span key={event.id}><i className="green"><Check size={13} /></i><span><strong>{event.type.replaceAll("_", " ")}</strong><small>{event.reason ?? new Date(event.occurred_at).toLocaleString("en-PK")}</small></span></span>) : <>
                <span><i className="green"><Check size={13} /></i><span><strong>Enrollment active</strong><small>2026–27 · Allahabad Campus</small></span></span>
                <span><i className="violet"><Link2 size={13} /></i><span><strong>Household linked</strong><small>Primary guardian authority recorded</small></span></span>
                <span><i className="blue"><FileClock size={13} /></i><span><strong>Legacy mapping reserved</strong><small>Replay-safe source ID contract</small></span></span>
              </>}
            </div>
            <button className="sis-promotion-button" onClick={onOpenLifecycle}><GraduationCap size={17} /><span><strong>Open annual promotion</strong><small>Run the version-safe server command</small></span><ChevronRight size={16} /></button>
          </aside>
        )}
      </section>
      {runtime && modalOpen && <StudentModal key={runtime.context.tenantId + ":" + runtime.context.campusId} open={modalOpen} onClose={() => setModalOpen(false)} runtime={runtime} onCreate={createStudent} />}
    </>
  );
}

function AcademicStructure({ runtime, onRequestConnection }: {
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
}) {
  const [document, setDocument] = useState<AcademicStructureDocument | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    if (!runtime) return;
    setLoading(true);
    setError("");
    try {
      setDocument(await runtime.client.getAcademicStructure());
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Unable to load the academic structure.");
    } finally {
      setLoading(false);
    }
  }, [runtime]);

  useEffect(() => {
    if (!runtime) return;
    let current = true;
    void runtime.client.getAcademicStructure().then((result) => {
      if (current) setDocument(result);
    }).catch((cause: unknown) => {
      if (current) setError(cause instanceof Error ? cause.message : "Unable to load the academic structure.");
    });
    return () => { current = false; };
  }, [runtime]);

  const structure = document?.data.attributes;
  const currentSession = structure?.sessions.find((session) => session.is_current && session.campus_id === structure.current_campus_id)
    ?? structure?.sessions.find((session) => session.is_current)
    ?? structure?.sessions[0];
  const currentCampus = structure?.campuses.find((campus) => campus.id === currentSession?.campus_id)
    ?? structure?.campuses.find((campus) => campus.id === structure.current_campus_id);

  return (
    <div className="sis-structure-stack">
      <section className="sis-connection-strip panel">
        <div><span className={runtime ? "green" : "amber"}>{runtime ? <CheckCircle2 size={17} /> : <CircleAlert size={17} />}</span><span><strong>{runtime ? "Academic structure API connected" : "Academic structure rehearsal"}</strong><small>{runtime ? "Institution campuses, sessions, classes, sections and live capacity" : "Connect Laravel to replace sample cards with school records"}</small></span></div>
        <button className={`button ${runtime ? "secondary" : "primary"}`} disabled={loading} onClick={runtime ? () => void load() : onRequestConnection}>{loading ? <LoaderCircle className="spin" size={16} /> : runtime ? <RefreshCcw size={16} /> : <Cable size={16} />} {runtime ? "Refresh structure" : "Connect SIS"}</button>
      </section>
      {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
      <section className="sis-session-banner panel">
        <div><span><BookOpenCheck size={22} /></span><div><small>{runtime ? "CURRENT ACADEMIC CONTEXT · LIVE" : "CURRENT ACADEMIC CONTEXT · REHEARSAL"}</small><h2>{currentSession?.name ?? "Academic Year 2026–27"}</h2><p>{currentSession ? `${currentSession.starts_on} – ${currentSession.ends_on}` : "01 August 2026 – 30 June 2027"} · {currentCampus?.name ?? "Allahabad Campus"}</p></div></div>
        <div><SisStatus tone={currentSession?.status === "active" || !runtime ? "green" : "amber"}>{currentSession?.status ?? "Active"}</SisStatus><span><strong>{structure?.totals.sections ?? 48}</strong><small>sections</small></span><span><strong>{structure?.totals.classes ?? 14}</strong><small>classes</small></span><span><strong>{structure?.totals.active_enrollments ?? 1548}</strong><small>enrollments</small></span></div>
      </section>
      <section className="sis-structure-grid">
        {structure ? structure.programs.map((program, index) => {
          const sections = program.classes.flatMap((academicClass) => academicClass.sections);
          const students = sections.reduce((total, section) => total + section.active_enrollments, 0);
          const capacity = sections.reduce((total, section) => total + (section.capacity ?? 0), 0);
          const utilization = capacity > 0 ? Math.min(100, Math.round((students / capacity) * 100)) : 0;
          return (
            <article className="panel" key={program.id}>
              <div className="sis-program-head"><span className={["violet", "blue", "cyan", "green"][index % 4]}><GraduationCap size={19} /></span><em>{program.code}</em></div>
              <h2>{program.name}</h2><p>{program.classes.map((academicClass) => academicClass.name).join(" · ") || "No active classes"}</p>
              <div className="sis-program-numbers"><span><strong>{sections.length}</strong><small>Sections</small></span><span><strong>{students}</strong><small>Students</small></span><span><strong>{Math.max(0, capacity - students)}</strong><small>Seats open</small></span></div>
              <div className="sis-capacity"><span><small>Capacity used</small><em>{utilization}%</em></span><i><b style={{ width: `${utilization}%` }} /></i></div>
              <button type="button">{program.classes.length} classes loaded <CheckCircle2 size={14} /></button>
            </article>
          );
        }) : classStructure.map((program) => (
          <article className="panel" key={program.code}>
            <div className="sis-program-head"><span className={program.tone}><GraduationCap size={19} /></span><em>{program.code}</em></div>
            <h2>{program.name}</h2><p>{program.classes}</p>
            <div className="sis-program-numbers"><span><strong>{program.sections}</strong><small>Sections</small></span><span><strong>{program.students}</strong><small>Students</small></span><span><strong>{program.capacity - program.students}</strong><small>Seats open</small></span></div>
            <div className="sis-capacity"><span><small>Capacity used</small><em>{Math.round((program.students / program.capacity) * 100)}%</em></span><i><b style={{ width: `${Math.round((program.students / program.capacity) * 100)}%` }} /></i></div>
            <button type="button">Rehearsal structure <CircleAlert size={14} /></button>
          </article>
        ))}
      </section>
      <section className="sis-academic-layout">
        <article className="panel sis-academic-flow">
          <div className="sis-section-title"><div><h2>Academic hierarchy</h2><p>{runtime ? "Live institution-scoped read model" : "Explicit target hierarchy"}</p></div><ShieldCheck size={18} /></div>
          {(structure?.programs.flatMap((program) => program.classes.map((academicClass) => [academicClass.code, academicClass.name, `${academicClass.sections.length} sections · sequence ${academicClass.sequence}`])) ?? [
            ["01", "Academic session", "Dates, state and one current context per campus"],
            ["02", "Program", "School, college, university or training pathway"],
            ["03", "Class / level", "Stable progression sequence and program ownership"],
            ["04", "Section / cohort", "Campus capacity and learner grouping"],
          ]).slice(0, 8).map(([number, title, detail]) => <span key={`${number}-${title}`}><em>{number}</em><span><strong>{title}</strong><small>{detail}</small></span><CheckCircle2 size={16} /></span>)}
        </article>
        <article className="panel sis-readiness">
          <div className="sis-section-title"><div><h2>Functional-layer status</h2><p>Structure is source-connected, acceptance remains separate</p></div><Sparkles size={18} /></div>
          {[
            ["Schema and forced RLS", "Implemented", "green"],
            ["Structure read API", "Implemented", "green"],
            ["Connected structure screen", runtime ? "Authenticated session active" : "Source ready · runtime offline", runtime ? "green" : "amber"],
            ["PostgreSQL execution", "Runtime pending", "amber"],
            ["Production reconciliation", "Approved data required", "blue"],
          ].map(([label, state, tone]) => <span key={label}><span><strong>{label}</strong><small>{state}</small></span><i className={tone}>{tone === "green" ? <Check size={13} /> : <CircleAlert size={13} />}</i></span>)}
        </article>
      </section>
    </div>
  );
}

function ProfileCorrections({ records, runtime, onRequestConnection, onReload }: {
  records: StudentRecord[];
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
  onReload: () => Promise<void>;
}) {
  const [studentId, setStudentId] = useState(records[3]?.id ?? records[0]?.id ?? "");
  const [field, setField] = useState("given_name");
  const [value, setValue] = useState("Ahmad Raza");
  const [reason, setReason] = useState("Verified spelling correction from the signed admission record.");
  const [state, setState] = useState<"Draft" | "Pending approval" | "Approved">("Draft");
  const [correctionId, setCorrectionId] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const selected = records.find((student) => student.id === studentId) ?? records[0];

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!runtime || !selected?.apiId) {
      setState("Pending approval");
      return;
    }
    setBusy(true);
    setError("");
    try {
      const changes = { [field]: value };
      const result = await runtime.client.requestProfileCorrection(selected.apiId, {
        expected_student_version: selected.profileVersion ?? 1,
        ...(field.startsWith("guardian_") ? { guardian_id: selected.guardianId, expected_guardian_version: selected.guardianVersion } : {}),
        ...((field.startsWith("household_") || field === "primary_language") ? { expected_household_version: selected.householdVersion } : {}),
        changes,
        reason,
        evidence_checksum: await evidenceChecksum({ student: selected.apiId, field, value, reason }),
      }, idempotencyKey("sis-profile-correction"));
      setCorrectionId(result.data.id);
      setState("Pending approval");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Profile correction failed.");
    } finally {
      setBusy(false);
    }
  };

  const approve = async () => {
    if (!runtime || !correctionId) {
      setState("Approved");
      return;
    }
    setBusy(true);
    setError("");
    try {
      await runtime.client.decideProfileCorrection(correctionId, { decision: "approved", decision_reason: "Evidence verified by checker." });
      setState("Approved");
      await onReload();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Checker decision failed.");
    } finally {
      setBusy(false);
    }
  };

  if (!selected) return <div className="sis-empty"><UsersRound size={22} /><strong>No students available</strong><span>Connect the runtime or return to the student register.</span></div>;

  return (
    <div className="sis-correction-stack">
      <section className="sis-connection-strip panel">
        <div><span className="green"><CheckCircle2 size={17} /></span><span><strong>Student list + detail API</strong><small>Tenant-scoped read contracts implemented</small></span></div>
        <div><span className="green"><CheckCircle2 size={17} /></span><span><strong>Correction write API</strong><small>Encrypted payload · exact replay · versions</small></span></div>
        <div><span className={runtime ? "green" : "amber"}>{runtime ? <CheckCircle2 size={17} /> : <CircleAlert size={17} />}</span><span><strong>Runtime connection</strong><small>{runtime ? "Authenticated API session active" : "Connect Laravel to execute"}</small></span></div>
        <button className={`button ${runtime ? "secondary" : "primary"}`} onClick={onRequestConnection}>{runtime ? "Change operator" : "Connect SIS"}</button>
      </section>

      <section className="sis-correction-layout">
        <form className="panel sis-correction-form" onSubmit={submit}>
          <div className="sis-section-title"><div><h2>Request a profile correction</h2><p>Student, guardian and household fields use one version-safe maker-checker boundary.</p></div><PencilLine size={18} /></div>
          <div className="sis-transition-fields">
            <label className="wide"><span>Student</span><select value={studentId} onChange={(event) => { setStudentId(event.target.value); setState("Draft"); setCorrectionId(""); }}>{records.map((student) => <option value={student.id} key={student.id}>{student.name} · {student.id}</option>)}</select></label>
            <label><span>Correctable field</span><select value={field} onChange={(event) => { setField(event.target.value); setState("Draft"); }}><option value="given_name">Student given name</option><option value="student_phone">Student phone</option><option value="guardian_phone">Primary guardian phone</option><option value="household_name">Household display name</option><option value="primary_language">Household language</option></select></label>
            <label><span>Proposed value</span><input required value={value} onChange={(event) => { setValue(event.target.value); setState("Draft"); }} /></label>
            <label><span>Student profile precondition</span><input readOnly value={`Version ${selected.profileVersion ?? 4}`} /></label>
            <label><span>Related-record precondition</span><input readOnly value={field.startsWith("guardian_") ? `Guardian version ${selected.guardianVersion ?? 2}` : field.startsWith("household_") || field === "primary_language" ? `Household version ${selected.householdVersion ?? 3}` : "Not required"} /></label>
            <label className="wide"><span>Reason and evidence note</span><textarea required minLength={10} value={reason} onChange={(event) => { setReason(event.target.value); setState("Draft"); }} /></label>
          </div>
          <div className="sis-transition-guard"><ShieldCheck size={16} /><span>Student and household numbers, lifecycle state and server versions cannot be changed by this workflow. PII changes are encrypted; audit evidence stores field names and checksums only.</span></div>
          {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
          {state === "Draft" ? <button className="button primary sis-transition-submit" disabled={busy} type="submit">{busy ? <LoaderCircle className="spin" size={15} /> : null} Stage correction for approval <ArrowRight size={15} /></button> : <div className="sis-transition-staged"><CheckCircle2 size={18} /><span><strong>{state}</strong><small>{selected.id} · {field} · {correctionId || "rehearsal receipt"}</small></span>{state === "Pending approval" && <button type="button" onClick={() => setState("Draft")}>Edit</button>}</div>}
        </form>

        <aside className="panel sis-correction-review">
          <div className="sis-section-title"><div><h2>Maker-checker queue</h2><p>The requester cannot approve the same correction.</p></div><ShieldCheck size={18} /></div>
          <div className="sis-correction-person"><span>{selected.initials}</span><span><strong>{selected.name}</strong><small>{selected.guardian} · {selected.household}</small></span></div>
          <div className="sis-correction-diff"><span><small>Current</small><strong>{field === "given_name" ? selected.name.split(" ")[0] : "Protected current value"}</strong></span><ArrowRight size={16} /><span><small>Proposed</small><strong>{value || "—"}</strong></span></div>
          {["Exact request replay", "Student/guardian/household version lock", "Identity and contact duplicate check", "Encrypted change payload", "Separate approver and immutable audit"].map((control) => <div className="sis-correction-control" key={control}><Check size={14} /><strong>{control}</strong></div>)}
          <button className="button primary" disabled={state !== "Pending approval" || busy} onClick={() => void approve()}>{state === "Approved" ? "Approved with evidence" : runtime ? "Approve with current checker session" : "Approve rehearsal as separate actor"}</button>
        </aside>
      </section>
    </div>
  );
}

function HouseholdDuplicateGovernance({ records, runtime, onRequestConnection, onReload }: {
  records: StudentRecord[];
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
  onReload: () => Promise<void>;
}) {
  const [households, setHouseholds] = useState<HouseholdDocument[]>([]);
  const [transfers, setTransfers] = useState<StudentHouseholdTransferDocument["data"][]>([]);
  const [duplicateCases, setDuplicateCases] = useState<StudentDuplicateCaseDocument["data"][]>([]);
  const [studentId, setStudentId] = useState(records[0]?.id ?? "");
  const [targetHouseholdId, setTargetHouseholdId] = useState("");
  const [canonicalId, setCanonicalId] = useState(records[0]?.id ?? "");
  const [duplicateId, setDuplicateId] = useState(records[1]?.id ?? "");
  const [reason, setReason] = useState("Verified family authority and identity documents support this governed change.");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  const selectedStudent = records.find((student) => student.id === studentId) ?? records[0];
  const canonical = records.find((student) => student.id === canonicalId) ?? records[0];
  const duplicate = records.find((student) => student.id === duplicateId) ?? records[1];
  const eligibleHouseholds = households.filter((household) => household.id !== selectedStudent?.householdId);
  const target = eligibleHouseholds.find((household) => household.id === targetHouseholdId) ?? eligibleHouseholds[0];

  const load = useCallback(async () => {
    if (!runtime) return;
    setBusy(true);
    setError("");
    try {
      const [householdResult, transferResult, duplicateResult] = await Promise.all([
        runtime.client.listHouseholds({ perPage: 100 }),
        runtime.client.listHouseholdTransfers("pending"),
        runtime.client.listDuplicateCases("pending"),
      ]);
      setHouseholds(householdResult.data);
      setTargetHouseholdId((current) => current || householdResult.data[0]?.id || "");
      setTransfers(transferResult.data);
      setDuplicateCases(duplicateResult.data);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Unable to load governance queues.");
    } finally {
      setBusy(false);
    }
  }, [runtime]);

  useEffect(() => {
    if (!runtime) return;
    let current = true;
    void Promise.all([
      runtime.client.listHouseholds({ perPage: 100 }),
      runtime.client.listHouseholdTransfers("pending"),
      runtime.client.listDuplicateCases("pending"),
    ]).then(([householdResult, transferResult, duplicateResult]) => {
      if (!current) return;
      setHouseholds(householdResult.data);
      setTargetHouseholdId((selected) => selected || householdResult.data[0]?.id || "");
      setTransfers(transferResult.data);
      setDuplicateCases(duplicateResult.data);
    }).catch((cause: unknown) => {
      if (current) setError(cause instanceof Error ? cause.message : "Unable to load governance queues.");
    });
    return () => { current = false; };
  }, [runtime]);

  const requestTransfer = async (event: FormEvent) => {
    event.preventDefault();
    if (!runtime || !selectedStudent?.apiId || !selectedStudent.householdId || !selectedStudent.householdVersion || !target) return;
    const guardian = target.attributes.guardians[0];
    if (!guardian) {
      setError("The target household needs an active guardian before a transfer can be requested.");
      return;
    }
    setBusy(true);
    setError("");
    setMessage("");
    try {
      await runtime.client.requestHouseholdTransfer(selectedStudent.apiId, {
        source_household_id: selectedStudent.householdId,
        target_household_id: target.id,
        target_primary_guardian_id: guardian.id,
        expected_student_version: selectedStudent.profileVersion ?? 1,
        expected_source_household_version: selectedStudent.householdVersion,
        expected_target_household_version: target.attributes.profile_version,
        target_relationship: "guardian",
        target_financial_responsibility: true,
        target_can_pick_up: true,
        reason,
        evidence_checksum: await evidenceChecksum({ student: selectedStudent.apiId, target: target.id, guardian: guardian.id, reason }),
      }, idempotencyKey("sis-household-transfer"));
      setMessage("Household transfer staged for a separate checker.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Household transfer request failed.");
    } finally {
      setBusy(false);
    }
  };

  const requestDuplicate = async (event: FormEvent) => {
    event.preventDefault();
    if (!runtime || !canonical?.apiId || !duplicate?.apiId) return;
    setBusy(true);
    setError("");
    setMessage("");
    try {
      await runtime.client.requestDuplicateReview({
        canonical_student_id: canonical.apiId,
        duplicate_student_id: duplicate.apiId,
        expected_canonical_version: canonical.profileVersion ?? 1,
        expected_duplicate_version: duplicate.profileVersion ?? 1,
        matching_signals: ["same_name", "manual_document_match"],
        confidence_basis_points: 8500,
        reason,
        evidence_checksum: await evidenceChecksum({ canonical: canonical.apiId, duplicate: duplicate.apiId, reason }),
      }, idempotencyKey("sis-duplicate-review"));
      setMessage("Duplicate pair staged for a separate checker; no record was deleted or moved.");
      await load();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Duplicate review request failed.");
    } finally {
      setBusy(false);
    }
  };

  const decideTransfer = async (transferId: string, decision: "approved" | "rejected") => {
    if (!runtime) return;
    setBusy(true);
    setError("");
    try {
      await runtime.client.decideHouseholdTransfer(transferId, { decision, decision_reason: "Checker verified current versions and authority evidence." });
      setMessage(`Household transfer ${decision}.`);
      await Promise.all([load(), onReload()]);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Household transfer decision failed.");
    } finally {
      setBusy(false);
    }
  };

  const decideDuplicate = async (caseId: string, decision: "canonicalize" | "not_duplicate") => {
    if (!runtime) return;
    setBusy(true);
    setError("");
    try {
      await runtime.client.decideDuplicateReview(caseId, { decision, decision_reason: "Checker verified the duplicate evidence and canonical record." });
      setMessage(decision === "canonicalize" ? "Duplicate linked to its canonical student without deleting history." : "Students recorded as distinct.");
      await Promise.all([load(), onReload()]);
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Duplicate decision failed.");
    } finally {
      setBusy(false);
    }
  };

  if (!runtime) {
    return <section className="panel sis-governance-locked"><span><ShieldCheck size={24} /></span><div><h2>Governed household and duplicate queues</h2><p>This workspace never simulates sensitive family-authority or identity consolidation writes. Connect an authenticated Laravel runtime to load exact versions and execute maker-checker requests.</p></div><button className="button primary" onClick={onRequestConnection}><Cable size={16} /> Connect SIS runtime</button></section>;
  }

  return (
    <div className="sis-governance-stack">
      <section className="sis-connection-strip panel">
        <div><span className="green"><CheckCircle2 size={17} /></span><span><strong>Operational API connected</strong><small>Students, households and pending queues</small></span></div>
        <div><span className="violet"><ShieldCheck size={17} /></span><span><strong>Maker-checker enforced</strong><small>Reconnect as checker before approval</small></span></div>
        <button className="button secondary" disabled={busy} onClick={() => void load()}>{busy ? <LoaderCircle className="spin" size={15} /> : <RefreshCcw size={15} />} Load queues</button>
        <button className="button secondary" onClick={onRequestConnection}>Change operator</button>
      </section>
      {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
      {message && <div className="sis-governance-message"><CheckCircle2 size={16} /><span>{message}</span></div>}
      <section className="sis-governance-grid">
        <form className="panel sis-transition-form" onSubmit={requestTransfer}>
          <div className="sis-section-title"><div><h2>Household transfer</h2><p>Move one student aggregate to an existing active household.</p></div><HousePlus size={18} /></div>
          <div className="sis-transition-fields">
            <label className="wide"><span>Student</span><select value={studentId} onChange={(event) => setStudentId(event.target.value)}>{records.map((student) => <option value={student.id} key={student.id}>{student.name} · {student.household}</option>)}</select></label>
            <label className="wide"><span>Target household</span><select required value={target?.id ?? ""} onChange={(event) => setTargetHouseholdId(event.target.value)}><option value="" disabled>Load and select a household</option>{eligibleHouseholds.map((household) => <option value={household.id} key={household.id}>{household.attributes.number} · {household.attributes.name} · {household.attributes.guardians[0]?.name ?? "No guardian"}</option>)}</select></label>
            <label><span>Student version</span><input readOnly value={selectedStudent?.profileVersion ?? "—"} /></label>
            <label><span>Source household version</span><input readOnly value={selectedStudent?.householdVersion ?? "—"} /></label>
            <label className="wide"><span>Reason and evidence note</span><textarea required minLength={10} value={reason} onChange={(event) => setReason(event.target.value)} /></label>
          </div>
          <div className="sis-transition-guard"><ShieldCheck size={16} /><span>Approval rechecks the student, both households and the target guardian, then changes the primary authority and household atomically.</span></div>
          <button className="button primary sis-transition-submit" disabled={busy || households.length === 0} type="submit">Stage household transfer <ArrowRight size={15} /></button>
        </form>

        <form className="panel sis-transition-form" onSubmit={requestDuplicate}>
          <div className="sis-section-title"><div><h2>Duplicate reconciliation</h2><p>Choose a canonical learner and preserve the other record as an alias.</p></div><GitMerge size={18} /></div>
          <div className="sis-transition-fields">
            <label className="wide"><span>Canonical student</span><select value={canonicalId} onChange={(event) => setCanonicalId(event.target.value)}>{records.map((student) => <option value={student.id} key={student.id}>{student.name} · {student.id} · v{student.profileVersion ?? "—"}</option>)}</select></label>
            <label className="wide"><span>Possible duplicate</span><select value={duplicateId} onChange={(event) => setDuplicateId(event.target.value)}>{records.filter((student) => student.id !== canonicalId).map((student) => <option value={student.id} key={student.id}>{student.name} · {student.id} · v{student.profileVersion ?? "—"}</option>)}</select></label>
            <label><span>Evidence signals</span><input readOnly value="Same name + manual document match" /></label>
            <label><span>Confidence</span><input readOnly value="85.00%" /></label>
            <label className="wide"><span>Reason and evidence note</span><textarea required minLength={10} value={reason} onChange={(event) => setReason(event.target.value)} /></label>
          </div>
          <div className="sis-transition-guard"><ShieldCheck size={16} /><span>No student row or downstream history is deleted. Approval creates a canonical alias, hides the duplicate from active lists and resolves detail reads to the canonical learner.</span></div>
          <button className="button primary sis-transition-submit" disabled={busy || !duplicate} type="submit">Stage duplicate review <ArrowRight size={15} /></button>
        </form>
      </section>

      <section className="sis-governance-queues">
        <article className="panel">
          <div className="sis-section-title"><div><h2>Household checker queue</h2><p>{transfers.length} pending requests</p></div><HousePlus size={18} /></div>
          {transfers.map((transfer) => <div className="sis-governance-row" key={transfer.id}><span><strong>{records.find((student) => student.apiId === transfer.attributes.student_id)?.name ?? transfer.attributes.student_id}</strong><small>{transfer.attributes.source_household_id.slice(0, 8)} → {transfer.attributes.target_household_id.slice(0, 8)}</small></span><div><button disabled={busy} onClick={() => void decideTransfer(transfer.id, "rejected")}>Reject</button><button className="primary" disabled={busy} onClick={() => void decideTransfer(transfer.id, "approved")}>Approve</button></div></div>)}
          {transfers.length === 0 && <div className="sis-empty"><CheckCircle2 size={22} /><strong>No pending household transfers</strong><span>Load queues after a maker stages a request.</span></div>}
        </article>
        <article className="panel">
          <div className="sis-section-title"><div><h2>Duplicate checker queue</h2><p>{duplicateCases.length} pending cases</p></div><GitMerge size={18} /></div>
          {duplicateCases.map((item) => <div className="sis-governance-row" key={item.id}><span><strong>{records.find((student) => student.apiId === item.attributes.canonical_student_id)?.name ?? item.attributes.canonical_student_id}</strong><small>Candidate {records.find((student) => student.apiId === item.attributes.duplicate_student_id)?.name ?? item.attributes.duplicate_student_id} · {item.attributes.confidence_basis_points / 100}%</small></span><div><button disabled={busy} onClick={() => void decideDuplicate(item.id, "not_duplicate")}>Keep distinct</button><button className="primary" disabled={busy} onClick={() => void decideDuplicate(item.id, "canonicalize")}>Canonicalize</button></div></div>)}
          {duplicateCases.length === 0 && <div className="sis-empty"><CheckCircle2 size={22} /><strong>No pending duplicate cases</strong><span>Load queues after a maker stages a review.</span></div>}
        </article>
      </section>
    </div>
  );
}

function LifecycleActions({ records, runtime, onRequestConnection, onReload }: {
  records: StudentRecord[];
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
  onReload: () => Promise<void>;
}) {
  const [selectedAction, setSelectedAction] = useState<(typeof lifecycleActions)[number]>(lifecycleActions[0]);
  const [studentId, setStudentId] = useState(records[0]?.id ?? "");
  const [effectiveOn, setEffectiveOn] = useState(() => new Date().toISOString().slice(0, 10));
  const [reason, setReason] = useState("");
  const [rollNumber, setRollNumber] = useState("");
  const [structure, setStructure] = useState<AcademicStructureDocument["data"]["attributes"] | null>(null);
  const [targetCampusId, setTargetCampusId] = useState("");
  const [targetSessionId, setTargetSessionId] = useState("");
  const [targetSectionId, setTargetSectionId] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  const eligibleRecords = records.filter((student) => selectedAction.id === "readmission" ? student.status === "Withdrawn" : student.status === "Active");
  const selected = eligibleRecords.find((student) => student.id === studentId) ?? eligibleRecords[0];
  const campuses = structure?.campuses ?? [];
  const availableCampuses = selectedAction.id === "promotion" && selected?.lifecycleCampusId
    ? campuses.filter((campus) => campus.id === selected.lifecycleCampusId)
    : campuses;
  const sessions = (structure?.sessions ?? []).filter((session) => !targetCampusId || session.campus_id === targetCampusId);
  const sections = (structure?.programs ?? []).flatMap((program) => program.classes.flatMap((academicClass) => academicClass.sections.map((section) => ({ ...section, className: academicClass.name })))).filter((section) => !targetCampusId || section.campus_id === targetCampusId);

  const selectTargets = useCallback((action: (typeof lifecycleActions)[number], student: StudentRecord | undefined, next: AcademicStructureDocument["data"]["attributes"]) => {
    const campus = action.id === "promotion"
      ? next.campuses.find((item) => item.id === student?.lifecycleCampusId) ?? next.campuses.find((item) => item.id === next.current_campus_id) ?? next.campuses[0]
      : next.campuses.find((item) => item.id !== student?.lifecycleCampusId) ?? next.campuses.find((item) => item.id === student?.lifecycleCampusId) ?? next.campuses[0];
    const campusSessions = next.sessions.filter((session) => session.campus_id === campus?.id && ["active", "planning"].includes(session.status));
    const session = action.id === "promotion"
      ? campusSessions.find((item) => item.id !== student?.lifecycleSessionId && !item.is_current) ?? campusSessions.find((item) => item.id !== student?.lifecycleSessionId)
      : campusSessions.find((item) => item.is_current) ?? campusSessions[0];
    const campusSections = next.programs.flatMap((program) => program.classes.flatMap((academicClass) => academicClass.sections)).filter((section) => section.campus_id === campus?.id);
    const section = action.id === "transfer" && campus?.id === student?.lifecycleCampusId
      ? campusSections.find((item) => item.id !== student.lifecycleSectionId) ?? campusSections[0]
      : campusSections[0];
    const today = new Date().toISOString().slice(0, 10);
    const effectiveDate = session && (today < session.starts_on || today > session.ends_on) ? session.starts_on : today;

    setTargetCampusId(campus?.id ?? "");
    setTargetSessionId(session?.id ?? "");
    setTargetSectionId(section?.id ?? "");
    setEffectiveOn(effectiveDate);
  }, []);

  useEffect(() => {
    if (!runtime) return;
    let current = true;
    void runtime.client.getAcademicStructure().then((document) => {
      if (!current) return;
      const next = document.data.attributes;
      setStructure(next);
      selectTargets(selectedAction, selected, next);
    }).catch((cause: unknown) => {
      if (current) setError(cause instanceof Error ? cause.message : "Unable to load lifecycle targets.");
    });
    return () => { current = false; };
  }, [runtime, selectTargets, selectedAction, selected]);

  const selectAction = (action: (typeof lifecycleActions)[number]) => {
    setSelectedAction(action);
    setMessage("");
    setError("");
    if (structure) {
      const actionRecords = records.filter((student) => action.id === "readmission" ? student.status === "Withdrawn" : student.status === "Active");
      const currentStudent = actionRecords.find((student) => student.id === studentId) ?? actionRecords[0];
      setStudentId(currentStudent?.id ?? "");
      selectTargets(action, currentStudent, structure);
    }
  };

  const execute = async (event: FormEvent) => {
    event.preventDefault();
    if (!runtime || !selected?.apiId || !selected.lifecycleEnrollmentId || !selected.lifecycleEnrollmentVersion) {
      onRequestConnection();
      return;
    }
    setBusy(true);
    setMessage("");
    setError("");
    const precondition = {
      expected_enrollment_id: selected.lifecycleEnrollmentId,
      expected_enrollment_version: selected.lifecycleEnrollmentVersion,
      effective_on: effectiveOn,
      reason,
    };
    try {
      let result;
      if (selectedAction.id === "promotion") {
        result = await runtime.client.promoteStudent(selected.apiId, {
          ...precondition,
          target_academic_session_id: targetSessionId,
          target_academic_section_id: targetSectionId,
          roll_number: rollNumber || null,
        }, idempotencyKey("sis-promotion"));
      } else if (selectedAction.id === "transfer") {
        result = await runtime.client.transferStudent(selected.apiId, {
          ...precondition,
          target_campus_id: targetCampusId,
          target_academic_session_id: targetSessionId,
          target_academic_section_id: targetSectionId,
          roll_number: rollNumber || null,
        }, idempotencyKey("sis-transfer"));
      } else if (selectedAction.id === "readmission") {
        result = await runtime.client.readmitStudent(selected.apiId, {
          ...precondition,
          target_campus_id: targetCampusId,
          target_academic_session_id: targetSessionId,
          target_academic_section_id: targetSectionId,
          roll_number: rollNumber || null,
        }, idempotencyKey("sis-readmission"));
      } else if (selectedAction.id === "withdrawal") {
        result = await runtime.client.withdrawStudent(selected.apiId, precondition, idempotencyKey("sis-withdrawal"));
      } else {
        result = await runtime.client.graduateStudent(selected.apiId, precondition, idempotencyKey("sis-graduation"));
      }
      const updated = mapStudentDocument(result.data) as StudentRecord;
      setMessage(`${selectedAction.label} completed. Reloaded server state is now authoritative.`);
      setStudentId(updated.id);
      await onReload();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Lifecycle command failed.");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="sis-action-stack">
      <section className="sis-action-grid">
        {lifecycleActions.map((action) => {
          const Icon = action.icon;
          return (
            <button
              className={`panel ${selectedAction.id === action.id ? "selected" : ""}`}
              key={action.id}
              onClick={() => selectAction(action)}
            >
              <span className={action.tone}><Icon size={19} /></span>
              <div><strong>{action.label}</strong><p>{action.detail}</p><small>{action.permission}</small></div>
              <ChevronRight size={16} />
            </button>
          );
        })}
      </section>

      <section className="sis-action-layout">
        <form className="panel sis-transition-form" onSubmit={execute}>
          <div className="sis-section-title">
            <div><h2>Execute {selectedAction.label.toLowerCase()}</h2><p>{runtime ? "Authenticated write; the command changes the selected learner record." : "Connect Laravel before any lifecycle command can run."}</p></div>
            <SisStatus tone={selectedAction.tone}>{selectedAction.label}</SisStatus>
          </div>
          <div className="sis-transition-fields">
            <label>
              <span>Student</span>
              <select value={selected?.id ?? ""} onChange={(event) => { const nextStudent = eligibleRecords.find((student) => student.id === event.target.value); setStudentId(event.target.value); if (structure) selectTargets(selectedAction, nextStudent, structure); setMessage(""); setError(""); }}>
                {eligibleRecords.map((student) => <option key={student.id} value={student.id}>{student.name} · {student.id}</option>)}
              </select>
            </label>
            <label>
              <span>Effective date</span>
              <input required type="date" value={effectiveOn} onChange={(event) => { setEffectiveOn(event.target.value); setMessage(""); setError(""); }} />
            </label>
            <label><span>Enrollment precondition</span><input readOnly value={selected?.lifecycleEnrollmentId ? `${selected.lifecycleEnrollmentId.slice(0, 8)} · version ${selected.lifecycleEnrollmentVersion}` : "Reload learner detail"} /></label>
            {selectedAction.needsTarget && (
              <>
                <label><span>Target campus</span><select required value={targetCampusId} onChange={(event) => { const campusId = event.target.value; const campusSessions = structure?.sessions.filter((session) => session.campus_id === campusId && ["active", "planning"].includes(session.status)) ?? []; const session = selectedAction.id === "promotion" ? campusSessions.find((item) => item.id !== selected?.lifecycleSessionId && !item.is_current) ?? campusSessions.find((item) => item.id !== selected?.lifecycleSessionId) : campusSessions.find((item) => item.is_current) ?? campusSessions[0]; setTargetCampusId(campusId); setTargetSessionId(session?.id ?? ""); setTargetSectionId(structure?.programs.flatMap((program) => program.classes.flatMap((academicClass) => academicClass.sections)).find((section) => section.campus_id === campusId && (selectedAction.id !== "transfer" || campusId !== selected?.lifecycleCampusId || section.id !== selected.lifecycleSectionId))?.id ?? ""); if (session && (effectiveOn < session.starts_on || effectiveOn > session.ends_on)) setEffectiveOn(session.starts_on); }}>{availableCampuses.map((campus) => <option value={campus.id} key={campus.id}>{campus.name}</option>)}</select></label>
                <label><span>Target session</span><select required value={targetSessionId} onChange={(event) => setTargetSessionId(event.target.value)}>{sessions.map((session) => <option value={session.id} key={session.id}>{session.name} · {session.status}</option>)}</select></label>
                <label><span>Target section</span><select required value={targetSectionId} onChange={(event) => setTargetSectionId(event.target.value)}>{sections.map((section) => <option value={section.id} key={section.id}>{section.className} · {section.name}</option>)}</select></label>
                <label><span>Target roll number</span><input value={rollNumber} onChange={(event) => setRollNumber(event.target.value)} placeholder="Optional" /></label>
              </>
            )}
            <label className="wide">
              <span>Reason and evidence note</span>
              <textarea required value={reason} onChange={(event) => { setReason(event.target.value); setMessage(""); setError(""); }} placeholder="Enter the approved reason; attachments remain separate immutable evidence." />
            </label>
          </div>
          <div className="sis-transition-guard"><ShieldCheck size={16} /><span>Execution requires scoped permission, satisfied MFA, an exact-replay key and the enrollment ID/version currently shown. Stale tabs fail closed.</span></div>
          {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
          {message && <div className="sis-transition-staged"><CheckCircle2 size={18} /><span><strong>{selectedAction.label} completed</strong><small>{message}</small></span></div>}
          <button className="button primary sis-transition-submit" disabled={busy || !runtime || !selected || (selectedAction.needsTarget && (!targetCampusId || !targetSessionId || !targetSectionId))} type="submit">{busy ? <LoaderCircle className="spin" size={15} /> : null} Execute {selectedAction.label.toLowerCase()} <ArrowRight size={15} /></button>
        </form>

        <aside className="panel sis-state-machine">
          <div className="sis-section-title"><div><h2>Safe state machine</h2><p>Shared invariants across all five transitions</p></div><Database size={18} /></div>
          {[
            ["01", "Authorize context", "Tenant membership, scoped permission and MFA"],
            ["02", "Lock current state", "Student command, exact payload and enrollment version"],
            ["03", "Apply transition", "Close, replace or create an enrollment version"],
            ["04", "Write evidence", "Durable receipt, lifecycle event and immutable audit"],
          ].map(([number, title, detail]) => (
            <span key={number}><em>{number}</em><span><strong>{title}</strong><small>{detail}</small></span><Check size={14} /></span>
          ))}
          <div className="sis-state-note"><RefreshCcw size={16} /><span><strong>Exact replay only</strong><small>The same key accepts only the original transition, payload and tenant scope.</small></span></div>
        </aside>
      </section>
    </div>
  );
}

function PortalViews({ runtime, onRequestConnection }: {
  runtime: ConnectedSisRuntime | null;
  onRequestConnection: () => void;
}) {
  const [document, setDocument] = useState<SisPortalViewDocument | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  const load = useCallback(async () => {
    if (!runtime) return;
    setLoading(true);
    setError("");
    try {
      setDocument(await runtime.client.getPortalView());
    } catch (cause) {
      setDocument(null);
      setError(cause instanceof Error ? cause.message : "No role-scoped SIS portal identity is available.");
    } finally {
      setLoading(false);
    }
  }, [runtime]);

  useEffect(() => {
    if (!runtime) return;
    let current = true;
    void runtime.client.getPortalView().then((result) => {
      if (current) setDocument(result);
    }).catch((cause: unknown) => {
      if (!current) return;
      setDocument(null);
      setError(cause instanceof Error ? cause.message : "No role-scoped SIS portal identity is available.");
    });
    return () => { current = false; };
  }, [runtime]);

  if (!runtime) {
    return <section className="panel sis-governance-locked"><span><UsersRound size={24} /></span><div><h2>Student and guardian role views</h2><p>Sign in with a student or guardian account linked by the school. The API returns only that account’s learner or household children—never the full student directory.</p></div><button className="button primary" onClick={onRequestConnection}><Cable size={16} /> Connect role account</button></section>;
  }

  const role = document?.data.attributes.role_type;
  const students = document?.data.attributes.students.map((student) => mapStudentDocument(student) as StudentRecord) ?? [];

  return (
    <div className="sis-correction-stack">
      <section className="sis-connection-strip panel">
        <div><span className={document ? "green" : "amber"}>{document ? <CheckCircle2 size={17} /> : <CircleAlert size={17} />}</span><span><strong>{document ? `${role === "guardian" ? "Guardian" : "Student"} portal identity verified` : "Portal identity required"}</strong><small>{document ? `${students.length} authorized learner record${students.length === 1 ? "" : "s"}` : "This signed-in account is not linked to a student or guardian principal in the selected institution."}</small></span></div>
        <button className="button secondary" disabled={loading} onClick={() => void load()}>{loading ? <LoaderCircle className="spin" size={16} /> : <RefreshCcw size={16} />} Refresh role view</button>
      </section>
      {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
      {document && <>
        <section className="sis-lifecycle-summary">
          <article className="panel"><span className="violet"><UsersRound size={19} /></span><small>Signed-in role</small><strong>{role === "guardian" ? "Guardian" : "Student"}</strong><p>Resolved from a forced-RLS user-to-principal identity link.</p></article>
          <article className="panel"><span className="blue"><BookOpenCheck size={19} /></span><small>Authorized learners</small><strong>{students.length}</strong><p>{role === "guardian" ? "Only children related to the linked guardian." : "Only the linked learner profile."}</p></article>
          <article className="panel"><span className="green"><ShieldCheck size={19} /></span><small>Granted capabilities</small><strong>{document.data.attributes.capabilities.length}</strong><p>{document.data.attributes.capabilities.join(" · ")}</p></article>
        </section>
        <section className="sis-structure-grid">
          {students.map((student) => (
            <article className="panel" key={student.apiId}>
              <div className="sis-program-head"><span className="violet"><GraduationCap size={19} /></span><em>{student.id}</em></div>
              <h2>{student.name}</h2><p>{student.className} · Roll {student.roll}</p>
              <div className="sis-program-numbers"><span><strong>{student.status}</strong><small>Status</small></span><span><strong>v{student.profileVersion}</strong><small>Profile</small></span><span><strong>{student.lifecycleEvents?.length ?? 0}</strong><small>Events</small></span></div>
              <div className="sis-transition-guard"><ShieldCheck size={15} /><span>{student.guardian} · {student.household}</span></div>
            </article>
          ))}
        </section>
      </>}
    </div>
  );
}

function LifecycleMigration() {
  const [filter, setFilter] = useState<"All" | "Review">("All");
  const rows = migrationRows.filter((row) => filter === "All" || row.tone !== "green");

  return (
    <div className="sis-lifecycle-stack">
      <section className="sis-lifecycle-summary">
        <article className="panel"><span className="violet"><History size={19} /></span><small>Lifecycle actions</small><strong>7</strong><p>Admission, promotion, retention, transfer, withdrawal, graduation and re-admission.</p></article>
        <article className="panel"><span className="green"><Link2 size={19} /></span><small>Mapped install records</small><strong>1,548</strong><p>Expected active student/session pairs before production rehearsal.</p></article>
        <article className="panel"><span className="amber"><CircleAlert size={19} /></span><small>Acceptance blockers</small><strong>2</strong><p>Executable runtime and sanitized production-data approval.</p></article>
      </section>
      <section className="panel sis-rehearsal-result">
        <span><Database size={20} /></span>
        <div><small>DETERMINISTIC SAMPLE REHEARSAL</small><strong>11 checks executed · 3 blockers routed to review</strong><p>Synthetic fixture proved duplicate student numbers and orphan enrollment links are blocked while class-section relations follow the real Smart School join table.</p></div>
        <SisStatus tone="blue">Tool verified</SisStatus>
      </section>
      <article className="panel sis-migration-ledger">
        <div className="sis-section-title">
          <div><h2>Smart School → Laravel reconciliation ledger</h2><p>Install-schema evidence only; counts are not claimed as production reconciliation.</p></div>
          <div className="sis-ledger-filter">{(["All", "Review"] as const).map((option) => <button className={filter === option ? "active" : ""} key={option} onClick={() => setFilter(option)}>{option === "All" ? "All mappings" : "Needs acceptance"}</button>)}</div>
        </div>
        <div className="sis-ledger-head"><span>Legacy source</span><span>Target model</span><span>Expected records</span><span>State</span></div>
        {rows.map((row) => <div className="sis-ledger-row" key={row.source}><strong>{row.source}</strong><span>{row.target}</span><span>{row.records}</span><SisStatus tone={row.tone}>{row.state}</SisStatus></div>)}
      </article>
      <section className="sis-migration-bottom">
        <article className="panel sis-lifecycle-rules">
          <div className="sis-section-title"><div><h2>Lifecycle invariants</h2><p>Rules enforced by the new source slice</p></div><ShieldCheck size={18} /></div>
          {[
            "One active enrollment per student and academic session",
            "Promotion closes the previous enrollment before creating the next",
            "Every command binds to the displayed enrollment ID and version",
            "Graduation is terminal; re-admission accepts withdrawn learners only",
            "Every write is tenant scoped and protected by PostgreSQL RLS",
            "Guardian contact values are encrypted; searchable identifiers are hashed",
            "Every migration row retains a reversible legacy record link",
            "Every lifecycle transition emits a durable receipt, event and audit evidence",
          ].map((rule) => <span key={rule}><Check size={14} /><strong>{rule}</strong></span>)}
        </article>
        <article className="panel sis-next-gates">
          <div className="sis-section-title"><div><h2>Next acceptance gates</h2><p>Required before Phase 3 can be marked complete</p></div><FileClock size={18} /></div>
          {[
            ["01", "Execute PostgreSQL migrations and RLS attacks"],
            ["02", "Run Laravel Pest complete lifecycle journeys"],
            ["03", "Import sanitized Smart School rehearsal database"],
            ["04", "Resolve duplicates, orphans and session date rules"],
            ["05", "Connect generated TypeScript and Dart clients to runtime"],
          ].map(([number, label]) => <span key={number}><em>{number}</em><strong>{label}</strong><ChevronRight size={14} /></span>)}
        </article>
      </section>
    </div>
  );
}

export default function SisWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<SisTab>("register");
  const [runtime, setRuntime] = useState<ConnectedSisRuntime | null>(null);
  const [records, setRecords] = useState<StudentRecord[]>(seedStudents);
  const [connectionOpen, setConnectionOpen] = useState(false);
  const [loading, setLoading] = useState(false);
  const [runtimeError, setRuntimeError] = useState("");

  const loadStudents = useCallback(async (activeRuntime = runtime) => {
    if (!activeRuntime) return;
    setLoading(true);
    setRuntimeError("");
    try {
      const document = await activeRuntime.client.listStudents({ perPage: 100 });
      const connectedRecords = document.data.map((student) => mapStudentDocument(student) as StudentRecord);
      setRecords(connectedRecords);
    } catch (cause) {
      setRuntimeError(cause instanceof Error ? cause.message : "Unable to load the student directory.");
      throw cause;
    } finally {
      setLoading(false);
    }
  }, [runtime]);

  const acceptRuntime = async (connected: ConnectedSisRuntime) => {
    setRuntime(connected);
    setRuntimeError("");
    try {
      const document = await connected.client.listStudents({ perPage: 100 });
      setRecords(document.data.map((student) => mapStudentDocument(student) as StudentRecord));
    } catch (directoryFailure) {
      try {
        const portal = await connected.client.getPortalView();
        setRecords(portal.data.attributes.students.map((student) => mapStudentDocument(student) as StudentRecord));
        setTab("portal");
      } catch {
        setRuntime(null);
        throw directoryFailure;
      }
    }
  };

  const loadStudentDetail = useCallback(async (student: StudentRecord) => {
    if (!runtime || !student.apiId) return;
    setRuntimeError("");
    try {
      const document = await runtime.client.getStudent(student.apiId);
      const detailed = mapStudentDocument(document.data) as StudentRecord;
      setRecords((current) => current.map((record) => record.apiId === detailed.apiId ? detailed : record));
    } catch (cause) {
      setRuntimeError(cause instanceof Error ? cause.message : "Unable to load the student profile.");
    }
  }, [runtime]);

  return (
    <>
      <header className="sis-heading">
        <div>
          <div className="sis-eyebrow"><span>Phase 3</span><ChevronRight size={13} /><span>Academic foundation & SIS</span></div>
          <h1>Student information system</h1>
          <p>One normalized learner record across household, guardians, enrollment, progression and reversible Smart School migration.</p>
        </div>
        <div><SisStatus tone={runtime ? "green" : "amber"}>{runtime ? "Operational API connected" : "Connected UI ready · runtime offline"}</SisStatus><button className="button secondary" onClick={onOpenDelivery}>View delivery evidence <ArrowRight size={15} /></button></div>
      </header>

      <section className="sis-kpi-grid">
        {[
          [UsersRound, "Visible students", runtime ? String(records.length) : "1,548", runtime ? "Authenticated API page" : "Mapped rehearsal total", "violet"],
          [Link2, "Households", runtime ? String(new Set(records.map((student) => student.householdId).filter(Boolean)).size) : "1,192", runtime ? "Visible linked households" : "116 sibling links", "blue"],
          [BookOpenCheck, "Current enrollments", runtime ? String(records.filter((student) => student.enrollmentId).length) : "1,548", runtime ? "Visible active enrollments" : "48 sections", "cyan"],
          [CircleAlert, "Governance queues", runtime ? "Live" : "27", runtime ? "Household + duplicate checker" : "Rehearsal review items", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const IconComponent = Icon as typeof UsersRound;
          return <article className="panel sis-kpi" key={String(label)}><span className={String(tone)}><IconComponent size={19} /></span><div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div></article>;
        })}
      </section>

      <nav className="sis-tabs" aria-label="SIS workspace sections">
        {[
          ["register", UsersRound, "Student register"],
          ["profiles", PencilLine, "Profile corrections"],
          ["governance", GitMerge, "Households & duplicates"],
          ["structure", BookOpenCheck, "Academic structure"],
          ["actions", ArrowRightLeft, "Lifecycle controls"],
          ["portal", UsersRound, "Student / guardian view"],
          ["lifecycle", History, "Lifecycle & migration"],
        ].map(([id, Icon, label]) => {
          const IconComponent = Icon as typeof UsersRound;
          return <button className={tab === id ? "active" : ""} key={String(id)} onClick={() => setTab(id as SisTab)}><IconComponent size={16} /><span>{String(label)}</span>{id === "actions" && <em>5</em>}{id === "lifecycle" && <em>2</em>}</button>;
        })}
      </nav>

      <section className={`sis-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Evidence boundary:</strong> {runtime ? "this session is reading and writing the authenticated Laravel API; PostgreSQL runtime acceptance and approved production-data reconciliation remain separate release gates." : "the operational adapter, enrollment, correction, household transfer and duplicate queues are implemented, but the visible rows remain rehearsal data until you connect a deployed Laravel runtime."}</span></section>

      {tab === "register" && <StudentRegister records={records} setRecords={setRecords} runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} onRefresh={loadStudents} onSelect={loadStudentDetail} onOpenLifecycle={() => setTab("actions")} loading={loading} runtimeError={runtimeError} />}
      {tab === "profiles" && <ProfileCorrections records={records} runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} onReload={loadStudents} />}
      {tab === "governance" && <HouseholdDuplicateGovernance records={records} runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} onReload={loadStudents} />}
      {tab === "structure" && <AcademicStructure runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} />}
      {tab === "actions" && <LifecycleActions records={records} runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} onReload={loadStudents} />}
      {tab === "portal" && <PortalViews runtime={runtime} onRequestConnection={() => setConnectionOpen(true)} />}
      {tab === "lifecycle" && <LifecycleMigration />}
      <RuntimeConnectionModal open={connectionOpen} onClose={() => setConnectionOpen(false)} onConnected={acceptRuntime} />
    </>
  );
}
