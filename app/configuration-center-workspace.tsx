"use client";

import {
  Activity,
  ArrowRight,
  BadgeCheck,
  BookKey,
  Braces,
  Building2,
  CalendarClock,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  ClipboardCheck,
  Database,
  FileCheck2,
  Fingerprint,
  GitCompareArrows,
  Hash,
  Languages,
  ListTree,
  LockKeyhole,
  Network,
  Plus,
  RefreshCw,
  ScanSearch,
  Settings2,
  ShieldCheck,
  type LucideIcon,
} from "lucide-react";
import { useMemo, useState } from "react";

type Tab = "catalog" | "master-data" | "numbering" | "drift" | "reconciliation";
type ReleaseState = "Staged" | "Impact verified" | "Approved" | "Published";

const configurationSets = [
  { domain: "Institution & locale", scope: "Tenant", version: 7, status: "Published", effective: "01 Jul 2026", icon: Building2, tone: "violet" },
  { domain: "Academic calendar", scope: "Academic session", version: 4, status: "Published", effective: "01 Apr 2026", icon: CalendarClock, tone: "blue" },
  { domain: "Finance, tax & receipts", scope: "Institution", version: 9, status: "Published", effective: "01 Jul 2026", icon: FileCheck2, tone: "green" },
  { domain: "Identity & numbering", scope: "Campus", version: 3, status: "Impact verified", effective: "01 Aug 2026", icon: Fingerprint, tone: "amber" },
  { domain: "Attendance policy", scope: "Institution", version: 5, status: "Published", effective: "15 Jul 2026", icon: ClipboardCheck, tone: "cyan" },
  { domain: "Portals & theming", scope: "Role", version: 6, status: "Published", effective: "01 Jul 2026", icon: Settings2, tone: "rose" },
];

const referenceCatalogs = [
  { code: "STUDENT_STATUS", values: 8, locale: "EN · UR · AR", usage: "1,548 records", state: "Active" },
  { code: "RELATIONSHIP_TYPE", values: 12, locale: "EN · UR · AR", usage: "2,174 records", state: "Active" },
  { code: "PAYMENT_METHOD", values: 9, locale: "EN · UR · AR", usage: "18,942 records", state: "Active" },
  { code: "LEAVE_REASON", values: 14, locale: "EN · UR · AR", usage: "682 records", state: "Active" },
  { code: "DOCUMENT_TYPE", values: 23, locale: "EN · UR · AR", usage: "7,380 records", state: "Active" },
];

const sequences = [
  { code: "ADMISSION_NO", pattern: "IMP-{period}-{number}", next: "IMP-2026-001549", scope: "Institution", reset: "Never" },
  { code: "FEE_RECEIPT", pattern: "FR-{period}-{number}", next: "FR-202607-018943", scope: "Campus", reset: "Monthly" },
  { code: "INVOICE_NO", pattern: "INV-{period}-{number}", next: "INV-2026-006281", scope: "Institution", reset: "Yearly" },
  { code: "STAFF_ID", pattern: "STF-{number}", next: "STF-000287", scope: "Tenant", reset: "Never" },
  { code: "LIBRARY_ACCESSION", pattern: "LIB-{number}", next: "LIB-014821", scope: "Campus", reset: "Never" },
];

function Status({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`configuration-status ${tone}`}>{children}</span>;
}

