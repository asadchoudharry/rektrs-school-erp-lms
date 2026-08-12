"use client";

import {
  Activity,
  ArrowRight,
  BadgeCheck,
  BellRing,
  Check,
  CheckCircle2,
  ChevronRight,
  ClipboardCheck,
  Clock3,
  FileCheck2,
  Fingerprint,
  MapPinned,
  MessageSquareWarning,
  RadioTower,
  RefreshCcw,
  Route,
  ShieldAlert,
  ShieldCheck,
  Siren,
  UserCheck,
  UsersRound,
  Workflow,
} from "lucide-react";
import { useState } from "react";

type SafetyTab = "command" | "incident" | "accountability" | "reunification" | "drills" | "reconciliation";
type IncidentState = "Opened" | "Command active" | "Accountability active" | "Reunification active" | "Stabilized" | "Resolved";

const tabs: Array<{ id: SafetyTab; label: string; icon: typeof Siren; count?: string }> = [
  { id: "command", label: "Safety command", icon: ShieldAlert },
  { id: "incident", label: "Incident command", icon: Siren, count: "1" },
  { id: "accountability", label: "Accountability", icon: UsersRound, count: "2" },
  { id: "reunification", label: "Reunification", icon: UserCheck, count: "14" },
  { id: "drills", label: "Plans & drills", icon: ClipboardCheck, count: "4" },
  { id: "reconciliation", label: "Assurance", icon: FileCheck2 },
];

function SafetyStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`safety-status safety-${tone}`}>{children}</span>;
}

function CommandView({ onTab }: { onTab: (tab: SafetyTab) => void }) {
  return (
    <div className="safety-stack">
      <section className="safety-kpis">
        {[
          [ShieldCheck, "Active risk plans", "7", "All campuses · 2 reviews due", "blue"],
          [ClipboardCheck, "Drill readiness", "94%", "4 scheduled this term", "green"],
          [UsersRound, "Roster coverage", "1,842", "Students, staff and visitors", "violet"],
          [BellRing, "Contact reach", "98.7%", "12 delivery exceptions", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof ShieldCheck;
          return <article className={`panel safety-kpi safety-kpi-${tone}`} key={String(label)}><span><MetricIcon size={18} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>;
        })}
      </section>

      <section className="safety-command-grid">
        <article className="panel safety-active-card">
          <header>
            <div><small>ACTIVE COMMAND · INC-2026-071</small><h2>Science block smoke alert</h2><p>Main Campus · Building B · first signal 10:14 PKT</p></div>
            <SafetyStatus tone="rose">Major</SafetyStatus>
          </header>
          <div className="safety-command-line">
            {[
              ["Opened", "10:14", true],
              ["Command", "10:16", true],
              ["Accountability", "10:20", true],
              ["Reunification", "Standby", false],
            ].map(([label, meta, active]) => <span className={active ? "done" : ""} key={String(label)}><i>{active ? <Check size={12} /> : <Clock3 size={12} />}</i><strong>{label}</strong><small>{meta}</small></span>)}
          </div>
          <footer>
            <span><RadioTower size={16} /><b>Incident commander</b><small>Campus Safety Officer · independently authorized</small></span>
            <button onClick={() => onTab("incident")}>Open incident command <ArrowRight size={14} /></button>
          </footer>
        </article>

        <article className="panel safety-readiness-card">
          <header><div><h2>Immediate control queue</h2><p>Only verified states drive escalation</p></div><Workflow size={19} /></header>
          {[
            [UsersRound, "2 persons need location review", "Accountability · SLA 04:12", "accountability", "rose"],
            [UserCheck, "14 guardian releases queued", "Reunification site R-02", "reunification", "violet"],
            [MessageSquareWarning, "Family update ready for approval", "Separate approver required", "incident", "amber"],
            [ClipboardCheck, "Evacuation drill review", "East Campus · due tomorrow", "drills", "blue"],
          ].map(([Icon, title, detail, target, tone]) => {
            const RowIcon = Icon as typeof UsersRound;
            return <button key={String(title)} onClick={() => onTab(target as SafetyTab)}><span className={`safety-queue-icon ${tone}`}><RowIcon size={16} /></span><span><strong>{title}</strong><small>{detail}</small></span><ChevronRight size={14} /></button>;
          })}
        </article>
      </section>

      <section className="panel safety-map-strip">
        <div><span><MapPinned size={21} /></span><div><small>LIVE CAMPUS ZONES</small><h2>Accountability by assembly area</h2></div></div>
        {[
          ["A-01", "Primary wing", "486 / 486", "green"],
          ["A-02", "Secondary wing", "611 / 613", "rose"],
          ["A-03", "Admin & visitors", "94 / 94", "green"],
          ["R-02", "Reunification", "14 waiting", "violet"],
        ].map(([code, name, count, tone]) => <button onClick={() => onTab(tone === "rose" ? "accountability" : "reunification")} key={code}><span className={tone}><Route size={15} /></span><strong>{code}</strong><small>{name}</small><em>{count}</em></button>)}
      </section>
    </div>
  );
}

