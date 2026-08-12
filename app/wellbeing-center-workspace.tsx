"use client";

import {
  ArrowRight,
  BadgeCheck,
  Bandage,
  BellRing,
  CheckCircle2,
  ChevronRight,
  ClipboardCheck,
  FileCheck2,
  HeartHandshake,
  HeartPulse,
  LockKeyhole,
  MessageCircleHeart,
  ShieldAlert,
  ShieldCheck,
  Sparkles,
  Stethoscope,
  UserRoundCheck,
  UsersRound,
} from "lucide-react";
import { useMemo, useState } from "react";

type WellbeingTab = "command" | "clinic" | "safeguarding" | "behaviour" | "interventions" | "reconciliation";
type SafeguardingState = "Open" | "Triaged" | "Referred" | "Monitoring" | "Closed";

const tabs: Array<{ id: WellbeingTab; label: string; icon: typeof HeartPulse; count?: string }> = [
  { id: "command", label: "Care command", icon: HeartPulse },
  { id: "clinic", label: "Clinic & consent", icon: Stethoscope, count: "4" },
  { id: "safeguarding", label: "Safeguarding", icon: ShieldAlert, count: "3" },
  { id: "behaviour", label: "Behaviour", icon: Sparkles, count: "6" },
  { id: "interventions", label: "Interventions", icon: HeartHandshake, count: "3" },
  { id: "reconciliation", label: "Reconciliation", icon: FileCheck2 },
];

const clinicRows = [
  { ref: "STU · 8b3…91d", reason: "HEADACHE", action: "Rest + hydration", disposition: "Returned to class", consent: "Active", time: "09:18" },
  { ref: "STU · 91a…27c", reason: "MINOR_INJURY", action: "First aid", disposition: "Guardian pickup", consent: "Active", time: "10:04" },
  { ref: "STU · a07…4e2", reason: "ASTHMA_PROTOCOL", action: "Emergency protocol", disposition: "Follow-up due", consent: "Emergency", time: "10:42" },
];

const behaviourRows = [
  { ref: "BR-2081", category: "Peer support", student: "STU · 3a8…b14", points: "+8", severity: "Positive", guardian: "Not required" },
  { ref: "BR-2080", category: "Repeated disruption", student: "STU · 7c1…e90", points: "−4", severity: "Medium", guardian: "Acknowledged" },
  { ref: "BR-2079", category: "Late arrival", student: "STU · 1d2…aa8", points: "−1", severity: "Low", guardian: "Queued" },
  { ref: "BR-2078", category: "Community leadership", student: "STU · 8f0…c22", points: "+10", severity: "Positive", guardian: "Not required" },
];

function CareStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`care-status care-${tone}`}>{children}</span>;
}

function CommandView({ onTab }: { onTab: (tab: WellbeingTab) => void }) {
  return (
    <div className="care-stack">
      <section className="care-command-grid">
        <article className="panel care-priority-card">
          <header><div><small>RESTRICTED PRIORITY QUEUE</small><h2>Three cases need controlled action</h2></div><ShieldAlert size={21} /></header>
          {[
            ["Critical safeguarding review", "Case SG-401 · 11 minutes remaining", "safeguarding", "critical"],
            ["Clinic follow-up overdue", "Encounter CL-782 · guardian acknowledged", "clinic", "amber"],
            ["Intervention approval", "Plan IP-219 · separate approver required", "interventions", "violet"],
          ].map(([title, detail, target, tone]) => (
            <button key={title} onClick={() => onTab(target as WellbeingTab)}>
              <span className={tone}><i /></span>
              <span><strong>{title}</strong><small>{detail}</small></span>
              <ChevronRight size={16} />
            </button>
          ))}
        </article>

        <article className="panel care-privacy-card">
          <div className="care-lock-mark"><LockKeyhole size={24} /></div>
          <small>MINIMUM NECESSARY DISCLOSURE</small>
          <h2>Care without a shared narrative</h2>
          <p>Daily school views show action, owner and due time. Clinical detail, safeguarding summaries and direct identities stay behind purpose, role, expiry and an immutable disclosure receipt.</p>
          <div>
            <span><CheckCircle2 size={15} /> Pseudonymous learner references</span>
            <span><CheckCircle2 size={15} /> Clinical and safeguarding access tiers</span>
            <span><CheckCircle2 size={15} /> 24-hour disclosure expiry</span>
          </div>
        </article>
      </section>

      <section className="panel care-workstream-panel">
        <header><div><h2>One learner-care boundary</h2><p>Health, safety, behaviour and follow-through stay linked without flattening their access rules.</p></div><CareStatus tone="green">Policy v6 published</CareStatus></header>
        <div className="care-workstreams">
          {[
            [Stethoscope, "School clinic", "3 encounters today", "Consent or emergency protocol", "clinic", "blue"],
            [ShieldCheck, "Safeguarding", "3 restricted cases", "Monotonic case timeline", "safeguarding", "rose"],
            [Sparkles, "Behaviour", "6 evidence items", "Positive and corrective truth", "behaviour", "violet"],
            [HeartHandshake, "Interventions", "3 active plans", "Independent approval + reviews", "interventions", "green"],
          ].map(([Icon, title, metric, detail, target, tone]) => {
            const WorkIcon = Icon as typeof Stethoscope;
            return (
              <button key={String(title)} onClick={() => onTab(target as WellbeingTab)}>
                <span className={`care-work-icon ${tone}`}><WorkIcon size={18} /></span>
                <span><strong>{String(title)}</strong><small>{String(detail)}</small></span>
                <em>{String(metric)}</em>
                <ArrowRight size={15} />
              </button>
            );
          })}
        </div>
      </section>
    </div>
  );
}

