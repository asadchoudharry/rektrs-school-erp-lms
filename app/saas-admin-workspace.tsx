"use client";

import {
  Activity,
  AlertTriangle,
  ArrowRight,
  BarChart3,
  BellRing,
  Building2,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronRight,
  CircleDollarSign,
  Cloud,
  Database,
  Download,
  ExternalLink,
  FileClock,
  Filter,
  Globe2,
  HardDrive,
  KeyRound,
  LifeBuoy,
  LockKeyhole,
  MoreHorizontal,
  Network,
  PackageCheck,
  Plus,
  RefreshCcw,
  Rocket,
  Search,
  ServerCog,
  Settings2,
  ShieldAlert,
  ShieldCheck,
  SlidersHorizontal,
  Sparkles,
  UsersRound,
  Workflow,
  X,
  type LucideIcon,
} from "lucide-react";
import { useMemo, useState } from "react";
import {
  auditEvents,
  entitlementRows,
  invoiceRows,
  operationsIncidentTimeline,
  operationsQueueLanes,
  operationsRecoveryReceipts,
  operationsRunbookRequests,
  operationsSloWindows,
  platformServices,
  provisioningQueue,
  saasPlans,
  saasTenants,
  complianceAttestationRows,
  securityFindingTimeline,
  securityRetentionDomains,
  securityVendorAssessments,
  type SaasTenant,
  type TenantStatus,
} from "./saas-control-data";

type AdminTab = "overview" | "institutions" | "billing" | "entitlements" | "operations" | "lifecycle" | "identity" | "security";

const adminTabs: Array<{ id: AdminTab; label: string; icon: LucideIcon }> = [
  { id: "overview", label: "Command center", icon: BarChart3 },
  { id: "institutions", label: "Institutions", icon: Building2 },
  { id: "billing", label: "Plans & billing", icon: CircleDollarSign },
  { id: "entitlements", label: "Feature control", icon: SlidersHorizontal },
  { id: "operations", label: "Platform operations", icon: ServerCog },
  { id: "lifecycle", label: "Data lifecycle", icon: Database },
  { id: "identity", label: "Identity & access", icon: KeyRound },
  { id: "security", label: "Security & audit", icon: ShieldCheck },
];

const healthTrend = [48, 61, 58, 72, 69, 77, 74, 86, 82, 88, 92, 90];
const revenueTrend = [46, 52, 57, 55, 64, 69, 73, 78, 76, 84, 91, 96];
const planNames = ["Launch", "Growth", "Scale", "Enterprise"] as const;

function toneClass(value: string) {
  return value.toLowerCase().replaceAll(" ", "-");
}

function AdminStatus({ children, tone }: { children: React.ReactNode; tone?: string }) {
  return <span className={`saas-status status-${toneClass(tone ?? String(children))}`}>{children}</span>;
}

function ControlHeading({
  onQuickAdd,
  onTab,
}: {
  onQuickAdd: () => void;
  onTab: (tab: AdminTab) => void;
}) {
  return (
    <div className="saas-heading">
      <div>
        <div className="saas-eyebrow">
          <span><ShieldCheck size={13} /> Platform owner workspace</span>
          <em>Global scope</em>
        </div>
        <h1>SaaS administration</h1>
        <p>Provision institutions, govern subscriptions and entitlements, protect tenant boundaries, and operate the complete education cloud.</p>
      </div>
      <div className="saas-heading-actions">
        <button className="button secondary" onClick={() => onTab("operations")}>
          <Activity size={16} />
          <span>System status</span>
        </button>
        <button className="button primary" onClick={onQuickAdd}>
          <Plus size={17} />
          <span>New institution</span>
        </button>
      </div>
    </div>
  );
}

function SaasOverview({
  onOpenTenant,
  onTab,
}: {
  onOpenTenant: (tenant: SaasTenant) => void;
  onTab: (tab: AdminTab) => void;
}) {
  const totalLearners = saasTenants.reduce((sum, tenant) => sum + tenant.learners, 0);
  const totalMrr = saasTenants.reduce((sum, tenant) => sum + tenant.mrr, 0);
  const activeTenants = saasTenants.filter((tenant) => tenant.status === "Active").length;

  const kpis = [
    { label: "Institutions", value: "32", detail: `${activeTenants} active · 6 in pipeline`, icon: Building2, tone: "violet", change: "+12.4%" },
    { label: "Monthly recurring revenue", value: `$${(totalMrr / 1000).toFixed(1)}K`, detail: "$124.8K annualized", icon: CircleDollarSign, tone: "green", change: "+8.7%" },
    { label: "Active learners", value: totalLearners.toLocaleString(), detail: "Across 61 campuses", icon: UsersRound, tone: "blue", change: "+6.2%" },
    { label: "Platform availability", value: "99.98%", detail: "30-day rolling SLO", icon: Activity, tone: "cyan", change: "Healthy" },
  ];

  return (
    <div className="saas-tab-stack">
      <section className="saas-kpi-grid">
        {kpis.map((kpi) => {
          const Icon = kpi.icon;
          return (
            <article className={`saas-kpi tone-${kpi.tone}`} key={kpi.label}>
              <div><span><Icon size={19} /></span><em>{kpi.change}</em></div>
              <p>{kpi.label}</p>
              <strong>{kpi.value}</strong>
              <small>{kpi.detail}</small>
            </article>
          );
        })}
      </section>

      <section className="saas-overview-grid">
        <article className="panel saas-revenue-card">
          <div className="panel-heading">
            <div>
              <div className="heading-line"><h2>Growth and revenue</h2><AdminStatus tone="active">Live portfolio</AdminStatus></div>
              <p>Recurring revenue and tenant health · last 12 months</p>
            </div>
            <button className="saas-period-button">12 months <ChevronDown size={14} /></button>
          </div>
          <div className="saas-chart-summary">
            <span><small>Annual recurring revenue</small><strong>$124,800</strong><em>+18.6% YoY</em></span>
            <span><small>Net revenue retention</small><strong>108.4%</strong><em>+2.1 pts</em></span>
            <span><small>Average revenue / tenant</small><strong>$325</strong><em>Monthly</em></span>
          </div>
          <div className="saas-trend-chart" role="img" aria-label="Revenue and tenant health rise across the last twelve months">
            <div className="saas-chart-lines"><i /><i /><i /><i /></div>
            <div className="saas-trend-bars">
              {revenueTrend.map((height, index) => (
                <span key={`${height}-${index}`} style={{ height: `${height}%` }}>
                  <b style={{ height: `${healthTrend[index]}%` }} />
                </span>
              ))}
            </div>
          </div>
          <div className="saas-chart-foot"><span><i className="revenue" />Recurring revenue</span><span><i className="health" />Tenant health</span><em>Aug 2025 — Jul 2026</em></div>
        </article>

        <article className="panel saas-health-card">
          <div className="panel-heading">
            <div><h2>Portfolio health</h2><p>Risk, adoption and renewals</p></div>
            <button className="icon-button" onClick={() => onTab("institutions")}><ArrowRight size={17} /></button>
          </div>
          <div className="saas-health-score">
            <div><strong>94</strong><small>Health score</small></div>
            <span><b>Healthy portfolio</b><small>26 of 32 institutions on track</small></span>
          </div>
          <div className="saas-health-list">
            {[
              ["Healthy", "26 institutions", 81, "green"],
              ["Needs attention", "4 institutions", 13, "amber"],
              ["Onboarding", "2 institutions", 6, "blue"],
            ].map(([label, detail, width, tone]) => (
              <div key={String(label)}>
                <span><strong>{label}</strong><small>{detail}</small></span>
                <i><b className={String(tone)} style={{ width: `${width}%` }} /></i>
              </div>
            ))}
          </div>
          <div className="saas-renewal-callout"><FileClock size={18} /><span><strong>4 renewals in 30 days</strong><small>$8,680 MRR under review</small></span><ChevronRight size={15} /></div>
        </article>
      </section>

      <section className="saas-bottom-grid">
        <article className="panel saas-tenant-watch">
          <div className="panel-heading">
            <div><h2>Institution watchlist</h2><p>Prioritized by onboarding, capacity and commercial risk</p></div>
            <button className="text-button" onClick={() => onTab("institutions")}>View all institutions <ArrowRight size={14} /></button>
          </div>
          <div className="saas-watch-list">
            {saasTenants.filter((tenant) => tenant.status !== "Active" || tenant.usage > 85).slice(0, 4).map((tenant) => (
              <button key={tenant.id} onClick={() => onOpenTenant(tenant)}>
                <span className={`saas-tenant-avatar tenant-${toneClass(tenant.status)}`}>{tenant.shortName}</span>
                <span><strong>{tenant.name}</strong><small>{tenant.plan} · {tenant.country}</small></span>
                <span className="saas-watch-metric"><strong>{tenant.health}</strong><small>health</small></span>
                <AdminStatus>{tenant.status}</AdminStatus>
                <ChevronRight size={15} />
              </button>
            ))}
          </div>
        </article>

        <article className="panel saas-provisioning">
          <div className="panel-heading">
            <div><h2>Provisioning queue</h2><p>Identity, domain, import and policy gates</p></div>
            <AdminStatus tone="onboarding">3 open</AdminStatus>
          </div>
          <div className="saas-provision-list">
            {provisioningQueue.map((item) => (
              <button key={item.title}>
                <span className={`saas-provision-icon ${item.tone}`}><Rocket size={17} /></span>
                <span><strong>{item.title}</strong><small>{item.detail}</small></span>
                <span><em>{item.step}</em><small>{item.status}</small></span>
              </button>
            ))}
          </div>
          <button className="panel-action" onClick={() => onTab("institutions")}>Open onboarding command center <ArrowRight size={15} /></button>
        </article>
      </section>
    </div>
  );
}