function IncidentView({ state, onAdvance, updateIssued, onUpdate }: { state: IncidentState; onAdvance: () => void; updateIssued: boolean; onUpdate: () => void }) {
  const states: IncidentState[] = ["Opened", "Command active", "Accountability active", "Reunification active", "Stabilized", "Resolved"];
  const current = states.indexOf(state);
  return (
    <div className="safety-stack">
      <section className="safety-two-column">
        <article className="panel safety-incident-panel">
          <header><div><small>INC-2026-071 · MAJOR</small><h2>Governed incident command</h2><p>Every state is monotonic, checksum-bound and assigned to an authorized command role.</p></div><SafetyStatus tone={state === "Resolved" ? "green" : "rose"}>{state}</SafetyStatus></header>
          <div className="safety-state-rail">
            {states.map((item, index) => <span className={index <= current ? "active" : ""} key={item}><i>{index < current ? <Check size={12} /> : index === current ? index + 1 : ""}</i><small>{item}</small></span>)}
          </div>
          <div className="safety-command-evidence">
            {[
              ["Active plan", "FIRE-B02 · review due 30 Sep", "Verified"],
              ["Commander", "Safety Officer · MFA + campus scope", "Verified"],
              ["Event sequence", `${current + 1} monotonic transitions`, "Passed"],
              ["Open missing cases", state === "Accountability active" ? "2 assigned" : "0 blocking", state === "Accountability active" ? "Review" : "Passed"],
            ].map(([label, detail, status]) => <div key={label}><span><strong>{label}</strong><small>{detail}</small></span><SafetyStatus tone={status === "Review" ? "rose" : "green"}>{status}</SafetyStatus></div>)}
          </div>
          <button className="safety-primary" disabled={state === "Resolved"} onClick={onAdvance}><Activity size={15} />{state === "Resolved" ? "Immutable resolution receipt issued" : "Advance governed command state"}</button>
        </article>

        <article className="panel safety-update-panel">
          <header><div><h2>Controlled public update</h2><p>Prepared message is separated from approval and channel delivery.</p></div><BellRing size={19} /></header>
          <div className="safety-message-preview">
            <small>FAMILIES · SMS + WHATSAPP + PUSH</small>
            <p>All learners in the affected zone are safe. Campus response teams are completing the final accountability check. Please use only the designated family channel for updates.</p>
          </div>
          {[
            ["Message checksum", "ba21…09ce"],
            ["Prepared by", "Communications Officer"],
            ["Policy version", "Safety policy v3"],
            ["Quiet hours", "Emergency override authorized"],
          ].map(([label, value]) => <div className="safety-meta-row" key={label}><span>{label}</span><strong>{value}</strong></div>)}
          <button className="safety-secondary" disabled={updateIssued} onClick={onUpdate}><BadgeCheck size={15} />{updateIssued ? "Approved update receipt locked" : "Approve & issue public update"}</button>
        </article>
      </section>
    </div>
  );
}

