"use client";

import {
  Archive,
  ArrowRight,
  BadgeCheck,
  CheckCircle2,
  CircleAlert,
  FileBadge,
  FileCheck2,
  FileClock,
  FileSpreadsheet,
  Files,
  Fingerprint,
  LockKeyhole,
  MailCheck,
  Printer,
  QrCode,
  RotateCcw,
  Send,
  ShieldCheck,
  Stamp,
} from "lucide-react";
import { useMemo, useState } from "react";

type DocumentTab = "templates" | "renders" | "delivery" | "archive";
type Tone = "green" | "blue" | "amber" | "rose" | "violet";
type RenderState = "Queued" | "Rendered" | "Released";

const tabs = [
  ["templates", "Template library", Files],
  ["renders", "Render queue", FileClock],
  ["delivery", "Print & delivery", Printer],
  ["archive", "Verify & archive", Archive],
] as const;

const templates = [
  ["Fee receipt", "v6", "Thermal 80mm · PDF", "en / ur", "Approved"],
  ["Student result card", "v4", "A4 portrait · PDF", "en / ur / ar", "Approved"],
  ["Student identity card", "v3", "Label · ZPL / PDF", "en / ur", "Approved"],
  ["Admission offer", "v2", "A4 portrait · PDF", "en / ar", "Staged"],
];

function DocumentStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: Tone }) {
  return <span className={`document-status ${tone}`}>{children}</span>;
}

function TemplatesView({
  approved,
  onApprove,
}: {
  approved: boolean;
  onApprove: () => void;
}) {
  return (
    <div className="document-stack">
      <section className="document-metrics">
        {[
          ["Approved templates", approved ? "29" : "28", "9 document families", FileCheck2, "violet"],
          ["Locales covered", "3", "English · Urdu · Arabic", Stamp, "blue"],
          ["Output profiles", "5", "PDF · XLSX · CSV · thermal · ZPL", Printer, "green"],
          ["Pending approval", approved ? "0" : "1", "Maker-checker required", ShieldCheck, approved ? "green" : "amber"],
        ].map(([label, value, detail, Icon, tone]) => {
          const TileIcon = Icon as typeof Files;
          return (
            <article className="panel document-metric" key={label as string}>
              <span className={tone as string}><TileIcon size={18} /></span>
              <small>{label as string}</small>
              <strong>{value as string}</strong>
              <p>{detail as string}</p>
            </article>
          );
        })}
      </section>

      <section className="panel document-table-panel">
        <div className="document-panel-head">
          <div>
            <small>VERSIONED OUTPUT CONTRACTS</small>
            <h2>Approved document templates</h2>
            <p>Layout, required fields, locale, redaction and release policy are checksum-locked per version.</p>
          </div>
          <button className="document-primary" onClick={onApprove} disabled={approved}>
            {approved ? <CheckCircle2 size={15} /> : <ShieldCheck size={15} />}
            {approved ? "Template approved" : "Approve admission template"}
          </button>
        </div>
        <div className="document-template-head">
          <span>Document</span><span>Version</span><span>Profile</span><span>Locales</span><span>Status</span>
        </div>
        {templates.map(([name, version, profile, locale, initialStatus], index) => {
          const status = index === 3 && approved ? "Approved" : initialStatus;
          return (
            <div className="document-template-row" key={name}>
              <span><i><FileBadge size={16} /></i><strong>{name}</strong></span>
              <span>{version}</span>
              <span>{profile}</span>
              <span>{locale}</span>
              <DocumentStatus tone={status === "Approved" ? "green" : "amber"}>{status}</DocumentStatus>
            </div>
          );
        })}
      </section>

      <section className="document-two-col">
        <article className="panel document-rules">
          <div className="document-panel-head"><div><h2>Template release contract</h2><p>Every format fails closed</p></div><LockKeyhole size={18} /></div>
          {[
            "New version cannot replace an approved layout",
            "Required fields and locale fallbacks are explicit",
            "Guardian-safe and public-verification redaction profiles",
            "Thermal and label output use bounded printer profiles",
            "A different actor approves layout and policy evidence",
          ].map((rule) => <p key={rule}><BadgeCheck size={15} />{rule}</p>)}
        </article>
        <article className="panel document-preview-card">
          <div className="document-receipt-preview">
            <span>SCHOOL FEE RECEIPT</span>
            <strong>PKR 12,500</strong>
            <i />
            <small>Receipt # FR-2026-008241</small>
            <small>Verified · 30 Jul 2026</small>
            <QrCode size={35} />
          </div>
          <div><small>THERMAL PROFILE</small><h2>80mm receipt preview</h2><p>QR verification, copy watermark and exact ledger checksum are embedded without exposing the payment gateway payload.</p></div>
        </article>
      </section>
    </div>
  );
}

