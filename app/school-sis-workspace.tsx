"use client";

import Link from "next/link";
import {
  ArrowRightLeft,
  BadgeCheck,
  BookOpenCheck,
  CheckCircle2,
  CircleAlert,
  GraduationCap,
  GitMerge,
  History,
  LoaderCircle,
  PencilLine,
  RefreshCcw,
  Search,
  ShieldCheck,
  UserMinus,
  UsersRound,
} from "lucide-react";
import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import type {
  AcademicStructureDocument,
  HouseholdDocument,
  RequestStudentProfileCorrection,
  SisPortalViewDocument,
  StudentDocument,
  StudentDuplicateCaseDocument,
  StudentHouseholdTransferDocument,
} from "../packages/api-contracts/generated/typescript/sis-client";
import { schoolPermissionAbility } from "./school-route-access";
import type { SchoolSession } from "./school-session";
import {
  humanizeSchoolSisState,
  mapSchoolSisStudent,
  schoolSisEvidenceChecksum,
  schoolSisIdempotencyKey,
  type SchoolSisStudent,
} from "./school-sis-runtime";

type WorkspaceTab = "register" | "profiles" | "governance" | "structure" | "lifecycle" | "portal";
type StudentData = StudentDocument["data"];
type Structure = AcademicStructureDocument["data"]["attributes"];
type Household = HouseholdDocument;
type TransferCase = StudentHouseholdTransferDocument["data"];
type DuplicateCase = StudentDuplicateCaseDocument["data"];
type CorrectionField = keyof RequestStudentProfileCorrection["changes"];

type GovernanceState = {
  households: Household[];
  transfers: TransferCase[];
  duplicates: DuplicateCase[];
};

const emptyGovernance: GovernanceState = { households: [], transfers: [], duplicates: [] };

const lifecycleActions = [
  { id: "promotion", label: "Promotion", permission: "sis.students.promote", icon: GraduationCap, needsTarget: true },
  { id: "transfer", label: "Transfer", permission: "sis.students.transfer", icon: ArrowRightLeft, needsTarget: true },
  { id: "withdrawal", label: "Withdrawal", permission: "sis.students.withdraw", icon: UserMinus, needsTarget: false },
  { id: "graduation", label: "Graduation", permission: "sis.students.graduate", icon: BadgeCheck, needsTarget: false },
  { id: "readmission", label: "Re-admission", permission: "sis.students.readmit", icon: RefreshCcw, needsTarget: true },
] as const;

type LifecycleActionId = typeof lifecycleActions[number]["id"];

