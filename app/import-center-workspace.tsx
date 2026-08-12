"use client";

import {
  ArrowRight,
  BadgeCheck,
  Braces,
  CheckCircle2,
  CircleAlert,
  DatabaseBackup,
  FileCheck2,
  FileDown,
  FileSpreadsheet,
  Fingerprint,
  GitCompareArrows,
  Layers3,
  LockKeyhole,
  Play,
  RotateCcw,
  ShieldCheck,
  UploadCloud,
} from "lucide-react";
import { useMemo, useState } from "react";

type ImportTab = "templates" | "validation" | "execution" | "reconciliation";
type Tone = "green" | "blue" | "amber" | "rose" | "violet";
type BatchState = "Staged" | "Validated" | "Approved" | "Running" | "Completed";

const tabs: Array<{ id: ImportTab; label: string; icon: typeof Braces }> = [
  { id: "templates", label: "Templates", icon: Braces },
  { id: "validation", label: "Validate & map", icon: FileCheck2 },
  { id: "execution", label: "Execute & resume", icon: Play },
  { id: "reconciliation", label: "Reconcile & rollback", icon: GitCompareArrows },
];

const domains = [
  ["Students & households", "v4", "32 columns", "14 foreign-key rules", "Approved"],
  ["Multi-month fees", "v3", "28 columns", "9 money controls", "Approved"],
  ["Attendance & timetable", "v2", "24 columns", "11 identity rules", "Approved"],
  ["Exams & results", "v2", "35 columns", "8 grading controls", "Staged"],
];

const validationRows = [
  ["Schema signature", "Signed template v4", "Matched", "green"],
  ["Required columns", "32 of 32", "Passed", "green"],
  ["Duplicate fingerprint", "0 conflicting files", "Passed", "green"],
  ["Foreign-key graph", "14 relationships", "Passed", "green"],
  ["Row-level validation", "18,420 valid · 0 invalid", "Passed", "green"],
  ["Money control totals", "PKR 42,860,500.00", "Matched", "green"],
] as const;

function ImportStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: Tone }) {
  return <span className={`import-status ${tone}`}>{children}</span>;
}

function TemplatesView({
  templateApproved,
  onApprove,
}: {
  templateApproved: boolean;
  onApprove: () => void;
}) {
  return (
    <div className="import-stack">
      <section className="import-metric-grid">
        {[
          ["Approved templates", templateApproved ? "18" : "17", "8 data domains", Braces, "violet"],
          ["Schema signatures", "100%", "No unsigned mapping", Fingerprint, "green"],
          ["Reusable mappings", "24", "Smart School + XLSX/CSV", Layers3, "blue"],
          ["Pending approval", templateApproved ? "0" : "1", "Maker-checker queue", ShieldCheck, templateApproved ? "green" : "amber"],
        ].map(([label, value, detail, Icon, tone]) => {
          const TileIcon = Icon as typeof Braces;
          return (
            <article className="panel import-metric" key={label as string}>
              <span className={tone as string}><TileIcon size={19} /></span>
              <small>{label as string}</small>
              <strong>{value as string}</strong>
              <p>{detail as string}</p>
            </article>
          );
        })}
      </section>

      <section className="panel import-table-panel">
        <div className="import-panel-head">
          <div>
            <small>VERSIONED CONTRACTS</small>
            <h2>Signed import templates</h2>
            <p>Required columns, foreign keys and control totals are locked before any source file is accepted.</p>
          </div>
          <button className="import-primary" onClick={onApprove} disabled={templateApproved}>
            {templateApproved ? <CheckCircle2 size={16} /> : <ShieldCheck size={16} />}
            {templateApproved ? "Template approved" : "Approve exam template"}
          </button>
        </div>
        <div className="import-template-head">
          <span>Domain</span><span>Version</span><span>Schema</span><span>Controls</span><span>Status</span>
        </div>
        {domains.map(([domain, version, columns, controls, initialStatus], index) => {
          const status = index === 3 && templateApproved ? "Approved" : initialStatus;
          return (
            <div className="import-template-row" key={domain}>
              <span><i><FileSpreadsheet size={16} /></i><strong>{domain}</strong></span>
              <span>{version}</span>
              <span>{columns}</span>
              <span>{controls}</span>
              <ImportStatus tone={status === "Approved" ? "green" : "amber"}>{status}</ImportStatus>
            </div>
          );
        })}
      </section>

      <section className="import-two-col">
        <article className="panel import-contract-card">
          <div className="import-panel-head"><div><h2>Template safety contract</h2><p>Fail closed before upload</p></div><LockKeyhole size={19} /></div>
          {[
            "Template key + version cannot change schema signature",
            "Required fields and formats are explicit",
            "Foreign keys resolve against stable legacy IDs",
            "Money uses integer minor units and exact totals",
            "Separate actor approves every new version",
          ].map((item) => <p key={item}><CheckCircle2 size={15} />{item}</p>)}
        </article>
        <article className="panel import-download-card">
          <span><FileDown size={25} /></span>
          <div><small>SAFE START</small><h2>Export the class & section template first</h2><p>Users receive the accepted identifiers and append fee, arrears or other domain columns without changing student identity.</p></div>
          <button>Download signed XLSX <ArrowRight size={15} /></button>
        </article>
      </section>
    </div>
  );
}

