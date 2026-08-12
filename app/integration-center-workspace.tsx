"use client";

import {
  Activity,
  ArrowRight,
  BadgeCheck,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  CloudCog,
  DatabaseZap,
  FileCheck2,
  Gauge,
  KeyRound,
  LockKeyhole,
  PlugZap,
  RefreshCw,
  RotateCw,
  Search,
  Send,
  ServerCog,
  ShieldCheck,
  Webhook,
} from "lucide-react";
import { useMemo, useState } from "react";

type Tab = "catalog" | "webhooks" | "delivery" | "access" | "reconciliation";
type ProviderStatus = "Healthy" | "Degraded" | "Pending approval";
type Provider = {
  code: string;
  title: string;
  category: string;
  environment: "Sandbox" | "Production";
  capabilities: string[];
  version: number;
  status: ProviderStatus;
  latency: string;
  secretAge: string;
};

const providers: Provider[] = [
  { code: "stripe", title: "Stripe", category: "Payments", environment: "Sandbox", capabilities: ["Payment intents", "Signed events", "Refunds"], version: 2, status: "Healthy", latency: "182 ms", secretAge: "12 days" },
  { code: "zoom", title: "Zoom", category: "Live learning", environment: "Sandbox", capabilities: ["Meetings", "Attendance events"], version: 1, status: "Healthy", latency: "224 ms", secretAge: "21 days" },
  { code: "whatsapp", title: "WhatsApp Business", category: "Communications", environment: "Sandbox", capabilities: ["Templates", "Delivery receipts"], version: 1, status: "Degraded", latency: "680 ms", secretAge: "43 days" },
  { code: "openai", title: "OpenAI", category: "AI services", environment: "Sandbox", capabilities: ["Responses", "Moderation"], version: 1, status: "Healthy", latency: "316 ms", secretAge: "9 days" },
  { code: "r2", title: "Cloud object storage", category: "Storage", environment: "Production", capabilities: ["Artifacts", "Quarantine"], version: 3, status: "Healthy", latency: "94 ms", secretAge: "31 days" },
  { code: "jazzcash", title: "JazzCash", category: "Payments", environment: "Sandbox", capabilities: ["Checkout", "Signed callback"], version: 1, status: "Pending approval", latency: "—", secretAge: "Not active" },
];

const webhookRows = [
  { id: "EVT-84019", provider: "Stripe", type: "payment_intent.succeeded", received: "28 sec ago", trust: "Verified", state: "Released" },
  { id: "EVT-84018", provider: "Zoom", type: "meeting.participant_joined", received: "2 min ago", trust: "Verified", state: "Pending release" },
  { id: "EVT-84017", provider: "WhatsApp", type: "message.status", received: "4 min ago", trust: "Invalid signature", state: "Quarantined" },
  { id: "EVT-84016", provider: "Stripe", type: "charge.refunded", received: "9 min ago", trust: "Verified", state: "Released" },
  { id: "EVT-84015", provider: "OpenAI", type: "batch.completed", received: "18 min ago", trust: "Stale timestamp", state: "Quarantined" },
];

const statusTone: Record<ProviderStatus, string> = {
  Healthy: "green",
  Degraded: "amber",
  "Pending approval": "violet",
};

function Status({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`integration-status ${tone}`}>{children}</span>;
}

