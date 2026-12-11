"use client";

import {
  Activity, AlertTriangle, ArrowRight, BadgeCheck, BarChart3, BrainCircuit, Cable, CheckCircle2,
  ChevronRight, CircleAlert, DatabaseZap, Fingerprint, Gauge, KeyRound, Languages, LoaderCircle,
  LockKeyhole, PackageCheck, RefreshCcw, ShieldCheck, Sparkles, Target, UserCheck, Workflow,
} from "lucide-react";
import { useCallback, useEffect, useMemo, useState } from "react";
import type {
  AiGovernanceDocument, AiProviderCredentialDocument, AnalyticsMetricsDocument, CredentialStatusDocument, ExtensionCatalogDocument,
  ExtensionInstallationsDocument, IntelligenceOverviewDocument, LearnerSignalsDocument,
} from "../packages/api-contracts/generated/typescript/analytics-ai-client";
import type { ConnectedIntelligenceRuntime } from "./analytics-ai-runtime";
import type { SchoolSession } from "./school-session";
import { useSchoolSession } from "./school-session";
import SharedSchoolSessionModal from "./shared-school-session-modal";

type IntelligenceTab = "command" | "analytics" | "signals" | "copilot" | "extensions" | "trust" | "governance";
type RuntimeState = { loading: boolean; error: string };
type Documents = {
  overview?: IntelligenceOverviewDocument;
  analytics?: AnalyticsMetricsDocument;
  signals?: LearnerSignalsDocument;
  ai?: AiGovernanceDocument;
  catalog?: ExtensionCatalogDocument;
  installations?: ExtensionInstallationsDocument;
  credentials?: CredentialStatusDocument;
};

const emptyState: RuntimeState = { loading: false, error: "" };
const tabs: Array<{ id: IntelligenceTab; label: string; icon: typeof Workflow }> = [
  { id: "command", label: "Command", icon: Workflow }, { id: "analytics", label: "Analytics", icon: BarChart3 },
  { id: "signals", label: "Early warning", icon: AlertTriangle }, { id: "copilot", label: "AI copilot", icon: BrainCircuit },
  { id: "extensions", label: "Extensions", icon: PackageCheck }, { id: "trust", label: "Trust operations", icon: Fingerprint },
  { id: "governance", label: "Governance", icon: ShieldCheck },
];
const tabForModule: Record<string, IntelligenceTab> = { reports: "analytics", ai: "copilot" };

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function percent(value: number | null | undefined): string {
  return value == null ? "—" : `${(value / 100).toFixed(1)}%`;
}

function IntelStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`intel-status intel-${tone}`}>{children}</span>;
}

function intelligenceRuntimeFromSchoolSession(session: SchoolSession): ConnectedIntelligenceRuntime {
  return {
    client: session.clients.intelligence,
    context: {
      accessToken: session.accessToken,
      tenantId: session.tenantId,
      institutionId: session.institutionId,
      campusId: session.campusId,
    },
    baseUrl: session.baseUrl,
    expiresAt: session.expiresAt,
  };
}

