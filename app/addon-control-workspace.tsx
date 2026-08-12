"use client";

import {
  ArrowRight,
  BadgeCheck,
  Boxes,
  Check,
  CheckCircle2,
  ChevronRight,
  FileCheck2,
  GitCompareArrows,
  PackageCheck,
  PackageSearch,
  RefreshCw,
  RotateCcw,
  ShieldCheck,
  Sparkles,
  TriangleAlert,
  Workflow,
} from "lucide-react";
import { useState } from "react";

type AddonTab = "command" | "compatibility" | "mapping" | "activation" | "assurance";
type Tone = "green" | "blue" | "amber" | "rose" | "violet";

const tabs: Array<{ id: AddonTab; label: string; icon: typeof Boxes; count?: string }> = [
  { id: "command", label: "Command", icon: Boxes },
  { id: "compatibility", label: "Compatibility", icon: GitCompareArrows, count: "11" },
  { id: "mapping", label: "Capability map", icon: Workflow, count: "11" },
  { id: "activation", label: "Activation & upgrade", icon: PackageCheck, count: "3" },
  { id: "assurance", label: "Assurance", icon: ShieldCheck, count: "24" },
];

const addons = [
  ["Behaviour Records", "4.0", "Student wellbeing", "Wellbeing Center", "Mapped", "green"],
  ["CBSE Examination", "4.0", "Assessment", "Examinations", "Mapped", "violet"],
  ["Google Meet Live Class", "7.0", "Live learning", "Live Classes", "Mapped", "blue"],
  ["Multi Branch", "4.0", "Platform", "Institution & Campus", "Mapped", "green"],
  ["Online Course", "5.0", "LMS", "Learning Management", "Mapped", "violet"],
  ["QR Code Attendance", "3.0", "Attendance", "Attendance & Presence", "Mapped", "blue"],
  ["Quick Fees Create", "2.0", "Finance", "Fees & Finance", "Mapped", "amber"],
  ["Thermal Print", "2.0", "Documents", "Document Center", "Mapped", "green"],
  ["Two Factor Authentication", "4.0", "Security", "Identity & Access", "Mapped", "violet"],
  ["WhatsApp Messaging", "1.0", "Communication", "Communications", "Mapped", "blue"],
  ["Zoom Live Class", "8.0", "Live learning", "Live Classes", "Mapped", "green"],
] as const;

function AddonStatus({ tone, children }: { tone: Tone; children: React.ReactNode }) {
  return <span className={`addon-status addon-status-${tone}`}>{children}</span>;
}

