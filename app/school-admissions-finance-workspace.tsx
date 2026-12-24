"use client";

import {
  BadgeCheck,
  Banknote,
  BellRing,
  BookOpenCheck,
  CheckCircle2,
  CircleAlert,
  FileDown,
  FilePlus2,
  HandCoins,
  Landmark,
  LoaderCircle,
  ReceiptText,
  RefreshCcw,
  ShieldCheck,
  UserRoundPlus,
  UsersRound,
  WalletCards,
  Workflow,
} from "lucide-react";
import { FormEvent, useCallback, useEffect, useMemo, useState } from "react";
import type {
  AdmissionApplicationListDocument,
  AdmissionsOverviewDocument,
  FamilyAccountDetailDocument,
  FamilyAccountListDocument,
  FeePlanListDocument,
  FinanceAdjustmentViewDocument,
  FinanceOperationViewDocument,
  FinanceOverviewDocument,
  PublishFeePlanRequest,
  QueueFinanceExportRequest,
} from "../packages/api-contracts/generated/typescript/admissions-finance-client";
import type { AcademicStructureDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import { schoolPermissionAbility } from "./school-route-access";
import type { SchoolRouteId } from "./school-routes";
import type { SchoolSession } from "./school-session";
import {
  loadSchoolAdmissionsFinanceContext,
  schoolFinanceAssignmentKey,
  schoolFinanceIdempotencyKey,
  strictMajorToMinor,
  type SchoolAdmissionsFinanceWorkspaceContextDocument,
} from "./school-admissions-finance-runtime";

type WorkspaceTab = "admissions" | "plans" | "accounts" | "collections" | "adjustments" | "operations";
type WorkspaceContext = SchoolAdmissionsFinanceWorkspaceContextDocument["data"]["attributes"];
type Application = AdmissionApplicationListDocument["data"][number];
type FamilyAccount = FamilyAccountListDocument["data"][number];
type FamilyDetail = FamilyAccountDetailDocument["data"]["attributes"];
type FeePlan = FeePlanListDocument["data"][number];
type Structure = AcademicStructureDocument["data"]["attributes"];
type FinanceOverview = FinanceOverviewDocument["data"]["attributes"];
type AdmissionsOverview = AdmissionsOverviewDocument["data"]["attributes"];
type Adjustments = FinanceAdjustmentViewDocument["data"]["attributes"];
type Operations = FinanceOperationViewDocument["data"]["attributes"];

type FeeLineDraft = {
  key: string;
  feeCode: string;
  name: string;
  amount: string;
  dueOn: string;
  refundable: boolean;
  optional: boolean;
};

const applicationTransitions: Record<string, string[]> = {
  submitted: ["under_review", "withdrawn"],
  under_review: ["interview", "waitlisted", "offered", "rejected"],
  interview: ["waitlisted", "offered", "rejected"],
  waitlisted: ["offered", "rejected"],
  offered: ["accepted", "expired"],
  accepted: [],
};

export default function SchoolAdmissionsFinanceWorkspace({ session, routeId }: { session: SchoolSession; routeId: SchoolRouteId }) {
  const client = session.clients.admissionsFinance;
  const sis = session.clients.sis;
  const admissionsRead = hasPermission(session, "admissions.applications.read");
  const staffFinance = hasPermission(session, "finance.family_accounts.read");
  const portalSelf = hasPermission(session, "sis.portal.self");
  const canReadStructure = hasPermission(session, "academics.structure.read");
  const initialTab: WorkspaceTab = routeId === "admissions" ? "admissions" : "accounts";

  const [tab, setTab] = useState<WorkspaceTab>(initialTab);
  const [workspaceContext, setWorkspaceContext] = useState<WorkspaceContext | null>(null);
  const [structure, setStructure] = useState<Structure | null>(null);
  const [admissionsOverview, setAdmissionsOverview] = useState<AdmissionsOverview | null>(null);
  const [applications, setApplications] = useState<Application[]>([]);
  const [selectedApplicationId, setSelectedApplicationId] = useState("");
  const [financeOverview, setFinanceOverview] = useState<FinanceOverview | null>(null);
  const [accounts, setAccounts] = useState<FamilyAccount[]>([]);
  const [selectedAccountId, setSelectedAccountId] = useState("");
  const [familyDetail, setFamilyDetail] = useState<FamilyDetail | null>(null);
  const [feePlans, setFeePlans] = useState<FeePlan[]>([]);
  const [adjustments, setAdjustments] = useState<Adjustments | null>(null);
  const [operations, setOperations] = useState<Operations | null>(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  const loadFamilyDetail = useCallback(async (accountId: string) => {
    if (!accountId) return;
    setError("");
    try {
      const document = await client.getFamilyAccount(accountId);
      setFamilyDetail(document.data.attributes);
      setSelectedAccountId(accountId);
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load the selected family account."));
    }
  }, [client]);

  const loadWorkspace = useCallback(async () => {
    setLoading(true);
    setError("");
    try {
      let nextContext: WorkspaceContext | null = null;
      if (admissionsRead || staffFinance) {
        const document = await loadSchoolAdmissionsFinanceContext(session);
        nextContext = document.data.attributes;
        setWorkspaceContext(nextContext);
      } else {
        setWorkspaceContext(null);
      }

      const structurePromise = canReadStructure
        ? sis.getAcademicStructure().catch(() => null)
        : Promise.resolve(null);
      const admissionsPromise = admissionsRead
        ? Promise.all([client.getAdmissionsOverview(), client.getAdmissionApplications({ perPage: 100 })])
        : Promise.resolve(null);
      const financePromise = staffFinance || portalSelf
        ? Promise.all([client.getFinanceOverview(), client.getFamilyAccounts({ perPage: 100 })])
        : Promise.resolve(null);

      const [structureDocument, admissionsDocuments, financeDocuments] = await Promise.all([
        structurePromise,
        admissionsPromise,
        financePromise,
      ]);

      if (structureDocument) setStructure(structureDocument.data.attributes);
      if (admissionsDocuments) {
        const [overviewDocument, listDocument] = admissionsDocuments;
        setAdmissionsOverview(overviewDocument.data.attributes);
        setApplications(listDocument.data);
        setSelectedApplicationId((current) => listDocument.data.some((item) => item.id === current) ? current : (listDocument.data[0]?.id ?? ""));
      }

      if (financeDocuments) {
        const [overviewDocument, listDocument] = financeDocuments;
        setFinanceOverview(overviewDocument.data.attributes);
        setAccounts(listDocument.data);
        const accountId = listDocument.data.some((item) => item.id === selectedAccountId)
          ? selectedAccountId
          : (listDocument.data[0]?.id ?? "");
        setSelectedAccountId(accountId);
        if (accountId) {
          const detailDocument = await client.getFamilyAccount(accountId);
          setFamilyDetail(detailDocument.data.attributes);
        } else {
          setFamilyDetail(null);
        }
      }

      if (staffFinance && nextContext) {
        const [plansDocument, adjustmentsDocument, operationsDocument] = await Promise.all([
          nextContext.capabilities.read_fee_plans ? client.getFeePlans({ perPage: 100 }) : Promise.resolve(null),
          nextContext.capabilities.read_adjustments ? client.getFinanceAdjustments() : Promise.resolve(null),
          nextContext.capabilities.read_operations ? client.getFinanceOperations() : Promise.resolve(null),
        ]);
        setFeePlans(plansDocument?.data ?? []);
        setAdjustments(adjustmentsDocument?.data.attributes ?? null);
        setOperations(operationsDocument?.data.attributes ?? null);
      } else {
        setFeePlans([]);
        setAdjustments(null);
        setOperations(null);
      }
    } catch (cause) {
      setError(messageFrom(cause, "Unable to load admissions and finance operations."));
    } finally {
      setLoading(false);
    }
  }, [admissionsRead, canReadStructure, client, portalSelf, selectedAccountId, session, sis, staffFinance]);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      setTab(initialTab);
      void loadWorkspace();
    }, 0);
    return () => window.clearTimeout(timer);
  }, [initialTab, loadWorkspace]);

  const availableTabs = useMemo<WorkspaceTab[]>(() => {
    const next: WorkspaceTab[] = [];
    if (admissionsRead) next.push("admissions");
    if (staffFinance && workspaceContext?.capabilities.read_fee_plans) next.push("plans");
    if (staffFinance || portalSelf) next.push("accounts");
    if (staffFinance && (workspaceContext?.capabilities.post_invoice || workspaceContext?.capabilities.collect_payment || workspaceContext?.capabilities.queue_receipt)) next.push("collections");
    if (staffFinance && workspaceContext?.capabilities.read_adjustments) next.push("adjustments");
    if (staffFinance && workspaceContext?.capabilities.read_operations) next.push("operations");
    return next;
  }, [admissionsRead, portalSelf, staffFinance, workspaceContext]);

  const selectedApplication = applications.find((item) => item.id === selectedApplicationId) ?? applications[0] ?? null;
  const selectedAccount = accounts.find((item) => item.id === selectedAccountId) ?? accounts[0] ?? null;
  const contextName = workspaceContext?.academic_session.name ?? session.academicSessionId.slice(0, 8);
  const portalOnly = portalSelf && !staffFinance;

  return <div className="school-finance-workspace">
    <section className="school-finance-hero">
      <div><small>{portalOnly ? "FAMILY FINANCE · MINIMUM DISCLOSURE" : "LIVE ADMISSIONS & FINANCE"}</small><h2>{portalOnly ? "Your authorized family account" : "Admissions pipeline, family ledger and governed financial operations"}</h2><p>{portalOnly ? "This portal session receives only family accounts linked to the signed-in student or guardian identity." : "The canonical School session supplies the tenant, institution, campus, academic session, token and permissions. Numbering references are resolved server-side; this workspace never asks staff to paste internal UUIDs."}</p></div>
      <div className="school-finance-context"><span>Academic session</span><strong>{contextName}</strong><small>{portalOnly ? "Identity-scoped finance" : "Server-owned numbering · integer minor units"}</small></div>
    </section>

    <section className="school-finance-metrics">
      {routeId === "admissions" ? <>
        <Metric label="Applications" value={admissionsOverview?.total ?? applications.length} detail={`${admissionsOverview?.submitted_last_7_days ?? 0} submitted in 7 days`} />
        <Metric label="Decision ready" value={admissionsOverview?.decision_ready ?? "—"} detail="review, interview, waitlist or offer" />
        <Metric label="Accepted" value={admissionsOverview?.status_counts.accepted ?? 0} detail="awaiting atomic enrollment conversion" />
        <Metric label="Current context" value={workspaceContext?.admission_campaigns.length ?? 0} detail="active admission campaigns" />
      </> : <>
        <Metric label="Open receivable" value={financeOverview ? money(financeOverview.open_minor, "PKR") : "—"} detail={`${financeOverview?.overdue_documents ?? 0} overdue documents`} />
        <Metric label="Collected" value={financeOverview ? money(financeOverview.collected_minor, "PKR") : "—"} detail={`${financeOverview?.invoices ?? 0} finance documents`} />
        <Metric label="Family accounts" value={financeOverview?.family_accounts ?? accounts.length} detail={portalOnly ? "linked to this identity" : "authorized institution scope"} />
        <Metric label="Adjustments" value={portalOnly ? "Withheld" : (financeOverview?.pending_adjustments ?? "—")} detail={portalOnly ? "staff workflow not exposed" : "pending concession + refund decisions"} />
      </>}
    </section>

    <nav className="school-finance-tabs" aria-label="Admissions and finance sections">
      {availableTabs.map((item) => <button type="button" className={tab === item ? "active" : ""} key={item} onClick={() => setTab(item)}>{tabIcon(item)}<span>{tabLabel(item)}</span></button>)}
      <button className="refresh" type="button" disabled={loading} onClick={() => void loadWorkspace()}>{loading ? <LoaderCircle className="spin" size={15} /> : <RefreshCcw size={15} />} Refresh</button>
    </nav>

    {error && <div className="school-finance-error"><CircleAlert size={17} /><span>{error}</span></div>}

    {tab === "admissions" && <AdmissionsTab session={session} overview={admissionsOverview} applications={applications} selected={selectedApplication} setSelected={setSelectedApplicationId} context={workspaceContext} structure={structure} loading={loading} onRefresh={loadWorkspace} />}
    {tab === "plans" && <FeePlansTab session={session} plans={feePlans} accounts={accounts} context={workspaceContext} structure={structure} onRefresh={loadWorkspace} />}
    {tab === "accounts" && <AccountsTab accounts={accounts} selected={selectedAccount} detail={familyDetail} portalOnly={portalOnly} loading={loading} onSelect={loadFamilyDetail} />}
    {tab === "collections" && <CollectionsTab session={session} detail={familyDetail} context={workspaceContext} onRefresh={loadWorkspace} />}
    {tab === "adjustments" && <AdjustmentsTab session={session} adjustments={adjustments} context={workspaceContext} onRefresh={loadWorkspace} />}
    {tab === "operations" && <OperationsTab session={session} operations={operations} context={workspaceContext} onRefresh={loadWorkspace} />}
  </div>;
}

