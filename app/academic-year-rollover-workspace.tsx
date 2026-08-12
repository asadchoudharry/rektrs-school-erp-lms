"use client";

import {
  ArrowRight,
  BadgeCheck,
  BookOpenCheck,
  CalendarDays,
  CheckCircle2,
  CircleAlert,
  FileCheck2,
  Fingerprint,
  GraduationCap,
  LockKeyhole,
  ReceiptText,
  RotateCcw,
  ShieldCheck,
  UsersRound,
  WalletCards,
} from "lucide-react";
import { useMemo, useState } from "react";

type RolloverTab = "readiness" | "decisions" | "execution" | "reconciliation";
type Tone = "green" | "blue" | "amber" | "rose" | "violet";

const tabs = [
  ["readiness", "Readiness", ShieldCheck],
  ["decisions", "Student decisions", UsersRound],
  ["execution", "Execution", RotateCcw],
  ["reconciliation", "Reconciliation", FileCheck2],
] as const;

const decisionRows = [
  ["AR-•••-2841", "Grade 1 · A", "Grade 2 · A", "Promote", "PKR 0"],
  ["AR-•••-2842", "Grade 4 · B", "Grade 5 · B", "Promote", "PKR 4,500"],
  ["AR-•••-2843", "Grade 7 · A", "Grade 7 · A", "Retain", "PKR 0"],
  ["AR-•••-2844", "Grade 10 · A", "Alumni 2027", "Graduate", "PKR 2,000"],
  ["AR-•••-2845", "Grade 3 · C", "Grade 4 · B", "Transfer", "PKR 0"],
];

function Status({ children, tone = "blue" }: { children: React.ReactNode; tone?: Tone }) {
  return <span className={`rollover-status ${tone}`}>{children}</span>;
}

function ReadinessView({ ready, onRun }: { ready: boolean; onRun: () => void }) {
  const controls = [
    ["Result publications locked", "1,248 / 1,248", "No mutable marks remain", BookOpenCheck, true],
    ["Finance period control", ready ? "0 blockers" : "3 checks", ready ? "Balances frozen" : "Awaiting dry run", WalletCards, ready],
    ["Attendance corrections", ready ? "0 open" : "2 reviews", ready ? "All decisions linked" : "Awaiting dry run", BadgeCheck, ready],
    ["Target structure map", ready ? "42 / 42" : "39 / 42", ready ? "Sections resolved" : "3 mappings to verify", GraduationCap, ready],
  ] as const;

  return (
    <div className="rollover-stack">
      <section className="rollover-metrics">
        {[
          ["Learners in scope", "2,486", "42 sections", UsersRound, "violet"],
          ["Promotion candidates", "2,214", "89.1% of cohort", GraduationCap, "blue"],
          ["Fee carry-forward", "PKR 3.82M", "Immutable sub-ledger", WalletCards, "amber"],
          ["Blocking controls", ready ? "0" : "5", ready ? "Ready for decisions" : "Dry run required", ShieldCheck, ready ? "green" : "rose"],
        ].map(([label, value, detail, Icon, tone]) => (
          <article className="panel rollover-metric" key={label as string}>
            <span className={tone as string}><Icon size={18} /></span>
            <small>{label as string}</small>
            <strong>{value as string}</strong>
            <p>{detail as string}</p>
          </article>
        ))}
      </section>

      <section className="rollover-grid readiness">
        <article className="panel rollover-control-card">
          <div className="rollover-panel-head">
            <div><small>FAIL-CLOSED READINESS</small><h2>Year-end control matrix</h2><p>Every mutable source is frozen before a student decision can be approved.</p></div>
            <button className="rollover-primary" onClick={onRun} disabled={ready}>
              {ready ? <CheckCircle2 size={15} /> : <ShieldCheck size={15} />}
              {ready ? "14 / 14 controls passed" : "Run governed readiness"}
            </button>
          </div>
          <div className="rollover-control-list">
            {controls.map(([title, value, detail, Icon, passed]) => (
              <div key={title}>
                <span className={passed ? "passed" : "pending"}><Icon size={17} /></span>
                <span><strong>{title}</strong><small>{detail}</small></span>
                <Status tone={passed ? "green" : "amber"}>{value}</Status>
              </div>
            ))}
          </div>
        </article>
        <article className="panel rollover-checkpoint">
          <div className="rollover-panel-head"><div><small>RECOVERY BOUNDARY</small><h2>Pre-rollover checkpoint</h2></div><LockKeyhole size={18} /></div>
          <div className="rollover-ring"><strong>{ready ? "100%" : "72%"}</strong><small>evidence frozen</small></div>
          {[
            ["Source scope", "8ea1…3c90"],
            ["Target structure", ready ? "b93f…11d2" : "Pending"],
            ["Ledger snapshot", ready ? "6f4c…90aa" : "Pending"],
            ["Rollback point", "c824…e107"],
          ].map(([label, value]) => <p key={label}><span>{label}</span><strong>{value}</strong></p>)}
        </article>
      </section>
    </div>
  );
}

