"use client";

import {
  ArrowDownLeft,
  ArrowRight,
  BadgeCheck,
  Banknote,
  BellRing,
  BookOpenCheck,
  CalendarCheck2,
  Cable,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleDollarSign,
  CircleAlert,
  ClipboardCheck,
  CreditCard,
  FileCheck2,
  FileClock,
  FileDown,
  FilePlus2,
  Filter,
  HandCoins,
  Landmark,
  ListChecks,
  LoaderCircle,
  LockKeyhole,
  MailCheck,
  Plus,
  ReceiptText,
  RefreshCcw,
  ServerCog,
  Search,
  ShieldCheck,
  Sparkles,
  UserRoundCheck,
  UserRoundPlus,
  UsersRound,
  WalletCards,
  Workflow,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  AdmissionApplicationListDocument,
  AdmissionsOverviewDocument,
  FamilyAccountDetailDocument,
  FamilyAccountListDocument,
  FeePlanListDocument,
  FinanceAdjustmentViewDocument,
  FinanceOperationViewDocument,
  FinanceOverviewDocument,
} from "../packages/api-contracts/generated/typescript/admissions-finance-client";
import type { AdmissionsFinanceRuntimeCredentials, ConnectedAdmissionsFinanceRuntime } from "./admissions-finance-runtime";
import { connectAdmissionsFinanceRuntime } from "./admissions-finance-runtime";
import { MerchantGatewaySettings } from "./merchant-gateway-settings";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type FinanceTab = "command" | "admissions" | "plans" | "collections" | "ledger" | "adjustments" | "operations" | "gateways";
type ApplicationState = "Submitted" | "Under review" | "Interview" | "Waitlisted" | "Offered" | "Accepted" | "Enrolled" | "Rejected" | "Expired" | "Withdrawn";
type AdjustmentState = "Pending" | "Approved" | "Rejected";
type RuntimeState = { loading: boolean; error: string };

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const tabForModule: Record<string, FinanceTab> = {
  admissions: "admissions",
  finance: "command",
};

const applicationSeed: Array<{
  id: string;
  name: string;
  grade: string;
  guardian: string;
  source: string;
  documents: string;
  score: number;
  state: ApplicationState;
}> = [
  { id: "APP-2026-0186", name: "Areeba Zahid", grade: "Grade 6", guardian: "Zahid Mehmood", source: "Online campaign", documents: "6 / 6 verified", score: 9200, state: "Interview" },
  { id: "APP-2026-0185", name: "Ahmed Raza", grade: "Grade 3", guardian: "Imran Raza", source: "Sibling referral", documents: "5 / 6 received", score: 8650, state: "Under review" },
  { id: "APP-2026-0184", name: "Sara Imran", grade: "KG", guardian: "Imran Khalid", source: "Walk-in", documents: "6 / 6 verified", score: 9450, state: "Offered" },
  { id: "APP-2026-0183", name: "Usman Ali", grade: "Grade 8", guardian: "Ali Nawaz", source: "Website", documents: "4 / 6 received", score: 7400, state: "Submitted" },
  { id: "APP-2026-0182", name: "Hafsa Iqbal", grade: "Grade 10", guardian: "Muhammad Iqbal", source: "Counselor", documents: "6 / 6 verified", score: 8950, state: "Waitlisted" },
  { id: "APP-2026-0181", name: "Maryam Noor", grade: "Grade 9", guardian: "Noor Ahmed", source: "Online campaign", documents: "6 / 6 verified", score: 9100, state: "Accepted" },
];

const familySeed = [
  { id: "FAM-001192", family: "Zahid Family", students: "Areeba · Hammad", invoices: 3, billed: 4200000, paid: 3380000, balance: 820000, promise: "05 Aug", risk: "Follow-up", tone: "amber" },
  { id: "FAM-001188", family: "Raza Family", students: "Ahmed · Dua", invoices: 2, billed: 3100000, paid: 3100000, balance: 0, promise: "—", risk: "Clear", tone: "green" },
  { id: "FAM-001176", family: "Imran Family", students: "Sara", invoices: 2, billed: 1850000, paid: 1500000, balance: 350000, promise: "Today", risk: "Promise due", tone: "rose" },
  { id: "FAM-001169", family: "Iqbal Family", students: "Hafsa · Bilal", invoices: 4, billed: 5800000, paid: 4520000, balance: 1280000, promise: "12 Aug", risk: "Watch", tone: "amber" },
  { id: "FAM-001158", family: "Noor Family", students: "Maryam", invoices: 2, billed: 2200000, paid: 2200000, balance: 0, promise: "—", risk: "Clear", tone: "green" },
];

const ledgerSeed = [
  { id: "INV-2607-1438-CHARGE", date: "28 Jul", family: "Imran Family", reference: "July tuition · Sara", debit: 1850000, credit: 0, type: "Charge" },
  { id: "RCP-2607-0982-PAYMENT", date: "28 Jul", family: "Imran Family", reference: "JazzCash · EV-4188", debit: 0, credit: 1500000, type: "Payment" },
  { id: "INV-2607-1437-CHARGE", date: "28 Jul", family: "Zahid Family", reference: "Term II package · 2 students", debit: 2100000, credit: 0, type: "Charge" },
  { id: "CONC-0728-024-CREDIT", date: "28 Jul", family: "Zahid Family", reference: "Sibling concession", debit: 0, credit: 120000, type: "Concession" },
  { id: "REF-0727-011-DEBIT", date: "27 Jul", family: "Iqbal Family", reference: "Transport cancellation refund", debit: 75000, credit: 0, type: "Refund" },
  { id: "RCP-2607-0978-PAYMENT", date: "27 Jul", family: "Raza Family", reference: "Cash desk · Receipt 0978", debit: 0, credit: 1320000, type: "Payment" },
];

const adjustmentSeed: Array<{
  id: string;
  type: "Concession" | "Refund";
  family: string;
  detail: string;
  amount: number;
  requestedBy: string;
  state: AdjustmentState;
}> = [
  { id: "CONC-0728-024", type: "Concession", family: "Zahid Family", detail: "Sibling discount · Term II", amount: 120000, requestedBy: "Finance Desk", state: "Pending" },
  { id: "REF-0728-013", type: "Refund", family: "Iqbal Family", detail: "Transport service cancelled", amount: 75000, requestedBy: "Transport Admin", state: "Pending" },
  { id: "CONC-0727-021", type: "Concession", family: "Noor Family", detail: "Merit scholarship · Grade 9", amount: 250000, requestedBy: "Principal", state: "Approved" },
];