function ClinicView({ recorded, onRecord }: { recorded: boolean; onRecord: () => void }) {
  return (
    <div className="care-stack">
      <section className="care-two-column">
        <article className="panel care-table-panel">
          <header><div><h2>Clinic encounter register</h2><p>Symptom codes, action and disposition—narrative remains checksummed.</p></div><CareStatus tone="blue">Clinical access</CareStatus></header>
          <div className="care-table-head clinic"><span>Learner</span><span>Reason / action</span><span>Disposition</span><span>Consent</span><span>Time</span></div>
          {clinicRows.map((row) => (
            <button className="care-table-row clinic" key={row.ref}>
              <strong>{row.ref}</strong>
              <span><strong>{row.reason}</strong><small>{row.action}</small></span>
              <span>{row.disposition}</span>
              <CareStatus tone={row.consent === "Emergency" ? "amber" : "green"}>{row.consent}</CareStatus>
              <time>{row.time}</time>
            </button>
          ))}
          {recorded && (
            <div className="care-inline-proof"><CheckCircle2 size={16} /><span><strong>CL-783 receipt recorded</strong><small>Active consent · note checksum · guardian status · follow-up clock</small></span></div>
          )}
          <button className="care-primary" onClick={onRecord} disabled={recorded}><Bandage size={16} />{recorded ? "Clinic receipt locked" : "Record clinic receipt"}</button>
        </article>

        <article className="panel care-consent-card">
          <header><div><h2>Consent & emergency policy</h2><p>No implied permission</p></div><ClipboardCheck size={19} /></header>
          {[
            ["School clinic care", "1,492 active", "98.1%", "green"],
            ["Wellbeing support", "1,318 active", "86.9%", "blue"],
            ["External referral", "41 purpose grants", "Expiring", "amber"],
            ["Revoked receipts", "9 retained as evidence", "Blocked", "rose"],
          ].map(([title, value, status, tone]) => (
            <div key={title}><span className={tone}><UserRoundCheck size={16} /></span><span><strong>{title}</strong><small>{value}</small></span><CareStatus tone={tone}>{status}</CareStatus></div>
          ))}
          <footer><ShieldCheck size={15} /> Emergency overrides require the published protocol checksum and an immediate immutable audit receipt.</footer>
        </article>
      </section>
    </div>
  );
}

function SafeguardingView({ state, onAdvance }: { state: SafeguardingState; onAdvance: () => void }) {
  const states: SafeguardingState[] = ["Open", "Triaged", "Referred", "Monitoring", "Closed"];
  const active = states.indexOf(state);
  return (
    <div className="care-stack">
      <section className="care-two-column safeguarding">
        <article className="panel care-case-card">
          <header>
            <div><small>CASE SG-401 · CRITICAL</small><h2>Restricted safeguarding timeline</h2><p>Only case owner, safeguarding officer and separately authorized closure actor can access controlled evidence.</p></div>
            <CareStatus tone={state === "Closed" ? "green" : "rose"}>{state}</CareStatus>
          </header>
          <div className="care-case-summary">
            <span><small>Subject</small><strong>SUB · 7bd…019</strong></span>
            <span><small>Owner</small><strong>OFF · 2c4…a88</strong></span>
            <span><small>Retention</small><strong>Legal hold</strong></span>
          </div>
          <div className="care-case-timeline">
            {states.map((item, index) => (
              <div className={index <= active ? "complete" : ""} key={item}>
                <span>{index < active ? <CheckCircle2 size={14} /> : index === active ? <i /> : null}</span>
                <div><strong>{item}</strong><small>{index === 0 ? "Checksum-bound concern opened" : index === 4 ? "Separate closure authority required" : "Next evidence-controlled transition"}</small></div>
              </div>
            ))}
          </div>
          <button className="care-primary danger" disabled={state === "Closed"} onClick={onAdvance}><ShieldAlert size={16} />{state === "Closed" ? "Closure receipt locked" : state === "Monitoring" ? "Record separate closure" : "Advance safeguarded case"}</button>
        </article>

        <article className="panel care-disclosure-card">
          <div className="care-lock-mark"><LockKeyhole size={22} /></div>
          <h2>Disclosure boundary</h2>
          <p>Case presence may support attendance, transport or pastoral action. Case narrative never leaves safeguarding storage.</p>
          {[
            ["Authorized case review", "Officer + principal", "4h"],
            ["Statutory referral", "Allowlisted authority role", "8h"],
            ["Guardian update", "Policy-dependent fields", "2h"],
          ].map(([purpose, role, expiry]) => <div key={purpose}><span><strong>{purpose}</strong><small>{role}</small></span><CareStatus tone="violet">{expiry}</CareStatus></div>)}
          <footer><BadgeCheck size={15} /> Each receipt binds purpose, field-set checksum, policy checksum, actor and expiry.</footer>
        </article>
      </section>
    </div>
  );
}

