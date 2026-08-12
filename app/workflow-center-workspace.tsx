"use client";

import {
  AlarmClock,
  ArrowRight,
  BadgeCheck,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  Clock3,
  FileCheck2,
  Filter,
  GitBranch,
  History,
  Layers3,
  LockKeyhole,
  RotateCcw,
  Search,
  Send,
  ShieldCheck,
  Sparkles,
  UsersRound,
  Workflow,
} from "lucide-react";
import { useMemo, useState } from "react";

type Tab = "inbox" | "sla" | "library" | "reconciliation";
type TaskStatus = "Pending" | "Escalated" | "Delegated" | "Returned" | "Approved";
type Task = {
  id: string;
  title: string;
  detail: string;
  domain: string;
  owner: string;
  priority: "Critical" | "High" | "Normal";
  due: string;
  minutes: number;
  status: TaskStatus;
  steps: string[];
};

const initialTasks: Task[] = [
  {
    id: "WF-02918",
    title: "Fee concession · Grade 7",
    detail: "PKR 48,000 · sibling policy · 2 learners",
    domain: "Finance",
    owner: "Finance controller",
    priority: "Critical",
    due: "11 min overdue",
    minutes: -11,
    status: "Escalated",
    steps: ["Requested", "Principal reviewed", "Finance approval", "Ledger worker"],
  },
  {
    id: "WF-02921",
    title: "Grade 8 result publication",
    detail: "128 learners · Term I · result lock verified",
    domain: "Exams",
    owner: "Examination controller",
    priority: "High",
    due: "18 min left",
    minutes: 18,
    status: "Pending",
    steps: ["Marks locked", "Controller approval", "Publication worker"],
  },
  {
    id: "WF-02923",
    title: "July payroll release",
    detail: "132 employees · bank export checksum ready",
    domain: "HR & payroll",
    owner: "Institution owner",
    priority: "High",
    due: "43 min left",
    minutes: 43,
    status: "Delegated",
    steps: ["Payroll prepared", "Finance review", "Owner approval", "Bank export"],
  },
  {
    id: "WF-02927",
    title: "Admission exception · Grade 3",
    detail: "Age waiver · policy evidence attached",
    domain: "Admissions",
    owner: "Principal",
    priority: "Normal",
    due: "2h 14m left",
    minutes: 134,
    status: "Returned",
    steps: ["Application checked", "Exception review", "Offer decision"],
  },
  {
    id: "WF-02930",
    title: "Purchase order · science lab",
    detail: "PKR 286,500 · three quotations compared",
    domain: "Inventory",
    owner: "Procurement approver",
    priority: "Normal",
    due: "3h 08m left",
    minutes: 188,
    status: "Pending",
    steps: ["Request verified", "Budget checked", "PO approval"],
  },
  {
    id: "WF-02931",
    title: "Transport route change",
    detail: "Route 04 · guardian impact review complete",
    domain: "Transport",
    owner: "Operations manager",
    priority: "Normal",
    due: "5h 20m left",
    minutes: 320,
    status: "Approved",
    steps: ["Route impact", "Safety approval", "Publish to guardians"],
  },
];

const statusTone: Record<TaskStatus, string> = {
  Pending: "amber",
  Escalated: "rose",
  Delegated: "violet",
  Returned: "blue",
  Approved: "green",
};

function Status({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`workflow-status ${tone}`}>{children}</span>;
}