function money(value: number) {
  return `PKR ${new Intl.NumberFormat("en-PK", { maximumFractionDigits: 0 }).format(value / 100)}`;
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function connectedApplications(document: AdmissionApplicationListDocument | null) {
  if (!document) return applicationSeed;
  return document.data.map(({ id, attributes }) => {
    const checks = attributes.document_checklist;
    const verified = checks.filter((item) => item.status === "verified").length;
    return {
      apiId: id,
      id: attributes.application_number,
      name: attributes.applicant_name,
      grade: attributes.class_name ?? "Class not assigned",
      guardian: attributes.guardian_name,
      source: titleCase(attributes.source),
      documents: checks.length ? `${verified} / ${checks.length} verified` : "No checklist",
      score: attributes.score_basis_points ?? 0,
      state: titleCase(attributes.status) as ApplicationState,
    };
  });
}

function connectedFamilies(document: FamilyAccountListDocument | null) {
  if (!document) return familySeed;
  return document.data.map(({ id, attributes }) => ({
    apiId: id,
    id: attributes.account_number,
    family: attributes.display_name ?? `Account ${attributes.account_number}`,
    students: attributes.students.map((student) => student.name).join(" · ") || "No linked learner",
    invoices: attributes.invoice_count,
    billed: attributes.billed_minor,
    paid: attributes.collected_minor,
    balance: attributes.open_minor,
    promise: attributes.overdue_count ? "Overdue" : "—",
    risk: attributes.overdue_count ? "Follow-up" : attributes.open_minor ? "Open" : "Clear",
    tone: attributes.overdue_count ? "rose" : attributes.open_minor ? "amber" : "green",
  }));
}

function connectedLedger(document: FamilyAccountDetailDocument | null) {
  if (!document) return ledgerSeed;
  const family = document.data.attributes.display_name ?? document.data.attributes.account_number;
  return document.data.attributes.ledger_entries.map((entry) => ({
    id: entry.entry_number,
    date: new Date(entry.posted_at).toLocaleDateString("en-PK", { day: "2-digit", month: "short" }),
    family,
    reference: entry.description,
    debit: entry.debit_minor,
    credit: entry.credit_minor,
    type: titleCase(entry.entry_type),
  }));
}

function connectedAdjustments(document: FinanceAdjustmentViewDocument | null) {
  if (!document) return adjustmentSeed;
  return [...document.data.attributes.concessions.map((item) => ({
    apiId: item.id,
    id: item.id.slice(0, 8).toUpperCase(),
    type: "Concession" as const,
    family: item.display_name ?? item.account_number,
    detail: `${titleCase(item.type)} · ${item.reason}`,
    amount: item.amount_minor,
    requestedBy: "Authorized maker",
    state: titleCase(item.status) as AdjustmentState,
  })), ...document.data.attributes.refunds.map((item) => ({
    apiId: item.id,
    id: item.id.slice(0, 8).toUpperCase(),
    type: "Refund" as const,
    family: item.display_name ?? item.account_number,
    detail: item.reason,
    amount: item.amount_minor,
    requestedBy: "Authorized maker",
    state: titleCase(item.status) as AdjustmentState,
  }))];
}

function FinanceRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedAdmissionsFinanceRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<AdmissionsFinanceRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "", academicSessionId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;
  const update = (key: keyof AdmissionsFinanceRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectAdmissionsFinanceRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect admissions and finance." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect admissions and finance runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><Cable size={20} /></span><div><strong>Connect admissions & finance</strong><small>Credentials and token remain only in memory and go directly to your Laravel API.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} placeholder="If required" /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
        <label><span>Academic session UUID</span><input required value={credentials.academicSessionId} onChange={(event) => update("academicSessionId", event.target.value)} /></label>
      </div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button className="primary" disabled={state.loading} type="submit">{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect and load</button></div>
    </form>
  </div>;
}

function FinanceRuntimeNotice({ runtime, state, onConnect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => void;
}) {
  return <section className={`sis-live-state ops-runtime-state ${runtime ? "connected" : "rehearsal"}`}>
    <span>{state.loading ? <LoaderCircle className="spin" size={15} /> : runtime ? <CheckCircle2 size={15} /> : <CircleAlert size={15} />}</span>
    <strong>{runtime ? "Authenticated admissions/finance API connected" : "Connected UI ready · rehearsal rows visible"}</strong>
    <small>{state.error || (runtime ? `Role-scoped data · token expires ${runtime.expiresAt ? new Date(runtime.expiresAt).toLocaleString("en-PK") : "per server policy"}` : "Connect Laravel to replace sample rows and execute authorized commands.")}</small>
    <button className="button secondary" disabled={state.loading} onClick={runtime ? onRefresh : onConnect}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Refresh" : "Connect"}</button>
  </section>;
}

function FinanceStatus({ children, tone }: { children: React.ReactNode; tone: string }) {
  return <span className={`fin-status fin-${tone}`}>{children}</span>;
}

function FinanceCommand({ onTab, overview, admissionsOverview, connected }: {
  onTab: (tab: FinanceTab) => void;
  overview: FinanceOverviewDocument | null;
  admissionsOverview: AdmissionsOverviewDocument | null;
  connected: boolean;
}) {
  const live = overview?.data.attributes;
  const intake = admissionsOverview?.data.attributes;
  const collection = live?.collected_minor ?? (connected ? 0 : 7830000);
  const billed = live?.billed_minor ?? (connected ? 0 : 10000000);
  const collectionRate = billed > 0 ? (collection / billed) * 100 : 0;
  const fallback = <span className="fin-live-unavailable">Not available to this role</span>;
  return (
    <div className="fin-stack">
      <section className="fin-command-kpis">
        {[
          ["Applications", String(intake?.total ?? (connected ? 0 : 92)), intake ? `${intake.decision_ready} require decisions` : connected ? "Admission scope unavailable" : "31 require decisions", "violet", UserRoundPlus],
          ["Current billed", money(live?.billed_minor ?? (connected ? 0 : 10000000)), live ? `${live.invoices} family invoices` : connected ? "Finance scope unavailable" : "1,427 family invoices", "blue", FilePlus2],
          ["Collected", money(collection), `${collectionRate.toFixed(1)}% of visible billing`, "green", HandCoins],
          ["Outstanding", money(live?.open_minor ?? (connected ? 0 : 2170000)), `${live?.overdue_documents ?? (connected ? 0 : 164)} overdue documents`, "amber", FileClock],
        ].map(([label, value, detail, tone, Icon]) => {
          const IconComponent = Icon as typeof UserRoundPlus;
          return <article className="panel" key={String(label)}><span className={String(tone)}><IconComponent size={19} /></span><div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div></article>;
        })}
      </section>

      <section className="fin-command-grid">
        <article className="panel fin-collection-hero">
          <header><div><small>{live ? `${live.role_scope.toUpperCase()} · LIVE ACCOUNT SCOPE` : connected ? "FINANCE SCOPE WITHHELD" : "JULY 2026 REHEARSAL CYCLE"}</small><h2>Family fee collection</h2><p>Derived from posted debits, credits and allocations</p></div><FinanceStatus tone={live ? "green" : connected ? "amber" : "green"}>{collectionRate.toFixed(1)}%</FinanceStatus></header>
          <div className="fin-collection-chart">
            <div className="fin-collection-ring" style={{ "--fin-progress": `${collectionRate}%` } as React.CSSProperties}><span><strong>{money(collection)}</strong><small>collected</small></span></div>
            <div className="fin-collection-breakdown">
              <span><i className="green" /><span><small>Collected payments</small><strong>{money(collection)}</strong></span></span>
              <span><i className="blue" /><span><small>Visible accounts</small><strong>{live?.family_accounts ?? (connected ? 0 : 1192)}</strong></span></span>
              <span><i className="amber" /><span><small>Open balance</small><strong>{money(live?.open_minor ?? (connected ? 0 : 2170000))}</strong></span></span>
              <span><i className="violet" /><span><small>Pending adjustments</small><strong>{live?.pending_adjustments ?? (connected ? 0 : 2)}</strong></span></span>
            </div>
          </div>
          {connected && !live && fallback}
          <button className="fin-card-action" onClick={() => onTab("collections")}>Open collection desk <ArrowRight size={14} /></button>
        </article>

        <article className="panel fin-admission-funnel">
          <header><div><small>2026–27 INTAKE</small><h2>Admission conversion</h2><p>Every stage retains actor and decision evidence</p></div><Sparkles size={19} /></header>
          {[
            ["Applications", intake?.total ?? (connected ? 0 : 92), 100, "violet"],
            ["Review", intake?.status_counts.under_review ?? (connected ? 0 : 28), 74, "blue"],
            ["Interview", intake?.status_counts.interview ?? (connected ? 0 : 18), 57, "cyan"],
            ["Offers", intake?.status_counts.offered ?? (connected ? 0 : 47), 44, "amber"],
            ["Enrolled", intake?.status_counts.enrolled ?? (connected ? 0 : 38), 36, "green"],
          ].map(([label, count, width, tone]) => <div className="fin-funnel-row" key={String(label)}><span><strong>{String(label)}</strong><em>{String(count)}</em></span><i><b className={String(tone)} style={{ width: `${width}%` }} /></i></div>)}
          {connected && !intake && fallback}
          <button className="fin-card-action" onClick={() => onTab("admissions")}>Open admission pipeline <ArrowRight size={14} /></button>
        </article>

        <article className="panel fin-priority-queue">
          <header><div><h2>Governed work queue</h2><p>Financial and admission actions requiring human authority</p></div><button><Filter size={14} /> Filter</button></header>
          {[
            [ClipboardCheck, `${intake?.decision_ready ?? (connected ? 0 : 8)} applications need decision`, intake ? "Documents and interview evidence complete" : connected ? "Admission scope unavailable" : "Documents and interview evidence complete", "Admissions", "violet"],
            [MailCheck, connected ? `${live?.overdue_documents ?? 0} overdue documents` : "5 payment promises due", connected ? "Open the authorized collection scope" : "Family follow-up scheduled today", "Collections", "rose"],
            [HandCoins, `${live?.pending_adjustments ?? (connected ? 0 : 2)} adjustments await approval`, live ? "Maker-checker decision required" : connected ? "Finance scope unavailable" : "Maker-checker decision required", "Adjustments", "amber"],
            [RefreshCcw, connected ? `${live?.family_accounts ?? 0} accounts in role scope` : "3 gateway events need review", connected ? "Provider events stay in the operations scope" : "Provider reference mismatch", "Payments", "blue"],
          ].map(([Icon, title, detail, action, tone]) => {
            const IconComponent = Icon as typeof ClipboardCheck;
            const target = action === "Admissions" ? "admissions" : action === "Adjustments" ? "adjustments" : "collections";
            return <button key={String(title)} onClick={() => onTab(target)}><span className={String(tone)}><IconComponent size={17} /></span><span><strong>{String(title)}</strong><small>{String(detail)}</small></span><FinanceStatus tone={String(tone)}>{String(action)}</FinanceStatus><ChevronRight size={15} /></button>;
          })}
        </article>
      </section>
    </div>
  );
}

function AdmissionsPipeline({ runtime, document, state, onConnect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  document: AdmissionApplicationListDocument | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => Promise<void>;
}) {
  const [applications, setApplications] = useState(() => runtime && !document ? [] : connectedApplications(document));
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState<"All" | ApplicationState>("All");
  const [command, setCommand] = useState(emptyRuntimeState);
  const filtered = applications.filter((item) => {
    const matchesQuery = `${item.name} ${item.id} ${item.guardian} ${item.grade}`.toLowerCase().includes(query.toLowerCase());
    return matchesQuery && (filter === "All" || item.state === filter);
  });
  const countState = (...states: ApplicationState[]) => applications.filter((item) => states.includes(item.state)).length;

  const progress = async (id: string) => {
    const next: Record<ApplicationState, ApplicationState | null> = {
      Submitted: "Under review",
      "Under review": "Interview",
      Interview: "Offered",
      Waitlisted: "Offered",
      Offered: "Accepted",
      Accepted: "Enrolled",
      Enrolled: null,
      Rejected: null,
      Expired: null,
      Withdrawn: null,
    };
    const item = applications.find((row) => row.id === id);
    if (!item || !next[item.state]) return;
    if (!runtime) {
      setApplications((items) => items.map((row) => row.id === id ? { ...row, state: next[row.state] ?? row.state } : row));
      return;
    }
    if (item.state === "Accepted") {
      setCommand({ loading: false, error: "Accepted applications require the connected atomic conversion form with server sequence and target-section references." });
      return;
    }
    if (!("apiId" in item)) return;
    const apiId = item.apiId;
    if (typeof apiId !== "string") return;
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.transitionAdmissionApplication(apiId, {
        status: next[item.state]!.toLowerCase().replaceAll(" ", "_") as "under_review" | "interview" | "offered" | "accepted",
        reason: "Advanced from the connected admission decision workspace.",
        evidence: { surface: "admissions_finance_workspace" },
      });
      await onRefresh();
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to advance the application." });
    }
  };

  return (
    <div className="fin-stack">
      <FinanceRuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void onRefresh()} />
      <section className="fin-admission-kpis">
        {[
          ["Visible intake", String(runtime ? applications.length : 31), runtime ? "Current authorized page" : "9 today", "violet"],
          ["Review ready", String(runtime ? countState("Under review", "Waitlisted") : 18), "Documents complete", "blue"],
          ["Interviews", String(runtime ? countState("Interview") : 12), runtime ? "Current authorized page" : "Next 7 days", "amber"],
          ["Converted", runtime ? String(countState("Enrolled")) : "82%", runtime ? "Current authorized page" : "38 enrollments", "green"],
        ].map(([label, value, detail, tone]) => <article className="panel" key={label}><span className={tone}><UserRoundCheck size={18} /></span><div><small>{label}</small><strong>{value}</strong><em>{detail}</em></div></article>)}
      </section>
      <section className="panel fin-application-register">
        <div className="fin-section-heading">
          <div><small>ADMISSION CAMPAIGN · 2026–27</small><h2>Application decision pipeline</h2><p>Server-numbered intake, exact replay, duplicate checks, evidence and decisions</p></div>
          <button className="button primary" onClick={() => runtime ? setCommand({ loading: false, error: "The connected new-application form requires server sequence, campaign, class and verified guardian-contact inputs." }) : onConnect()}><Plus size={15} /> New application</button>
        </div>
        <div className="fin-register-tools">
          <label><Search size={15} /><input aria-label="Search admission applications" placeholder="Search applicant, guardian or ID" value={query} onChange={(event) => setQuery(event.target.value)} /></label>
          <select aria-label="Filter applications by state" value={filter} onChange={(event) => setFilter(event.target.value as "All" | ApplicationState)}>
            {["All", "Submitted", "Under review", "Interview", "Waitlisted", "Offered", "Accepted", "Enrolled", "Rejected", "Expired", "Withdrawn"].map((state) => <option key={state}>{state}</option>)}
          </select>
        </div>
        <div className="fin-application-head"><span>Applicant</span><span>Evidence</span><span>Score</span><span>State</span><span>Decision</span></div>
        {filtered.length === 0 && <div className="sis-empty"><CircleAlert size={18} /><span><strong>No applications visible</strong><small>{runtime ? "No authorized application matches this campus, session and filter." : "No rehearsal application matches this filter."}</small></span></div>}
        {filtered.map((item) => <div className="fin-application-row" key={item.id}>
          <span><i>{item.name.split(" ").map((part) => part[0]).join("").slice(0, 2)}</i><span><strong>{item.name}</strong><small>{item.grade} · {item.id}</small><em>{item.guardian} · {item.source}</em></span></span>
          <span><FileCheck2 size={14} /> {item.documents}</span>
          <strong>{(item.score / 100).toFixed(1)}%</strong>
          <FinanceStatus tone={item.state === "Enrolled" || item.state === "Accepted" ? "green" : item.state === "Offered" ? "blue" : item.state === "Waitlisted" ? "amber" : "violet"}>{item.state}</FinanceStatus>
          <button disabled={command.loading || ["Enrolled", "Rejected", "Expired", "Withdrawn"].includes(item.state)} onClick={() => void progress(item.id)}>{item.state === "Enrolled" ? <Check size={14} /> : <ArrowRight size={14} />}{item.state === "Accepted" ? "Create enrollment" : item.state === "Enrolled" ? "Converted" : "Advance"}</button>
        </div>)}
        <footer><span><ShieldCheck size={14} /> Accepted conversion atomically creates or reuses the household, then commits student, enrollment and family account once.</span><strong>{filtered.length} visible · {applications.length} {runtime ? "authorized records" : "rehearsal records"}</strong></footer>
      </section>
    </div>
  );
}