export default function SchoolSisWorkspace({ session }: { session: SchoolSession }) {
  const client = session.clients.sis;
  const [tab, setTab] = useState<WorkspaceTab>("register");
  const [students, setStudents] = useState<SchoolSisStudent[]>([]);
  const [studentDocuments, setStudentDocuments] = useState<Record<string, StudentData>>({});
  const [selectedStudentId, setSelectedStudentId] = useState("");
  const [structure, setStructure] = useState<Structure | null>(null);
  const [governance, setGovernance] = useState<GovernanceState>(emptyGovernance);
  const [loading, setLoading] = useState(true);
  const [structureLoading, setStructureLoading] = useState(false);
  const [governanceLoading, setGovernanceLoading] = useState(false);
  const [error, setError] = useState("");

  const hasPermission = useCallback(
    (permission: string) => session.abilities.includes(schoolPermissionAbility(permission)),
    [session.abilities],
  );

  const replaceStudent = useCallback((document: StudentData) => {
    const mapped = mapSchoolSisStudent(document);
    setStudentDocuments((current) => ({ ...current, [document.id]: document }));
    setStudents((current) => {
      const index = current.findIndex((student) => student.apiId === document.id);
      if (index < 0) return [mapped, ...current];
      return current.map((student) => student.apiId === document.id ? mapped : student);
    });
    setSelectedStudentId(document.id);
  }, []);

  const loadStudents = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      const document = await client.listStudents({ perPage: 100 });
      const mapped = document.data.map(mapSchoolSisStudent);
      setStudents(mapped);
      setStudentDocuments(Object.fromEntries(document.data.map((student) => [student.id, student])));
      setSelectedStudentId((current) => mapped.some((student) => student.apiId === current) ? current : (mapped[0]?.apiId ?? ""));
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load the student register."));
    } finally {
      setLoading(false);
    }
  }, [client]);

  const loadStudentDetail = useCallback(async (studentId: string) => {
    setError("");
    try {
      const document = await client.getStudent(studentId);
      replaceStudent(document.data);
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load the student profile."));
    }
  }, [client, replaceStudent]);

  const loadStructure = useCallback(async () => {
    if (!hasPermission("academics.structure.read")) return;
    setStructureLoading(true);
    try {
      const document = await client.getAcademicStructure();
      setStructure(document.data.attributes);
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load the academic structure."));
    } finally {
      setStructureLoading(false);
    }
  }, [client, hasPermission]);

  const loadGovernance = useCallback(async () => {
    setGovernanceLoading(true);
    setError("");
    try {
      const [households, transfers, duplicates] = await Promise.all([
        client.listHouseholds({ perPage: 100 }),
        client.listHouseholdTransfers("pending"),
        client.listDuplicateCases("pending"),
      ]);
      setGovernance({ households: households.data, transfers: transfers.data, duplicates: duplicates.data });
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load SIS governance queues."));
    } finally {
      setGovernanceLoading(false);
    }
  }, [client]);

  useEffect(() => {
    const timer = window.setTimeout(() => { void loadStudents(); }, 0);
    return () => window.clearTimeout(timer);
  }, [loadStudents]);
  useEffect(() => {
    if (!hasPermission("academics.structure.read")) return;
    const timer = window.setTimeout(() => { void loadStructure(); }, 0);
    return () => window.clearTimeout(timer);
  }, [hasPermission, loadStructure]);
  useEffect(() => {
    if (tab !== "governance") return;
    const timer = window.setTimeout(() => { void loadGovernance(); }, 0);
    return () => window.clearTimeout(timer);
  }, [loadGovernance, tab]);

  const selectedStudent = students.find((student) => student.apiId === selectedStudentId) ?? students[0] ?? null;
  const selectedDocument = selectedStudent ? studentDocuments[selectedStudent.apiId] ?? null : null;
  const activeEnrollments = students.filter((student) => student.enrollment && (!student.enrollment.status || student.enrollment.status === "active")).length;
  const households = new Set(students.map((student) => student.household?.id).filter(Boolean)).size;
  const governanceQueue = governance.transfers.length + governance.duplicates.length;

  return (
    <div className="school-sis-workspace">
      <section className="school-sis-hero">
        <div>
          <small>LIVE STUDENT INFORMATION SYSTEM</small>
          <h2>Student master data, household governance and lifecycle controls</h2>
          <p>The canonical School session supplies the tenant, institution, campus, academic session, token and abilities. This workspace never asks for context UUIDs and never falls back to sample student records.</p>
        </div>
        <button type="button" onClick={() => void loadStudents()} disabled={loading}>{loading ? <LoaderCircle className="spin" size={16} /> : <RefreshCcw size={16} />} Refresh students</button>
      </section>

      <section className="school-sis-metrics">
        <Metric label="Visible students" value={students.length} detail="live API records loaded" />
        <Metric label="Current enrollments" value={activeEnrollments} detail="active/latest enrollment context" />
        <Metric label="Households" value={households} detail="linked in visible records" />
        <Metric label="Governance queue" value={governanceQueue || "—"} detail={governanceQueue ? "pending transfer + duplicate cases" : "open Governance to refresh"} />
      </section>

      <nav className="school-sis-tabs" aria-label="Student information system sections">
        <TabButton active={tab === "register"} onClick={() => setTab("register")} icon={<UsersRound size={16} />} label="Student Register" />
        <TabButton active={tab === "profiles"} onClick={() => setTab("profiles")} icon={<PencilLine size={16} />} label="Profile Corrections" />
        <TabButton active={tab === "governance"} onClick={() => setTab("governance")} icon={<GitMerge size={16} />} label="Households & Duplicates" />
        <TabButton active={tab === "structure"} onClick={() => setTab("structure")} icon={<BookOpenCheck size={16} />} label="Academic Structure" />
        <TabButton active={tab === "lifecycle"} onClick={() => setTab("lifecycle")} icon={<History size={16} />} label="Lifecycle Controls" />
        <TabButton active={tab === "portal"} onClick={() => setTab("portal")} icon={<ShieldCheck size={16} />} label="Student / Guardian View" />
      </nav>

      {error && <div className="school-sis-error"><CircleAlert size={17} /><span>{error}</span></div>}

      {tab === "register" && <RegisterTab students={students} selectedStudent={selectedStudent} loading={loading} onSelect={(studentId) => { setSelectedStudentId(studentId); void loadStudentDetail(studentId); }} />}
      {tab === "profiles" && <ProfileCorrectionsTab session={session} selectedStudent={selectedStudent} selectedDocument={selectedDocument} onChanged={async () => { if (selectedStudent) await loadStudentDetail(selectedStudent.apiId); }} />}
      {tab === "governance" && <GovernanceTab session={session} students={students} documents={studentDocuments} state={governance} loading={governanceLoading} onRefresh={loadGovernance} />}
      {tab === "structure" && <StructureTab session={session} structure={structure} loading={structureLoading} onRefresh={loadStructure} />}
      {tab === "lifecycle" && <LifecycleTab session={session} students={students} structure={structure} onStudentChanged={replaceStudent} />}
      {tab === "portal" && <PortalTab session={session} />}
    </div>
  );
}