function Catalog({
  profileState,
  onProfileAdvance,
  secretRotated,
  onRotate,
  healthRefreshed,
  onHealth,
}: {
  profileState: ProviderStatus;
  onProfileAdvance: () => void;
  secretRotated: boolean;
  onRotate: () => void;
  healthRefreshed: boolean;
  onHealth: () => void;
}) {
  const [query, setQuery] = useState("");
  const [selectedCode, setSelectedCode] = useState("stripe");
  const visible = providers.map((provider) => provider.code === "jazzcash" ? { ...provider, status: profileState } : provider)
    .filter((provider) => `${provider.title} ${provider.category}`.toLowerCase().includes(query.toLowerCase()));
  const selected = providers.find((provider) => provider.code === selectedCode) ?? providers[0];

  return (
    <div className="integration-catalog-layout">
      <section className="panel integration-provider-list">
        <div className="integration-panel-head">
          <div><h2>Provider catalog</h2><p>Versioned profiles · endpoint origins hashed</p></div>
          <button className="integration-icon-button" onClick={onHealth} aria-label="Refresh provider health"><RefreshCw size={16} /></button>
        </div>
        <label className="integration-search"><Search size={16} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search provider or category" /></label>
        <div className="integration-provider-rows">
          {visible.map((provider) => (
            <button className={selectedCode === provider.code ? "selected" : ""} onClick={() => setSelectedCode(provider.code)} key={provider.code}>
              <span className={`integration-provider-mark ${provider.category.toLowerCase().replaceAll(" ", "-")}`}><PlugZap size={17} /></span>
              <span><strong>{provider.title}</strong><small>{provider.category} · v{provider.version}</small></span>
              <Status tone={statusTone[provider.status]}>{provider.status}</Status>
              <ChevronRight size={15} />
            </button>
          ))}
        </div>
      </section>

      <aside className="panel integration-profile-inspector">
        <div className="integration-profile-top">
          <span className="integration-provider-mark payments"><PlugZap size={20} /></span>
          <div><small>ACTIVE PROVIDER PROFILE</small><h2>{selected.title}</h2><p>{selected.category} · {selected.environment} · version {selected.version}</p></div>
          <Status tone={statusTone[selected.status]}>{selected.status}</Status>
        </div>
        <div className="integration-trust-grid">
          <span><ShieldCheck size={16} /><small>Configuration</small><strong>Checksum locked</strong></span>
          <span><LockKeyhole size={16} /><small>Credential</small><strong>Reference only</strong></span>
          <span><Gauge size={16} /><small>Rate policy</small><strong>120 / minute</strong></span>
          <span><Activity size={16} /><small>Health evidence</small><strong>{healthRefreshed ? "Fresh · 109 ms" : selected.latency}</strong></span>
        </div>
        <div className="integration-capabilities">
          <div className="integration-panel-head"><div><h3>Allowlisted capabilities</h3><p>Everything else fails closed</p></div><BadgeCheck size={17} /></div>
          <div>{selected.capabilities.map((capability) => <span key={capability}><Check size={12} />{capability}</span>)}</div>
        </div>
        <div className="integration-secret-card">
          <span><KeyRound size={18} /></span>
          <div><small>SECRET REFERENCE v4</small><strong>{secretRotated ? "Rotation approved just now" : `Active for ${selected.secretAge}`}</strong><p>Secret value never enters application tables, logs or exports.</p></div>
          <button onClick={onRotate} disabled={secretRotated}>{secretRotated ? "Rotated" : "Rotate reference"}</button>
        </div>
        <div className="integration-profile-actions">
          <button className="integration-primary" onClick={onProfileAdvance}>
            {profileState === "Pending approval" ? "Record separate profile approval" : "Stage JazzCash profile v2"} <ArrowRight size={14} />
          </button>
          <button className="integration-secondary" onClick={onHealth}>{healthRefreshed ? "Health evidence fresh" : "Run trusted health probes"}</button>
        </div>
      </aside>
    </div>
  );
}