function RenderQueueView({
  renderState,
  onAdvance,
}: {
  renderState: RenderState;
  onAdvance: () => void;
}) {
  const order: RenderState[] = ["Queued", "Rendered", "Released"];
  const current = order.indexOf(renderState);
  const action = renderState === "Queued" ? "Record rendered artifact" : renderState === "Rendered" ? "Approve release" : "Artifact released";

  return (
    <div className="document-stack">
      <section className="panel document-render-hero">
        <div>
          <span><FileSpreadsheet size={24} /></span>
          <div><small>FROZEN DATA SNAPSHOT</small><h2>Results — Grade 10 / Annual 2026</h2><p>428 learners · query signature locked · source = frozen = 428</p></div>
        </div>
        <button className="document-primary" onClick={onAdvance} disabled={renderState === "Released"}>
          {renderState === "Released" ? <CheckCircle2 size={15} /> : <ArrowRight size={15} />}{action}
        </button>
      </section>

      <section className="panel document-stepper">
        {["Snapshot frozen", "Render queued", "Artifact quarantined", "Release approved"].map((step, index) => (
          <div className={index <= current + 1 ? "done" : ""} key={step}>
            <span>{index < current + 1 ? <CheckCircle2 size={15} /> : index + 1}</span>
            <strong>{step}</strong>
            {index < 3 && <i />}
          </div>
        ))}
      </section>

      <section className="document-two-col render">
        <article className="panel document-queue">
          <div className="document-panel-head"><div><h2>Render queue</h2><p>Immutable snapshot + template + policy input</p></div><DocumentStatus tone={renderState === "Released" ? "green" : "amber"}>{renderState}</DocumentStatus></div>
          {[
            ["RC-26-1001", "Result cards · PDF", "428 records", renderState],
            ["FR-26-8241", "Fee receipt · thermal", "1 record", "Released"],
            ["AT-26-0730", "Attendance register · XLSX", "1,120 rows", "Queued"],
            ["ID-26-0418", "Student cards · ZPL", "96 labels", "Rendered"],
          ].map(([id, title, records, status]) => (
            <div key={id}>
              <span><strong>{id}</strong><small>{title}</small></span>
              <span>{records}</span>
              <DocumentStatus tone={status === "Released" ? "green" : status === "Rendered" ? "blue" : "amber"}>{status}</DocumentStatus>
            </div>
          ))}
        </article>
        <article className="panel document-evidence">
          <div className="document-panel-head"><div><h2>Artifact evidence</h2><p>No mutable report query remains</p></div><Fingerprint size={18} /></div>
          {[
            ["Snapshot checksum", "c8ad…902e"],
            ["Template version", "result-card:v4"],
            ["Render input", "817d…6af2"],
            ["Content checksum", renderState === "Queued" ? "Pending" : "a47c…20dd"],
            ["Verification hash", renderState === "Released" ? "9e24…f87a" : "Pending release"],
            ["Expiry", "30 Aug 2026 · 23:59 PKT"],
          ].map(([label, value]) => <p key={label}><span>{label}</span><code>{value}</code></p>)}
        </article>
      </section>
    </div>
  );
}

