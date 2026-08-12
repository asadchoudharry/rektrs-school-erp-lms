"use client";

import {
  AlertTriangle,
  ArrowRight,
  Cable,
  CalendarCheck2,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  ClipboardCheck,
  HeartHandshake,
  HeartPulse,
  LoaderCircle,
  LockKeyhole,
  MessageSquareText,
  RadioTower,
  RefreshCcw,
  ShieldAlert,
  ShieldCheck,
  Siren,
  UserRoundCheck,
  UsersRound,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  CampusSafetyCommandDocument,
  CampusSafetyReadinessDocument,
  FamilyConsentDocument,
  FamilyServiceDocument,
  StudentCareOverviewDocument,
  WellbeingRestrictedDocument,
  WellbeingSupportDocument,
} from "../packages/api-contracts/generated/typescript/student-care-client";
import {
  connectStudentCareRuntime,
  studentCareEvidenceHash,
  type ConnectedStudentCareRuntime,
  type StudentCareRuntimeCredentials,
} from "./student-care-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type StudentCareTab = "overview" | "family" | "consent" | "safety" | "wellbeing" | "restricted";
type RuntimeState = { loading: boolean; error: string };
type Documents = {
  overview?: StudentCareOverviewDocument;
  family?: FamilyServiceDocument;
  consent?: FamilyConsentDocument;
  safetyReadiness?: CampusSafetyReadinessDocument;
  safetyCommand?: CampusSafetyCommandDocument;
  wellbeing?: WellbeingSupportDocument;
  restricted?: WellbeingRestrictedDocument;
};

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const tabs: Array<{ id: StudentCareTab; label: string; icon: typeof HeartPulse }> = [
  { id: "overview", label: "Care command", icon: HeartPulse },
  { id: "family", label: "Family service", icon: MessageSquareText },
  { id: "consent", label: "Consent", icon: ClipboardCheck },
  { id: "safety", label: "Campus safety", icon: Siren },
  { id: "wellbeing", label: "Learner support", icon: HeartHandshake },
  { id: "restricted", label: "Restricted", icon: ShieldAlert },
];

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function CareStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`ops-status ops-${tone}`}>{children}</span>;
}

function StudentCareRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedStudentCareRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<StudentCareRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;
  const update = (key: keyof StudentCareRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectStudentCareRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect student care." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect family, safety and wellbeing runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><HeartPulse size={20} /></span><div><strong>Connect student care</strong><small>Use an authorized family, teacher, safety, clinical or safeguarding account.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label className="wide"><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
      </div>
      <div className="sis-form-notice"><LockKeyhole size={16} /><span>Password and access token stay only in memory. No safeguarding or clinical narrative is requested by these dashboards.</span></div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button disabled={state.loading}>{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect authorized role</button></div>
    </form>
  </div>;
}

function RehearsalBoundary({ onConnect }: { onConnect: () => void }) {
  return <div className="care-stack">
    <section className="care-command-grid">
      <article className="panel care-priority-card"><header><div><small>CONTROLLED REVIEW SURFACE</small><h2>Connect the school API for authorized records</h2></div><Cable size={21} /></header>{[
        ["Family service", "Requests, appointments and purpose-specific consent"],
        ["Campus safety", "Readiness, command state, accountability and reunification"],
        ["Learner support", "Clinic actions, behaviour evidence and intervention due work"],
      ].map(([title, detail]) => <div className="ops-mini-row" key={title}><span><strong>{title}</strong><small>{detail}</small></span><CareStatus tone="amber">Rehearsal</CareStatus></div>)}<button className="care-primary" onClick={onConnect}><Cable size={16} /> Connect authorized runtime</button></article>
      <article className="panel care-privacy-card"><div className="care-lock-mark"><LockKeyhole size={24} /></div><small>MINIMUM NECESSARY DISCLOSURE</small><h2>Action state, never the learner&apos;s story</h2><p>Connected reads exclude direct identity, guardian destinations, actor hashes, evidence checksums and every clinical or safeguarding narrative.</p><div><span><CheckCircle2 size={15} /> Guardian/student scope comes from active portal identity</span><span><CheckCircle2 size={15} /> Campus records require the selected institution and campus</span><span><CheckCircle2 size={15} /> Restricted casework is always denied to portals</span></div></article>
    </section>
    <section className="family-runtime-note"><ShieldCheck size={16} /><div><strong>No rehearsal records are substituted in connected mode</strong><p>If an API view is denied or empty, the screen shows that exact state and never falls back to the illustrative figures above.</p></div></section>
  </div>;
}

function OverviewView({ document, onTab }: { document: StudentCareOverviewDocument; onTab: (tab: StudentCareTab) => void }) {
  const data = document.data.attributes;
  const cards = [
    [UsersRound, "Family requests", data.family.open_requests, `${data.family.appointments_due} appointments · ${data.family.open_complaints} complaints`, "violet", "family"],
    [Siren, "Active safety command", data.safety.active_incidents, `${data.safety.critical_incidents} critical · ${data.safety.scheduled_drills} drills`, "rose", "safety"],
    [HeartPulse, "Clinic follow-ups", data.wellbeing.clinic_follow_ups, `${data.wellbeing.behaviour_review} behaviour review`, "blue", "wellbeing"],
    [HeartHandshake, "Active care plans", data.wellbeing.active_plans, `${titleCase(data.role_scope)} role scope`, "green", "wellbeing"],
  ] as const;
  return <div className="care-stack"><section className="ops-kpis">{cards.map(([Icon, label, value, detail, tone, target]) => <button className={`panel ops-kpi ops-kpi-${tone}`} key={label} onClick={() => onTab(target)}><span><Icon size={19} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></button>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Authorized student-care command</h2><p>Real institution/campus counts for the signed-in role</p></div><CareStatus tone="green">API connected</CareStatus></div><div className="ops-queue">{cards.map(([Icon, label, value, detail, tone, target]) => <button key={label} onClick={() => onTab(target)}><span className={`ops-queue-icon ${tone}`}><Icon size={17} /></span><span><strong>{label}</strong><small>{detail}</small></span><em>{value}</em><ChevronRight size={15} /></button>)}</div></article><article className="panel care-privacy-card"><div className="care-lock-mark"><ShieldCheck size={22} /></div><small>DISCLOSURE BOUNDARY ACTIVE</small><h2>Connected without overexposure</h2><p>Direct people, contact destinations, clinical notes, safeguarding summaries, actor hashes and evidence checksums are absent from every document.</p>{Object.values(data.privacy_boundary).every((value) => value === false) && <CareStatus tone="green"><CheckCircle2 size={12} /> Six disclosure controls active</CareStatus>}</article></section></div>;
}

function FamilyView({ document, runtime, onRefresh }: { document: FamilyServiceDocument; runtime: ConnectedStudentCareRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const data = document.data.attributes;
  const advance = async (row: FamilyServiceDocument["data"]["attributes"]["requests"][number]) => {
    const next = ({ submitted: "triaged", triaged: "in_progress", in_progress: "waiting_family", waiting_family: "resolved" } as const)[row.status as "submitted"];
    if (!next) return;
    setState({ loading: true, error: "" });
    try { await runtime.client.transitionFamilyRequest(row.id, { sequence: Number(row.current_sequence) + 1, transition_code: next, evidence_checksum: await studentCareEvidenceHash(`family:${row.id}:${next}`), occurred_at: new Date().toISOString() }); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Family request transition failed." }); }
  };
  const confirm = async (id: string) => {
    setState({ loading: true, error: "" });
    try { await runtime.client.confirmAppointment(id, "confirmed", await studentCareEvidenceHash(`appointment:${id}:confirmed`)); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Appointment confirmation failed." }); }
  };
  return <div className="care-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Visible requests", document.meta?.total ?? data.requests.length, "Child + campus scope", "violet"], ["Appointments", data.appointments.length, "Collision-safe slots", "green"], ["Complaints", data.complaints.length, "Independent review state", "rose"], ["Role scope", titleCase(data.role_scope), "No household enumeration", "blue"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Family service queue</h2><p>Summaries and family identities remain withheld</p></div><MessageSquareText size={20} /></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Service</th><th>Route</th><th>Priority</th><th>Status</th><th>Due</th><th>Action</th></tr></thead><tbody>{data.requests.map((row) => <tr key={row.id}><td><strong>{titleCase(row.request_type)}</strong></td><td>{titleCase(row.routing_code)}</td><td><CareStatus tone={row.priority === "urgent" ? "rose" : row.priority === "high" ? "amber" : "blue"}>{titleCase(row.priority)}</CareStatus></td><td>{titleCase(row.status)}</td><td>{new Date(row.sla_due_at).toLocaleString("en-PK")}</td><td><button disabled={!data.capabilities.transition_family_request || state.loading || ["resolved", "rejected"].includes(row.status)} onClick={() => advance(row)}>Advance</button></td></tr>)}</tbody></table></div>{data.requests.length === 0 && <div className="fin-empty-state"><MessageSquareText size={22} /><strong>No family requests visible</strong><small>This authorized learner/campus scope has no request rows.</small></div>}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Upcoming appointments</h2><p>Staff and learner references are not returned</p></div><CalendarCheck2 size={20} /></div>{data.appointments.slice(0, 8).map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.purpose_code)}</strong><small>{new Date(row.starts_at).toLocaleString("en-PK")} · {titleCase(row.channel)}</small></span><CareStatus tone={row.status === "confirmed" ? "green" : "amber"}>{titleCase(row.status)}</CareStatus>{row.status === "offered" && <button disabled={!data.capabilities.confirm_appointment || state.loading} onClick={() => confirm(row.id)}>Confirm</button>}</div>)}<div className="ops-panel-head"><div><h2>Complaint state</h2><p>Case summaries and investigator identities withheld</p></div><ShieldAlert size={19} /></div>{data.complaints.slice(0, 5).map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.category_code)}</strong><small>{row.appeal_count} appeal · due {new Date(row.sla_due_at).toLocaleDateString("en-PK")}</small></span><CareStatus tone={row.severity === "critical" ? "rose" : "violet"}>{titleCase(row.status)}</CareStatus></div>)}</article></section></div>;
}