function Webhooks({ released, onRelease }: { released: boolean; onRelease: () => void }) {
  const [selectedId, setSelectedId] = useState("EVT-84018");
  const rows = webhookRows.map((row) => row.id === "EVT-84018" && released ? { ...row, state: "Released" } : row);
  const selected = rows.find((row) => row.id === selectedId) ?? rows[0];

  return (
    <div className="integration-webhook-layout">
      <section className="panel integration-event-table">
        <div className="integration-panel-head"><div><h2>Inbound event quarantine</h2><p>Provider identity · signature · timestamp · payload checksum</p></div><Status tone="green">Replay protected</Status></div>
        <div className="integration-event-head"><span>Event</span><span>Provider</span><span>Trust</span><span>State</span></div>
        {rows.map((row) => (
          <button className={selectedId === row.id ? "selected" : ""} onClick={() => setSelectedId(row.id)} key={row.id}>
            <span><strong>{row.type}</strong><small>{row.id} · {row.received}</small></span>
            <span>{row.provider}</span>
            <span className={row.trust === "Verified" ? "positive" : "negative"}>{row.trust}</span>
            <Status tone={row.state === "Released" ? "green" : row.state === "Quarantined" ? "rose" : "amber"}>{row.state}</Status>
          </button>
        ))}
      </section>
      <aside className="panel integration-event-inspector">
        <span className="integration-event-icon"><Webhook size={22} /></span>
        <small>SELECTED PROVIDER EVENT</small>
        <h2>{selected.type}</h2>
        <p>{selected.id} · {selected.provider}</p>
        <div className="integration-event-proof">
          {[
            ["Provider identity", "Hashed + unique", true],
            ["Payload checksum", "Exact SHA-256", true],
            ["Signature evidence", selected.trust, selected.trust === "Verified"],
            ["Timestamp window", selected.trust === "Stale timestamp" ? "Expired" : "Within 5 minutes", selected.trust !== "Stale timestamp"],
          ].map(([label, value, ok]) => <span key={label as string}><i className={ok ? "ok" : "blocked"}>{ok ? <Check size={12} /> : <CircleAlert size={12} />}</i><p><small>{label as string}</small><strong>{value as string}</strong></p></span>)}
        </div>
        <div className="integration-quarantine-note"><LockKeyhole size={16} /><p><strong>No provider event performs a direct side effect.</strong><span>A separately authorized worker releases exact trusted evidence to the owning domain.</span></p></div>
        <button className="integration-primary" disabled={selected.trust !== "Verified" || selected.state === "Released"} onClick={onRelease}>
          {selected.state === "Released" ? <CheckCircle2 size={15} /> : <ShieldCheck size={15} />}
          {selected.state === "Released" ? "Release receipt recorded" : selected.trust !== "Verified" ? "Event remains quarantined" : "Verify & release selected event"}
        </button>
      </aside>
    </div>
  );
}

function Delivery({ retried, onRetry }: { retried: boolean; onRetry: () => void }) {
  const rows = [
    ["Stripe", "payment.intent.create", "DLV-19021", "Succeeded", "182 ms", "1"],
    ["WhatsApp", "template.message.send", "DLV-19018", retried ? "Succeeded" : "Retry scheduled", retried ? "540 ms" : "2 min", retried ? "3" : "2"],
    ["Zoom", "meeting.create", "DLV-19016", "Succeeded", "224 ms", "1"],
    ["OpenAI", "response.create", "DLV-19014", "Succeeded", "316 ms", "1"],
    ["Stripe", "refund.create", "DLV-19011", "Dead lettered", "Review", "5"],
  ];
  return (
    <div className="integration-stack">
      <section className="panel integration-delivery-hero">
        <div><span><Send size={23} /></span><div><small>OUTBOUND DELIVERY GOVERNANCE</small><h2>{retried ? "Retry completed with exact receipt" : "1 delivery ready for bounded retry"}</h2><p>Idempotency, attempt sequence, server rate limit and response fingerprints are immutable.</p></div></div>
        <button className="integration-primary" onClick={onRetry} disabled={retried}>{retried ? <CheckCircle2 size={15} /> : <RotateCw size={15} />}{retried ? "Retry recorded" : "Run approved retry"}</button>
      </section>
      <section className="panel integration-delivery-table">
        <div className="integration-delivery-head"><span>Provider / operation</span><span>Delivery</span><span>Status</span><span>Response</span><span>Attempt</span></div>
        {rows.map(([provider, operation, id, status, response, attempt]) => <div key={id}>
          <span><strong>{provider}</strong><small>{operation}</small></span><span>{id}</span>
          <span><Status tone={status === "Succeeded" ? "green" : status === "Dead lettered" ? "rose" : "amber"}>{status}</Status></span>
          <span>{response}</span><span>{attempt} / 5</span>
        </div>)}
      </section>
      <section className="integration-delivery-cards">
        {[
          [Gauge, "Server rate limits", "Consumed atomically per tenant, profile, subject and operation window."],
          [RotateCw, "Bounded retries", "At most five monotonic attempts before dead-letter review."],
          [DatabaseZap, "No raw responses", "Only status, failure code and response fingerprint are retained."],
        ].map(([Icon, title, detail]) => {
          const CardIcon = Icon as typeof Gauge;
          return <article className="panel" key={title as string}><CardIcon size={19} /><div><strong>{title as string}</strong><p>{detail as string}</p></div></article>;
        })}
      </section>
    </div>
  );
}