function FeePlanComposer({ runtime, document, state, onConnect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  document: FeePlanListDocument | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => Promise<void>;
}) {
  const livePlan = document?.data[0]?.attributes;
  const [published, setPublished] = useState(livePlan?.status === "published");
  const [assigned, setAssigned] = useState(false);
  const [frequency, setFrequency] = useState("monthly");
  const [command, setCommand] = useState(emptyRuntimeState);
  const rehearsalLines = [
    { code: "TUITION", name: "Tuition fee", amount: 1250000, due: "05 Aug 2026", tone: "violet" },
    { code: "TECH", name: "Technology & LMS", amount: 180000, due: "05 Aug 2026", tone: "blue" },
    { code: "ACTIVITY", name: "Activity fund", amount: 120000, due: "10 Aug 2026", tone: "green" },
    { code: "TRANSPORT", name: "Transport · Route R-07", amount: 300000, due: "05 Aug 2026", tone: "amber" },
  ];
  const lines = livePlan?.lines.map((line, index) => ({
    code: line.fee_code,
    name: line.name,
    amount: line.amount_minor,
    due: line.due_on ?? "Policy due date",
    tone: ["violet", "blue", "green", "amber"][index % 4],
  })) ?? (runtime ? [] : rehearsalLines);
  const total = lines.reduce((sum, line) => sum + line.amount, 0);

  const savePlan = async () => {
    if (!runtime) { onConnect(); return; }
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.publishFeePlan({
        operation: livePlan?.status === "draft" ? "publish" : "stage",
        academic_class_id: livePlan?.academic_class_id ?? null,
        name: livePlan?.name ?? "Grade 6 · Standard package",
        code: livePlan?.code ?? `G06-STD-${new Date().getFullYear()}`,
        currency: livePlan?.currency ?? "PKR",
        billing_frequency: (livePlan?.billing_frequency ?? frequency) as "one_time" | "monthly" | "term" | "annual" | "custom",
        version: livePlan?.version ?? 1,
        lines: lines.map((line) => ({ fee_code: line.code, name: line.name, amount_minor: line.amount, due_on: /^\d{4}-\d{2}-\d{2}$/.test(line.due) ? line.due : null })),
      });
      await onRefresh();
      setPublished(true);
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to save the fee plan." });
    }
  };

  return (
    <div className="fin-plan-layout">
      <section className="panel fin-plan-composer">
        <FinanceRuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void onRefresh()} />
        <div className="fin-section-heading"><div><small>GRADE 6 · SESSION 2026–27</small><h2>Versioned fee-plan composer</h2><p>All amounts are stored as integer minor units</p></div><FinanceStatus tone={published ? "green" : "violet"}>{published ? "Published v1" : "Draft v1"}</FinanceStatus></div>
        <div className="fin-form-grid">
          <label><span>Plan name</span><input defaultValue={livePlan?.name ?? "Grade 6 · Standard package"} /></label>
          <label><span>Plan code</span><input defaultValue={livePlan?.code ?? "G06-STD-2026"} /></label>
          <label><span>Currency</span><select defaultValue={livePlan?.currency ?? "PKR"}><option>PKR</option><option>SAR</option><option>USD</option></select></label>
          <label><span>Billing frequency</span><select value={frequency} onChange={(event) => setFrequency(event.target.value)}><option value="monthly">Monthly</option><option value="term">Term</option><option value="annual">Annual</option><option value="custom">Custom</option></select></label>
        </div>
        <div className="fin-plan-lines">
          <header><span>Fee component</span><span>Due</span><span>Amount</span><span /></header>
          {lines.map((line) => <div key={line.code}><span><i className={line.tone}><ReceiptText size={15} /></i><span><strong>{line.name}</strong><small>{line.code} · {frequency}</small></span></span><span>{line.due}</span><strong>{money(line.amount)}</strong><button>•••</button></div>)}
        </div>
        <button className="fin-add-line"><Plus size={14} /> Add fee component</button>
        <footer><span><small>Plan total</small><strong>{money(total)}</strong></span><button className="button primary" disabled={command.loading || (published && Boolean(runtime))} onClick={() => runtime ? void savePlan() : setPublished(true)}><BadgeCheck size={15} /> {published ? "Published with evidence" : runtime && livePlan?.status === "draft" ? "Publish as separate approver" : runtime ? "Stage connected plan" : "Publish rehearsal"}</button></footer>
      </section>
      <aside className="fin-plan-side">
        <article className="panel">
          <div className="fin-section-heading"><div><h2>Publishing controls</h2><p>Required before assignment</p></div><LockKeyhole size={18} /></div>
          {[
            ["Minor-unit money", "No float or rounding drift"],
            ["Version identity", "Published plan is immutable"],
            ["Class & session scope", "No ambiguous fee assignment"],
            ["Maker-checker", "Creator cannot publish"],
            ["Tax profile", "Country-pack calculation seam"],
          ].map(([title, detail]) => <span key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></span>)}
        </article>
        <article className="panel fin-plan-summary">
          <div className="fin-section-heading"><div><h2>Assignment preview</h2><p>After publication</p></div><UsersRound size={18} /></div>
          <span><small>Eligible learners</small><strong>{livePlan?.assignment_count ?? 86}</strong></span>
          <span><small>Projected billing</small><strong>{money(total * 86)}</strong></span>
          <span><small>Sibling rules</small><strong>12 families</strong></span>
          <button disabled={!published || assigned} onClick={() => runtime ? setCommand({ loading: false, error: "Select a connected family account and learner before creating a fee assignment." }) : setAssigned(true)}>
            {assigned ? `${livePlan?.assignment_count ?? 86} assignments staged` : runtime ? "Select account for assignment" : "Assign to eligible learners"} <ChevronRight size={14} />
          </button>
        </article>
      </aside>
    </div>
  );
}