function RegisterTab({ students, selectedStudent, loading, onSelect }: {
  students: SchoolSisStudent[];
  selectedStudent: SchoolSisStudent | null;
  loading: boolean;
  onSelect: (studentId: string) => void;
}) {
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("all");
  const filtered = useMemo(() => students.filter((student) => {
    const haystack = `${student.studentNumber} ${student.name} ${student.household?.name ?? ""} ${student.primaryGuardian?.name ?? ""}`.toLowerCase();
    return haystack.includes(query.toLowerCase()) && (status === "all" || student.status === status);
  }), [query, status, students]);

  return <div className="school-sis-two-column">
    <section className="school-sis-card school-sis-register-card">
      <header><div><small>STUDENT MASTER REGISTER</small><h3>Live learner directory</h3><p>Identity, current enrollment, primary guardian and household summary.</p></div><Link href="/admissions">Open Admissions</Link></header>
      <div className="school-sis-filters">
        <label><Search size={15} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search student, number, household or guardian" /></label>
        <select value={status} onChange={(event) => setStatus(event.target.value)}><option value="all">All states</option><option value="active">Active</option><option value="withdrawn">Withdrawn</option><option value="graduated">Graduated</option><option value="inactive">Inactive</option></select>
      </div>
      <div className="school-sis-table-wrap"><table className="school-sis-table"><thead><tr><th>Student</th><th>Enrollment</th><th>Guardian</th><th>Household</th><th>Status</th></tr></thead><tbody>
        {filtered.map((student) => <tr className={selectedStudent?.apiId === student.apiId ? "selected" : ""} key={student.apiId} onClick={() => onSelect(student.apiId)}><td><span className="school-sis-person"><i>{student.initials}</i><span><strong>{student.name}</strong><small>{student.studentNumber}</small></span></span></td><td>{student.enrollment ? <span><strong>{shortId(student.enrollment.academicSectionId)}</strong><small>Roll {student.enrollment.rollNumber ?? "—"}</small></span> : "No enrollment"}</td><td>{student.primaryGuardian?.name ?? "—"}</td><td>{student.household?.number ?? "—"}</td><td><Status value={student.status} /></td></tr>)}
      </tbody></table>{!loading && filtered.length === 0 && <EmptyState title="No students returned" detail="The connected API returned no learner records for this filter and school context." />}</div>
    </section>
    <StudentDetailCard student={selectedStudent} />
  </div>;
}

function StudentDetailCard({ student }: { student: SchoolSisStudent | null }) {
  if (!student) return <section className="school-sis-card"><EmptyState title="No student selected" detail="Choose a learner from the live register." /></section>;
  return <aside className="school-sis-card school-sis-detail-card">
    <div className="school-sis-detail-head"><i>{student.initials}</i><div><h3>{student.name}</h3><p>{student.studentNumber}</p></div><Status value={student.status} /></div>
    <dl>
      <div><dt>Household</dt><dd>{student.household ? `${student.household.name} · ${student.household.number}` : "Not linked"}</dd></div>
      <div><dt>Primary guardian</dt><dd>{student.primaryGuardian?.name ?? "Not linked"}</dd></div>
      <div><dt>Roll number</dt><dd>{student.enrollment?.rollNumber ?? "—"}</dd></div>
      <div><dt>Academic section</dt><dd>{student.enrollment ? shortId(student.enrollment.academicSectionId) : "—"}</dd></div>
      <div><dt>Date of birth</dt><dd>{student.dateOfBirth ?? "—"}</dd></div>
      <div><dt>Admitted on</dt><dd>{student.admittedOn}</dd></div>
      <div><dt>Profile version</dt><dd>v{student.profileVersion}</dd></div>
      <div><dt>Enrollment version</dt><dd>{student.enrollment ? `v${student.enrollment.version}` : "—"}</dd></div>
    </dl>
    <div className="school-sis-evidence"><strong>Lifecycle evidence</strong>{student.lifecycleEvents.length ? student.lifecycleEvents.slice(0, 6).map((event) => <span key={event.id}><CheckCircle2 size={14} /><span><b>{humanizeSchoolSisState(event.type)}</b><small>{event.reason ?? formatDateTime(event.occurredAt)}</small></span></span>) : <p>No lifecycle events were returned in the current detail payload.</p>}</div>
  </aside>;
}

