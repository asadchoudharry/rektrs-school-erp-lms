export type TenantStatus = "Active" | "Trial" | "Onboarding" | "Attention" | "Suspended";

export type SaasTenant = {
  id: string;
  name: string;
  shortName: string;
  country: string;
  region: string;
  plan: string;
  status: TenantStatus;
  campuses: number;
  learners: number;
  staff: number;
  mrr: number;
  usage: number;
  storage: number;
  domain: string;
  renewal: string;
  health: number;
  owner: string;
  ownerEmail: string;
  dataRegion: string;
  lastActivity: string;
  enabledModules: number;
};

export const saasTenants: SaasTenant[] = [
  {
    id: "TEN-1001",
    name: "Islamia Model Public School",
    shortName: "IM",
    country: "Pakistan",
    region: "South Punjab",
    plan: "Growth",
    status: "Active",
    campuses: 3,
    learners: 1548,
    staff: 128,
    mrr: 890,
    usage: 72,
    storage: 64,
    domain: "portal.islamiamodel.edu.pk",
    renewal: "12 Aug 2026",
    health: 98,
    owner: "School Director",
    ownerEmail: "director@islamiamodel.edu.pk",
    dataRegion: "Karachi · PK",
    lastActivity: "2 minutes ago",
    enabledModules: 19,
  },
  {
    id: "TEN-1002",
    name: "Bright Future Education Network",
    shortName: "BF",
    country: "Pakistan",
    region: "Punjab",
    plan: "Scale",
    status: "Active",
    campuses: 11,
    learners: 10840,
    staff: 694,
    mrr: 3840,
    usage: 81,
    storage: 76,
    domain: "learn.brightfuture.edu.pk",
    renewal: "01 Sep 2026",
    health: 96,
    owner: "Network Administrator",
    ownerEmail: "admin@brightfuture.edu.pk",
    dataRegion: "Karachi · PK",
    lastActivity: "Just now",
    enabledModules: 23,
  },
  {
    id: "TEN-1003",
    name: "Green Valley Academy",
    shortName: "GV",
    country: "Pakistan",
    region: "Islamabad",
    plan: "Launch",
    status: "Onboarding",
    campuses: 1,
    learners: 0,
    staff: 24,
    mrr: 290,
    usage: 12,
    storage: 4,
    domain: "greenvalley.school.app",
    renewal: "18 Aug 2026",
    health: 84,
    owner: "Founding Principal",
    ownerEmail: "principal@greenvalley.edu.pk",
    dataRegion: "Karachi · PK",
    lastActivity: "18 minutes ago",
    enabledModules: 12,
  },
  {
    id: "TEN-1004",
    name: "Al Noor International School",
    shortName: "AN",
    country: "Saudi Arabia",
    region: "Eastern Province",
    plan: "Scale",
    status: "Active",
    campuses: 4,
    learners: 4920,
    staff: 316,
    mrr: 2460,
    usage: 68,
    storage: 58,
    domain: "campus.alnoor.edu.sa",
    renewal: "23 Sep 2026",
    health: 99,
    owner: "Group IT Director",
    ownerEmail: "it@alnoor.edu.sa",
    dataRegion: "Riyadh · KSA",
    lastActivity: "4 minutes ago",
    enabledModules: 22,
  },
  {
    id: "TEN-1005",
    name: "Northbridge College",
    shortName: "NC",
    country: "United Kingdom",
    region: "Manchester",
    plan: "Growth",
    status: "Attention",
    campuses: 2,
    learners: 2180,
    staff: 172,
    mrr: 1490,
    usage: 91,
    storage: 93,
    domain: "hub.northbridge.ac.uk",
    renewal: "04 Aug 2026",
    health: 76,
    owner: "College Registrar",
    ownerEmail: "registrar@northbridge.ac.uk",
    dataRegion: "London · UK",
    lastActivity: "7 minutes ago",
    enabledModules: 17,
  },
  {
    id: "TEN-1006",
    name: "SkillSpring Corporate Learning",
    shortName: "SS",
    country: "United Arab Emirates",
    region: "Dubai",
    plan: "Enterprise",
    status: "Trial",
    campuses: 1,
    learners: 860,
    staff: 38,
    mrr: 0,
    usage: 37,
    storage: 22,
    domain: "academy.skillspring.ae",
    renewal: "Trial ends 09 Aug",
    health: 93,
    owner: "L&D Manager",
    ownerEmail: "learning@skillspring.ae",
    dataRegion: "Dubai · UAE",
    lastActivity: "32 minutes ago",
    enabledModules: 9,
  },
];