function CollectionDesk({ runtime, document, detail, state, onConnect, onSelect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  document: FamilyAccountListDocument | null;
  detail: FamilyAccountDetailDocument | null;
  state: RuntimeState;
  onConnect: () => void;
  onSelect: (accountId: string) => Promise<void>;
  onRefresh: () => Promise<void>;
}) {
  const initialFamilies = runtime && !document ? [] : connectedFamilies(document);
  const [families, setFamilies] = useState(initialFamilies);
  const [selected, setSelected] = useState(initialFamilies[0]?.id ?? "");
  const [query, setQuery] = useState("");
  const [amount, setAmount] = useState(String((initialFamilies[0]?.balance ?? 350000) / 100));
  const [channel, setChannel] = useState("JazzCash");
  const [lastReceipt, setLastReceipt] = useState<string | null>(null);
  const [sequenceId, setSequenceId] = useState("");
  const [periodKey, setPeriodKey] = useState(`RCP-${new Date().getFullYear()}`);
  const [providerReference, setProviderReference] = useState("");
  const [invoiceSequenceId, setInvoiceSequenceId] = useState("");
  const [invoicePeriodKey, setInvoicePeriodKey] = useState(`INV-${new Date().getFullYear()}`);
  const [invoiceDueOn, setInvoiceDueOn] = useState("");
  const [invoiceDescription, setInvoiceDescription] = useState("Tuition and services");
  const [invoiceAmount, setInvoiceAmount] = useState("0");
  const [command, setCommand] = useState(emptyRuntimeState);
  const visible = families.filter((item) => `${item.family} ${item.students} ${item.id}`.toLowerCase().includes(query.toLowerCase()));
  const account = families.find((item) => item.id === selected) ?? families[0];
  const openDocuments = detail?.data.attributes.documents.filter((item) => item.open_minor > 0) ?? [];

  const collect = async () => {
    if (!account) return;
    const minor = Math.max(0, Math.round(Number(amount) * 100));
    if (!Number.isSafeInteger(minor) || minor <= 0 || minor > account.balance) return;
    if (runtime) {
      if (!("apiId" in account)) return;
      const apiId = account.apiId;
      if (typeof apiId !== "string") return;
      if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(sequenceId)) {
        setCommand({ loading: false, error: "Enter the authorized receipt-number sequence UUID." });
        return;
      }
      const openDocument = detail?.data.attributes.documents.find((item) => item.open_minor > 0);
      setCommand({ loading: true, error: "" });
      try {
        const response = await runtime.client.recordFamilyPayment(apiId, {
          number_sequence_id: sequenceId,
          period_key: periodKey,
          provider: channel.toLowerCase().replaceAll(" ", "_"),
          provider_reference: providerReference || null,
          channel: channel === "Cash desk" ? "cash" : channel === "Bank transfer" ? "bank" : channel === "Stripe" ? "card" : "wallet",
          currency: "PKR",
          amount_minor: minor,
          allocations: openDocument ? [{ finance_document_id: openDocument.id, amount_minor: Math.min(minor, openDocument.open_minor) }] : [],
        }, `family-payment-${crypto.randomUUID()}`) as { data?: { attributes?: { receipt_number?: string } } };
        setLastReceipt(response.data?.attributes?.receipt_number ?? "Server receipt posted");
        await onRefresh();
        setCommand(emptyRuntimeState);
      } catch (cause) {
        setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to post the payment." });
      }
      return;
    }
    setFamilies((items) => items.map((item) => item.id === account.id ? { ...item, paid: item.paid + minor, balance: item.balance - minor, risk: item.balance - minor === 0 ? "Clear" : "Part paid", tone: item.balance - minor === 0 ? "green" : "blue" } : item));
    setLastReceipt(`RCP-2607-${String(983 + (account.balance % 7)).padStart(4, "0")}`);
  };

  const issueInvoice = async () => {
    if (!runtime || !account || !("apiId" in account) || typeof account.apiId !== "string") return;
    const minor = Math.round(Number(invoiceAmount) * 100);
    if (!Number.isSafeInteger(minor) || minor <= 0) {
      setCommand({ loading: false, error: "Enter a positive invoice amount in PKR." });
      return;
    }
    if (!invoiceDueOn) {
      setCommand({ loading: false, error: "Choose the invoice due date." });
      return;
    }
    if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(invoiceSequenceId)) {
      setCommand({ loading: false, error: "Enter the authorized invoice-number sequence UUID." });
      return;
    }
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.postFamilyInvoice(account.apiId, {
        number_sequence_id: invoiceSequenceId,
        period_key: invoicePeriodKey,
        currency: "PKR",
        issued_on: new Date().toISOString().slice(0, 10),
        due_on: invoiceDueOn,
        lines: [{ line_code: "MANUAL", description: invoiceDescription.trim() || "Authorized charge", unit_amount_minor: minor }],
      }, `family-invoice-${crypto.randomUUID()}`);
      await onRefresh();
      setInvoiceAmount("0");
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to post the invoice." });
    }
  };

  return (
    <div className="fin-collection-layout">
      <section className="panel fin-family-register">
        <FinanceRuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void onRefresh()} />
        <div className="fin-section-heading"><div><small>{runtime ? `${document?.meta.total ?? 0} AUTHORIZED FAMILY ACCOUNTS` : "1,192 FAMILY ACCOUNTS"}</small><h2>Family collection register</h2><p>Sibling-aware balances across every enrolled child</p></div><button><Filter size={14} /> Due first</button></div>
        <label className="fin-family-search"><Search size={15} /><input aria-label="Search family accounts" placeholder="Search family, learner or account" value={query} onChange={(event) => setQuery(event.target.value)} /></label>
        <div className="fin-family-head"><span>Family account</span><span>Billed / paid</span><span>Balance</span><span>Risk</span></div>
        {visible.length === 0 && <div className="sis-empty"><CircleAlert size={18} /><span><strong>No family accounts visible</strong><small>{runtime ? "This role has no authorized family account in the selected institution." : "No rehearsal account matches the current search."}</small></span></div>}
        {visible.map((item) => <button className={`fin-family-row ${selected === item.id ? "selected" : ""}`} key={item.id} onClick={() => { setSelected(item.id); setLastReceipt(null); setAmount(String(item.balance / 100)); if (runtime && "apiId" in item && typeof item.apiId === "string") void onSelect(item.apiId); }}>
          <span><i>{item.family.split(" ")[0].slice(0, 2).toUpperCase()}</i><span><strong>{item.family}</strong><small>{item.students} · {item.id}</small></span></span>
          <span><strong>{money(item.billed)}</strong><small>{money(item.paid)} received</small></span>
          <strong>{money(item.balance)}</strong>
          <FinanceStatus tone={item.tone}>{item.risk}</FinanceStatus>
          <ChevronRight size={14} />
        </button>)}
      </section>
      {account && <aside className="panel fin-payment-drawer">
        <div className="fin-payment-account"><span>{account.family.slice(0, 2).toUpperCase()}</span><div><small>{account.id}</small><h2>{account.family}</h2><p>{account.students}</p></div></div>
        <div className="fin-account-balance"><span><small>Open balance</small><strong>{money(account.balance)}</strong></span><FinanceStatus tone={account.balance === 0 ? "green" : "amber"}>{account.balance === 0 ? "Paid" : `${account.invoices} invoices`}</FinanceStatus></div>
        <div className="fin-open-documents">
          <h3>Allocation preview</h3>
          {runtime ? openDocuments.slice(0, 3).map((item) => <span key={item.id}><span><strong>{item.document_number}</strong><small>{item.document_type} · due {item.due_on}</small></span><strong>{money(item.open_minor)}</strong></span>) : <>
            <span><span><strong>INV-2607-1438</strong><small>July tuition · due today</small></span><strong>{money(Math.min(account.balance, 350000))}</strong></span>
            {account.balance > 350000 && <span><span><strong>INV-2606-1291</strong><small>Previous balance</small></span><strong>{money(account.balance - 350000)}</strong></span>}
          </>}
          {runtime && openDocuments.length === 0 && <span><span><strong>No open document</strong><small>Payment can remain unallocated when policy permits.</small></span><strong>—</strong></span>}
        </div>
        <div className="fin-payment-form">
          <label><span>Collection channel</span><select value={channel} onChange={(event) => setChannel(event.target.value)}><option>JazzCash</option><option>Easypaisa</option><option>Bank transfer</option><option>Cash desk</option><option>Stripe</option></select></label>
          <label><span>Amount (PKR)</span><input aria-label="Payment amount in PKR" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} /></label>
          <label><span>Provider reference</span><input value={providerReference} onChange={(event) => setProviderReference(event.target.value)} placeholder="Required by configured provider" /></label>
          {runtime && <><label><span>Receipt sequence UUID</span><input value={sequenceId} onChange={(event) => setSequenceId(event.target.value)} placeholder="Server-authorized sequence" /></label><label><span>Receipt period key</span><input value={periodKey} onChange={(event) => setPeriodKey(event.target.value.toUpperCase())} /></label></>}
        </div>
        <button className="button primary fin-collect-button" disabled={account.balance === 0 || command.loading} onClick={() => void collect()}>{command.loading ? <LoaderCircle className="spin" size={15} /> : <CreditCard size={15} />} Post and allocate payment</button>
        {runtime && <div className="fin-payment-form fin-invoice-form">
          <h3>Post family invoice</h3>
          <label><span>Description</span><input value={invoiceDescription} onChange={(event) => setInvoiceDescription(event.target.value)} /></label>
          <label><span>Amount (PKR)</span><input inputMode="decimal" value={invoiceAmount} onChange={(event) => setInvoiceAmount(event.target.value)} /></label>
          <label><span>Due date</span><input type="date" value={invoiceDueOn} onChange={(event) => setInvoiceDueOn(event.target.value)} /></label>
          <label><span>Invoice sequence UUID</span><input value={invoiceSequenceId} onChange={(event) => setInvoiceSequenceId(event.target.value)} placeholder="Server-authorized sequence" /></label>
          <label><span>Invoice period key</span><input value={invoicePeriodKey} onChange={(event) => setInvoicePeriodKey(event.target.value.toUpperCase())} /></label>
          <button className="button secondary" disabled={command.loading} onClick={() => void issueInvoice()}><FilePlus2 size={15} /> Post invoice</button>
        </div>}
        {lastReceipt && <div className="fin-receipt-success"><CheckCircle2 size={17} /><span><strong>{lastReceipt} posted</strong><small>{channel} identity, allocation and ledger credit staged</small></span></div>}
        <footer><ShieldCheck size={14} /> {runtime ? "Server idempotency, provider identity and open-balance locks govern this payment." : "Rehearsal only; connect Laravel before accepting money."}</footer>
      </aside>}
    </div>
  );
}

