"use client";

import {
  AlertTriangle,
  ArrowRight,
  BadgeCheck,
  CalendarCheck2,
  CheckCircle2,
  ChevronRight,
  ClipboardCheck,
  Clock3,
  FileCheck2,
  HandHeart,
  Headphones,
  LockKeyhole,
  MessageSquareText,
  ShieldCheck,
  UserRoundCheck,
  UsersRound,
} from "lucide-react";
import { useMemo, useState } from "react";

type FamilyTab = "command" | "requests" | "appointments" | "consent" | "complaints" | "reconciliation";
type RequestState = "Submitted" | "Triaged" | "In progress" | "Resolved";
type ComplaintState = "Under review" | "Decided" | "Appeal decided";

const tabs: Array<{ id: FamilyTab; label: string; icon: typeof HandHeart; count?: string }> = [
  { id: "command", label: "Family command", icon: HandHeart },
  { id: "requests", label: "Requests", icon: MessageSquareText, count: "18" },
  { id: "appointments", label: "Appointments", icon: CalendarCheck2, count: "12" },
  { id: "consent", label: "Consent", icon: ClipboardCheck, count: "7" },
  { id: "complaints", label: "Complaints & appeals", icon: ShieldCheck, count: "3" },
  { id: "reconciliation", label: "Reconciliation", icon: FileCheck2 },
];

const requestRows = [
  ["FR-3098", "Transfer certificate", "STU · 77a…4f2", "Documents", "Urgent", "01:42"],
  ["FR-3097", "Transport stop change", "STU · a12…9c0", "Transport", "High", "05:18"],
  ["FR-3096", "Fee installment guidance", "STU · c31…0a4", "Finance", "Normal", "19:40"],
  ["FR-3095", "Authorized pickup update", "STU · 91e…6bd", "Front office", "Normal", "22:05"],
];

function FamilyStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`family-status family-${tone}`}>{children}</span>;
}