function CommandView({ onTab }: { onTab: (tab: AddonTab) => void }) {
  return (
    <div className="addon-stack">
      <section className="addon-kpis">
        {[
          [Boxes, "Authorized add-ons", "11 / 11", "One canonical bundle", "violet"],
          [GitCompareArrows, "Capability mappings", "100%", "No core overwrite", "blue"],
          [TriangleAlert, "Blocking collisions", "0", "Schema · routes · roles", "green"],
          [RotateCcw, "Rollback coverage", "11 / 11", "Checkpoint required", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const ItemIcon = Icon as typeof Boxes;
          return <article className={`panel addon-kpi addon-kpi-${tone}`} key={String(label)}><span><ItemIcon size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>

      <section className="addon-command-grid">
        <article className="panel addon-journey-card">
          <header><div><small>SAFE ADAPTATION PIPELINE</small><h2>Legacy capability in. Target-native control out.</h2><p>Source is preserved as evidence; the rebuilt bounded context remains authoritative.</p></div><AddonStatus tone="green"><BadgeCheck size={10} /> Licensed source</AddonStatus></header>
          <div className="addon-journey">
            {[
              [PackageSearch, "Verify", "Archive + license evidence", "compatibility"],
              [GitCompareArrows, "Compare", "Schema, route, role, dependency", "compatibility"],
              [Workflow, "Map", "Target bounded context", "mapping"],
              [PackageCheck, "Approve", "Impact + rollback", "activation"],
              [ShieldCheck, "Assure", "24 exact controls", "assurance"],
            ].map(([Icon, label, detail, target], index) => {
              const StepIcon = Icon as typeof Boxes;
              return <button className={index < 3 ? "complete" : ""} key={String(label)} onClick={() => onTab(target as AddonTab)}><i><StepIcon size={15} /></i><strong>{label as string}</strong><small>{detail as string}</small><ChevronRight size={13} /></button>;
            })}
          </div>
        </article>

        <article className="panel addon-focus-card">
          <header><div><h2>Upgrade focus</h2><p>Only actionable exceptions</p></div><Sparkles size={18} /></header>
          {[
            ["Online Course 5.0", "356 files · 43 controllers · target LMS map", "mapping", "violet"],
            ["CBSE Examination 4.0", "208 files · assessment rules reviewed", "compatibility", "blue"],
            ["Quick Fees Create 2.0", "Core fee writes retired · workflow retained", "mapping", "amber"],
            ["Mobile 5.0.0+1", "89 journeys already mapped to clean Flutter shell", "assurance", "green"],
          ].map(([title, detail, target, tone]) => <button key={title} onClick={() => onTab(target as AddonTab)}><span className={`addon-dot addon-dot-${tone}`} /><span><strong>{title}</strong><small>{detail}</small></span><ChevronRight size={14} /></button>)}
        </article>
      </section>

      <section className="panel addon-source-strip">
        <span><FileCheck2 size={19} /></span>
        <div><small>DEDUPLICATED SOURCE EVIDENCE</small><strong>Two supplied bundle files resolve to one identical SHA-256 source</strong><p>11 installer packages are counted once; version, manifest and license receipts remain immutable.</p></div>
        <button onClick={() => onTab("compatibility")}>Inspect bundle <ArrowRight size={13} /></button>
      </section>
    </div>
  );
}

function CompatibilityView({ verified, onVerify }: { verified: boolean; onVerify: () => void }) {
  return (
    <div className="addon-stack">
      <section className="panel addon-table-card">
        <header><div><small>SMART SCHOOL 7.2 → TARGET PLATFORM</small><h2>Compatibility matrix</h2><p>Each package is evaluated without copying obsolete framework or authentication assumptions.</p></div><AddonStatus tone={verified ? "green" : "blue"}>{verified ? "11 profiles locked" : "Review ready"}</AddonStatus></header>
        <div className="addon-table-head"><span>Add-on</span><span>Legacy area</span><span>Target authority</span><span>Decision</span></div>
        {addons.map(([name, version, area, target, status, tone]) => (
          <div className="addon-table-row" key={name}>
            <span><strong>{name}</strong><small>Version {version}</small></span>
            <span>{area}</span>
            <span>{target}</span>
            <AddonStatus tone={tone}>{verified ? "Verified" : status}</AddonStatus>
          </div>
        ))}
        <button className={verified ? "complete" : ""} onClick={onVerify}>{verified ? <CheckCircle2 size={14} /> : <GitCompareArrows size={14} />}{verified ? "Compatibility evidence locked" : "Verify all 11 compatibility profiles"}</button>
      </section>
    </div>
  );
}

function MappingView({ mapped, onMap }: { mapped: boolean; onMap: () => void }) {
  return (
    <div className="addon-stack">
      <section className="addon-map-grid">
        <article className="panel addon-map-card">
          <header><div><small>CAPABILITY ROUTING</small><h2>Preserve behavior, retire unsafe ownership</h2><p>Every add-on action resolves to one target bounded context and one authority.</p></div><Workflow size={18} /></header>
          {[
            ["Quick Fees", "fee.create", "Finance command + immutable ledger", "Legacy direct write retired", "amber"],
            ["QR Attendance", "attendance.scan", "Attendance event ingestion", "Offline replay protected", "blue"],
            ["Thermal Print", "receipt.print", "Governed Document Center", "Snapshot + checksum", "green"],
            ["WhatsApp", "message.send", "Communications delivery worker", "Consent + quiet hours", "violet"],
            ["Multi Branch", "branch.scope", "Tenant / institution / campus context", "Forced RLS", "green"],
          ].map(([legacy, capability, target, decision, tone]) => <div className="addon-map-row" key={legacy}><span className={`addon-map-icon addon-map-icon-${tone}`}>{legacy.slice(0, 2)}</span><span><strong>{legacy}</strong><small>{capability}</small></span><i><ArrowRight size={13} /></i><span><strong>{target}</strong><small>{decision}</small></span></div>)}
        </article>
        <article className="panel addon-control-card">
          <header><div><small>NON-NEGOTIABLE CONTROLS</small><h2>Target truth stays authoritative</h2></div><ShieldCheck size={18} /></header>
          {[
            ["No controller overwrite", true],
            ["No legacy authentication copy", true],
            ["No duplicate fee or grade truth", true],
            ["All 11 capability maps approved", mapped],
          ].map(([label, done]) => <div key={String(label)}><i className={done ? "done" : ""}>{done ? <Check size={11} /> : "!"}</i><span><strong>{label as string}</strong><small>{done ? "Evidence matched" : "Separate reviewer required"}</small></span></div>)}
          <button className={mapped ? "complete" : ""} onClick={onMap}>{mapped ? <CheckCircle2 size={14} /> : <Workflow size={14} />}{mapped ? "Capability map locked" : "Approve capability map"}</button>
        </article>
      </section>
    </div>
  );
}

function ActivationView({
  approved,
  rehearsed,
  onApprove,
  onRehearse,
}: {
  approved: boolean;
  rehearsed: boolean;
  onApprove: () => void;
  onRehearse: () => void;
}) {
  return (
    <div className="addon-stack">
      <section className="addon-activation-grid">
        <article className="panel addon-activation-card">
          <header><div><small>ACTIVATION REQUEST · ADDON-2026-011</small><h2>Online Course 5.0 → Learning Management</h2><p>Source capability parity without importing CodeIgniter runtime ownership.</p></div><AddonStatus tone={approved ? "green" : "amber"}>{approved ? "Approved" : "Decision due"}</AddonStatus></header>
          {[
            ["Compatibility profile", "Schema · route · permission · dependency", true],
            ["Impact preview", "17 commands · 9 reads · 0 overwrites", true],
            ["Blocking findings", "0 open critical / high", true],
            ["Rollback plan", "Pre-activation checkpoint + exact totals", true],
            ["Separate activation approval", approved ? "Receipt locked" : "Owner decision required", approved],
          ].map(([label, detail, done]) => <div className="addon-check-row" key={String(label)}><i className={done ? "done" : ""}>{done ? <Check size={11} /> : "5"}</i><span><strong>{label as string}</strong><small>{detail as string}</small></span></div>)}
          <button className={approved ? "complete" : ""} onClick={onApprove}>{approved ? <CheckCircle2 size={14} /> : <ShieldCheck size={14} />}{approved ? "Activation approval locked" : "Approve activation"}</button>
        </article>
        <article className="panel addon-rehearsal-card">
          <header><div><small>UPGRADE REHEARSAL</small><h2>Target-native activation dry run</h2><p>No production side effect</p></div><RefreshCw size={18} /></header>
          <div className="addon-rehearsal-score"><strong>{rehearsed ? "24/24" : "Ready"}</strong><span>{rehearsed ? "controls passed" : "approved profile required"}</span></div>
          {["Snapshot exact", "Capabilities balanced", "Permissions narrower", "Rollback restored"].map((label, index) => <div className="addon-mini-row" key={label}><span>{label}</span><AddonStatus tone={rehearsed ? "green" : index === 3 ? "amber" : "blue"}>{rehearsed ? "Passed" : "Prepared"}</AddonStatus></div>)}
          <button disabled={!approved || rehearsed} onClick={onRehearse}>{rehearsed ? <CheckCircle2 size={14} /> : <RefreshCw size={14} />}{rehearsed ? "Rehearsal evidence locked" : "Run non-production rehearsal"}</button>
        </article>
      </section>
    </div>
  );
}

function AssuranceView({ passed, onRun }: { passed: boolean; onRun: () => void }) {
  return (
    <div className="addon-stack">
      <section className="panel addon-assurance-hero">
        <span>{passed ? <CheckCircle2 size={28} /> : <ShieldCheck size={28} />}</span>
        <div><small>AUTHORIZED ADD-ON RECONCILIATION</small><h2>{passed ? "24 of 24 controls passed" : "Complete add-on parity evidence is ready"}</h2><p>64 sanitized evidence rows across sources, versions, compatibility, mappings, conflicts, approvals, rehearsals, installations and rollback.</p></div>
        <button onClick={onRun}>{passed ? <Check size={13} /> : <RefreshCw size={13} />}{passed ? "Evidence locked" : "Run 24-control reconciliation"}</button>
      </section>
      <section className="addon-assurance-grid">
        {[
          ["Source integrity", "8 / 8", "Bundle, license, manifests and version evidence"],
          ["Compatibility integrity", "9 / 9", "Schema, route, role, dependency and capability ownership"],
          ["Activation integrity", "7 / 7", "Preview, approval, rehearsal, runtime quarantine and rollback"],
        ].map(([title, value, detail]) => <article className="panel" key={title}><header><ShieldCheck size={17} /><AddonStatus tone={passed ? "green" : "blue"}>{passed ? "Passed" : "Ready"}</AddonStatus></header><strong>{value}</strong><h3>{title}</h3><p>{detail}</p></article>)}
      </section>
      <section className="addon-runtime-note"><ShieldCheck size={16} /><div><strong>Source parity complete — live activation remains fail-closed</strong><p>Real Laravel/PostgreSQL/Valkey execution, approved institution data, official provider sandboxes, concurrent RLS tests and authenticated module-owner UAT are still required before any production activation.</p></div></section>
    </div>
  );
}

export default function AddonControlWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<AddonTab>("command");
  const [verified, setVerified] = useState(false);
  const [mapped, setMapped] = useState(false);
  const [approved, setApproved] = useState(false);
  const [rehearsed, setRehearsed] = useState(false);
  const [reconciled, setReconciled] = useState(false);

  return (
    <div className="addon-workspace">
      <header className="addon-hero">
        <div><span><PackageCheck size={24} /></span><div><div className="addon-eyebrow">Authorized extension governance <i /> Smart School 7.2</div><h1>Protect the rebuild. Preserve every authorized capability.</h1><p>Compatibility, capability mapping, collision review, maker-checker activation, upgrade rehearsal and rollback in one governed boundary.</p></div></div>
        <div className="addon-hero-actions"><AddonStatus tone="green"><BadgeCheck size={11} /> 11 sources verified</AddonStatus><button onClick={onOpenDelivery}>View delivery gates <ArrowRight size={14} /></button></div>
      </header>

      <nav className="addon-tabs" aria-label="Add-on compatibility views">
        {tabs.map(({ id, label, icon: Icon, count }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span>{count && <em>{count}</em>}</button>)}
      </nav>

      {tab === "command" && <CommandView onTab={setTab} />}
      {tab === "compatibility" && <CompatibilityView verified={verified} onVerify={() => setVerified(true)} />}
      {tab === "mapping" && <MappingView mapped={mapped} onMap={() => setMapped(true)} />}
      {tab === "activation" && <ActivationView approved={approved} rehearsed={rehearsed} onApprove={() => setApproved(true)} onRehearse={() => setRehearsed(true)} />}
      {tab === "assurance" && <AssuranceView passed={reconciled} onRun={() => setReconciled(true)} />}
    </div>
  );
}