function LedgerWorkspace({ detail, runtime, state, onConnect, onRefresh }: {
  detail: FamilyAccountDetailDocument | null;
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => Promise<void>;
}) {
  const ledger = runtime && !detail ? [] : connectedLedger(detail);
  const debit = ledger.reduce((sum, item) => sum + item.debit, 0);
  const credit = ledger.reduce((sum, item) => sum + item.credit, 0);
  return (
    <div className="fin-stack">
      <FinanceRuntimeNotice runtime={runtime} state={state} onConnect={onConnect} onRefresh={() => void onRefresh()} />
      <section className="fin-ledger-kpis">
        {[
          ["Posted debits", money(debit), "Charges + refunds", "violet", ArrowDownLeft],
          ["Posted credits", money(credit), "Payments + concessions", "green", ArrowDownLeft],
          ["Family receivable", money(Math.max(0, debit - credit)), runtime ? "Selected authorized account" : "164 open accounts", "amber", WalletCards],
          ["Visible entries", String(ledger.length), runtime ? "Selected authorized account" : "3 provider reviews", "blue", RefreshCcw],
        ].map(([label, value, detail, tone, Icon]) => {
          const IconComponent = Icon as typeof ArrowDownLeft;
          return <article className="panel" key={String(label)}><span className={String(tone)}><IconComponent size={18} /></span><div><small>{String(label)}</small><strong>{String(value)}</strong><em>{String(detail)}</em></div></article>;
        })}
      </section>
      <section className="panel fin-ledger-register">
        <div className="fin-section-heading"><div><small>IMMUTABLE ACCOUNTING EVIDENCE</small><h2>Family sub-ledger</h2><p>Balances are derived from append-only debit and credit postings</p></div><button><Filter size={14} /> 28 Jul 2026</button></div>
        <div className="fin-ledger-head"><span>Entry</span><span>Family & reference</span><span>Debit</span><span>Credit</span><span>Type</span></div>
        {ledger.map((item) => <div className="fin-ledger-row" key={item.id}><span><strong>{item.id}</strong><small>{item.date} · posted</small></span><span><strong>{item.family}</strong><small>{item.reference}</small></span><strong>{item.debit ? money(item.debit) : "—"}</strong><strong>{item.credit ? money(item.credit) : "—"}</strong><FinanceStatus tone={item.type === "Payment" ? "green" : item.type === "Refund" ? "rose" : item.type === "Concession" ? "blue" : "violet"}>{item.type}</FinanceStatus></div>)}
        <footer><span><LockKeyhole size={14} /> Posted entries cannot be edited or deleted; corrections create reversing evidence.</span><span><strong>Control view</strong><small>{money(debit)} debit · {money(credit)} credit</small></span></footer>
      </section>
      <section className="fin-ledger-proof">
        {[
          [Landmark, "Gateway event identity", "Provider + event ID + payload hash", "28 adapters mapped"],
          [ReceiptText, "Receipt integrity", "One tenant receipt number per payment", "Thermal-ready seam"],
          [BookOpenCheck, "Migration control totals", "Legacy documents, deposits and balances", "3 blocking reviews"],
        ].map(([Icon, title, detail, status]) => {
          const IconComponent = Icon as typeof Landmark;
          return <article className="panel" key={String(title)}><span><IconComponent size={18} /></span><div><strong>{String(title)}</strong><small>{String(detail)}</small></div><FinanceStatus tone="blue">{String(status)}</FinanceStatus></article>;
        })}
      </section>
    </div>
  );
}

