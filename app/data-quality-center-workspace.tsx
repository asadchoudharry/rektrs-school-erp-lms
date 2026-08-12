"use client";

import {
  Activity,
  AlertTriangle,
  ArrowRight,
  BadgeCheck,
  Check,
  CheckCircle2,
  ClipboardCheck,
  DatabaseZap,
  FileCheck2,
  Fingerprint,
  GitCompareArrows,
  ListChecks,
  ScanSearch,
  ShieldCheck,
  Sparkles,
  Split,
  UserRoundCheck,
  WandSparkles,
  type LucideIcon,
} from "lucide-react";
import { useMemo, useState } from "react";

type Tab = "overview" | "rules" | "exceptions" | "remediation" | "reconciliation";
type Tone = "green" | "blue" | "violet" | "amber" | "rose" | "neutral";

const qualityRules = [
  ["STUDENT.ADMISSION.UNIQUE", "Students", "Unique admission number", "Critical", "99.93%", "rose"],
  ["GUARDIAN.RELATION.VALID", "Households", "Guardian relationship exists", "Error", "99.81%", "amber"],
  ["FEE.LEDGER.BALANCED", "Finance", "Debit equals credit", "Critical", "100%", "green"],
  ["ENROLLMENT.SECTION.ACTIVE", "SIS", "Enrollment points to active section", "Error", "99.74%", "amber"],
  ["RESULT.GRADE.RANGE", "Examinations", "Marks remain inside grade scale", "Critical", "100%", "green"],
  ["RECEIPT.NUMBER.SEQUENCE", "Finance", "Receipt sequence has no reuse", "Critical", "100%", "green"],
];

const initialExceptions = [
  { id: "DQ-1907", domain: "Students", issue: "Duplicate guardian phone hash", records: "3 records", severity: "Critical", owner: "Unassigned", state: "Open" },
  { id: "DQ-1908", domain: "SIS", issue: "Enrollment references inactive section", records: "4 records", severity: "Error", owner: "Academic steward", state: "Assigned" },
  { id: "DQ-1909", domain: "Finance", issue: "Legacy receipt without allocation link", records: "2 records", severity: "Error", owner: "Finance steward", state: "Assigned" },
  { id: "DQ-1910", domain: "Transport", issue: "Student route stop no longer active", records: "6 records", severity: "Warning", owner: "Operations steward", state: "Accepted" },
];

function Status({ children, tone = "neutral" }: { children: React.ReactNode; tone?: Tone }) {
  return <span className={`data-quality-status ${tone}`}>{children}</span>;
}

function Overview({ profileComplete, onRun }: { profileComplete: boolean; onRun: () => void }) {
  return (
    <div className="data-quality-stack">
      <section className="data-quality-overview-grid">
        <article className="panel data-quality-score-card">
          <div className="data-quality-panel-head">
            <div><small>INSTITUTION DATA TRUST</small><h2>Cross-module quality score</h2></div>
            <Status tone={profileComplete ? "green" : "blue"}>{profileComplete ? "Profile verified" : "Snapshot ready"}</Status>
          </div>
          <div className="data-quality-score-body">
            <div className="data-quality-score-ring"><span><strong>{profileComplete ? "99.6%" : "98.7%"}</strong><small>quality</small></span></div>
            <div className="data-quality-score-breakdown">
              {[
                ["Completeness", profileComplete ? "99.8%" : "99.2%", "green"],
                ["Uniqueness", profileComplete ? "99.5%" : "98.9%", "violet"],
                ["Integrity", profileComplete ? "99.7%" : "98.4%", "blue"],
                ["Financial balance", "100%", "green"],
              ].map(([label, value, tone]) => <span key={label}><i className={tone} /><small>{label}</small><strong>{value}</strong></span>)}
            </div>
          </div>
          <button className="data-quality-primary" onClick={onRun} disabled={profileComplete}>
            <ScanSearch size={15} /> {profileComplete ? "Profile receipt recorded" : "Run governed profile"}
          </button>
        </article>

        <article className="panel data-quality-domain-card">
          <div className="data-quality-panel-head"><div><small>DOMAIN COVERAGE</small><h2>Trusted datasets</h2></div><DatabaseZap size={19} /></div>
          <div className="data-quality-domain-list">
            {[
              ["Student identity", "1,548 rows", "99.7%", "green"],
              ["Household & guardians", "2,306 rows", "99.2%", "violet"],
              ["Enrollment graph", "1,548 rows", "99.5%", "blue"],
              ["Fee ledger", "28,614 entries", "100%", "green"],
              ["Results & grades", "16,920 entries", "99.9%", "green"],
            ].map(([name, rows, score, tone]) => <span key={name}><i className={tone} /><span><strong>{name}</strong><small>{rows}</small></span><em>{score}</em></span>)}
          </div>
        </article>
      </section>

      <section className="panel data-quality-lineage">
        <div className="data-quality-panel-head"><div><small>CHECKSUM-BOUND LINEAGE</small><h2>Source → contract → profile → controlled correction</h2><p>No direct record is changed from a dashboard decision.</p></div><ShieldCheck size={19} /></div>
        <div className="data-quality-lineage-flow">
          {[
            [DatabaseZap, "Frozen source", "Smart School snapshot", "Checksum verified"],
            [FileCheck2, "Data contract", "Schema + mapping v3", "Maker-checker published"],
            [ScanSearch, "Rule profile", "8 active controls", profileComplete ? "Complete" : "Ready"],
            [ClipboardCheck, "Exception queue", "12 steward decisions", "Evidence retained"],
            [WandSparkles, "Remediation", "Rollback checkpoint", "Execution locked"],
          ].map(([Icon, title, detail, status], index) => {
            const ItemIcon = Icon as LucideIcon;
            return <span key={title as string}><i><ItemIcon size={17} /></i><strong>{title as string}</strong><small>{detail as string}</small><em>{status as string}</em>{index < 4 && <ArrowRight size={14} />}</span>;
          })}
        </div>
      </section>
    </div>
  );
}