function InstitutionsView({
  onOpenTenant,
  onStage,
}: {
  onOpenTenant: (tenant: SaasTenant) => void;
  onStage: (message: string) => void;
}) {
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState<"All" | TenantStatus>("All");
  const [showOnboarding, setShowOnboarding] = useState(false);

  const filtered = useMemo(
    () =>
      saasTenants.filter((tenant) => {
        const matchesQuery = `${tenant.name} ${tenant.id} ${tenant.country} ${tenant.domain}`.toLowerCase().includes(query.toLowerCase());
        const matchesStatus = status === "All" || tenant.status === status;
        return matchesQuery && matchesStatus;
      }),
    [query, status],
  );

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div><h2>Institution portfolio</h2><p>Central registry for every tenant, campus, owner, domain, contract and capacity policy.</p></div>
        <button className="button primary" onClick={() => setShowOnboarding((current) => !current)}>
          {showOnboarding ? <X size={16} /> : <Plus size={16} />}
          {showOnboarding ? "Close setup" : "Add institution"}
        </button>
      </section>

      {showOnboarding && <InstitutionOnboardingCommandCenter onStage={onStage} />}

      <article className="panel saas-tenant-register">
        <div className="saas-register-toolbar">
          <label><Search size={16} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search institution, tenant ID or domain…" /></label>
          <div className="saas-filter-row">
            <Filter size={15} />
            {(["All", "Active", "Trial", "Onboarding", "Attention", "Suspended"] as const).map((option) => (
              <button className={status === option ? "active" : ""} key={option} onClick={() => setStatus(option)}>{option}</button>
            ))}
          </div>
          <button className="button secondary compact"><Download size={15} /> Export</button>
        </div>
        <div className="saas-table-wrap">
          <table className="saas-tenant-table">
            <thead><tr><th>Institution</th><th>Plan</th><th>Capacity</th><th>Health</th><th>Renewal</th><th>Status</th><th /></tr></thead>
            <tbody>
              {filtered.map((tenant) => (
                <tr key={tenant.id}>
                  <td>
                    <button className="saas-table-tenant" onClick={() => onOpenTenant(tenant)}>
                      <span className={`saas-tenant-avatar tenant-${toneClass(tenant.status)}`}>{tenant.shortName}</span>
                      <span><strong>{tenant.name}</strong><small>{tenant.id} · {tenant.country}</small></span>
                    </button>
                  </td>
                  <td><span className="saas-plan-cell"><strong>{tenant.plan}</strong><small>${tenant.mrr.toLocaleString()} MRR</small></span></td>
                  <td><span className="saas-plan-cell"><strong>{tenant.learners.toLocaleString()} learners</strong><small>{tenant.campuses} campuses · {tenant.staff} staff</small></span></td>
                  <td><span className={`saas-health-number ${tenant.health < 85 ? "warning" : ""}`}>{tenant.health}</span><small className="saas-usage-copy">{tenant.usage}% plan use</small></td>
                  <td><span className="saas-plan-cell"><strong>{tenant.renewal}</strong><small>{tenant.lastActivity}</small></span></td>
                  <td><AdminStatus>{tenant.status}</AdminStatus></td>
                  <td><button className="icon-button" aria-label={`Open ${tenant.name}`} onClick={() => onOpenTenant(tenant)}><MoreHorizontal size={17} /></button></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="saas-register-foot"><span>Showing {filtered.length} of 32 institutions</span><div><button disabled>Previous</button><button className="active">1</button><button>2</button><button>3</button><button>Next</button></div></div>
      </article>
    </div>
  );
}

const onboardingSteps = [
  ["Organization", "Tenant, institution and first campus"],
  ["Region & locale", "Data region, currency, language and timezone"],
  ["Commercial contract", "Published plan and entitlement checksum"],
  ["Owner identity", "Hashed invitation, verified account and MFA"],
  ["Academic setup", "Session, programs, classes and section template"],
  ["Import rehearsal", "Mapped rows, exact controls and separate review"],
  ["Launch readiness", "Zero blockers and operational ownership"],
] as const;

function InstitutionOnboardingCommandCenter({ onStage }: { onStage: (message: string) => void }) {
  const [onboardingProgress, setOnboardingProgress] = useState(3);
  const [importState, setImportState] = useState<"Template ready" | "Rehearsal passed" | "Approved">("Template ready");
  const [activationState, setActivationState] = useState<"Building evidence" | "Pending approval" | "Activated">("Building evidence");

  const advanceStep = () => {
    if (onboardingProgress === 5 && importState !== "Approved") {
      onStage("Import rehearsal must pass exact row controls and separate review before its setup step can be locked.");
      return;
    }
    const next = Math.min(7, onboardingProgress + 1);
    setOnboardingProgress(next);
    onStage(`${onboardingSteps[next - 1][0]} evidence locked to its checksum; completed steps cannot be silently replaced.`);
  };

  const advanceImport = () => {
    const next = importState === "Template ready" ? "Rehearsal passed" : "Approved";
    setImportState(next);
    onStage(
      next === "Rehearsal passed"
        ? "Smart School 7.2 import rehearsal matched 248 source and target rows with zero blockers."
        : "A separate reviewer approved the versioned mapping and checksum-locked rehearsal.",
    );
  };

  const advanceActivation = () => {
    if (onboardingProgress < 7) {
      onStage("Activation remains blocked until all seven governed setup steps are complete.");
      return;
    }
    const next = activationState === "Building evidence" ? "Pending approval" : "Activated";
    setActivationState(next);
    onStage(
      next === "Pending approval"
        ? "Activation request staged with the readiness checksum; the requesting actor cannot approve it."
        : "Separate platform approval recorded; tenant, institution and campus activation is now atomic.",
    );
  };

  return (
    <article className="panel onboarding-command-center">
      <div className="panel-heading">
        <div><h2>Institution setup command center</h2><p>Fail-closed provisioning · Smart School migration · independently approved activation</p></div>
        <AdminStatus tone={activationState === "Activated" ? "active" : "onboarding"}>{activationState}</AdminStatus>
      </div>

      <div className="onboarding-summary-strip">
        <span><Rocket size={17} /><small>Seven-step activation contract</small><strong>{onboardingProgress}/7 locked</strong></span>
        <span><Database size={17} /><small>Import evidence</small><strong>{importState}</strong></span>
        <span><ShieldCheck size={17} /><small>Blocking items</small><strong>0 open</strong></span>
        <span><Workflow size={17} /><small>Approval boundary</small><strong>Maker-checker</strong></span>
      </div>

      <div className="onboarding-command-grid">
        <section className="onboarding-step-card">
          <div className="panel-heading"><div><h2>Seven-step activation contract</h2><p>Every completed step is immutable evidence</p></div><strong>{Math.round((onboardingProgress / 7) * 100)}%</strong></div>
          <div className="onboarding-step-list">
            {onboardingSteps.map(([label, detail], index) => {
              const complete = index < onboardingProgress;
              const current = index === onboardingProgress;
              return (
                <div className={complete ? "complete" : current ? "current" : ""} key={label}>
                  <span>{complete ? <Check size={13} /> : index + 1}</span>
                  <p><strong>{label}</strong><small>{detail}</small></p>
                  <em>{complete ? "Locked" : current ? "Next" : "Waiting"}</em>
                </div>
              );
            })}
          </div>
          <button className="panel-action" disabled={onboardingProgress === 7} onClick={advanceStep}>
            {onboardingProgress === 7 ? "All setup evidence locked" : `Record ${onboardingSteps[onboardingProgress][0]}`} <ArrowRight size={15} />
          </button>
        </section>

        <section className="onboarding-side-stack">
          <div className="onboarding-evidence-card">
            <div className="panel-heading"><div><h2>Import template & rehearsal</h2><p>Multi-domain Smart School 7.2 mapping</p></div><PackageCheck size={18} /></div>
            <div className="onboarding-import-route">
              <span><small>Template</small><strong>SS72-ONB-v1</strong><em>Version locked</em></span>
              <ArrowRight size={16} />
              <span><small>Control totals</small><strong>248 = 248</strong><em>0 blockers</em></span>
            </div>
            <div className="onboarding-domain-tags"><span>Sessions</span><span>Classes</span><span>Students</span><span>Fees</span><span>Roles</span></div>
            <button className="panel-action" disabled={importState === "Approved"} onClick={advanceImport}>
              {importState === "Template ready" ? "Run sanitized rehearsal" : importState === "Rehearsal passed" ? "Approve as separate reviewer" : "Import plan approved"}
              <ArrowRight size={15} />
            </button>
          </div>

          <div className="onboarding-evidence-card">
            <div className="panel-heading"><div><h2>Maker-checker activation</h2><p>UI state can never activate a tenant</p></div><LockKeyhole size={18} /></div>
            <div className="onboarding-activation-path">
              {["Onboarding", "Readiness request", "Active"].map((label, index) => (
                <span className={(activationState === "Pending approval" && index < 2) || activationState === "Activated" ? "complete" : index === 0 ? "complete" : ""} key={label}>
                  <i>{index + 1}</i><small>{label}</small>
                </span>
              ))}
            </div>
            <div className="billing-evidence-note warning">
              <AlertTriangle size={16} />
              <span><strong>Source evidence only — runtime activation pending</strong><small>PostgreSQL RLS, verified providers, approved production data and authenticated approvals still gate live activation.</small></span>
            </div>
            <button className="panel-action" disabled={activationState === "Activated"} onClick={advanceActivation}>
              {activationState === "Building evidence" ? "Request activation" : activationState === "Pending approval" ? "Approve as separate actor" : "Tenant activated"}
              <ArrowRight size={15} />
            </button>
          </div>
        </section>
      </div>
    </article>
  );
}

function BillingView({ onStage }: { onStage: (message: string) => void }) {
  const [planStage, setPlanStage] = useState<"Published v12" | "Draft v13" | "Published v13">("Published v12");
  const [subscriptionStage, setSubscriptionStage] = useState<"Current v7" | "Pending approval" | "Scheduled v8">("Current v7");
  const [invoiceStage, setInvoiceStage] = useState<"Open" | "Partially paid" | "Paid">("Open");
  const [reconciliationStage, setReconciliationStage] = useState<"Ready" | "Running" | "Passed">("Ready");

  const advancePlan = () => {
    const next = planStage === "Published v12" ? "Draft v13" : "Published v13";
    setPlanStage(next);
    onStage(
      next === "Draft v13"
        ? "Plan v13 staged with a content checksum. A different platform approver must publish it."
        : "Independent approval recorded; plan v13 is now the published commercial contract.",
    );
  };

  const advanceSubscription = () => {
    const next = subscriptionStage === "Current v7" ? "Pending approval" : "Scheduled v8";
    setSubscriptionStage(next);
    onStage(
      next === "Pending approval"
        ? "Expected-version subscription change created; price, currency and proration evidence are locked."
        : "Separate approval recorded. The change is scheduled at the next billing boundary without mutating prior invoices.",
    );
  };

  const advanceInvoice = () => {
    const next = invoiceStage === "Open" ? "Partially paid" : "Paid";
    setInvoiceStage(next);
    onStage(
      next === "Partially paid"
        ? "Signed gateway settlement accepted once; balanced cash and receivable entries were appended."
        : "Final settlement matched the invoice balance and resolved the dunning case.",
    );
  };

  const runReconciliation = () => {
    setReconciliationStage("Running");
    window.setTimeout(() => setReconciliationStage("Passed"), 280);
    onStage("Sanitized platform billing rehearsal matched row, invoice, ledger and gateway controls with zero blockers.");
  };

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div><h2>Commercial truth center</h2><p>Platform subscriptions stay separate from school fee ledgers, use integer minor units, and require independent approval.</p></div>
        <div><button className="button secondary"><Download size={15} /> Revenue report</button><button className="button primary"><Plus size={16} /> New plan</button></div>
      </section>

      <section className="billing-kpi-grid">
        {[
          { label: "Contract MRR", value: "$10.4K", detail: "6 visible institutions", icon: CircleDollarSign, tone: "green" },
          { label: "Open receivables", value: invoiceStage === "Paid" ? "$1.49K" : "$3.86K", detail: "No school-fee mixing", icon: FileClock, tone: "amber" },
          { label: "Gateway replay", value: "0", detail: "Hashed provider identities", icon: ShieldCheck, tone: "violet" },
          { label: "Billing controls", value: reconciliationStage === "Passed" ? "10 / 10" : "9 / 10", detail: "Production proof pending", icon: Activity, tone: "blue" },
        ].map((item) => {
          const Icon = item.icon;
          return (
            <article className="panel billing-kpi" key={item.label}>
              <span className={item.tone}><Icon size={18} /></span>
              <small>{item.label}</small>
              <strong>{item.value}</strong>
              <em>{item.detail}</em>
            </article>
          );
        })}
      </section>

      <section className="billing-command-grid">
        <article className="panel billing-flow-card">
          <div className="panel-heading">
            <div><h2>Maker-checker plan versions</h2><p>Published pricing and entitlements are immutable</p></div>
            <AdminStatus tone={planStage.includes("Draft") ? "onboarding" : "active"}>{planStage}</AdminStatus>
          </div>
          <div className="billing-contract-row">
            <span>G</span>
            <p><strong>Growth · USD monthly</strong><small>$890.00 · 19 modules · 5,000 learner limit</small></p>
            <em>sha256 evidence</em>
          </div>
          <div className="billing-control-strip">
            <span><strong>Integer</strong><small>minor units</small></span>
            <span><strong>Separate</strong><small>approver</small></span>
            <span><strong>Versioned</strong><small>limits</small></span>
          </div>
          <button className="panel-action" disabled={planStage === "Published v13"} onClick={advancePlan}>
            {planStage === "Published v12" ? "Stage plan v13" : planStage === "Draft v13" ? "Record separate approval" : "Plan v13 published"}
            <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel billing-flow-card">
          <div className="panel-heading">
            <div><h2>Expected-version subscription changes</h2><p>Switches never overwrite commercial history</p></div>
            <AdminStatus tone={subscriptionStage === "Current v7" ? "active" : "onboarding"}>{subscriptionStage}</AdminStatus>
          </div>
          <div className="billing-change-path">
            <span><small>Current</small><strong>Growth</strong><em>v7</em></span>
            <ArrowRight size={18} />
            <span><small>Requested</small><strong>Scale</strong><em>next cycle</em></span>
          </div>
          <div className="billing-evidence-note"><LockKeyhole size={16} /><span><strong>Server-priced change</strong><small>Currency and proration derive from published plan evidence.</small></span></div>
          <button className="panel-action" disabled={subscriptionStage === "Scheduled v8"} onClick={advanceSubscription}>
            {subscriptionStage === "Current v7" ? "Request plan change" : subscriptionStage === "Pending approval" ? "Approve as separate actor" : "Change scheduled"}
            <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel billing-flow-card">
          <div className="panel-heading">
            <div><h2>Immutable invoice & double-entry ledger</h2><p>Invoice lines, tax and settlements reconcile exactly</p></div>
            <AdminStatus tone={invoiceStage === "Paid" ? "active" : "attention"}>{invoiceStage}</AdminStatus>
          </div>
          <div className="billing-money-block">
            <span><small>PLT-202607-9F48A102</small><strong>$2,863.50</strong></span>
            <span><small>Balance</small><strong>{invoiceStage === "Open" ? "$2,863.50" : invoiceStage === "Partially paid" ? "$1,431.75" : "$0.00"}</strong></span>
          </div>
          <div className="billing-ledger-row"><span>Debits</span><i><b style={{ width: "100%" }} /></i><strong>$4,295.25</strong></div>
          <div className="billing-ledger-row"><span>Credits</span><i><b style={{ width: "100%" }} /></i><strong>$4,295.25</strong></div>
          <button className="panel-action" disabled={invoiceStage === "Paid"} onClick={advanceInvoice}>
            {invoiceStage === "Open" ? "Process signed partial payment" : invoiceStage === "Partially paid" ? "Process final settlement" : "Invoice settled"}
            <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel billing-flow-card">
          <div className="panel-heading">
            <div><h2>Signed, replay-safe gateway events</h2><p>Stripe · PayPal · JazzCash · Easypaisa · 2Checkout</p></div>
            <AdminStatus tone="active">0 replay</AdminStatus>
          </div>
          <div className="billing-gateway-list">
            {[
              ["Provider identity", "SHA-256 only", "No raw event ID"],
              ["Signature proof", "Verifier seam", "No client settlement"],
              ["Dunning policy", "3 attempts", "7-day grace"],
            ].map(([label, value, detail]) => (
              <div key={label}><span><strong>{label}</strong><small>{detail}</small></span><em>{value}</em></div>
            ))}
          </div>
          <div className="billing-evidence-note warning"><AlertTriangle size={16} /><span><strong>Source evidence only — provider runtime pending</strong><small>Official sandboxes, secret references and webhook fixtures still gate activation.</small></span></div>
        </article>
      </section>

      <article className="panel billing-reconciliation-card">
        <div className="panel-heading">
          <div><h2>Platform billing reconciliation</h2><p>Sanitized Smart School/Waveor mapping · exact row and money controls</p></div>
          <AdminStatus tone={reconciliationStage === "Passed" ? "active" : "onboarding"}>{reconciliationStage}</AdminStatus>
        </div>
        <div className="billing-reconciliation-body">
          <div><strong>34</strong><small>sanitized rows</small></div>
          <div><strong>10 / 10</strong><small>controls</small></div>
          <div><strong>$4,777.00</strong><small>invoice total</small></div>
          <div><strong>$7,098.75</strong><small>balanced each side</small></div>
          <div><strong>0</strong><small>blockers</small></div>
          <button className="button primary" disabled={reconciliationStage !== "Ready"} onClick={runReconciliation}>
            <RefreshCcw size={15} /> {reconciliationStage === "Ready" ? "Run rehearsal" : reconciliationStage === "Running" ? "Checking…" : "Reconciled"}
          </button>
        </div>
      </article>

      <section className="saas-plan-grid">
        {saasPlans.map((plan) => (
          <article className={`panel saas-plan-card plan-${plan.color}`} key={plan.name}>
            <div className="saas-plan-card-head"><span>{plan.name.slice(0, 1)}</span><AdminStatus tone={plan.color}>{plan.tenants} tenants</AdminStatus></div>
            <h3>{plan.name}</h3><p>{plan.description}</p>
            <div className="saas-plan-price"><strong>{plan.price}</strong><small>{plan.cadence}</small></div>
            <div className="saas-plan-limits">{plan.limits.map((limit) => <span key={limit}><Check size={14} />{limit}</span>)}</div>
            <button>Edit plan and limits <ArrowRight size={14} /></button>
          </article>
        ))}
      </section>

      <section className="saas-billing-grid">
        <article className="panel saas-invoice-card">
          <div className="panel-heading"><div><h2>Recent platform invoices</h2><p>Subscription revenue · not tenant fee collection</p></div><button className="text-button">Open billing ledger</button></div>
          <div className="saas-invoice-list">
            {invoiceRows.map((invoice) => (
              <button key={invoice.invoice}>
                <span className="saas-invoice-icon"><CircleDollarSign size={17} /></span>
                <span><strong>{invoice.tenant}</strong><small>{invoice.invoice} · {invoice.date}</small></span>
                <strong>{invoice.amount}</strong>
                <AdminStatus tone={invoice.status === "Paid" ? "active" : "attention"}>{invoice.status}</AdminStatus>
                <ChevronRight size={15} />
              </button>
            ))}
          </div>
        </article>
        <article className="panel saas-commercial-controls">
          <div className="panel-heading"><div><h2>Commercial controls</h2><p>Policy-driven billing automation</p></div><Settings2 size={18} /></div>
          {[
            ["Trial policy", "21 days · approval to extend", "Active"],
            ["Dunning workflow", "3 reminders · 7-day grace", "Active"],
            ["Tax profiles", "PK · KSA · UAE · UK", "4 packs"],
            ["Revenue recognition", "Monthly and annual schedules", "Configured"],
            ["Payment gateways", "Stripe · PayPal · JazzCash · Easypaisa", "4 connected"],
          ].map(([title, detail, value]) => <button key={title}><span><strong>{title}</strong><small>{detail}</small></span><em>{value}</em><ChevronRight size={15} /></button>)}
        </article>
      </section>
    </div>
  );
}

function EntitlementsView({ onStage }: { onStage: (message: string) => void }) {
  const [entitlements, setEntitlements] = useState<Record<string, Record<string, boolean>>>(() =>
    Object.fromEntries(
      entitlementRows.map((row) => [
        row.id,
        Object.fromEntries(planNames.map((plan) => [plan, row[plan]])),
      ]),
    ),
  );
  const [policyState, setPolicyState] = useState<"Published v6" | "Approval required" | "Published v7">("Published v6");
  const [overrideState, setOverrideState] = useState<"Not requested" | "Pending approval" | "Active · 31 days">("Not requested");
  const [usageQuantity, setUsageQuantity] = useState(64);
  const [rolloutState, setRolloutState] = useState<"Draft" | "Pending approval" | "75% active">("Draft");
  const [killSwitchState, setKillSwitchState] = useState<"Healthy" | "Pending approval" | "Disabled by control">("Healthy");
  const [reconciliationState, setReconciliationState] = useState<"Not run" | "Passed · 13/13">("Not run");

  const toggle = (rowId: string, plan: typeof planNames[number]) => {
    setEntitlements((current) => ({
      ...current,
      [rowId]: { ...current[rowId], [plan]: !current[rowId][plan] },
    }));
    const row = entitlementRows.find((item) => item.id === rowId);
    onStage(`${row?.feature ?? "Feature"} entitlement changed for ${plan}; publish approval is required.`);
  };

  const transitionPolicy = () => {
    const next = policyState === "Published v6" ? "Approval required" : "Published v7";
    setPolicyState(next);
    onStage(next === "Approval required"
      ? "Capability policy v7 staged; a different platform owner must approve publication."
      : "Capability policy v7 published with immutable approval evidence.");
  };

  const transitionOverride = () => {
    const next = overrideState === "Not requested" ? "Pending approval" : "Active · 31 days";
    setOverrideState(next);
    onStage(next === "Pending approval"
      ? "Tenant override requested against entitlement version 6."
      : "Expiring tenant override approved by a separate actor.");
  };

  const transitionRollout = () => {
    const next = rolloutState === "Draft"
      ? "Pending approval"
      : rolloutState === "Pending approval"
        ? "75% active"
        : "Draft";
    setRolloutState(next);
    onStage(`Deterministic rollout is now ${next.toLowerCase()}; subject bucketing remains stable and hashed.`);
  };

  const transitionKillSwitch = () => {
    const next = killSwitchState === "Healthy" ? "Pending approval" : "Disabled by control";
    setKillSwitchState(next);
    onStage(next === "Pending approval"
      ? "Emergency disable requested; dual approval is required before activation."
      : "Emergency control approved; fail-closed denial now takes precedence over every rollout.");
  };

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div><h2>Entitlement decision center</h2><p>Versioned policies, expiring overrides, server-owned quotas and dual-control release decisions from one fail-closed registry.</p></div>
        <div>
          <button className="button secondary" onClick={() => onStage("Published v6 compared with the staged capability policy; pricing remains a separate immutable contract.")}><RefreshCcw size={15} /> Compare policy</button>
          <button className="button primary" onClick={transitionPolicy}><PackageCheck size={16} /> {policyState === "Approval required" ? "Record approval" : "Stage policy v7"}</button>
        </div>
      </section>

      <article className="panel saas-entitlement-card">
        <div className="saas-entitlement-head">
          <span><strong>Versioned plan capability policies</strong><small>{policyState} · pricing and entitlement evidence stay independently versioned</small></span>
          {planNames.map((plan) => <strong key={plan}>{plan}</strong>)}
        </div>
        <div className="saas-entitlement-body">
          {entitlementRows.map((row) => (
            <div className="saas-entitlement-row" key={row.id}>
              <span><strong>{row.feature}</strong><small>{row.module}</small></span>
              {planNames.map((plan) => (
                <button
                  aria-label={`${entitlements[row.id][plan] ? "Disable" : "Enable"} ${row.feature} for ${plan}`}
                  aria-pressed={entitlements[row.id][plan]}
                  className={`saas-switch ${entitlements[row.id][plan] ? "on" : ""}`}
                  key={plan}
                  onClick={() => toggle(row.id, plan)}
                ><i /></button>
              ))}
            </div>
          ))}
        </div>
      </article>

      <section className="saas-operations-grid">
        <article className="panel saas-runbook-card">
          <div className="panel-heading">
            <div><h2>Expiring tenant overrides</h2><p>Expected-version request · separate approval · automatic expiry</p></div>
            <AdminStatus tone={overrideState === "Active · 31 days" ? "active" : "attention"}>{overrideState}</AdminStatus>
          </div>
          {[
            ["Tenant", "Islamia Model Public School"],
            ["Capability", "Analytics & BI"],
            ["Version", "Expected v6 → applied v7"],
            ["Reason", "Approved migration window"],
          ].map(([label, value]) => <button key={label}><span><strong>{label}</strong><small>{value}</small></span><ChevronRight size={15} /></button>)}
          <button className="panel-action" disabled={overrideState === "Active · 31 days"} onClick={transitionOverride}>
            {overrideState === "Not requested" ? "Request 31-day override" : overrideState === "Pending approval" ? "Record separate approval" : "Override active"}
          </button>
        </article>

        <article className="panel saas-commercial-controls">
          <div className="panel-heading"><div><h2>Atomic quota meter</h2><p>Server policy owns the limit; clients only submit replay-safe usage evidence</p></div><Workflow size={18} /></div>
          <div className="entitlement-quota-progress"><span><strong>{usageQuantity} / 100</strong><small>AI requests · July window</small></span><div><i style={{ width: `${usageQuantity}%` }} /></div></div>
          {[
            ["Event identity", "Hashed · replay protected", "Verified"],
            ["Aggregate", `${usageQuantity} accepted events`, usageQuantity <= 100 ? "Within limit" : "Blocked"],
            ["Decision receipt", "Version + reason + checksum", "Auditable"],
          ].map(([title, detail, value]) => <button key={title}><span><strong>{title}</strong><small>{detail}</small></span><em>{value}</em><ChevronRight size={15} /></button>)}
          <button className="panel-action" disabled={usageQuantity >= 100} onClick={() => {
            setUsageQuantity((current) => Math.min(100, current + 9));
            onStage("Replay-safe usage event recorded against the server-owned quota.");
          }}>Record verified usage event</button>
        </article>
      </section>

      <section className="saas-control-grid">
        {[
          { icon: Sparkles, title: "Deterministic rollout cohorts", value: rolloutState, detail: "Stable hash bucket · no direct identity", tone: "violet", action: transitionRollout },
          { icon: ShieldAlert, title: "Dual-control rollout & kill switch", value: killSwitchState, detail: "Disable always wins and expires", tone: "rose", action: transitionKillSwitch },
          { icon: Workflow, title: "Explainable evaluations", value: "7 receipts", detail: "Allowed/denied · reason · version · checksum", tone: "blue", action: () => onStage("Seven sanitized entitlement decisions inspected; no direct subject identity is retained.") },
          { icon: Globe2, title: "Reconciliation", value: reconciliationState, detail: "30 rows · zero production claims", tone: "green", action: () => {
            setReconciliationState("Passed · 13/13");
            onStage("Sanitized entitlement rehearsal passed 30 rows and 13 controls with zero blockers.");
          } },
        ].map((card) => {
          const Icon = card.icon;
          return <article className="panel saas-control-card" key={card.title}><span className={card.tone}><Icon size={19} /></span><p>{card.title}</p><strong>{card.value}</strong><small>{card.detail}</small><button onClick={card.action}>Advance control <ArrowRight size={14} /></button></article>;
        })}
      </section>

      <div className="saas-inline-note"><ShieldCheck size={16} /><span><strong>Source evidence only — runtime enforcement pending</strong><small>PostgreSQL RLS, cache invalidation, concurrent quota consumption and provider-backed evaluation must pass before production enablement.</small></span></div>
    </div>
  );
}