function Catalog({
  state,
  onAdvance,
}: {
  state: ReleaseState;
  onAdvance: () => void;
}) {
  const rows = configurationSets.map((item) => item.domain === "Identity & numbering" ? { ...item, status: state } : item);
  const selected = rows.find((item) => item.domain === "Identity & numbering")!;
  const nextAction = state === "Staged" ? "Run impact preview"
    : state === "Impact verified" ? "Record separate approval"
      : state === "Approved" ? "Publish effective version"
        : "Published with receipt";

  return (
    <div className="configuration-catalog-layout">
      <section className="panel configuration-set-list">
        <div className="configuration-panel-head">
          <div><h2>Configuration catalog</h2><p>Schema-bound · versioned · effective-dated</p></div>
          <button className="configuration-icon-button" aria-label="Add configuration set"><Plus size={16} /></button>
        </div>
        <div className="configuration-set-head"><span>Domain</span><span>Scope</span><span>Version</span><span>State</span></div>
        {rows.map((item) => {
          const Icon = item.icon;
          return (
            <button className={item.domain === "Identity & numbering" ? "selected" : ""} key={item.domain}>
              <span><i className={item.tone}><Icon size={16} /></i><p><strong>{item.domain}</strong><small>Effective {item.effective}</small></p></span>
              <span>{item.scope}</span><span>v{item.version}</span>
              <Status tone={item.status === "Published" ? "green" : item.status === "Approved" ? "blue" : "amber"}>{item.status}</Status>
            </button>
          );
        })}
      </section>

      <aside className="panel configuration-version-inspector">
        <div className="configuration-inspector-top">
          <span><Fingerprint size={21} /></span>
          <div><small>SELECTED CONFIGURATION VERSION</small><h2>{selected.domain}</h2><p>Campus scope · v3 · effective 01 Aug 2026</p></div>
          <Status tone={state === "Published" ? "green" : state === "Approved" ? "blue" : "amber"}>{state}</Status>
        </div>
        <div className="configuration-trust-grid">
          <span><Braces size={16} /><small>Schema</small><strong>3.2.0 locked</strong></span>
          <span><ShieldCheck size={16} /><small>Payload</small><strong>No secret keys</strong></span>
          <span><GitCompareArrows size={16} /><small>Impact</small><strong>{state === "Staged" ? "Pending" : "1,548 reads · 0 blocks"}</strong></span>
          <span><CalendarClock size={16} /><small>Activation</small><strong>Scheduled</strong></span>
        </div>
        <div className="configuration-inheritance">
          <div className="configuration-panel-head"><div><h3>Effective-value inheritance</h3><p>Most specific approved scope wins</p></div><ListTree size={17} /></div>
          {[
            ["Tenant baseline", "IMP · 6 digits", "Inherited"],
            ["Institution policy", "Academic year prefix", "Inherited"],
            ["Allahabad Campus", "IMP-{period}-{number}", "Selected"],
            ["Role override", "Not permitted", "Locked"],
          ].map(([scope, value, status]) => <span key={scope}><i>{status === "Selected" ? <Check size={11} /> : <ChevronRight size={11} />}</i><p><strong>{scope}</strong><small>{value}</small></p><em>{status}</em></span>)}
        </div>
        <div className="configuration-impact-card">
          <CircleAlert size={17} /><p><strong>Impact before activation</strong><span>Admission identifiers, imports, receipts and document templates will resolve this version. Existing issued numbers never change.</span></p>
        </div>
        <button className="configuration-primary" disabled={state === "Published"} onClick={onAdvance}>
          {state === "Published" ? <CheckCircle2 size={15} /> : <ArrowRight size={15} />}{nextAction}
        </button>
      </aside>
    </div>
  );
}