function Rules({ published, onPublish }: { published: boolean; onPublish: () => void }) {
  return (
    <div className="data-quality-stack">
      <section className="panel data-quality-contract-hero">
        <div>
          <span className="data-quality-contract-icon"><Fingerprint size={23} /></span>
          <div><small>DATA CONTRACT · SIS CORE · VERSION 3</small><h2>Student, household, enrollment and finance integrity</h2><p>Schema <code>8f2c…a104</code> · mapping <code>6d71…c920</code> · eight active rules</p></div>
        </div>
        <div><Status tone={published ? "green" : "amber"}>{published ? "Published" : "Approval required"}</Status><button className="data-quality-primary" onClick={onPublish} disabled={published}>{published ? "Contract published" : "Publish contract"}</button></div>
      </section>
      <section className="panel data-quality-rule-table">
        <div className="data-quality-panel-head"><div><h2>Executable quality rules</h2><p>Immutable rule codes · pseudonymous failure samples</p></div><button className="data-quality-secondary"><Sparkles size={14} /> Stage rule</button></div>
        <div className="data-quality-rule-head"><span>Rule</span><span>Dataset</span><span>Control</span><span>Severity</span><span>Pass rate</span></div>
        {qualityRules.map(([code, dataset, control, severity, pass, tone]) => (
          <div className="data-quality-rule-row" key={code}>
            <span><strong>{code}</strong><small>Checksum bound</small></span>
            <span>{dataset}</span><span>{control}</span><span><Status tone={tone as Tone}>{severity}</Status></span><span><strong>{pass}</strong><small>Latest profile</small></span>
          </div>
        ))}
      </section>
    </div>
  );
}

function Exceptions({ assigned, onAssign, duplicateDecided, onDuplicate }: { assigned: boolean; onAssign: () => void; duplicateDecided: boolean; onDuplicate: () => void }) {
  const exceptions = useMemo(() => initialExceptions.map((item, index) => index === 0 && assigned ? { ...item, owner: "Student data steward", state: "Assigned" } : item), [assigned]);
  return (
    <div className="data-quality-stack">
      <section className="data-quality-exception-layout">
        <article className="panel data-quality-exception-card">
          <div className="data-quality-panel-head"><div><small>STEWARD-OWNED QUEUE</small><h2>Quality exceptions</h2></div><Status tone="rose">{assigned ? "11 open" : "12 open"}</Status></div>
          <div className="data-quality-exception-list">
            {exceptions.map((item, index) => <div key={item.id}>
              <span className={`data-quality-severity ${item.severity.toLowerCase()}`}><AlertTriangle size={15} /></span>
              <span><strong>{item.issue}</strong><small>{item.id} · {item.domain} · {item.records}</small></span>
              <span><small>Steward</small><strong>{item.owner}</strong></span>
              <Status tone={item.state === "Accepted" ? "green" : item.state === "Assigned" ? "blue" : "rose"}>{item.state}</Status>
              {index === 0 && <button className="data-quality-secondary" onClick={onAssign} disabled={assigned}>{assigned ? "Assigned" : "Assign exception"}</button>}
            </div>)}
          </div>
        </article>

        <article className="panel data-quality-duplicate-card">
          <div className="data-quality-panel-head"><div><small>DUPLICATE CLUSTER</small><h2>Guardian identity review</h2></div><Split size={19} /></div>
          <div className="data-quality-cluster-visual">
            {["GDN · 28a1", "GDN · 28a7", "GDN · 33c2"].map((ref, index) => <span className={index === 0 && duplicateDecided ? "survivor" : ""} key={ref}><i><UserRoundCheck size={16} /></i><strong>{ref}</strong><small>{index === 0 ? "Verified CNIC hash" : "Phone/name similarity"}</small></span>)}
          </div>
          <div className="data-quality-similarity"><span><small>Similarity</small><strong>97.8%</strong></span><span><small>Shared learners</small><strong>2</strong></span><span><small>Financial links</small><strong>0</strong></span></div>
          <button className="data-quality-primary" onClick={onDuplicate} disabled={duplicateDecided}>{duplicateDecided ? "Merge decision recorded" : "Record merge decision"}</button>
          <p><ShieldCheck size={13} /> A different authorized actor chooses the survivor; member hashes and relationships remain in the evidence ledger.</p>
        </article>
      </section>
    </div>
  );
}

