"use client";

import {
  Activity, ArrowRight, BadgeCheck, Cable, CheckCircle2, CircleAlert, ClipboardCheck,
  CloudCog, DatabaseBackup, Gauge, LoaderCircle, LockKeyhole, RefreshCcw, RotateCcw,
  ShieldAlert, ShieldCheck, UsersRound, X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  ReleaseCandidatesDocument, ReleaseCutoversDocument, ReleaseEvidenceDocument,
  ReleaseMigrationDocument, ReleaseOverviewDocument, ReleaseRestoreDocument, ReleaseUatDocument,
} from "../packages/api-contracts/generated/typescript/release-readiness-client";
import {
  connectReleaseRuntime, type ConnectedReleaseRuntime, type ReleaseRuntimeCredentials,
} from "./release-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type ReleaseTab = "migration" | "hardening" | "uat" | "cutover";
type GateTone = "green" | "blue" | "amber" | "rose" | "neutral";
type RuntimeState = { loading: boolean; error: string };
type ReleaseDocuments = {
  overview?: ReleaseOverviewDocument;
  migrations?: ReleaseMigrationDocument;
  evidence?: ReleaseEvidenceDocument;
  restores?: ReleaseRestoreDocument;
  uat?: ReleaseUatDocument;
  candidates?: ReleaseCandidatesDocument;
  cutovers?: ReleaseCutoversDocument;
};

const emptyState: RuntimeState = { loading: false, error: "" };
const tabs: Array<{ id: ReleaseTab; label: string; icon: typeof ShieldCheck }> = [
  { id: "migration", label: "Migration rehearsal", icon: DatabaseBackup },
  { id: "hardening", label: "Hardening & SLO", icon: ShieldCheck },
  { id: "uat", label: "UAT & evidence", icon: ClipboardCheck },
  { id: "cutover", label: "Cutover & rollback", icon: RotateCcw },
];