function DecisionsView({ ready, approved, onApprove }: { ready: boolean; approved: boolean; onApprove: () => void }) {
  return (
    <div className="rollover-stack">
      <section className="panel rollover-decision-hero">
        <div>
          <span><GraduationCap size={24} /></span>
          <div><small>PSEUDONYMOUS DECISION SET</small><h2>2,486 learner outcomes</h2><p>Promote 2,214 · retain 106 · graduate 142 · transfer/withdraw 24</p></div>
        </div>
        <button className="rollover-primary" onClick={onApprove} disabled={!ready || approved}>
          {approved ? <CheckCircle2 size={15} /> : <ShieldCheck size={15} />}
          {approved ? "Decision set approved" : ready ? "Approve complete decision set" : "Pass readiness first"}
        </button>
      </section>
      <section className="panel rollover-table-panel">
        <div className="rollover-panel-head">
          <div><h2>Decision review sample</h2><p>Direct identity is excluded; each row is sequence and evidence-checksum bound.</p></div>
          <Status tone={approved ? "green" : ready ? "amber" : "rose"}>{approved ? "Approved" : ready ? "Awaiting checker" : "Locked"}</Status>
        </div>
        <div className="rollover-table-head"><span>Learner ref</span><span>From</span><span>To</span><span>Decision</span><span>Carry-forward</span></div>
        {decisionRows.map(([student, from, to, decision, balance]) => (
          <div className="rollover-table-row" key={student}>
            <span><i><UsersRound size={15} /></i><strong>{student}</strong></span>
            <span>{from}</span><span>{to}</span>
            <Status tone={decision === "Promote" ? "green" : decision === "Retain" ? "amber" : "blue"}>{decision}</Status>
            <strong>{balance}</strong>
          </div>
        ))}
      </section>
      <section className="rollover-summary-cards">
        {[
          ["Promotion coverage", "100%", "All 2,486 learners classified", CheckCircle2],
          ["Section capacity", "42 / 42", "No target class exceeds capacity", CalendarDays],
          ["Ledger balance", "PKR 3.82M", "Debit = credit in minor units", ReceiptText],
        ].map(([title, value, detail, Icon]) => (
          <article className="panel" key={title as string}><Icon size={18} /><span><small>{title as string}</small><strong>{value as string}</strong><p>{detail as string}</p></span></article>
        ))}
      </section>
    </div>
  );
}