function Inbox({
  tasks,
  selected,
  onSelect,
  onDecide,
  delegated,
  onDelegate,
}: {
  tasks: Task[];
  selected: Task;
  onSelect: (id: string) => void;
  onDecide: (outcome: "Approved" | "Returned") => void;
  delegated: boolean;
  onDelegate: () => void;
}) {
  const [filter, setFilter] = useState("All");
  const [query, setQuery] = useState("");
  const filtered = tasks.filter((task) => (
    (filter === "All" || task.status === filter || task.domain === filter)
    && `${task.title} ${task.detail} ${task.id}`.toLowerCase().includes(query.toLowerCase())
  ));

  return (
    <div className="workflow-inbox-layout">
      <section className="panel workflow-queue">
        <div className="workflow-panel-head">
          <div><h2>Approval inbox</h2><p>Priority, SLA and expected-version ordered</p></div>
          <button className="workflow-icon-button" aria-label="Filter tasks"><Filter size={17} /></button>
        </div>
        <div className="workflow-search">
          <Search size={16} />
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search task or reference" aria-label="Search workflow tasks" />
        </div>
        <div className="workflow-filters">
          {["All", "Pending", "Escalated", "Finance", "Exams"].map((label) => (
            <button className={filter === label ? "active" : ""} onClick={() => setFilter(label)} key={label}>{label}</button>
          ))}
        </div>
        <div className="workflow-task-list">
          {filtered.map((task) => (
            <button className={`workflow-task ${selected.id === task.id ? "selected" : ""}`} onClick={() => onSelect(task.id)} key={task.id}>
              <span className={`workflow-domain-dot ${task.domain.toLowerCase().replaceAll(" ", "-").replace("&", "and")}`}><Workflow size={16} /></span>
              <span className="workflow-task-copy">
                <span><strong>{task.title}</strong><small>{task.id}</small></span>
                <small>{task.detail}</small>
                <span><em>{task.domain}</em><em>{task.owner}</em></span>
              </span>
              <span className="workflow-task-state">
                <Status tone={statusTone[task.status]}>{task.status}</Status>
                <small className={task.minutes < 0 ? "overdue" : ""}><Clock3 size={12} />{task.due}</small>
              </span>
              <ChevronRight size={16} />
            </button>
          ))}
        </div>
        <div className="workflow-queue-foot"><span>Showing {filtered.length} of 24 active tasks</span><button>View all pages <ArrowRight size={13} /></button></div>
      </section>

      <aside className="panel workflow-inspector">
        <div className="workflow-inspector-top">
          <span className="workflow-task-reference">{selected.id}</span>
          <Status tone={statusTone[selected.status]}>{selected.status}</Status>
        </div>
        <div className="workflow-inspector-title">
          <span><FileCheck2 size={21} /></span>
          <div><h2>{selected.title}</h2><p>{selected.detail}</p></div>
        </div>
        <div className="workflow-trust-strip">
          <span><ShieldCheck size={15} /><strong>Identity separated</strong><small>Requester ≠ approver</small></span>
          <span><LockKeyhole size={15} /><strong>Evidence locked</strong><small>SHA-256 receipt</small></span>
        </div>
        <div className="workflow-meta-grid">
          {[
            ["Domain", selected.domain],
            ["Current owner", delegated ? "Deputy approver" : selected.owner],
            ["Priority", selected.priority],
            ["SLA", selected.due],
          ].map(([label, value]) => <div key={label}><small>{label}</small><strong>{value}</strong></div>)}
        </div>
        <div className="workflow-stepper">
          <div className="workflow-panel-head"><div><h3>Governed path</h3><p>Source-owned state transitions</p></div><GitBranch size={17} /></div>
          {selected.steps.map((step, index) => {
            const done = index < Math.max(1, selected.status === "Approved" ? selected.steps.length - 1 : 2);
            return <div className={done ? "done" : ""} key={step}><span>{done ? <Check size={12} /> : index + 1}</span><p><strong>{step}</strong><small>{done ? "Receipt verified" : "Waiting for authorized action"}</small></p></div>;
          })}
        </div>
        <div className="workflow-evidence-note"><CircleAlert size={16} /><p><strong>Expected version 7</strong><span>Any parallel change invalidates this decision and forces a refresh.</span></p></div>
        <div className="workflow-decision-actions">
          <button className="workflow-primary" onClick={() => onDecide("Approved")} disabled={selected.status === "Approved"}><BadgeCheck size={15} />{selected.status === "Approved" ? "Approval recorded" : "Approve selected task"}</button>
          <button className="workflow-secondary" onClick={() => onDecide("Returned")}><RotateCcw size={15} />Return for correction</button>
        </div>
        <button className="workflow-delegate" onClick={onDelegate} disabled={delegated}><UsersRound size={15} />{delegated ? "Bounded delegation active" : "Record bounded delegation"}</button>
      </aside>
    </div>
  );
}