export const saasPlans = [
  {
    name: "Launch",
    description: "Single-campus institutions establishing digital operations.",
    price: "$290",
    cadence: "per month",
    tenants: 8,
    color: "blue",
    limits: ["1 campus", "1,000 learners", "12 core modules", "25 GB storage"],
  },
  {
    name: "Growth",
    description: "Growing schools requiring full ERP, LMS and parent engagement.",
    price: "$890",
    cadence: "per month",
    tenants: 14,
    color: "violet",
    limits: ["3 campuses", "5,000 learners", "19 modules", "100 GB storage"],
  },
  {
    name: "Scale",
    description: "Multi-campus groups with advanced automation and governance.",
    price: "$2,490",
    cadence: "per month",
    tenants: 7,
    color: "green",
    limits: ["15 campuses", "25,000 learners", "All 23 modules", "500 GB storage"],
  },
  {
    name: "Enterprise",
    description: "Country packs, private integrations and negotiated capacity.",
    price: "Custom",
    cadence: "annual contract",
    tenants: 3,
    color: "amber",
    limits: ["Custom hierarchy", "Custom capacity", "All modules + packs", "Dedicated region"],
  },
];

export const entitlementRows = [
  { id: "sis", feature: "Student information system", module: "School core", Launch: true, Growth: true, Scale: true, Enterprise: true },
  { id: "fees", feature: "Fees, ledgers and online payments", module: "Finance", Launch: true, Growth: true, Scale: true, Enterprise: true },
  { id: "lms", feature: "LMS, assignments and gradebook", module: "Learning", Launch: false, Growth: true, Scale: true, Enterprise: true },
  { id: "branches", feature: "Multi-branch and campus hierarchy", module: "Platform", Launch: false, Growth: true, Scale: true, Enterprise: true },
  { id: "payroll", feature: "HR, payroll and performance", module: "People", Launch: false, Growth: true, Scale: true, Enterprise: true },
  { id: "transport", feature: "Transport and parent tracking", module: "Operations", Launch: false, Growth: true, Scale: true, Enterprise: true },
  { id: "ai", feature: "AI insights, copilots and early warning", module: "Intelligence", Launch: false, Growth: false, Scale: true, Enterprise: true },
  { id: "sso", feature: "SSO, SCIM and advanced security", module: "Security", Launch: false, Growth: false, Scale: true, Enterprise: true },
  { id: "white-label", feature: "White label and custom domains", module: "Platform", Launch: false, Growth: true, Scale: true, Enterprise: true },
  { id: "country-packs", feature: "Country and specialist institution packs", module: "Extensions", Launch: false, Growth: false, Scale: false, Enterprise: true },
];

export const platformServices = [
  { name: "Web application", region: "Global edge", status: "Operational", uptime: "99.99%", latency: "184 ms" },
  { name: "Core API", region: "Primary", status: "Operational", uptime: "99.98%", latency: "221 ms" },
  { name: "Background jobs", region: "Primary", status: "Operational", uptime: "99.97%", latency: "38 queued" },
  { name: "Realtime gateway", region: "Global", status: "Degraded", uptime: "99.91%", latency: "412 ms" },
  { name: "Object storage", region: "3 regions", status: "Operational", uptime: "100%", latency: "96 ms" },
];

export const operationsSloWindows = [
  { service: "Web application", sli: "99.99%", target: "99.90%", burn: "0.10×", budget: "92% left", tone: "healthy" },
  { service: "Core API", sli: "99.98%", target: "99.90%", burn: "0.20×", budget: "84% left", tone: "healthy" },
  { service: "Background jobs", sli: "99.97%", target: "99.50%", burn: "0.06×", budget: "96% left", tone: "healthy" },
  { service: "Realtime gateway", sli: "99.91%", target: "99.50%", burn: "1.80×", budget: "42% left", tone: "degraded" },
];

export const operationsQueueLanes = [
  { queue: "Critical commands", depth: 4, oldest: "3 sec", failed: 0, status: "Healthy" },
  { queue: "Default domain jobs", depth: 38, oldest: "14 sec", failed: 0, status: "Healthy" },
  { queue: "Report renderers", depth: 17, oldest: "1m 08s", failed: 1, status: "Watch" },
  { queue: "Communications", depth: 126, oldest: "2m 14s", failed: 0, status: "Healthy" },
];

export const operationsIncidentTimeline = [
  { time: "09:21", state: "Monitoring", title: "Realtime latency contained", detail: "Traffic shifted · error budget protected", tone: "green" },
  { time: "09:14", state: "Mitigated", title: "Provider route isolated", detail: "Rollback checksum verified", tone: "blue" },
  { time: "09:08", state: "Acknowledged", title: "Incident commander assigned", detail: "SEV-2 · communications owner notified", tone: "violet" },
  { time: "09:04", state: "Opened", title: "Realtime p95 fast-burn alert", detail: "No cross-tenant or data-integrity impact", tone: "amber" },
];

export const operationsRunbookRequests = [
  { title: "Queue replay", detail: "Report job DLQ · 3 bounded messages", state: "Pending approval", tone: "amber" },
  { title: "Webhook replay", detail: "Signed provider events · dry-run passed", state: "Approved", tone: "green" },
  { title: "Cache purge", detail: "Entitlement projection · rollback ready", state: "Expires 18m", tone: "blue" },
  { title: "Tenant restore", detail: "Isolated target only · no production write", state: "Evidence ready", tone: "violet" },
];