function Remediation({ state, onAdvance }: { state: "Staged" | "Approved" | "Executed"; onAdvance: () => void }) {
  const action = state === "Staged" ? "Approve remediation" : state === "Approved" ? "Execute bounded chunk" : "Execution receipts verified";
  return (
    <div className="data-quality-stack">
      <section className="panel data-quality-remediation-hero">
        <div><span><WandSparkles size={24} /></span><div><small>REMEDIATION PLAN · DQR-2026-018</small><h2>Repair six relationship exceptions without rewriting history</h2><p>Preview checksum, four action chunks and rollback checkpoint are bound to this approval window.</p></div></div>
        <div><Status tone={state === "Executed" ? "green" : state === "Approved" ? "blue" : "amber"}>{state}</Status><button className="data-quality-primary" onClick={onAdvance} disabled={state === "Executed"}>{action}</button></div>
      </section>
      <section className="data-quality-remediation-grid">
        <article className="panel data-quality-impact">
          <div className="data-quality-panel-head"><div><h2>Impact preview</h2><p>Exact records before approval</p></div><GitCompareArrows size={18} /></div>
          {[
            ["Student rows", "0 direct changes", "green"],
            ["Guardian relationships", "6 corrections", "amber"],
            ["Enrollment links", "4 relinks", "blue"],
            ["Ledger entries", "0 money changes", "green"],
            ["Document references", "2 relinks", "violet"],
          ].map(([label, value, tone]) => <span key={label}><i className={tone} /><strong>{label}</strong><em>{value}</em></span>)}
        </article>
        <article className="panel data-quality-action-ledger">
          <div className="data-quality-panel-head"><div><h2>Execution ledger</h2><p>Strictly monotonic and resumable</p></div><Status tone={state === "Executed" ? "green" : "blue"}>{state === "Executed" ? "4 / 4" : state === "Approved" ? "Ready" : "Locked"}</Status></div>
          {[1, 2, 3, 4].map((chunk) => <span className={state === "Executed" ? "complete" : state === "Approved" && chunk === 1 ? "ready" : ""} key={chunk}><i>{state === "Executed" ? <Check size={11} /> : chunk}</i><span><strong>Action chunk {chunk}</strong><small>{["Resolve references", "Relink enrollments", "Rebind documents", "Verify control totals"][chunk - 1]}</small></span><em>{state === "Executed" ? "Verified" : state === "Approved" && chunk === 1 ? "Ready" : "Locked"}</em></span>)}
        </article>
        <article className="panel data-quality-rollback">
          <ShieldCheck size={24} /><small>REVERSIBLE BOUNDARY</small><h2>Rollback checkpoint frozen</h2><p>Before/after checksums and exact relationship totals are required for every action receipt.</p><code>rbk · 790e…42b8</code>
        </article>
      </section>
    </div>
  );
}