function SlaWorkspace({ checked, onCheck }: { checked: boolean; onCheck: () => void }) {
  const rows = [
    ["Finance & fees", "8", "2", "97.2%", "11m", "rose"],
    ["Exams & academics", "6", "0", "99.1%", "18m", "violet"],
    ["HR & payroll", "4", "1", "96.4%", "43m", "amber"],
    ["Admissions", "3", "0", "100%", "2h", "green"],
    ["Operations", "3", "0", "98.7%", "3h", "blue"],
  ];
  return (
    <div className="workflow-stack">
      <section className="panel workflow-sla-hero">
        <div><span><AlarmClock size={25} /></span><div><small>SERVER-DERIVED SLA TRUTH</small><h2>{checked ? "Escalation evidence refreshed" : "3 tasks need escalation review"}</h2><p>Due time, current state and monotonic escalation level are calculated by the workflow service.</p></div></div>
        <button className="workflow-primary" onClick={onCheck} disabled={checked}>{checked ? <CheckCircle2 size={15} /> : <Sparkles size={15} />}{checked ? "SLA check complete" : "Run SLA escalation check"}</button>
      </section>
      <section className="workflow-sla-grid">
        <article className="panel workflow-sla-table">
          <div className="workflow-panel-head"><div><h2>Domain SLA health</h2><p>Last 24 hours · tenant-local timezone</p></div><Status tone="green">98.3% within SLA</Status></div>
          <div className="workflow-sla-head"><span>Domain</span><span>Open</span><span>Overdue</span><span>Within SLA</span><span>Next due</span></div>
          {rows.map(([domain, open, overdue, rate, due, tone]) => (
            <div className="workflow-sla-row" key={domain}>
              <span><i className={tone} /> <strong>{domain}</strong></span><span>{open}</span><span className={Number(overdue) ? "negative" : ""}>{overdue}</span><span>{rate}</span><span>{due}</span>
            </div>
          ))}
        </article>
        <article className="panel workflow-escalation-policy">
          <div className="workflow-panel-head"><div><h2>Escalation ladder</h2><p>Policy v6 · separately approved</p></div><Layers3 size={18} /></div>
          {[
            ["L0", "Assigned approver", "At creation", "green"],
            ["L1", "Domain controller", "SLA + 0m", "amber"],
            ["L2", "Institution admin", "SLA + 30m", "rose"],
            ["L3", "Institution owner", "SLA + 120m", "violet"],
          ].map(([level, role, delay, tone]) => <div key={level}><span className={tone}>{level}</span><p><strong>{role}</strong><small>{delay}</small></p><ChevronRight size={15} /></div>)}
          <p className="workflow-policy-note"><LockKeyhole size={14} /> No client may set overdue status or skip an escalation level.</p>
        </article>
      </section>
    </div>
  );
}

function Library({ state, onAdvance }: { state: "Active v7" | "Pending approval" | "Active v8"; onAdvance: () => void }) {
  const definitions = [
    ["Fee concession", "Finance", "4 steps", "45 min", state],
    ["Result publication", "Exams", "3 steps", "30 min", "Active v5"],
    ["Payroll release", "HR", "4 steps", "90 min", "Active v4"],
    ["Admission exception", "Admissions", "3 steps", "4 hours", "Active v3"],
    ["Purchase order", "Inventory", "3 steps", "8 hours", "Active v6"],
  ];
  return (
    <div className="workflow-stack">
      <section className="panel workflow-library-head">
        <div><span><Workflow size={22} /></span><div><small>VERSIONED POLICY LIBRARY</small><h2>One governed definition per business decision</h2><p>Steps, quorum, SLA and escalation rules activate only after an independent approval receipt.</p></div></div>
        <button className="workflow-primary" onClick={onAdvance}>{state === "Active v7" ? "Stage definition v8" : state === "Pending approval" ? "Record separate approval" : "Definition v8 active"} <ArrowRight size={14} /></button>
      </section>
      <section className="panel workflow-definition-table">
        <div className="workflow-definition-head"><span>Workflow</span><span>Domain</span><span>Path</span><span>SLA</span><span>Status</span></div>
        {definitions.map(([name, domain, steps, sla, status]) => <div key={name}><span><strong>{name}</strong><small>Checksum-bound · no mutable active version</small></span><span>{domain}</span><span>{steps}</span><span>{sla}</span><span><Status tone={status.includes("Pending") ? "amber" : "green"}>{status}</Status></span></div>)}
      </section>
      <section className="workflow-library-cards">
        {[
          [ShieldCheck, "Maker-checker", "Definition authors cannot activate their own versions."],
          [History, "Immutable history", "Active versions are superseded, never overwritten."],
          [Send, "Source completion", "Approval alone never performs the domain action."],
        ].map(([Icon, title, detail]) => {
          const CardIcon = Icon as typeof ShieldCheck;
          return <article className="panel" key={title as string}><CardIcon size={19} /><div><strong>{title as string}</strong><p>{detail as string}</p></div></article>;
        })}
      </section>
    </div>
  );
}