function AdjustmentsWorkspace({ runtime, document, state, onConnect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  document: FinanceAdjustmentViewDocument | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => Promise<void>;
}) {
  const [items, setItems] = useState(() => runtime && !document ? [] : connectedAdjustments(document));
  const [command, setCommand] = useState(emptyRuntimeState);
  const decide = async (id: string, nextState: AdjustmentState) => {
    const item = items.find((row) => row.id === id);
    if (!item) return;
    if (!runtime) {
      setItems((rows) => rows.map((row) => row.id === id ? { ...row, state: nextState } : row));
      return;
    }
    if (!("apiId" in item)) return;
    const apiId = item.apiId;
    if (typeof apiId !== "string") return;
    setCommand({ loading: true, error: "" });
    try {
      const decision = nextState.toLowerCase() as "approved" | "rejected";
      if (item.type === "Refund") await runtime.client.decideFinanceRefund(apiId, decision);
      else await runtime.client.decideFeeConcession(apiId, decision);
      await onRefresh();
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to decide the adjustment." });
    }
  };
  return (
    <div className="fin-adjustment-layout">
      <section className="panel fin-adjustment-register">
        <FinanceRuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void onRefresh()} />
        <div className="fin-section-heading"><div><small>FINANCIAL MAKER-CHECKER</small><h2>Concessions & refunds</h2><p>Original charges and payments remain immutable</p></div><FinanceStatus tone="amber">{items.filter((item) => item.state === "Pending").length} pending</FinanceStatus></div>
        <div className="fin-adjustment-head"><span>Request</span><span>Amount</span><span>Requested by</span><span>Decision</span></div>
        {items.map((item) => <div className="fin-adjustment-row" key={item.id}>
          <span><i className={item.type === "Refund" ? "rose" : "blue"}>{item.type === "Refund" ? <RefreshCcw size={15} /> : <HandCoins size={15} />}</i><span><strong>{item.family}</strong><small>{item.detail} · {item.id}</small></span></span>
          <strong>{money(item.amount)}</strong>
          <span>{item.requestedBy}</span>
          {item.state === "Pending" ? <span className="fin-decision-actions"><button disabled={command.loading} onClick={() => void decide(item.id, "Rejected")}>Reject</button><button disabled={command.loading} onClick={() => void decide(item.id, "Approved")}>Approve</button></span> : <FinanceStatus tone={item.state === "Approved" ? "green" : "rose"}>{item.state}</FinanceStatus>}
        </div>)}
        <footer><Workflow size={14} /> Request → separate decision → validating ledger entry → audit and provider outbox.</footer>
      </section>
      <aside className="fin-adjustment-side">
        <article className="panel">
          <div className="fin-section-heading"><div><h2>Control policy</h2><p>Applied to every balance change</p></div><ShieldCheck size={18} /></div>
          {[
            ["No same-actor approval", "Requester cannot decide"],
            ["Refundable balance", "Cannot exceed original payment"],
            ["Open-document limit", "Concession cannot over-credit"],
            ["Immutable correction", "Reversal instead of overwrite"],
            ["Provider completion", "Outbox keeps retry evidence"],
          ].map(([title, detail]) => <span key={title}><CheckCircle2 size={15} /><span><strong>{title}</strong><small>{detail}</small></span></span>)}
        </article>
        <article className="panel fin-adjustment-summary">
          <span><small>Pending value</small><strong>{money(items.filter((item) => item.state === "Pending").reduce((sum, item) => sum + item.amount, 0))}</strong></span>
          <span><small>Approved today</small><strong>{items.filter((item) => item.state === "Approved").length}</strong></span>
          <span><small>Role boundary</small><strong>Finance approver</strong></span>
        </article>
      </aside>
    </div>
  );
}

