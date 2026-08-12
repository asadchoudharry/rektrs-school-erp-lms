"use client";

import {
  Accessibility,
  ArrowRight,
  BadgeCheck,
  Bell,
  BookOpenCheck,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  Cable,
  CloudOff,
  CloudUpload,
  Database,
  FileCheck2,
  Fingerprint,
  GraduationCap,
  ImageUp,
  KeyRound,
  Languages,
  LayoutDashboard,
  Link2,
  LoaderCircle,
  LockKeyhole,
  MessageSquareText,
  Play,
  RefreshCcw,
  ScanSearch,
  School,
  ShieldAlert,
  ShieldCheck,
  Smartphone,
  TabletSmartphone,
  UserRoundCheck,
  UsersRound,
  Wifi,
  WifiOff,
  WalletCards,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  MobileHandoffsMediaDocument,
  MobileInstallationsDocument,
  MobileJourneysDocument,
  MobileOverviewDocument,
  MobilePushStateDocument,
  MobileReleaseReadinessDocument,
  MobileSyncStateDocument,
} from "../packages/api-contracts/generated/typescript/mobile-foundation-client";
import { connectMobileRuntime, type ConnectedMobileRuntime, type MobileRuntimeCredentials } from "./mobile-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type MobileTab = "preview" | "roles" | "sync" | "trust" | "handoffs" | "parity" | "release";
type MobileRole = "student" | "guardian" | "teacher";
type RuntimeState = { loading: boolean; error: string };
type MobileDocuments = {
  overview?: MobileOverviewDocument;
  installations?: MobileInstallationsDocument;
  sync?: MobileSyncStateDocument;
  push?: MobilePushStateDocument;
  handoffs?: MobileHandoffsMediaDocument;
  journeys?: MobileJourneysDocument;
  release?: MobileReleaseReadinessDocument;
};

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const roleMeta: Record<MobileRole, {
  label: string;
  greeting: string;
  hero: string;
  heroDetail: string;
  action: string;
  initials: string;
  metrics: Array<[string, string]>;
  today: Array<[string, string, string]>;
  capabilities: string[];
}> = {
  student: {
    label: "Student",
    greeting: "Good morning, Ayesha",
    hero: "Your day is ready",
    heroDetail: "5 classes · 2 tasks · 1 new notice",
    action: "Open timetable",
    initials: "AF",
    metrics: [["94%", "Attendance"], ["3", "Open tasks"], ["88%", "Learning"], ["0", "Fee due"]],
    today: [
      ["Mathematics · Algebra", "08:20 · Room 7-B", "Join"],
      ["Science assignment", "Due today · 2 attachments", "Open"],
      ["Sports day notice", "Acknowledgement requested", "Read"],
    ],
    capabilities: ["Dashboard", "Attendance", "Timetable", "Learning", "Results", "Inbox"],
  },
  guardian: {
    label: "Guardian",
    greeting: "Good morning, Muhammad",
    hero: "Ayesha is on track",
    heroDetail: "94% attendance · July fees paid",
    action: "View child",
    initials: "MU",
    metrics: [["2", "Children"], ["94%", "Attendance"], ["Paid", "Fees"], ["4", "Notices"]],
    today: [
      ["Bus arrived at school", "Route A · verified 08:02", "Track"],
      ["July fee receipt", "PKR 12,500 · paid", "View"],
      ["Sports day consent", "Response due tomorrow", "Review"],
    ],
    capabilities: ["Children", "Attendance", "Fees", "Payments", "Results", "Inbox"],
  },
  teacher: {
    label: "Teacher",
    greeting: "Good morning, Ms. Sara",
    hero: "Grade 7-B needs attendance",
    heroDetail: "Period 2 starts in 18 minutes",
    action: "Open class",
    initials: "SK",
    metrics: [["5", "Classes"], ["1", "Attendance"], ["12", "To grade"], ["3", "Messages"]],
    today: [
      ["Grade 7-B attendance", "34 learners · not submitted", "Mark"],
      ["Science submissions", "12 ready for grading", "Grade"],
      ["Grade 8 live class", "10:40 · Google Meet", "Start"],
    ],
    capabilities: ["Classes", "Attendance", "Assignments", "Gradebook", "Live class", "Inbox"],
  },
};

const parityGroups = [
  ["Daily experience", "Dashboard, profile, timetable, notices, notifications", "14 / 14", "Source accepted"],
  ["Academic", "Attendance, homework, lesson plan, exams, CBSE, results", "27 / 27", "Source accepted"],
  ["Learning", "Courses, lessons, quizzes, assignments, live classes", "23 / 23", "Source accepted"],
  ["Family finance", "Fee ledger, receipts, payment intent, child switch", "12 / 12", "Source accepted"],
  ["Operations", "Transport, hostel, library, leave, documents", "13 / 13", "Source accepted"],
];

function MobileStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`mob-status mob-${tone}`}>{children}</span>;
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function MobileRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedMobileRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<MobileRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;
  const update = (key: keyof MobileRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectMobileRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect the mobile runtime." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect mobile runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><Smartphone size={20} /></span><div><strong>Connect mobile control</strong><small>Use an authorized student, guardian, teacher or mobile-release account.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label className="wide"><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
      </div>
      <div className="sis-form-notice"><LockKeyhole size={16} /><span>Password and bearer token stay in memory only. Device hashes, push tokens, storage references and release checksums are never requested by this workspace.</span></div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button disabled={state.loading}>{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect authorized role</button></div>
    </form>
  </div>;
}

function ConnectedUnavailable({ state, onConnect }: { state: RuntimeState; onConnect: () => void }) {
  return <div className="mob-stack"><article className="panel mob-legacy-rule"><LockKeyhole size={22} /><span><strong>{state.loading ? "Loading authorized mobile state" : "This mobile view is unavailable"}</strong><p>{state.error || "The selected role has no authorized records for this view. Rehearsal rows are not substituted after connection."}</p></span><button className="mob-revoke" onClick={onConnect}>{state.loading ? <LoaderCircle className="spin" size={14} /> : <Cable size={14} />} Change role</button></article></div>;
}

function ConnectedMobileView({ tab, documents }: { tab: MobileTab; documents: MobileDocuments }) {
  const overview = documents.overview?.data.attributes;
  if (tab === "preview" && overview && documents.installations) {
    const cards = [
      [Smartphone, "Active devices", overview.installations.active, `${overview.installations.trusted} trusted`, "violet"],
      [RefreshCcw, "Queued changes", overview.sync.queued_commands, `${overview.sync.conflicted_commands} conflicts`, "amber"],
      [Bell, "Active push", overview.delivery.active_push_subscriptions, `${overview.delivery.pending_handoffs} handoffs`, "blue"],
      [CheckCircle2, "Accepted journeys", overview.journeys.accepted, `${overview.journeys.runtime_verified} device verified`, "green"],
    ] as const;
    return <div className="mob-stack"><section className="mob-kpis">{cards.map(([Icon, label, value, detail, tone]) => <article className={`panel mob-kpi mob-kpi-${tone}`} key={label}><span><Icon size={17} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="mob-two-column"><article className="panel mob-capability-card"><div className="mob-panel-head"><div><h2>Connected {titleCase(overview.role_scope)} mobile control</h2><p>Only server-authorized, minimum-disclosure records are shown</p></div><MobileStatus tone="green">API connected</MobileStatus></div><div className="mob-capability-grid">{Object.entries(overview.capabilities).filter(([, allowed]) => allowed).map(([capability]) => <span key={capability}><i><Check size={12} /></i><span><strong>{titleCase(capability)}</strong><small>Current server permission</small></span></span>)}</div></article><article className="panel mob-capability-card"><div className="mob-panel-head"><div><h2>Disclosure boundary</h2><p>False means the sensitive field never entered this response</p></div><ShieldCheck size={19} /></div><div className="mob-role-policy">{Object.keys(overview.privacy_boundary).map((key) => <span key={key}><LockKeyhole size={16} /><span><strong>{titleCase(key)}</strong><small>Withheld by read model</small></span></span>)}</div></article></section></div>;
  }
  if ((tab === "roles" || tab === "parity") && documents.journeys) {
    const rows = documents.journeys.data.attributes.journeys;
    return <div className="mob-stack"><section className="mob-kpis">{[[Smartphone, "Visible journeys", String(rows.length), "Role filtered", "violet"], [CheckCircle2, "Mapped screens", String(rows.reduce((sum, row) => sum + row.legacy_screen_count, 0)), "Legacy parity", "green"], [CloudUpload, "API operations", String(rows.reduce((sum, row) => sum + row.api_operation_count, 0)), "Accepted contracts", "blue"], [Accessibility, "Evidence hashes", "0", "Never disclosed", "amber"]].map(([Icon, label, value, detail, tone]) => { const Component = Icon as typeof Smartphone; return <article className={`panel mob-kpi mob-kpi-${tone}`} key={label as string}><span><Component size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>; })}</section><article className="panel mob-parity"><div className="mob-panel-head"><div><h2>Connected role journey register</h2><p>Current API, offline, locale and accessibility acceptance</p></div><MobileStatus tone="green">API connected</MobileStatus></div><div className="mob-parity-head"><span>Journey group</span><span>Role and policy</span><span>Mapped</span><span>Status</span></div>{rows.map((row) => <div className="mob-parity-row" key={row.id}><span><strong>{titleCase(row.journey_group)}</strong><small>{row.locales.join(" · ")} · {titleCase(row.accessibility_status)}</small></span><span>{titleCase(row.role_scope)} · {titleCase(row.offline_policy)}</span><code>{row.legacy_screen_count} screens · {row.api_operation_count} APIs</code><MobileStatus tone={row.status === "runtime_verified" ? "green" : "blue"}>{titleCase(row.status)}</MobileStatus></div>)}{rows.length === 0 && <div className="fin-empty-state"><ShieldCheck size={22} /><strong>No journeys visible</strong><small>No accepted journey is assigned to this authenticated role.</small></div>}</article></div>;
  }
  if (tab === "sync" && documents.sync) {
    const data = documents.sync.data.attributes;
    return <div className="mob-stack"><section className="mob-kpis">{[[RefreshCcw, "Server cursor", String(data.checkpoint?.to_server_sequence ?? 0), "Monotonic", "violet"], [CloudUpload, "Commands", String(data.commands.length), "Identity fields withheld", "blue"], [ShieldAlert, "Conflicts", String(data.commands.filter((row) => row.status === "conflict").length), "Never last-write-wins", "amber"], [CloudOff, "Offline bundles", String(data.offline_bundles.length), "Encryption refs withheld", "green"]].map(([Icon, label, value, detail, tone]) => { const Component = Icon as typeof RefreshCcw; return <article className={`panel mob-kpi mob-kpi-${tone}`} key={label as string}><span><Component size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>; })}</section><article className="panel mob-outbox"><div className="mob-panel-head"><div><h2>Connected offline command state</h2><p>Aggregate hashes, payload checksums and idempotency keys stay withheld</p></div><MobileStatus tone="green">API connected</MobileStatus></div><div className="mob-outbox-head"><span>Command</span><span>Version</span><span>Sequence</span><span>Occurred</span><span>Status</span></div>{data.commands.map((row) => <div className="mob-outbox-row" key={row.id}><span><strong>{row.command_type}</strong><small>{row.rejection_code ?? "No rejection"}</small></span><span>{row.expected_version ?? "—"}</span><span>{row.server_sequence ?? "—"}</span><span>{new Date(row.occurred_at).toLocaleString("en-PK")}</span><MobileStatus tone={row.status === "accepted" ? "green" : row.status === "conflict" ? "rose" : "amber"}>{titleCase(row.status)}</MobileStatus></div>)}{data.commands.length === 0 && <div className="fin-empty-state"><RefreshCcw size={22} /><strong>Outbox is empty</strong><small>No mobile command is visible for this owned installation.</small></div>}</article></div>;
  }
  if (tab === "trust" && documents.installations && documents.push) {
    const installations = documents.installations.data.attributes.installations;
    const subscriptions = documents.push.data.attributes.subscriptions;
    return <div className="mob-two-column trust"><article className="panel mob-devices"><div className="mob-panel-head"><div><h2>Owned installations</h2><p>Device and attestation evidence hashes are withheld</p></div><MobileStatus tone="green">API connected</MobileStatus></div>{installations.map((row) => <div className={`mob-device ${row.revoked_at ? "revoked" : ""}`} key={row.id}><span>{row.platform === "ios" ? <TabletSmartphone size={19} /> : <Smartphone size={19} />}</span><span><strong>{titleCase(row.platform)} · {row.os_version}</strong><small>App {row.app_version} · last seen {new Date(row.last_seen_at).toLocaleString("en-PK")}</small></span><MobileStatus tone={row.trust_state === "trusted" ? "green" : row.trust_state === "revoked" ? "rose" : "amber"}>{titleCase(row.trust_state)}</MobileStatus></div>)}</article><article className="panel mob-push-policy"><div className="mob-panel-head"><div><h2>Push consent state</h2><p>Raw tokens and secret references never leave the vault</p></div><Bell size={19} /></div>{subscriptions.map((row) => <div key={row.id}><span><strong>{row.provider.toUpperCase()} · {row.locale}</strong><small>{titleCase(row.consent_basis)} · quiet {row.quiet_hours_start ?? "—"}–{row.quiet_hours_end ?? "—"}</small></span><MobileStatus tone={row.status === "active" ? "green" : "amber"}>{titleCase(row.status)}</MobileStatus></div>)}{subscriptions.length === 0 && <div><span><strong>No push subscription</strong><small>No consented subscription exists for this installation.</small></span></div>}</article></div>;
  }
  if (tab === "handoffs" && documents.handoffs) {
    const data = documents.handoffs.data.attributes;
    return <div className="mob-stack"><section className="mob-handoff-grid"><article className="panel mob-trust-flow"><div className="mob-panel-head"><div><h2>Server-trusted handoffs</h2><p>Client returns cannot become payment or attendance truth</p></div><MobileStatus tone="green">API connected</MobileStatus></div>{data.handoffs.map((row) => <div className="mob-handoff-state" key={row.id}><span className={row.truth_source === "server_webhook" ? "verified" : ""}><Link2 size={18} /></span><span><small>{titleCase(row.route_name)} · expires {new Date(row.expires_at).toLocaleString("en-PK")}</small><strong>{titleCase(row.status)}</strong><p>{titleCase(row.truth_source)}</p></span><MobileStatus tone={row.status === "consumed" ? "green" : "amber"}>{titleCase(row.status)}</MobileStatus></div>)}</article><article className="panel mob-media-queue"><div className="mob-panel-head"><div><h2>Media quarantine</h2><p>Storage and content references remain server-side</p></div><ImageUp size={19} /></div>{data.media_uploads.map((row) => <div className="mob-media-file" key={row.id}><span><FileCheck2 size={18} /></span><span><strong>{titleCase(row.purpose)}</strong><small>{row.mime_type} · {Math.ceil(row.byte_size / 1024)} KB · {titleCase(row.scan_status)}</small></span><MobileStatus tone={row.status === "ready" ? "green" : "amber"}>{titleCase(row.status)}</MobileStatus></div>)}</article></section><article className="panel mob-background"><div className="mob-panel-head"><div><h2>Bounded background jobs</h2><p>Only allowlisted task status and retry counts are returned</p></div><Database size={19} /></div><div className="mob-bg-head"><span>Task</span><span>Constraint</span><span>Attempts</span><span>Expiry</span><span>Status</span></div>{data.background_jobs.map((row) => <div className="mob-bg-row" key={row.id}><span><Database size={15} /><span><strong>{row.task_type}</strong><small>Payload checksum withheld</small></span></span><span>{titleCase(row.network_constraint)}</span><span>{row.attempt_count} / 5</span><span>{new Date(row.expires_at).toLocaleString("en-PK")}</span><MobileStatus tone={row.status === "completed" ? "green" : "blue"}>{titleCase(row.status)}</MobileStatus></div>)}</article></div>;
  }
  if (tab === "release" && documents.release) {
    const data = documents.release.data.attributes;
    return <div className="mob-release-layout"><article className="panel mob-release-evidence"><div className="mob-panel-head"><div><h2>Connected release artifacts</h2><p>Signing identities, checksums and actor hashes stay withheld</p></div><MobileStatus tone="green">API connected</MobileStatus></div>{data.artifacts.map((row) => <div className="mob-release-artifact" key={row.id}><span><BadgeCheck size={19} /></span><span><strong>{titleCase(row.platform)} · {row.build_version}</strong><small>Prepared {new Date(row.created_at).toLocaleString("en-PK")}</small></span><MobileStatus tone={row.status === "approved" ? "green" : "blue"}>{titleCase(row.status)}</MobileStatus></div>)}{data.artifacts.length === 0 && <div className="fin-empty-state"><FileCheck2 size={22} /><strong>No release artifact visible</strong><small>No source evidence has been prepared for this tenant.</small></div>}</article><article className="panel mob-release-gates"><div className="mob-panel-head"><div><h2>Store-readiness gate</h2><p>Source completion remains separate from device and store proof</p></div><MobileStatus tone="amber">NO-GO</MobileStatus></div><div className="mob-gate-list">{Object.entries(data.runtime_gate).map(([label, value]) => <div key={label}><span className="mob-gate-icon mob-amber"><ShieldAlert size={13} /></span><span><strong>{titleCase(label)}</strong><small>{titleCase(value)}</small></span></div>)}</div></article></div>;
  }
  return null;
}

function PhonePreview({
  role,
  offline,
  queued,
  onQueue,
}: {
  role: MobileRole;
  offline: boolean;
  queued: number;
  onQueue: () => void;
}) {
  const profile = roleMeta[role];
  return (
    <div className="mob-phone-shell">
      <div className="mob-phone">
        <div className="mob-phone-status"><span>9:41</span><span><Wifi size={10} /> 100%</span></div>
        <div className="mob-phone-header">
          <span className="mob-phone-school"><School size={14} /></span>
          <span><strong>Islamia Model Public School</strong><small>Allahabad Campus · 2026–27</small></span>
          <button aria-label="Notifications"><Bell size={15} /><i>3</i></button>
          <span className="mob-phone-avatar">{profile.initials}</span>
        </div>
        {(offline || queued > 0) && (
          <div className={`mob-sync-banner ${offline ? "offline" : ""}`}>
            {offline ? <WifiOff size={14} /> : <RefreshCcw size={14} />}
            <span><strong>{offline ? "Working offline" : "Ready to sync"}</strong><small>{queued} encrypted changes queued</small></span>
          </div>
        )}
        <div className="mob-phone-greeting"><small>Wednesday, 29 July</small><h2>{profile.greeting}</h2></div>
        <section className="mob-phone-hero">
          <span><small>YOUR DAY</small><strong>{profile.hero}</strong><p>{profile.heroDetail}</p><button>{profile.action} <ArrowRight size={11} /></button></span>
          <GraduationCap size={38} />
        </section>
        <section className="mob-phone-metrics">
          {profile.metrics.map(([value, label]) => <span key={label}><strong>{value}</strong><small>{label}</small></span>)}
        </section>
        <div className="mob-phone-section"><strong>Today</strong><button>View all</button></div>
        <section className="mob-phone-today">
          {profile.today.map(([title, detail, action], index) => (
            <button key={title} onClick={index === 0 ? onQueue : undefined}>
              <span className={`mob-today-icon tone-${index}`}><BookOpenCheck size={14} /></span>
              <span><strong>{title}</strong><small>{detail}</small></span>
              <em>{action}</em>
            </button>
          ))}
        </section>
        <nav className="mob-phone-nav" aria-label="Mobile application navigation">
          {[
            [LayoutDashboard, "Home"],
            [BookOpenCheck, "Schedule"],
            [GraduationCap, "Learning"],
            [MessageSquareText, "Inbox"],
          ].map(([Icon, label], index) => {
            const Component = Icon as typeof LayoutDashboard;
            return <button className={index === 0 ? "active" : ""} key={label as string}><Component size={15} /><span>{label as string}</span></button>;
          })}
        </nav>
      </div>
    </div>
  );
}

function PreviewView({ role, setRole }: { role: MobileRole; setRole: (role: MobileRole) => void }) {
  const [offline, setOffline] = useState(false);
  const [queued, setQueued] = useState(0);
  const [lastSync, setLastSync] = useState("2 minutes ago");
  const queue = () => setQueued((value) => value + 1);
  const sync = () => {
    if (offline) return;
    setQueued(0);
    setLastSync("Just now");
  };

  return (
    <div className="mob-preview-layout">
      <PhonePreview role={role} offline={offline} queued={queued} onQueue={queue} />
      <div className="mob-preview-side">
        <article className="panel mob-control-panel">
          <div className="mob-panel-head"><div><h2>Role experience</h2><p>One app shell, least-privilege role projections</p></div><MobileStatus tone="green">Source ready</MobileStatus></div>
          <div className="mob-role-switch">
            {(Object.keys(roleMeta) as MobileRole[]).map((item) => (
              <button className={role === item ? "active" : ""} key={item} onClick={() => setRole(item)}>
                {item === "student" ? <GraduationCap size={16} /> : item === "guardian" ? <UsersRound size={16} /> : <UserRoundCheck size={16} />}
                <span><strong>{roleMeta[item].label}</strong><small>{roleMeta[item].capabilities.length} capabilities</small></span>
                {role === item && <Check size={13} />}
              </button>
            ))}
          </div>
        </article>
        <article className="panel mob-control-panel">
          <div className="mob-panel-head"><div><h2>Offline journey</h2><p>Exercise the encrypted, replay-safe outbox</p></div>{offline ? <CloudOff size={18} /> : <CloudUpload size={18} />}</div>
          <div className="mob-sync-summary">
            <span><small>Connection</small><strong>{offline ? "Offline" : "Online"}</strong></span>
            <span><small>Queued</small><strong>{queued}</strong></span>
            <span><small>Last sync</small><strong>{lastSync}</strong></span>
          </div>
          <div className="mob-control-actions">
            <button className={offline ? "active" : ""} onClick={() => setOffline((value) => !value)}>{offline ? <Wifi size={14} /> : <WifiOff size={14} />}{offline ? "Go online" : "Go offline"}</button>
            <button onClick={queue}><CloudUpload size={14} /> Queue action</button>
            <button disabled={offline || queued === 0} onClick={sync}><RefreshCcw size={14} /> Sync now</button>
          </div>
          <p className="mob-control-note"><LockKeyhole size={13} /> Offline writes store only command identities, aggregate hashes and payload checksums; raw access tokens never enter the outbox.</p>
        </article>
        <article className="panel mob-release-card">
          <div><span><Smartphone size={19} /></span><span><small>PHASE 9 ACCEPTANCE STATE</small><strong>Source implemented · device proof pending</strong><p>89/89 journeys, secure handoffs, quarantined media, background policy and release gates.</p></span></div>
          <button>Open acceptance evidence <ChevronRight size={14} /></button>
        </article>
      </div>
    </div>
  );
}

function RolesView() {
  const [selected, setSelected] = useState<MobileRole>("student");
  return (
    <div className="mob-two-column">
      <article className="panel mob-role-list">
        <div className="mob-panel-head"><div><h2>Role projections</h2><p>Navigation is generated from accepted capabilities</p></div><ShieldCheck size={19} /></div>
        {(Object.keys(roleMeta) as MobileRole[]).map((role) => (
          <button className={selected === role ? "active" : ""} key={role} onClick={() => setSelected(role)}>
            <span>{role === "student" ? <GraduationCap size={17} /> : role === "guardian" ? <UsersRound size={17} /> : <UserRoundCheck size={17} />}</span>
            <span><strong>{roleMeta[role].label}</strong><small>{roleMeta[role].capabilities.join(" · ")}</small></span><ChevronRight size={14} />
          </button>
        ))}
      </article>
      <article className="panel mob-capability-card">
        <div className="mob-panel-head"><div><h2>{roleMeta[selected].label} capability manifest</h2><p>Bootstrap response · tenant and institution scoped</p></div><MobileStatus tone="violet">{roleMeta[selected].capabilities.length} active</MobileStatus></div>
        <div className="mob-capability-grid">
          {roleMeta[selected].capabilities.map((capability, index) => (
            <span key={capability}><i><Check size={12} /></i><span><strong>{capability}</strong><small>{index < 3 ? "Offline read" : "Online / governed write"}</small></span></span>
          ))}
        </div>
        <div className="mob-role-policy">
          <span><LockKeyhole size={16} /><span><strong>Sensitive unlock</strong><small>Fees and results require device unlock after backgrounding.</small></span></span>
          <span><Fingerprint size={16} /><span><strong>Trust downgrade</strong><small>Failed attestation receives a read-limited bootstrap.</small></span></span>
          <span><RefreshCcw size={16} /><span><strong>Server authority</strong><small>Cached permissions never override current server entitlements.</small></span></span>
        </div>
      </article>
    </div>
  );
}

function SyncView() {
  const [states, setStates] = useState(["Queued", "Accepted", "Conflict", "Accepted"]);
  const retry = () => setStates((values) => values.map((value) => value === "Conflict" ? "Queued" : value));
  return (
    <div className="mob-stack">
      <section className="mob-kpis">
        {[
          [CloudUpload, "Outbox depth", "4", "1 needs review", "amber"],
          [RefreshCcw, "Server cursor", "18,426", "Monotonic", "violet"],
          [CheckCircle2, "Replay safety", "100%", "0 duplicate writes", "green"],
          [WifiOff, "Offline window", "2h", "Teacher policy", "blue"],
        ].map(([Icon, label, value, detail, tone]) => {
          const Component = Icon as typeof CloudUpload;
          return <article className={`panel mob-kpi mob-kpi-${tone}`} key={label as string}><span><Component size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>
      <article className="panel mob-outbox">
        <div className="mob-panel-head"><div><h2>Offline command outbox</h2><p>Idempotency, expected versions and conflict visibility</p></div><button onClick={retry}><RefreshCcw size={13} /> Retry conflict</button></div>
        <div className="mob-outbox-head"><span>Command</span><span>Aggregate</span><span>Expected</span><span>Occurred</span><span>Status</span></div>
        {[
          ["attendance.register.submit", "a90f…287c", "v14", "08:18"],
          ["communication.acknowledge", "124e…d09a", "—", "08:23"],
          ["learning.submission.create", "e21c…be04", "v7", "08:26"],
          ["payment.intent.create", "b344…8ad1", "v18", "08:31"],
        ].map((row, index) => (
          <div className="mob-outbox-row" key={row[0]}><span><strong>{row[0]}</strong><small>idempotency mob-{String(index + 1).padStart(3, "0")}…</small></span><code>{row[1]}</code><span>{row[2]}</span><span>{row[3]}</span><MobileStatus tone={states[index] === "Accepted" ? "green" : states[index] === "Conflict" ? "rose" : "amber"}>{states[index]}</MobileStatus></div>
        ))}
      </article>
      <section className="mob-sync-policies">
        {[
          ["Pull before push", "Current server versions are fetched before conflict-prone writes are retried."],
          ["No last-write-wins", "Version conflicts stay visible to the user; the device cannot silently replace server truth."],
          ["Bounded payloads", "Maximum 100 commands and 500 pull changes per exchange."],
          ["Expiring bundles", "Encrypted offline artifacts expire and are scoped to one installation and role."],
        ].map(([title, detail]) => <article className="panel" key={title}><CheckCircle2 size={16} /><span><strong>{title}</strong><small>{detail}</small></span></article>)}
      </section>
    </div>
  );
}

function TrustView() {
  const [revoked, setRevoked] = useState(false);
  const [push, setPush] = useState(true);
  return (
    <div className="mob-two-column trust">
      <article className="panel mob-devices">
        <div className="mob-panel-head"><div><h2>Trusted installations</h2><p>Device identities are hashed; tokens use secret references</p></div><Fingerprint size={19} /></div>
        <div className={`mob-device ${revoked ? "revoked" : ""}`}>
          <span><Smartphone size={19} /></span><span><strong>Samsung Galaxy · Android 16</strong><small>App 0.1.0 · attestation passed · last seen now</small></span><MobileStatus tone={revoked ? "rose" : "green"}>{revoked ? "Revoked" : "Trusted"}</MobileStatus>
        </div>
        <div className="mob-device">
          <span><TabletSmartphone size={19} /></span><span><strong>iPad · iPadOS 20</strong><small>Guardian role · attestation pending · 2h ago</small></span><MobileStatus tone="amber">Limited</MobileStatus>
        </div>
        <button className="mob-revoke" disabled={revoked} onClick={() => setRevoked(true)}><KeyRound size={14} /> {revoked ? "Sessions and push revoked" : "Revoke Galaxy installation"}</button>
      </article>
      <article className="panel mob-push-policy">
        <div className="mob-panel-head"><div><h2>Push and privacy</h2><p>Consent-aware delivery with quiet hours</p></div><Bell size={19} /></div>
        <label><span><strong>School notifications</strong><small>FCM token stored behind tenant secret reference</small></span><input type="checkbox" checked={push} onChange={(event) => setPush(event.target.checked)} /></label>
        {[
          ["Consent basis", "Guardian opt-in"],
          ["Locale", "English · Urdu available"],
          ["Quiet hours", "20:30 – 06:30"],
          ["Raw token in ledger", "Never"],
          ["Revocation behavior", "Sessions + subscriptions atomically closed"],
        ].map(([label, value]) => <div key={label}><span>{label}</span><strong>{value}</strong></div>)}
      </article>
    </div>
  );
}

function HandoffsView() {
  const [handoff, setHandoff] = useState("Awaiting server");
  const [handoffNote, setHandoffNote] = useState("Client return recorded; settlement remains pending.");
  const [media, setMedia] = useState("Quarantined");
  const [jobs, setJobs] = useState(["Queued", "Completed", "Queued"]);

  const clientReturn = () => {
    setHandoff("Awaiting server");
    setHandoffNote("Client callback ignored as payment truth; signed server webhook is still required.");
  };
  const serverVerify = () => {
    setHandoff("Server verified");
    setHandoffNote("Signed provider event checksum consumed this handoff exactly once.");
  };
  const runNextJob = () => {
    const next = jobs.findIndex((state) => state === "Queued");
    if (next < 0) return;
    setJobs((states) => states.map((state, index) => index === next ? "Completed" : state));
  };

  return (
    <div className="mob-stack">
      <section className="mob-handoff-grid">
        <article className="panel mob-trust-flow">
          <div className="mob-panel-head"><div><h2>Payment deep-link trust</h2><p>App return is navigation evidence, never settlement truth</p></div><WalletCards size={19} /></div>
          <div className="mob-handoff-state">
            <span className={handoff === "Server verified" ? "verified" : ""}><Link2 size={18} /></span>
            <span><small>PAYMENT HANDOFF · 14:42 EXPIRY</small><strong>{handoff}</strong><p>{handoffNote}</p></span>
            <MobileStatus tone={handoff === "Server verified" ? "green" : "amber"}>{handoff === "Server verified" ? "Consumed" : "Pending"}</MobileStatus>
          </div>
          <div className="mob-control-actions">
            <button onClick={clientReturn}><Smartphone size={14} /> Simulate app return</button>
            <button disabled={handoff === "Server verified"} onClick={serverVerify}><BadgeCheck size={14} /> Record signed webhook</button>
          </div>
          <div className="mob-evidence-steps">
            {[
              ["Intent", "Server issued"],
              ["Handoff", "Checksum bound"],
              ["App return", "Untrusted"],
              ["Settlement", handoff === "Server verified" ? "Webhook verified" : "Waiting"],
            ].map(([label, value], index) => <span key={label}><i>{index + 1}</i><span><small>{label}</small><strong>{value}</strong></span></span>)}
          </div>
        </article>

        <article className="panel mob-media-queue">
          <div className="mob-panel-head"><div><h2>Media quarantine</h2><p>25 MiB limit · tenant object storage · malware release</p></div><ImageUp size={19} /></div>
          <div className="mob-media-file">
            <span><FileCheck2 size={18} /></span>
            <span><strong>science-assignment.pdf</strong><small>512 KB · SHA-256 2424…2424</small></span>
            <MobileStatus tone={media === "Ready" ? "green" : "amber"}>{media}</MobileStatus>
          </div>
          <div className="mob-media-proof">
            <span><small>Purpose</small><strong>Assignment</strong></span>
            <span><small>Storage</small><strong>Tenant quarantine</strong></span>
            <span><small>Expiry</small><strong>24 hours</strong></span>
          </div>
          <button disabled={media === "Ready"} onClick={() => setMedia("Ready")}><ScanSearch size={14} /> {media === "Ready" ? "Trusted scan passed" : "Record malware scan pass"}</button>
          <p><ShieldAlert size={13} /> The client cannot mark an upload ready; only trusted scan evidence releases it.</p>
        </article>
      </section>

      <article className="panel mob-background">
        <div className="mob-panel-head"><div><h2>Bounded background execution</h2><p>Idempotent tasks respect network, retry and 24-hour expiry policies</p></div><button onClick={runNextJob}><Play size={13} /> Run next eligible</button></div>
        <div className="mob-bg-head"><span>Task</span><span>Constraint</span><span>Attempts</span><span>Expiry</span><span>Status</span></div>
        {[
          ["mobile.sync", "Connected", "0 / 5", "2h"],
          ["push.receipts.pull", "Unmetered", "1 / 5", "56m"],
          ["media.finalize", "Unmetered", "0 / 5", "6h"],
        ].map((row, index) => (
          <div className="mob-bg-row" key={row[0]}>
            <span><Database size={15} /><span><strong>{row[0]}</strong><small>idempotency mobile-job-00{index + 1}</small></span></span>
            <span>{row[1]}</span><span>{row[2]}</span><span>{row[3]}</span>
            <MobileStatus tone={jobs[index] === "Completed" ? "green" : "blue"}>{jobs[index]}</MobileStatus>
          </div>
        ))}
      </article>
    </div>
  );
}

function ParityView() {
  const totals = useMemo(() => ({ screens: 89, services: 28, accepted: 89 }), []);
  return (
    <div className="mob-stack">
      <section className="mob-kpis">
        {[
          [Smartphone, "Legacy screens", String(totals.screens), "Migration evidence", "violet"],
          [CloudUpload, "API services", String(totals.services), "Catalogued", "blue"],
          [CheckCircle2, "Mapped journeys", `${totals.accepted} / 89`, "Across 5 groups", "green"],
          [ShieldCheck, "Copied secrets", "0", "Fail-closed rule", "amber"],
        ].map(([Icon, label, value, detail, tone]) => {
          const Component = Icon as typeof Smartphone;
          return <article className={`panel mob-kpi mob-kpi-${tone}`} key={label as string}><span><Component size={17} /></span><small>{label as string}</small><strong>{value as string}</strong><p>{detail as string}</p></article>;
        })}
      </section>
      <article className="panel mob-parity">
        <div className="mob-panel-head"><div><h2>Flutter parity register</h2><p>Old screen count is evidence; accepted user journeys are the rebuild unit</p></div><MobileStatus tone="blue">Phase 9</MobileStatus></div>
        <div className="mob-parity-head"><span>Journey group</span><span>Included experience</span><span>Mapped</span><span>Status</span></div>
        {parityGroups.map(([group, detail, mapped, status]) => (
          <div className="mob-parity-row" key={group}><span><strong>{group}</strong><small>Role, API, offline and accessibility reviewed</small></span><span>{detail}</span><code>{mapped}</code><MobileStatus tone={status === "Source accepted" ? "green" : "blue"}>{status}</MobileStatus></div>
        ))}
      </article>
      <article className="panel mob-legacy-rule">
        <ShieldCheck size={22} /><span><strong>Legacy archive stays quarantined</strong><p>No hard-coded base URL, Firebase credential, shared-preference access token or payment WebView callback is copied into the new application. Each journey enters only after OpenAPI, tenant context, offline conflict and device-security acceptance.</p></span>
      </article>
    </div>
  );
}

function ReleaseView() {
  const [locale, setLocale] = useState<"en" | "ur" | "ar">("en");
  const [scale, setScale] = useState(100);
  const [reduceMotion, setReduceMotion] = useState(false);
  const [sourceEvidence, setSourceEvidence] = useState(false);
  const rtl = locale === "ur" || locale === "ar";

  const gates = [
    ["89/89 journey register", "Source accepted", "green"],
    ["OpenAPI, TypeScript & Dart parity", "Source accepted", "green"],
    ["Privacy manifest & SBOM", sourceEvidence ? "Checksummed" : "Ready to record", sourceEvidence ? "green" : "blue"],
    ["Dynamic type, TalkBack & VoiceOver", "Device runtime pending", "amber"],
    ["Android/iOS platform signing", "Runtime pending", "amber"],
    ["Store privacy & review evidence", "Runtime pending", "amber"],
  ];

  return (
    <div className="mob-release-layout">
      <div className="mob-stack">
        <article className="panel mob-accessibility-lab" dir={rtl ? "rtl" : "ltr"}>
          <div className="mob-panel-head"><div><h2>Accessibility & locale contract</h2><p>English, Urdu and Arabic/RTL · dynamic type · reduced motion</p></div><Accessibility size={19} /></div>
          <div className="mob-locale-picker">
            {(["en", "ur", "ar"] as const).map((item) => <button className={locale === item ? "active" : ""} key={item} onClick={() => setLocale(item)}>{item === "en" ? "English" : item === "ur" ? "اردو" : "العربية"}</button>)}
          </div>
          <div className="mob-a11y-preview">
            <Languages size={24} />
            <span style={{ fontSize: `${Math.min(scale / 100, 1.5)}em` }}>
              <small>{rtl ? "آج کا خلاصہ" : "TODAY'S SUMMARY"}</small>
              <strong>{locale === "ur" ? "آپ کا دن تیار ہے" : locale === "ar" ? "يومك جاهز" : "Your day is ready"}</strong>
              <p>{locale === "ur" ? "5 کلاسیں، 2 کام اور 1 نیا نوٹس" : locale === "ar" ? "٥ حصص، مهمتان وإشعار جديد" : "5 classes, 2 tasks and 1 new notice"}</p>
            </span>
          </div>
          <label className="mob-scale"><span><strong>Dynamic type</strong><small>{scale}% · accepted range 100–200%</small></span><input aria-label="Dynamic type scale" max="200" min="100" step="25" type="range" value={scale} onChange={(event) => setScale(Number(event.target.value))} /></label>
          <label className="mob-motion"><span><strong>Reduce motion</strong><small>Transitions become instant without changing hierarchy.</small></span><input type="checkbox" checked={reduceMotion} onChange={(event) => setReduceMotion(event.target.checked)} /></label>
        </article>

        <article className="panel mob-release-evidence">
          <div className="mob-panel-head"><div><h2>Release evidence package</h2><p>Source proof can be prepared; store approval remains device gated</p></div><FileCheck2 size={19} /></div>
          <div className="mob-release-artifact">
            <span><BadgeCheck size={19} /></span><span><strong>Mobile 0.2.0+2 · Android & iOS</strong><small>Source · privacy manifest · SBOM · accessibility report</small></span><MobileStatus tone={sourceEvidence ? "green" : "blue"}>{sourceEvidence ? "Source ready" : "Draft"}</MobileStatus>
          </div>
          <button disabled={sourceEvidence} onClick={() => setSourceEvidence(true)}><FileCheck2 size={14} /> {sourceEvidence ? "Checksummed evidence recorded" : "Record source evidence"}</button>
          <p><LockKeyhole size={13} /> Platform signing and approval require a different authorized actor plus real Android/iOS evidence.</p>
        </article>
      </div>

      <article className="panel mob-release-gates">
        <div className="mob-panel-head"><div><h2>Store-readiness gate</h2><p>Source completion is not a signed mobile release</p></div><MobileStatus tone="amber">Runtime pending</MobileStatus></div>
        <div className="mob-gate-score"><span><strong>NO-GO</strong><small>Runtime evidence pending</small></span><p>All remaining blockers require executable Flutter, provider, accessibility, signing or approved-data evidence.</p></div>
        <div className="mob-gate-list">
          {gates.map(([label, value, tone]) => <div key={label}><span className={`mob-gate-icon mob-${tone}`}>{tone === "green" ? <Check size={13} /> : <ShieldAlert size={13} />}</span><span><strong>{label}</strong><small>{value}</small></span></div>)}
        </div>
        <div className="mob-store-cards">
          <span><Smartphone size={18} /><span><strong>Android</strong><small>Signing + Play Integrity pending</small></span></span>
          <span><TabletSmartphone size={18} /><span><strong>iOS</strong><small>Signing + App Attest pending</small></span></span>
        </div>
      </article>
    </div>
  );
}

export default function MobileWorkspace({ onOpenDelivery }: { onOpenDelivery: () => void }) {
  const [tab, setTab] = useState<MobileTab>("preview");
  const [role, setRole] = useState<MobileRole>("student");
  const [runtime, setRuntime] = useState<ConnectedMobileRuntime | null>(null);
  const [runtimeOpen, setRuntimeOpen] = useState(false);
  const [runtimeState, setRuntimeState] = useState(emptyRuntimeState);
  const [documents, setDocuments] = useState<MobileDocuments>({});
  const tabs: Array<[MobileTab, string, typeof Smartphone]> = [
    ["preview", "App preview", Smartphone],
    ["roles", "Role matrix", UsersRound],
    ["sync", "Offline sync", RefreshCcw],
    ["trust", "Devices & push", Fingerprint],
    ["handoffs", "Handoffs & media", Link2],
    ["parity", "Parity", ShieldCheck],
    ["release", "Release readiness", Accessibility],
  ];

  const loadConnected = useCallback(async (connected: ConnectedMobileRuntime) => {
    setRuntimeState({ loading: true, error: "" });
    const [overview, installations, journeys, release] = await Promise.allSettled([
      connected.client.getOverview(),
      connected.client.listInstallations(),
      connected.client.listJourneys(),
      connected.client.getReleaseReadiness(),
    ]);
    const next: MobileDocuments = {};
    let denied = 0;
    if (overview.status === "fulfilled") next.overview = overview.value; else denied++;
    if (installations.status === "fulfilled") next.installations = installations.value; else denied++;
    if (journeys.status === "fulfilled") next.journeys = journeys.value; else denied++;
    if (release.status === "fulfilled") next.release = release.value; else denied++;
    const activeInstallation = next.installations?.data.attributes.installations.find((row) => row.revoked_at === null);
    if (activeInstallation) {
      const [sync, push, handoffs] = await Promise.allSettled([
        connected.client.getSyncState(activeInstallation.id),
        connected.client.getPushState(activeInstallation.id),
        connected.client.getHandoffsMedia(activeInstallation.id),
      ]);
      if (sync.status === "fulfilled") next.sync = sync.value; else denied++;
      if (push.status === "fulfilled") next.push = push.value; else denied++;
      if (handoffs.status === "fulfilled") next.handoffs = handoffs.value; else denied++;
    }
    setDocuments(next);
    if (!next.overview) {
      setRuntimeState({ loading: false, error: "The mobile overview is not authorized for this role and scope." });
      return;
    }
    setRuntimeState({ loading: false, error: denied > 0 ? `${denied} role-restricted mobile views were withheld; authorized views remain connected.` : "" });
  }, []);

  const acceptRuntime = async (connected: ConnectedMobileRuntime) => {
    setRuntime(connected);
    await loadConnected(connected);
  };

  const connectedView = runtime ? <ConnectedMobileView tab={tab} documents={documents} /> : null;
  const hasConnectedView = tab === "preview" ? Boolean(documents.overview && documents.installations)
    : tab === "roles" || tab === "parity" ? Boolean(documents.journeys)
    : tab === "sync" ? Boolean(documents.sync)
    : tab === "trust" ? Boolean(documents.installations && documents.push)
    : tab === "handoffs" ? Boolean(documents.handoffs)
    : Boolean(documents.release);

  return (
    <div className="mob-workspace">
      <header className="mob-heading">
        <div><span>Phase 9 · Flutter mobile rebuild</span><h1>Mobile command center</h1><p>Journey-complete role experiences with encrypted sync, server-trusted handoffs and explicit release gates.</p></div>
        <div><MobileStatus tone={runtime ? "green" : "amber"}>{runtime ? <><CheckCircle2 size={12} /> {titleCase(documents.overview?.data.attributes.role_scope ?? "Role")} API connected</> : <><ShieldAlert size={12} /> Connected UI ready</>}</MobileStatus><button onClick={() => setRuntimeOpen(true)}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Change role" : "Connect runtime"}</button><button onClick={onOpenDelivery}>Delivery evidence <ChevronRight size={14} /></button></div>
      </header>
      <section className={`ops-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Evidence boundary:</strong> {runtime ? "this session reads only the authenticated user's own installations and role-allowed mobile records. Connected mode never substitutes sample rows." : "the polished phone and operational rows below are rehearsal data until an authorized Laravel runtime is connected."}</span></section>
      {runtimeState.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeState.error}</span></div>}
      <nav className="mob-tabs" aria-label="Mobile rebuild sections">
        {tabs.map(([id, label, Icon]) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span></button>)}
      </nav>
      {runtime && hasConnectedView ? connectedView : runtime ? <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} /> : <>
        {tab === "preview" && <PreviewView role={role} setRole={setRole} />}
        {tab === "roles" && <RolesView />}
        {tab === "sync" && <SyncView />}
        {tab === "trust" && <TrustView />}
        {tab === "handoffs" && <HandoffsView />}
        {tab === "parity" && <ParityView />}
        {tab === "release" && <ReleaseView />}
      </>}
      <MobileRuntimeModal open={runtimeOpen} onClose={() => setRuntimeOpen(false)} onConnected={acceptRuntime} />
    </div>
  );
}
