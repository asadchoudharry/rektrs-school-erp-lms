"use client";

import {
  ArrowRight,
  BadgeCheck,
  BookOpenCheck,
  BriefcaseBusiness,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleUserRound,
  Clock3,
  FileCheck2,
  GraduationCap,
  Handshake,
  HeartHandshake,
  Medal,
  Network,
  RefreshCcw,
  Search,
  ShieldCheck,
  Sparkles,
  Target,
  TrendingUp,
  UserRoundCheck,
  UsersRound,
} from "lucide-react";
import { useState } from "react";

type CareerTab = "overview" | "portfolio" | "opportunities" | "placements" | "alumni" | "assurance";

const tabs: Array<{ id: CareerTab; label: string; icon: typeof GraduationCap; count?: string }> = [
  { id: "overview", label: "Career command", icon: Target },
  { id: "portfolio", label: "Learner portfolios", icon: CircleUserRound, count: "8" },
  { id: "opportunities", label: "Opportunities", icon: BriefcaseBusiness, count: "6" },
  { id: "placements", label: "Applications & outcomes", icon: BadgeCheck, count: "8" },
  { id: "alumni", label: "Alumni network", icon: UsersRound, count: "4.8K" },
  { id: "assurance", label: "Assurance", icon: FileCheck2 },
];

function CareerStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`career-status career-${tone}`}>{children}</span>;
}

function OverviewView({ onTab }: { onTab: (tab: CareerTab) => void }) {
  return (
    <div className="career-stack">
      <section className="career-kpis">
        {[
          [CircleUserRound, "Portfolio readiness", "91%", "1,408 verified learners", "violet"],
          [BriefcaseBusiness, "Open opportunities", "42", "12 new this month", "blue"],
          [BadgeCheck, "Verified outcomes", "84%", "21 active placements", "green"],
          [UsersRound, "Active alumni", "1,836", "38% engaged this year", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const MetricIcon = Icon as typeof CircleUserRound;
          return <article className={`panel career-kpi career-kpi-${tone}`} key={String(label)}><span><MetricIcon size={18} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>;
        })}
      </section>

      <section className="career-overview-grid">
        <article className="panel career-journey-card">
          <header>
            <div><small>LEARNER JOURNEY · COHORT 2026</small><h2>From verified evidence to lifelong connection</h2><p>Every outcome stays linked to consent, provider evidence and the learner&apos;s own portfolio.</p></div>
            <CareerStatus tone="green"><ShieldCheck size={11} /> Governed</CareerStatus>
          </header>
          <div className="career-journey">
            {[
              [BookOpenCheck, "Evidence", "1,420 verified", true],
              [CircleUserRound, "Portfolio", "1,408 ready", true],
              [BriefcaseBusiness, "Opportunity", "96 applications", true],
              [BadgeCheck, "Placement", "21 active", true],
              [GraduationCap, "Alumni", "64 transitions due", false],
            ].map(([Icon, label, detail, complete]) => {
              const StepIcon = Icon as typeof BookOpenCheck;
              return <button key={String(label)} className={complete ? "complete" : ""} onClick={() => onTab(label === "Portfolio" ? "portfolio" : label === "Alumni" ? "alumni" : "placements")}><i><StepIcon size={15} /></i><strong>{label}</strong><small>{detail}</small><ChevronRight size={13} /></button>;
            })}
          </div>
        </article>

        <article className="panel career-focus-card">
          <header><div><h2>Today&apos;s governed queue</h2><p>Decisions that need a human owner</p></div><Clock3 size={18} /></header>
          {[
            ["11 portfolios ready to publish", "Verified evidence · consent active", "portfolio", "violet"],
            ["3 opportunities await fairness approval", "Different approver required", "opportunities", "amber"],
            ["7 application decisions due", "Sequence-safe reviewer queue", "placements", "blue"],
            ["4 alumni consents expire soon", "Renew or suspend outreach", "alumni", "rose"],
          ].map(([title, detail, target, tone]) => <button key={title} onClick={() => onTab(target as CareerTab)}><span className={`career-queue-dot ${tone}`} /><span><strong>{title}</strong><small>{detail}</small></span><ChevronRight size={14} /></button>)}
        </article>
      </section>

      <section className="panel career-signal-strip">
        <span><TrendingUp size={19} /></span>
        <div><small>OUTCOME SIGNAL</small><strong>Computing and engineering internships are converting 18% above term baseline.</strong><p>Aggregate cohort insight only · minimum group size enforced · no automated learner decisions</p></div>
        <button onClick={() => onTab("opportunities")}>Review opportunities <ArrowRight size={13} /></button>
      </section>
    </div>
  );
}