function FinanceOperationsWorkspace({ runtime, document, state, onConnect, onRefresh }: {
  runtime: ConnectedAdmissionsFinanceRuntime | null;
  document: FinanceOperationViewDocument | null;
  state: RuntimeState;
  onConnect: () => void;
  onRefresh: () => Promise<void>;
}) {
  const live = document?.data.attributes;
  const [receiptState, setReceiptState] = useState<"Not queued" | "Queued" | "Ready">("Not queued");
  const [reminderState, setReminderState] = useState<"Draft" | "Scheduled">("Draft");
  const [closeState, setCloseState] = useState<"Open" | "Close review" | "Closed">(() => {
    const status = live?.accounting_periods[0]?.status;
    return status === "closed" ? "Closed" : status === "close_review" ? "Close review" : "Open";
  });
  const [exportState, setExportState] = useState<"Not queued" | "Queued" | "Ready">("Not queued");
  const [command, setCommand] = useState(emptyRuntimeState);
  const receiptJob = live?.receipt_jobs[0];
  const reminder = live?.reminder_campaigns[0];
  const period = live?.accounting_periods[0];
  const exportJob = live?.export_jobs[0];

  const advanceReceipt = () => runtime
    ? setCommand({ loading: false, error: "Select a posted payment before queuing connected receipt rendering; no rehearsal job was created." })
    : setReceiptState((state) => state === "Not queued" ? "Queued" : "Ready");
  const advanceReminder = () => runtime
    ? setCommand({ loading: false, error: "Open a connected reminder campaign and complete its separate approval inputs; no rehearsal campaign was scheduled." })
    : setReminderState("Scheduled");
  const advanceExport = async () => {
    if (!runtime) { setExportState((current) => current === "Not queued" ? "Queued" : "Ready"); return; }
    setCommand({ loading: true, error: "" });
    try {
      await runtime.client.queueFinanceExport({ export_type: "family_ledger", format: "xlsx", purpose: "Authorized family-ledger operational review", filters: { academic_session_id: runtime.context.academicSessionId } });
      setExportState("Queued");
      await onRefresh();
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to queue the finance export." });
    }
  };
  const advanceClose = async () => {
    if (!runtime) { setCloseState((current) => current === "Open" ? "Close review" : "Closed"); return; }
    const period = live?.accounting_periods[0];
    if (!period) { setCommand({ loading: false, error: "No accounting period is visible in this connected scope." }); return; }
    setCommand({ loading: true, error: "" });
    try {
      if (period.status === "open") await runtime.client.requestFinancePeriodClose(period.id);
      else await runtime.client.decideFinancePeriodClose(period.id, "approved");
      await onRefresh();
      setCloseState(period.status === "open" ? "Close review" : "Closed");
      setCommand(emptyRuntimeState);
    } catch (cause) {
      setCommand({ loading: false, error: cause instanceof Error ? cause.message : "Unable to advance accounting close." });
    }
  };

  return (
    <div className="fin-stack">
      <FinanceRuntimeNotice runtime={runtime} state={{ ...state, loading: state.loading || command.loading, error: command.error || state.error }} onConnect={onConnect} onRefresh={() => void onRefresh()} />
      <section className="panel fin-gateway-panel">
        <div className="fin-section-heading">
          <div><small>PROVIDER BINDING MATRIX</small><h2>Payment gateway adapters</h2><p>Secret references, raw-event verification strategy and replay identity are provider-specific.</p></div>
          <FinanceStatus tone="blue">{live?.gateway_profiles.length ?? 5} profiles</FinanceStatus>
        </div>
        <div className="fin-gateway-grid">
          {(live?.gateway_profiles.map((profile) => [profile.provider, `${profile.mode} verification`, profile.capabilities.join(" · ") || "Capabilities pending", profile.status, profile.status === "enabled" ? "green" : "amber"]) ?? (runtime ? [] : [
            ["JazzCash", "HMAC-SHA256 · PP fields", "Wallet · card · voucher", "Sandbox profile", "green"],
            ["Easypaisa", "Official merchant callback", "Wallet · card · OTC", "Fixture pending", "amber"],
            ["Stripe", "Raw body · Stripe-Signature", "Card · wallet · refund", "Sandbox profile", "green"],
            ["PayPal", "Certificate / verify API", "Wallet · card · refund", "Fixture pending", "amber"],
            ["2Checkout", "Official IPN hash", "Card · wallet · refund", "Fixture pending", "amber"],
          ])).map(([provider, verify, coverage, status, tone]) => (
            <article key={provider}>
              <span><ServerCog size={17} /></span>
              <div><strong>{provider}</strong><small>{verify}</small><em>{coverage}</em></div>
              <FinanceStatus tone={tone}>{status}</FinanceStatus>
            </article>
          ))}
        </div>
        <footer><ShieldCheck size={14} /> No provider secret is stored in the database; profiles retain only secret references and non-secret capability evidence.</footer>
      </section>

      <section className="fin-operations-grid">
        <article className="panel fin-operation-card">
          <header><span className="violet"><ReceiptText size={18} /></span><FinanceStatus tone={receiptState === "Ready" ? "green" : receiptState === "Queued" ? "blue" : "violet"}>{receiptState}</FinanceStatus></header>
          <h2>Receipt evidence</h2>
          <p>PDF and thermal receipts render only from posted payments, with checksum and 24-hour artifact expiry.</p>
          <div><span><small>Job</small><strong>{receiptJob ? String(receiptJob.id) : runtime ? "No job visible" : "RCP-2607-0982"}</strong></span><span><small>Format</small><strong>{receiptJob ? String(receiptJob.format) : runtime ? "—" : "PDF · 80mm"}</strong></span></div>
          <button disabled={receiptState === "Ready"} onClick={advanceReceipt}>{receiptState === "Not queued" ? "Queue receipt" : "Complete renderer rehearsal"} <ChevronRight size={14} /></button>
        </article>

        <article className="panel fin-operation-card">
          <header><span className="blue"><BellRing size={18} /></span><FinanceStatus tone={reminderState === "Scheduled" ? "green" : "amber"}>{reminderState}</FinanceStatus></header>
          <h2>Fee reminders</h2>
          <p>Consent basis, channel preference, quiet hours and maker-checker approval govern every reminder campaign.</p>
          <div><span><small>Campaign</small><strong>{reminder?.name ?? (runtime ? "No campaign visible" : "164 accounts")}</strong></span><span><small>Quiet hours</small><strong>{reminder ? `${reminder.quiet_hours_start ?? "—"}–${reminder.quiet_hours_end ?? "—"}` : runtime ? "—" : "20:00–08:00"}</strong></span></div>
          <button disabled={reminderState === "Scheduled"} onClick={advanceReminder}>{reminderState === "Draft" ? "Approve as separate actor" : "Campaign scheduled"} <ChevronRight size={14} /></button>
        </article>

        <article className="panel fin-operation-card">
          <header><span className="amber"><CalendarCheck2 size={18} /></span><FinanceStatus tone={closeState === "Closed" ? "green" : closeState === "Close review" ? "amber" : "violet"}>{closeState}</FinanceStatus></header>
          <h2>Accounting close</h2>
          <p>Gateway events and outbox must clear before control totals enter a separate close approval.</p>
          <div><span><small>Debit control</small><strong>{period ? money(period.debit_control_minor) : runtime ? "—" : "PKR 10.42M"}</strong></span><span><small>Credit control</small><strong>{period ? money(period.credit_control_minor) : runtime ? "—" : "PKR 8.25M"}</strong></span></div>
          <button disabled={closeState === "Closed" || command.loading} onClick={() => void advanceClose()}>{closeState === "Open" ? "Request period close" : "Approve control totals"} <ChevronRight size={14} /></button>
        </article>

        <article className="panel fin-operation-card">
          <header><span className="green"><FileDown size={18} /></span><FinanceStatus tone={exportState === "Ready" ? "green" : exportState === "Queued" ? "blue" : "violet"}>{exportState}</FinanceStatus></header>
          <h2>Finance exports</h2>
          <p>Purpose-limited CSV, XLSX and PDF jobs retain checksum, requester, filters and automatic expiry.</p>
          <div><span><small>Latest job</small><strong>{exportJob ? String(exportJob.id) : runtime ? "No job visible" : "Family ledger"}</strong></span><span><small>Status</small><strong>{exportJob ? String(exportJob.status) : runtime ? "—" : "24-hour rehearsal"}</strong></span></div>
          <button disabled={exportState === "Ready" || command.loading} onClick={() => void advanceExport()}>{exportState === "Not queued" ? "Queue governed export" : runtime ? "Export queued" : "Complete export rehearsal"} <ChevronRight size={14} /></button>
        </article>
      </section>

      <section className="fin-ledger-proof">
        {[
          [MailCheck, "Consent-aware delivery", "Only hashed destinations enter the reminder queue", "Privacy boundary"],
          [ReceiptText, "Checksummed artifacts", "Receipts and exports have identity and expiry", "Evidence ready"],
          [CalendarCheck2, "Close-period guard", "No unresolved gateway or outbox event", "Maker-checker"],
        ].map(([Icon, title, detail, status]) => {
          const IconComponent = Icon as typeof MailCheck;
          return <article className="panel" key={String(title)}><span><IconComponent size={18} /></span><div><strong>{String(title)}</strong><small>{String(detail)}</small></div><FinanceStatus tone="blue">{String(status)}</FinanceStatus></article>;
        })}
      </section>
    </div>
  );
}

