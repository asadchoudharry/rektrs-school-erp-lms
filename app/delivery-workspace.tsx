"use client";

import {
  ArrowRight,
  CheckCircle2,
  ChevronRight,
  CircleDot,
  Code2,
  Database,
  Eye,
  FileSearch,
  GitBranch,
  Layers3,
  LockKeyhole,
  Rocket,
  ShieldCheck,
  Smartphone,
  Waypoints,
} from "lucide-react";
import { useMemo, useState } from "react";
import {
  currentVerticalSlice,
  deliveryPhases,
  featureCompletionMatrix,
  remainingWorkstreams,
  sourceMetrics,
  waveorAdaptation,
  type DeliveryStatus,
} from "./delivery-data";

type DeliveryTab = "truth" | "phases" | "evidence" | "slice" | "remaining";

// Historical verified slice marker retained for phase-parity evidence:
// PHASE 6 LMS, LIVE CLASS & COMMUNICATION SLICE
const tabs: Array<{ id: DeliveryTab; label: string; icon: typeof GitBranch }> = [
  { id: "truth", label: "Feature truth", icon: Eye },
  { id: "phases", label: "Phase tracker", icon: GitBranch },
  { id: "evidence", label: "Source evidence", icon: FileSearch },
  { id: "slice", label: "Current vertical slice", icon: Code2 },
  { id: "remaining", label: "Remaining work", icon: Waypoints },
];

function FeatureTruthView() {
  const [query, setQuery] = useState("");
  const rows = useMemo(
    () => featureCompletionMatrix.filter((row) => `${row.module} ${row.scope} ${row.next}`.toLowerCase().includes(query.toLowerCase())),
    [query],
  );

  return (
    <div className="delivery-stack">
      <section className="delivery-summary-grid delivery-truth-summary">
        <article className="panel delivery-summary-card"><span className="amber"><CircleDot size={20} /></span><small>Operational modules accepted</small><strong>0</strong><p>No domain is production-complete until connected UI, executable runtime and approved data all pass.</p></article>
        <article className="panel delivery-summary-card"><span className="blue"><Code2 size={20} /></span><small>Laravel API shape</small><strong>404 operations · 76 reads</strong><p>Nine indexed verticals expose role-scoped reads plus governed commands.</p></article>
        <article className="panel delivery-summary-card"><span className="violet"><Layers3 size={20} /></span><small>Hosted interface state</small><strong>9 source-connected verticals</strong><p>All indexed verticals now have fail-closed runtime adapters; operational acceptance still requires real runtime, data and UAT evidence.</p></article>
      </section>

      <article className="panel delivery-feature-truth">
        <div className="panel-heading">
          <div><h2>Module completion by functional layer</h2><p>A module is complete only when every column is implemented and executed.</p></div>
          <label className="delivery-truth-search"><FileSearch size={15} /><input aria-label="Search feature truth" placeholder="Search module or missing work" value={query} onChange={(event) => setQuery(event.target.value)} /></label>
        </div>
        <div className="delivery-feature-head"><span>Module</span><span>Database</span><span>Write API</span><span>Read API</span><span>Connected UI</span><span>Runtime QA</span><span>Real data</span></div>
        <div className="delivery-feature-rows">
          {rows.map((row) => (
            <article key={row.module}>
              <div><strong>{row.module}</strong><small>{row.scope}</small></div>
              {[row.database, row.writeApi, row.readApi, row.connectedUi, row.executableQa, row.productionData].map((state, index) => <DeliveryStatusPill key={`${row.module}-${index}`}>{state}</DeliveryStatusPill>)}
              <p><b>Next:</b> {row.next}</p>
            </article>
          ))}
        </div>
      </article>
    </div>
  );
}

function statusClass(status: DeliveryStatus | string) {
  return status.toLowerCase().replaceAll(" ", "-");
}

function DeliveryStatusPill({ children }: { children: DeliveryStatus | string }) {
  return <span className={`delivery-status status-${statusClass(children)}`}>{children}</span>;
}