function GatePill({ tone = "neutral", children }: { tone?: GateTone; children: React.ReactNode }) {
  return <span className={`rel-pill rel-pill-${tone}`}>{children}</span>;
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function date(value: string | null | undefined): string {
  return value ? new Date(value).toLocaleString("en-PK", { dateStyle: "medium", timeStyle: "short" }) : "—";
}

function statusTone(status: string): GateTone {
  if (["passed", "signed", "approved", "reconciled", "accepted", "authorized", "completed"].includes(status)) return "green";
  if (["failed", "rejected", "blocked", "no_go", "expired"].includes(status)) return "rose";
  if (["pending", "quarantined", "draft", "recorded"].includes(status)) return "amber";
  return "blue";
}

function ReleaseRuntimeModal({ open, onClose, onConnected }: {
  open: boolean; onClose: () => void; onConnected: (runtime: ConnectedReleaseRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<ReleaseRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "",
  });
  const [state, setState] = useState(emptyState);
  if (!open) return null;
  const update = (key: keyof ReleaseRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectReleaseRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect release governance." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect production readiness runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><ShieldCheck size={20} /></span><div><strong>Connect release governance</strong><small>Use an authorized, MFA-protected migration or release account.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label className="wide"><span>Campus UUID (optional)</span><input value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
      </div>
      <div className="sis-form-notice"><LockKeyhole size={16} /><span>Password and bearer token stay in memory only. Evidence checksums, actor hashes, backup references and infrastructure secrets are never returned by this workspace.</span></div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button disabled={state.loading}>{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect authorized role</button></div>
    </form>
  </div>;
}

function SourceBoundary({ onConnect }: { onConnect: () => void }) {
  const source = [
    ["9 / 9", "Source-connected verticals", "Final read adapter included", ShieldCheck, "green"],
    ["397", "API operations", "72 minimum-disclosure reads", BadgeCheck, "violet"],
    ["0 / 9", "Runtime-accepted verticals", "External execution pending", Activity, "amber"],
    ["7", "Shared launch gates", "All remain fail-closed", ShieldAlert, "rose"],
  ] as const;
  return <div className="rel-stack">
    <section className="rel-metric-grid">{source.map(([value, label, detail, Icon, tone]) => <article className="panel rel-metric" key={label}><span className={`rel-icon ${tone}`}><Icon size={19} /></span><small>{label}</small><strong>{value}</strong><em>{detail}</em></article>)}</section>
    <section className="rel-two-column">
      <article className="panel rel-rehearsal"><div className="rel-panel-head"><div><h2>Final source vertical is ready to connect</h2><p>Seven staff-only reads cover migration, assurance, restore, UAT, candidates and cutover state.</p></div><GatePill tone="blue">Runtime required</GatePill></div><div className="rel-wave-list">{[
        ["01", "Migration reconciliation", "Counts, controls and blockers without checksum material"],
        ["02", "Runtime assurance", "Security, performance, accessibility and provider outcomes"],
        ["03", "Restore & UAT", "RPO/RTO, control totals and four role cohorts"],
        ["04", "Candidate governance", "Expiry, approval and maker-checker lifecycle"],
        ["05", "Cutover & rollback", "Bounded plan, step state and fail-closed decisions"],
      ].map(([step, title, detail]) => <div key={step}><span>{step}</span><span><strong>{title}</strong><small>{detail}</small></span><GatePill tone="green">Source ready</GatePill></div>)}</div><button className="rel-primary" onClick={onConnect}><Cable size={16} /> Connect authorized runtime</button></article>
      <article className="panel rel-proof-card"><div className="rel-panel-head"><div><h2>What remains after this checkpoint</h2><p>Production completion is executable evidence, not interface breadth</p></div><LockKeyhole size={18} /></div>{[
        ["Runtime stack", "Laravel, PostgreSQL, Valkey, queues and tenant-isolated storage"],
        ["Approved data", "Full Smart School mapping, control totals and exception resolution"],
        ["Providers & devices", "Payments, messaging, live classes, biometrics, GPS and mobile stores"],
        ["Assurance", "Security, performance, accessibility, backup/restore and disaster recovery"],
        ["Launch authority", "Authenticated cohort UAT, VPS rehearsal and separately approved cutover"],
      ].map(([title, detail]) => <div key={title}><span><ShieldAlert size={16} /></span><span><strong>{title}</strong><small>{detail}</small></span></div>)}</article>
    </section>
    <section className="family-runtime-note"><ShieldCheck size={16} /><div><strong>Connected mode never substitutes rehearsal data</strong><p>Denied, empty, stale and failed reads remain visible as those exact states; this screen cannot execute live cutover.</p></div></section>
  </div>;
}

function MigrationView({ overview, document }: { overview: ReleaseOverviewDocument; document: ReleaseMigrationDocument }) {
  const summary = overview.data.attributes.migration;
  const rows = document.data.attributes.rehearsals;
  return <div className="rel-stack"><section className="rel-metric-grid">{[
    [summary.rehearsals, "Rehearsals", "Tenant-scoped records", DatabaseBackup, "violet"],
    [summary.reconciled, "Reconciled", "Control totals matched", CheckCircle2, "green"],
    [summary.blocking_items, "Blocking items", "Must reach zero", ShieldAlert, summary.blocking_items ? "amber" : "green"],
    [rows.length, "Visible records", "Authorized role only", LockKeyhole, "blue"],
  ].map(([value, label, detail, Icon, tone]) => { const I = Icon as typeof DatabaseBackup; return <article className="panel rel-metric" key={String(label)}><span className={`rel-icon ${tone}`}><I size={19} /></span><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></article>; })}</section>
    <section className="panel rel-hardening-table"><div className="rel-panel-head"><div><h2>Connected migration reconciliation</h2><p>Source and target counts are visible; IDs, keys, checksums and actor evidence remain server-side.</p></div><GatePill tone="green">API connected</GatePill></div><div className="rel-table-head"><span>Source / mapping</span><span>Rows</span><span>Controls</span><span>Status</span></div>{rows.map((row) => <div className="rel-table-row" key={row.id}><strong>{row.source_system}<small>{row.mapping_version} · {date(row.rehearsed_at)}</small></strong><span>{row.source_row_count} → {row.target_row_count}</span><span>{row.passed_control_count}/{row.control_count} passed · {row.blocking_item_count} blockers</span><GatePill tone={statusTone(row.status)}>{titleCase(row.status)}</GatePill></div>)}{rows.length === 0 && <div className="fin-empty-state"><DatabaseBackup size={24} /><strong>No rehearsal is visible</strong><small>No authorized migration evidence exists for this tenant.</small></div>}</section></div>;
}

function HardeningView({ overview, evidence, restores }: { overview: ReleaseOverviewDocument; evidence: ReleaseEvidenceDocument; restores: ReleaseRestoreDocument }) {
  const gates = Object.entries(overview.data.attributes.runtime_gate);
  return <div className="rel-stack"><section className="rel-three-grid"><article className="panel rel-slo-card"><div><span className="rel-icon green"><Gauge size={18} /></span><GatePill tone="green">Defined</GatePill></div><h3>Service objective</h3><strong>99.9%</strong><p>Monthly availability objective with burn-rate alerts, incident ownership and rollback triggers.</p></article><article className="panel rel-slo-card"><div><span className="rel-icon blue"><Activity size={18} /></span><GatePill tone="blue">{overview.data.attributes.assurance.passed_evidence_runs}/{overview.data.attributes.assurance.evidence_runs}</GatePill></div><h3>Assurance evidence</h3><strong>{evidence.data.attributes.runs.length}</strong><p>Runtime, isolation, performance, accessibility and provider-resilience rows visible.</p></article><article className="panel rel-slo-card"><div><span className="rel-icon amber"><CloudCog size={18} /></span><GatePill tone="amber">External</GatePill></div><h3>Restore drills</h3><strong>{restores.data.attributes.drills.length}</strong><p>{overview.data.attributes.assurance.passed_restore_drills} passed drill(s); real encrypted restore remains an infrastructure gate.</p></article></section>
    <section className="panel rel-hardening-table"><div className="rel-panel-head"><div><h2>Connected assurance register</h2><p>Outcomes are visible without result checksums, actor hashes or provider references.</p></div><GatePill tone="green">API connected</GatePill></div><div className="rel-table-head"><span>Evidence</span><span>Environment</span><span>Scenarios</span><span>Status</span></div>{evidence.data.attributes.runs.map((row) => <div className="rel-table-row" key={row.id}><strong>{titleCase(row.evidence_type)}<small>{date(row.executed_at)}</small></strong><span>{titleCase(row.environment)}{row.p95_latency_ms != null ? ` · p95 ${row.p95_latency_ms}ms` : ""}</span><span>{row.passed_scenario_count}/{row.scenario_count} passed · {row.critical_failure_count} critical</span><GatePill tone={statusTone(row.status)}>{titleCase(row.status)}</GatePill></div>)}{evidence.data.attributes.runs.length === 0 && <div className="fin-empty-state"><ShieldCheck size={24} /><strong>No assurance run is visible</strong><small>Runtime evidence has not been recorded for this tenant.</small></div>}</section>
    <section className="rel-runtime-gates">{gates.map(([key, value]) => <article className="panel" key={key}>{value === "passed" ? <CheckCircle2 size={16} /> : <ShieldAlert size={16} />}<span><strong>{titleCase(key)}</strong><small>{titleCase(value)}</small></span><GatePill tone={value === "passed" ? "green" : "amber"}>{value === "passed" ? "Passed" : "Required"}</GatePill></article>)}</section>
    {restores.data.attributes.drills.length > 0 && <section className="panel rel-hardening-table"><div className="rel-panel-head"><div><h2>Restore evidence</h2><p>Backup locations and verification identities are withheld.</p></div><DatabaseBackup size={18} /></div><div className="rel-table-head"><span>Restored</span><span>RPO target</span><span>RTO target</span><span>Status</span></div>{restores.data.attributes.drills.map((row) => <div className="rel-table-row" key={row.id}><strong>{date(row.restored_at)}</strong><span>{Math.ceil(row.measured_rpo_seconds / 60)} minutes</span><span>{Math.ceil(row.measured_rto_seconds / 60)} minutes · totals {row.control_totals_match ? "matched" : "drifted"}</span><GatePill tone={statusTone(row.status)}>{titleCase(row.status)}</GatePill></div>)}</section>}
  </div>;
}

function UatView({ overview, document }: { overview: ReleaseOverviewDocument; document: ReleaseUatDocument }) {
  const rows = document.data.attributes.signoffs;
  const required = document.data.attributes.required_cohorts;
  return <div className="rel-stack"><section className="rel-uat-summary"><article className="panel"><span><UsersRound size={19} /></span><div><small>Role cohorts</small><strong>{overview.data.attributes.uat.signed_cohorts} / {required} signed</strong><p>Administrator, academic, finance and family journeys</p></div></article><article className="panel"><span><ClipboardCheck size={19} /></span><div><small>Journey evidence</small><strong>{rows.reduce((sum, row) => sum + row.passed_journey_count, 0)} / {rows.reduce((sum, row) => sum + row.journey_count, 0)} passed</strong><p>Authenticated sign-off required</p></div></article><article className="panel"><span><ShieldAlert size={19} /></span><div><small>Blocking defects</small><strong>{overview.data.attributes.uat.blocking_defects}</strong><p>Any blocker keeps release NO-GO</p></div></article></section>
    <section className="panel rel-uat-panel"><div className="rel-panel-head"><div><h2>Connected UAT sign-off register</h2><p>Signer hashes and evidence checksums remain immutable and undisclosed.</p></div><GatePill tone={rows.length === required && rows.every((row) => row.status === "signed") ? "green" : "amber"}>{rows.length}/{required} cohorts</GatePill></div>{rows.map((row) => <div className="rel-uat-row" key={row.id}><span className={`rel-avatar ${row.status === "signed" ? "signed" : ""}`}>{row.cohort.split("_").map((word) => word[0]).slice(0, 2).join("").toUpperCase()}</span><span><strong>{titleCase(row.cohort)}</strong><small>{row.passed_journey_count}/{row.journey_count} journeys · signed {date(row.signed_at)}</small></span><GatePill tone={statusTone(row.status)}>{titleCase(row.status)}</GatePill><button disabled>{row.blocking_defect_count} blockers</button></div>)}{rows.length === 0 && <div className="fin-empty-state"><UsersRound size={24} /><strong>No UAT sign-off is visible</strong><small>Production approval cannot be inferred from the source demonstration.</small></div>}</section></div>;
}

function CutoverView({ overview, candidates, cutovers }: { overview: ReleaseOverviewDocument; candidates: ReleaseCandidatesDocument; cutovers: ReleaseCutoversDocument }) {
  const latestPlan = cutovers.data.attributes.plans[0];
  const latestDecision = latestPlan ? cutovers.data.attributes.decisions.find((row) => row.release_cutover_plan_id === latestPlan.id) : undefined;
  const ready = overview.data.attributes.cutover.go_decisions > 0 && Object.values(overview.data.attributes.runtime_gate).every((gate) => gate !== "pending_external");
  return <div className="rel-stack"><section className="panel rel-cutover-hero"><div><span><RotateCcw size={22} /></span><div><small>GO / NO-GO CONTROL</small><h2>{ready ? "Authorized decision evidence exists" : "Production release remains blocked"}</h2><p>Live cutover cannot be triggered from this review UI. Connected evidence remains separate from migration, traffic switching and rollback execution.</p></div></div><GatePill tone={ready ? "green" : "rose"}>{ready ? "Evidence ready" : "NO-GO"}</GatePill></section>
    <section className="rel-two-column"><article className="panel rel-cutover-plan"><div className="rel-panel-head"><div><h2>Connected cutover plans</h2><p>Bounded windows and step state · executable command checksums withheld</p></div><GatePill tone="green">API connected</GatePill></div>{cutovers.data.attributes.plans.map((plan) => <div key={plan.id}><span>{date(plan.scheduled_at).split(",")[0]}</span><span><strong>{titleCase(plan.status)} · {plan.timezone}</strong><small>{plan.read_only_window_minutes} minute read-only window · {cutovers.data.attributes.steps.filter((row) => row.release_cutover_plan_id === plan.id && row.status === "completed").length}/{cutovers.data.attributes.steps.filter((row) => row.release_cutover_plan_id === plan.id).length} steps complete</small></span><CheckCircle2 size={16} /></div>)}{cutovers.data.attributes.plans.length === 0 && <div className="fin-empty-state"><RotateCcw size={24} /><strong>No cutover plan is visible</strong><small>No authorized plan exists; production remains blocked.</small></div>}</article>
      <article className="panel rel-rollback-card"><div className="rel-panel-head"><div><h2>Candidate & decision state</h2><p>Maker-checker lifecycle without artifact or actor hashes</p></div><ShieldAlert size={18} /></div>{candidates.data.attributes.candidates.map((row) => <div key={row.id}><span><strong>{row.version}</strong><small>Evidence expires {date(row.evidence_expires_at)}</small></span><GatePill tone={statusTone(row.status)}>{titleCase(row.status)}</GatePill></div>)}{candidates.data.attributes.candidates.length === 0 && <div className="fin-empty-state"><BadgeCheck size={22} /><strong>No candidate is visible</strong><small>A reconciled rehearsal and current evidence are required first.</small></div>}{latestDecision && <p className="rel-inline-proof"><ShieldAlert size={15} />Latest decision: {titleCase(latestDecision.decision)} · {titleCase(latestDecision.reason_code)}</p>}</article></section>
    <section className="family-runtime-note"><LockKeyhole size={16} /><div><strong>Live cutover trigger available: {String(cutovers.data.attributes.live_cutover_trigger_available)}</strong><p>Traffic changes remain outside the review client and require separately authorized infrastructure execution.</p></div></section>
  </div>;
}

function LockedView({ onConnect }: { onConnect: () => void }) {
  return <div className="fin-empty-state"><LockKeyhole size={24} /><strong>This release view is not authorized</strong><small>Other successfully loaded views remain available without rehearsal fallback.</small><button className="rel-primary" onClick={onConnect}><Cable size={15} /> Change authorized role</button></div>;
}

export default function ReleaseWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<ReleaseTab>("migration");
  const [runtime, setRuntime] = useState<ConnectedReleaseRuntime | null>(null);
  const [documents, setDocuments] = useState<ReleaseDocuments>({});
  const [modal, setModal] = useState(false);
  const [state, setState] = useState(emptyState);
  const title = useMemo(() => tabs.find((item) => item.id === tab)?.label ?? "Production readiness", [tab]);
  const load = useCallback(async (connected: ConnectedReleaseRuntime) => {
    setState({ loading: true, error: "" });
    const results = await Promise.allSettled([
      connected.client.getOverview(), connected.client.listMigrationRehearsals(), connected.client.listEvidenceRuns(),
      connected.client.listRestoreDrills(), connected.client.listUatSignoffs(), connected.client.listCandidates(),
      connected.client.listCutoverPlans(),
    ]);
    const keys: Array<keyof ReleaseDocuments> = ["overview", "migrations", "evidence", "restores", "uat", "candidates", "cutovers"];
    const next: ReleaseDocuments = {};
    const errors: string[] = [];
    results.forEach((result, index) => {
      if (result.status === "fulfilled") Object.assign(next, { [keys[index]]: result.value });
      else errors.push(result.reason instanceof Error ? result.reason.message : `Unable to load ${keys[index]}.`);
    });
    setDocuments(next);
    setState({ loading: false, error: errors.length === results.length ? errors[0] : errors.length ? `${errors.length} restricted view${errors.length === 1 ? "" : "s"} could not be loaded.` : "" });
  }, []);
  const connect = async (connected: ConnectedReleaseRuntime) => { setRuntime(connected); await load(connected); };
  const disconnect = () => { setRuntime(null); setDocuments({}); setState(emptyState); };
  const tabAvailable = { migration: documents.overview && documents.migrations, hardening: documents.overview && documents.evidence && documents.restores, uat: documents.overview && documents.uat, cutover: documents.overview && documents.candidates && documents.cutovers } as Record<ReleaseTab, unknown>;

  return <div className="release-workspace">
    <ReleaseRuntimeModal open={modal} onClose={() => setModal(false)} onConnected={connect} />
    <header className="rel-heading"><div><span className="rel-heading-mark"><ShieldCheck size={23} /></span><div><div className="rel-eyebrow">Phase 10 · release governance <i /> 12 August 2026</div><h1>{title}</h1><p>Migration truth, security assurance, UAT evidence, recovery drills and fail-closed cutover governance.</p></div></div><div className="rel-heading-actions"><GatePill tone={runtime ? "green" : "blue"}>{runtime ? "API connected" : "9/9 source verticals"}</GatePill>{runtime ? <button onClick={disconnect}>Disconnect</button> : <button onClick={() => setModal(true)}><Cable size={15} /> Connect</button>}<button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button></div></header>
    <section className="rel-truth-banner"><span><ShieldAlert size={18} /></span><div><strong>Source-complete is not production-ready</strong><small>Nine verticals have source-connected read boundaries. Zero verticals have yet passed real Laravel/PostgreSQL/Valkey, approved-data and authenticated operational acceptance.</small></div><GatePill tone="amber">Production NO-GO</GatePill></section>
    <nav className="rel-tabs" aria-label="Production readiness sections">{tabs.map((item) => { const Icon = item.icon; return <button className={tab === item.id ? "active" : ""} key={item.id} onClick={() => setTab(item.id)}><Icon size={16} /><span>{item.label}</span></button>; })}</nav>
    {state.loading && <div className="ops-loading"><LoaderCircle className="spin" size={22} /><span>Loading authorized release evidence…</span></div>}
    {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span>{runtime && <button onClick={() => load(runtime)}><RefreshCcw size={14} /> Retry</button>}</div>}
    {!runtime && <SourceBoundary onConnect={() => setModal(true)} />}
    {runtime && !state.loading && tab === "migration" && documents.overview && documents.migrations && <MigrationView overview={documents.overview} document={documents.migrations} />}
    {runtime && !state.loading && tab === "hardening" && documents.overview && documents.evidence && documents.restores && <HardeningView overview={documents.overview} evidence={documents.evidence} restores={documents.restores} />}
    {runtime && !state.loading && tab === "uat" && documents.overview && documents.uat && <UatView overview={documents.overview} document={documents.uat} />}
    {runtime && !state.loading && tab === "cutover" && documents.overview && documents.candidates && documents.cutovers && <CutoverView overview={documents.overview} candidates={documents.candidates} cutovers={documents.cutovers} />}
    {runtime && !state.loading && !tabAvailable[tab] && <LockedView onConnect={() => setModal(true)} />}
  </div>;
}