export default function AdmissionsFinanceWorkspace({
  activeModule,
  onOpenDelivery,
}: {
  activeModule: string;
  onOpenDelivery: () => void;
}) {
  const [tab, setTab] = useState<FinanceTab>(tabForModule[activeModule] ?? "command");
  const [runtime, setRuntime] = useState<ConnectedAdmissionsFinanceRuntime | null>(null);
  const [runtimeOpen, setRuntimeOpen] = useState(false);
  const [runtimeState, setRuntimeState] = useState(emptyRuntimeState);
  const [admissionsOverview, setAdmissionsOverview] = useState<AdmissionsOverviewDocument | null>(null);
  const [applicationDocument, setApplicationDocument] = useState<AdmissionApplicationListDocument | null>(null);
  const [financeOverview, setFinanceOverview] = useState<FinanceOverviewDocument | null>(null);
  const [feePlanDocument, setFeePlanDocument] = useState<FeePlanListDocument | null>(null);
  const [familyDocument, setFamilyDocument] = useState<FamilyAccountListDocument | null>(null);
  const [familyDetail, setFamilyDetail] = useState<FamilyAccountDetailDocument | null>(null);
  const [adjustmentDocument, setAdjustmentDocument] = useState<FinanceAdjustmentViewDocument | null>(null);
  const [operationDocument, setOperationDocument] = useState<FinanceOperationViewDocument | null>(null);
  const tabs = useMemo(() => [
    ["command", CircleDollarSign, "Command center"],
    ["admissions", UserRoundPlus, "Admissions"],
    ["plans", ListChecks, "Fee plans"],
    ["collections", CreditCard, "Collections"],
    ["ledger", Landmark, "Family ledger"],
    ["adjustments", HandCoins, "Adjustments"],
    ["operations", ServerCog, "Operations"],
    ["gateways", Cable, "Payment gateways"],
  ] as const, []);

  const loadAll = useCallback(async (activeRuntime = runtime) => {
    if (!activeRuntime) return;
    setRuntimeState({ loading: true, error: "" });
    const results = await Promise.allSettled([
      activeRuntime.client.getAdmissionsOverview(),
      activeRuntime.client.getAdmissionApplications({ perPage: 100 }),
      activeRuntime.client.getFinanceOverview(),
      activeRuntime.client.getFeePlans({ perPage: 100 }),
      activeRuntime.client.getFamilyAccounts({ perPage: 100 }),
      activeRuntime.client.getFinanceAdjustments(),
      activeRuntime.client.getFinanceOperations(),
    ] as const);
    let loaded = 0;
    const accept = <T,>(result: PromiseSettledResult<T>, setter: (value: T) => void) => {
      if (result.status === "fulfilled") { setter(result.value); loaded++; }
    };
    accept(results[0], setAdmissionsOverview);
    accept(results[1], setApplicationDocument);
    accept(results[2], setFinanceOverview);
    accept(results[3], setFeePlanDocument);
    accept(results[4], setFamilyDocument);
    accept(results[5], setAdjustmentDocument);
    accept(results[6], setOperationDocument);
    if (results[4].status === "fulfilled" && results[4].value.data[0]) {
      try {
        const detail = await activeRuntime.client.getFamilyAccount(results[4].value.data[0].id);
        setFamilyDetail(detail);
        loaded++;
      } catch {
        setFamilyDetail(null);
      }
    }
    if (loaded === 0) {
      const cause = results.find((result) => result.status === "rejected");
      const message = cause?.status === "rejected" && cause.reason instanceof Error ? cause.reason.message : "No authorized admissions or finance view could be loaded.";
      setRuntimeState({ loading: false, error: message });
      throw new Error(message);
    }
    const denied = results.filter((result) => result.status === "rejected").length;
    setRuntimeState({ loading: false, error: denied ? `${denied} role-restricted views were withheld; authorized views are connected.` : "" });
  }, [runtime]);

  const acceptRuntime = async (connected: ConnectedAdmissionsFinanceRuntime) => {
    await loadAll(connected);
    setRuntime(connected);
  };
  const refreshAdmissions = async () => {
    if (!runtime) return;
    const [overview, applications] = await Promise.all([runtime.client.getAdmissionsOverview(), runtime.client.getAdmissionApplications({ perPage: 100 })]);
    setAdmissionsOverview(overview); setApplicationDocument(applications);
  };
  const refreshPlans = async () => { if (runtime) setFeePlanDocument(await runtime.client.getFeePlans({ perPage: 100 })); };
  const refreshAccounts = async () => {
    if (!runtime) return;
    const accounts = await runtime.client.getFamilyAccounts({ perPage: 100 });
    setFamilyDocument(accounts);
    const selectedId = familyDetail?.data.id ?? accounts.data[0]?.id;
    if (selectedId) setFamilyDetail(await runtime.client.getFamilyAccount(selectedId));
  };
  const selectAccount = async (accountId: string) => { if (runtime) setFamilyDetail(await runtime.client.getFamilyAccount(accountId)); };
  const refreshAdjustments = async () => { if (runtime) setAdjustmentDocument(await runtime.client.getFinanceAdjustments()); };
  const refreshOperations = async () => { if (runtime) setOperationDocument(await runtime.client.getFinanceOperations()); };

  return (
    <>
      <header className="fin-heading">
        <div><span><Banknote size={22} /></span><div><div className="fin-eyebrow">Phase 5 · governed admissions and finance <i /> Allahabad Campus</div><h1>Admissions, fees & finance</h1><p>Applicant conversion, fee assignments, family collection, immutable ledgers, receipts, reminders, exports and accounting close.</p></div></div>
        <div><FinanceStatus tone={runtime ? "green" : "amber"}>{runtime ? `${financeOverview?.data.attributes.role_scope ?? "Role"} API connected` : "Connected UI ready"}</FinanceStatus><button onClick={() => setRuntimeOpen(true)}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Change operator" : "Connect runtime"}</button><button onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={14} /></button></div>
      </header>
      <nav className="fin-tabs" aria-label="Admissions and finance sections">
        {tabs.map(([id, Icon, label]) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={16} /><span>{label}</span></button>)}
      </nav>
      <section className={`fin-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Ledger-first evidence boundary</strong><small>{runtime ? "Authenticated role-scoped reads and authorized commands are active. PostgreSQL/Valkey acceptance and approved Smart School reconciliation remain separate external gates." : "Visible records are rehearsal data until Laravel is connected. Money uses integer minor units and posted entries never change."}</small></span></section>
      {runtimeState.error && tab === "command" && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeState.error}</span></div>}
      {tab === "command" && <FinanceCommand onTab={setTab} overview={financeOverview} admissionsOverview={admissionsOverview} connected={Boolean(runtime)} />}
      {tab === "admissions" && <AdmissionsPipeline key={applicationDocument ? JSON.stringify(applicationDocument.data.map((row) => [row.id, row.attributes.status])) : runtime ? "connected-empty" : "rehearsal"} runtime={runtime} document={applicationDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onRefresh={refreshAdmissions} />}
      {tab === "plans" && <FeePlanComposer key={feePlanDocument ? JSON.stringify(feePlanDocument.data.map((row) => [row.id, row.attributes.status])) : runtime ? "connected-empty" : "rehearsal"} runtime={runtime} document={feePlanDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onRefresh={refreshPlans} />}
      {tab === "collections" && <CollectionDesk key={familyDocument ? JSON.stringify(familyDocument.data.map((row) => [row.id, row.attributes.open_minor])) : runtime ? "connected-empty" : "rehearsal"} runtime={runtime} document={familyDocument} detail={familyDetail} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onSelect={selectAccount} onRefresh={refreshAccounts} />}
      {tab === "ledger" && <LedgerWorkspace detail={familyDetail} runtime={runtime} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onRefresh={refreshAccounts} />}
      {tab === "adjustments" && <AdjustmentsWorkspace key={adjustmentDocument ? JSON.stringify([...adjustmentDocument.data.attributes.concessions, ...adjustmentDocument.data.attributes.refunds].map((row) => [row.id, row.status])) : runtime ? "connected-empty" : "rehearsal"} runtime={runtime} document={adjustmentDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onRefresh={refreshAdjustments} />}
      {tab === "operations" && <FinanceOperationsWorkspace key={operationDocument ? JSON.stringify(operationDocument.data.attributes.accounting_periods.map((row) => [row.id, row.status])) : runtime ? "connected-empty" : "rehearsal"} runtime={runtime} document={operationDocument} state={runtimeState} onConnect={() => setRuntimeOpen(true)} onRefresh={refreshOperations} />}
      {tab === "gateways" && (runtime ? <MerchantGatewaySettings key={runtime.context.tenantId + ":" + runtime.context.institutionId + ":" + runtime.context.campusId} runtime={runtime} /> : <button className="button primary" onClick={() => setRuntimeOpen(true)}>Connect to manage payment gateways</button>)}
      <FinanceRuntimeModal open={runtimeOpen} onClose={() => setRuntimeOpen(false)} onConnected={acceptRuntime} />
    </>
  );
}