function ProfileCorrectionsTab({ session, selectedStudent, selectedDocument, onChanged }: {
  session: SchoolSession;
  selectedStudent: SchoolSisStudent | null;
  selectedDocument: StudentData | null;
  onChanged: () => Promise<void>;
}) {
  const client = session.clients.sis;
  const canRequest = hasPermission(session, "sis.students.profile.correct");
  const canApprove = hasPermission(session, "sis.students.profile.approve");
  const [field, setField] = useState<CorrectionField>("given_name");
  const [value, setValue] = useState("");
  const [reason, setReason] = useState("");
  const [correctionId, setCorrectionId] = useState("");
  const [status, setStatus] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!selectedStudent || !selectedDocument || !canRequest) return;
    setBusy(true); setError("");
    try {
      const primaryGuardian = selectedDocument.attributes.guardians.find((guardian) => guardian.is_primary) ?? selectedDocument.attributes.guardians[0];
      const changes: RequestStudentProfileCorrection["changes"] = { [field]: value };
      const request: RequestStudentProfileCorrection = {
        expected_student_version: selectedDocument.attributes.profile_version,
        ...(field.startsWith("guardian_") && primaryGuardian ? { guardian_id: primaryGuardian.id, expected_guardian_version: primaryGuardian.profile_version } : {}),
        ...((field.startsWith("household_") || field === "primary_language") && selectedDocument.attributes.household ? { expected_household_version: selectedDocument.attributes.household.profile_version } : {}),
        changes,
        reason,
        evidence_checksum: await schoolSisEvidenceChecksum({ student: selectedStudent.apiId, field, value, reason }),
      };
      const result = await client.requestProfileCorrection(selectedStudent.apiId, request, schoolSisIdempotencyKey("sis-profile-correction"));
      setCorrectionId(result.data.id); setStatus(result.data.attributes.status);
    } catch (cause) { setError(messageFrom(cause, "Unable to submit the correction.")); }
    finally { setBusy(false); }
  };

  const decide = async (decision: "approved" | "rejected") => {
    if (!correctionId || !canApprove) return;
    setBusy(true); setError("");
    try {
      const result = await client.decideProfileCorrection(correctionId, { decision, decision_reason: decision === "approved" ? "Evidence verified by checker." : "Correction rejected by checker." });
      setStatus(result.data.attributes.status);
      if (decision === "approved") await onChanged();
    } catch (cause) { setError(messageFrom(cause, "Unable to record the checker decision.")); }
    finally { setBusy(false); }
  };

  return <section className="school-sis-card school-sis-form-card">
    <header><div><small>MAKER-CHECKER PROFILE GOVERNANCE</small><h3>Profile correction request</h3><p>Changes are version-bound, evidence-hashed and submitted through the authenticated tenant scope.</p></div><PermissionBadge allowed={canRequest} label="Correction permission" /></header>
    {!selectedStudent ? <EmptyState title="No student available" detail="The live register has no learner to correct." /> : <form onSubmit={submit} className="school-sis-form-grid">
      <label><span>Student</span><input readOnly value={`${selectedStudent.name} · ${selectedStudent.studentNumber}`} /></label>
      <label><span>Field</span><select value={field} onChange={(event) => setField(event.target.value as CorrectionField)}><option value="given_name">Given name</option><option value="middle_name">Middle name</option><option value="family_name">Family name</option><option value="date_of_birth">Date of birth</option><option value="student_email">Student email</option><option value="student_phone">Student phone</option><option value="guardian_given_name">Guardian given name</option><option value="guardian_family_name">Guardian family name</option><option value="guardian_email">Guardian email</option><option value="guardian_phone">Guardian phone</option><option value="household_name">Household name</option><option value="primary_language">Primary language</option></select></label>
      <label className="wide"><span>Correct value</span><input required value={value} onChange={(event) => setValue(event.target.value)} /></label>
      <label className="wide"><span>Reason and source evidence</span><textarea required value={reason} onChange={(event) => setReason(event.target.value)} placeholder="State what was verified and from which approved record." /></label>
      {error && <div className="school-sis-inline-error wide">{error}</div>}
      {status && <div className="school-sis-result wide"><CheckCircle2 size={16} /><span>Correction {shortId(correctionId)} · {humanizeSchoolSisState(status)}</span></div>}
      <div className="school-sis-form-actions wide"><button type="submit" disabled={!canRequest || busy || !value || !reason}>{busy ? "Working…" : "Submit correction"}</button>{correctionId && status === "pending" && canApprove && <><button type="button" className="secondary" onClick={() => void decide("approved")}>Approve</button><button type="button" className="danger" onClick={() => void decide("rejected")}>Reject</button></>}</div>
    </form>}
  </section>;
}