function OperationsView({ onStage }: { onStage: (message: string) => void }) {
  const [healthStamp, setHealthStamp] = useState("Observed 42 sec ago");
  const [incidentState, setIncidentState] = useState<"Monitoring" | "Resolved">("Monitoring");
  const [runbookState, setRunbookState] = useState<"Pending approval" | "Approved for execution">("Pending approval");
  const [restoreState, setRestoreState] = useState<"Evidence ready" | "Verified · source only">("Evidence ready");
  const [reconciliationState, setReconciliationState] = useState<"Not run" | "Passed · 16/16">("Not run");

  const refreshHealth = () => {
    setHealthStamp("Observed just now");
    onStage("Fresh health receipts recorded; service targets and queue thresholds remain server-owned.");
  };

  const resolveIncident = () => {
    setIncidentState("Resolved");
    onStage("Incident advanced from monitoring to resolved with a checksum-locked resolution and postmortem due date.");
  };

  const approveRunbook = () => {
    setRunbookState("Approved for execution");
    onStage("Separate approval recorded. The runbook is authorized but no runtime execution is claimed.");
  };

  const verifyRestore = () => {
    setRestoreState("Verified · source only");
    onStage("Sanitized restore evidence verified with separate actors, exact control totals, RPO and RTO checks.");
  };

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div><h2>Operations control center</h2><p>Tenant-safe service health, error budgets, queues, incidents, controlled runbooks, recovery evidence and immutable audit receipts.</p></div>
        <div>
          <button className="button secondary" onClick={() => onStage("Incident register filtered to open and monitoring events; raw provider payloads remain excluded.")}><BellRing size={15} /> Incident center</button>
          <button className="button primary" onClick={refreshHealth}><RefreshCcw size={16} /> Refresh evidence</button>
        </div>
      </section>

      <section className="saas-ops-kpis">
        {[
          { icon: Activity, label: "SLO posture", value: "4 / 5", detail: "1 fast-burn watch", tone: "green" },
          { icon: Workflow, label: "Queue truth", value: "185", detail: "Oldest 2m 14s", tone: "blue" },
          { icon: AlertTriangle, label: "Open incidents", value: incidentState === "Resolved" ? "0" : "1", detail: incidentState === "Resolved" ? "Postmortem due" : "SEV-2 · monitoring", tone: "violet" },
          { icon: ShieldCheck, label: "Runbook actions", value: "4", detail: `${runbookState}`, tone: "amber" },
          { icon: Cloud, label: "Recovery", value: "Verified", detail: "RPO 4m · RTO 14m", tone: "cyan" },
        ].map((item) => {
          const Icon = item.icon;
          return <article className="panel" key={item.label}><span className={item.tone}><Icon size={18} /></span><small>{item.label}</small><strong>{item.value}</strong><em>{item.detail}</em></article>;
        })}
      </section>

      <section className="saas-operations-grid">
        <article className="panel saas-service-table">
          <div className="panel-heading"><div><h2>Service health</h2><p>Current public and internal components · {healthStamp}</p></div><AdminStatus tone="active">Policy derived</AdminStatus></div>
          <div className="saas-service-head"><span>Service</span><span>Region</span><span>Uptime</span><span>Latency / queue</span><span>Status</span></div>
          {platformServices.map((service) => (
            <button className="saas-service-row" key={service.name} onClick={() => onStage(`${service.name} receipt opened with bounded SLI, window, checksum and region evidence.`)}>
              <span><i className={service.status === "Operational" ? "healthy" : "degraded"} /><strong>{service.name}</strong></span>
              <span>{service.region}</span><span>{service.uptime}</span><span>{service.latency}</span>
              <AdminStatus tone={service.status === "Operational" ? "active" : "attention"}>{service.status}</AdminStatus>
            </button>
          ))}
        </article>

        <article className="panel saas-runbook-card">
          <div className="panel-heading"><div><h2>Operations runbooks</h2><p>Controlled actions with evidence</p></div><LifeBuoy size={18} /></div>
          {[
            [Database, "Tenant restore", "Isolated target · separate verifier"],
            [Network, "Provider recovery", "Signed event replay · bounded scope"],
            [Workflow, "Queue operations", "Dry run · quarantine · rollback"],
            [HardDrive, "Cache projection", "Version check · targeted purge"],
            [AlertTriangle, "Maintenance mode", "Expiry · owner · communication"],
          ].map(([Icon, title, detail]) => {
            const IconComponent = Icon as LucideIcon;
            return <button key={String(title)} onClick={() => onStage(`${String(title)} runbook inspected; allowlist, dry-run and rollback evidence are mandatory.`)}><span><IconComponent size={17} /></span><span><strong>{String(title)}</strong><small>{String(detail)}</small></span><ChevronRight size={15} /></button>;
          })}
        </article>
      </section>

      <section className="operations-evidence-grid">
        <article className="panel operations-slo-card">
          <div className="panel-heading">
            <div><h2>SLI, SLO & error budgets</h2><p>Availability and p95 policies are server-owned; burn rate is derived, never client asserted</p></div>
            <AdminStatus tone="active">99.9% target</AdminStatus>
          </div>
          <div className="operations-slo-head"><span>Service</span><span>SLI / target</span><span>Burn</span><span>Budget</span></div>
          {operationsSloWindows.map((item) => (
            <button className="operations-slo-row" key={item.service} onClick={() => onStage(`${item.service} error-budget receipt opened; direct identities and raw request bodies are not retained.`)}>
              <span><i className={item.tone} /><strong>{item.service}</strong></span>
              <span><strong>{item.sli}</strong><small>{item.target}</small></span>
              <span>{item.burn}</span>
              <span>{item.budget}<ChevronRight size={14} /></span>
            </button>
          ))}
        </article>

        <article className="panel operations-queue-card">
          <div className="panel-heading">
            <div><h2>Queue & worker truth</h2><p>Depth, age, failed jobs and dead letters against named server thresholds</p></div>
            <Workflow size={18} />
          </div>
          {operationsQueueLanes.map((lane) => (
            <button key={lane.queue} onClick={() => onStage(`${lane.queue} worker-set checksum and queue observation opened.`)}>
              <span><strong>{lane.queue}</strong><small>{lane.oldest} oldest · {lane.failed} failed</small></span>
              <span><strong>{lane.depth}</strong><small>queued</small></span>
              <AdminStatus tone={lane.status === "Healthy" ? "active" : "attention"}>{lane.status}</AdminStatus>
            </button>
          ))}
          <div className="operations-queue-foot"><ShieldCheck size={15} /><span>Dead-letter replay always enters the runbook approval boundary.</span></div>
        </article>
      </section>

      <section className="operations-command-grid">
        <article className="panel operations-incident-card">
          <div className="panel-heading">
            <div><h2>Governed incident timeline</h2><p>SEV-2 · Realtime provider latency · no data-integrity impact</p></div>
            <AdminStatus tone={incidentState === "Resolved" ? "active" : "attention"}>{incidentState}</AdminStatus>
          </div>
          <div className="operations-timeline">
            {operationsIncidentTimeline.map((event, index) => (
              <div className={incidentState === "Resolved" || index > 0 ? "complete" : ""} key={`${event.time}-${event.state}`}>
                <span><i className={event.tone} /></span>
                <time>{event.time}</time>
                <p><strong>{event.state} · {event.title}</strong><small>{event.detail}</small></p>
              </div>
            ))}
          </div>
          <button className="panel-action" disabled={incidentState === "Resolved"} onClick={resolveIncident}>
            {incidentState === "Resolved" ? "Resolution evidence recorded" : "Record resolution & postmortem due date"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel operations-action-card">
          <div className="panel-heading">
            <div><h2>Runbook approval queue</h2><p>Allowlisted, purpose-bound, expiring and rollback-ready</p></div>
            <AdminStatus tone={runbookState === "Approved for execution" ? "active" : "onboarding"}>{runbookState}</AdminStatus>
          </div>
          {operationsRunbookRequests.map((item, index) => (
            <button key={item.title} onClick={() => onStage(`${item.title} evidence opened; resource references remain hashed.`)}>
              <span className={item.tone}><ServerCog size={16} /></span>
              <span><strong>{item.title}</strong><small>{item.detail}</small></span>
              <em>{index === 0 ? runbookState : item.state}</em>
            </button>
          ))}
          <button className="panel-action" disabled={runbookState === "Approved for execution"} onClick={approveRunbook}>
            {runbookState === "Approved for execution" ? "Approved — execution worker pending" : "Record separate approval"} <ArrowRight size={15} />
          </button>
        </article>
      </section>

      <section className="operations-recovery-grid">
        <article className="panel operations-recovery-card">
          <div className="panel-heading">
            <div><h2>Recovery & audit evidence</h2><p>Encrypted backup, isolated restore, exact totals and append-only receipt chain</p></div>
            <AdminStatus tone={restoreState === "Evidence ready" ? "onboarding" : "active"}>{restoreState}</AdminStatus>
          </div>
          <div className="operations-receipts">
            {operationsRecoveryReceipts.map((receipt) => (
              <button key={receipt.label} onClick={() => onStage(`${receipt.label} evidence opened; raw secrets and production payloads are excluded.`)}>
                <span><CheckCircle2 size={16} /></span>
                <span><strong>{receipt.label}</strong><small>{receipt.detail}</small></span>
                <em>{receipt.value}</em>
              </button>
            ))}
          </div>
          <button className="panel-action" disabled={restoreState !== "Evidence ready"} onClick={verifyRestore}>
            {restoreState === "Evidence ready" ? "Verify sanitized restore evidence" : "Restore evidence verified"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel operations-control-card">
          <div className="panel-heading"><div><h2>Operational control summary</h2><p>Current source-completion evidence</p></div><ShieldCheck size={18} /></div>
          {[
            ["Forced tenant RLS", "8 operations tables", "Source complete"],
            ["Typed contracts", "Laravel · OpenAPI · TypeScript · Dart", "Aligned"],
            ["Audit linkage", "Health · incident · action · restore", "7 / 7"],
            ["Runtime execution", "PHP · PostgreSQL · Valkey · providers", "Pending"],
          ].map(([title, detail, value]) => <button key={title}><span><strong>{title}</strong><small>{detail}</small></span><em>{value}</em></button>)}
          <button className="panel-action" disabled={reconciliationState !== "Not run"} onClick={() => {
            setReconciliationState("Passed · 16/16");
            onStage("Sanitized platform-operations rehearsal passed 36 rows and 16 controls with zero blockers.");
          }}>{reconciliationState === "Not run" ? "Run sanitized reconciliation" : reconciliationState}<ArrowRight size={15} /></button>
        </article>
      </section>

      <div className="saas-inline-note"><ShieldCheck size={16} /><span><strong>Source evidence only — runtime telemetry pending</strong><small>Real PostgreSQL RLS, OpenTelemetry collectors, queues, provider webhooks, alert delivery, backup restore and incident exercises must pass before production operations are enabled.</small></span></div>
    </div>
  );
}

function DataLifecycleView({ onStage }: { onStage: (message: string) => void }) {
  const [retentionState, setRetentionState] = useState<"Published v4" | "Approval required" | "Published v5">("Published v4");
  const [holdState, setHoldState] = useState<"Active" | "Release pending" | "Released">("Active");
  const [requestState, setRequestState] = useState<"Identity verified" | "Export requested" | "Export approved">("Identity verified");
  const [offboardingState, setOffboardingState] = useState<"Inventory ready" | "Pending approval" | "Approved for suspension">("Inventory ready");
  const [destructionState, setDestructionState] = useState<"Runtime evidence pending" | "Source contract valid">("Runtime evidence pending");
  const [reconciliationState, setReconciliationState] = useState<"Not run" | "Passed · 16/16">("Not run");

  const advanceRetention = () => {
    if (retentionState === "Published v4") {
      setRetentionState("Approval required");
      onStage("Retention policy v5 staged with regional residency and bounded dataset rules; publication requires a different actor.");
      return;
    }
    setRetentionState("Published v5");
    onStage("Retention policy v5 approved separately; prior versions remain immutable and superseded.");
  };

  const advanceHold = () => {
    if (holdState === "Active") {
      setHoldState("Release pending");
      onStage("Legal-hold release staged; erasure and offboarding remain blocked until separate authority records release evidence.");
      return;
    }
    setHoldState("Released");
    onStage("Legal hold released by a different actor with scope and evidence checksum preserved.");
  };

  const advanceRequest = () => {
    if (requestState === "Identity verified") {
      setRequestState("Export requested");
      onStage("Purpose-limited portability export requested with pseudonymous subject identity and a 24-hour expiry.");
      return;
    }
    setRequestState("Export approved");
    onStage("Export approved for a separate generation worker; the interface does not claim an artifact exists.");
  };

  const advanceOffboarding = () => {
    if (offboardingState === "Inventory ready") {
      setOffboardingState("Pending approval");
      onStage("Reversible offboarding requested with final-export, retention, inventory, rollback and key-destruction plans locked.");
      return;
    }
    setOffboardingState("Approved for suspension");
    onStage("Offboarding approved for a separate suspension worker; termination and destruction remain runtime-gated.");
  };

  return (
    <div className="saas-tab-stack">
      <section className="panel lifecycle-hero">
        <div>
          <span className="lifecycle-hero-icon"><Database size={20} /></span>
          <div><small>TENANT DATA GOVERNANCE</small><h2>Data lifecycle & privacy operations</h2><p>Residency, retention, legal holds, rights requests, exports and offboarding remain tenant-scoped, reversible and evidence-led.</p></div>
        </div>
        <AdminStatus tone="active">Fail closed</AdminStatus>
      </section>

      <section className="lifecycle-kpi-grid">
        {[
          { icon: Globe2, label: "Residency coverage", value: "6 regions", detail: "PK · KSA · UAE · EU · UK · US", tone: "blue" },
          { icon: FileClock, label: "Active policy", value: retentionState, detail: "Versioned · maker-checker", tone: "violet" },
          { icon: ShieldAlert, label: "Legal holds", value: holdState === "Released" ? "0 active" : "1 active", detail: "Erasure remains blocked", tone: "amber" },
          { icon: Download, label: "Privacy requests", value: "4 open", detail: "All within due date", tone: "green" },
        ].map((item) => {
          const Icon = item.icon;
          return (
            <article className={`panel lifecycle-kpi tone-${item.tone}`} key={item.label}>
              <span><Icon size={18} /></span>
              <div><small>{item.label}</small><strong>{item.value}</strong><em>{item.detail}</em></div>
            </article>
          );
        })}
      </section>

      <section className="lifecycle-policy-grid">
        <article className="panel lifecycle-policy-card">
          <div className="panel-heading">
            <div><h2>Retention & residency policy</h2><p>Server-owned dataset rules with immutable version evidence</p></div>
            <AdminStatus tone={retentionState === "Approval required" ? "onboarding" : "active"}>{retentionState}</AdminStatus>
          </div>
          <div className="lifecycle-region-row">
            <span><Globe2 size={17} /><span><strong>Pakistan primary region</strong><small>Karachi · approved tenant residency</small></span></span>
            <em>PK</em>
          </div>
          <div className="lifecycle-retention-list">
            {[
              ["Identity & access", "730 days", "Required"],
              ["Academic records", "3,650 days", "Policy"],
              ["Finance evidence", "2,555 days", "Statutory"],
              ["Communications", "365 days", "Minimized"],
            ].map(([label, value, note]) => (
              <button key={label} onClick={() => onStage(`${label} retention rule opened with version and policy checksum.`)}>
                <span><strong>{label}</strong><small>{note}</small></span><em>{value}</em>
              </button>
            ))}
          </div>
          <button className="panel-action" disabled={retentionState === "Published v5"} onClick={advanceRetention}>
            {retentionState === "Published v4" ? "Stage policy v5" : retentionState === "Approval required" ? "Record separate approval" : "Policy v5 active"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel lifecycle-hold-card">
          <div className="panel-heading">
            <div><h2>Legal-hold register</h2><p>Scoped preservation overrides ordinary retention and erasure</p></div>
            <AdminStatus tone={holdState === "Released" ? "active" : "onboarding"}>{holdState}</AdminStatus>
          </div>
          <div className="lifecycle-hold-focus">
            <span><LockKeyhole size={18} /></span>
            <div><small>Safeguarding hold</small><strong>Household record scope</strong><p>Pseudonymous reference · evidence checksum locked</p></div>
          </div>
          {[
            ["Placed", "27 Jul 2026 · Privacy admin"],
            ["Expiry", "Manual review · no silent expiry"],
            ["Blocks", "Erasure · offboarding · key destruction"],
          ].map(([label, value]) => <div className="lifecycle-fact" key={label}><span>{label}</span><strong>{value}</strong></div>)}
          <button className="panel-action" disabled={holdState === "Released"} onClick={advanceHold}>
            {holdState === "Active" ? "Request hold release" : holdState === "Release pending" ? "Record separate release" : "Hold released"} <ArrowRight size={15} />
          </button>
        </article>
      </section>

      <section className="lifecycle-request-grid">
        <article className="panel lifecycle-request-card">
          <div className="panel-heading"><div><h2>Privacy-rights request</h2><p>Verified identity without retaining direct contact data</p></div><AdminStatus tone="active">{requestState}</AdminStatus></div>
          <div className="lifecycle-request-line">
            <span><strong>Portability · GDPR</strong><small>Due 22 Aug 2026 · subject hash only</small></span>
            <em>23 days</em>
          </div>
          <div className="lifecycle-scope-chips"><span>Identity</span><span>Academics</span><span>Finance</span><span>Audit</span></div>
          <div className="lifecycle-request-proof"><ShieldCheck size={16} /><span><strong>Verification evidence accepted</strong><small>Legal basis, jurisdiction and due date locked</small></span></div>
          <button className="panel-action" disabled={requestState === "Export approved"} onClick={advanceRequest}>
            {requestState === "Identity verified" ? "Request scoped export" : requestState === "Export requested" ? "Approve generation" : "Generation worker pending"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel lifecycle-export-card">
          <div className="panel-heading"><div><h2>Purpose-limited exports</h2><p>Separate approval, checksum, expiry and object isolation</p></div><Download size={18} /></div>
          {[
            ["Subject portability", "JSONL · 24h", requestState],
            ["Tenant archive", "ZIP · 48h", "Available"],
            ["Finance evidence", "PDF/A · 12h", "Expired"],
          ].map(([title, detail, state]) => (
            <button key={title} onClick={() => onStage(`${title} export receipt opened; raw object reference remains hashed.`)}>
              <span><PackageCheck size={15} /></span><span><strong>{title}</strong><small>{detail}</small></span><AdminStatus tone={state === "Expired" ? "attention" : "active"}>{state}</AdminStatus>
            </button>
          ))}
          <div className="lifecycle-expiry-note"><FileClock size={15} /> Download links expire automatically; worker receipts must prove deletion.</div>
        </article>
      </section>

      <section className="lifecycle-offboarding-grid">
        <article className="panel lifecycle-offboarding-card">
          <div className="panel-heading"><div><h2>Reversible tenant offboarding</h2><p>Suspension comes before termination or destruction</p></div><AdminStatus tone={offboardingState === "Approved for suspension" ? "active" : "onboarding"}>{offboardingState}</AdminStatus></div>
          <div className="lifecycle-gates">
            {[
              ["Final export", requestState === "Export approved" ? "Approved" : "Gate open", requestState === "Export approved"],
              ["Active legal holds", holdState === "Released" ? "0 blockers" : "1 blocker", holdState === "Released"],
              ["Retention snapshot", "Policy v5", retentionState === "Published v5"],
              ["Rollback plan", "Checksum locked", true],
              ["Key-destruction plan", "Provider pending", true],
            ].map(([label, value, passed]) => (
              <span key={String(label)} className={passed ? "passed" : ""}><i>{passed ? <Check size={12} /> : <FileClock size={12} />}</i><span><strong>{label}</strong><small>{value}</small></span></span>
            ))}
          </div>
          <button className="panel-action" disabled={offboardingState === "Approved for suspension" || holdState !== "Released" || requestState !== "Export approved" || retentionState !== "Published v5"} onClick={advanceOffboarding}>
            {offboardingState === "Inventory ready" ? "Request offboarding" : offboardingState === "Pending approval" ? "Record separate approval" : "Suspension worker pending"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel lifecycle-destruction-card">
          <div className="panel-heading"><div><h2>Cryptographic destruction evidence</h2><p>Provider receipt, exact totals and independent verification</p></div><KeyRound size={18} /></div>
          <div className="lifecycle-destruction-ring"><span><strong>3 / 3</strong><small>source controls</small></span></div>
          {[
            ["Encryption keys", "Expected = destroyed"],
            ["Stored objects", "Exact inventory totals"],
            ["Database records", "Retention exclusions honored"],
          ].map(([label, detail]) => <div className="lifecycle-destruction-line" key={label}><CheckCircle2 size={14} /><span><strong>{label}</strong><small>{detail}</small></span></div>)}
          <button className="panel-action" disabled={destructionState === "Source contract valid"} onClick={() => {
            setDestructionState("Source contract valid");
            onStage("Destruction receipt contract validated; no runtime deletion is claimed without provider attestation and separate verifier.");
          }}>{destructionState}<ArrowRight size={15} /></button>
        </article>
      </section>

      <section className="panel lifecycle-reconciliation">
        <span><ShieldCheck size={18} /></span>
        <div><strong>Lifecycle reconciliation</strong><small>32 rows · 16 tenant, privacy, policy, hold, export, offboarding, destruction and audit controls</small></div>
        <button disabled={reconciliationState !== "Not run"} onClick={() => {
          setReconciliationState("Passed · 16/16");
          onStage("Sanitized tenant data-lifecycle rehearsal passed 32 rows and 16 controls with zero blockers.");
        }}>{reconciliationState === "Not run" ? "Run rehearsal" : reconciliationState}<ArrowRight size={14} /></button>
      </section>

      <div className="saas-inline-note"><ShieldCheck size={16} /><span><strong>Source evidence only — runtime deletion remains locked</strong><small>PostgreSQL RLS, approved regional storage, verified export workers, legal review, KMS/object/database providers and authenticated offboarding approval must pass before any live suspension or destruction.</small></span></div>
    </div>
  );
}

function SecurityView({ onStage }: { onStage: (message: string) => void }) {
  const [policyState, setPolicyState] = useState<"Draft v8" | "Approved v8">("Draft v8");
  const [rightsState, setRightsState] = useState<"Pending review" | "Approved">("Pending review");
  const [keyRotationState, setKeyRotationState] = useState<"Pending approval" | "Approved for execution">("Pending approval");
  const [findingState, setFindingState] = useState<"Open" | "Triaged" | "Mitigated" | "Resolved">("Open");
  const [reconciliationState, setReconciliationState] = useState<"Not run" | "Passed · 18/18">("Not run");

  const approvePolicy = () => {
    setPolicyState("Approved v8");
    onStage("Classification, retention, transfer and minor-safety policy v8 approved by a separate actor; checksums remain immutable.");
  };

  const approveRightsRequest = () => {
    setRightsState("Approved");
    onStage("Pseudonymous privacy-rights request approved after identity, lawful-basis, scope and jurisdiction due-date checks.");
  };

  const approveKeyRotation = () => {
    setKeyRotationState("Approved for execution");
    onStage("Key rotation approved with a separate actor, dry run, rollback evidence and expiry; provider execution is not claimed.");
  };

  const advanceFinding = () => {
    const next = findingState === "Open"
      ? "Triaged"
      : findingState === "Triaged"
        ? "Mitigated"
        : "Resolved";
    setFindingState(next);
    onStage(
      next === "Resolved"
        ? "High-impact finding resolved with immutable evidence and independent verification."
        : `Security finding advanced to ${next.toLowerCase()} through its strict lifecycle.`,
    );
  };

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div><h2>Security, privacy & compliance center</h2><p>Classification, retention, subject rights, encryption, vendor risk, findings and attestations share one tenant-safe evidence boundary.</p></div>
        <div>
          <button className="button secondary" onClick={() => onStage("Purpose-limited evidence export staged without raw subjects, secrets or provider payloads.")}><Download size={15} /> Export evidence</button>
          <button className="button primary" disabled={policyState === "Approved v8"} onClick={approvePolicy}><ShieldCheck size={16} /> {policyState === "Approved v8" ? "Policy approved" : "Approve policy v8"}</button>
        </div>
      </section>

      <section className="saas-ops-kpis">
        {[
          { icon: LockKeyhole, label: "Policy posture", value: policyState, detail: "4 checksum catalogs", tone: "green" },
          { icon: FileClock, label: "Rights requests", value: rightsState === "Approved" ? "0 due" : "1 pending", detail: "Jurisdiction clock", tone: "blue" },
          { icon: KeyRound, label: "Key rotation", value: keyRotationState === "Approved for execution" ? "Approved" : "1 pending", detail: "No plaintext keys", tone: "violet" },
          { icon: ShieldAlert, label: "Open findings", value: findingState === "Resolved" ? "0" : "1", detail: `${findingState} · high`, tone: "amber" },
          { icon: PackageCheck, label: "Attestations", value: "6 / 7", detail: "1 conditional pack", tone: "cyan" },
        ].map((card) => {
          const Icon = card.icon;
          return <article className="panel" key={card.label}><span className={card.tone}><Icon size={18} /></span><small>{card.label}</small><strong>{card.value}</strong><em>{card.detail}</em></article>;
        })}
      </section>

      <section className="operations-evidence-grid">
        <article className="panel operations-slo-card">
          <div className="panel-heading">
            <div><h2>Data classification & retention</h2><p>Versioned purpose, residency, transfer, legal-hold and minor-safety rules</p></div>
            <AdminStatus tone="active">{policyState}</AdminStatus>
          </div>
          <div className="operations-slo-head"><span>Domain</span><span>Class / retention</span><span>Region</span><span>Control</span></div>
          {securityRetentionDomains.map((item) => (
            <button className="operations-slo-row" key={item.domain} onClick={() => onStage(`${item.domain} policy receipt opened; raw data and direct identifiers are excluded.`)}>
              <span><i className="healthy" /><strong>{item.domain}</strong></span>
              <span><strong>{item.classification}</strong><small>{item.retention}</small></span>
              <span>{item.region}</span>
              <span>{item.status}<ChevronRight size={14} /></span>
            </button>
          ))}
        </article>

        <article className="panel operations-action-card">
          <div className="panel-heading"><div><h2>Privacy rights desk</h2><p>Verified subject, scope, lawful basis and jurisdiction clock</p></div><FileClock size={18} /></div>
          {[
            ["Access / export", "2 active · 0 overdue", "Verified", "green"],
            ["Correction", "1 fulfilled this week", "Closed", "blue"],
            ["Deletion / restriction", "Legal hold checked", rightsState, rightsState === "Approved" ? "green" : "amber"],
            ["Objection", "Consent and basis review", "No blockers", "violet"],
          ].map(([title, detail, state, tone]) => (
            <button key={title} onClick={() => onStage(`${title} queue inspected with pseudonymous subject references only.`)}>
              <span className={tone}><ShieldCheck size={16} /></span>
              <span><strong>{title}</strong><small>{detail}</small></span>
              <em>{state}</em>
            </button>
          ))}
          <button className="panel-action" disabled={rightsState === "Approved"} onClick={approveRightsRequest}>
            {rightsState === "Approved" ? "Decision evidence locked" : "Approve verified rights request"} <ArrowRight size={15} />
          </button>
        </article>
      </section>

      <section className="operations-command-grid">
        <article className="panel operations-incident-card">
          <div className="panel-heading">
            <div><h2>Security finding lifecycle</h2><p>Strict open → triaged → mitigated → resolved evidence</p></div>
            <AdminStatus tone={findingState === "Resolved" ? "active" : "attention"}>{findingState}</AdminStatus>
          </div>
          <div className="operations-timeline">
            {securityFindingTimeline.map((event, index) => {
              const activeIndex = ["Open", "Triaged", "Mitigated", "Resolved"].indexOf(findingState);
              return (
                <div className={index <= activeIndex ? "complete" : ""} key={`${event.state}-${event.title}`}>
                  <span><i className={event.tone} /></span>
                  <time>{String(index + 1).padStart(2, "0")}</time>
                  <p><strong>{event.state} · {event.title}</strong><small>{event.detail}</small></p>
                </div>
              );
            })}
          </div>
          <button className="panel-action" disabled={findingState === "Resolved"} onClick={advanceFinding}>
            {findingState === "Resolved" ? "Resolution evidence verified" : `Advance from ${findingState.toLowerCase()}`} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel operations-action-card">
          <div className="panel-heading"><div><h2>Encryption & vendor assurance</h2><p>Hashed key references, provider regions, DPAs and subprocessor evidence</p></div><KeyRound size={18} /></div>
          <button onClick={() => onStage("Key-rotation request opened; only hashed version references, dry run and rollback checksums are retained.")}>
            <span className={keyRotationState === "Approved for execution" ? "green" : "amber"}><KeyRound size={16} /></span>
            <span><strong>Tenant data key rotation</strong><small>Dry run passed · rollback ready · expires 18m</small></span>
            <em>{keyRotationState}</em>
          </button>
          {securityVendorAssessments.slice(0, 3).map((vendor) => (
            <button key={vendor.vendor} onClick={() => onStage(`${vendor.vendor} assessment opened; vendor identity is a pseudonymous reference in tenant evidence.`)}>
              <span className={vendor.risk === "Low" ? "green" : "blue"}><PackageCheck size={16} /></span>
              <span><strong>{vendor.vendor}</strong><small>{vendor.access} · {vendor.region}</small></span>
              <em>{vendor.status}</em>
            </button>
          ))}
          <button className="panel-action" disabled={keyRotationState === "Approved for execution"} onClick={approveKeyRotation}>
            {keyRotationState === "Approved for execution" ? "Rotation approval locked" : "Approve bounded key rotation"} <ArrowRight size={15} />
          </button>
        </article>
      </section>

      <section className="operations-recovery-grid">
        <article className="panel operations-recovery-card">
          <div className="panel-heading"><div><h2>Compliance attestations</h2><p>Framework scope, exact control totals, exceptions and expiry</p></div><PackageCheck size={18} /></div>
          <div className="operations-receipts">
            {complianceAttestationRows.slice(0, 4).map((row) => (
              <button key={row.framework} onClick={() => onStage(`${row.framework} evidence bundle opened; attestation does not replace real external audit acceptance.`)}>
                <span><CheckCircle2 size={16} /></span>
                <span><strong>{row.framework}</strong><small>{row.controls} controls · {row.expires}</small></span>
                <em>{row.status}</em>
              </button>
            ))}
          </div>
        </article>

        <article className="panel operations-control-card">
          <div className="panel-heading"><div><h2>Security control summary</h2><p>Current source-completion evidence</p></div><ShieldCheck size={18} /></div>
          {[
            ["Forced tenant RLS", "9 security and privacy tables", "Source complete"],
            ["Maker-checker", "Policy · privacy · key rotation", "Fail closed"],
            ["Pseudonymous evidence", "Subjects · vendors · assets · keys", "No plaintext"],
            ["Typed contracts", "Laravel · OpenAPI · TypeScript · Dart", "Aligned"],
            ["Runtime assurance", "KMS · scanners · external audit · RLS", "Pending"],
          ].map(([title, detail, value]) => <button key={title}><span><strong>{title}</strong><small>{detail}</small></span><em>{value}</em></button>)}
          <button className="panel-action" disabled={reconciliationState !== "Not run"} onClick={() => {
            setReconciliationState("Passed · 18/18");
            onStage("Sanitized security rehearsal passed 44 rows and 18 controls with zero blockers.");
          }}>{reconciliationState === "Not run" ? "Run sanitized reconciliation" : reconciliationState}<ArrowRight size={15} /></button>
        </article>
      </section>

      <article className="panel saas-audit-card">
        <div className="panel-heading"><div><h2>Immutable security audit stream</h2><p>Latest platform-level policy and administrative events</p></div><button className="text-button" onClick={() => onStage("Audit explorer opened with tenant, purpose and retention filters.")}>Open audit explorer</button></div>
        <div className="saas-audit-list">
          {auditEvents.slice(0, 4).map((event) => (
            <button key={`${event.time}-${event.action}`} onClick={() => onStage(`${event.action} receipt opened; before/after checksums remain append-only.`)}>
              <span className={`saas-audit-icon ${event.risk === "Blocked" ? "blocked" : event.risk === "Pending approval" ? "pending" : ""}`}><ShieldCheck size={16} /></span>
              <span><strong>{event.action}</strong><small>{event.actor} · {event.target}</small></span>
              <span><AdminStatus tone={event.risk === "Blocked" ? "attention" : event.risk === "Pending approval" ? "onboarding" : "active"}>{event.risk}</AdminStatus><small>{event.time}</small></span>
            </button>
          ))}
        </div>
      </article>

      <div className="saas-inline-note"><ShieldCheck size={16} /><span><strong>Source evidence only — runtime security acceptance pending</strong><small>PostgreSQL RLS, KMS/HSM rotation, malware scanners, external assessors, legal review, provider evidence and approved production-data reconciliation must pass before production compliance is claimed.</small></span></div>
    </div>
  );
}

function IdentityAccessView({ onStage }: { onStage: (message: string) => void }) {
  const [inviteState, setInviteState] = useState<"Draft" | "Pending MFA" | "Active">("Draft");
  const [roleVersion, setRoleVersion] = useState(4);
  const [domainState, setDomainState] = useState<"Pending DNS" | "Verified">("Pending DNS");
  const [supportState, setSupportState] = useState<"Awaiting approval" | "Active" | "Revoked">("Awaiting approval");

  const activateInvite = () => {
    const next = inviteState === "Draft" ? "Pending MFA" : "Active";
    setInviteState(next);
    onStage(
      next === "Pending MFA"
        ? "Invitation accepted. Privileged membership remains locked until MFA verification."
        : "MFA evidence verified; the invited tenant administrator is now active.",
    );
  };

  const publishRole = () => {
    setRoleVersion((current) => current + 1);
    onStage("Scoped role update recorded with optimistic version evidence; wildcard authority remains blocked.");
  };

  const verifyDomain = () => {
    setDomainState("Verified");
    onStage("DNS ownership evidence verified; certificate issuance may proceed without storing the plaintext token.");
  };

  const transitionSupport = () => {
    const next = supportState === "Awaiting approval" ? "Active" : "Revoked";
    setSupportState(next);
    onStage(
      next === "Active"
        ? "Separate platform approval recorded. Support access is purpose-limited and expires after 30 minutes."
        : "Support token revoked immediately; later tenant requests require fresh approval evidence.",
    );
  };

  return (
    <div className="saas-tab-stack">
      <section className="saas-section-heading">
        <div>
          <h2>Identity & privileged access</h2>
          <p>Invitation, MFA, role, domain and support-session truth stays tenant-scoped, expiring and independently auditable.</p>
        </div>
        <div>
          <button className="button secondary"><Download size={15} /> Access evidence</button>
          <button className="button primary" onClick={publishRole}><ShieldCheck size={16} /> Policy review</button>
        </div>
      </section>

      <section className="identity-kpi-grid">
        {[
          { icon: UsersRound, label: "Active memberships", value: "1,284", detail: "0 cross-tenant grants", tone: "blue" },
          { icon: KeyRound, label: "Privileged MFA", value: "100%", detail: "TOTP or WebAuthn", tone: "violet" },
          { icon: Globe2, label: "Verified domains", value: "31 / 32", detail: "One DNS check open", tone: "green" },
          { icon: LifeBuoy, label: "Support access", value: supportState === "Active" ? "1 active" : "0 active", detail: "30-minute maximum", tone: "amber" },
        ].map((item) => {
          const Icon = item.icon;
          return (
            <article className="panel identity-kpi" key={item.label}>
              <span className={item.tone}><Icon size={18} /></span>
              <small>{item.label}</small>
              <strong>{item.value}</strong>
              <em>{item.detail}</em>
            </article>
          );
        })}
      </section>

      <section className="identity-command-grid">
        <article className="panel identity-lifecycle-card">
          <div className="panel-heading">
            <div><h2>Privileged onboarding</h2><p>Recipient and tokens are retained only as hashes</p></div>
            <AdminStatus tone={inviteState === "Active" ? "active" : "onboarding"}>{inviteState}</AdminStatus>
          </div>
          <div className="identity-person">
            <span className="saas-tenant-avatar tenant-onboarding">SK</span>
            <span><strong>School administrator invitation</strong><small>Tenant Admin · 18 scoped permissions · expires in 42h</small></span>
          </div>
          <div className="identity-steps">
            {[
              { step: "1", title: "Invitation evidence", detail: "Email + token hashes", done: true },
              { step: "2", title: "Identity acceptance", detail: "Verified email match", done: inviteState !== "Draft" },
              { step: "3", title: "MFA activation", detail: "One-time recovery set", done: inviteState === "Active" },
            ].map(({ step, title, detail, done }) => (
              <div className={done ? "done" : ""} key={title}>
                <span>{done ? <Check size={14} /> : step}</span>
                <p><strong>{title}</strong><small>{detail}</small></p>
              </div>
            ))}
          </div>
          <button className="panel-action" disabled={inviteState === "Active"} onClick={activateInvite}>
            {inviteState === "Draft" ? "Accept invitation safely" : inviteState === "Pending MFA" ? "Verify MFA evidence" : "Membership active"}
            <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel identity-role-card">
          <div className="panel-heading">
            <div><h2>Scoped role registry</h2><p>Optimistic versions and append-only assignments</p></div>
            <AdminStatus tone="active">v{roleVersion}</AdminStatus>
          </div>
          {[
            ["Tenant owner", "Protected system role", "MFA · maker-checker"],
            ["Finance administrator", "14 scoped permissions", "MFA · no wildcard"],
            ["Academic coordinator", "11 scoped permissions", "Standard"],
            ["Teacher", "8 classroom permissions", "Standard"],
          ].map(([role, detail, policy]) => (
            <button className="identity-role-row" key={role}>
              <span><strong>{role}</strong><small>{detail}</small></span>
              <em>{policy}</em>
              <ChevronRight size={15} />
            </button>
          ))}
          <button className="panel-action" onClick={publishRole}>Publish next role version <ArrowRight size={15} /></button>
        </article>
      </section>

      <section className="identity-command-grid lower">
        <article className="panel identity-domain-card">
          <div className="panel-heading">
            <div><h2>Domain ownership</h2><p>DNS TXT evidence and certificate handoff</p></div>
            <AdminStatus tone={domainState === "Verified" ? "active" : "onboarding"}>{domainState}</AdminStatus>
          </div>
          <div className="identity-domain-row">
            <span><Globe2 size={18} /></span>
            <p><strong>portal.greenvalley.edu.pk</strong><small>TXT token disclosed once · evidence expires in 19h</small></p>
            <em>{domainState === "Verified" ? "Certificate pending" : "Ownership pending"}</em>
          </div>
          <button className="panel-action" disabled={domainState === "Verified"} onClick={verifyDomain}>
            {domainState === "Verified" ? "DNS evidence verified" : "Verify DNS evidence"} <ArrowRight size={15} />
          </button>
        </article>

        <article className="panel identity-support-card">
          <div className="panel-heading">
            <div><h2>Tenant-approved support</h2><p>No standing impersonation or global bypass</p></div>
            <AdminStatus tone={supportState === "Active" ? "active" : supportState === "Revoked" ? "attention" : "onboarding"}>{supportState}</AdminStatus>
          </div>
          <div className="identity-support-scope">
            <span><LifeBuoy size={18} /></span>
            <p><strong>Provider diagnosis · Green Valley</strong><small>Read + write · tenant approved · separate platform checker</small></p>
          </div>
          <div className="identity-session-policy">
            <span><strong>15 min</strong><small>approval window</small></span>
            <span><strong>30 min</strong><small>session expiry</small></span>
            <span><strong>0</strong><small>standing tokens</small></span>
          </div>
          <button className="panel-action" disabled={supportState === "Revoked"} onClick={transitionSupport}>
            {supportState === "Awaiting approval" ? "Record separate approval" : supportState === "Active" ? "Revoke support token" : "Session revoked"}
            <ArrowRight size={15} />
          </button>
        </article>
      </section>
    </div>
  );
}

function TenantDrawer({
  tenant,
  onClose,
  onStage,
}: {
  tenant: SaasTenant | null;
  onClose: () => void;
  onStage: (message: string) => void;
}) {
  if (!tenant) return null;
  return (
    <div className="saas-drawer-layer" role="dialog" aria-modal="true" aria-label={`${tenant.name} controls`}>
      <button className="saas-drawer-backdrop" onClick={onClose} aria-label="Close institution controls" />
      <aside className="saas-drawer">
        <div className="saas-drawer-head">
          <div><span className={`saas-tenant-avatar tenant-${toneClass(tenant.status)}`}>{tenant.shortName}</span><span><strong>{tenant.name}</strong><small>{tenant.id} · {tenant.country}</small></span></div>
          <button className="icon-button" onClick={onClose}><X size={18} /></button>
        </div>
        <div className="saas-drawer-status"><AdminStatus>{tenant.status}</AdminStatus><span>Health <strong>{tenant.health}/100</strong></span><span>{tenant.plan} plan</span></div>
        <section className="saas-drawer-section">
          <div className="panel-heading"><div><h2>Institution controls</h2><p>Global tenant context</p></div></div>
          {[
            ["Owner", `${tenant.owner} · ${tenant.ownerEmail}`],
            ["Primary domain", tenant.domain],
            ["Data residency", tenant.dataRegion],
            ["Renewal", tenant.renewal],
            ["Last activity", tenant.lastActivity],
          ].map(([label, value]) => <button key={label}><span><small>{label}</small><strong>{value}</strong></span><ChevronRight size={15} /></button>)}
        </section>
        <section className="saas-drawer-section">
          <div className="panel-heading"><div><h2>Capacity & entitlements</h2><p>{tenant.enabledModules} enabled modules</p></div></div>
          {[
            ["Learner capacity", tenant.usage],
            ["Storage allocation", tenant.storage],
          ].map(([label, value]) => <div className="saas-capacity-row" key={String(label)}><span><strong>{label}</strong><em>{value}%</em></span><i><b style={{ width: `${value}%` }} /></i></div>)}
          <div className="saas-drawer-numbers"><span><strong>{tenant.campuses}</strong><small>Campuses</small></span><span><strong>{tenant.learners.toLocaleString()}</strong><small>Learners</small></span><span><strong>{tenant.staff}</strong><small>Staff</small></span></div>
        </section>
        <section className="saas-drawer-actions">
          <button onClick={() => onStage(`Tenant-admin deep link prepared for ${tenant.name}.`)}><ExternalLink size={16} /><span><strong>Open tenant admin</strong><small>Keep current tenant boundary</small></span><ChevronRight size={15} /></button>
          <button onClick={() => onStage(`Support session requested for ${tenant.name}; tenant approval and MFA are required.`)}><LifeBuoy size={16} /><span><strong>Request support session</strong><small>Time-bound and audited</small></span><ChevronRight size={15} /></button>
          <button onClick={() => onStage(`Subscription change staged for ${tenant.name}; platform finance approval is required.`)}><CircleDollarSign size={16} /><span><strong>Manage subscription</strong><small>Plan, limits and billing</small></span><ChevronRight size={15} /></button>
          <button onClick={() => onStage(`Security review opened for ${tenant.name}.`)}><ShieldAlert size={16} /><span><strong>Security review</strong><small>Sessions, access and audit</small></span><ChevronRight size={15} /></button>
        </section>
      </aside>
    </div>
  );
}

export default function SaasAdminWorkspace({ onQuickAdd }: { onQuickAdd: () => void }) {
  const [tab, setTab] = useState<AdminTab>("overview");
  const [selectedTenant, setSelectedTenant] = useState<SaasTenant | null>(null);
  const [stagedAction, setStagedAction] = useState("");

  const openTenant = (tenant: SaasTenant) => {
    setSelectedTenant(tenant);
  };

  return (
    <>
      <ControlHeading onQuickAdd={onQuickAdd} onTab={setTab} />

      <section className="saas-control-bar" aria-label="SaaS administration sections">
        {adminTabs.map((item) => {
          const Icon = item.icon;
          return <button className={tab === item.id ? "active" : ""} key={item.id} onClick={() => setTab(item.id)}><Icon size={16} /><span>{item.label}</span></button>;
        })}
      </section>

      <section className="saas-mode-banner">
        <span><LockKeyhole size={16} /></span>
        <div><strong>Protected platform-owner context</strong><small>Tenant support entry, billing changes, exports and policy releases require explicit authority and immutable audit evidence.</small></div>
        <AdminStatus tone="active">Global controls</AdminStatus>
      </section>

      {stagedAction && (
        <div className="saas-action-notice" role="status">
          <CheckCircle2 size={17} />
          <span><strong>Action staged safely</strong><small>{stagedAction}</small></span>
          <button className="icon-button" onClick={() => setStagedAction("")}><X size={16} /></button>
        </div>
      )}

      {tab === "overview" && <SaasOverview onOpenTenant={openTenant} onTab={setTab} />}
      {tab === "institutions" && <InstitutionsView onOpenTenant={openTenant} onStage={setStagedAction} />}
      {tab === "billing" && <BillingView onStage={setStagedAction} />}
      {tab === "entitlements" && <EntitlementsView onStage={setStagedAction} />}
      {tab === "operations" && <OperationsView onStage={setStagedAction} />}
      {tab === "lifecycle" && <DataLifecycleView onStage={setStagedAction} />}
      {tab === "identity" && <IdentityAccessView onStage={setStagedAction} />}
      {tab === "security" && <SecurityView onStage={setStagedAction} />}

      <TenantDrawer tenant={selectedTenant} onClose={() => setSelectedTenant(null)} onStage={setStagedAction} />
    </>
  );
}