function PortfolioView({ published, onPublish }: { published: boolean; onPublish: () => void }) {
  return (
    <div className="career-stack">
      <section className="career-split">
        <article className="panel career-profile-card">
          <header><span>AF</span><div><small>PORTFOLIO · VERSION 4</small><h2>Ayesha Fatima</h2><p>Grade 10 · Science & technology pathway</p></div><CareerStatus tone={published ? "green" : "amber"}>{published ? "Published" : "Ready"}</CareerStatus></header>
          <div className="career-skill-row">{["Data literacy", "Team leadership", "Web projects", "Community service"].map((skill) => <span key={skill}>{skill}</span>)}</div>
          <div className="career-evidence-list">
            {[
              [Medal, "Science fair finalist", "Credential verified · 28 Jul"],
              [BookOpenCheck, "Responsive school portal", "Project checksum verified · 26 Jul"],
              [HeartHandshake, "Community learning mentor", "Service record verified · 22 Jul"],
            ].map(([Icon, title, meta]) => {
              const EvidenceIcon = Icon as typeof Medal;
              return <div key={String(title)}><i><EvidenceIcon size={16} /></i><span><strong>{title}</strong><small>{meta}</small></span><BadgeCheck size={15} /></div>;
            })}
          </div>
        </article>
        <article className="panel career-control-card">
          <header><div><h2>Publication control</h2><p>Only approved fields leave the private portfolio</p></div><ShieldCheck size={19} /></header>
          {[
            ["Verified evidence", "3/3 passed", true],
            ["Learner / guardian consent", "Active to 30 Jun 2027", true],
            ["Audience", "Verified employers", true],
            ["Separate approver", published ? "Publication receipt locked" : "Career Governance Officer", published],
          ].map(([label, value, done]) => <div key={String(label)}><i className={done ? "done" : ""}>{done ? <Check size={12} /> : <Clock3 size={12} />}</i><span><strong>{label}</strong><small>{value}</small></span></div>)}
          <button className={published ? "complete" : ""} onClick={onPublish}>{published ? <CheckCircle2 size={15} /> : <Sparkles size={15} />}{published ? "Publication receipt created" : "Publish verified portfolio"}</button>
        </article>
      </section>
    </div>
  );
}

function OpportunitiesView({ approved, onApprove }: { approved: boolean; onApprove: () => void }) {
  return (
    <div className="career-stack">
      <section className="career-toolbar"><div><h2>Opportunity governance</h2><p>Provider trust, criteria and fair access before publication</p></div><label><Search size={14} /><input aria-label="Search opportunities" placeholder="Search opportunity" /></label></section>
      <section className="career-opportunity-grid">
        {[
          ["Summer data internship", "Verified employer · Lahore", "Internship", "18 Aug", "42 matched"],
          ["STEM merit scholarship", "Education foundation · Pakistan", "Scholarship", "30 Aug", "86 matched"],
          ["Junior design apprenticeship", "Verified studio · Remote", "Apprenticeship", "12 Sep", "28 matched"],
        ].map(([title, provider, type, close, matched], index) => <article className="panel career-opportunity" key={title}><header><span><BriefcaseBusiness size={18} /></span><CareerStatus tone={index === 0 && approved ? "green" : index === 0 ? "amber" : "blue"}>{index === 0 && approved ? "Published" : index === 0 ? "Approval due" : "Open"}</CareerStatus></header><h3>{title}</h3><p>{provider}</p><div><span>{type}</span><span>Closes {close}</span></div><footer><strong><UsersRound size={14} /> {matched}</strong>{index === 0 ? <button onClick={onApprove}>{approved ? <Check size={13} /> : <ShieldCheck size={13} />}{approved ? "Fairness approved" : "Approve fair-access opportunity"}</button> : <button>View controls <ChevronRight size={13} /></button>}</footer></article>)}
      </section>
    </div>
  );
}