function BehaviourView({ reviewed, onReview }: { reviewed: boolean; onReview: () => void }) {
  return (
    <div className="care-stack">
      <section className="panel care-table-panel">
        <header><div><h2>Behaviour evidence register</h2><p>Positive recognition and corrective incidents share identity controls, but never become an unreviewed permanent label.</p></div><CareStatus tone="violet">Balanced points</CareStatus></header>
        <div className="care-table-head behaviour"><span>Reference</span><span>Category / learner</span><span>Points</span><span>Severity</span><span>Guardian</span></div>
        {behaviourRows.map((row) => (
          <button className="care-table-row behaviour" key={row.ref}>
            <strong>{row.ref}</strong>
            <span><strong>{row.category}</strong><small>{row.student}</small></span>
            <em className={row.points.startsWith("+") ? "positive" : "corrective"}>{row.points}</em>
            <CareStatus tone={row.severity === "Positive" ? "green" : row.severity === "Medium" ? "amber" : "blue"}>{row.severity}</CareStatus>
            <span>{row.guardian}</span>
          </button>
        ))}
        {reviewed && <div className="care-inline-proof"><CheckCircle2 size={16} /><span><strong>BR-2080 independently reviewed</strong><small>Reporter and reviewer hashes differ · guardian acknowledgement retained</small></span></div>}
        <button className="care-primary" onClick={onReview} disabled={reviewed}><UserRoundCheck size={16} />{reviewed ? "Review decision locked" : "Record review decision"}</button>
      </section>
    </div>
  );
}

function InterventionsView({ approved, reviewed, onApprove, onReview }: { approved: boolean; reviewed: boolean; onApprove: () => void; onReview: () => void }) {
  return (
    <div className="care-stack">
      <section className="care-intervention-grid">
        {[
          ["IP-219", "Attendance confidence plan", "Behaviour", approved ? "Active" : "Pending approval", "Counselor", "12 Aug"],
          ["IP-218", "Return-to-class support", "Clinic", "Active", "School nurse", "05 Aug"],
          ["IP-217", "Safety monitoring plan", "Safeguarding", "Active", "Safeguarding officer", "02 Aug"],
        ].map(([id, title, source, status, owner, review]) => (
          <article className={`panel care-plan-card ${id === "IP-219" ? "selected" : ""}`} key={id}>
            <header><span><HeartHandshake size={18} /></span><CareStatus tone={status === "Active" ? "green" : "amber"}>{status}</CareStatus></header>
            <small>{id} · {source}</small><h2>{title}</h2>
            <div><span><small>Owner</small><strong>{owner}</strong></span><span><small>Next review</small><strong>{review}</strong></span></div>
            <footer><LockKeyhole size={14} /> Objective stored as checksum-only evidence</footer>
          </article>
        ))}
      </section>
      <section className="panel care-plan-actions">
        <div><span><UsersRound size={18} /></span><div><small>MAKER-CHECKER CARE PLAN</small><h2>{reviewed ? "First review evidence recorded" : approved ? "Plan active—review due" : "Approval evidence ready"}</h2><p>Request owner, approval actor and review actor remain independently attributable.</p></div></div>
        <div>
          <button onClick={onApprove} disabled={approved}><ShieldCheck size={15} />{approved ? "Plan approved" : "Approve intervention"}</button>
          <button className="care-primary" onClick={onReview} disabled={!approved || reviewed}><ClipboardCheck size={15} />{reviewed ? "Review recorded" : "Record plan review"}</button>
        </div>
      </section>
    </div>
  );
}