function AdmissionsTab({ session, overview, applications, selected, setSelected, context, structure, loading, onRefresh }: {
  session: SchoolSession;
  overview: AdmissionsOverview | null;
  applications: Application[];
  selected: Application | null;
  setSelected: (id: string) => void;
  context: WorkspaceContext | null;
  structure: Structure | null;
  loading: boolean;
  onRefresh: () => Promise<void>;
}) {
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("all");
  const filtered = useMemo(() => applications.filter((item) => {
    const attributes = item.attributes;
    const haystack = `${attributes.application_number} ${attributes.applicant_name} ${attributes.guardian_name} ${attributes.class_name ?? ""}`.toLowerCase();
    return haystack.includes(query.toLowerCase()) && (status === "all" || attributes.status === status);
  }), [applications, query, status]);
  const capabilities = context?.capabilities;

  return <div className="school-finance-stack">
    <div className="school-finance-two-column">
      <WorkspaceCard>
        <header className="school-finance-card-head"><div><small>ADMISSION PIPELINE</small><h3>Applications and decision evidence</h3><p>Accepted applications never jump directly to enrolled; enrollment is a separate atomic conversion.</p></div><PermissionBadge allowed={Boolean(capabilities?.decide_application)} label="Decision authority" /></header>
        <div className="school-finance-filters"><label><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search application, learner or guardian" /></label><select value={status} onChange={(event) => setStatus(event.target.value)}><option value="all">All states</option>{Object.keys(overview?.status_counts ?? {}).map((item) => <option key={item} value={item}>{humanize(item)}</option>)}</select></div>
        <div className="school-finance-table-wrap"><table><thead><tr><th>Application</th><th>Class</th><th>Documents</th><th>Score</th><th>Status</th></tr></thead><tbody>{filtered.map((item) => { const attributes = item.attributes; const verified = attributes.document_checklist.filter((check) => check.status === "verified").length; return <tr className={selected?.id === item.id ? "selected" : ""} key={item.id}><td><button className="school-finance-row-button" type="button" onClick={() => setSelected(item.id)}><strong>{attributes.applicant_name}</strong><small>{attributes.application_number} · {attributes.guardian_name}</small></button></td><td>{attributes.class_name ?? "Unassigned"}</td><td>{attributes.document_checklist.length ? `${verified}/${attributes.document_checklist.length}` : "—"}</td><td>{attributes.score_basis_points === null ? "—" : `${(attributes.score_basis_points / 100).toFixed(1)}%`}</td><td><Status value={attributes.status} /></td></tr>; })}</tbody></table>{!loading && filtered.length === 0 && <EmptyState title="No applications returned" detail="The live admissions API returned no applications for this filter." />}</div>
      </WorkspaceCard>
      <ApplicationEvidenceCard application={selected} />
    </div>

    <div className="school-finance-two-column">
      <NewApplicationForm session={session} context={context} structure={structure} onRefresh={onRefresh} />
      <ApplicationDecisionPanel session={session} application={selected} context={context} structure={structure} onRefresh={onRefresh} />
    </div>
  </div>;
}

function ApplicationEvidenceCard({ application }: { application: Application | null }) {
  if (!application) return <WorkspaceCard><EmptyState title="No application selected" detail="Choose an application to inspect its immutable transition history." /></WorkspaceCard>;
  const attributes = application.attributes;
  return <WorkspaceCard className="school-finance-detail-card"><header className="school-finance-card-head"><div><small>APPLICATION EVIDENCE</small><h3>{attributes.applicant_name}</h3><p>{attributes.application_number} · {humanize(attributes.source)}</p></div><Status value={attributes.status} /></header><dl><div><dt>Guardian</dt><dd>{attributes.guardian_name}</dd></div><div><dt>Date of birth</dt><dd>{attributes.date_of_birth ?? "—"}</dd></div><div><dt>Class</dt><dd>{attributes.class_name ?? "Not assigned"}</dd></div><div><dt>Submitted</dt><dd>{formatDateTime(attributes.submitted_at)}</dd></div></dl><div className="school-finance-timeline"><strong>State history</strong>{attributes.events.length ? attributes.events.map((event) => <span key={event.id}><CheckCircle2 size={14} /><span><b>{humanize(event.to_status)}</b><small>{event.reason ?? formatDateTime(event.occurred_at)}</small></span></span>) : <p>No transition events were returned.</p>}</div></WorkspaceCard>;
}

