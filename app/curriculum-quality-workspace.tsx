"use client";

import {
  ArrowRight,
  BookOpenCheck,
  CalendarDays,
  Check,
  CheckCircle2,
  ChevronRight,
  ClipboardCheck,
  FileCheck2,
  Gauge,
  GraduationCap,
  Layers3,
  LineChart,
  ListChecks,
  NotebookTabs,
  RefreshCw,
  Route,
  Search,
  ShieldCheck,
  Sparkles,
  Target,
  TimerReset,
  UsersRound,
} from "lucide-react";
import { useState } from "react";

type CurriculumTab = "command" | "map" | "lessons" | "delivery" | "quality" | "assurance";

const tabs: Array<{ id: CurriculumTab; label: string; icon: typeof BookOpenCheck; count?: string }> = [
  { id: "command", label: "Academic command", icon: GraduationCap },
  { id: "map", label: "Curriculum map", icon: Route, count: "64" },
  { id: "lessons", label: "Lesson plans", icon: NotebookTabs, count: "18" },
  { id: "delivery", label: "Teaching evidence", icon: ClipboardCheck },
  { id: "quality", label: "Quality review", icon: LineChart, count: "7" },
  { id: "assurance", label: "Assurance", icon: ShieldCheck },
];

function CurriculumStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`curriculum-status curriculum-${tone}`}>{children}</span>;
}