function ConsentView({ document }: { document: FamilyConsentDocument }) {
  const data = document.data.attributes;
  return <div className="care-stack"><section className="ops-kpis">{[["Verified authorities", data.authorities.length, "Child + purpose + expiry", "blue"], ["Visible campaigns", data.campaigns.length, "Only campaigns with scoped receipts", "violet"], ["Active authority", data.authorities.filter((row) => row.status === "active" && new Date(row.expires_at) > new Date()).length, "Revocation enforced", "green"], ["Role scope", titleCase(data.role_scope), "No shared household overreach", "amber"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Purpose-specific consent</h2><p>No bundled or implied consent</p></div><ClipboardCheck size={20} /></div>{data.campaigns.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.purpose_code)} · v{row.version}</strong><small>{row.decision_count} decisions · closes {new Date(row.closes_at).toLocaleString("en-PK")}</small></span><em>{row.granted_count} granted</em><CareStatus tone={new Date(row.closes_at) > new Date() ? "green" : "amber"}>{titleCase(row.status)}</CareStatus></div>)}{data.campaigns.length === 0 && <div className="fin-empty-state"><ClipboardCheck size={22} /><strong>No consent campaign visible</strong><small>No campaign has a receipt in this authorized learner/campus scope.</small></div>}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Guardian authority</h2><p>Direct guardian and learner references withheld</p></div><UserRoundCheck size={20} /></div>{data.authorities.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.relationship_code)}</strong><small>{row.allowed_purposes.map(titleCase).join(" · ")}</small></span><CareStatus tone={row.status === "active" ? "green" : "rose"}>{titleCase(row.status)}</CareStatus><em>{new Date(row.expires_at).toLocaleDateString("en-PK")}</em></div>)}</article></section></div>;
}