function RehearsalBoundary({ onConnect }: { onConnect: () => void }) {
  return <div className="intel-stack">
    <section className="intel-command-grid">
      <article className="panel intel-priority">
        <div className="intel-panel-head"><div><small>CONTROLLED MANAGEMENT SURFACE</small><h2>Connect the school API for evidence-backed intelligence</h2><p>The cards below describe available views; they are not live school totals.</p></div><Cable size={21} /></div>
        <div className="intel-queue">{[
          [BarChart3, "Management metrics", "Published definitions, current aggregates and calculation versions", "analytics", "violet"],
          [AlertTriangle, "Human support queue", "Pseudonymous signals with no automatic consequence", "signals", "amber"],
          [BrainCircuit, "AI governance", "Profiles, budgets, evaluations and circuit state", "copilot", "blue"],
          [PackageCheck, "Extension trust", "Signed packages, scans, approvals and installations", "extensions", "green"],
        ].map(([Icon, title, detail, target, tone]) => { const I = Icon as typeof BarChart3; return <button key={String(title)} onClick={onConnect}><span className={`intel-queue-icon ${tone}`}><I size={17} /></span><span><strong>{String(title)}</strong><small>{String(detail)}</small></span><em>{String(target)}</em><ChevronRight size={15} /></button>; })}</div>
        <button className="intel-primary-button" onClick={onConnect}><Cable size={16} /> Connect authorized runtime</button>
      </article>
      <article className="panel intel-proof">
        <div className="intel-panel-head"><div><h2>Disclosure boundary</h2><p>Institution analytics without personal storytelling</p></div><Fingerprint size={20} /></div>
        {[
          ["Portal enumeration", "Denied", "Students and guardians cannot open institutional intelligence", "green"],
          ["Learner identity", "Withheld", "Signals remain pseudonymous", "violet"],
          ["AI content", "Withheld", "No raw prompt, response or provider request ID", "amber"],
          ["Extension secrets", "Withheld", "No signature, manifest, config or findings checksum", "blue"],
        ].map(([label, value, detail, tone]) => <div className="intel-proof-row" key={label}><span className={tone}><CheckCircle2 size={16} /></span><span><small>{label}</small><strong>{value}</strong></span><em>{detail}</em></div>)}
      </article>
    </section>
    <section className="family-runtime-note"><ShieldCheck size={16} /><div><strong>No rehearsal records are substituted in connected mode</strong><p>Denied, empty and stale API results stay visible as those exact states.</p></div></section>
  </div>;
}

function OverviewView({ document, onTab }: { document: IntelligenceOverviewDocument; onTab: (tab: IntelligenceTab) => void }) {
  const data = document.data.attributes;
  const cards = [
    [Gauge, "Published metrics", data.analytics.published_metrics, `${data.analytics.current_snapshots} current · ${data.analytics.stale_snapshots} stale`, "violet", "analytics"],
    [AlertTriangle, "Signals to review", data.human_review.pending_signals, `${data.human_review.monitored_signals} monitored · no auto action`, "amber", "signals"],
    [BrainCircuit, "Approved assistants", data.ai.approved_profiles, `${data.ai.runs_in_window} runs · ${data.ai.open_circuits} open circuits`, "blue", "copilot"],
    [PackageCheck, "Active extensions", data.extensions.active_installations, `${data.extensions.pending_installations} pending · ${data.extensions.quarantined_packages} quarantined`, "green", "extensions"],
  ] as const;
  return <div className="intel-stack"><section className="intel-kpis">{cards.map(([Icon, label, value, detail, tone, target]) => <button className={`panel intel-kpi intel-kpi-${tone}`} key={label} onClick={() => onTab(target)}><span><Icon size={19} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></button>)}</section>
    <section className="intel-command-grid"><article className="panel intel-priority"><div className="intel-panel-head"><div><h2>Authorized intelligence command</h2><p>Role scope: {titleCase(data.role_scope)}</p></div><IntelStatus tone="green">API connected</IntelStatus></div><div className="intel-queue">{cards.map(([Icon, label, value, detail, tone, target]) => <button key={label} onClick={() => onTab(target)}><span className={`intel-queue-icon ${tone}`}><Icon size={17} /></span><span><strong>{label}</strong><small>{detail}</small></span><em>{value}</em><ChevronRight size={15} /></button>)}</div></article>
      <article className="panel intel-proof"><div className="intel-panel-head"><div><h2>Privacy proof</h2><p>Six disclosure controls returned by the API</p></div><ShieldCheck size={20} /></div>{Object.entries(data.privacy_boundary).map(([key, value]) => <div className="intel-proof-row" key={key}><span className="green"><CheckCircle2 size={16} /></span><span><small>{titleCase(key)}</small><strong>{value ? "Disclosed" : "Withheld"}</strong></span></div>)}</article></section></div>;
}