function DeliveryView({
  printed,
  sent,
  onPrint,
  onSend,
}: {
  printed: boolean;
  sent: boolean;
  onPrint: () => void;
  onSend: () => void;
}) {
  return (
    <div className="document-stack">
      <section className="document-delivery-grid">
        <article className="panel document-channel-card thermal">
          <span><Printer size={24} /></span>
          <small>THERMAL PRINT</small>
          <h2>Fee receipt FR-2026-008241</h2>
          <p>80mm profile · copy watermark · cashier printer hash 84f1…20cd</p>
          <button className="document-primary" onClick={onPrint} disabled={printed}>{printed ? <CheckCircle2 size={15} /> : <Printer size={15} />}{printed ? "Print receipt locked" : "Record print receipt"}</button>
        </article>
        <article className="panel document-channel-card">
          <span><Send size={24} /></span>
          <small>SECURE DELIVERY</small>
          <h2>Result card RC-26-1001</h2>
          <p>Guardian portal · destination stored as hash · download expires in 7 days</p>
          <button onClick={onSend} disabled={sent}>{sent ? <CheckCircle2 size={15} /> : <MailCheck size={15} />}{sent ? "Portal receipt locked" : "Record portal delivery"}</button>
        </article>
      </section>

      <section className="panel document-delivery-table">
        <div className="document-panel-head"><div><h2>Delivery and print receipts</h2><p>Destinations and provider identities remain pseudonymous</p></div><DocumentStatus tone="green">{(printed ? 1 : 0) + (sent ? 1 : 0) + 2} verified</DocumentStatus></div>
        <div className="document-delivery-head"><span>Artifact</span><span>Channel</span><span>Copies</span><span>Provider receipt</span><span>Status</span></div>
        {[
          ["FR-2026-008240", "Thermal printer", "1", "2cb4…8790", "Delivered"],
          ["AT-2026-0730", "Secure download", "1", "fe81…0aa4", "Delivered"],
          ...(printed ? [["FR-2026-008241", "Thermal printer", "1", "8d17…3c90", "Delivered"]] : []),
          ...(sent ? [["RC-2026-1001", "Guardian portal", "1", "410a…91fd", "Delivered"]] : []),
        ].map(([artifact, channel, copies, receipt, status]) => (
          <div key={`${artifact}-${channel}`}><strong>{artifact}</strong><span>{channel}</span><span>{copies}</span><code>{receipt}</code><DocumentStatus tone="green">{status}</DocumentStatus></div>
        ))}
      </section>

      <section className="panel document-privacy-note">
        <ShieldCheck size={20} />
        <div><strong>No raw email, phone, printer address or provider token is retained</strong><p>Only tenant-scoped destination hashes, copy counts, timestamps and receipt evidence remain in the immutable delivery ledger.</p></div>
      </section>
    </div>
  );
}