function PlacementsView({ stage, onAdvance, verified, onVerify }: { stage: number; onAdvance: () => void; verified: boolean; onVerify: () => void }) {
  const states = ["Submitted", "Screened", "Shortlisted", "Interviewed", "Selected"];
  return (
    <div className="career-stack">
      <section className="career-split">
        <article className="panel career-application-card">
          <header><div><small>APPLICATION · APP-2026-008</small><h2>Summer data internship</h2><p>Pseudonymous learner ref · consent active</p></div><CareerStatus tone="blue">{states[stage]}</CareerStatus></header>
          <div className="career-state-rail">{states.map((state, index) => <span className={index <= stage ? "done" : ""} key={state}><i>{index <= stage ? <Check size={11} /> : index + 1}</i><small>{state}</small></span>)}</div>
          <div className="career-decision-evidence"><ShieldCheck size={17} /><span><strong>Decision evidence is checksummed</strong><small>Reviewer identity is hashed · no free-text outcome stored</small></span></div>
          <button onClick={onAdvance} disabled={stage === states.length - 1}>{stage === states.length - 1 ? <CheckCircle2 size={14} /> : <RefreshCcw size={14} />}{stage === states.length - 1 ? "Selection state locked" : "Advance application decision"}</button>
        </article>
        <article className="panel career-placement-card">
          <header><div><h2>Placement verification</h2><p>Outcome must resolve to application and provider</p></div><BadgeCheck size={19} /></header>
          {[
            ["Selected application", stage === states.length - 1 ? "Verified" : "Pending selection", stage === states.length - 1],
            ["Provider evidence", "Signed reference hash", true],
            ["Start date", "15 September 2026", true],
            ["Duplicate outcome check", "No conflict", true],
          ].map(([label, detail, done]) => <div key={String(label)}><i className={done ? "done" : ""}>{done ? <Check size={12} /> : <Clock3 size={12} />}</i><span><strong>{label}</strong><small>{detail}</small></span></div>)}
          <button onClick={onVerify} disabled={stage !== states.length - 1 || verified}>{verified ? <CheckCircle2 size={14} /> : <BadgeCheck size={14} />}{verified ? "Placement evidence verified" : "Verify placement evidence"}</button>
        </article>
      </section>
    </div>
  );
}

function AlumniView({ transitioned, onTransition, mentored, onMentor }: { transitioned: boolean; onTransition: () => void; mentored: boolean; onMentor: () => void }) {
  return (
    <div className="career-stack">
      <section className="career-alumni-grid">
        <article className="panel career-alumni-hero">
          <span><GraduationCap size={26} /></span><div><small>GRADUATION TRANSITION</small><h2>64 learners ready for alumni identity</h2><p>Final results, credentials and contact consent must all agree before transition.</p><div>{["Graduation evidence", "Credential linkage", "Contact consent"].map((item) => <CareerStatus key={item} tone="green"><Check size={10} /> {item}</CareerStatus>)}</div></div>
          <button onClick={onTransition}>{transitioned ? <CheckCircle2 size={15} /> : <GraduationCap size={15} />}{transitioned ? "Alumni transition receipt locked" : "Transition graduate to alumni"}</button>
        </article>
        <article className="panel career-network-card">
          <header><div><h2>Alumni network pulse</h2><p>Purpose-limited engagement</p></div><Network size={18} /></header>
          <div className="career-network-chart"><span style={{ height: "38%" }} /><span style={{ height: "55%" }} /><span style={{ height: "47%" }} /><span style={{ height: "72%" }} /><span style={{ height: "64%" }} /><span style={{ height: "86%" }} /><span style={{ height: "76%" }} /></div>
          <footer><strong>38%</strong><span>engaged this year</span><small>+6.4% vs last cohort</small></footer>
        </article>
      </section>
      <section className="panel career-mentor-card">
        <header><div><h2>Safeguarded mentorship</h2><p>Consent, purpose, supervision and expiry are mandatory</p></div><Handshake size={19} /></header>
        <div><span className="career-avatar">SK</span><span><strong>Alumni mentor · Engineering</strong><small>Identity verified · contact hidden from learner</small></span><ArrowRight size={14} /><span className="career-avatar learner">HI</span><span><strong>Grade 10 learner</strong><small>Career guidance · guardian consent active</small></span></div>
        <button onClick={onMentor}>{mentored ? <CheckCircle2 size={14} /> : <UserRoundCheck size={14} />}{mentored ? "Mentorship approval locked" : "Create safeguarded mentorship"}</button>
      </section>
    </div>
  );
}