function PhaseTracker() {
  const [filter, setFilter] = useState<"All" | "Active" | "Planned">("All");
  const phases = useMemo(
    () =>
      deliveryPhases.filter((phase) => {
        if (filter === "Active") return phase.status !== "Planned";
        if (filter === "Planned") return phase.status === "Planned";
        return true;
      }),
    [filter],
  );

  return (
    <div className="delivery-stack">
      <section className="delivery-summary-grid">
        <article className="panel delivery-summary-card">
          <span className="violet"><CheckCircle2 size={20} /></span>
          <small>Completed foundations</small>
          <strong>Phase 0 + 1A + 2A + 2B</strong>
          <p>Evidence audit, product shell, SaaS Admin and Waveor adaptation.</p>
        </article>
        <article className="panel delivery-summary-card">
          <span className="blue"><Code2 size={20} /></span>
          <small>Active engineering</small>
          <strong>Phase 1B + 2C + 3–10</strong>
          <p>Runtime, tenant identity, domain execution, mobile and release-readiness evidence.</p>
        </article>
        <article className="panel delivery-summary-card">
          <span className="amber"><Layers3 size={20} /></span>
          <small>Production release state</small>
          <strong>NO-GO · 7 gate groups open</strong>
          <p>Runtime, production data, providers/devices, mobile, security, recovery and authorized UAT/cutover evidence remain open.</p>
        </article>
      </section>

      <article className="panel delivery-phase-panel">
        <div className="panel-heading">
          <div>
            <h2>Complete implementation roadmap</h2>
            <p>Statuses distinguish source/UI work from executable backend acceptance.</p>
          </div>
          <div className="delivery-filter">
            {(["All", "Active", "Planned"] as const).map((option) => (
              <button className={filter === option ? "active" : ""} key={option} onClick={() => setFilter(option)}>
                {option}
              </button>
            ))}
          </div>
        </div>
        <div className="delivery-phase-list">
          {phases.map((phase) => (
            <article key={phase.id}>
              <span className="delivery-phase-number">{phase.id}</span>
              <div className="delivery-phase-copy">
                <div>
                  <strong>{phase.title}</strong>
                  <DeliveryStatusPill>{phase.status}</DeliveryStatusPill>
                </div>
                <p><b>Completed:</b> {phase.completed}</p>
                <p><b>Remaining:</b> {phase.remaining}</p>
                <div className="delivery-progress"><span>Acceptance state is evidence-driven; no completion percentage is inferred.</span></div>
              </div>
              <ChevronRight size={17} />
            </article>
          ))}
        </div>
      </article>
    </div>
  );
}

function EvidenceView() {
  return (
    <div className="delivery-stack">
      <section className="delivery-source-grid">
        {sourceMetrics.map((metric) => (
          <article className="panel delivery-source-card" key={metric.label}>
            <span className={metric.tone}>{metric.label.includes("database") ? <Database size={19} /> : <FileSearch size={19} />}</span>
            <small>{metric.label}</small>
            <strong>{metric.value}</strong>
            <em>{metric.detail}</em>
          </article>
        ))}
      </section>

      <section className="delivery-evidence-layout">
        <article className="panel delivery-wave-table">
          <div className="panel-heading">
            <div><h2>Waveor adaptation ledger</h2><p>Real source evidence mapped into the School platform without importing its Laravel 12/Filament 4 stack.</p></div>
            <DeliveryStatusPill>Source complete</DeliveryStatusPill>
          </div>
          <div className="delivery-wave-head"><span>Capability</span><span>Source evidence</span><span>School decision</span><span>Status</span></div>
          {waveorAdaptation.map((row) => (
            <div className="delivery-wave-row" key={row.capability}>
              <strong>{row.capability}</strong>
              <span>{row.evidence}</span>
              <span>{row.decision}</span>
              <DeliveryStatusPill>{row.status}</DeliveryStatusPill>
            </div>
          ))}
        </article>
        <article className="panel delivery-security-card">
          <div className="panel-heading"><div><h2>Evidence safety</h2><p>What was deliberately excluded</p></div><ShieldCheck size={18} /></div>
          {[
            ["Firebase service account", "Detected, quarantined, never copied"],
            ["Legacy license identifiers", "Detected by key name, values never recorded"],
            ["Database configuration", "Values redacted; schema only used"],
            ["Vendor upload directory", "Not copied into the new repository"],
            ["Waveor environment values", "Examples inspected; no secrets reused"],
          ].map(([label, value]) => (
            <div key={label}><span><LockKeyhole size={15} /></span><span><strong>{label}</strong><small>{value}</small></span></div>
          ))}
        </article>
      </section>
    </div>
  );
}