function CommandView({ onTab }: { onTab: (tab: FamilyTab) => void }) {
  return (
    <div className="family-stack">
      <section className="family-command-grid">
        <article className="panel family-action-card">
          <header>
            <div><small>FAMILY SERVICE PRIORITIES</small><h2>Four actions need a trusted response</h2></div>
            <Headphones size={21} />
          </header>
          {[
            ["Urgent certificate request", "FR-3098 · 1h 42m before SLA", "requests", "rose"],
            ["Parent-teacher slot awaiting confirmation", "Grade 8-A · tomorrow 10:30", "appointments", "blue"],
            ["Trip consent closes today", "37 verified authorities pending", "consent", "amber"],
            ["Complaint appeal needs a separate reviewer", "FC-082 · decision evidence ready", "complaints", "violet"],
          ].map(([title, detail, target, tone]) => (
            <button key={title} onClick={() => onTab(target as FamilyTab)}>
              <span className={tone}><i /></span>
              <span><strong>{title}</strong><small>{detail}</small></span>
              <ChevronRight size={16} />
            </button>
          ))}
        </article>

        <article className="panel family-trust-card">
          <div className="family-trust-icon"><UserRoundCheck size={24} /></div>
          <small>VERIFIED FAMILY AUTHORITY</small>
          <h2>One guardian, only the right child and purpose</h2>
          <p>Every request, appointment, consent decision and complaint binds to verified relationship evidence, a child scope, allowed purposes and expiry.</p>
          <div>
            <span><CheckCircle2 size={15} /> Pseudonymous guardian and learner references</span>
            <span><CheckCircle2 size={15} /> Revocation takes effect immediately</span>
            <span><CheckCircle2 size={15} /> No shared household overreach</span>
          </div>
        </article>
      </section>

      <section className="panel family-journey-panel">
        <header><div><h2>One accountable family journey</h2><p>Communication carries the message; this center governs authority, service truth, decisions and closure.</p></div><FamilyStatus tone="green">Policy v4 published</FamilyStatus></header>
        <div className="family-journeys">
          {[
            [MessageSquareText, "Requests", "18 open", "Monotonic SLA-owned resolution", "requests", "blue"],
            [CalendarCheck2, "Appointments", "12 confirmed", "Collision-safe staff slots", "appointments", "violet"],
            [ClipboardCheck, "Consent", "7 campaigns", "Versioned notice + withdrawal", "consent", "green"],
            [ShieldCheck, "Complaints", "3 restricted", "Investigator and appeal separation", "complaints", "rose"],
          ].map(([Icon, title, metric, detail, target, tone]) => {
            const JourneyIcon = Icon as typeof MessageSquareText;
            return (
              <button key={String(title)} onClick={() => onTab(target as FamilyTab)}>
                <span className={`family-journey-icon ${tone}`}><JourneyIcon size={18} /></span>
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

function RequestsView({ state, onAdvance }: { state: RequestState; onAdvance: () => void }) {
  const flow: RequestState[] = ["Submitted", "Triaged", "In progress", "Resolved"];
  const active = flow.indexOf(state);
  return (
    <div className="family-stack">
      <section className="panel family-table-panel">
        <header><div><h2>Authority-bound request queue</h2><p>Routing, priority, owner and due time are server-owned; summaries remain checksummed.</p></div><FamilyStatus tone="rose">2 near SLA</FamilyStatus></header>
        <div className="family-table-head requests"><span>Request</span><span>Service / learner</span><span>Route</span><span>Priority</span><span>SLA</span></div>
        {requestRows.map(([id, service, learner, route, priority, sla]) => (
          <button className="family-table-row requests" key={id}>
            <strong>{id}</strong>
            <span><strong>{service}</strong><small>{learner}</small></span>
            <span>{route}</span>
            <FamilyStatus tone={priority === "Urgent" ? "rose" : priority === "High" ? "amber" : "blue"}>{priority}</FamilyStatus>
            <time>{sla}</time>
          </button>
        ))}
      </section>
      <section className="panel family-flow-card">
        <header><div><small>REQUEST FR-3098</small><h2>Monotonic service timeline</h2></div><FamilyStatus tone={state === "Resolved" ? "green" : "blue"}>{state}</FamilyStatus></header>
        <div className="family-flow">
          {flow.map((item, index) => (
            <span className={index <= active ? "active" : ""} key={item}>
              <i>{index < active ? <CheckCircle2 size={14} /> : index === active ? <Clock3 size={14} /> : null}</i>
              <strong>{item}</strong>
            </span>
          ))}
        </div>
        <button className="family-primary" onClick={onAdvance} disabled={state === "Resolved"}>
          <MessageSquareText size={16} />{state === "Resolved" ? "Resolution receipt locked" : "Advance family request"}
        </button>
      </section>
    </div>
  );
}

function AppointmentsView({ confirmed, onConfirm }: { confirmed: boolean; onConfirm: () => void }) {
  return (
    <div className="family-stack">
      <section className="family-appointment-grid">
        {[
          ["10:30", "Parent-teacher review", "Grade 8-A · Ms. Fatima", "Tomorrow", confirmed ? "Confirmed" : "Offered", "In person"],
          ["12:15", "Fee support call", "Finance officer · STU 83f…a20", "01 Aug", "Confirmed", "Phone"],
          ["14:00", "Admission guidance", "Admissions desk · APP 21a…80c", "02 Aug", "Confirmed", "Video"],
        ].map(([time, title, detail, date, status, channel]) => (
          <article className="panel family-appointment-card" key={`${time}-${title}`}>
            <header><span>{time}</span><FamilyStatus tone={status === "Confirmed" ? "green" : "amber"}>{status}</FamilyStatus></header>
            <small>{date} · Asia/Karachi</small><h2>{title}</h2><p>{detail}</p>
            <footer><CalendarCheck2 size={14} /> {channel} · staff collision check passed</footer>
          </article>
        ))}
      </section>
      <section className="panel family-inline-action">
        <div><span><CalendarCheck2 size={20} /></span><div><small>APPOINTMENT AP-1402</small><h2>{confirmed ? "Family confirmation received" : "Verified guardian confirmation due"}</h2><p>The offered slot remains reserved and expires before the meeting begins.</p></div></div>
        <button className="family-primary" onClick={onConfirm} disabled={confirmed}><BadgeCheck size={15} />{confirmed ? "Confirmation locked" : "Confirm appointment"}</button>
      </section>
    </div>
  );
}

function ConsentView({ decided, onDecide }: { decided: boolean; onDecide: () => void }) {
  return (
    <div className="family-stack">
      <section className="family-consent-grid">
        <article className="panel family-consent-focus">
          <header><div><small>CAMPAIGN CN-220 · VERSION 3</small><h2>Grade 7 science trip</h2><p>Exact notice v3 · purpose `trip` · closes 30 July 18:00</p></div><FamilyStatus tone="amber">37 pending</FamilyStatus></header>
          <div className="family-consent-progress"><i><b style={{ width: decided ? "86%" : "82%" }} /></i><span><strong>{decided ? "1,318" : "1,317"} decided</strong><small>of 1,536 verified authorities</small></span></div>
          {decided && <div className="family-proof"><CheckCircle2 size={16} /><span><strong>Consent receipt recorded</strong><small>Child scope · notice checksum · decision checksum · withdrawal remains available</small></span></div>}
          <button className="family-primary" onClick={onDecide} disabled={decided}><ClipboardCheck size={16} />{decided ? "Decision receipt locked" : "Record verified decision"}</button>
        </article>
        <article className="panel family-consent-rules">
          <div className="family-trust-icon"><LockKeyhole size={22} /></div>
          <h2>No bundled or implied consent</h2>
          {[
            ["Separate purpose", "Trip is not media permission"],
            ["Exact notice", "Decision binds published version 3"],
            ["Active authority", "Child + purpose + expiry checked"],
            ["Withdrawal", "New receipt, old evidence retained"],
          ].map(([title, detail]) => <span key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></span>)}
        </article>
      </section>
    </div>
  );
}

function ComplaintsView({ state, onAdvance }: { state: ComplaintState; onAdvance: () => void }) {
  return (
    <div className="family-stack">
      <section className="family-complaint-grid">
        <article className="panel family-complaint-case">
          <header><div><small>COMPLAINT FC-082 · HIGH</small><h2>Restricted complaint and appeal</h2><p>Summary content stays checksummed. Daily queues expose only category, owner, SLA and decision state.</p></div><FamilyStatus tone={state === "Appeal decided" ? "green" : "rose"}>{state}</FamilyStatus></header>
          <div className="family-case-facts">
            <span><small>Category</small><strong>Transport</strong></span>
            <span><small>Investigator</small><strong>OFF · a94…110</strong></span>
            <span><small>SLA due</small><strong>31 Jul · 12:00</strong></span>
          </div>
          <div className="family-separation">
            <span><i><UserRoundCheck size={15} /></i><span><strong>Submitter</strong><small>GUA · 71e…92d</small></span></span>
            <ArrowRight size={15} />
            <span><i><ShieldCheck size={15} /></i><span><strong>Investigator</strong><small>Different actor</small></span></span>
            <ArrowRight size={15} />
            <span><i><BadgeCheck size={15} /></i><span><strong>Appeal reviewer</strong><small>Independent again</small></span></span>
          </div>
          <button className="family-primary danger" onClick={onAdvance} disabled={state === "Appeal decided"}>
            <ShieldCheck size={16} />{state === "Under review" ? "Record complaint decision" : state === "Decided" ? "Record independent appeal" : "Appeal receipt locked"}
          </button>
        </article>
        <article className="panel family-resolution-card">
          <small>RESOLUTION GOVERNANCE</small><h2>Closure is evidence, not a status label</h2>
          {[
            ["Terminal source state", "Request or complaint completed"],
            ["Resolution checksum", "No editable narrative in queue"],
            ["Family acknowledgement", "Acknowledged, declined or expired"],
            ["Appeal window", "30 days from complaint decision"],
          ].map(([title, detail]) => <div key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></div>)}
        </article>
      </section>
    </div>
  );
}

function ReconciliationView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  const controls = [
    "Tenant scope", "Direct-identifier boundary", "Policy version identity", "Policy maker-checker",
    "Guardian authority identity", "Child-and-purpose scope", "Authority expiry/revocation", "Request idempotency",
    "Monotonic request events", "Server-owned SLA", "Appointment collision", "Appointment confirmation",
    "Consent campaign version", "Independent campaign approval", "Consent notice binding", "Consent withdrawal truth",
    "Independent complaint review", "Independent appeal + window", "Resolution acknowledgement", "Exact control totals",
  ];
  return (
    <div className="family-stack">
      <section className={`panel family-reconciliation ${passed ? "passed" : ""}`}>
        <div><span>{passed ? <CheckCircle2 size={27} /> : <FileCheck2 size={27} />}</span><div><small>EXACT FAMILY-ENGAGEMENT RECONCILIATION</small><h2>{passed ? "20 / 20 controls passed" : "Family evidence ready to reconcile"}</h2><p>{passed ? "50 evidence rows · zero blockers · controlled rehearsal ready" : "Policies, authority, requests, appointments, consent, complaints, appeals, resolutions and receipts must match exactly."}</p></div></div>
        <button className="family-primary" onClick={onRun} disabled={passed}><FileCheck2 size={16} />{passed ? "Reconciliation locked" : "Run 20-control reconciliation"}</button>
      </section>
      <section className="panel family-control-grid">
        {controls.map((control, index) => <span className={passed ? "passed" : ""} key={control}><i>{passed ? <CheckCircle2 size={13} /> : String(index + 1).padStart(2, "0")}</i><strong>{control}</strong></span>)}
      </section>
      <section className="family-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only—live family decisions remain locked</strong><p>Verified identity provider, official notification channels, approved complaint policy, PostgreSQL forced RLS, concurrency/SLA workers and authenticated family/staff UAT remain required.</p></div></section>
    </div>
  );
}

export default function FamilyEngagementWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<FamilyTab>("command");
  const [requestState, setRequestState] = useState<RequestState>("Submitted");
  const [appointmentConfirmed, setAppointmentConfirmed] = useState(false);
  const [consentDecided, setConsentDecided] = useState(false);
  const [complaintState, setComplaintState] = useState<ComplaintState>("Under review");
  const [reconciled, setReconciled] = useState(false);

  const advanceRequest = useMemo(() => {
    const order: RequestState[] = ["Submitted", "Triaged", "In progress", "Resolved"];
    return () => setRequestState((current) => order[Math.min(order.indexOf(current) + 1, order.length - 1)]);
  }, []);
  const advanceComplaint = () => setComplaintState((current) => current === "Under review" ? "Decided" : "Appeal decided");

  return (
    <div className="family-workspace">
      <header className="family-heading">
        <div><span><HandHeart size={24} /></span><div><div className="family-eyebrow">Family partnership · verified authority <i /> 30 July 2026</div><h1>Make every family interaction accountable</h1><p>Requests, appointments, consent, complaints and resolutions in one child-scoped service boundary.</p></div></div>
        <button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button>
      </header>

      <section className="family-metrics">
        {[
          [UsersRound, "Verified authorities", "2,814", "99.2% in date", "blue"],
          [MessageSquareText, "Open requests", "18", "2 near SLA", "violet"],
          [CalendarCheck2, "Appointments", "12", "Today + tomorrow", "green"],
          [ShieldCheck, "Restricted cases", "3", "All independently owned", "rose"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof UsersRound;
          return <article className="panel" key={String(label)}><span className={String(tone)}><MetricIcon size={18} /></span><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></article>;
        })}
      </section>

      <nav className="family-tabs" aria-label="Family engagement sections">
        {tabs.map((item) => {
          const Icon = item.icon;
          return <button className={tab === item.id ? "active" : ""} key={item.id} onClick={() => setTab(item.id)}><Icon size={16} /><span>{item.label}</span>{item.count && <em>{item.count}</em>}</button>;
        })}
      </nav>

      {tab === "command" && <CommandView onTab={setTab} />}
      {tab === "requests" && <RequestsView state={requestState} onAdvance={advanceRequest} />}
      {tab === "appointments" && <AppointmentsView confirmed={appointmentConfirmed} onConfirm={() => setAppointmentConfirmed(true)} />}
      {tab === "consent" && <ConsentView decided={consentDecided} onDecide={() => setConsentDecided(true)} />}
      {tab === "complaints" && <ComplaintsView state={complaintState} onAdvance={advanceComplaint} />}
      {tab === "reconciliation" && <ReconciliationView passed={reconciled} onRun={() => setReconciled(true)} />}

      <footer className="family-footer"><AlertTriangle size={15} /><span>Emergency safeguarding reports leave this service queue immediately and follow the restricted safeguarding pathway.</span><ShieldCheck size={15} /></footer>
    </div>
  );
}