function ArchiveView({
  reconciled,
  revoked,
  onReconcile,
  onRevoke,
}: {
  reconciled: boolean;
  revoked: boolean;
  onReconcile: () => void;
  onRevoke: () => void;
}) {
  const controls = useMemo(() => [
    ["Snapshot records", "1,645", "1,645", reconciled],
    ["Rendered records", "1,645", "1,645", reconciled],
    ["Artifacts", "12", "12", reconciled],
    ["Released artifacts", "11", "11", reconciled],
    ["Delivery receipts", "18", "18", reconciled],
    ["Revocations", revoked ? "1" : "0", revoked ? "1" : "0", reconciled],
  ], [reconciled, revoked]);

  return (
    <div className="document-stack">
      <section className="document-archive-grid">
        <article className="panel document-verification-card">
          <span><QrCode size={28} /></span>
          <div><small>PUBLIC-SAFE VERIFICATION</small><h2>Result card RC-2026-0998</h2><p>Valid · checksum matched · issued 30 Jul 2026</p></div>
          <DocumentStatus tone={revoked ? "rose" : "green"}>{revoked ? "Revoked" : "Authentic"}</DocumentStatus>
          <button onClick={onRevoke} disabled={revoked}>{revoked ? <CheckCircle2 size={15} /> : <RotateCcw size={15} />}{revoked ? "Revocation locked" : "Simulate dual-control revocation"}</button>
        </article>
        <article className="panel document-reconcile-card">
          <span className={reconciled ? "green" : "amber"}>{reconciled ? <CheckCircle2 size={25} /> : <FileCheck2 size={25} />}</span>
          <div><small>DOCUMENT RECONCILIATION</small><strong>{reconciled ? "15/15" : "Ready"}</strong><p>{reconciled ? "Zero blockers" : "Run exact snapshot-to-delivery controls"}</p></div>
          <button className="document-primary" onClick={onReconcile} disabled={reconciled}>{reconciled ? "Controls passed" : "Run reconciliation"}</button>
        </article>
      </section>

      <section className="panel document-reconcile-table">
        <div className="document-panel-head"><div><h2>Snapshot-to-delivery controls</h2><p>Rendered output cannot exceed or silently lose its frozen source scope</p></div><DocumentStatus tone={reconciled ? "green" : "amber"}>{reconciled ? "Passed" : "Pending"}</DocumentStatus></div>
        <div className="document-reconcile-head"><span>Control</span><span>Expected</span><span>Observed</span><span>Result</span></div>
        {controls.map(([label, expected, observed, passed]) => (
          <div className="document-reconcile-row" key={label as string}><strong>{label as string}</strong><span>{expected as string}</span><span>{observed as string}</span><DocumentStatus tone={passed ? "green" : "amber"}>{passed ? "Matched" : "Waiting"}</DocumentStatus></div>
        ))}
      </section>

      <section className="panel document-runtime-note">
        <CircleAlert size={20} />
        <div><strong>Production rendering and printing remain fail-closed</strong><p>Real PDF/XLSX/CSV engines, object storage, malware/DLP scanning, printer adapters, worker concurrency and approved production-data reconciliation still require runtime evidence.</p></div>
      </section>
    </div>
  );
}

export default function DocumentCenterWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<DocumentTab>("templates");
  const [templateApproved, setTemplateApproved] = useState(false);
  const [renderState, setRenderState] = useState<RenderState>("Queued");
  const [printed, setPrinted] = useState(false);
  const [sent, setSent] = useState(false);
  const [reconciled, setReconciled] = useState(false);
  const [revoked, setRevoked] = useState(false);

  const advanceRender = () => {
    const order: RenderState[] = ["Queued", "Rendered", "Released"];
    setRenderState((current) => order[Math.min(order.indexOf(current) + 1, order.length - 1)]);
  };

  return (
    <div className="document-workspace">
      <header className="document-hero">
        <div>
          <span className="document-hero-icon"><Files size={23} /></span>
          <div><small>GOVERNED DOCUMENTS, REPORTS & PRINT CENTER</small><h1>One trusted output pipeline for every receipt, report, card and certificate</h1><p>Versioned templates, frozen data snapshots, secure rendering, thermal printing, QR verification and expiry-safe delivery without mutable report drift.</p></div>
        </div>
        <div className="document-hero-actions"><DocumentStatus tone="amber">Runtime proof pending</DocumentStatus><button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button></div>
      </header>

      <nav className="document-tabs" aria-label="Document Center sections">
        {tabs.map(([id, label, Icon]) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={16} />{label}</button>)}
      </nav>

      {tab === "templates" && <TemplatesView approved={templateApproved} onApprove={() => setTemplateApproved(true)} />}
      {tab === "renders" && <RenderQueueView renderState={renderState} onAdvance={advanceRender} />}
      {tab === "delivery" && <DeliveryView printed={printed} sent={sent} onPrint={() => setPrinted(true)} onSend={() => setSent(true)} />}
      {tab === "archive" && <ArchiveView reconciled={reconciled} revoked={revoked} onReconcile={() => setReconciled(true)} onRevoke={() => setRevoked(true)} />}
    </div>
  );
}