function ValidationView({
  validated,
  onValidate,
}: {
  validated: boolean;
  onValidate: () => void;
}) {
  return (
    <div className="import-stack">
      <section className="panel import-dropzone">
        <div><span><UploadCloud size={25} /></span><div><small>FINGERPRINTED SOURCE</small><h2>Smart School multi-domain rehearsal</h2><p>school_rehearsal_2026_07.xlsx · 18,420 rows · SHA-256 verified</p></div></div>
        <button className="import-primary" onClick={onValidate} disabled={validated}>{validated ? "Validation passed" : "Run validation"}</button>
      </section>
      <section className="import-validation-layout">
        <article className="panel import-checks">
          <div className="import-panel-head"><div><h2>Preflight validation</h2><p>Schema, duplicates, relationships and control totals</p></div><ImportStatus tone={validated ? "green" : "amber"}>{validated ? "6/6 passed" : "Not run"}</ImportStatus></div>
          {validationRows.map(([label, evidence, result, tone]) => (
            <div key={label}>
              <span className={validated ? tone : "amber"}>{validated ? <CheckCircle2 size={16} /> : <CircleAlert size={16} />}</span>
              <span><strong>{label}</strong><small>{evidence}</small></span>
              <ImportStatus tone={validated ? tone : "amber"}>{validated ? result : "Waiting"}</ImportStatus>
            </div>
          ))}
        </article>
        <article className="panel import-error-card">
          <div className="import-panel-head"><div><h2>Error workbook</h2><p>Every rejected row stays actionable</p></div><FileSpreadsheet size={18} /></div>
          <div className="import-error-score"><strong>{validated ? "0" : "—"}</strong><span>blocking rows</span></div>
          <p>Row number, field, reason code, original value and suggested correction are exported without exposing unrelated records.</p>
          <button disabled={!validated}><FileDown size={15} /> Download error workbook</button>
          <div className="import-evidence-note"><Fingerprint size={15} /><span>Workbook and validation report are checksum-bound to this source fingerprint.</span></div>
        </article>
      </section>
    </div>
  );
}

function ExecutionView({
  batchState,
  onAdvance,
}: {
  batchState: BatchState;
  onAdvance: () => void;
}) {
  const stages: BatchState[] = ["Staged", "Validated", "Approved", "Running", "Completed"];
  const currentIndex = stages.indexOf(batchState);
  const nextLabel: Record<BatchState, string> = {
    Staged: "Record validation",
    Validated: "Approve batch",
    Approved: "Start bounded import",
    Running: "Commit final chunk",
    Completed: "Import completed",
  };
  return (
    <div className="import-stack">
      <section className="panel import-execution-hero">
        <div><small>RESUMABLE EXECUTION</small><h2>IMP-2026-0730 · Students & households</h2><p>18,420 source rows · 500-row chunks · no destructive overwrite</p></div>
        <button className="import-primary" onClick={onAdvance} disabled={batchState === "Completed"}><Play size={15} />{nextLabel[batchState]}</button>
      </section>
      <section className="panel import-stepper">
        {stages.map((stage, index) => (
          <div className={index <= currentIndex ? "done" : ""} key={stage}>
            <span>{index < currentIndex ? <CheckCircle2 size={16} /> : index + 1}</span>
            <strong>{stage}</strong>
            {index < stages.length - 1 && <i />}
          </div>
        ))}
      </section>
      <section className="import-two-col execution">
        <article className="panel import-chunks">
          <div className="import-panel-head"><div><h2>Checkpoint ledger</h2><p>Monotonic chunks can resume after interruption</p></div><DatabaseBackup size={18} /></div>
          {[
            ["Chunk 01", "Rows 1–500", "500 imported", "7f2a…91c4"],
            ["Chunk 02", "Rows 501–1,000", "500 imported", "6be1…e077"],
            ["Chunk 03", "Rows 1,001–1,500", batchState === "Running" || batchState === "Completed" ? "500 imported" : "Queued", batchState === "Running" || batchState === "Completed" ? "2a48…55bf" : "—"],
          ].map(([chunk, range, status, checksum]) => (
            <div key={chunk}><span><strong>{chunk}</strong><small>{range}</small></span><ImportStatus tone={status === "Queued" ? "amber" : "green"}>{status}</ImportStatus><code>{checksum}</code></div>
          ))}
        </article>
        <article className="panel import-execution-guard">
          <div className="import-panel-head"><div><h2>Execution guardrails</h2><p>Worker-enforced boundaries</p></div><ShieldCheck size={18} /></div>
          {[
            ["Approved source only", "Fingerprint + mapping checksum"],
            ["Atomic chunk", "Source = target + rejected"],
            ["Stable identity", "Legacy ID ledger retained"],
            ["No silent overwrite", "Expected-version conflicts stop"],
            ["Rollback ready", "Checkpoint before every commit"],
          ].map(([title, detail]) => <p key={title}><BadgeCheck size={15} /><span><strong>{title}</strong><small>{detail}</small></span></p>)}
        </article>
      </section>
    </div>
  );
}