function AssuranceView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  return (
    <div className="career-stack">
      <section className="panel career-assurance-hero">
        <span><FileCheck2 size={26} /></span>
        <div><small>DETERMINISTIC SAMPLE REHEARSAL</small><h2>{passed ? "22 of 22 controls passed" : "Career and alumni reconciliation ready"}</h2><p>56 sanitized evidence rows across portfolios, opportunities, applications, placements, alumni and mentorships.</p></div>
        <button onClick={onRun}>{passed ? <CheckCircle2 size={15} /> : <RefreshCcw size={15} />}{passed ? "Zero blockers · rehearsal only" : "Run 22-control reconciliation"}</button>
      </section>
      <section className="career-assurance-grid">
        {[
          ["Identity & tenancy", "4 / 4", "Tenant scope, minimum disclosure, identity hashes"],
          ["Portfolio trust", "5 / 5", "Version, evidence, consent, expiry, reviewer separation"],
          ["Fair opportunity", "4 / 4", "Provider, fairness, reviewer and window evidence"],
          ["Outcome integrity", "4 / 4", "Application sequence, placement and provider linkage"],
          ["Alumni protection", "3 / 3", "Graduation, consent and safeguarded mentorship"],
          ["Ledger integrity", "2 / 2", "Audit linkage and exact control totals"],
        ].map(([title, value, detail]) => <article className="panel" key={title}><header><ShieldCheck size={17} /><CareerStatus tone={passed ? "green" : "blue"}>{passed ? "Passed" : "Ready"}</CareerStatus></header><strong>{value}</strong><h3>{title}</h3><p>{detail}</p></article>)}
      </section>
    </div>
  );
}

export default function CareerAlumniWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<CareerTab>("overview");
  const [published, setPublished] = useState(false);
  const [opportunityApproved, setOpportunityApproved] = useState(false);
  const [applicationStage, setApplicationStage] = useState(2);
  const [placementVerified, setPlacementVerified] = useState(false);
  const [transitioned, setTransitioned] = useState(false);
  const [mentored, setMentored] = useState(false);
  const [reconciled, setReconciled] = useState(false);

  return (
    <div className="career-workspace">
      <header className="career-hero">
        <div><span><GraduationCap size={24} /></span><div><div className="career-eyebrow">Learner success · evidence governed <i /> 30 July 2026</div><h1>Build evidence. Open opportunity. Keep lifelong trust.</h1><p>Private portfolios, fair opportunities, verified placements and consent-bound alumni relationships in one governed journey.</p></div></div>
        <div className="career-hero-actions"><CareerStatus tone="green"><ShieldCheck size={11} /> Policy v3 active</CareerStatus><button onClick={onOpenDelivery}>View evidence <ArrowRight size={14} /></button></div>
      </header>

      <nav className="career-tabs" aria-label="Career and alumni views">
        {tabs.map(({ id, label, icon: Icon, count }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span>{count && <em>{count}</em>}</button>)}
      </nav>

      {tab === "overview" && <OverviewView onTab={setTab} />}
      {tab === "portfolio" && <PortfolioView published={published} onPublish={() => setPublished(true)} />}
      {tab === "opportunities" && <OpportunitiesView approved={opportunityApproved} onApprove={() => setOpportunityApproved(true)} />}
      {tab === "placements" && <PlacementsView stage={applicationStage} onAdvance={() => setApplicationStage((value) => Math.min(value + 1, 4))} verified={placementVerified} onVerify={() => setPlacementVerified(true)} />}
      {tab === "alumni" && <AlumniView transitioned={transitioned} onTransition={() => setTransitioned(true)} mentored={mentored} onMentor={() => setMentored(true)} />}
      {tab === "assurance" && <AssuranceView passed={reconciled} onRun={() => setReconciled(true)} />}
    </div>
  );
}