function MasterData({ added, onAdd }: { added: boolean; onAdd: () => void }) {
  const catalogs = added
    ? [...referenceCatalogs, { code: "TRANSPORT_STOP_TYPE", values: 4, locale: "EN · UR · AR", usage: "0 records", state: "Draft" }]
    : referenceCatalogs;
  return (
    <div className="configuration-stack">
      <section className="panel configuration-master-hero">
        <div><span><BookKey size={23} /></span><div><small>GOVERNED REFERENCE DATA</small><h2>{added ? "New stable code staged safely" : "Five shared catalogs under effective-date control"}</h2><p>Codes remain stable for integrations and reports while labels can evolve across English, Urdu and Arabic.</p></div></div>
        <button className="configuration-primary" onClick={onAdd} disabled={added}>{added ? <CheckCircle2 size={15} /> : <Plus size={15} />}{added ? "Value staged" : "Stage reference value"}</button>
      </section>
      <section className="panel configuration-master-table">
        <div className="configuration-master-head"><span>Catalog</span><span>Values</span><span>Locales</span><span>Used by</span><span>State</span></div>
        {catalogs.map((item) => <button key={item.code}><span><i><Database size={15} /></i><strong>{item.code}</strong></span><span>{item.values}</span><span>{item.locale}</span><span>{item.usage}</span><Status tone={item.state === "Active" ? "green" : "amber"}>{item.state}</Status></button>)}
      </section>
      <section className="configuration-policy-cards">
        {[
          [Hash, "Stable machine codes", "Published codes are never silently renamed or reused."],
          [Languages, "Localized labels", "English, Urdu and Arabic labels share one value identity."],
          [CalendarClock, "Effective dating", "Retired values remain readable but cannot be selected."],
        ].map(([Icon, title, detail]) => {
          const CardIcon = Icon as LucideIcon;
          return <article className="panel" key={title as string}><CardIcon size={19} /><div><strong>{title as string}</strong><p>{detail as string}</p></div></article>;
        })}
      </section>
    </div>
  );
}

function Numbering({ allocated, onAllocate }: { allocated: boolean; onAllocate: () => void }) {
  const rows = sequences.map((item) => item.code === "FEE_RECEIPT" && allocated ? { ...item, next: "FR-202607-018944" } : item);
  return (
    <div className="configuration-number-layout">
      <section className="panel configuration-sequence-table">
        <div className="configuration-panel-head"><div><h2>Atomic number sequences</h2><p>Tenant-safe · collision-proof · replay-safe</p></div><Status tone="green">5 active</Status></div>
        <div className="configuration-sequence-head"><span>Sequence</span><span>Pattern</span><span>Next preview</span><span>Reset</span></div>
        {rows.map((item) => <button className={item.code === "FEE_RECEIPT" ? "selected" : ""} key={item.code}><span><i><Hash size={15} /></i><p><strong>{item.code}</strong><small>{item.scope}</small></p></span><span>{item.pattern}</span><span><code>{item.next}</code></span><span>{item.reset}</span></button>)}
      </section>
      <aside className="panel configuration-allocation-card">
        <span className="configuration-allocation-icon"><Fingerprint size={23} /></span>
        <small>SELECTED SEQUENCE</small><h2>Fee receipt number</h2><p>Allahabad Campus · July 2026 period</p>
        <div className="configuration-number-preview"><small>{allocated ? "ALLOCATED RECEIPT" : "NEXT GUARANTEED NUMBER"}</small><strong>{allocated ? "FR-202607-018943" : "FR-202607-018943"}</strong><span>{allocated ? "Exact allocation receipt locked" : "Preview is not reserved until transaction commit"}</span></div>
        {[
          ["Database lock", "SELECT … FOR UPDATE"],
          ["Expected version", allocated ? "43 accepted" : "42 ready"],
          ["Replay identity", "Aggregate + allocation key"],
          ["Never reused", "Void keeps the number"],
        ].map(([label, value]) => <div className="configuration-allocation-proof" key={label}><span>{label}</span><strong>{value}</strong></div>)}
        <button className="configuration-primary" onClick={onAllocate} disabled={allocated}>{allocated ? <CheckCircle2 size={15} /> : <Hash size={15} />}{allocated ? "Allocation receipt recorded" : "Allocate next number"}</button>
      </aside>
    </div>
  );
}