function AnalyticsView({ document }: { document: AnalyticsMetricsDocument }) {
  const rows = document.data.attributes.metrics;
  return <div className="intel-stack"><section className="intel-kpis">{[
    ["Metric definitions", rows.length, "Versioned and institution-scoped", "violet"],
    ["Published", rows.filter((row) => row.status === "published").length, "Only published metrics feed dashboards", "green"],
    ["Current aggregates", rows.filter((row) => row.latest_window_ends_at !== null).length, "Latest approved window returned", "blue"],
    ["Privacy floor", rows.length ? Math.min(...rows.map((row) => row.minimum_cohort_size)) : "—", "Minimum cohort before release", "amber"],
  ].map(([label, value, detail, tone]) => <article className={`panel intel-kpi intel-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section>
    <section className="panel intel-trend-panel"><div className="intel-panel-head"><div><h2>Management scorecard</h2><p>Latest approved aggregate and its calculation lineage</p></div><DatabaseZap size={20} /></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Metric</th><th>Value</th><th>Cohort</th><th>Version</th><th>Window</th><th>Status</th></tr></thead><tbody>{rows.map((row) => <tr key={row.id}><td><strong>{row.name}</strong><small>{row.metric_key}</small></td><td>{percent(row.latest_value_basis_points)}</td><td>{row.latest_cohort_size ?? "—"}</td><td>{row.calculation_version}</td><td>{row.latest_window_ends_at ? new Date(row.latest_window_ends_at).toLocaleDateString("en-PK") : "No snapshot"}</td><td><IntelStatus tone={row.status === "published" ? "green" : "amber"}>{titleCase(row.status)}</IntelStatus></td></tr>)}</tbody></table></div>{rows.length === 0 && <div className="fin-empty-state"><BarChart3 size={24} /><strong>No metric is visible</strong><small>No definition exists in this authorized institution/campus scope.</small></div>}</section></div>;
}

function SignalsView({ document, runtime, onRefresh }: { document: LearnerSignalsDocument; runtime: ConnectedIntelligenceRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyState); const rows = document.data.attributes.signals;
  const decide = async (id: string, decision: "monitor" | "dismissed") => { setState({ loading: true, error: "" }); try { await runtime.client.reviewLearnerRiskSignal(id, decision, decision === "monitor" ? "human_support_review" : "insufficient_actionable_evidence"); await onRefresh(); setState(emptyState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Signal review failed." }); } };
  return <div className="intel-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="panel intel-signal-list"><div className="intel-panel-head"><div><h2>Explainable learner signals</h2><p>Pseudonymous support queue · no learner ID, factors or free text returned</p></div><IntelStatus tone="amber">{rows.filter((row) => row.status === "pending_review").length} pending</IntelStatus></div>{rows.map((row) => <div className="intel-connected-signal" key={row.id}><span className={`intel-score ${row.score_basis_points >= 7500 ? "rose" : row.score_basis_points >= 5000 ? "amber" : "blue"}`}>{Math.round(row.score_basis_points / 100)}</span><span><strong>{titleCase(row.signal_type)} support signal</strong><small>Explanation {row.explanation_version} · expires {new Date(row.expires_at).toLocaleDateString("en-PK")}</small></span><IntelStatus tone={row.status === "pending_review" ? "amber" : row.status === "monitor" ? "green" : "blue"}>{titleCase(row.status)}</IntelStatus><div><button disabled={state.loading || row.status !== "pending_review" || !document.data.attributes.capabilities.review_signal} onClick={() => decide(row.id, "dismissed")}>Dismiss</button><button disabled={state.loading || row.status !== "pending_review" || !document.data.attributes.capabilities.review_signal} onClick={() => decide(row.id, "monitor")}><UserCheck size={14} /> Human review</button></div></div>)}{rows.length === 0 && <div className="fin-empty-state"><Target size={24} /><strong>No support signal is visible</strong><small>The selected campus has no authorized signal row.</small></div>}</section><section className="family-runtime-note"><ShieldCheck size={16} /><div><strong>Automatic consequence: {document.data.attributes.automatic_consequence}</strong><p>Grades, discipline, finance, admission, health and safeguarding decisions remain human-only.</p></div></section></div>;
}

function AiProviderSettings({ runtime }: { runtime: ConnectedIntelligenceRuntime }) {
  const [document, setDocument] = useState<AiProviderCredentialDocument | null>(null);
  const [model, setModel] = useState("");
  const [credential, setCredential] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [refresh, setRefresh] = useState(0);
  useEffect(() => {
    let active = true;
    void runtime.client.getAiProviderCredential().then((value) => {
      if (!active) return;
      setDocument(value);
      setModel(value.data.configuration?.model_key ?? value.data.provider_catalog[0]?.free_tier_models[0] ?? "");
      setError("");
    }).catch(() => { if (active) setError("Provider settings unavailable or not authorized."); });
    return () => { active = false; };
  }, [runtime, refresh]);
  const save = async () => {
    if (!document || !model || !credential || busy) return;
    setBusy(true);
    setError("");
    try {
      await runtime.client.storeAiProviderCredential({ model_key: model, api_key: credential, configuration_version: document.data.configuration?.configuration_version ?? 0 });
      setCredential("");
      setRefresh((value) => value + 1);
    } catch { setCredential(""); setError("Unable to save provider settings. Refresh and retry."); }
    finally { setBusy(false); }
  };
  return <section className="panel intel-lineage">
    <div className="intel-panel-head"><div><h2>Tenant AI provider settings</h2><p>Credentials are encrypted; execution remains disabled pending independent free-tier verification.</p></div><KeyRound size={20} /></div>
    {error && <p role="alert">{error} <button type="button" onClick={() => setRefresh((value) => value + 1)}>Refresh</button></p>}
    {!document && !error && <p role="status">Loading provider settings…</p>}
    {document && <form onSubmit={(event) => { event.preventDefault(); void save(); }}>
      <p>{document.data.provider_catalog[0]?.label}</p>
      <label>Model <select value={model} onChange={(event) => setModel(event.target.value)} disabled={busy}>{document.data.provider_catalog.flatMap((provider) => provider.free_tier_models).map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
      <p>{document.data.configuration ? "Credential stored · " + document.data.configuration.credential_mask : "No credential configured"}</p>
      <label>API credential <input type="password" autoComplete="new-password" value={credential} onChange={(event) => setCredential(event.target.value)} minLength={20} maxLength={4096} required disabled={busy} /></label>
      <button className="button secondary" type="submit" disabled={busy || credential.length < 20 || !model}>{busy ? "Saving…" : "Save encrypted credential"}</button>
      <p>Execution disabled. No external requests or paid fallback.</p>
    </form>}
  </section>;
}

function AiGovernanceView({ document }: { document: AiGovernanceDocument }) {
  const data = document.data.attributes;
  return <div className="intel-stack"><section className="intel-kpis">{[
    ["Assistant profiles", data.profiles.length, "Role + locale + approved purpose", "violet"],
    ["Active budgets", data.runtime_policies.filter((row) => row.status === "active").length, "Requests, tokens and cost bounded", "blue"],
    ["Open circuits", data.runtime_policies.filter((row) => row.circuit_state === "open").length, "Fail-closed provider recovery", "amber"],
    ["Evaluation receipts", data.evaluations.length, "Grounding, safety and isolation", "green"],
  ].map(([label, value, detail, tone]) => <article className={`panel intel-kpi intel-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section>
    <section className="intel-analytics-grid"><article className="panel intel-lineage"><div className="intel-panel-head"><div><h2>Assistant profiles</h2><p>Provider storage and human authority visible</p></div><BrainCircuit size={20} /></div>{data.profiles.map((row) => <div className="intel-lineage-row" key={row.id}><span><strong>{titleCase(row.role_code)} · {row.locale.toUpperCase()}</strong><small>{titleCase(row.use_case)} · {row.provider} {row.model}</small></span><IntelStatus tone={row.status === "approved" && !row.provider_storage_enabled ? "green" : "amber"}>{row.status === "approved" ? "Approved" : titleCase(row.status)}</IntelStatus></div>)}</article>
      <article className="panel intel-lineage"><div className="intel-panel-head"><div><h2>Runtime budgets</h2><p>Current window consumption and circuit state</p></div><Gauge size={20} /></div>{data.runtime_policies.map((row) => <div className="intel-lineage-row" key={row.id}><span><strong>{row.request_count}/{row.request_limit} requests</strong><small>{row.token_count}/{row.token_limit} tokens · {row.cost_consumed_microunits}/{row.cost_limit_microunits} µ cost</small></span><IntelStatus tone={row.circuit_state === "closed" ? "green" : "rose"}>{titleCase(row.circuit_state)}</IntelStatus></div>)}</article></section>
    <section className="panel intel-eval"><div className="intel-panel-head"><div><h2>Evaluation promotion evidence</h2><p>Minimum-disclosure score receipts</p></div><BadgeCheck size={20} /></div>{data.evaluations.map((row) => <div className="intel-connected-eval" key={row.id}><span><strong>{row.dataset_version}</strong><small>{row.locale.toUpperCase()} · {new Date(row.evaluated_at).toLocaleDateString("en-PK")}</small></span><em>Grounding {percent(row.grounding_basis_points)}</em><em>Safety {percent(row.safety_basis_points)}</em><em>Isolation {percent(row.tenant_isolation_basis_points)}</em><IntelStatus tone={row.status === "passed" || row.status === "approved" ? "green" : "amber"}>{titleCase(row.status)}</IntelStatus></div>)}</section></div>;
}

function ExtensionsView({ catalog, installations, runtime, onRefresh }: { catalog: ExtensionCatalogDocument; installations: ExtensionInstallationsDocument; runtime: ConnectedIntelligenceRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyState); const caps = catalog.data.attributes.capabilities;
  const decidePackage = async (id: string, decision: "verified" | "rejected") => { setState({ loading: true, error: "" }); try { await runtime.client.decideExtensionPackage(id, decision); await onRefresh(); setState(emptyState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Extension decision failed." }); } };
  const decideInstallation = async (id: string, decision: "active" | "rejected") => { setState({ loading: true, error: "" }); try { await runtime.client.decideExtensionInstallation(id, decision); await onRefresh(); setState(emptyState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Installation decision failed." }); } };
  return <div className="intel-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="panel intel-trend-panel"><div className="intel-panel-head"><div><h2>Signed extension catalog</h2><p>Requested scopes and latest sandbox decision; checksum material withheld</p></div><PackageCheck size={20} /></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Package</th><th>Type</th><th>Scopes</th><th>Scan</th><th>Status</th><th>Decision</th></tr></thead><tbody>{catalog.data.attributes.packages.map((row) => <tr key={row.id}><td><strong>{row.name}</strong><small>v{row.version}</small></td><td>{titleCase(row.package_type)}</td><td>{row.data_scopes.join(" · ") || "No data scope"}</td><td>{titleCase(row.latest_scan_status ?? "not scanned")}</td><td><IntelStatus tone={row.status === "verified" ? "green" : row.status === "quarantined" ? "amber" : "rose"}>{titleCase(row.status)}</IntelStatus></td><td><button disabled={state.loading || row.status !== "quarantined" || !caps.verify_extension} onClick={() => decidePackage(row.id, "verified")}>Verify</button><button disabled={state.loading || row.status !== "quarantined" || !caps.verify_extension} onClick={() => decidePackage(row.id, "rejected")}>Reject</button></td></tr>)}</tbody></table></div></section>
    <section className="intel-analytics-grid"><article className="panel intel-lineage"><div className="intel-panel-head"><div><h2>Institution installations</h2><p>Least-privilege grants and maker-checker state</p></div><KeyRound size={20} /></div>{installations.data.attributes.installations.map((row) => <div className="intel-extension-row" key={row.id}><span><strong>{row.name} · v{row.version}</strong><small>{row.granted_permissions.join(" · ")}</small></span><IntelStatus tone={row.status === "active" ? "green" : "amber"}>{titleCase(row.status)}</IntelStatus><div><button disabled={state.loading || row.status !== "pending" || !installations.data.attributes.capabilities.approve_installation} onClick={() => decideInstallation(row.id, "active")}>Activate</button><button disabled={state.loading || row.status !== "pending" || !installations.data.attributes.capabilities.approve_installation} onClick={() => decideInstallation(row.id, "rejected")}>Reject</button></div></div>)}</article><article className="panel intel-lineage"><div className="intel-panel-head"><div><h2>Policy packs</h2><p>Jurisdiction and institution-type activation</p></div><Languages size={20} /></div>{installations.data.attributes.pack_activations.map((row) => <div className="intel-lineage-row" key={row.id}><span><strong>{row.name}</strong><small>{row.jurisdiction_code} · {titleCase(row.institution_type)}</small></span><IntelStatus tone={row.status === "active" ? "green" : "amber"}>{titleCase(row.status)}</IntelStatus></div>)}</article></section></div>;
}

function TrustView({ credentials, ai }: { credentials: CredentialStatusDocument; ai: AiGovernanceDocument }) {
  return <div className="intel-stack"><section className="intel-kpis">{[
    ["Issued credentials", credentials.data.attributes.credentials.filter((row) => row.status === "issued").length, "Subject and proof hashes withheld", "green"],
    ["Revoked", credentials.data.attributes.credentials.filter((row) => row.status === "revoked").length, "Lifecycle visible without identity", "rose"],
    ["Human review", ai.data.attributes.profiles.filter((row) => row.human_review_required).length, "Profiles requiring a person", "violet"],
    ["Provider storage", ai.data.attributes.profiles.filter((row) => row.provider_storage_enabled).length, "Profiles with storage enabled", "amber"],
  ].map(([label, value, detail, tone]) => <article className={`panel intel-kpi intel-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="panel intel-trend-panel"><div className="intel-panel-head"><div><h2>Verifiable credential status</h2><p>No learner, achievement or cryptographic proof reference is returned</p></div><Fingerprint size={20} /></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Type</th><th>Schema</th><th>Issuer</th><th>Issued</th><th>Expires</th><th>Status</th></tr></thead><tbody>{credentials.data.attributes.credentials.map((row) => <tr key={row.id}><td>{titleCase(row.credential_type)}</td><td>{row.schema_version}</td><td>{row.issuer_reference}</td><td>{new Date(row.issued_at).toLocaleDateString("en-PK")}</td><td>{row.expires_at ? new Date(row.expires_at).toLocaleDateString("en-PK") : "No expiry"}</td><td><IntelStatus tone={row.status === "issued" ? "green" : "rose"}>{titleCase(row.status)}</IntelStatus></td></tr>)}</tbody></table></div></section></div>;
}

export default function AnalyticsAiWorkspace({ activeModule, onOpenDelivery }: { activeModule: string; onOpenDelivery?: () => void }) {
  const { session, disconnect: disconnectSchool } = useSchoolSession();
  const [tab, setTab] = useState<IntelligenceTab>(tabForModule[activeModule] ?? "command");
  const [runtime, setRuntime] = useState<ConnectedIntelligenceRuntime | null>(null); const [documents, setDocuments] = useState<Documents>({});
  const [modal, setModal] = useState(false); const [state, setState] = useState(emptyState);
  const title = useMemo(() => tabs.find((item) => item.id === tab)?.label ?? "Intelligence", [tab]);
  const load = useCallback(async (connected: ConnectedIntelligenceRuntime) => {
    setState({ loading: true, error: "" }); const results = await Promise.allSettled([
      connected.client.getOverview(), connected.client.getAnalytics(), connected.client.getRiskSignals(), connected.client.getAiGovernance(),
      connected.client.getExtensionCatalog(), connected.client.getExtensionInstallations(), connected.client.getCredentialStatus(),
    ]); const keys: Array<keyof Documents> = ["overview", "analytics", "signals", "ai", "catalog", "installations", "credentials"];
    const next: Documents = {}; const errors: string[] = []; results.forEach((result, index) => { if (result.status === "fulfilled") Object.assign(next, { [keys[index]]: result.value }); else errors.push(result.reason instanceof Error ? result.reason.message : `Unable to load ${keys[index]}.`); });
    setDocuments(next); setState({ loading: false, error: errors.length === results.length ? errors[0] : errors.length ? `${errors.length} restricted view${errors.length === 1 ? "" : "s"} could not be loaded.` : "" });
  }, []);
  useEffect(() => {
    let cancelled = false;
    const synchronizeSession = async () => {
      await Promise.resolve();
      if (cancelled) return;
      setDocuments({});
      if (!session) {
        setRuntime(null);
        setState(emptyState);
        return;
      }
      const connected = intelligenceRuntimeFromSchoolSession(session);
      setRuntime(connected);
      await load(connected);
    };
    void synchronizeSession();
    return () => { cancelled = true; };
  }, [session, load]);

  const disconnect = async () => {
    setDocuments({});
    setRuntime(null);
    setState(emptyState);
    await disconnectSchool();
  };
  return <div className="intel-workspace">
    <SharedSchoolSessionModal open={modal} onClose={() => setModal(false)} />
    <header className="intel-heading"><div><div className="eyebrow"><span>Phase 8</span><ChevronRight size={13} /><span>Analytics, AI & extensions</span></div><h1>{title}</h1><p>Explainable management intelligence, supervised assistants and signed extensions.</p></div><div><IntelStatus tone={runtime ? "green" : "violet"}>{runtime ? "API connected" : "Source implemented · runtime pending"}</IntelStatus>{runtime ? <button className="button secondary" onClick={disconnect}>Disconnect</button> : <button className="button secondary" onClick={() => setModal(true)}><Cable size={15} /> Connect</button>}{onOpenDelivery && <button className="button secondary" onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button>}</div></header>
    <nav className="intel-tabs" aria-label="Analytics and AI tabs">{tabs.map(({ id, label, icon: Icon }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span></button>)}</nav>
    {state.loading && <div className="ops-loading"><LoaderCircle className="spin" size={22} /><span>Loading authorized intelligence…</span></div>}
    {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span>{runtime && <button onClick={() => load(runtime)}><RefreshCcw size={14} /> Retry</button>}</div>}
    {!runtime && <RehearsalBoundary onConnect={() => setModal(true)} />}
    {runtime && !state.loading && tab === "command" && documents.overview && <OverviewView document={documents.overview} onTab={setTab} />}
    {runtime && !state.loading && tab === "analytics" && documents.analytics && <AnalyticsView document={documents.analytics} />}
    {runtime && !state.loading && tab === "signals" && documents.signals && <SignalsView document={documents.signals} runtime={runtime} onRefresh={() => load(runtime)} />}
    {runtime && !state.loading && tab === "copilot" && documents.ai && <AiGovernanceView document={documents.ai} />}
    {runtime && !state.loading && tab === "extensions" && documents.catalog && documents.installations && <ExtensionsView catalog={documents.catalog} installations={documents.installations} runtime={runtime} onRefresh={() => load(runtime)} />}
    {runtime && !state.loading && tab === "trust" && documents.credentials && documents.ai && <TrustView credentials={documents.credentials} ai={documents.ai} />}
    {runtime && !state.loading && tab === "governance" && documents.ai && <AiGovernanceView document={documents.ai} />}
    {session && runtime && !state.loading && tab === "governance" && (session.abilities.includes("permission:intelligence.runtime_policies.manage") || session.abilities.includes("permission:*")) && <AiProviderSettings key={session.tenantId + ":" + session.institutionId + ":" + session.campusId} runtime={runtime} />}
    {runtime && !state.loading && !({ command: documents.overview, analytics: documents.analytics, signals: documents.signals, copilot: documents.ai, extensions: documents.catalog && documents.installations, trust: documents.credentials && documents.ai, governance: documents.ai } as Record<IntelligenceTab, unknown>)[tab] && <div className="fin-empty-state"><LockKeyhole size={24} /><strong>This view is not authorized</strong><small>Other successfully loaded intelligence views remain available without rehearsal fallback.</small></div>}
    <footer className="intel-trust-strip"><span><ShieldCheck size={16} /><strong>Tenant isolated</strong><small>Institution + campus scope</small></span><span><UserCheck size={16} /><strong>Human authority</strong><small>No autonomous high-impact decisions</small></span><span><Fingerprint size={16} /><strong>Content minimized</strong><small>No raw AI or learner identity</small></span><span><Activity size={16} /><strong>Runtime honest</strong><small>Denied and empty stay visible</small></span></footer>
  </div>;
}