function AccountabilityView({ captured, onCapture }: { captured: boolean; onCapture: () => void }) {
  const expected = 1193;
  const safe = captured ? 1190 : 1188;
  const assisted = 1;
  const missing = captured ? 2 : 2;
  return (
    <div className="safety-stack">
      <section className="safety-kpis">
        {[
          ["Expected", String(expected), "Frozen roster 10:14", "blue"],
          ["Safe", String(safe), "Verified by zone leads", "green"],
          ["Assisted", String(assisted), "Clinic team assigned", "amber"],
          ["Missing / unknown", `${missing} / ${expected - safe - assisted - missing}`, "Assigned search pairs", "rose"],
        ].map(([label, value, detail, tone]) => <article className={`panel safety-kpi safety-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="safety-two-column">
        <article className="panel safety-zone-panel">
          <header><div><h2>Zone accountability</h2><p>Expected = safe + assisted + missing + unknown</p></div><Fingerprint size={19} /></header>
          {[
            ["A-01 · Primary wing", 486, 486, 0, "Complete", "green"],
            ["A-02 · Secondary wing", 613, captured ? 611 : 609, 2, captured ? "2 missing" : "4 open", "rose"],
            ["A-03 · Admin & visitors", 94, 94, 0, "Complete", "green"],
          ].map(([zone, total, counted, , status, tone]) => <div className="safety-zone-row" key={String(zone)}><span><strong>{zone}</strong><small>Roster checksum locked</small></span><b>{counted}/{total}</b><SafetyStatus tone={String(tone)}>{status}</SafetyStatus><i style={{ width: `${Number(counted) / Number(total) * 100}%` }} /></div>)}
          <button className="safety-primary" disabled={captured} onClick={onCapture}><RefreshCcw size={15} />{captured ? "Balanced snapshot receipt issued" : "Capture balanced accountability snapshot"}</button>
        </article>
        <article className="panel safety-missing-panel">
          <header><div><h2>Missing-person escalation</h2><p>Never inferred from notification delivery</p></div><ShieldAlert size={19} /></header>
          {[
            ["MP-071-01", "Student reference 34b8…f102", "Search pair Alpha", "Located"],
            ["MP-071-02", "Visitor reference 819c…aa70", "Security Gate 2", "Open"],
          ].map(([id, ref, owner, status]) => <div key={id}><span><strong>{id}</strong><small>{ref}</small></span><span><small>Assigned</small><b>{owner}</b></span><SafetyStatus tone={status === "Located" ? "green" : "rose"}>{status}</SafetyStatus></div>)}
          <p className="safety-callout"><Clock3 size={15} /><span><strong>Missing-person SLA · 5 minutes</strong><small>Authority escalation starts from the first balanced snapshot, not from message delivery.</small></span></p>
        </article>
      </section>
    </div>
  );
}

function ReunificationView({ released, onRelease }: { released: number; onRelease: () => void }) {
  return (
    <div className="safety-stack">
      <section className="safety-reunification-head">
        <article className="panel"><span><UserCheck size={23} /></span><div><small>REUNIFICATION SITE R-02</small><h2>Guardian-authority release desk</h2><p>Identity proof, child scope and release evidence are re-verified for every handover.</p></div><SafetyStatus tone="violet">Open</SafetyStatus></article>
        <article className="panel"><small>Released</small><strong>{released} / 14</strong><i><b style={{ width: `${released / 14 * 100}%` }} /></i><p>0 duplicate child releases</p></article>
      </section>
      <section className="panel safety-release-table">
        <header><div><h2>Release queue</h2><p>Minimum-disclosure references only</p></div><button className="safety-secondary" onClick={onRelease} disabled={released === 14}><UserCheck size={15} />{released === 14 ? "All receipts locked" : "Verify next guardian & release"}</button></header>
        <div className="safety-table-head"><span>Student</span><span>Authority</span><span>Evidence</span><span>Status</span></div>
        {[
          ["STU-1028", "Guardian 91e2…c016", "Identity + authority checksums", "Released"],
          ["STU-1041", "Guardian b291…2f90", "Identity + authority checksums", "Released"],
          ["STU-1097", "Guardian 72ca…e811", "Authority re-check due", released > 11 ? "Released" : "Waiting"],
          ["STU-1120", "Guardian 2db8…4c71", "Arrival not recorded", "Expected"],
        ].map(([student, authority, evidence, status]) => <div className="safety-table-row" key={student}><strong>{student}</strong><span>{authority}</span><span>{evidence}</span><SafetyStatus tone={status === "Released" ? "green" : status === "Waiting" ? "amber" : "blue"}>{status}</SafetyStatus></div>)}
      </section>
    </div>
  );
}

function DrillsView({ completed, onComplete }: { completed: boolean; onComplete: () => void }) {
  return (
    <div className="safety-stack">
      <section className="safety-two-column">
        <article className="panel safety-plan-panel">
          <header><div><small>RISK PLAN FIRE-B02 · ACTIVE</small><h2>Campus plan readiness</h2><p>Building, roster, route and contact evidence must remain in-review.</p></div><SafetyStatus tone="green">Approved</SafetyStatus></header>
          {[
            [Route, "Evacuation routes", "Checksum 8fe1…2c42", "Verified"],
            [UsersRound, "Zone rosters", "1,193 current people", "Verified"],
            [RadioTower, "Contact tree", "3 authority levels", "Verified"],
            [Clock3, "Review due", "30 September 2026", "In date"],
          ].map(([Icon, label, detail, status]) => {
            const ItemIcon = Icon as typeof Route;
            return <div className="safety-plan-row" key={String(label)}><span><ItemIcon size={16} /></span><div><strong>{label}</strong><small>{detail}</small></div><SafetyStatus tone="green">{status}</SafetyStatus></div>;
          })}
        </article>
        <article className="panel safety-drill-panel">
          <header><div><small>EVACUATION DRILL · EAST CAMPUS</small><h2>{completed ? "Drill evidence complete" : "Zone observations ready"}</h2><p>Scheduled 04 Aug 2026 · 09:30 PKT</p></div><ClipboardCheck size={20} /></header>
          {[
            ["Primary zone", "322 expected", "322 accounted", "0 exceptions"],
            ["Secondary zone", "418 expected", "416 accounted", "2 exceptions"],
            ["Admin & visitors", "76 expected", "76 accounted", "0 exceptions"],
          ].map(([zone, expected, accounted, exceptions]) => <div className="safety-drill-row" key={zone}><span><strong>{zone}</strong><small>{expected}</small></span><b>{accounted}</b><em>{exceptions}</em></div>)}
          <button className="safety-primary" disabled={completed} onClick={onComplete}><ClipboardCheck size={15} />{completed ? "Drill completion receipt locked" : "Complete balanced drill record"}</button>
        </article>
      </section>
    </div>
  );
}

function ReconciliationView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = ["Policy separation", "Plan coverage", "Drill balance", "Command monotonicity", "Roster integrity", "Missing-person links", "Guardian authority", "Release uniqueness", "Public-update approval", "After-action closure", "Tenant isolation", "Exact control totals"];
  return (
    <div className="safety-stack">
      <section className={`panel safety-reconcile-hero ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={28} /> : <FileCheck2 size={28} />}</span><div><small>EXACT CAMPUS-SAFETY RECONCILIATION</small><h2>{passed ? "21 / 21 controls passed" : "Safety evidence ready to reconcile"}</h2><p>{passed ? "52 evidence rows · zero blockers · controlled rehearsal ready" : "Plans, drills, incidents, accountability, missing persons, releases, updates and after-action evidence must match exactly."}</p></div></div>
        <button onClick={onRun} disabled={passed}>{passed ? <CheckCircle2 size={16} /> : <RefreshCcw size={16} />}{passed ? "Evidence locked" : "Run 21-control reconciliation"}</button>
      </section>
      <section className="safety-controls-grid">
        {controls.map((control, index) => <article className="panel" key={control}><span className={passed ? "green" : index < 8 ? "blue" : "amber"}>{passed ? <Check size={14} /> : index + 1}</span><strong>{control}</strong><small>{passed ? "Passed" : "Ready"}</small></article>)}
      </section>
      <section className="safety-runtime-note"><ShieldCheck size={17} /><div><strong>Source evidence only—live emergency command remains locked</strong><p>Approved campus policy, PostgreSQL forced RLS, verified roster/device feeds, official notification and authority integrations, concurrency drills and authenticated safety/family UAT remain required.</p></div></section>
    </div>
  );
}

export default function CampusSafetyWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<SafetyTab>("command");
  const [incidentState, setIncidentState] = useState<IncidentState>("Accountability active");
  const [snapshotCaptured, setSnapshotCaptured] = useState(false);
  const [released, setReleased] = useState(11);
  const [drillCompleted, setDrillCompleted] = useState(false);
  const [updateIssued, setUpdateIssued] = useState(false);
  const [reconciled, setReconciled] = useState(false);
  const incidentStates: IncidentState[] = ["Opened", "Command active", "Accountability active", "Reunification active", "Stabilized", "Resolved"];

  return (
    <div className="safety-workspace">
      <header className="safety-hero">
        <div><span><Siren size={24} /></span><div><div className="safety-eyebrow">Campus safety · governed emergency command <i /> 30 July 2026</div><h1>Protect every person. Account for every decision.</h1><p>Risk plans, drills, incident command, accountability and guardian reunification in one campus-safe control boundary.</p></div></div>
        <div className="safety-hero-actions"><SafetyStatus tone="green"><RadioTower size={12} /> Channels healthy</SafetyStatus><button onClick={onOpenDelivery}>View evidence <ArrowRight size={14} /></button></div>
      </header>

      <nav className="safety-tabs" aria-label="Campus safety views">
        {tabs.map(({ id, label, icon: Icon, count }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span>{count && <em>{count}</em>}</button>)}
      </nav>

      {tab === "command" && <CommandView onTab={setTab} />}
      {tab === "incident" && <IncidentView state={incidentState} onAdvance={() => setIncidentState(incidentStates[Math.min(incidentStates.indexOf(incidentState) + 1, incidentStates.length - 1)])} updateIssued={updateIssued} onUpdate={() => setUpdateIssued(true)} />}
      {tab === "accountability" && <AccountabilityView captured={snapshotCaptured} onCapture={() => setSnapshotCaptured(true)} />}
      {tab === "reunification" && <ReunificationView released={released} onRelease={() => setReleased((value) => Math.min(value + 1, 14))} />}
      {tab === "drills" && <DrillsView completed={drillCompleted} onComplete={() => setDrillCompleted(true)} />}
      {tab === "reconciliation" && <ReconciliationView passed={reconciled} onRun={() => setReconciled(true)} />}
    </div>
  );
}