function Drift({ refreshed, onRefresh }: { refreshed: boolean; onRefresh: () => void }) {
  const probes = [
    ["Production web", "Institution & locale v7", "In sync", "12 sec ago"],
    ["Queue workers", "Finance & receipts v9", "In sync", "18 sec ago"],
    ["Mobile API", "Portals & theming v6", "In sync", "22 sec ago"],
    ["Document workers", "Identity & numbering v3", refreshed ? "In sync" : "Drift quarantined", refreshed ? "Just now" : "4 min ago"],
    ["Import workers", "Academic calendar v4", "In sync", "26 sec ago"],
  ];
  return (
    <div className="configuration-stack">
      <section className={`panel configuration-drift-hero ${refreshed ? "resolved" : ""}`}>
        <div><span>{refreshed ? <CheckCircle2 size={24} /> : <ScanSearch size={24} />}</span><div><small>CONFIGURATION DRIFT CONTROL</small><h2>{refreshed ? "All runtime probes match approved checksums" : "One worker remains quarantined from side effects"}</h2><p>Observed values never overwrite approved source truth. Drift requires a reviewed configuration publication or worker repair.</p></div></div>
        <button className="configuration-primary" onClick={onRefresh} disabled={refreshed}>{refreshed ? <Check size={15} /> : <RefreshCw size={15} />}{refreshed ? "Evidence current" : "Record repaired probe"}</button>
      </section>
      <section className="panel configuration-drift-table">
        <div className="configuration-drift-head"><span>Runtime surface</span><span>Expected source</span><span>Checksum state</span><span>Evidence age</span></div>
        {probes.map(([surface, source, status, age]) => <div key={surface}><span><i className={status === "In sync" ? "ok" : "blocked"}>{status === "In sync" ? <Check size={12} /> : <LockKeyhole size={12} />}</i><strong>{surface}</strong></span><span>{source}</span><Status tone={status === "In sync" ? "green" : "rose"}>{status}</Status><span>{age}</span></div>)}
      </section>
      <section className="configuration-policy-cards">
        {[
          [Network, "Short-lived evidence", "Runtime receipts expire within 30 minutes."],
          [LockKeyhole, "Quarantine on drift", "Mismatched workers cannot publish or allocate."],
          [GitCompareArrows, "No reverse promotion", "Observed runtime values never become source truth."],
        ].map(([Icon, title, detail]) => {
          const CardIcon = Icon as LucideIcon;
          return <article className="panel" key={title as string}><CardIcon size={19} /><div><strong>{title as string}</strong><p>{detail as string}</p></div></article>;
        })}
      </section>
    </div>
  );
}