export const operationsRecoveryReceipts = [
  { label: "Latest encrypted backup", value: "07:45 UTC", detail: "Checksum verified · 32 tenants" },
  { label: "Isolated restore drill", value: "14m 22s", detail: "RPO 4m 08s · totals matched" },
  { label: "Audit receipt chain", value: "7 / 7", detail: "Linked · immutable · no raw payload" },
  { label: "Reconciliation", value: "36 rows", detail: "16 controls · zero blockers" },
];

export const auditEvents = [
  { actor: "Platform Owner", action: "Changed Scale plan AI quota", target: "Plan: Scale", time: "09:42", risk: "Approved" },
  { actor: "Support Agent · SK", action: "Requested tenant support session", target: "TEN-1005", time: "09:18", risk: "Pending approval" },
  { actor: "Automated policy", action: "Blocked cross-tenant export", target: "Export job #8471", time: "08:56", risk: "Blocked" },
  { actor: "Finance Admin", action: "Issued billing adjustment", target: "INV-2026-0718", time: "08:31", risk: "Approved" },
  { actor: "System", action: "Completed encrypted backup", target: "All active tenants", time: "07:45", risk: "Verified" },
  { actor: "Platform Owner", action: "Published feature flag cohort", target: "QR attendance v2", time: "Yesterday", risk: "Approved" },
];

export const provisioningQueue = [
  { title: "Green Valley Academy", detail: "Domain ownership verification", step: "4 of 7", status: "Waiting customer", tone: "amber" },
  { title: "SkillSpring Corporate Learning", detail: "Trial data import validation", step: "5 of 7", status: "Review", tone: "blue" },
  { title: "Future Scholars Network", detail: "Data region and DPA approval", step: "2 of 7", status: "Approval", tone: "violet" },
];

export const invoiceRows = [
  { invoice: "INV-2026-0727", tenant: "Bright Future Education Network", amount: "$3,840", date: "27 Jul", status: "Paid" },
  { invoice: "INV-2026-0726", tenant: "Al Noor International School", amount: "$2,460", date: "26 Jul", status: "Paid" },
  { invoice: "INV-2026-0724", tenant: "Northbridge College", amount: "$1,490", date: "24 Jul", status: "Due" },
  { invoice: "INV-2026-0721", tenant: "Islamia Model Public School", amount: "$890", date: "21 Jul", status: "Paid" },
];

export const securityRetentionDomains = [
  { domain: "Student identity & enrollment", classification: "Restricted", retention: "Active + 7 years", region: "Tenant region", status: "Policy locked" },
  { domain: "Safeguarding & welfare", classification: "Highly restricted", retention: "Jurisdiction rule", region: "No transfer", status: "Minor-safe" },
  { domain: "Finance & payment evidence", classification: "Confidential", retention: "7–10 years", region: "Contract region", status: "Legal basis" },
  { domain: "Learning activity & analytics", classification: "Pseudonymous", retention: "Active + 2 years", region: "Aggregate only", status: "Purpose bound" },
];

export const securityVendorAssessments = [
  { vendor: "Identity broker", access: "Pseudonymous", region: "PK / KSA", risk: "Low", status: "Approved" },
  { vendor: "Payment gateways", access: "Metadata", region: "Provider region", risk: "Medium", status: "Conditions" },
  { vendor: "Live-class providers", access: "Restricted", region: "Tenant choice", risk: "Medium", status: "Conditions" },
  { vendor: "Messaging channels", access: "Pseudonymous", region: "Regional", risk: "Low", status: "Approved" },
];

export const securityFindingTimeline = [
  { state: "Open", title: "Export watermark bypass", detail: "High · owner assigned · due 31 Jul", tone: "amber" },
  { state: "Triaged", title: "Cross-tenant attack matrix", detail: "No unauthorized read or write observed", tone: "violet" },
  { state: "Mitigated", title: "Provider key age threshold", detail: "Rotation dry-run and rollback verified", tone: "blue" },
  { state: "Resolved", title: "Legacy plaintext configuration", detail: "Secret reference migration evidence locked", tone: "green" },
];

export const complianceAttestationRows = [
  { framework: "ISO 27001", controls: "93 / 93", expires: "18 Jun 2027", status: "Attested" },
  { framework: "GDPR / UK GDPR", controls: "42 / 42", expires: "Quarterly review", status: "Attested" },
  { framework: "Saudi PDPL", controls: "29 / 31", expires: "15 Aug 2026", status: "Conditional" },
  { framework: "Pakistan privacy pack", controls: "24 / 24", expires: "Annual review", status: "Attested" },
  { framework: "FERPA / COPPA", controls: "37 / 37", expires: "Country pack", status: "Attested" },
];