function Access({ issued, onIssue, rotated }: { issued: boolean; onIssue: () => void; rotated: boolean }) {
  return (
    <div className="integration-access-grid">
      <section className="panel integration-access-card">
        <div className="integration-panel-head"><div><h2>Service accounts</h2><p>Scoped · expiring · pseudonymous</p></div><KeyRound size={18} /></div>
        {[
          ["Billing worker", "payments.intent:create · events:read", "46 days", "120/min"],
          ["Live-class worker", "live.session:create", "62 days", "60/min"],
          ["AI assistant worker", "ai.response:create · moderation:create", "77 days", "200/min"],
          ...(issued ? [["Document worker", "artifacts:write · render:read", "30 days", "80/min"]] : []),
        ].map(([account, scopes, expiry, limit]) => <div className="integration-account-row" key={account}><span><ServerCog size={16} /></span><p><strong>{account}</strong><small>{scopes}</small></p><em>{expiry}</em><em>{limit}</em></div>)}
        <button className="integration-primary" onClick={onIssue} disabled={issued}>{issued ? <CheckCircle2 size={15} /> : <KeyRound size={15} />}{issued ? "Scoped account issued" : "Issue bounded service account"}</button>
      </section>
      <section className="panel integration-access-card">
        <div className="integration-panel-head"><div><h2>Credential posture</h2><p>Secret-manager references only</p></div><ShieldCheck size={18} /></div>
        <div className="integration-posture-score"><span><strong>{rotated ? "100" : "96"}</strong><small>/ 100</small></span><div><strong>{rotated ? "All references current" : "One rotation due soon"}</strong><p>Raw credentials found: 0</p></div></div>
        {[
          ["Active references", "8", "green"],
          ["Expiring within 30 days", rotated ? "0" : "1", rotated ? "green" : "amber"],
          ["Revoked references", rotated ? "5" : "4", "neutral"],
          ["Direct secret values", "0", "green"],
        ].map(([label, value, tone]) => <div className="integration-posture-row" key={label}><span>{label}</span><strong className={tone}>{value}</strong></div>)}
        <p className="integration-policy-note"><LockKeyhole size={14} /> Application logs, database rows, exports and support sessions never expose provider secret material.</p>
      </section>
    </div>
  );
}