function SliceView() {
  return (
    <div className="delivery-stack">
      <section className="panel delivery-slice-hero">
        <div>
          <span className="delivery-hero-icon"><Rocket size={24} /></span>
          <div><small>PHASE 10 · MIGRATION, HARDENING, UAT & RELEASE</small><h2>Prove release readiness without overstating production evidence</h2><p>Reversible migration waves, adversarial security contracts, restore drills, UAT sign-offs and fail-closed cutover governance under one release boundary.</p></div>
        </div>
        <DeliveryStatusPill>In progress</DeliveryStatusPill>
      </section>
      <section className="delivery-slice-layout">
        <article className="panel delivery-checklist">
          <div className="panel-heading"><div><h2>Implementation evidence</h2><p>Laravel 13 source checkpoint</p></div><Code2 size={18} /></div>
          {currentVerticalSlice.map((item, index) => (
            <div key={item.title}>
              <span className={item.state === "Source complete" ? "done" : item.state === "Pending runtime" ? "pending" : ""}>
                {item.state === "Source complete" ? <CheckCircle2 size={17} /> : <CircleDot size={17} />}
              </span>
              <span><strong>{item.title}</strong><small>{item.detail}</small></span>
              <em>{item.state}</em>
              {index < currentVerticalSlice.length - 1 && <i />}
            </div>
          ))}
        </article>
        <article className="panel delivery-contract-card">
          <div className="panel-heading"><div><h2>Acceptance contract</h2><p>Cannot be marked complete until all gates pass</p></div><ShieldCheck size={18} /></div>
          {[
            [Database, "PostgreSQL migrations", "Constraints and RLS policies execute"],
            [LockKeyhole, "Tenant isolation", "Cross-tenant HTTP, queue, cache and export tests"],
            [Code2, "Laravel quality", "Pest, PHPStan, Pint and API contract checks"],
            [Smartphone, "Client contract", "Generated TypeScript and Dart clients"],
            [GitBranch, "Review evidence", "Migration, rollback, security and test notes"],
          ].map(([Icon, title, detail]) => {
            const IconComponent = Icon as typeof Database;
            return <div key={String(title)}><span><IconComponent size={17} /></span><span><strong>{String(title)}</strong><small>{String(detail)}</small></span></div>;
          })}
        </article>
      </section>
    </div>
  );
}

function RemainingView() {
  return (
    <div className="delivery-stack">
      <section className="panel delivery-remaining-head">
        <div><span><Waypoints size={21} /></span><div><h2>What still remains</h2><p>These are implementation workstreams—not hidden placeholders or claimed-complete screens.</p></div></div>
        <strong>External runtime and production gates</strong>
      </section>
      <section className="delivery-remaining-grid">
        {remainingWorkstreams.map(([title, detail], index) => (
          <article className="panel" key={title}>
            <span>{String(index + 1).padStart(2, "0")}</span>
            <div><strong>{title}</strong><p>{detail}</p></div>
            <button aria-label={`Open ${title} roadmap`}><ArrowRight size={15} /></button>
          </article>
        ))}
      </section>
    </div>
  );
}

export default function DeliveryWorkspace() {
  const [tab, setTab] = useState<DeliveryTab>("truth");

  return (
    <>
      <header className="delivery-heading">
        <div>
          <span className="delivery-heading-mark"><Rocket size={22} /></span>
          <div><div className="delivery-eyebrow">Verified build program <i /> 12 August 2026</div><h1>Implementation delivery center</h1><p>One honest view of database, backend, read APIs, connected frontend, executable QA and real-data readiness.</p></div>
        </div>
        <DeliveryStatusPill>Runtime evidence promotion source complete</DeliveryStatusPill>
      </header>

      <nav className="delivery-tabs" aria-label="Delivery sections">
        {tabs.map((item) => {
          const Icon = item.icon;
          return <button className={tab === item.id ? "active" : ""} key={item.id} onClick={() => setTab(item.id)}><Icon size={16} /><span>{item.label}</span></button>;
        })}
      </nav>

      <section className="delivery-truth-banner">
        <span><ShieldCheck size={17} /></span>
        <div><strong>Evidence-based status</strong><small>A screen, schema or write contract alone is not a complete feature. Connected reads, role workflow, runtime execution and approved data are tracked separately.</small></div>
      </section>

      {tab === "truth" && <FeatureTruthView />}
      {tab === "phases" && <PhaseTracker />}
      {tab === "evidence" && <EvidenceView />}
      {tab === "slice" && <SliceView />}
      {tab === "remaining" && <RemainingView />}
    </>
  );
}