function ReconciliationView({
  reconciled,
  rollbackVerified,
  onReconcile,
  onRollback,
}: {
  reconciled: boolean;
  rollbackVerified: boolean;
  onReconcile: () => void;
  onRollback: () => void;
}) {
  const checks = useMemo(() => [
    ["Rows", "18,420", "18,420", reconciled],
    ["Relationships", "27,684", "27,684", reconciled],
    ["Fee control", "PKR 42,860,500", "PKR 42,860,500", reconciled],
    ["Orphans", "0", "0", reconciled],
    ["Duplicate fingerprints", "0", "0", reconciled],
  ], [reconciled]);

  return (
    <div className="import-stack">
      <section className="import-reconcile-grid">
        <article className="panel import-reconcile-score">
          <span className={reconciled ? "green" : "amber"}>{reconciled ? <CheckCircle2 size={24} /> : <GitCompareArrows size={24} />}</span>
          <div><small>RECONCILIATION</small><strong>{reconciled ? "16/16" : "Ready"}</strong><p>{reconciled ? "Zero blockers" : "Run exact controls"}</p></div>
          <button className="import-primary" onClick={onReconcile} disabled={reconciled}>{reconciled ? "Controls passed" : "Run reconciliation"}</button>
        </article>
        <article className="panel import-reconcile-score">
          <span className={rollbackVerified ? "green" : "blue"}><RotateCcw size={24} /></span>
          <div><small>ROLLBACK PROOF</small><strong>{rollbackVerified ? "Verified" : "Prepared"}</strong><p>Dual-controlled exact reversal</p></div>
          <button onClick={onRollback} disabled={rollbackVerified}>{rollbackVerified ? "Receipt locked" : "Simulate rollback"}</button>
        </article>
      </section>
      <section className="panel import-reconcile-table">
        <div className="import-panel-head"><div><h2>Source-to-target controls</h2><p>Every relationship and money total must match before completion</p></div><ImportStatus tone={reconciled ? "green" : "amber"}>{reconciled ? "Passed" : "Pending"}</ImportStatus></div>
        <div className="import-reconcile-head"><span>Control</span><span>Source</span><span>Target</span><span>Result</span></div>
        {checks.map(([label, source, target, passed]) => (
          <div className="import-reconcile-row" key={label as string}><strong>{label as string}</strong><span>{source as string}</span><span>{target as string}</span><ImportStatus tone={passed ? "green" : "amber"}>{passed ? "Matched" : "Waiting"}</ImportStatus></div>
        ))}
      </section>
      <section className="panel import-runtime-note">
        <CircleAlert size={20} />
        <div><strong>Source evidence only — production import remains locked</strong><p>Real PostgreSQL execution, approved sanitized data, object storage, worker concurrency, restore rehearsal and authenticated approval remain required.</p></div>
      </section>
    </div>
  );
}

export default function ImportCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<ImportTab>("templates");
  const [templateApproved, setTemplateApproved] = useState(false);
  const [validated, setValidated] = useState(false);
  const [batchState, setBatchState] = useState<BatchState>("Staged");
  const [reconciled, setReconciled] = useState(false);
  const [rollbackVerified, setRollbackVerified] = useState(false);

  const advanceBatch = () => {
    const order: BatchState[] = ["Staged", "Validated", "Approved", "Running", "Completed"];
    setBatchState((current) => order[Math.min(order.indexOf(current) + 1, order.length - 1)]);
  };

  return (
    <div className="import-workspace">
      <header className="import-hero">
        <div>
          <span className="import-hero-icon"><DatabaseBackup size={23} /></span>
          <div><small>SAFE IMPORT & MIGRATION CONTROL CENTER</small><h1>Move legacy data without losing identity, money or rollback authority</h1><p>Signed templates, dry-run validation, duplicate-safe execution, exact reconciliation and reversible checkpoints in one governed workflow.</p></div>
        </div>
        <div className="import-hero-actions"><ImportStatus tone="amber">Runtime proof pending</ImportStatus><button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button></div>
      </header>

      <nav className="import-tabs" aria-label="Import Center sections">
        {tabs.map(({ id, label, icon: Icon }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={16} />{label}</button>)}
      </nav>

      {tab === "templates" && <TemplatesView templateApproved={templateApproved} onApprove={() => setTemplateApproved(true)} />}
      {tab === "validation" && <ValidationView validated={validated} onValidate={() => { setValidated(true); setBatchState("Validated"); }} />}
      {tab === "execution" && <ExecutionView batchState={batchState} onAdvance={advanceBatch} />}
      {tab === "reconciliation" && <ReconciliationView reconciled={reconciled} rollbackVerified={rollbackVerified} onReconcile={() => { setReconciled(true); setBatchState("Completed"); }} onRollback={() => setRollbackVerified(true)} />}
    </div>
  );
}