function Reconciliation({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant and RLS scope", "No direct identity or secrets", "Profile-key uniqueness", "Monotonic profile versions",
    "Profile maker-checker", "One active provider profile", "Secret references only", "Rotation governance",
    "Scoped expiring accounts", "Webhook event identity", "Trust and quarantine", "Release actor separation",
    "Monotonic delivery attempts", "Bounded retries", "Atomic rate limits", "Expiring health evidence", "Audit and exact totals",
  ];
  return (
    <div className="integration-stack">
      <section className={`panel integration-reconcile-hero ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={25} /> : <FileCheck2 size={25} />}</span><div><small>EXACT PROVIDER-EVIDENCE RECONCILIATION</small><h2>{passed ? "17 / 17 controls passed" : "Integration evidence ready to reconcile"}</h2><p>{passed ? "42 evidence rows · zero blockers · controlled rehearsal ready" : "Profiles, references, accounts, events, attempts, probes and receipts must match."}</p></div></div>
        <button className="integration-primary" onClick={onRun} disabled={passed}>{passed ? "Reconciled" : "Run 17-control reconciliation"}</button>
      </section>
      <section className="integration-reconcile-grid">
        <article className="panel integration-control-grid">
          <div className="integration-panel-head"><div><h2>Control ledger</h2><p>Deterministic sanitized evidence</p></div><Status tone={passed ? "green" : "amber"}>{passed ? "Passed" : "Ready"}</Status></div>
          <div>{controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <Check size={11} /> : index + 1}</i><strong>{control}</strong><small>{passed ? "Verified" : "Ready"}</small></span>)}</div>
        </article>
        <article className="panel integration-runtime-boundary">
          <CloudCog size={24} />
          <small>PRODUCTION BOUNDARY</small>
          <h2>Source complete, providers disconnected</h2>
          <p>Live credentials, network calls and provider side effects remain locked until official sandboxes, PostgreSQL RLS, workers, concurrency and authenticated UAT pass.</p>
          <div><span><strong>42</strong><small>evidence rows</small></span><span><strong>0</strong><small>raw secrets</small></span><span><strong>0</strong><small>blockers</small></span></div>
        </article>
      </section>
    </div>
  );
}

export default function IntegrationCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<Tab>("catalog");
  const [profileState, setProfileState] = useState<ProviderStatus>("Pending approval");
  const [secretRotated, setSecretRotated] = useState(false);
  const [healthRefreshed, setHealthRefreshed] = useState(false);
  const [webhookReleased, setWebhookReleased] = useState(false);
  const [deliveryRetried, setDeliveryRetried] = useState(false);
  const [accountIssued, setAccountIssued] = useState(false);
  const [reconciled, setReconciled] = useState(false);
  const activeProviders = useMemo(() => providers.filter((provider) => provider.status !== "Pending approval").length + (profileState === "Healthy" ? 1 : 0), [profileState]);

  return (
    <div className="integration-workspace">
      <header className="workspace-heading integration-heading">
        <div><small>INTEGRATION, API & WEBHOOK CONTROL CENTER</small><h1>One governed boundary for every external provider</h1><p>Versioned profiles, secret references, scoped service accounts, webhook quarantine, bounded delivery and exact provider evidence.</p></div>
        <div className="integration-heading-actions"><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence</button><Status tone="green">Tenant-safe source</Status></div>
      </header>

      <section className="integration-metrics">
        {[
          [PlugZap, "Provider profiles", `${activeProviders} active`, "8 categories", "violet"],
          [Webhook, "Inbound events", "1 quarantined", "6 / 6 replay-safe", "rose"],
          [Send, "Delivery success", deliveryRetried ? "99.4%" : "98.7%", "Last 24 hours", "blue"],
          [ShieldCheck, "Credential posture", secretRotated ? "100 / 100" : "96 / 100", "0 raw secrets", "green"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof PlugZap;
          return <article className="panel" key={label as string}><span className={tone as string}><MetricIcon size={19} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <nav className="integration-tabs" aria-label="Integration Center sections">
        {[
          ["catalog", PlugZap, "Provider catalog", "6"],
          ["webhooks", Webhook, "Webhook quarantine", webhookReleased ? "1" : "2"],
          ["delivery", Send, "Delivery & retries", deliveryRetried ? "Green" : "1"],
          ["access", KeyRound, "Access & secrets", secretRotated ? "Current" : "1"],
          ["reconciliation", ShieldCheck, "Reconciliation", reconciled ? "17/17" : "Ready"],
        ].map(([id, Icon, label, badge]) => {
          const TabIcon = Icon as typeof PlugZap;
          return <button className={tab === id ? "active" : ""} onClick={() => setTab(id as Tab)} key={id as string}><TabIcon size={16} /><span>{label as string}</span><em>{badge as string}</em></button>;
        })}
      </nav>

      {tab === "catalog" && <Catalog profileState={profileState} onProfileAdvance={() => setProfileState((state) => state === "Pending approval" ? "Healthy" : "Pending approval")} secretRotated={secretRotated} onRotate={() => setSecretRotated(true)} healthRefreshed={healthRefreshed} onHealth={() => setHealthRefreshed(true)} />}
      {tab === "webhooks" && <Webhooks released={webhookReleased} onRelease={() => setWebhookReleased(true)} />}
      {tab === "delivery" && <Delivery retried={deliveryRetried} onRetry={() => setDeliveryRetried(true)} />}
      {tab === "access" && <Access issued={accountIssued} onIssue={() => setAccountIssued(true)} rotated={secretRotated} />}
      {tab === "reconciliation" && <Reconciliation passed={reconciled} onRun={() => setReconciled(true)} />}

      <section className="integration-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only — live provider execution remains locked</strong><p>Official provider sandboxes, secret-manager bindings, PostgreSQL forced RLS, Valkey workers, replay/concurrency attacks, approved school data and authenticated UAT remain required.</p></div><button onClick={onOpenDelivery}>Review gates <ArrowRight size={13} /></button></section>
    </div>
  );
}