function ExecutionView({ approved, chunks, onExecute }: { approved: boolean; chunks: number; onExecute: () => void }) {
  const total = 4;
  const progress = Math.round((chunks / total) * 100);
  return (
    <div className="rollover-stack">
      <section className="panel rollover-execution-hero">
        <div>
          <small>RESUMABLE EXECUTION</small><h2>{chunks === total ? "All bounded chunks committed" : `Chunk ${Math.min(chunks + 1, total)} of ${total}`}</h2>
          <p>Student lifecycle, section placement and fee carry-forward commit under the same monotonic receipt.</p>
        </div>
        <button className="rollover-primary" onClick={onExecute} disabled={!approved || chunks === total}>
          {chunks === total ? <CheckCircle2 size={15} /> : <ArrowRight size={15} />}
          {chunks === total ? "Execution complete" : approved ? "Execute next bounded chunk" : "Approval required"}
        </button>
      </section>
      <section className="panel rollover-progress-card">
        <div className="rollover-panel-head"><div><h2>Rollover progress</h2><p>Resume begins after the last verified receipt—never from a guessed row.</p></div><strong>{progress}%</strong></div>
        <div className="rollover-progress"><i style={{ width: `${progress}%` }} /></div>
        <div className="rollover-chunks">
          {[
            ["01", "Grades KG–3", "682 learners"],
            ["02", "Grades 4–6", "721 learners"],
            ["03", "Grades 7–9", "801 learners"],
            ["04", "Grade 10 + exceptions", "282 learners"],
          ].map(([id, title, detail], index) => (
            <div className={index < chunks ? "done" : index === chunks && approved ? "active" : ""} key={id}>
              <span>{index < chunks ? <CheckCircle2 size={15} /> : id}</span>
              <strong>{title}</strong><small>{detail}</small>
              <Status tone={index < chunks ? "green" : index === chunks && approved ? "blue" : "amber"}>{index < chunks ? "Committed" : index === chunks && approved ? "Next" : "Queued"}</Status>
            </div>
          ))}
        </div>
      </section>
      <section className="rollover-grid evidence">
        <article className="panel">
          <Fingerprint size={18} /><div><small>LATEST RECEIPT</small><h3>{chunks ? `Chunk ${String(chunks).padStart(2, "0")} · 5bc${chunks}…89af` : "No execution receipt"}</h3><p>Prior checkpoint and target checksum form a verifiable chain.</p></div>
        </article>
        <article className="panel">
          <WalletCards size={18} /><div><small>CARRY-FORWARD CONTROL</small><h3>{chunks ? `PKR ${(chunks * 0.955).toFixed(2)}M balanced` : "Awaiting execution"}</h3><p>Debit and credit remain equal in integer minor units.</p></div>
        </article>
      </section>
    </div>
  );
}

function ReconciliationView({
  complete,
  canReconcile,
  reconciled,
  onReconcile,
  onComplete,
}: {
  complete: boolean;
  canReconcile: boolean;
  reconciled: boolean;
  onReconcile: () => void;
  onComplete: () => void;
}) {
  const checks = useMemo(() => [
    ["Decision coverage", "2,486 = 2,486", reconciled],
    ["Source / target rows", "2,486 = 2,486", reconciled],
    ["Fee carry-forward", "PKR 3.82M = PKR 3.82M", reconciled],
    ["Section capacity", "42 / 42 passed", reconciled],
    ["Transport continuity", "612 / 612 mapped", reconciled],
    ["Hostel continuity", "84 / 84 mapped", reconciled],
    ["Audit receipt chain", "8 / 8 linked", reconciled],
  ], [reconciled]);

  return (
    <div className="rollover-stack">
      <section className={`panel rollover-reconcile-hero ${reconciled ? "passed" : ""}`}>
        <div><span>{reconciled ? <CheckCircle2 size={25} /> : <FileCheck2 size={25} />}</span><div><small>EXACT CONTROL TOTALS</small><h2>{complete ? "Academic year rollover closed" : reconciled ? "18 / 18 controls passed" : "Final reconciliation pending"}</h2><p>{reconciled ? "Zero blockers · source = target · debit = credit" : "Execution evidence must be complete before reconciliation."}</p></div></div>
        <div className="rollover-actions">
          <button className="rollover-secondary" onClick={onReconcile} disabled={!canReconcile || reconciled}>{reconciled ? "Reconciled" : "Run reconciliation"}</button>
          <button className="rollover-primary" onClick={onComplete} disabled={!reconciled || complete}>{complete ? <CheckCircle2 size={15} /> : <LockKeyhole size={15} />}{complete ? "Year closed" : "Approve final close"}</button>
        </div>
      </section>
      <section className="rollover-grid reconcile">
        <article className="panel rollover-reconcile-list">
          <div className="rollover-panel-head"><div><h2>Reconciliation controls</h2><p>Every domain must match before close.</p></div><Status tone={reconciled ? "green" : "amber"}>{reconciled ? "Passed" : "Waiting"}</Status></div>
          {checks.map(([label, value, passed]) => <div key={label as string}><span className={passed ? "passed" : ""}>{passed ? <CheckCircle2 size={15} /> : <CircleAlert size={15} />}</span><strong>{label as string}</strong><small>{value as string}</small></div>)}
        </article>
        <article className="panel rollover-rollback-card">
          <div className="rollover-panel-head"><div><small>REVERSIBLE WINDOW</small><h2>Rollback authority</h2></div><RotateCcw size={18} /></div>
          <p>The original checkpoint remains available until the verified stabilization window closes.</p>
          {[
            ["Checkpoint", "c824…e107"],
            ["Expected restore", "2,486 learners"],
            ["Verification", "Different actor required"],
            ["Window", "48 hours after close"],
          ].map(([label, value]) => <div key={label}><span>{label}</span><strong>{value}</strong></div>)}
          <button className="rollover-danger" disabled={!complete}><RotateCcw size={14} /> Request dual-controlled rollback</button>
        </article>
      </section>
    </div>
  );
}