function NewApplicationForm({ session, context, structure, onRefresh }: { session: SchoolSession; context: WorkspaceContext | null; structure: Structure | null; onRefresh: () => Promise<void> }) {
  const client = session.clients.admissionsFinance;
  const canSubmit = Boolean(context?.capabilities.submit_application);
  const sequence = context?.number_sequences.ADMISSION_APPLICATION;
  const [campaignId, setCampaignId] = useState("");
  const [programId, setProgramId] = useState("");
  const [classId, setClassId] = useState("");
  const [applicantName, setApplicantName] = useState("");
  const [dateOfBirth, setDateOfBirth] = useState("");
  const [guardianName, setGuardianName] = useState("");
  const [guardianEmail, setGuardianEmail] = useState("");
  const [guardianPhone, setGuardianPhone] = useState("");
  const [source, setSource] = useState<"online" | "walk_in" | "referral" | "campaign" | "import">("walk_in");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const program = structure?.programs.find((item) => item.id === programId);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!canSubmit || !sequence || !context) return;
    setBusy(true); setMessage("");
    try {
      await client.submitAdmissionApplication({
        ...(campaignId ? { admission_campaign_id: campaignId } : {}),
        ...(programId ? { academic_program_id: programId } : {}),
        ...(classId ? { academic_class_id: classId } : {}),
        number_sequence_id: sequence.id,
        period_key: context.academic_session.code,
        applicant_name: applicantName,
        date_of_birth: dateOfBirth,
        guardian_name: guardianName,
        ...(guardianEmail ? { guardian_email: guardianEmail } : {}),
        guardian_phone: guardianPhone,
        source,
      }, schoolFinanceIdempotencyKey("admission-submit"));
      setMessage("Application submitted with a server-owned application number.");
      setApplicantName(""); setDateOfBirth(""); setGuardianName(""); setGuardianEmail(""); setGuardianPhone("");
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to submit the application.")); }
    finally { setBusy(false); }
  };

  return <WorkspaceCard><header className="school-finance-card-head"><div><small>NEW APPLICATION</small><h3>Register an applicant</h3><p>Application numbers are allocated by the server from the active institution sequence.</p></div><PermissionBadge allowed={canSubmit} label="Create" /></header>{canSubmit && !sequence && <Boundary title="Numbering configuration required" detail="No active ADMISSION_APPLICATION sequence was returned for this institution. The form is fail-closed instead of asking for a sequence UUID." />}{!canSubmit ? <Boundary title="Application creation is not assigned" detail="The signed-in role does not carry admissions.applications.create." /> : <form className="school-finance-form-grid" onSubmit={submit}>
    <label><span>Campaign</span><select value={campaignId} onChange={(event) => setCampaignId(event.target.value)}><option value="">No campaign</option>{context?.admission_campaigns.map((item) => <option key={item.id} value={item.id}>{item.name} · {item.code}</option>)}</select></label>
    <label><span>Source</span><select value={source} onChange={(event) => setSource(event.target.value as typeof source)}><option value="walk_in">Walk in</option><option value="online">Online</option><option value="referral">Referral</option><option value="campaign">Campaign</option><option value="import">Import</option></select></label>
    {structure && <><label><span>Program</span><select value={programId} onChange={(event) => { setProgramId(event.target.value); setClassId(""); }}><option value="">Unassigned</option>{structure.programs.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label><label><span>Class</span><select value={classId} onChange={(event) => setClassId(event.target.value)}><option value="">Unassigned</option>{program?.classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label></>}
    <label><span>Applicant name</span><input required value={applicantName} onChange={(event) => setApplicantName(event.target.value)} /></label>
    <label><span>Date of birth</span><input required type="date" value={dateOfBirth} onChange={(event) => setDateOfBirth(event.target.value)} /></label>
    <label><span>Guardian name</span><input required value={guardianName} onChange={(event) => setGuardianName(event.target.value)} /></label>
    <label><span>Guardian phone</span><input required value={guardianPhone} onChange={(event) => setGuardianPhone(event.target.value)} /></label>
    <label className="wide"><span>Guardian email</span><input type="email" value={guardianEmail} onChange={(event) => setGuardianEmail(event.target.value)} /></label>
    {message && <div className="school-finance-result wide">{message}</div>}
    <div className="school-finance-actions wide"><button disabled={busy || !sequence || !applicantName || !dateOfBirth || !guardianName || !guardianPhone}>{busy ? "Submitting…" : "Submit application"}</button></div>
  </form>}</WorkspaceCard>;
}

function ApplicationDecisionPanel({ session, application, context, structure, onRefresh }: { session: SchoolSession; application: Application | null; context: WorkspaceContext | null; structure: Structure | null; onRefresh: () => Promise<void> }) {
  if (!application) return <WorkspaceCard><EmptyState title="No decision target" detail="Select an application to open transition or conversion controls." /></WorkspaceCard>;
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>MAKER-CHECKER DECISION</small><h3>{application.attributes.application_number}</h3><p>State transitions and accepted-to-enrolled conversion remain separate server commands.</p></div><Status value={application.attributes.status} /></header><ApplicationTransitionForm key={`transition-${application.id}-${application.attributes.status}`} session={session} application={application} context={context} onRefresh={onRefresh} />{application.attributes.status === "accepted" && <AdmissionConversionForm key={`conversion-${application.id}`} session={session} application={application} context={context} structure={structure} onRefresh={onRefresh} />}</WorkspaceCard>;
}

function ApplicationTransitionForm({ session, application, context, onRefresh }: { session: SchoolSession; application: Application; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const allowed = Boolean(context?.capabilities.decide_application);
  const transitions = applicationTransitions[application.attributes.status] ?? [];
  const [target, setTarget] = useState(transitions[0] ?? "");
  const [score, setScore] = useState(application.attributes.score_basis_points?.toString() ?? "");
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed || !target) return;
    setBusy(true); setMessage("");
    try {
      await session.clients.admissionsFinance.transitionAdmissionApplication(application.id, {
        status: target as "under_review" | "interview" | "waitlisted" | "offered" | "rejected" | "accepted" | "expired" | "withdrawn",
        ...(score ? { score_basis_points: Number(score) } : {}),
        ...(reason ? { reason } : {}),
      });
      setMessage(`Application moved to ${humanize(target)}.`);
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to record the admissions decision.")); }
    finally { setBusy(false); }
  };
  if (!allowed) return <Boundary title="Decision permission required" detail="The current role can read applications but cannot decide them." />;
  if (!transitions.length) return application.attributes.status === "accepted" ? <div className="school-finance-boundary"><BadgeCheck size={18} /><span><strong>Accepted</strong><small>Use the atomic enrollment conversion below. Direct accepted → enrolled transitions are intentionally unavailable.</small></span></div> : <Boundary title="No next transition" detail="This application is in a terminal state for the generic decision workflow." />;
  return <form className="school-finance-inline-form" onSubmit={submit}><label><span>Next state</span><select value={target} onChange={(event) => setTarget(event.target.value)}>{transitions.map((item) => <option key={item} value={item}>{humanize(item)}</option>)}</select></label><label><span>Score (basis points)</span><input inputMode="numeric" min="0" max="10000" type="number" value={score} onChange={(event) => setScore(event.target.value)} /></label><label className="wide"><span>Decision reason</span><input value={reason} onChange={(event) => setReason(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<button disabled={busy || !target}>{busy ? "Recording…" : "Record transition"}</button></form>;
}

function AdmissionConversionForm({ session, application, context, structure, onRefresh }: { session: SchoolSession; application: Application; context: WorkspaceContext | null; structure: Structure | null; onRefresh: () => Promise<void> }) {
  const names = splitName(application.attributes.applicant_name);
  const guardianNames = splitName(application.attributes.guardian_name);
  const [givenName, setGivenName] = useState(names.given);
  const [familyName, setFamilyName] = useState(names.family);
  const [guardianGiven, setGuardianGiven] = useState(guardianNames.given);
  const [guardianFamily, setGuardianFamily] = useState(guardianNames.family);
  const [relationship, setRelationship] = useState("guardian");
  const [sectionId, setSectionId] = useState("");
  const [admittedOn, setAdmittedOn] = useState(todayInput());
  const [rollNumber, setRollNumber] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const sections = structure?.programs.flatMap((program) => program.classes.flatMap((academicClass) => academicClass.sections.map((section) => ({ ...section, className: academicClass.name })))).filter((section) => section.campus_id === session.campusId) ?? [];
  const sequences = context?.number_sequences;
  const sequenceReady = Boolean(sequences?.STUDENT && sequences?.HOUSEHOLD && sequences?.FAMILY_ACCOUNT);
  const allowed = Boolean(context?.capabilities.convert_application);

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed || !context || !sequences?.STUDENT || !sequences.HOUSEHOLD || !sequences.FAMILY_ACCOUNT || !sectionId) return;
    setBusy(true); setMessage("");
    try {
      await session.clients.admissionsFinance.convertAcceptedAdmission(application.id, {
        student_number_sequence_id: sequences.STUDENT.id,
        household_number_sequence_id: sequences.HOUSEHOLD.id,
        family_account_number_sequence_id: sequences.FAMILY_ACCOUNT.id,
        period_key: context.academic_session.code,
        student_given_name: givenName,
        ...(familyName ? { student_family_name: familyName } : {}),
        guardian_given_name: guardianGiven,
        ...(guardianFamily ? { guardian_family_name: guardianFamily } : {}),
        guardian_relationship: relationship,
        guardian_financial_responsibility: true,
        guardian_can_pick_up: true,
        academic_section_id: sectionId,
        admitted_on: admittedOn,
        ...(rollNumber ? { roll_number: rollNumber } : {}),
      }, schoolFinanceIdempotencyKey("admission-conversion"));
      setMessage("Accepted application converted atomically to household, guardian, student, enrollment and family account records.");
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to convert the accepted application.")); }
    finally { setBusy(false); }
  };

  if (!allowed) return <Boundary title="Atomic conversion authority required" detail="Conversion requires admissions decision, SIS enrollment and family-account management permissions together." />;
  if (!sequenceReady) return <Boundary title="Enrollment numbering is not ready" detail="Active STUDENT, HOUSEHOLD and FAMILY_ACCOUNT tenant sequences are required. Internal sequence UUIDs are intentionally not entered by staff." />;
  if (!structure) return <Boundary title="Academic structure access required" detail="A live section must be selected from the current campus; the workspace will not accept a pasted section UUID." />;
  return <form className="school-finance-form-grid school-finance-conversion" onSubmit={submit}><div className="school-finance-form-title wide"><strong>Accepted → enrolled conversion</strong><span>Server-owned numbers · exact replay key · one transaction</span></div><label><span>Student given name</span><input required value={givenName} onChange={(event) => setGivenName(event.target.value)} /></label><label><span>Student family name</span><input value={familyName} onChange={(event) => setFamilyName(event.target.value)} /></label><label><span>Guardian given name</span><input required value={guardianGiven} onChange={(event) => setGuardianGiven(event.target.value)} /></label><label><span>Guardian family name</span><input value={guardianFamily} onChange={(event) => setGuardianFamily(event.target.value)} /></label><label><span>Relationship</span><input required value={relationship} onChange={(event) => setRelationship(event.target.value)} /></label><label><span>Academic section</span><select required value={sectionId} onChange={(event) => setSectionId(event.target.value)}><option value="">Select live section</option>{sections.map((item) => <option key={item.id} value={item.id}>{item.className} · {item.name} ({item.code})</option>)}</select></label><label><span>Admitted on</span><input required type="date" value={admittedOn} onChange={(event) => setAdmittedOn(event.target.value)} /></label><label><span>Roll number</span><input value={rollNumber} onChange={(event) => setRollNumber(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<div className="school-finance-actions wide"><button disabled={busy || !sectionId || !givenName || !guardianGiven}>{busy ? "Converting…" : "Convert accepted application"}</button></div></form>;
}

function FeePlansTab({ session, plans, accounts, context, structure, onRefresh }: { session: SchoolSession; plans: FeePlan[]; accounts: FamilyAccount[]; context: WorkspaceContext | null; structure: Structure | null; onRefresh: () => Promise<void> }) {
  return <div className="school-finance-stack"><WorkspaceCard><header className="school-finance-card-head"><div><small>FEE PLAN CONTROL</small><h3>Versioned plan library</h3><p>Draft preparation and publication use the same exact payload; independent publisher enforcement remains server-side.</p></div><PermissionBadge allowed={Boolean(context?.capabilities.publish_fee_plan)} label="Plan authority" /></header><div className="school-finance-table-wrap"><table><thead><tr><th>Plan</th><th>Frequency</th><th>Lines</th><th>Assigned</th><th>Status</th><th>Checker action</th></tr></thead><tbody>{plans.map((plan) => <tr key={plan.id}><td><strong>{plan.attributes.name}</strong><small>{plan.attributes.code} · v{plan.attributes.version}</small></td><td>{humanize(plan.attributes.billing_frequency)}</td><td>{plan.attributes.lines.length}</td><td>{plan.attributes.assignment_count}</td><td><Status value={plan.attributes.status} /></td><td>{plan.attributes.status === "draft" && context?.capabilities.publish_fee_plan ? <button className="mini" type="button" onClick={() => void publishExistingPlan(session, plan, onRefresh)}>Publish exact draft</button> : "—"}</td></tr>)}</tbody></table>{plans.length === 0 && <EmptyState title="No fee plans returned" detail="Create a versioned fee plan when the role has publishing authority." />}</div></WorkspaceCard><div className="school-finance-two-column"><StageFeePlanForm session={session} context={context} structure={structure} onRefresh={onRefresh} /><AssignFeePlanForm session={session} plans={plans} accounts={accounts} context={context} onRefresh={onRefresh} /></div></div>;
}

function StageFeePlanForm({ session, context, structure, onRefresh }: { session: SchoolSession; context: WorkspaceContext | null; structure: Structure | null; onRefresh: () => Promise<void> }) {
  const allowed = Boolean(context?.capabilities.publish_fee_plan);
  const [name, setName] = useState("");
  const [code, setCode] = useState("");
  const [currency, setCurrency] = useState("PKR");
  const [frequency, setFrequency] = useState<PublishFeePlanRequest["billing_frequency"]>("monthly");
  const [version, setVersion] = useState("1");
  const [classId, setClassId] = useState("");
  const [lines, setLines] = useState<FeeLineDraft[]>([newFeeLine()]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const classes = structure?.programs.flatMap((program) => program.classes) ?? [];
  const updateLine = (key: string, patch: Partial<FeeLineDraft>) => setLines((current) => current.map((line) => line.key === key ? { ...line, ...patch } : line));

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed) return;
    setBusy(true); setMessage("");
    try {
      const body: PublishFeePlanRequest = {
        operation: "stage",
        ...(classId ? { academic_class_id: classId } : {}),
        name,
        code,
        currency,
        billing_frequency: frequency,
        version: Number(version),
        lines: lines.map((line) => ({ fee_code: line.feeCode, name: line.name, amount_minor: strictMajorToMinor(line.amount), ...(line.dueOn ? { due_on: line.dueOn } : {}), refundable: line.refundable, optional: line.optional })),
      };
      await session.clients.admissionsFinance.publishFeePlan(body);
      setMessage("Draft fee-plan version staged for an independent publisher.");
      setName(""); setCode(""); setLines([newFeeLine()]);
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to stage the fee plan.")); }
    finally { setBusy(false); }
  };

  if (!allowed) return <WorkspaceCard><Boundary title="Fee-plan publishing authority required" detail="This role can read plans but cannot stage or publish plan versions." /></WorkspaceCard>;
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>MAKER PREPARATION</small><h3>Stage fee plan</h3><p>Enter money in major units; the browser converts it exactly to integer minor units before transport.</p></div></header><form className="school-finance-form-grid" onSubmit={submit}><label><span>Plan name</span><input required value={name} onChange={(event) => setName(event.target.value)} /></label><label><span>Code</span><input required value={code} onChange={(event) => setCode(event.target.value.toUpperCase())} /></label><label><span>Currency</span><input required maxLength={3} value={currency} onChange={(event) => setCurrency(event.target.value.toUpperCase())} /></label><label><span>Billing frequency</span><select value={frequency} onChange={(event) => setFrequency(event.target.value as typeof frequency)}><option value="monthly">Monthly</option><option value="term">Term</option><option value="annual">Annual</option><option value="one_time">One time</option><option value="custom">Custom</option></select></label><label><span>Version</span><input min="1" type="number" value={version} onChange={(event) => setVersion(event.target.value)} /></label>{classes.length > 0 && <label><span>Academic class</span><select value={classId} onChange={(event) => setClassId(event.target.value)}><option value="">Institution-wide</option>{classes.map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label>}<div className="school-finance-lines wide">{lines.map((line, index) => <div key={line.key}><label><span>Fee code</span><input required value={line.feeCode} onChange={(event) => updateLine(line.key, { feeCode: event.target.value.toUpperCase() })} /></label><label><span>Line name</span><input required value={line.name} onChange={(event) => updateLine(line.key, { name: event.target.value })} /></label><label><span>Amount ({currency})</span><input required inputMode="decimal" value={line.amount} onChange={(event) => updateLine(line.key, { amount: event.target.value })} /></label><label><span>Due on</span><input type="date" value={line.dueOn} onChange={(event) => updateLine(line.key, { dueOn: event.target.value })} /></label><label className="check"><input type="checkbox" checked={line.refundable} onChange={(event) => updateLine(line.key, { refundable: event.target.checked })} /><span>Refundable</span></label><label className="check"><input type="checkbox" checked={line.optional} onChange={(event) => updateLine(line.key, { optional: event.target.checked })} /><span>Optional</span></label>{lines.length > 1 && <button className="mini danger" type="button" onClick={() => setLines((current) => current.filter((item) => item.key !== line.key))}>Remove line {index + 1}</button>}</div>)}</div><button className="secondary wide" type="button" onClick={() => setLines((current) => [...current, newFeeLine()])}><FilePlus2 size={15} /> Add fee line</button>{message && <div className="school-finance-result wide">{message}</div>}<div className="school-finance-actions wide"><button disabled={busy || !name || !code || lines.some((line) => !line.feeCode || !line.name || !line.amount)}>{busy ? "Staging…" : "Stage plan version"}</button></div></form></WorkspaceCard>;
}

function AssignFeePlanForm({ session, plans, accounts, context, onRefresh }: { session: SchoolSession; plans: FeePlan[]; accounts: FamilyAccount[]; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const allowed = Boolean(context?.capabilities.assign_fee_plan);
  const published = plans.filter((plan) => plan.attributes.status === "published");
  const [planId, setPlanId] = useState("");
  const [accountId, setAccountId] = useState("");
  const [studentId, setStudentId] = useState("");
  const [startsOn, setStartsOn] = useState(todayInput());
  const [endsOn, setEndsOn] = useState("");
  const [nextDueOn, setNextDueOn] = useState("");
  const [policy, setPolicy] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const activeAccountId = accountId || accounts[0]?.id || "";
  const account = accounts.find((item) => item.id === activeAccountId);
  const activePlanId = planId || published[0]?.id || "";

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed || !activePlanId || !activeAccountId) return;
    setBusy(true); setMessage("");
    try {
      await session.clients.admissionsFinance.assignFeePlan(activePlanId, {
        family_account_id: activeAccountId,
        ...(studentId ? { student_id: studentId } : {}),
        assignment_key: schoolFinanceAssignmentKey("fee-plan-assignment"),
        assigned_on: todayInput(), starts_on: startsOn,
        ...(endsOn ? { ends_on: endsOn } : {}),
        ...(nextDueOn ? { next_due_on: nextDueOn } : {}),
        ...(policy ? { policy_reference: policy } : {}),
      });
      setMessage("Published fee plan assigned to the selected family scope.");
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to assign the fee plan.")); }
    finally { setBusy(false); }
  };
  if (!allowed) return <WorkspaceCard><Boundary title="Fee assignment permission required" detail="Published plans remain visible, but assignment is withheld from this role." /></WorkspaceCard>;
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>PUBLISHED PLAN ASSIGNMENT</small><h3>Assign fee policy</h3><p>Assignment keys are generated per command and the server validates the published plan and family scope.</p></div></header>{published.length === 0 || accounts.length === 0 ? <EmptyState title="Assignment prerequisites missing" detail="At least one published fee plan and one family account are required." /> : <form className="school-finance-form-grid" onSubmit={submit}><label><span>Fee plan</span><select value={activePlanId} onChange={(event) => setPlanId(event.target.value)}>{published.map((item) => <option key={item.id} value={item.id}>{item.attributes.name} · v{item.attributes.version}</option>)}</select></label><label><span>Family account</span><select value={activeAccountId} onChange={(event) => { setAccountId(event.target.value); setStudentId(""); }}>{accounts.map((item) => <option key={item.id} value={item.id}>{item.attributes.display_name ?? item.attributes.account_number}</option>)}</select></label><label><span>Student scope</span><select value={studentId} onChange={(event) => setStudentId(event.target.value)}><option value="">Whole family</option>{account?.attributes.students.map((student) => <option key={student.id} value={student.id}>{student.name} · {student.student_number}</option>)}</select></label><label><span>Starts on</span><input required type="date" value={startsOn} onChange={(event) => setStartsOn(event.target.value)} /></label><label><span>Ends on</span><input type="date" value={endsOn} onChange={(event) => setEndsOn(event.target.value)} /></label><label><span>Next due on</span><input type="date" value={nextDueOn} onChange={(event) => setNextDueOn(event.target.value)} /></label><label className="wide"><span>Policy reference</span><input value={policy} onChange={(event) => setPolicy(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<div className="school-finance-actions wide"><button disabled={busy}>{busy ? "Assigning…" : "Assign published plan"}</button></div></form>}</WorkspaceCard>;
}

function AccountsTab({ accounts, selected, detail, portalOnly, loading, onSelect }: { accounts: FamilyAccount[]; selected: FamilyAccount | null; detail: FamilyDetail | null; portalOnly: boolean; loading: boolean; onSelect: (id: string) => Promise<void> }) {
  return <div className="school-finance-two-column"><WorkspaceCard><header className="school-finance-card-head"><div><small>{portalOnly ? "AUTHORIZED FAMILY ACCOUNT" : "FAMILY ACCOUNT REGISTER"}</small><h3>Receivable position</h3><p>{portalOnly ? "Only accounts linked to this signed-in identity are returned." : "Family-level billing consolidates siblings without merging learner identity."}</p></div><PermissionBadge allowed label={portalOnly ? "Identity scoped" : "Institution scope"} /></header><div className="school-finance-table-wrap"><table><thead><tr><th>Family</th><th>Students</th><th>Billed</th><th>Open</th><th>Overdue</th></tr></thead><tbody>{accounts.map((item) => <tr className={selected?.id === item.id ? "selected" : ""} key={item.id}><td><button className="school-finance-row-button" type="button" onClick={() => void onSelect(item.id)}><strong>{item.attributes.display_name ?? item.attributes.account_number}</strong><small>{item.attributes.account_number}</small></button></td><td>{item.attributes.students.map((student) => student.name).join(" · ") || "—"}</td><td>{money(item.attributes.billed_minor, item.attributes.currency)}</td><td>{money(item.attributes.open_minor, item.attributes.currency)}</td><td>{item.attributes.overdue_count}</td></tr>)}</tbody></table>{!loading && accounts.length === 0 && <EmptyState title="No family accounts returned" detail="No family account is available inside the authorized identity or institution scope." />}</div></WorkspaceCard><FamilyLedgerCard detail={detail} /></div>;
}

function FamilyLedgerCard({ detail }: { detail: FamilyDetail | null }) {
  if (!detail) return <WorkspaceCard><EmptyState title="No family ledger selected" detail="Choose an authorized family account." /></WorkspaceCard>;
  return <WorkspaceCard className="school-finance-detail-card"><header className="school-finance-card-head"><div><small>IMMUTABLE FAMILY LEDGER</small><h3>{detail.display_name ?? detail.account_number}</h3><p>{detail.account_number} · {detail.currency} · {humanize(detail.role_scope)}</p></div><Status value={detail.status} /></header><div className="school-finance-account-summary"><span><small>Documents</small><strong>{detail.documents.length}</strong></span><span><small>Payments</small><strong>{detail.payments.length}</strong></span><span><small>Open</small><strong>{money(detail.open_minor, detail.currency)}</strong></span></div><h4>Documents</h4><div className="school-finance-compact-list">{detail.documents.slice(0, 12).map((item) => <article key={item.id}><span><strong>{item.document_number}</strong><small>{item.issued_on} · due {item.due_on}</small></span><span><b>{money(item.total_minor, item.currency)}</b><small>{money(item.open_minor, item.currency)} open</small></span><Status value={item.status} /></article>)}</div><h4>Payments</h4><div className="school-finance-compact-list">{detail.payments.slice(0, 10).map((item) => <article key={item.id}><span><strong>{item.receipt_number}</strong><small>{humanize(item.channel)} · {formatDateTime(item.received_at)}</small></span><span><b>{money(item.amount_minor, item.currency)}</b><small>{money(item.unallocated_minor, item.currency)} unallocated</small></span><Status value={item.status} /></article>)}</div><h4>Ledger evidence</h4><div className="school-finance-ledger">{detail.ledger_entries.slice(0, 20).map((entry) => <div key={entry.id}><span><strong>{entry.entry_number}</strong><small>{entry.description}</small></span><em>{entry.debit_minor ? `DR ${money(entry.debit_minor, entry.currency)}` : `CR ${money(entry.credit_minor, entry.currency)}`}</em></div>)}</div></WorkspaceCard>;
}

function CollectionsTab({ session, detail, context, onRefresh }: { session: SchoolSession; detail: FamilyDetail | null; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  return <div className="school-finance-stack">{!detail ? <WorkspaceCard><EmptyState title="Select a family account first" detail="Open the Family Ledger tab and choose the account that should receive the invoice or payment." /></WorkspaceCard> : <><div className="school-finance-two-column"><InvoiceForm session={session} detail={detail} context={context} onRefresh={onRefresh} /><PaymentForm session={session} detail={detail} context={context} onRefresh={onRefresh} /></div><WorkspaceCard><header className="school-finance-card-head"><div><small>RECEIPT GENERATION</small><h3>Posted payments</h3><p>Receipt rendering is an audited asynchronous job; payment truth remains in the posted ledger.</p></div><PermissionBadge allowed={Boolean(context?.capabilities.queue_receipt)} label="Receipt jobs" /></header><div className="school-finance-compact-list">{detail.payments.map((payment) => <article key={payment.id}><span><strong>{payment.receipt_number}</strong><small>{humanize(payment.channel)} · {formatDateTime(payment.received_at)}</small></span><span><b>{money(payment.amount_minor, payment.currency)}</b><small>{humanize(payment.status)}</small></span>{context?.capabilities.queue_receipt && payment.status === "posted" ? <ReceiptPrintButton session={session} paymentId={payment.id} onRefresh={onRefresh} /> : <Status value={payment.status} />}</article>)}</div></WorkspaceCard></>}</div>;
}

function ReceiptPrintButton({ session, paymentId, onRefresh }: { session: SchoolSession; paymentId: string; onRefresh: () => Promise<void> }) {
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const print = async () => {
    const printWindow = window.open("about:blank", "_blank");
    if (!printWindow) { setMessage("Allow pop-ups to print the receipt."); return; }
    printWindow.opener = null;
    printWindow.document.title = "Preparing payment receipt";
    printWindow.document.body.textContent = "Preparing your receipt PDF…";
    setBusy(true);
    setMessage("");
    try {
      const queued = await session.clients.admissionsFinance.queueFinanceReceipt(paymentId, {
        format: "pdf", locale: "en", purpose: "Family payment receipt",
      }) as { data?: { id?: string } };
      const receiptJobId = queued.data?.id;
      if (!receiptJobId) throw new Error("The receipt service did not return a receipt job reference.");
      const pdf = await waitForFinanceReceiptPdf(session, receiptJobId);
      const url = URL.createObjectURL(pdf);
      printWindow.onload = () => {
        printWindow.focus();
        printWindow.print();
        window.setTimeout(() => URL.revokeObjectURL(url), 60000);
      };
      printWindow.location.href = url;
      setMessage("Receipt opened in the browser print dialog.");
      await onRefresh();
    } catch (cause) {
      printWindow.close();
      setMessage(messageFrom(cause, "Unable to prepare the payment receipt."));
    } finally {
      setBusy(false);
    }
  };
  return <span className="school-finance-mini-actions">
    <button className="mini" type="button" disabled={busy} onClick={() => void print()}>{busy ? "Preparing PDF…" : "Print PDF"}</button>
    {message && <small role="status">{message}</small>}
  </span>;
}

async function waitForFinanceReceiptPdf(session: SchoolSession, receiptJobId: string): Promise<Blob> {
  for (let attempt = 0; attempt < 30; attempt += 1) {
    try { return await session.clients.admissionsFinance.getFinanceReceiptArtifact(receiptJobId); }
    catch (cause) {
      const status = (cause as Error & { status?: number }).status;
      if (status !== 409) throw cause;
      await new Promise<void>((resolve) => window.setTimeout(resolve, 1000));
    }
  }
  throw new Error("Receipt rendering is taking longer than expected. Try printing again shortly.");
}

function InvoiceForm({ session, detail, context, onRefresh }: { session: SchoolSession; detail: FamilyDetail; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const allowed = Boolean(context?.capabilities.post_invoice);
  const sequence = context?.number_sequences.FINANCE_INVOICE;
  const [studentId, setStudentId] = useState("");
  const [issuedOn, setIssuedOn] = useState(todayInput());
  const [dueOn, setDueOn] = useState(datePlusDays(30));
  const [lineCode, setLineCode] = useState("TUITION");
  const [description, setDescription] = useState("");
  const [amount, setAmount] = useState("");
  const [discount, setDiscount] = useState("0");
  const [tax, setTax] = useState("0");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed || !sequence || !context) return;
    setBusy(true); setMessage("");
    try {
      await session.clients.admissionsFinance.postFamilyInvoice(detail.id, {
        ...(studentId ? { student_id: studentId } : {}),
        number_sequence_id: sequence.id,
        period_key: context.academic_session.code,
        currency: detail.currency,
        issued_on: issuedOn,
        due_on: dueOn,
        lines: [{ line_code: lineCode, description, unit_amount_minor: strictMajorToMinor(amount), discount_minor: strictMajorToMinor(discount || "0"), tax_minor: strictMajorToMinor(tax || "0") }],
      }, schoolFinanceIdempotencyKey("finance-invoice"));
      setMessage("Invoice posted; document number and ledger entry were created by the server.");
      setDescription(""); setAmount(""); setDiscount("0"); setTax("0");
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to post the family invoice.")); }
    finally { setBusy(false); }
  };
  if (!allowed) return <WorkspaceCard><Boundary title="Invoice posting permission required" detail="This role cannot create receivable documents." /></WorkspaceCard>;
  if (!sequence) return <WorkspaceCard><Boundary title="Invoice numbering is not configured" detail="An active FINANCE_INVOICE institution sequence is required. Staff are never asked for its UUID." /></WorkspaceCard>;
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>POST RECEIVABLE</small><h3>Family invoice</h3><p>{detail.display_name ?? detail.account_number} · server-owned invoice number</p></div></header><form className="school-finance-form-grid" onSubmit={submit}><label><span>Student</span><select value={studentId} onChange={(event) => setStudentId(event.target.value)}><option value="">Family-level charge</option>{detail.students.map((student) => <option key={student.id} value={student.id}>{student.name}</option>)}</select></label><label><span>Currency</span><input readOnly value={detail.currency} /></label><label><span>Issued on</span><input type="date" value={issuedOn} onChange={(event) => setIssuedOn(event.target.value)} /></label><label><span>Due on</span><input type="date" value={dueOn} onChange={(event) => setDueOn(event.target.value)} /></label><label><span>Line code</span><input required value={lineCode} onChange={(event) => setLineCode(event.target.value.toUpperCase())} /></label><label><span>Amount ({detail.currency})</span><input required inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} /></label><label className="wide"><span>Description</span><input required value={description} onChange={(event) => setDescription(event.target.value)} /></label><label><span>Discount ({detail.currency})</span><input inputMode="decimal" value={discount} onChange={(event) => setDiscount(event.target.value)} /></label><label><span>Tax ({detail.currency})</span><input inputMode="decimal" value={tax} onChange={(event) => setTax(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<div className="school-finance-actions wide"><button disabled={busy || !amount || !description}>{busy ? "Posting…" : "Post invoice"}</button></div></form></WorkspaceCard>;
}

function PaymentForm({ session, detail, context, onRefresh }: { session: SchoolSession; detail: FamilyDetail; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const allowed = Boolean(context?.capabilities.collect_payment);
  const sequence = context?.number_sequences.FINANCE_RECEIPT;
  const openDocuments = detail.documents.filter((item) => item.open_minor > 0);
  const [channel, setChannel] = useState<"cash" | "bank" | "card" | "cheque" | "gateway" | "wallet" | "offline_proof">("cash");
  const [provider, setProvider] = useState("manual_cash");
  const [providerReference, setProviderReference] = useState("");
  const [amount, setAmount] = useState("");
  const [documentId, setDocumentId] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!allowed || !sequence || !context) return;
    setBusy(true); setMessage("");
    try {
      const amountMinor = strictMajorToMinor(amount);
      await session.clients.admissionsFinance.recordFamilyPayment(detail.id, {
        number_sequence_id: sequence.id,
        period_key: context.academic_session.code,
        provider,
        ...(providerReference ? { provider_reference: providerReference } : {}),
        channel,
        currency: detail.currency,
        amount_minor: amountMinor,
        ...(documentId ? { allocations: [{ finance_document_id: documentId, amount_minor: amountMinor }] } : {}),
      }, schoolFinanceIdempotencyKey("finance-payment"));
      setMessage("Payment posted with a server-owned receipt number and immutable ledger evidence.");
      setAmount(""); setProviderReference("");
      await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to post the family payment.")); }
    finally { setBusy(false); }
  };
  if (!allowed) return <WorkspaceCard><Boundary title="Collection permission required" detail="This role cannot record family payments." /></WorkspaceCard>;
  if (!sequence) return <WorkspaceCard><Boundary title="Receipt numbering is not configured" detail="An active FINANCE_RECEIPT institution sequence is required. Staff are never asked for its UUID." /></WorkspaceCard>;
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>COLLECTION DESK</small><h3>Record payment</h3><p>Allocation is bounded by the server to open balances and exact currency.</p></div></header><form className="school-finance-form-grid" onSubmit={submit}><label><span>Channel</span><select value={channel} onChange={(event) => setChannel(event.target.value as typeof channel)}><option value="cash">Cash</option><option value="bank">Bank</option><option value="card">Card</option><option value="cheque">Cheque</option><option value="gateway">Gateway</option><option value="wallet">Wallet</option><option value="offline_proof">Offline proof</option></select></label><label><span>Provider</span><input required value={provider} onChange={(event) => setProvider(event.target.value)} /></label><label><span>Amount ({detail.currency})</span><input required inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} /></label><label><span>Allocate to</span><select value={documentId} onChange={(event) => setDocumentId(event.target.value)}><option value="">Leave unallocated</option>{openDocuments.map((item) => <option key={item.id} value={item.id}>{item.document_number} · {money(item.open_minor, item.currency)} open</option>)}</select></label><label className="wide"><span>Provider reference</span><input value={providerReference} onChange={(event) => setProviderReference(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<div className="school-finance-actions wide"><button disabled={busy || !amount || !provider}>{busy ? "Posting…" : "Post payment"}</button></div></form></WorkspaceCard>;
}

function AdjustmentsTab({ session, adjustments, context, onRefresh }: { session: SchoolSession; adjustments: Adjustments | null; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  if (!adjustments) return <WorkspaceCard><EmptyState title="No adjustment view returned" detail="The role needs finance.adjustments.read to inspect concession and refund queues." /></WorkspaceCard>;
  const decide = async (kind: "concession" | "refund", id: string, decision: "approved" | "rejected") => {
    if (kind === "concession") await session.clients.admissionsFinance.decideFeeConcession(id, decision);
    else await session.clients.admissionsFinance.decideFinanceRefund(id, decision);
    await onRefresh();
  };
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>ADJUSTMENT GOVERNANCE</small><h3>Concession and refund decisions</h3><p>The current typed contract exposes checker decisions only; this workspace does not invent a request-creation endpoint.</p></div><ShieldCheck size={22} /></header><div className="school-finance-adjustment-grid"><Queue title="Concessions" count={adjustments.concessions.length}>{adjustments.concessions.map((item) => <article key={item.id}><span><strong>{item.display_name ?? item.account_number}</strong><small>{humanize(item.type)} · {item.reason}</small></span><b>{money(item.amount_minor, "PKR")}</b><Status value={item.status} />{item.status === "pending" && context?.capabilities.decide_concession && <span className="school-finance-mini-actions"><button type="button" onClick={() => void decide("concession", item.id, "approved")}>Approve</button><button className="danger" type="button" onClick={() => void decide("concession", item.id, "rejected")}>Reject</button></span>}</article>)}</Queue><Queue title="Refunds" count={adjustments.refunds.length}>{adjustments.refunds.map((item) => <article key={item.id}><span><strong>{item.display_name ?? item.account_number}</strong><small>{item.reason}</small></span><b>{money(item.amount_minor, "PKR")}</b><Status value={item.status} />{item.status === "pending" && context?.capabilities.decide_refund && <span className="school-finance-mini-actions"><button type="button" onClick={() => void decide("refund", item.id, "approved")}>Approve</button><button className="danger" type="button" onClick={() => void decide("refund", item.id, "rejected")}>Reject</button></span>}</article>)}</Queue></div></WorkspaceCard>;
}

function OperationsTab({ session, operations, context, onRefresh }: { session: SchoolSession; operations: Operations | null; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  if (!operations) return <WorkspaceCard><EmptyState title="Finance operations are withheld" detail="The current role does not carry finance.operations.read." /></WorkspaceCard>;
  return <div className="school-finance-stack"><section className="school-finance-metrics"><Metric label="Gateways" value={operations.gateway_profiles.length} detail={`${operations.gateway_profiles.filter((item) => item.status === "active").length} active profiles`} /><Metric label="Reminders" value={operations.reminder_campaigns.length} detail={`${operations.reminder_campaigns.filter((item) => item.status === "pending").length} pending`} /><Metric label="Accounting periods" value={operations.accounting_periods.length} detail={`${operations.accounting_periods.filter((item) => item.status !== "closed").length} not closed`} /><Metric label="Jobs" value={operations.export_jobs.length + operations.receipt_jobs.length} detail="export + receipt rendering jobs" /></section><div className="school-finance-two-column"><WorkspaceCard><header className="school-finance-card-head"><div><small>PAYMENT CONNECTORS</small><h3>Gateway readiness</h3><p>Only status and declared capabilities are exposed; provider secrets remain outside the browser.</p></div></header><div className="school-finance-compact-list">{operations.gateway_profiles.map((item) => <article key={item.id}><span><strong>{humanize(item.provider)}</strong><small>{humanize(item.mode)} · v{item.configuration_version}</small></span><span><b>{item.allowed_currencies.join(", ") || "—"}</b><small>{item.verified_at ? `Verified ${formatDateTime(item.verified_at)}` : "Not verified"}</small></span><Status value={item.status} /></article>)}</div></WorkspaceCard><ReminderControl session={session} operations={operations} context={context} onRefresh={onRefresh} /></div><div className="school-finance-two-column"><AccountingPeriods session={session} operations={operations} context={context} onRefresh={onRefresh} /><ExportControl session={session} operations={operations} context={context} onRefresh={onRefresh} /></div></div>;
}

function ReminderControl({ session, operations, context, onRefresh }: { session: SchoolSession; operations: Operations; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const [name, setName] = useState("");
  const [channel, setChannel] = useState<"email" | "sms" | "whatsapp" | "push">("sms");
  const [templateKey, setTemplateKey] = useState("fee-reminder");
  const [timezone, setTimezone] = useState("Asia/Karachi");
  const [scheduledFor, setScheduledFor] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const create = async (event: FormEvent) => {
    event.preventDefault();
    if (!context?.capabilities.manage_reminders) return;
    setBusy(true); setMessage("");
    try {
      await session.clients.admissionsFinance.createFeeReminderCampaign({ name, channel, template_key: templateKey, consent_basis: "contract", timezone, scheduled_for: new Date(scheduledFor).toISOString() });
      setMessage("Reminder campaign staged for governed delivery."); setName(""); setScheduledFor(""); await onRefresh();
    } catch (cause) { setMessage(messageFrom(cause, "Unable to schedule the reminder campaign.")); }
    finally { setBusy(false); }
  };
  const decide = async (id: string, decision: "approved" | "rejected") => { await session.clients.admissionsFinance.decideFeeReminderCampaign(id, decision); await onRefresh(); };
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>CONSENT-AWARE REMINDERS</small><h3>Campaign queue</h3><p>Channel consent, quiet hours and approval remain enforced by the finance domain.</p></div><BellRing size={21} /></header><div className="school-finance-compact-list">{operations.reminder_campaigns.slice(0, 8).map((item) => <article key={item.id}><span><strong>{item.name}</strong><small>{humanize(item.channel)} · {item.scheduled_for ? formatDateTime(item.scheduled_for) : "Not scheduled"}</small></span><Status value={item.status} />{item.status === "pending" && context?.capabilities.approve_reminders && <span className="school-finance-mini-actions"><button type="button" onClick={() => void decide(item.id, "approved")}>Approve</button><button className="danger" type="button" onClick={() => void decide(item.id, "rejected")}>Reject</button></span>}</article>)}</div>{context?.capabilities.manage_reminders && <form className="school-finance-form-grid compact" onSubmit={create}><label><span>Name</span><input required value={name} onChange={(event) => setName(event.target.value)} /></label><label><span>Channel</span><select value={channel} onChange={(event) => setChannel(event.target.value as typeof channel)}><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option><option value="push">Push</option></select></label><label><span>Template key</span><input required value={templateKey} onChange={(event) => setTemplateKey(event.target.value)} /></label><label><span>Timezone</span><input required value={timezone} onChange={(event) => setTimezone(event.target.value)} /></label><label className="wide"><span>Schedule for</span><input required type="datetime-local" value={scheduledFor} onChange={(event) => setScheduledFor(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<button className="wide" disabled={busy || !scheduledFor}>{busy ? "Scheduling…" : "Create reminder"}</button></form>}</WorkspaceCard>;
}

function AccountingPeriods({ session, operations, context, onRefresh }: { session: SchoolSession; operations: Operations; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const requestClose = async (id: string) => { await session.clients.admissionsFinance.requestFinancePeriodClose(id); await onRefresh(); };
  const decide = async (id: string, decision: "approved" | "rejected") => { await session.clients.admissionsFinance.decideFinancePeriodClose(id, decision); await onRefresh(); };
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>ACCOUNTING CONTROL</small><h3>Period close</h3><p>Request and close decision are distinct authorities; control totals stay server-owned.</p></div><Landmark size={21} /></header><div className="school-finance-compact-list">{operations.accounting_periods.map((item) => <article key={item.id}><span><strong>{item.period_code}</strong><small>{item.starts_on} → {item.ends_on}</small></span><span><b>{money(item.open_receivable_minor, item.currency)}</b><small>{item.debit_control_minor === item.credit_control_minor ? "Controls balanced" : "Control mismatch"}</small></span><Status value={item.status} /><span className="school-finance-mini-actions">{context?.capabilities.request_period_close && item.status === "open" && <button type="button" onClick={() => void requestClose(item.id)}>Request close</button>}{context?.capabilities.decide_period_close && item.close_requested_at && item.status !== "closed" && <><button type="button" onClick={() => void decide(item.id, "approved")}>Approve close</button><button className="danger" type="button" onClick={() => void decide(item.id, "rejected")}>Reject</button></>}</span></article>)}</div></WorkspaceCard>;
}

function ExportControl({ session, operations, context, onRefresh }: { session: SchoolSession; operations: Operations; context: WorkspaceContext | null; onRefresh: () => Promise<void> }) {
  const [type, setType] = useState<QueueFinanceExportRequest["export_type"]>("family_ledger");
  const [format, setFormat] = useState<QueueFinanceExportRequest["format"]>("xlsx");
  const [purpose, setPurpose] = useState("");
  const [message, setMessage] = useState("");
  const [busy, setBusy] = useState(false);
  const submit = async (event: FormEvent) => {
    event.preventDefault();
    if (!context?.capabilities.queue_export) return;
    setBusy(true); setMessage("");
    try { await session.clients.admissionsFinance.queueFinanceExport({ export_type: type, format, purpose }); setMessage("Finance export queued with purpose-bound evidence."); setPurpose(""); await onRefresh(); }
    catch (cause) { setMessage(messageFrom(cause, "Unable to queue the finance export.")); }
    finally { setBusy(false); }
  };
  return <WorkspaceCard><header className="school-finance-card-head"><div><small>PURPOSE-BOUND OUTPUT</small><h3>Exports and rendered receipts</h3><p>Jobs expose status only here; no download endpoint is invented beyond the generated contract.</p></div><FileDown size={21} /></header><div className="school-finance-job-grid"><Queue title="Exports" count={operations.export_jobs.length}>{operations.export_jobs.slice(0, 8).map((job) => <article key={job.id}><strong>{String(job.export_type ?? "Finance export")}</strong><Status value={job.status} /></article>)}</Queue><Queue title="Receipts" count={operations.receipt_jobs.length}>{operations.receipt_jobs.slice(0, 8).map((job) => <article key={job.id}><strong>{job.finance_payment_id.slice(0, 8)}…</strong><Status value={job.status} /></article>)}</Queue></div>{context?.capabilities.queue_export && <form className="school-finance-form-grid compact" onSubmit={submit}><label><span>Export</span><select value={type} onChange={(event) => setType(event.target.value as typeof type)}><option value="family_ledger">Family ledger</option><option value="receivables">Receivables</option><option value="payments">Payments</option><option value="gateway_reconciliation">Gateway reconciliation</option><option value="accounting_period">Accounting period</option></select></label><label><span>Format</span><select value={format} onChange={(event) => setFormat(event.target.value as typeof format)}><option value="xlsx">XLSX</option><option value="csv">CSV</option><option value="pdf">PDF</option></select></label><label className="wide"><span>Purpose</span><input required value={purpose} onChange={(event) => setPurpose(event.target.value)} /></label>{message && <div className="school-finance-result wide">{message}</div>}<button className="wide" disabled={busy || !purpose}>{busy ? "Queuing…" : "Queue export"}</button></form>}</WorkspaceCard>;
}

async function publishExistingPlan(session: SchoolSession, plan: FeePlan, onRefresh: () => Promise<void>) {
  const attributes = plan.attributes;
  const body: PublishFeePlanRequest = {
    operation: "publish",
    ...(attributes.academic_class_id ? { academic_class_id: attributes.academic_class_id } : {}),
    name: attributes.name,
    code: attributes.code,
    currency: attributes.currency,
    billing_frequency: attributes.billing_frequency as PublishFeePlanRequest["billing_frequency"],
    version: attributes.version,
    lines: attributes.lines.map((line) => ({ fee_code: line.fee_code, name: line.name, amount_minor: line.amount_minor, ...(line.due_on ? { due_on: line.due_on } : {}), refundable: line.refundable, optional: line.optional })),
  };
  await session.clients.admissionsFinance.publishFeePlan(body);
  await onRefresh();
}


function Metric({ label, value, detail }: { label: string; value: string | number; detail: string }) { return <article><small>{label}</small><strong>{value}</strong><span>{detail}</span></article>; }
function WorkspaceCard({ children, className = "" }: { children: React.ReactNode; className?: string }) { return <section className={`school-finance-card ${className}`.trim()}>{children}</section>; }
function PermissionBadge({ allowed, label }: { allowed: boolean; label: string }) { return <span className={`school-finance-permission ${allowed ? "allowed" : "blocked"}`}>{allowed ? <CheckCircle2 size={13} /> : <CircleAlert size={13} />}{label}</span>; }
function Status({ value }: { value: string }) { const normalized = value.toLowerCase(); const tone = normalized.includes("active") || normalized.includes("approved") || normalized.includes("accepted") || normalized.includes("published") || normalized.includes("posted") || normalized.includes("closed") ? "positive" : normalized.includes("pending") || normalized.includes("review") || normalized.includes("wait") || normalized.includes("draft") || normalized.includes("offered") ? "warning" : normalized.includes("rejected") || normalized.includes("expired") || normalized.includes("failed") || normalized.includes("withdrawn") ? "negative" : "neutral"; return <span className={`school-finance-status ${tone}`}>{humanize(value)}</span>; }
function EmptyState({ title, detail }: { title: string; detail: string }) { return <div className="school-finance-empty"><UsersRound size={22} /><strong>{title}</strong><span>{detail}</span></div>; }
function Boundary({ title, detail }: { title: string; detail: string }) { return <div className="school-finance-boundary"><ShieldCheck size={20} /><span><strong>{title}</strong><small>{detail}</small></span></div>; }
function Queue({ title, count, children }: { title: string; count: number; children: React.ReactNode }) { return <section className="school-finance-queue"><header><div><strong>{title}</strong><small>Server-governed queue</small></div><b>{count}</b></header>{count ? children : <EmptyState title="Queue clear" detail="No records were returned." />}</section>; }
function tabLabel(tab: WorkspaceTab) { return ({ admissions: "Admissions", plans: "Fee Plans", accounts: "Family Ledger", collections: "Collections", adjustments: "Adjustments", operations: "Finance Ops" } as const)[tab]; }
function tabIcon(tab: WorkspaceTab) { if (tab === "admissions") return <UserRoundPlus size={16} />; if (tab === "plans") return <BookOpenCheck size={16} />; if (tab === "accounts") return <WalletCards size={16} />; if (tab === "collections") return <HandCoins size={16} />; if (tab === "adjustments") return <Workflow size={16} />; return <Landmark size={16} />; }
function hasPermission(session: SchoolSession, permission: string): boolean { return session.abilities.includes(schoolPermissionAbility(permission)); }
function messageFrom(cause: unknown, fallback: string): string { return cause instanceof Error ? cause.message : fallback; }
function humanize(value: string): string { return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase()); }
function money(value: number, currency: string): string { return new Intl.NumberFormat("en-PK", { style: "currency", currency, maximumFractionDigits: 2 }).format(value / 100); }
function formatDateTime(value: string): string { const date = new Date(value); return Number.isNaN(date.valueOf()) ? value : date.toLocaleString("en-PK"); }
function todayInput(): string { return new Date().toISOString().slice(0, 10); }
function datePlusDays(days: number): string { const date = new Date(); date.setDate(date.getDate() + days); return date.toISOString().slice(0, 10); }
function splitName(value: string): { given: string; family: string } { const parts = value.trim().split(/\s+/); return { given: parts.shift() ?? "", family: parts.join(" ") }; }
function newFeeLine(): FeeLineDraft { return { key: crypto.randomUUID(), feeCode: "", name: "", amount: "", dueOn: "", refundable: false, optional: false }; }