function GovernanceTab({ session, students, documents, state, loading, onRefresh }: {
  session: SchoolSession;
  students: SchoolSisStudent[];
  documents: Record<string, StudentData>;
  state: GovernanceState;
  loading: boolean;
  onRefresh: () => Promise<void>;
}) {
  const client = session.clients.sis;
  const canTransferRequest = hasPermission(session, "sis.households.transfer.request");
  const canTransferApprove = hasPermission(session, "sis.households.transfer.approve");
  const canDuplicateRequest = hasPermission(session, "sis.duplicates.reconcile");
  const canDuplicateApprove = hasPermission(session, "sis.duplicates.approve");
  const [transferStudentId, setTransferStudentId] = useState(students[0]?.apiId ?? "");
  const [targetHouseholdId, setTargetHouseholdId] = useState("");
  const [targetGuardianId, setTargetGuardianId] = useState("");
  const [transferReason, setTransferReason] = useState("");
  const [canonicalId, setCanonicalId] = useState(students[0]?.apiId ?? "");
  const [duplicateId, setDuplicateId] = useState(students[1]?.apiId ?? "");
  const [duplicateReason, setDuplicateReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const targetHousehold = state.households.find((household) => household.id === targetHouseholdId);
  const validTargetGuardianId = targetHousehold?.attributes.guardians.some((guardian) => guardian.id === targetGuardianId)
    ? targetGuardianId
    : (targetHousehold?.attributes.guardians[0]?.id ?? "");

  const requestTransfer = async (event: FormEvent) => {
    event.preventDefault();
    const student = students.find((item) => item.apiId === transferStudentId);
    const sourceHousehold = student?.household;
    const target = state.households.find((household) => household.id === targetHouseholdId);
    if (!student || !sourceHousehold || !target || !validTargetGuardianId || !canTransferRequest) return;
    setBusy(true); setError("");
    try {
      await client.requestHouseholdTransfer(student.apiId, {
        source_household_id: sourceHousehold.id,
        target_household_id: target.id,
        target_primary_guardian_id: validTargetGuardianId,
        expected_student_version: student.profileVersion,
        expected_source_household_version: sourceHousehold.profileVersion,
        expected_target_household_version: target.attributes.profile_version,
        target_relationship: "guardian",
        target_financial_responsibility: true,
        target_can_pick_up: true,
        reason: transferReason,
        evidence_checksum: await schoolSisEvidenceChecksum({ student: student.apiId, source: sourceHousehold.id, target: target.id, guardian: validTargetGuardianId, reason: transferReason }),
      }, schoolSisIdempotencyKey("sis-household-transfer"));
      setTransferReason(""); await onRefresh();
    } catch (cause) { setError(messageFrom(cause, "Unable to request the household transfer.")); }
    finally { setBusy(false); }
  };

  const requestDuplicate = async (event: FormEvent) => {
    event.preventDefault();
    const canonical = documents[canonicalId];
    const duplicate = documents[duplicateId];
    if (!canonical || !duplicate || canonicalId === duplicateId || !canDuplicateRequest) return;
    setBusy(true); setError("");
    try {
      await client.requestDuplicateReview({
        canonical_student_id: canonicalId,
        duplicate_student_id: duplicateId,
        expected_canonical_version: canonical.attributes.profile_version,
        expected_duplicate_version: duplicate.attributes.profile_version,
        matching_signals: ["same_name", "manual_document_match"],
        confidence_basis_points: 9500,
        reason: duplicateReason,
        evidence_checksum: await schoolSisEvidenceChecksum({ canonicalId, duplicateId, duplicateReason }),
      }, schoolSisIdempotencyKey("sis-duplicate-review"));
      setDuplicateReason(""); await onRefresh();
    } catch (cause) { setError(messageFrom(cause, "Unable to request duplicate reconciliation.")); }
    finally { setBusy(false); }
  };

  const decideTransfer = async (transferId: string, decision: "approved" | "rejected") => {
    setBusy(true); setError("");
    try { await client.decideHouseholdTransfer(transferId, { decision, decision_reason: `${humanizeSchoolSisState(decision)} by authorized checker.` }); await onRefresh(); }
    catch (cause) { setError(messageFrom(cause, "Unable to decide the transfer.")); }
    finally { setBusy(false); }
  };

  const decideDuplicate = async (caseId: string, decision: "canonicalize" | "not_duplicate") => {
    setBusy(true); setError("");
    try { await client.decideDuplicateReview(caseId, { decision, decision_reason: decision === "canonicalize" ? "Evidence supports canonical aliasing." : "Records verified as distinct learners." }); await onRefresh(); }
    catch (cause) { setError(messageFrom(cause, "Unable to decide the duplicate case.")); }
    finally { setBusy(false); }
  };

  return <div className="school-sis-stack">
    <section className="school-sis-card"><header><div><small>HOUSEHOLD & IDENTITY GOVERNANCE</small><h3>Pending governance queues</h3><p>No learner row is destructively merged; approved duplicate cases preserve history behind the canonical identity alias.</p></div><button type="button" onClick={() => void onRefresh()} disabled={loading}>{loading ? "Loading…" : "Refresh queues"}</button></header>
      {error && <div className="school-sis-inline-error">{error}</div>}
      <div className="school-sis-governance-grid"><QueueCard title="Household transfers" count={state.transfers.length}>{state.transfers.slice(0, 6).map((item) => <div className="school-sis-queue-row" key={item.id}><span><strong>{shortId(item.attributes.student_id)}</strong><small>{shortId(item.attributes.source_household_id)} → {shortId(item.attributes.target_household_id)}</small></span><Status value={item.attributes.status} />{canTransferApprove && <span className="school-sis-mini-actions"><button disabled={busy} onClick={() => void decideTransfer(item.id, "approved")}>Approve</button><button disabled={busy} onClick={() => void decideTransfer(item.id, "rejected")}>Reject</button></span>}</div>)}</QueueCard>
        <QueueCard title="Duplicate reviews" count={state.duplicates.length}>{state.duplicates.slice(0, 6).map((item) => <div className="school-sis-queue-row" key={item.id}><span><strong>{shortId(item.attributes.canonical_student_id)}</strong><small>Candidate {shortId(item.attributes.duplicate_student_id)} · {item.attributes.confidence_basis_points / 100}%</small></span><Status value={item.attributes.status} />{canDuplicateApprove && <span className="school-sis-mini-actions"><button disabled={busy} onClick={() => void decideDuplicate(item.id, "canonicalize")}>Canonicalize</button><button disabled={busy} onClick={() => void decideDuplicate(item.id, "not_duplicate")}>Distinct</button></span>}</div>)}</QueueCard></div>
    </section>

    <div className="school-sis-split">
      <section className="school-sis-card school-sis-form-card"><header><div><h3>Request household transfer</h3><p>Moves relationship authority after maker-checker approval.</p></div><PermissionBadge allowed={canTransferRequest} label="Request" /></header><form onSubmit={requestTransfer} className="school-sis-form-grid">
        <label><span>Student</span><select value={transferStudentId} onChange={(event) => setTransferStudentId(event.target.value)}>{students.filter((student) => student.household).map((student) => <option key={student.apiId} value={student.apiId}>{student.name} · {student.studentNumber}</option>)}</select></label>
        <label><span>Target household</span><select value={targetHouseholdId} onChange={(event) => { const nextId = event.target.value; const next = state.households.find((household) => household.id === nextId); setTargetHouseholdId(nextId); setTargetGuardianId(next?.attributes.guardians[0]?.id ?? ""); }}><option value="">Select household</option>{state.households.filter((household) => household.id !== students.find((student) => student.apiId === transferStudentId)?.household?.id).map((household) => <option key={household.id} value={household.id}>{household.attributes.name} · {household.attributes.number}</option>)}</select></label>
        <label><span>Target primary guardian</span><select value={validTargetGuardianId} onChange={(event) => setTargetGuardianId(event.target.value)}><option value="">Select guardian</option>{targetHousehold?.attributes.guardians.map((guardian) => <option key={guardian.id} value={guardian.id}>{guardian.name}</option>)}</select></label>
        <label className="wide"><span>Reason</span><textarea required value={transferReason} onChange={(event) => setTransferReason(event.target.value)} /></label>
        <div className="school-sis-form-actions wide"><button disabled={!canTransferRequest || busy || !targetHouseholdId || !validTargetGuardianId || !transferReason}>Submit transfer request</button></div>
      </form></section>

      <section className="school-sis-card school-sis-form-card"><header><div><h3>Request duplicate review</h3><p>Requires two supported matching signals and preserves downstream history.</p></div><PermissionBadge allowed={canDuplicateRequest} label="Reconcile" /></header><form onSubmit={requestDuplicate} className="school-sis-form-grid">
        <label><span>Canonical student</span><select value={canonicalId} onChange={(event) => setCanonicalId(event.target.value)}>{students.map((student) => <option key={student.apiId} value={student.apiId}>{student.name} · {student.studentNumber}</option>)}</select></label>
        <label><span>Duplicate candidate</span><select value={duplicateId} onChange={(event) => setDuplicateId(event.target.value)}>{students.map((student) => <option key={student.apiId} value={student.apiId}>{student.name} · {student.studentNumber}</option>)}</select></label>
        <label className="wide"><span>Evidence reason</span><textarea required value={duplicateReason} onChange={(event) => setDuplicateReason(event.target.value)} /></label>
        <div className="school-sis-form-actions wide"><button disabled={!canDuplicateRequest || busy || canonicalId === duplicateId || !duplicateReason}>Submit duplicate review</button></div>
      </form></section>
    </div>
  </div>;
}

function StructureTab({ session, structure, loading, onRefresh }: { session: SchoolSession; structure: Structure | null; loading: boolean; onRefresh: () => Promise<void> }) {
  const allowed = hasPermission(session, "academics.structure.read");
  if (!allowed) return <Restricted title="Academic structure permission required" detail="This account can read students but the server did not issue academics.structure.read, so hierarchy and capacity are intentionally withheld." />;
  if (!structure) return <section className="school-sis-card"><EmptyState title={loading ? "Loading academic structure…" : "No academic structure returned"} detail="Use Refresh after the server-side hierarchy is available." /><button type="button" onClick={() => void onRefresh()}>Refresh</button></section>;
  const currentSession = structure.sessions.find((item) => item.is_current && item.campus_id === session.campusId) ?? structure.sessions.find((item) => item.id === session.academicSessionId) ?? structure.sessions[0];
  const currentCampus = structure.campuses.find((item) => item.id === session.campusId);
  return <div className="school-sis-stack">
    <section className="school-sis-card school-sis-context-banner"><div><small>CURRENT ACADEMIC CONTEXT</small><h3>{currentSession?.name ?? "Academic session"}</h3><p>{currentCampus?.name ?? shortId(session.campusId)} · {currentSession ? `${currentSession.starts_on} → ${currentSession.ends_on}` : shortId(session.academicSessionId)}</p></div><button type="button" onClick={() => void onRefresh()} disabled={loading}>{loading ? "Loading…" : "Refresh structure"}</button></section>
    <section className="school-sis-metrics"><Metric label="Programs" value={structure.totals.programs} detail="configured programs" /><Metric label="Classes" value={structure.totals.classes} detail="progression levels" /><Metric label="Sections" value={structure.totals.sections} detail="campus cohorts" /><Metric label="Enrollments" value={structure.totals.active_enrollments} detail={`${structure.totals.capacity} total capacity`} /></section>
    <div className="school-sis-program-grid">{structure.programs.map((program) => { const sections = program.classes.flatMap((academicClass) => academicClass.sections); const enrolled = sections.reduce((total, section) => total + section.active_enrollments, 0); const capacity = sections.reduce((total, section) => total + (section.capacity ?? 0), 0); return <article className="school-sis-card" key={program.id}><small>{program.code}</small><h3>{program.name}</h3><p>{program.classes.map((academicClass) => academicClass.name).join(" · ") || "No classes"}</p><div className="school-sis-program-stats"><span><strong>{program.classes.length}</strong><small>classes</small></span><span><strong>{sections.length}</strong><small>sections</small></span><span><strong>{enrolled}</strong><small>students</small></span><span><strong>{Math.max(0, capacity - enrolled)}</strong><small>seats open</small></span></div></article>; })}</div>
  </div>;
}

function LifecycleTab({ session, students, structure, onStudentChanged }: { session: SchoolSession; students: SchoolSisStudent[]; structure: Structure | null; onStudentChanged: (document: StudentData) => void }) {
  const client = session.clients.sis;
  const availableActions = lifecycleActions.filter((action) => hasPermission(session, action.permission));
  const [actionId, setActionId] = useState<LifecycleActionId>(availableActions[0]?.id ?? "promotion");
  const [studentId, setStudentId] = useState(students[0]?.apiId ?? "");
  const [targetCampusId, setTargetCampusId] = useState(session.campusId);
  const [targetSessionId, setTargetSessionId] = useState(session.academicSessionId);
  const [targetSectionId, setTargetSectionId] = useState("");
  const [effectiveOn, setEffectiveOn] = useState(() => new Date().toISOString().slice(0, 10));
  const [rollNumber, setRollNumber] = useState("");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const selectedAction = lifecycleActions.find((action) => action.id === actionId) ?? lifecycleActions[0];
  const selectedStudent = students.find((student) => student.apiId === studentId) ?? students[0];
  const sessions = structure?.sessions.filter((item) => item.campus_id === targetCampusId && ["active", "planning"].includes(item.status)) ?? [];
  const sections = structure?.programs.flatMap((program) => program.classes.flatMap((academicClass) => academicClass.sections)).filter((section) => section.campus_id === targetCampusId) ?? [];
  const selectedTargetSessionId = sessions.some((item) => item.id === targetSessionId) ? targetSessionId : (sessions.find((item) => item.is_current)?.id ?? sessions[0]?.id ?? "");
  const selectedTargetSectionId = sections.some((item) => item.id === targetSectionId) ? targetSectionId : (sections[0]?.id ?? "");

  const execute = async (event: FormEvent) => {
    event.preventDefault();
    if (!selectedStudent?.enrollment || !availableActions.some((action) => action.id === actionId)) return;
    if (selectedAction.needsTarget && (!selectedTargetSessionId || !selectedTargetSectionId || !structure)) return;
    setBusy(true); setError("");
    try {
      const expected = { expected_enrollment_id: selectedStudent.enrollment.id, expected_enrollment_version: selectedStudent.enrollment.version, effective_on: effectiveOn, reason };
      let result: StudentDocument;
      if (actionId === "promotion") result = await client.promoteStudent(selectedStudent.apiId, { ...expected, target_academic_session_id: selectedTargetSessionId, target_academic_section_id: selectedTargetSectionId, roll_number: rollNumber || null }, schoolSisIdempotencyKey("sis-promotion"));
      else if (actionId === "transfer") result = await client.transferStudent(selectedStudent.apiId, { ...expected, target_campus_id: targetCampusId, target_academic_session_id: selectedTargetSessionId, target_academic_section_id: selectedTargetSectionId, roll_number: rollNumber || null }, schoolSisIdempotencyKey("sis-transfer"));
      else if (actionId === "withdrawal") result = await client.withdrawStudent(selectedStudent.apiId, expected, schoolSisIdempotencyKey("sis-withdrawal"));
      else if (actionId === "graduation") result = await client.graduateStudent(selectedStudent.apiId, expected, schoolSisIdempotencyKey("sis-graduation"));
      else result = await client.readmitStudent(selectedStudent.apiId, { ...expected, target_campus_id: targetCampusId, target_academic_session_id: selectedTargetSessionId, target_academic_section_id: selectedTargetSectionId, roll_number: rollNumber || null }, schoolSisIdempotencyKey("sis-readmission"));
      onStudentChanged(result.data); setReason("");
    } catch (cause) { setError(messageFrom(cause, "Lifecycle command failed.")); }
    finally { setBusy(false); }
  };

  if (!availableActions.length) return <Restricted title="Lifecycle controls are not assigned" detail="The server did not issue promotion, transfer, withdrawal, graduation or re-admission permissions for this role." />;
  return <div className="school-sis-split">
    <section className="school-sis-card school-sis-action-list"><header><div><small>VERSION-SAFE LIFECYCLE</small><h3>Choose an authorized command</h3><p>Every command binds to the current enrollment ID/version and an exact-replay key.</p></div></header>{availableActions.map((action) => { const Icon = action.icon; return <button type="button" className={actionId === action.id ? "active" : ""} key={action.id} onClick={() => setActionId(action.id)}><Icon size={18} /><span><strong>{action.label}</strong><small>{action.permission}</small></span></button>; })}</section>
    <section className="school-sis-card school-sis-form-card"><header><div><h3>Execute {selectedAction.label.toLowerCase()}</h3><p>Server-side authorization, RLS, state checks and audit evidence remain authoritative.</p></div><PermissionBadge allowed label="Authorized" /></header><form onSubmit={execute} className="school-sis-form-grid">
      <label><span>Student</span><select value={studentId} onChange={(event) => setStudentId(event.target.value)}>{students.map((student) => <option key={student.apiId} value={student.apiId}>{student.name} · {student.studentNumber}</option>)}</select></label>
      <label><span>Effective date</span><input required type="date" value={effectiveOn} onChange={(event) => setEffectiveOn(event.target.value)} /></label>
      <label><span>Enrollment precondition</span><input readOnly value={selectedStudent?.enrollment ? `${shortId(selectedStudent.enrollment.id)} · v${selectedStudent.enrollment.version}` : "No lifecycle enrollment"} /></label>
      {selectedAction.needsTarget && <><label><span>Target campus</span><select value={targetCampusId} onChange={(event) => { setTargetCampusId(event.target.value); setTargetSessionId(""); setTargetSectionId(""); }}>{structure?.campuses.map((campus) => <option key={campus.id} value={campus.id}>{campus.name}</option>)}</select></label><label><span>Target session</span><select value={selectedTargetSessionId} onChange={(event) => setTargetSessionId(event.target.value)}><option value="">Select session</option>{sessions.map((academicSession) => <option key={academicSession.id} value={academicSession.id}>{academicSession.name}{academicSession.is_current ? " · Current" : ""}</option>)}</select></label><label><span>Target section</span><select value={selectedTargetSectionId} onChange={(event) => setTargetSectionId(event.target.value)}><option value="">Select section</option>{sections.map((section) => <option key={section.id} value={section.id}>{section.name} · {section.code}</option>)}</select></label><label><span>Roll number</span><input value={rollNumber} onChange={(event) => setRollNumber(event.target.value)} placeholder="Optional" /></label></>}
      <label className="wide"><span>Reason</span><textarea required value={reason} onChange={(event) => setReason(event.target.value)} /></label>
      {selectedAction.needsTarget && !structure && <div className="school-sis-inline-error wide">Academic structure access is required to choose a validated target campus, session and section.</div>}
      {error && <div className="school-sis-inline-error wide">{error}</div>}
      <div className="school-sis-form-actions wide"><button disabled={busy || !selectedStudent?.enrollment || !reason || (selectedAction.needsTarget && (!selectedTargetSessionId || !selectedTargetSectionId))}>{busy ? "Executing…" : `Execute ${selectedAction.label.toLowerCase()}`}</button></div>
    </form></section>
  </div>;
}

function PortalTab({ session }: { session: SchoolSession }) {
  const client = session.clients.sis;
  const allowed = hasPermission(session, "sis.portal.self");
  const [document, setDocument] = useState<SisPortalViewDocument | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");
  const load = useCallback(async () => {
    if (!allowed) return;
    setLoading(true); setError("");
    try { setDocument(await client.getPortalView()); }
    catch (cause) { setError(messageFrom(cause, "No linked student or guardian portal identity is available.")); }
    finally { setLoading(false); }
  }, [allowed, client]);
  useEffect(() => {
    if (!allowed) return;
    const timer = window.setTimeout(() => { void load(); }, 0);
    return () => window.clearTimeout(timer);
  }, [allowed, load]);
  if (!allowed) return <section className="school-sis-card"><div className="school-sis-portal-boundary"><ShieldCheck size={26} /><div><h3>Portal view is identity-scoped</h3><p>This staff session does not carry sis.portal.self. Student and guardian data is therefore not impersonated or broadened. Use the dedicated role account routes to verify a linked portal identity.</p><span><Link href="/student">Student portal</Link><Link href="/parent">Parent / Guardian portal</Link></span></div></div></section>;
  const role = document?.data.attributes.role_type;
  const students = document?.data.attributes.students.map(mapSchoolSisStudent) ?? [];
  return <section className="school-sis-card"><header><div><small>MINIMUM-DISCLOSURE PORTAL VIEW</small><h3>{role ? `${humanizeSchoolSisState(role)} identity` : "Linked portal identity"}</h3><p>Only learners authorized by the signed-in student or guardian identity are returned.</p></div><button type="button" disabled={loading} onClick={() => void load()}>{loading ? "Loading…" : "Refresh role view"}</button></header>{error && <div className="school-sis-inline-error">{error}</div>}<div className="school-sis-portal-grid">{students.map((student) => <article key={student.apiId}><span className="school-sis-person"><i>{student.initials}</i><span><strong>{student.name}</strong><small>{student.studentNumber}</small></span></span><dl><div><dt>Status</dt><dd>{humanizeSchoolSisState(student.status)}</dd></div><div><dt>Household</dt><dd>{student.household?.number ?? "—"}</dd></div><div><dt>Roll</dt><dd>{student.enrollment?.rollNumber ?? "—"}</dd></div></dl></article>)}</div>{document && students.length === 0 && <EmptyState title="No learner links returned" detail="The role identity is valid but currently has no authorized learner records." />}</section>;
}

function Metric({ label, value, detail }: { label: string; value: string | number; detail: string }) { return <article><small>{label}</small><strong>{value}</strong><span>{detail}</span></article>; }
function TabButton({ active, onClick, icon, label }: { active: boolean; onClick: () => void; icon: React.ReactNode; label: string }) { return <button type="button" className={active ? "active" : ""} onClick={onClick}>{icon}<span>{label}</span></button>; }
function Status({ value }: { value: string }) { const normalized = value.toLowerCase(); const tone = normalized.includes("active") || normalized.includes("approved") || normalized.includes("canonicalized") || normalized.includes("graduated") ? "positive" : normalized.includes("pending") || normalized.includes("review") ? "warning" : normalized.includes("rejected") || normalized.includes("withdrawn") || normalized.includes("inactive") ? "negative" : "neutral"; return <span className={`school-sis-status ${tone}`}>{humanizeSchoolSisState(value || "unknown")}</span>; }
function PermissionBadge({ allowed, label }: { allowed: boolean; label: string }) { return <span className={`school-sis-permission ${allowed ? "allowed" : "blocked"}`}>{allowed ? <CheckCircle2 size={13} /> : <CircleAlert size={13} />}{label}</span>; }
function EmptyState({ title, detail }: { title: string; detail: string }) { return <div className="school-sis-empty"><UsersRound size={22} /><strong>{title}</strong><span>{detail}</span></div>; }
function Restricted({ title, detail }: { title: string; detail: string }) { return <section className="school-sis-card school-sis-restricted"><ShieldCheck size={24} /><div><h3>{title}</h3><p>{detail}</p></div></section>; }
function QueueCard({ title, count, children }: { title: string; count: number; children: React.ReactNode }) { return <article className="school-sis-queue"><header><div><h4>{title}</h4><p>Pending server-governed cases</p></div><strong>{count}</strong></header>{count ? children : <EmptyState title="Queue clear" detail="No pending cases were returned." />}</article>; }
function hasPermission(session: SchoolSession, permission: string): boolean { return session.abilities.includes(schoolPermissionAbility(permission)); }
function shortId(value: string): string { return value.length > 12 ? `${value.slice(0, 8)}…` : value; }
function formatDateTime(value: string): string { const date = new Date(value); return Number.isNaN(date.valueOf()) ? value : date.toLocaleString(); }
function messageFrom(cause: unknown, fallback: string): string { return cause instanceof Error ? cause.message : fallback; }