export default function AcademicYearRolloverWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<RolloverTab>("readiness");
  const [ready, setReady] = useState(false);
  const [approved, setApproved] = useState(false);
  const [chunks, setChunks] = useState(0);
  const [reconciled, setReconciled] = useState(false);
  const [complete, setComplete] = useState(false);

  return (
    <div className="rollover-workspace">
      <header className="workspace-heading rollover-heading">
        <div><span className="eyebrow"><CalendarDays size={14} /> ACADEMIC YEAR CONTROL</span><h1>Close, promote & roll forward</h1><p>Move Islamia Model Public School from 2026–27 to 2027–28 without losing one learner, balance or operational assignment.</p></div>
        <div className="rollover-heading-actions"><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence</button><Status tone={complete ? "green" : ready ? "blue" : "amber"}>{complete ? "Completed" : ready ? "Ready in source" : "Readiness pending"}</Status></div>
      </header>
      <section className="panel rollover-session-bar">
        <div><small>FROM SESSION</small><strong>2026–27</strong><span>Current · closes 31 Mar 2027</span></div>
        <ArrowRight size={18} />
        <div><small>TO SESSION</small><strong>2027–28</strong><span>42 sections · starts 01 Apr 2027</span></div>
        <div className="rollover-freeze"><LockKeyhole size={16} /><span><small>ROLLBACK CHECKPOINT</small><strong>Evidence frozen</strong></span></div>
      </section>
      <nav className="rollover-tabs" aria-label="Academic year rollover stages">
        {tabs.map(([id, label, Icon]) => <button className={tab === id ? "active" : ""} onClick={() => setTab(id)} key={id}><Icon size={16} /><span>{label}</span>{id === "readiness" && ready && <CheckCircle2 size={13} />}{id === "decisions" && approved && <CheckCircle2 size={13} />}{id === "execution" && chunks === 4 && <CheckCircle2 size={13} />}{id === "reconciliation" && reconciled && <CheckCircle2 size={13} />}</button>)}
      </nav>
      {tab === "readiness" && <ReadinessView ready={ready} onRun={() => setReady(true)} />}
      {tab === "decisions" && <DecisionsView ready={ready} approved={approved} onApprove={() => setApproved(true)} />}
      {tab === "execution" && <ExecutionView approved={approved} chunks={chunks} onExecute={() => setChunks((value) => Math.min(4, value + 1))} />}
      {tab === "reconciliation" && <ReconciliationView complete={complete} canReconcile={chunks === 4} reconciled={reconciled} onReconcile={() => setReconciled(true)} onComplete={() => setComplete(true)} />}
    </div>
  );
}