function Reconciliation({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant and forced-RLS scope", "No secret-bearing configuration", "Set-key uniqueness", "Schema-bound versions",
    "Monotonic version history", "Impact evidence before approval", "Maker-checker publication", "Single published version",
    "Deterministic inheritance", "Stable reference codes", "Localized label integrity", "Effective-date integrity",
    "Sequence-key uniqueness", "Atomic monotonic allocation", "No allocated-number reuse", "Expiring drift evidence",
    "Audit receipt linkage", "Exact control totals",
  ];
  return (
    <div className="configuration-stack">
      <section className={`panel configuration-reconcile-hero ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={25} /> : <FileCheck2 size={25} />}</span><div><small>EXACT CONFIGURATION RECONCILIATION</small><h2>{passed ? "18 / 18 controls passed" : "Configuration evidence ready to reconcile"}</h2><p>{passed ? "46 evidence rows · zero blockers · governed rehearsal ready" : "Versions, references, allocations, drift and receipts must match exact totals."}</p></div></div>
        <button className="configuration-primary" onClick={onRun} disabled={passed}>{passed ? "Reconciled" : "Run 18-control reconciliation"}</button>
      </section>
      <section className="configuration-reconcile-layout">
        <article className="panel configuration-control-grid">
          <div className="configuration-panel-head"><div><h2>Control ledger</h2><p>Deterministic sanitized evidence</p></div><Status tone={passed ? "green" : "amber"}>{passed ? "Passed" : "Ready"}</Status></div>
          <div>{controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <Check size={11} /> : index + 1}</i><strong>{control}</strong><small>{passed ? "Verified" : "Ready"}</small></span>)}</div>
        </article>
        <article className="panel configuration-runtime-boundary">
          <Activity size={24} /><small>PRODUCTION BOUNDARY</small><h2>Source complete, promotion locked</h2>
          <p>Live PostgreSQL row locks, cache invalidation, real worker probes, collision/concurrency tests, approved legacy settings and authenticated UAT remain required.</p>
          <div><span><strong>46</strong><small>evidence rows</small></span><span><strong>18</strong><small>controls</small></span><span><strong>0</strong><small>blockers</small></span></div>
        </article>
      </section>
    </div>
  );
}

export default function ConfigurationCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<Tab>("catalog");
  const [releaseState, setReleaseState] = useState<ReleaseState>("Impact verified");
  const [referenceAdded, setReferenceAdded] = useState(false);
  const [allocated, setAllocated] = useState(false);
  const [driftRefreshed, setDriftRefreshed] = useState(false);
  const [reconciled, setReconciled] = useState(false);
  const published = useMemo(() => configurationSets.filter((item) => item.status === "Published").length + (releaseState === "Published" ? 1 : 0), [releaseState]);
  const advance = () => setReleaseState((state) => state === "Staged" ? "Impact verified" : state === "Impact verified" ? "Approved" : "Published");

  return (
    <div className="configuration-workspace">
      <header className="workspace-heading configuration-heading">
        <div><small>CONFIGURATION, MASTER DATA & NUMBERING CONTROL CENTER</small><h1>One trusted source for every institutional rule</h1><p>Versioned settings, deterministic inheritance, stable reference data, atomic identifiers, drift quarantine and exact evidence.</p></div>
        <div className="configuration-heading-actions"><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence</button><Status tone="green">Tenant-safe source</Status></div>
      </header>

      <section className="configuration-metrics">
        {[
          [Settings2, "Configuration sets", `${published} published`, "6 governed domains", "violet"],
          [BookKey, "Reference values", referenceAdded ? "67 stable codes" : "66 stable codes", "3 locales", "blue"],
          [Hash, "Number allocations", allocated ? "24,119 today" : "24,118 today", "0 collisions", "green"],
          [ScanSearch, "Runtime drift", driftRefreshed ? "All in sync" : "1 quarantined", "Evidence ≤ 30 min", driftRefreshed ? "green" : "rose"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as LucideIcon;
          return <article className="panel" key={label as string}><span className={tone as string}><MetricIcon size={19} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <nav className="configuration-tabs" aria-label="Configuration Center sections">
        {[
          ["catalog", Settings2, "Configuration", releaseState],
          ["master-data", BookKey, "Master data", referenceAdded ? "67" : "66"],
          ["numbering", Hash, "Numbering", allocated ? "Allocated" : "5"],
          ["drift", ScanSearch, "Drift control", driftRefreshed ? "Green" : "1"],
          ["reconciliation", BadgeCheck, "Reconciliation", reconciled ? "18/18" : "Ready"],
        ].map(([id, Icon, label, badge]) => {
          const TabIcon = Icon as LucideIcon;
          return <button className={tab === id ? "active" : ""} onClick={() => setTab(id as Tab)} key={id as string}><TabIcon size={16} /><span>{label as string}</span><em>{badge as string}</em></button>;
        })}
      </nav>

      {tab === "catalog" && <Catalog state={releaseState} onAdvance={advance} />}
      {tab === "master-data" && <MasterData added={referenceAdded} onAdd={() => setReferenceAdded(true)} />}
      {tab === "numbering" && <Numbering allocated={allocated} onAllocate={() => setAllocated(true)} />}
      {tab === "drift" && <Drift refreshed={driftRefreshed} onRefresh={() => setDriftRefreshed(true)} />}
      {tab === "reconciliation" && <Reconciliation passed={reconciled} onRun={() => setReconciled(true)} />}

      <section className="configuration-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only — live configuration promotion remains locked</strong><p>Approved Smart School settings, PostgreSQL forced RLS and row locks, cache/worker invalidation, collision attacks, runtime probes and authenticated UAT remain required.</p></div><button onClick={onOpenDelivery}>Review gates <ArrowRight size={13} /></button></section>
    </div>
  );
}