function Reconciliation({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant scope", "Contract identity", "Monotonic versions", "Maker-checker publication",
    "Schema checksum", "Mapping checksum", "Rule-code immutability", "Complete rule coverage",
    "Snapshot identity", "Balanced rule results", "Exception linkage", "Steward assignment",
    "Duplicate member integrity", "Separate merge approval", "Survivor membership", "Remediation preview",
    "Rollback checkpoint", "Monotonic actions", "Audit receipt linkage", "Exact control totals",
  ];
  return (
    <div className="data-quality-stack">
      <section className={`panel data-quality-reconcile-hero ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={26} /> : <FileCheck2 size={26} />}</span><div><small>EXACT DATA QUALITY RECONCILIATION</small><h2>{passed ? "20 / 20 controls passed" : "Institution evidence ready to reconcile"}</h2><p>{passed ? "48 evidence rows · zero blockers · reversible rehearsal ready" : "Contracts, profiling, exceptions, duplicates and remediation must match exact totals."}</p></div></div>
        <button className="data-quality-primary" onClick={onRun} disabled={passed}>{passed ? "Reconciled" : "Run 20-control reconciliation"}</button>
      </section>
      <section className="data-quality-reconcile-layout">
        <article className="panel data-quality-control-ledger">
          <div className="data-quality-panel-head"><div><h2>Control ledger</h2><p>Deterministic sanitized evidence</p></div><Status tone={passed ? "green" : "amber"}>{passed ? "Passed" : "Ready"}</Status></div>
          <div>{controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <Check size={11} /> : index + 1}</i><strong>{control}</strong><small>{passed ? "Verified" : "Ready"}</small></span>)}</div>
        </article>
        <article className="panel data-quality-runtime-boundary">
          <Activity size={25} /><small>PRODUCTION BOUNDARY</small><h2>Source complete, live correction locked</h2>
          <p>Real PostgreSQL scans, approved Smart School data, concurrent steward decisions, correction workers and production totals remain required.</p>
          <div><span><strong>48</strong><small>evidence rows</small></span><span><strong>20</strong><small>controls</small></span><span><strong>0</strong><small>blockers</small></span></div>
        </article>
      </section>
    </div>
  );
}

export default function DataQualityCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<Tab>("overview");
  const [profileComplete, setProfileComplete] = useState(false);
  const [contractPublished, setContractPublished] = useState(false);
  const [exceptionAssigned, setExceptionAssigned] = useState(false);
  const [duplicateDecided, setDuplicateDecided] = useState(false);
  const [remediationState, setRemediationState] = useState<"Staged" | "Approved" | "Executed">("Staged");
  const [reconciled, setReconciled] = useState(false);
  const openCount = 12 - (exceptionAssigned ? 1 : 0);
  const remediationAdvance = () => setRemediationState((state) => state === "Staged" ? "Approved" : "Executed");

  return (
    <div className="data-quality-workspace">
      <header className="workspace-heading data-quality-heading">
        <div><small>DATA QUALITY, RECONCILIATION & EXCEPTION CONTROL CENTER</small><h1>Trust every row before it drives a school decision</h1><p>Versioned data contracts, deterministic profiling, steward-owned exceptions, duplicate decisions, reversible correction and exact cross-module totals.</p></div>
        <div className="data-quality-heading-actions"><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence</button><Status tone="green">Tenant-safe source</Status></div>
      </header>

      <section className="data-quality-metrics">
        {[
          [BadgeCheck, "Quality score", profileComplete ? "99.6%" : "98.7%", "Across 5 governed domains", "violet"],
          [ListChecks, "Active rules", "20 controls", "8 blocking · 12 advisory", "blue"],
          [AlertTriangle, "Open exceptions", `${openCount}`, "3 due within 24 hours", "rose"],
          [GitCompareArrows, "Duplicate clusters", duplicateDecided ? "2 pending" : "3 pending", "No silent merges", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as LucideIcon;
          return <article className="panel" key={label as string}><span className={tone as string}><MetricIcon size={19} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <nav className="data-quality-tabs" aria-label="Data Quality Center sections">
        {[
          ["overview", DatabaseZap, "Overview", profileComplete ? "Verified" : "Ready"],
          ["rules", Fingerprint, "Contracts & rules", contractPublished ? "Published" : "1"],
          ["exceptions", AlertTriangle, "Exceptions", `${openCount}`],
          ["remediation", WandSparkles, "Remediation", remediationState],
          ["reconciliation", BadgeCheck, "Reconciliation", reconciled ? "20/20" : "Ready"],
        ].map(([id, Icon, label, badge]) => {
          const TabIcon = Icon as LucideIcon;
          return <button className={tab === id ? "active" : ""} onClick={() => setTab(id as Tab)} key={id as string}><TabIcon size={16} /><span>{label as string}</span><em>{badge as string}</em></button>;
        })}
      </nav>

      {tab === "overview" && <Overview profileComplete={profileComplete} onRun={() => setProfileComplete(true)} />}
      {tab === "rules" && <Rules published={contractPublished} onPublish={() => setContractPublished(true)} />}
      {tab === "exceptions" && <Exceptions assigned={exceptionAssigned} onAssign={() => setExceptionAssigned(true)} duplicateDecided={duplicateDecided} onDuplicate={() => setDuplicateDecided(true)} />}
      {tab === "remediation" && <Remediation state={remediationState} onAdvance={remediationAdvance} />}
      {tab === "reconciliation" && <Reconciliation passed={reconciled} onRun={() => setReconciled(true)} />}

      <section className="data-quality-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only — live correction remains locked</strong><p>Approved sanitized production data, PostgreSQL forced RLS, real profiling/correction workers, concurrency attacks, exact money/relationship reconciliation and authenticated data-owner approval remain required.</p></div><button onClick={onOpenDelivery}>Review gates <ArrowRight size={13} /></button></section>
    </div>
  );
}