function ReconciliationView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant scope", "Direct-identifier boundary", "Policy version identity", "Maker-checker publication",
    "Medical-profile checksum", "Consent state and expiry", "Clinic consent or emergency override", "Safeguarding case identity",
    "Monotonic safeguarding events", "Independent case closure", "Behaviour event identity", "Independent behaviour review",
    "Bounded points", "Intervention source linkage", "Independent plan approval", "Monotonic plan reviews",
    "Purpose-limited disclosure", "Audit receipt linkage", "Exact control totals",
  ];
  return (
    <div className="care-stack">
      <section className={`panel care-reconciliation ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={27} /> : <FileCheck2 size={27} />}</span><div><small>EXACT LEARNER-CARE RECONCILIATION</small><h2>{passed ? "19 / 19 controls passed" : "Wellbeing evidence ready to reconcile"}</h2><p>{passed ? "42 evidence rows · zero blockers · controlled rehearsal ready" : "Policies, consent, encounters, cases, behaviour, interventions, disclosures and receipts must match exactly."}</p></div></div>
        <button className="care-primary" onClick={onRun} disabled={passed}><FileCheck2 size={16} />{passed ? "Reconciliation locked" : "Run 19-control reconciliation"}</button>
      </section>
      <section className="panel care-control-grid">
        {controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <CheckCircle2 size={13} /> : String(index + 1).padStart(2, "0")}</i><strong>{control}</strong></span>)}
      </section>
      <section className="care-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only—live care records remain locked</strong><p>Clinical governance, safeguarding authorities, approved school data, PostgreSQL forced RLS, retention/legal review and authenticated role UAT remain required.</p></div></section>
    </div>
  );
}

export default function WellbeingCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<WellbeingTab>("command");
  const [clinicRecorded, setClinicRecorded] = useState(false);
  const [safeguardingState, setSafeguardingState] = useState<SafeguardingState>("Open");
  const [behaviourReviewed, setBehaviourReviewed] = useState(false);
  const [planApproved, setPlanApproved] = useState(false);
  const [planReviewed, setPlanReviewed] = useState(false);
  const [reconciled, setReconciled] = useState(false);

  const nextSafeguarding = useMemo(() => {
    const order: SafeguardingState[] = ["Open", "Triaged", "Referred", "Monitoring", "Closed"];
    return () => setSafeguardingState((current) => order[Math.min(order.indexOf(current) + 1, order.length - 1)]);
  }, []);

  return (
    <div className="wellbeing-workspace">
      <header className="care-heading">
        <div><span><HeartPulse size={24} /></span><div><div className="care-eyebrow">Student care · restricted evidence <i /> 30 July 2026</div><h1>Protect every learner without overexposing their story</h1><p>Clinic care, safeguarding, behaviour and intervention evidence in one governed workspace with purpose-limited disclosure.</p></div></div>
        <button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button>
      </header>

      <section className="care-metrics">
        {[
          [HeartPulse, "Learners supported", "38", "12 follow-ups due", "blue"],
          [ShieldAlert, "Restricted cases", "3", "1 critical · owned", "rose"],
          [Sparkles, "Positive ratio", "71%", "+9% this term", "violet"],
          [HeartHandshake, "Active plans", "3", "All owners assigned", "green"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof HeartPulse;
          return <article className="panel" key={String(label)}><span className={String(tone)}><MetricIcon size={18} /></span><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></article>;
        })}
      </section>

      <nav className="care-tabs" aria-label="Student wellbeing sections">
        {tabs.map((item) => {
          const Icon = item.icon;
          return <button className={tab === item.id ? "active" : ""} key={item.id} onClick={() => setTab(item.id)}><Icon size={16} /><span>{item.label}</span>{item.count && <em>{item.count}</em>}</button>;
        })}
      </nav>

      {tab === "command" && <CommandView onTab={setTab} />}
      {tab === "clinic" && <ClinicView recorded={clinicRecorded} onRecord={() => setClinicRecorded(true)} />}
      {tab === "safeguarding" && <SafeguardingView state={safeguardingState} onAdvance={nextSafeguarding} />}
      {tab === "behaviour" && <BehaviourView reviewed={behaviourReviewed} onReview={() => setBehaviourReviewed(true)} />}
      {tab === "interventions" && <InterventionsView approved={planApproved} reviewed={planReviewed} onApprove={() => setPlanApproved(true)} onReview={() => setPlanReviewed(true)} />}
      {tab === "reconciliation" && <ReconciliationView passed={reconciled} onRun={() => setReconciled(true)} />}

      <footer className="care-footer"><BellRing size={15} /><span>Guardian notifications use consent, quiet-hour and minimum-field rules. Safeguarding overrides never disclose case narrative.</span><MessageCircleHeart size={15} /></footer>
    </div>
  );
}