function Reconciliation({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant and RLS scope", "No direct identity or secrets", "Definition version uniqueness", "Definition maker-checker",
    "Source task uniqueness", "Active definition linkage", "Assignment coverage", "Expected-version decisions",
    "Requester / approver separation", "Bounded delegation", "Server-derived SLA", "Monotonic escalation",
    "Terminal-state integrity", "Source completion receipts", "Audit linkage", "Exact control totals",
  ];
  return (
    <div className="workflow-stack">
      <section className={`panel workflow-reconcile-hero ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={26} /> : <FileCheck2 size={26} />}</span><div><small>EXACT CROSS-MODULE RECONCILIATION</small><h2>{passed ? "16 / 16 controls passed" : "Workflow evidence ready to reconcile"}</h2><p>{passed ? "34 evidence rows · zero blockers · ready for controlled rehearsal" : "Source tasks, inbox, assignments, decisions, SLA and receipts must match exactly."}</p></div></div>
        <button className="workflow-primary" onClick={onRun} disabled={passed}>{passed ? "Reconciled" : "Run 16-control reconciliation"}</button>
      </section>
      <section className="workflow-reconcile-grid">
        <article className="panel workflow-control-grid">
          <div className="workflow-panel-head"><div><h2>Control ledger</h2><p>Deterministic sanitized evidence</p></div><Status tone={passed ? "green" : "amber"}>{passed ? "Passed" : "Waiting"}</Status></div>
          <div>{controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <Check size={11} /> : index + 1}</i><strong>{control}</strong><small>{passed ? "Verified" : "Ready"}</small></span>)}</div>
        </article>
        <article className="panel workflow-evidence-boundary">
          <LockKeyhole size={22} />
          <small>PRODUCTION BOUNDARY</small>
          <h2>Source complete, runtime locked</h2>
          <p>Live decisions remain fail-closed until PostgreSQL RLS, queue concurrency, notification providers, approved school data and authenticated UAT pass.</p>
          <div><span><strong>34</strong><small>evidence rows</small></span><span><strong>0</strong><small>direct identifiers</small></span><span><strong>0</strong><small>blockers</small></span></div>
        </article>
      </section>
    </div>
  );
}

export default function WorkflowCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<Tab>("inbox");
  const [tasks, setTasks] = useState(initialTasks);
  const [selectedId, setSelectedId] = useState(initialTasks[0].id);
  const [delegated, setDelegated] = useState(false);
  const [slaChecked, setSlaChecked] = useState(false);
  const [definitionState, setDefinitionState] = useState<"Active v7" | "Pending approval" | "Active v8">("Active v7");
  const [reconciled, setReconciled] = useState(false);
  const selected = useMemo(() => tasks.find((task) => task.id === selectedId) ?? tasks[0], [tasks, selectedId]);

  const decide = (status: "Approved" | "Returned") => {
    setTasks((current) => current.map((task) => task.id === selected.id ? { ...task, status } : task));
  };

  return (
    <div className="workflow-workspace">
      <header className="workspace-heading workflow-heading">
        <div><small>UNIFIED WORKFLOW, APPROVALS & TASK INBOX</small><h1>One inbox for every governed decision</h1><p>Cross-module approvals with version safety, maker-checker, bounded delegation, SLA escalation and exact source receipts.</p></div>
        <div className="workflow-heading-actions"><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence</button><Status tone="green">Tenant-safe source</Status></div>
      </header>

      <section className="workflow-metrics">
        {[
          [FileCheck2, "Waiting for me", "24", "6 domains", "violet"],
          [Clock3, "Due within 1 hour", "5", "Priority ordered", "amber"],
          [CircleAlert, "Escalated", slaChecked ? "2" : "3", slaChecked ? "Evidence refreshed" : "Needs review", "rose"],
          [BadgeCheck, "Within SLA", "98.3%", "Last 24 hours", "green"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof FileCheck2;
          return <article className="panel" key={label as string}><span className={tone as string}><MetricIcon size={19} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <nav className="workflow-tabs" aria-label="Workflow Center sections">
        {[
          ["inbox", FileCheck2, "My inbox", "24"],
          ["sla", AlarmClock, "SLA & escalation", "3"],
          ["library", Workflow, "Workflow library", "14"],
          ["reconciliation", ShieldCheck, "Reconciliation", reconciled ? "16/16" : "Ready"],
        ].map(([id, Icon, label, badge]) => {
          const TabIcon = Icon as typeof FileCheck2;
          return <button className={tab === id ? "active" : ""} onClick={() => setTab(id as Tab)} key={id as string}><TabIcon size={16} /><span>{label as string}</span><em>{badge as string}</em></button>;
        })}
      </nav>

      {tab === "inbox" && <Inbox tasks={tasks} selected={selected} onSelect={setSelectedId} onDecide={decide} delegated={delegated} onDelegate={() => setDelegated(true)} />}
      {tab === "sla" && <SlaWorkspace checked={slaChecked} onCheck={() => setSlaChecked(true)} />}
      {tab === "library" && <Library state={definitionState} onAdvance={() => setDefinitionState((state) => state === "Active v7" ? "Pending approval" : "Active v8")} />}
      {tab === "reconciliation" && <Reconciliation passed={reconciled} onRun={() => setReconciled(true)} />}

      <section className="workflow-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only — live cross-module decisions remain locked</strong><p>Real Laravel/PostgreSQL/Valkey execution, adversarial RLS and concurrency tests, notification workers, approved Smart School data and authenticated approver UAT remain required.</p></div><button onClick={onOpenDelivery}>Review gates <ArrowRight size={13} /></button></section>
    </div>
  );
}