function CommandView({ onTab }: { onTab: (tab: CurriculumTab) => void }) {
  return (
    <div className="curriculum-stack">
      <section className="curriculum-kpis">
        {[
          [BookOpenCheck, "Outcome coverage", "94%", "+3.6% this term", "violet"],
          [NotebookTabs, "Plans approved", "286", "18 review due", "blue"],
          [ClipboardCheck, "Lessons evidenced", "91%", "32 delivered today", "green"],
          [TimerReset, "Recovery actions", "7", "2 due this week", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const ItemIcon = Icon as typeof BookOpenCheck;
          return <article className={`panel curriculum-kpi curriculum-kpi-${tone}`} key={String(label)}><span><ItemIcon size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <section className="curriculum-overview-grid">
        <article className="panel curriculum-journey-card">
          <header><div><small>GOVERNED INSTRUCTION CYCLE</small><h2>From authority outcome to classroom evidence</h2><p>Every transition stays versioned, separately approved and exactly traceable.</p></div><CurriculumStatus tone="green"><Check size={10} /> Policy v5 active</CurriculumStatus></header>
          <div className="curriculum-journey">
            {[
              [Layers3, "Framework", "Punjab Curriculum · v4", "map"],
              [Target, "Outcomes", "624 measurable outcomes", "map"],
              [NotebookTabs, "Plan", "18 approvals due", "lessons"],
              [ClipboardCheck, "Deliver", "91% evidence coverage", "delivery"],
              [LineChart, "Improve", "7 recovery actions", "quality"],
            ].map(([Icon, label, detail, target], index) => {
              const StepIcon = Icon as typeof BookOpenCheck;
              return <button className={index < 3 ? "complete" : ""} key={String(label)} onClick={() => onTab(target as CurriculumTab)}><i><StepIcon size={15} /></i><strong>{label as string}</strong><small>{detail as string}</small><ChevronRight size={13} /></button>;
            })}
          </div>
        </article>

        <article className="panel curriculum-focus-card">
          <header><div><h2>Academic focus</h2><p>Priority exceptions, not raw activity</p></div><ListChecks size={18} /></header>
          {[
            ["Grade 8 Mathematics", "Outcome map v3 · approval due", "map", "violet"],
            ["Grade 6 English", "4 lesson plans need HOD review", "lessons", "amber"],
            ["Grade 10 Physics", "Coverage 79% · recovery required", "quality", "rose"],
            ["Annual calendar", "Term II assessment window ready", "delivery", "blue"],
          ].map(([title, detail, target, tone]) => <button key={title} onClick={() => onTab(target as CurriculumTab)}><span className={`curriculum-queue-dot ${tone}`} /><span><strong>{title}</strong><small>{detail}</small></span><ChevronRight size={14} /></button>)}
        </article>
      </section>

      <section className="panel curriculum-signal-strip">
        <span><Sparkles size={18} /></span>
        <div><small>ACADEMIC QUALITY SIGNAL</small><strong>Science outcome SC-8.14 is under-evidenced across two sections</strong><p>Advisory only · evidence from approved plans, attendance and delivery receipts · no automatic teacher consequence.</p></div>
        <button onClick={() => onTab("quality")}>Review evidence <ArrowRight size={13} /></button>
      </section>
    </div>
  );
}

function MapView({ approved, onApprove }: { approved: boolean; onApprove: () => void }) {
  return (
    <div className="curriculum-stack">
      <div className="curriculum-toolbar">
        <label><Search size={14} /><input aria-label="Search curriculum maps" placeholder="Search subject, class or outcome…" /></label>
        <p>Authority: <strong>Punjab Curriculum</strong> · Session 2026–27</p>
      </div>
      <section className="curriculum-map-grid">
        <article className="panel curriculum-map-card">
          <header><div><small>CURRICULUM MAP · VERSION 3</small><h2>Grade 8 Mathematics</h2><p>Punjab Curriculum · 2026–27 · English / Urdu delivery</p></div><CurriculumStatus tone={approved ? "green" : "amber"}>{approved ? "Published" : "Approval due"}</CurriculumStatus></header>
          <div className="curriculum-map-summary">
            {[
              ["Outcomes", "48", "48 mapped"],
              ["Units", "10", "10 sequenced"],
              ["Planned time", "7,200m", "Calendar balanced"],
              ["Coverage", "94%", "3 outcomes at risk"],
            ].map(([label, value, detail]) => <div key={label}><small>{label}</small><strong>{value}</strong><span>{detail}</span></div>)}
          </div>
          <div className="curriculum-outcomes">
            {[
              ["MA-8.12", "Linear equations", 100, "green"],
              ["MA-8.13", "Coordinate geometry", 92, "violet"],
              ["MA-8.14", "Data and probability", 76, "amber"],
              ["MA-8.15", "Geometric reasoning", 64, "rose"],
            ].map(([code, title, progress, tone]) => <div key={String(code)}><span><strong>{code as string}</strong><small>{title as string}</small></span><div><i className={`curriculum-progress-${tone}`} style={{ width: `${progress}%` }} /></div><em>{progress}%</em></div>)}
          </div>
        </article>

        <article className="panel curriculum-control-card">
          <header><div><small>MAKER–CHECKER GATE</small><h2>Publication controls</h2></div><ShieldCheck size={18} /></header>
          {[
            ["Framework v4 verified", true],
            ["48 / 48 outcomes mapped", true],
            ["Unit time balanced", true],
            ["Separate HOD approval", approved],
          ].map(([title, done]) => <div key={String(title)}><i className={done ? "done" : ""}>{done ? <Check size={12} /> : "4"}</i><span><strong>{title as string}</strong><small>{done ? "Evidence locked" : "Independent decision required"}</small></span></div>)}
          <button className={approved ? "complete" : ""} onClick={onApprove}>{approved ? <CheckCircle2 size={14} /> : <ShieldCheck size={14} />}{approved ? "Curriculum map publication locked" : "Approve curriculum map"}</button>
        </article>
      </section>
      <section className="curriculum-unit-grid">
        {[
          ["01", "Number systems", "8 outcomes", "720 min", "Complete", "green"],
          ["02", "Algebraic reasoning", "7 outcomes", "660 min", "On track", "blue"],
          ["03", "Data & probability", "6 outcomes", "540 min", "At risk", "amber"],
          ["04", "Geometry", "9 outcomes", "780 min", "Plan review", "violet"],
        ].map(([seq, title, outcomes, time, status, tone]) => <article className="panel curriculum-unit" key={seq}><span>{seq}</span><div><h3>{title}</h3><p>{outcomes} · {time}</p></div><CurriculumStatus tone={tone}>{status}</CurriculumStatus></article>)}
      </section>
    </div>
  );
}

function LessonView({ approved, onApprove }: { approved: boolean; onApprove: () => void }) {
  return (
    <div className="curriculum-stack">
      <section className="curriculum-lesson-grid">
        <article className="panel curriculum-lesson-card">
          <header><div><small>LESSON PLAN LP-08-MA-041 · VERSION 2</small><h2>Representing probability on a number line</h2><p>Grade 8-A · Mathematics · 31 July · 40 minutes</p></div><CurriculumStatus tone={approved ? "green" : "amber"}>{approved ? "Approved" : "HOD review due"}</CurriculumStatus></header>
          <div className="curriculum-lesson-sections">
            {[
              [Target, "Learning objective", "Learners compare experimental probability using a normalized scale.", "MA-8.14"],
              [UsersRound, "Learning sequence", "Retrieval prompt · paired simulation · guided reasoning · exit check.", "4 activities"],
              [FileCheck2, "Assessment evidence", "Four-item exit ticket with misconception-specific rubric.", "Rubric v3"],
              [BookOpenCheck, "Resources", "Accessible worksheet, dice simulation and bilingual vocabulary card.", "3 verified"],
            ].map(([Icon, title, detail, tag]) => {
              const ItemIcon = Icon as typeof BookOpenCheck;
              return <div key={String(title)}><i><ItemIcon size={14} /></i><span><strong>{title as string}</strong><small>{detail as string}</small></span><em>{tag as string}</em></div>;
            })}
          </div>
        </article>
        <article className="panel curriculum-control-card">
          <header><div><small>PLAN REVIEW</small><h2>Exact approval evidence</h2></div><NotebookTabs size={18} /></header>
          {[
            ["Outcome linkage", "MA-8.14 · framework v4", true],
            ["Assessment alignment", "Rubric v3 checksum matched", true],
            ["Accessible resources", "3 / 3 scanned and reviewed", true],
            ["Reviewer separation", approved ? "HOD receipt locked" : "Teacher cannot self-approve", approved],
          ].map(([title, detail, done]) => <div key={String(title)}><i className={done ? "done" : ""}>{done ? <Check size={12} /> : "!"}</i><span><strong>{title as string}</strong><small>{detail as string}</small></span></div>)}
          <button className={approved ? "complete" : ""} onClick={onApprove}>{approved ? <CheckCircle2 size={14} /> : <ShieldCheck size={14} />}{approved ? "Lesson approval receipt locked" : "Approve lesson-plan version"}</button>
        </article>
      </section>
      <section className="panel curriculum-week">
        <header><div><h2>Lesson plan review queue</h2><p>Week 1 · August 2026</p></div><CalendarDays size={18} /></header>
        <div>{[
          ["Mon", "03", "English 6-B", "Narrative voice", "Approved", "green"],
          ["Tue", "04", "Science 8-A", "Forces & motion", "Review due", "amber"],
          ["Wed", "05", "Mathematics 8-A", "Probability", approved ? "Approved" : "Review due", approved ? "green" : "violet"],
          ["Thu", "06", "Urdu 7-C", "Nazm analysis", "Draft", "blue"],
          ["Fri", "07", "Computer 10-A", "Data structures", "Approved", "green"],
        ].map(([day, date, subject, title, status, tone]) => <article key={day}><time><strong>{day}</strong><span>{date}</span></time><div><strong>{subject}</strong><small>{title}</small></div><CurriculumStatus tone={tone}>{status}</CurriculumStatus></article>)}</div>
      </section>
    </div>
  );
}

function DeliveryView({ recorded, onRecord }: { recorded: boolean; onRecord: () => void }) {
  return (
    <div className="curriculum-stack">
      <section className="curriculum-delivery-grid">
        <article className="panel curriculum-delivery-card">
          <header><div><small>TODAY · PERIOD 3 · 09:10</small><h2>Grade 8-A Mathematics</h2><p>Lesson LP-08-MA-041 v2 · approved plan</p></div><CurriculumStatus tone={recorded ? "green" : "blue"}>{recorded ? "Evidence locked" : "Ready to record"}</CurriculumStatus></header>
          <div className="curriculum-delivery-rail">
            {["Plan approved", "Class attendance", "Teaching evidence", "Homework linked"].map((label, index) => <span className={index < (recorded ? 4 : 2) ? "done" : ""} key={label}><i>{index < (recorded ? 4 : 2) ? <Check size={10} /> : index + 1}</i><small>{label}</small></span>)}
          </div>
          <div className="curriculum-evidence-box">
            <ClipboardCheck size={22} />
            <span><strong>{recorded ? "Delivery receipt TE-2026-882 locked" : "Exact delivery evidence prepared"}</strong><small>37 / 39 present · 42 actual minutes · exit ticket linked · no narrative retained</small></span>
          </div>
          <button className={recorded ? "complete" : ""} onClick={onRecord}>{recorded ? <CheckCircle2 size={14} /> : <ClipboardCheck size={14} />}{recorded ? "Teaching evidence recorded" : "Record teaching evidence"}</button>
        </article>
        <article className="panel curriculum-calendar-card">
          <header><div><h2>Academic calendar</h2><p>Session-bound milestones</p></div><CalendarDays size={18} /></header>
          {[
            ["31 Jul", "Curriculum review", "HODs · 14:00", "violet"],
            ["03 Aug", "Term II opens", "All grades", "blue"],
            ["10 Aug", "Formative window", "Grades 6–10", "amber"],
            ["24 Aug", "Parent learning review", "Grade 8", "green"],
          ].map(([date, title, detail, tone]) => <div key={date}><span className={`curriculum-calendar-dot ${tone}`} /><time>{date}</time><span><strong>{title}</strong><small>{detail}</small></span></div>)}
        </article>
      </section>
      <section className="curriculum-delivery-kpis">
        {[
          ["286", "Approved plans", "100% version linked"],
          ["264", "Evidence receipts", "92.3% coverage"],
          ["248", "Homework links", "86.7% outcome linked"],
          ["0", "Orphan records", "Exact parent linkage"],
        ].map(([value, label, detail]) => <article className="panel" key={label}><strong>{value}</strong><h3>{label}</h3><p>{detail}</p></article>)}
      </section>
    </div>
  );
}

function QualityView({ recovered, onRecover }: { recovered: boolean; onRecover: () => void }) {
  return (
    <div className="curriculum-stack">
      <section className="curriculum-quality-grid">
        <article className="panel curriculum-observation-card">
          <header><div><small>OBSERVATION OBS-2026-118 · RUBRIC V4</small><h2>Independent teaching review</h2><p>Grade 8-A Mathematics · evidence references only</p></div><CurriculumStatus tone="green">86 / 100</CurriculumStatus></header>
          <div className="curriculum-radar">
            {[
              ["Outcome clarity", 92],
              ["Learner participation", 84],
              ["Assessment for learning", 78],
              ["Inclusion & access", 89],
            ].map(([label, value]) => <div key={String(label)}><span><strong>{label as string}</strong><em>{value as number}%</em></span><div><i style={{ width: `${value}%` }} /></div></div>)}
          </div>
          <footer><ShieldCheck size={15} /><span><strong>Observer independence verified</strong><small>Teacher acknowledgement pending · observation cannot change employment status automatically</small></span></footer>
        </article>
        <article className="panel curriculum-recovery-card">
          <header><div><small>COVERAGE GAP · MA-8.14</small><h2>Bounded recovery plan</h2><p>Current 76% → target 95% by 14 August</p></div><TimerReset size={18} /></header>
          {[
            ["Gap evidence", "Two sections · 3 outcomes under target", true],
            ["Recovery action", "2 guided labs + 1 formative check", true],
            ["Separate approval", recovered ? "Academic lead receipt locked" : "Decision required", recovered],
            ["Execution owner", "Mathematics HOD · due 14 Aug", true],
          ].map(([title, detail, done]) => <div key={String(title)}><i className={done ? "done" : ""}>{done ? <Check size={11} /> : "!"}</i><span><strong>{title as string}</strong><small>{detail as string}</small></span></div>)}
          <button className={recovered ? "complete" : ""} onClick={onRecover}>{recovered ? <CheckCircle2 size={14} /> : <RefreshCw size={14} />}{recovered ? "Recovery approval locked" : "Approve coverage recovery"}</button>
        </article>
      </section>
      <section className="panel curriculum-coverage-table">
        <header><div><h2>Curriculum coverage by subject</h2><p>Plan, delivery and assessment evidence jointly measured</p></div><Gauge size={18} /></header>
        <div className="curriculum-table-head"><span>Subject</span><span>Mapped</span><span>Delivered</span><span>Assessed</span><span>Signal</span></div>
        {[
          ["Mathematics 8", "100%", "94%", "88%", "Watch", "amber"],
          ["Science 8", "100%", "92%", "91%", "On track", "green"],
          ["English 8", "98%", "95%", "93%", "On track", "green"],
          ["Computer 8", "100%", "86%", "82%", "Recovery", "rose"],
        ].map(([subject, mapped, delivered, assessed, signal, tone]) => <div className="curriculum-table-row" key={subject}><strong>{subject}</strong><span>{mapped}</span><span>{delivered}</span><span>{assessed}</span><CurriculumStatus tone={tone}>{signal}</CurriculumStatus></div>)}
      </section>
    </div>
  );
}

function AssuranceView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  return (
    <div className="curriculum-stack">
      <section className="panel curriculum-assurance-hero">
        <span>{passed ? <CheckCircle2 size={27} /> : <ShieldCheck size={27} />}</span>
        <div><small>DETERMINISTIC SAMPLE REHEARSAL</small><h2>{passed ? "22 of 22 controls passed" : "Curriculum quality reconciliation ready"}</h2><p>58 sanitized evidence rows across policy, frameworks, outcomes, maps, units, lessons, delivery, observations, recovery and calendar.</p></div>
        <button onClick={onRun}>{passed ? <Check size={13} /> : <RefreshCw size={13} />}{passed ? "Evidence locked" : "Run 22-control reconciliation"}</button>
      </section>
      <section className="curriculum-assurance-grid">
        {[
          ["Framework integrity", "8 / 8", "Authority, version, outcome and map evidence"],
          ["Instruction integrity", "7 / 7", "Units, plans, resources, delivery and homework"],
          ["Quality integrity", "7 / 7", "Observation, recovery, calendar, audit and totals"],
        ].map(([title, value, detail]) => <article className="panel" key={title}><header><ShieldCheck size={17} /><CurriculumStatus tone={passed ? "green" : "blue"}>{passed ? "Passed" : "Ready"}</CurriculumStatus></header><strong>{value}</strong><h3>{title}</h3><p>{detail}</p></article>)}
      </section>
      <section className="curriculum-runtime-note"><ShieldCheck size={16} /><div><strong>Source evidence only — live academic decisions remain locked</strong><p>Real Laravel/PostgreSQL/Valkey execution, approved Lesson Plan and Annual Calendar data, curriculum-authority policy, concurrency/RLS tests, resource scanning and authenticated teacher/HOD UAT remain required.</p></div></section>
    </div>
  );
}

export default function CurriculumQualityWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<CurriculumTab>("command");
  const [mapApproved, setMapApproved] = useState(false);
  const [lessonApproved, setLessonApproved] = useState(false);
  const [deliveryRecorded, setDeliveryRecorded] = useState(false);
  const [recoveryApproved, setRecoveryApproved] = useState(false);
  const [reconciled, setReconciled] = useState(false);

  return (
    <div className="curriculum-workspace">
      <header className="curriculum-hero">
        <div><span><BookOpenCheck size={24} /></span><div><div className="curriculum-eyebrow">Academic quality · outcome governed <i /> 31 July 2026</div><h1>Plan with intent. Teach with evidence. Improve with trust.</h1><p>Curriculum outcomes, lesson plans, delivery evidence, observation and recovery in one accountable academic journey.</p></div></div>
        <div className="curriculum-hero-actions"><CurriculumStatus tone="green"><ShieldCheck size={11} /> Policy v5 active</CurriculumStatus><button onClick={onOpenDelivery}>View evidence <ArrowRight size={14} /></button></div>
      </header>

      <nav className="curriculum-tabs" aria-label="Curriculum quality views">
        {tabs.map(({ id, label, icon: Icon, count }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span>{count && <em>{count}</em>}</button>)}
      </nav>

      {tab === "command" && <CommandView onTab={setTab} />}
      {tab === "map" && <MapView approved={mapApproved} onApprove={() => setMapApproved(true)} />}
      {tab === "lessons" && <LessonView approved={lessonApproved} onApprove={() => setLessonApproved(true)} />}
      {tab === "delivery" && <DeliveryView recorded={deliveryRecorded} onRecord={() => setDeliveryRecorded(true)} />}
      {tab === "quality" && <QualityView recovered={recoveryApproved} onRecover={() => setRecoveryApproved(true)} />}
      {tab === "assurance" && <AssuranceView passed={reconciled} onRun={() => setReconciled(true)} />}
    </div>
  );
}