function SafetyView({ readiness, command, runtime, onRefresh }: { readiness: CampusSafetyReadinessDocument; command: CampusSafetyCommandDocument; runtime: ConnectedStudentCareRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const data = command.data.attributes;
  const advance = async (row: CampusSafetyCommandDocument["data"]["attributes"]["incidents"][number]) => {
    const next = ({ opened: "command_active", command_active: "accountability_active", accountability_active: "reunification_active", reunification_active: "stabilized", stabilized: "resolved" } as const)[row.command_state as "opened"];
    if (!next) return;
    setState({ loading: true, error: "" });
    try { await runtime.client.transitionSafetyIncident(row.id, { sequence: Number(row.current_sequence) + 1, transition_code: next, evidence_checksum: await studentCareEvidenceHash(`safety:${row.id}:${next}`), occurred_at: new Date().toISOString() }); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Incident transition failed." }); }
  };
  return <div className="care-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Risk plans", readiness.data.attributes.risk_plans.length, "Exact campus scope", "violet"], ["Scheduled drills", readiness.data.attributes.drills.filter((row) => row.status === "scheduled").length, "Balanced observations", "blue"], ["Active incidents", data.incidents.filter((row) => row.command_state !== "resolved").length, "Monotonic command", "rose"], ["Role scope", titleCase(data.role_scope), "Rosters/routes withheld", "green"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Campus incident command</h2><p>Incident state without summaries, people or contact trees</p></div><RadioTower size={20} /></div>{data.incidents.map((row) => { const snapshot = row.accountability_snapshots[0]; return <div className="ops-loan-card" key={row.id}><span className="ops-book-cover"><Siren size={24} /></span><span><small>{titleCase(row.incident_type)} · {titleCase(row.severity)}</small><strong>{titleCase(row.command_state)}</strong><p>{snapshot ? `${snapshot.safe_count} safe · ${snapshot.assisted_count} assisted · ${snapshot.missing_count} missing` : "No accountability snapshot visible"}</p></span><button disabled={!data.capabilities.transition_incident || state.loading || row.command_state === "resolved"} onClick={() => advance(row)}>Advance</button></div>; })}{data.incidents.length === 0 && <div className="fin-empty-state"><ShieldCheck size={22} /><strong>No active incident records</strong><small>The selected campus has no incident command rows for this role.</small></div>}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Readiness & reunification</h2><p>Roster, route and guardian evidence remain sealed</p></div><ShieldCheck size={20} /></div>{readiness.data.attributes.risk_plans.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.hazard_code)}</strong><small>Review {new Date(row.review_due_on).toLocaleDateString("en-PK")}</small></span><CareStatus tone={row.status === "active" ? "green" : "amber"}>{titleCase(row.status)}</CareStatus></div>)}{data.incidents.flatMap((row) => row.reunification_sessions).map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.site_code)}</strong><small>{row.visible_release_count} releases visible to this role</small></span><CareStatus tone={row.status === "open" ? "amber" : "green"}>{titleCase(row.status)}</CareStatus></div>)}</article></section></div>;
}

function WellbeingView({ document }: { document: WellbeingSupportDocument }) {
  const data = document.data.attributes;
  return <div className="care-stack"><section className="ops-kpis">{[["Clinic actions", data.clinic_encounters.length, "Narratives withheld", "blue"], ["Behaviour evidence", data.behaviour_evidence.length, "No permanent labels", "violet"], ["Care plans", data.intervention_plans.length, "Objectives withheld", "green"], ["Consent receipts", data.consents.length, titleCase(data.role_scope), "amber"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Learner support queue</h2><p>Action codes and due work—never clinical notes</p></div><HeartPulse size={20} /></div>{data.clinic_encounters.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.disposition_code)}</strong><small>{row.symptom_codes.map(titleCase).join(" · ")} · {titleCase(row.action_code)}</small></span><CareStatus tone={row.emergency_override ? "rose" : "blue"}>{titleCase(row.guardian_notification_status)}</CareStatus><em>{new Date(row.occurred_at).toLocaleString("en-PK")}</em></div>)}{data.clinic_encounters.length === 0 && <div className="fin-empty-state"><HeartPulse size={22} /><strong>No clinic actions visible</strong><small>No learner care event belongs to this authorized scope.</small></div>}<div className="ops-panel-head"><div><h2>Behaviour evidence</h2><p>Balanced recognition and independently reviewed concerns</p></div><HeartHandshake size={19} /></div>{data.behaviour_evidence.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.category_code)}</strong><small>{titleCase(row.guardian_ack_status)}</small></span><em>{row.points_delta > 0 ? "+" : ""}{row.points_delta}</em><CareStatus tone={row.severity === "positive" ? "green" : row.severity === "critical" ? "rose" : "amber"}>{titleCase(row.status)}</CareStatus></div>)}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Intervention due work</h2><p>Objectives, owners and source narratives withheld</p></div><CalendarCheck2 size={20} /></div>{data.intervention_plans.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.source_type)} support</strong><small>{row.next_review_at ? `Review ${new Date(row.next_review_at).toLocaleDateString("en-PK")}` : `Ends ${new Date(row.ends_on).toLocaleDateString("en-PK")}`}</small></span><CareStatus tone={row.status === "active" ? "green" : "amber"}>{titleCase(row.status)}</CareStatus></div>)}<div className="ops-panel-head"><div><h2>Purpose-specific consent</h2><p>No implied permission</p></div><ClipboardCheck size={19} /></div>{data.consents.map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{titleCase(row.purpose_code)}</strong><small>Effective {new Date(row.effective_at).toLocaleDateString("en-PK")}</small></span><CareStatus tone={row.status === "active" ? "green" : "rose"}>{titleCase(row.status)}</CareStatus></div>)}</article></section></div>;
}

function RestrictedView({ document, runtime, onRefresh }: { document?: WellbeingRestrictedDocument; runtime: ConnectedStudentCareRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  if (!document) return <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Restricted casework withheld</strong><small>This role was correctly denied. Portal identities can never enumerate safeguarding cases.</small></div>;
  const advance = async (row: WellbeingRestrictedDocument["data"]["attributes"]["cases"][number]) => {
    const next = ({ open: "triaged", triaged: "referred", referred: "monitoring", monitoring: "closed" } as const)[row.status as "open"];
    if (!next) return;
    setState({ loading: true, error: "" });
    try { await runtime.client.transitionSafeguardingCase(row.id, { sequence: Number(row.current_sequence) + 1, transition_code: next, evidence_checksum: await studentCareEvidenceHash(`safeguarding:${row.id}:${next}`), occurred_at: new Date().toISOString() }); await onRefresh(); setState(emptyRuntimeState); }
    catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Safeguarding transition failed." }); }
  };
  const data = document.data.attributes;
  return <div className="care-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="panel care-table-panel"><header><div><h2>Restricted safeguarding state</h2><p>Subject, owner, summary, narrative and evidence checksums are never returned.</p></div><CareStatus tone="rose">Restricted staff</CareStatus></header><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Category</th><th>Risk</th><th>State</th><th>Retention</th><th>Opened</th><th>Action</th></tr></thead><tbody>{data.cases.map((row) => <tr key={row.id}><td><strong>{titleCase(row.category_code)}</strong></td><td><CareStatus tone={row.risk_level === "critical" ? "rose" : "amber"}>{titleCase(row.risk_level)}</CareStatus></td><td>{titleCase(row.latest_transition || row.status)}</td><td>{row.retention_hold ? "Legal hold" : "Policy"}</td><td>{new Date(row.occurred_at).toLocaleString("en-PK")}</td><td><button disabled={!data.capabilities.manage_safeguarding || state.loading || row.status === "closed"} onClick={() => advance(row)}>Advance</button></td></tr>)}</tbody></table></div>{data.cases.length === 0 && <div className="fin-empty-state"><ShieldAlert size={22} /><strong>No restricted cases visible</strong><small>The authorized safeguarding queue is empty for this campus.</small></div>}</section><section className="care-runtime-note"><ShieldCheck size={16} /><div><strong>Case presence supports controlled action—not narrative sharing</strong><p>Every transition still requires the write-side monotonic sequence, separate closure authority and immutable audit receipt.</p></div></section></div>;
}

export default function StudentCareWorkspace({ activeModule, onOpenDelivery }: { activeModule: string; onOpenDelivery: () => void }) {
  const initialTab = activeModule === "family-engagement" ? "family" : activeModule === "campus-safety" ? "safety" : "overview";
  const [tab, setTab] = useState<StudentCareTab>(initialTab);
  const [runtime, setRuntime] = useState<ConnectedStudentCareRuntime | null>(null);
  const [documents, setDocuments] = useState<Documents>({});
  const [state, setState] = useState(emptyRuntimeState);
  const [modalOpen, setModalOpen] = useState(false);

  const load = useCallback(async (connected: ConnectedStudentCareRuntime) => {
    setState({ loading: true, error: "" });
    const results = await Promise.allSettled([
      connected.client.getOverview(), connected.client.getFamilyServices(), connected.client.getFamilyConsents(),
      connected.client.getSafetyReadiness(), connected.client.getSafetyCommand(), connected.client.getWellbeingSupport(), connected.client.getWellbeingRestricted(),
    ]);
    const [overview, family, consent, safetyReadiness, safetyCommand, wellbeing, restricted] = results;
    const next: Documents = {};
    if (overview.status === "fulfilled") next.overview = overview.value;
    if (family.status === "fulfilled") next.family = family.value;
    if (consent.status === "fulfilled") next.consent = consent.value;
    if (safetyReadiness.status === "fulfilled") next.safetyReadiness = safetyReadiness.value;
    if (safetyCommand.status === "fulfilled") next.safetyCommand = safetyCommand.value;
    if (wellbeing.status === "fulfilled") next.wellbeing = wellbeing.value;
    if (restricted.status === "fulfilled") next.restricted = restricted.value;
    const coreFailures = results.slice(0, 6).filter((result) => result.status === "rejected");
    setDocuments(next);
    setState({ loading: false, error: coreFailures.length ? `${coreFailures.length} view${coreFailures.length === 1 ? " was" : "s were"} withheld by this role. No rehearsal records were substituted.` : "" });
  }, []);

  const onConnected = async (connected: ConnectedStudentCareRuntime) => { await load(connected); setRuntime(connected); };
  const refresh = useCallback(async () => { if (runtime) await load(runtime); }, [load, runtime]);
  const status = useMemo(() => runtime ? `${titleCase(documents.overview?.data.attributes.role_scope ?? "authorized")} · connected` : "Controlled rehearsal", [documents.overview, runtime]);

  return <div className="wellbeing-workspace student-care-workspace">
    <StudentCareRuntimeModal open={modalOpen} onClose={() => setModalOpen(false)} onConnected={onConnected} />
    <header className="care-heading"><div><span><HeartPulse size={24} /></span><div><div className="care-eyebrow">Family · safety · wellbeing <i /> 9 August 2026</div><h1>Support every learner. Share only what each role needs.</h1><p>Family service, campus command and learner care in one connected minimum-disclosure workspace.</p></div></div><div className="safety-hero-actions"><CareStatus tone={runtime ? "green" : "amber"}>{runtime ? <CheckCircle2 size={12} /> : <AlertTriangle size={12} />} {status}</CareStatus><button onClick={() => runtime ? refresh() : setModalOpen(true)}>{state.loading ? <LoaderCircle className="spin" size={14} /> : runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Refresh" : "Connect"}</button><button onClick={onOpenDelivery}>Delivery truth <ArrowRight size={14} /></button></div></header>
    {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span><button onClick={() => setModalOpen(true)}>Change role</button></div>}
    <nav className="care-tabs" aria-label="Family, safety and wellbeing sections">{tabs.map(({ id, label, icon: Icon }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={16} /><span>{label}</span></button>)}</nav>
    {!runtime && <RehearsalBoundary onConnect={() => setModalOpen(true)} />}
    {runtime && state.loading && Object.keys(documents).length === 0 && <div className="fin-empty-state panel"><LoaderCircle className="spin" size={24} /><strong>Loading authorized student-care views…</strong><small>Each domain fails closed independently.</small></div>}
    {runtime && tab === "overview" && (documents.overview ? <OverviewView document={documents.overview} onTab={setTab} /> : <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Overview withheld</strong><small>This role cannot open the cross-domain overview.</small></div>)}
    {runtime && tab === "family" && (documents.family ? <FamilyView document={documents.family} runtime={runtime} onRefresh={refresh} /> : <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Family services withheld</strong><small>No rehearsal rows were substituted.</small></div>)}
    {runtime && tab === "consent" && (documents.consent ? <ConsentView document={documents.consent} /> : <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Consent view withheld</strong><small>No campaign or authority rows were substituted.</small></div>)}
    {runtime && tab === "safety" && (documents.safetyReadiness && documents.safetyCommand ? <SafetyView readiness={documents.safetyReadiness} command={documents.safetyCommand} runtime={runtime} onRefresh={refresh} /> : <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Campus safety withheld</strong><small>This role cannot open the selected campus command.</small></div>)}
    {runtime && tab === "wellbeing" && (documents.wellbeing ? <WellbeingView document={documents.wellbeing} /> : <div className="fin-empty-state panel"><LockKeyhole size={24} /><strong>Learner support withheld</strong><small>No clinical or behaviour rows were substituted.</small></div>)}
    {runtime && tab === "restricted" && <RestrictedView document={documents.restricted} runtime={runtime} onRefresh={refresh} />}
    <footer className="care-footer"><ShieldCheck size={15} /><span>Connected UI never stores credentials/tokens and never requests safeguarding or clinical narratives.</span><RadioTower size={15} /></footer>
  </div>;
}
