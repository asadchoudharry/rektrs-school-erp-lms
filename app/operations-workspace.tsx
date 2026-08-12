"use client";

import {
  ArrowRight,
  BadgeCheck,
  BedDouble,
  BookOpenCheck,
  BriefcaseBusiness,
  BusFront,
  Cable,
  CalendarCheck2,
  Check,
  CheckCircle2,
  ChevronRight,
  CircleAlert,
  ClipboardCheck,
  Clock3,
  FileCheck2,
  Fingerprint,
  HeartHandshake,
  IdCard,
  Library,
  LoaderCircle,
  LockKeyhole,
  MapPin,
  MapPinned,
  PackageCheck,
  PackageSearch,
  ReceiptText,
  RefreshCcw,
  ScanLine,
  ShoppingCart,
  ShieldCheck,
  Siren,
  UserPlus,
  UserRoundCheck,
  UsersRound,
  UtensilsCrossed,
  WalletCards,
  Wrench,
  Workflow,
  X,
} from "lucide-react";
import { useCallback, useMemo, useState } from "react";
import type {
  OperationsFrontOfficeDocument,
  OperationsHostelDocument,
  OperationsInventoryDocument,
  OperationsLibraryDocument,
  OperationsOverviewDocument,
  OperationsPeopleDocument,
  OperationsTransportDocument,
} from "../packages/api-contracts/generated/typescript/operations-client";
import type { ConnectedOperationsRuntime, OperationsRuntimeCredentials } from "./operations-runtime";
import { connectOperationsRuntime } from "./operations-runtime";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

type OperationsTab = "command" | "people" | "library" | "transport" | "hostel" | "inventory" | "front-office" | "assurance";
type PayrollState = "Prepared" | "Review ready" | "Approved";
type VisitState = "Expected" | "Checked in" | "Checked out";
type RuntimeState = { loading: boolean; error: string };

const emptyRuntimeState: RuntimeState = { loading: false, error: "" };

const moduleTabs: Record<string, OperationsTab> = {
  hr: "people",
  library: "library",
  transport: "transport",
  hostel: "hostel",
  inventory: "inventory",
};

const tabs: Array<{ id: OperationsTab; label: string; icon: typeof Workflow }> = [
  { id: "command", label: "Command", icon: Workflow },
  { id: "people", label: "People & payroll", icon: BriefcaseBusiness },
  { id: "library", label: "Library", icon: Library },
  { id: "transport", label: "Transport", icon: BusFront },
  { id: "hostel", label: "Hostel", icon: BedDouble },
  { id: "inventory", label: "Inventory", icon: PackageSearch },
  { id: "front-office", label: "Front office", icon: IdCard },
  { id: "assurance", label: "Extended controls", icon: ShieldCheck },
];

function OpsStatus({ children, tone = "blue" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`ops-status ops-${tone}`}>{children}</span>;
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function money(value: number, currency = "PKR"): string {
  return new Intl.NumberFormat("en-PK", { style: "currency", currency, maximumFractionDigits: 0 }).format(value / 100);
}

function OperationsRuntimeModal({ open, onClose, onConnected }: {
  open: boolean;
  onClose: () => void;
  onConnected: (runtime: ConnectedOperationsRuntime) => Promise<void>;
}) {
  const [credentials, setCredentials] = useState<OperationsRuntimeCredentials>({
    baseUrl: defaultRuntimeBaseUrl(), email: "", password: "", mfaCode: "", tenantId: "", institutionId: "", campusId: "",
  });
  const [state, setState] = useState(emptyRuntimeState);
  if (!open) return null;
  const update = (key: keyof OperationsRuntimeCredentials, value: string) => setCredentials((current) => ({ ...current, [key]: value }));
  const submit = async (event: React.FormEvent) => {
    event.preventDefault();
    setState({ loading: true, error: "" });
    try {
      const runtime = await connectOperationsRuntime(credentials);
      await onConnected(runtime);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setState(emptyRuntimeState);
      onClose();
    } catch (cause) {
      setState({ loading: false, error: cause instanceof Error ? cause.message : "Unable to connect school operations." });
    }
  };
  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect HR and school operations runtime">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close runtime connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={submit}>
      <div className="sis-modal-head"><span><Cable size={20} /></span><div><strong>Connect HR & school operations</strong><small>Credentials and token stay only in memory and go directly to your Laravel API.</small></div><button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button></div>
      <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => update("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" value={credentials.email} onChange={(event) => update("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" value={credentials.password} onChange={(event) => update("password", event.target.value)} /></label>
        <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => update("mfaCode", event.target.value)} /></label>
        <label><span>Tenant UUID</span><input required value={credentials.tenantId} onChange={(event) => update("tenantId", event.target.value)} /></label>
        <label><span>Institution UUID</span><input required value={credentials.institutionId} onChange={(event) => update("institutionId", event.target.value)} /></label>
        <label className="wide"><span>Campus UUID</span><input required value={credentials.campusId} onChange={(event) => update("campusId", event.target.value)} /></label>
      </div>
      <div className="sis-form-notice"><LockKeyhole size={16} /><span>No credential or access token is written to local storage, session storage, source files or the hosted review record.</span></div>
      {state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}
      <div className="sis-modal-actions"><button type="button" onClick={onClose}>Cancel</button><button disabled={state.loading}>{state.loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} Connect authorized role</button></div>
    </form>
  </div>;
}

function ConnectedUnavailable({ state, onConnect }: { state: RuntimeState; onConnect: () => void }) {
  return <div className="fin-empty-state panel"><ShieldCheck size={24} /><strong>{state.loading ? "Loading authorized operations view…" : "This role cannot open this view"}</strong><small>{state.error || "The API withheld this section. No rehearsal records were substituted."}</small><button onClick={onConnect}>{state.loading ? <LoaderCircle className="spin" size={15} /> : <Cable size={15} />} Change authorized role</button></div>;
}

function ConnectedCommandView({ document, onTab }: { document: OperationsOverviewDocument; onTab: (tab: OperationsTab) => void }) {
  const data = document.data.attributes;
  const cards = [
    [UsersRound, "Active workforce", data.people.active_employees, `${data.people.pending_leave} leave · ${data.people.payroll_review} payroll review`, "violet", "people"],
    [Library, "Library custody", data.library.loans_open, `${data.library.overdue} overdue · ${data.library.catalog_items} catalogued`, "blue", "library"],
    [BusFront, "Transport riders", data.transport.assigned_riders, `${data.transport.active_routes} routes · ${data.transport.active_vehicles} vehicles`, "green", "transport"],
    [BedDouble, "Hostel residents", data.hostel.active_residents, `${data.hostel.rooms} rooms · ${data.hostel.pending_leave} leave review`, "amber", "hostel"],
    [PackageCheck, "Stock controls", data.inventory.items, `${data.inventory.below_reorder} below reorder · ${data.inventory.review_requisitions} requisitions`, "rose", "inventory"],
    [IdCard, "Front office", data.front_office.on_campus, `${data.front_office.expected_today} expected · ${data.front_office.open_tickets} tickets`, "cyan", "front-office"],
  ] as const;
  return <div className="ops-stack"><section className="ops-kpis">{cards.slice(0, 4).map(([Icon, label, value, detail, tone, tab]) => <button className={`panel ops-kpi ops-kpi-${tone}`} key={label} onClick={() => onTab(tab)}><span><Icon size={19} /></span><small>{label}</small><strong>{value}</strong><p>{detail}</p></button>)}</section><section className="ops-command-grid"><article className="panel ops-priority"><div className="ops-panel-head"><div><h2>Authorized operational queues</h2><p>Live institution and campus-scoped counts; no rehearsal totals</p></div><OpsStatus tone="green">API connected</OpsStatus></div><div className="ops-queue">{cards.slice(4).map(([Icon, label, value, detail, tone, tab]) => <button key={label} onClick={() => onTab(tab)}><span className={`ops-queue-icon ${tone}`}><Icon size={17} /></span><span><strong>{label}</strong><small>{detail}</small></span><em>{value}</em><ChevronRight size={15} /></button>)}</div></article><article className="panel ops-proof"><div className="ops-panel-head"><div><h2>Disclosure boundary</h2><p>Operational reads expose only purpose-limited evidence</p></div><Fingerprint size={20} /></div>{["No bank profiles or artifact paths", "No GPS coordinates or device identities", "No visitor/requester identity hashes", "No guardian destination or welfare narratives"].map((item) => <div className="ops-proof-row" key={item}><span className="green"><CheckCircle2 size={16} /></span><span><strong>{item}</strong></span></div>)}</article></section></div>;
}

function ConnectedPeopleView({ document, runtime, onRefresh }: { document: OperationsPeopleDocument; runtime: ConnectedOperationsRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState);
  const decide = async (kind: "leave" | "payroll", id: string) => { setState({ loading: true, error: "" }); try { if (kind === "leave") await runtime.client.decideEmployeeLeave(id, "approved"); else await runtime.client.decidePayrollRun(id, "approved"); await onRefresh(); setState(emptyRuntimeState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Operations decision failed." }); } };
  const data = document.data.attributes;
  return <div className="ops-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Visible employees", data.employees.length, "Institution/campus scoped", "violet"], ["Leave queue", data.leave_requests.filter((row) => row.status === "pending").length, "Balance snapshots preserved", "amber"], ["Payroll runs", data.payroll_runs.length, "Integer minor-unit totals", "blue"], ["Benefit records", data.benefit_enrollments.length, "Provider references withheld", "green"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Employee lifecycle register</h2><p>Authorized role directory without contact or document hashes</p></div><OpsStatus tone="green">{document.meta?.total ?? data.employees.length} total</OpsStatus></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Employee</th><th>ID</th><th>Department</th><th>Designation</th><th>Status</th></tr></thead><tbody>{data.employees.map((employee) => <tr key={employee.id}><td><strong>{employee.display_name}</strong></td><td><code>{employee.employee_number}</code></td><td>{titleCase(employee.department_code)}</td><td>{titleCase(employee.designation_code)}</td><td><OpsStatus tone={employee.status === "active" ? "green" : "amber"}>{titleCase(employee.status)}</OpsStatus></td></tr>)}</tbody></table></div>{data.employees.length === 0 && <div className="fin-empty-state"><UsersRound size={22} /><strong>No employees visible</strong><small>No employee belongs to this authorized institution/campus scope.</small></div>}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Decision queues</h2><p>Maker-checker authorities come from the API</p></div><ClipboardCheck size={20} /></div>{data.leave_requests.slice(0, 4).map((leave) => <div className="ops-mini-row" key={leave.id}><span><strong>{leave.employee_name}</strong><small>{titleCase(leave.leave_type)} · {leave.starts_on}</small></span><OpsStatus tone={leave.status === "pending" ? "amber" : "green"}>{titleCase(leave.status)}</OpsStatus>{leave.status === "pending" && <button disabled={!data.capabilities.approve_leave || state.loading} onClick={() => decide("leave", leave.id)}>Approve</button>}</div>)}{data.payroll_runs.slice(0, 3).map((run) => <div className="ops-mini-row" key={run.id}><span><strong>{money(run.net_minor)}</strong><small>{run.employee_count} employees · {run.run_key}</small></span><OpsStatus tone={run.status === "approved" ? "green" : "violet"}>{titleCase(run.status)}</OpsStatus>{run.status !== "approved" && <button disabled={!data.capabilities.approve_payroll || state.loading} onClick={() => decide("payroll", run.id)}>Approve</button>}</div>)}</article></section></div>;
}

function ConnectedLibraryView({ document }: { document: OperationsLibraryDocument }) {
  const data = document.data.attributes;
  return <div className="ops-stack"><section className="ops-kpis">{[["Catalog copies", document.meta?.total ?? data.items.length, "Authorized catalog", "violet"], ["Open loans", data.loans.filter((row) => !row.returned_at).length, "Accession custody", "blue"], ["Reservations", data.reservations.filter((row) => ["queued", "ready"].includes(row.status)).length, "Fair queue position", "amber"], ["Overdue now", data.loans.filter((row) => !row.returned_at && new Date(row.due_at) < new Date()).length, "Policy review", "rose"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Connected circulation register</h2><p>Real item and loan custody; return evidence requires the governed command form</p></div><BookOpenCheck size={20} /></div>{data.loans.slice(0, 8).map((loan) => <div className="ops-loan-card" key={loan.id}><span className="ops-book-cover"><BookOpenCheck size={24} /></span><span><small>{loan.accession_number} · {titleCase(loan.borrower_type)}</small><strong>{loan.title}</strong><p>Due {new Date(loan.due_at).toLocaleDateString("en-PK")} · fine {money(loan.fine_minor)}</p></span><OpsStatus tone={loan.returned_at ? "green" : "blue"}>{titleCase(loan.status)}</OpsStatus></div>)}{data.loans.length === 0 && <div className="fin-empty-state"><Library size={22} /><strong>No loans visible</strong><small>The authorized circulation scope has no loan records.</small></div>}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Reservation queue</h2><p>Borrower references remain pseudonymous</p></div><Clock3 size={20} /></div>{data.reservations.slice(0, 8).map((reservation) => <div className="ops-mini-row" key={reservation.id}><span><strong>Item {reservation.library_item_id.slice(0, 8)}…</strong><small>{titleCase(reservation.borrower_type)}</small></span><em>#{reservation.queue_position}</em><OpsStatus tone={reservation.status === "ready" ? "green" : "amber"}>{titleCase(reservation.status)}</OpsStatus></div>)}</article></section></div>;
}

function ConnectedTransportView({ document }: { document: OperationsTransportDocument }) {
  const data = document.data.attributes;
  return <div className="ops-stack"><section className="ops-kpis">{[["Routes", data.routes.length, "Institution/campus scoped", "violet"], ["Vehicles", data.vehicles.length, "Registration hashes withheld", "green"], ["Assigned riders", data.assignments.length, "Guardian authority enforced", "blue"], ["Maintenance", data.maintenance_orders.length, "Inspection evidence", "amber"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Routes & rider custody</h2><p>Authorized rider roster; guardian and device hashes never leave the API</p></div><BusFront size={20} /></div>{data.routes.map((route) => <div className="ops-evidence-row" key={route.id}><span><strong>{route.route_code} · {route.name}</strong><small>{data.assignments.filter((row) => row.transport_route_id === route.id && row.status === "active").length} riders · capacity {route.capacity}</small></span><OpsStatus tone={route.status === "active" ? "green" : "amber"}>{titleCase(route.status)}</OpsStatus></div>)}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Device/provider boundary</h2><p>Raw GPS positions and device identities are ingestion-only</p></div><ShieldCheck size={20} /></div>{data.location_receipts.slice(0, 6).map((receipt) => <div className="ops-mini-row" key={receipt.id}><span><strong>Vehicle {receipt.transport_vehicle_id.slice(0, 8)}…</strong><small>{new Date(receipt.occurred_at).toLocaleString("en-PK")} · ±{receipt.precision_meters}m</small></span><OpsStatus tone="green">{titleCase(receipt.status)}</OpsStatus></div>)}<button className="ops-primary-button" disabled><LockKeyhole size={15} /> Device ingestion only</button></article></section></div>;
}

function ConnectedHostelView({ document, runtime, onRefresh }: { document: OperationsHostelDocument; runtime: ConnectedOperationsRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState); const data = document.data.attributes;
  const approve = async (id: string) => { setState({ loading: true, error: "" }); try { await runtime.client.decideHostelLeave(id, "approved"); await onRefresh(); setState(emptyRuntimeState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Hostel leave decision failed." }); } };
  return <div className="ops-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Rooms", data.rooms.length, "Capacity governed", "violet"], ["Residents", data.allocations.filter((row) => !row.check_out_at).length, "Active allocations", "green"], ["Leave queue", data.leave_requests.filter((row) => row.status === "pending").length, "Guardian evidence withheld", "amber"], ["Welfare queue", data.welfare_queue.filter((row) => row.status === "open").length, "Narratives restricted", "rose"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Residence allocation register</h2><p>Student, room, bed and checkout state</p></div><BedDouble size={20} /></div>{data.allocations.slice(0, 10).map((row) => <div className="ops-evidence-row" key={row.id}><span><strong>{row.given_name} {row.family_name}</strong><small>{row.student_number} · bed {row.bed_code}</small></span><OpsStatus tone={row.check_out_at ? "amber" : "green"}>{row.check_out_at ? "Checked out" : "Resident"}</OpsStatus></div>)}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Guardian-evidenced leave</h2><p>Destination and guardian hashes remain hidden</p></div><CalendarCheck2 size={20} /></div>{data.leave_requests.slice(0, 8).map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{row.given_name} {row.family_name}</strong><small>{new Date(row.departs_at).toLocaleString("en-PK")}</small></span><OpsStatus tone={row.status === "pending" ? "amber" : "green"}>{titleCase(row.status)}</OpsStatus>{row.status === "pending" && <button disabled={!data.capabilities.approve_hostel_leave || state.loading} onClick={() => approve(row.id)}>Approve</button>}</div>)}</article></section></div>;
}

function ConnectedInventoryView({ document, runtime, onRefresh }: { document: OperationsInventoryDocument; runtime: ConnectedOperationsRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState); const data = document.data.attributes;
  const approve = async (id: string) => { setState({ loading: true, error: "" }); try { await runtime.client.decideProcurementRequisition(id, "approved"); await onRefresh(); setState(emptyRuntimeState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Procurement decision failed." }); } };
  return <div className="ops-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Stock items", document.meta?.total ?? data.items.length, "Live store balances", "violet"], ["Below reorder", data.items.filter((row) => row.quantity_on_hand <= row.reorder_level).length, "Policy thresholds", "rose"], ["Requisitions", data.requisitions.filter((row) => row.status === "review_ready").length, "Maker-checker queue", "amber"], ["Fixed assets", data.assets.length, "Serial hashes withheld", "green"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Connected stock register</h2><p>Integer quantity, unit and reorder controls</p></div><PackageCheck size={20} /></div><div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Item</th><th>Store</th><th>On hand</th><th>Reorder</th><th>Status</th></tr></thead><tbody>{data.items.map((item) => <tr key={item.id}><td><strong>{item.item_code} · {item.name}</strong></td><td>{item.store_code}</td><td>{item.quantity_on_hand} {item.unit_code}</td><td>{item.reorder_level}</td><td><OpsStatus tone={item.quantity_on_hand <= item.reorder_level ? "rose" : "green"}>{item.quantity_on_hand <= item.reorder_level ? "Reorder" : titleCase(item.status)}</OpsStatus></td></tr>)}</tbody></table></div></article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Procurement review</h2><p>Server-derived status and integer totals</p></div><ShoppingCart size={20} /></div>{data.requisitions.slice(0, 8).map((row) => <div className="ops-mini-row" key={row.id}><span><strong>{money(row.total_minor, row.currency)}</strong><small>{row.department_code} · {row.purpose}</small></span><OpsStatus tone={row.status === "review_ready" ? "amber" : "green"}>{titleCase(row.status)}</OpsStatus>{row.status === "review_ready" && <button disabled={!data.capabilities.approve_requisition || state.loading} onClick={() => approve(row.id)}>Approve</button>}</div>)}</article></section></div>;
}

function ConnectedFrontOfficeView({ document, runtime, onRefresh }: { document: OperationsFrontOfficeDocument; runtime: ConnectedOperationsRuntime; onRefresh: () => Promise<void> }) {
  const [state, setState] = useState(emptyRuntimeState); const data = document.data.attributes;
  const transition = async (id: string, status: string) => { setState({ loading: true, error: "" }); try { const evidence = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(`visit-transition|${id}|${status}`)).then((buffer) => Array.from(new Uint8Array(buffer)).map((byte) => byte.toString(16).padStart(2, "0")).join("")); await runtime.client.transitionFrontOfficeVisit(id, status === "expected" ? "checked_in" : "checked_out", evidence); await onRefresh(); setState(emptyRuntimeState); } catch (cause) { setState({ loading: false, error: cause instanceof Error ? cause.message : "Visit transition failed." }); } };
  return <div className="ops-stack">{state.error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{state.error}</span></div>}<section className="ops-kpis">{[["Expected", data.visits.filter((row) => row.status === "expected").length, "Purpose-limited appointments", "violet"], ["On campus", data.visits.filter((row) => row.status === "checked_in").length, "Allowed-area evidence", "green"], ["Open tickets", data.service_tickets.filter((row) => !row.resolved_at).length, "Requester identity withheld", "amber"], ["Privacy fields", "0", "Identity hashes disclosed", "blue"]].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={String(label)}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}</section><section className="ops-two-column"><article className="panel ops-table-panel"><div className="ops-panel-head"><div><h2>Visitor control</h2><p>Visitor identity and contact hashes remain outside this read model</p></div><IdCard size={20} /></div>{data.visits.slice(0, 10).map((visit) => <div className="ops-visitor-card" key={visit.id}><span className="ops-visitor-icon"><UserRoundCheck size={22} /></span><span><small>{visit.gate_pass_number} · {titleCase(visit.purpose_code)}</small><strong>{visit.host_name ?? "Authorized campus host"}</strong><p>{visit.allowed_areas.join(" → ") || "Reception"} · {new Date(visit.expected_at).toLocaleString("en-PK")}</p></span><OpsStatus tone={visit.status === "checked_out" ? "green" : visit.status === "checked_in" ? "blue" : "violet"}>{titleCase(visit.status)}</OpsStatus>{visit.status !== "checked_out" && <button disabled={!data.capabilities.transition_visit || state.loading} onClick={() => transition(visit.id, visit.status)}>{visit.status === "expected" ? "Check in" : "Check out"}</button>}</div>)}</article><article className="panel ops-action-card"><div className="ops-panel-head"><div><h2>Service queue</h2><p>No requester hash or narrative disclosed</p></div><Wrench size={20} /></div>{data.service_tickets.slice(0, 8).map((ticket) => <div className="ops-mini-row" key={ticket.id}><span><strong>{titleCase(ticket.category)}</strong><small>{titleCase(ticket.priority)} · due {ticket.due_at ? new Date(ticket.due_at).toLocaleString("en-PK") : "by policy"}</small></span><OpsStatus tone={ticket.status === "resolved" ? "green" : "amber"}>{titleCase(ticket.status)}</OpsStatus></div>)}</article></section></div>;
}

function ConnectedAssuranceView({ documents }: { documents: Array<unknown | null> }) {
  return <div className="ops-stack"><section className="ops-control-summary panel"><div><span><ShieldCheck size={19} /></span><div><small>CONNECTED OPERATIONS ASSURANCE</small><strong>{documents.filter(Boolean).length}/7 authorized read models loaded</strong><p>Runtime views fail closed independently; a denied domain never falls back to rehearsal data.</p></div></div><div><OpsStatus tone="green">Minimum disclosure</OpsStatus><OpsStatus tone="amber">Execution external</OpsStatus></div></section><section className="ops-assurance-grid">{[[Siren, "Device/provider isolation", "GPS, RFID, scanner, bank and artifact providers remain ingestion or worker boundaries."], [Fingerprint, "Sensitive references withheld", "No raw device, visitor, requester, guardian, bank-profile or storage reference is returned."], [BadgeCheck, "Runtime acceptance pending", "PostgreSQL, Valkey, provider fixtures, approved data and authenticated UAT remain external gates."]].map(([Icon, title, detail]) => { const IconComponent = Icon as typeof Siren; return <article className="panel" key={String(title)}><IconComponent size={20} /><span><strong>{String(title)}</strong><small>{String(detail)}</small></span><OpsStatus tone="green">Enforced</OpsStatus></article>; })}</section></div>;
}

function CommandView({ onTab }: { onTab: (tab: OperationsTab) => void }) {
  const cards = [
    { icon: UsersRound, label: "Active workforce", value: "186", detail: "12 departments · 4 open roles", tone: "violet" },
    { icon: Library, label: "Items on loan", value: "1,284", detail: "43 overdue · 17 reserved", tone: "blue" },
    { icon: BusFront, label: "Riders in transit", value: "612", detail: "18 routes · 96% on time", tone: "green" },
    { icon: BedDouble, label: "Hostel occupancy", value: "286", detail: "91.7% · 26 beds open", tone: "amber" },
  ];
  const queues: Array<{ tab: OperationsTab; icon: typeof Workflow; title: string; detail: string; count: string; tone: string }> = [
    { tab: "people", icon: WalletCards, title: "July payroll review", detail: "186 employees · PKR 12.84M", count: "1", tone: "violet" },
    { tab: "library", icon: BookOpenCheck, title: "Overdue circulation", detail: "43 loans · 12 grace periods expired", count: "43", tone: "blue" },
    { tab: "transport", icon: ShieldCheck, title: "Transport safety", detail: "2 document expiries · 1 missed scan", count: "3", tone: "rose" },
    { tab: "hostel", icon: BedDouble, title: "Allocation approvals", detail: "8 new residents · 2 room changes", count: "10", tone: "amber" },
    { tab: "inventory", icon: PackageCheck, title: "Stock custody", detail: "7 requisitions · 4 below reorder", count: "11", tone: "green" },
    { tab: "front-office", icon: IdCard, title: "Expected visitors", detail: "6 appointments · 2 dispatches", count: "8", tone: "cyan" },
  ];

  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {cards.map(({ icon: Icon, label, value, detail, tone }) => (
          <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}>
            <span><Icon size={19} /></span>
            <small>{label}</small>
            <strong>{value}</strong>
            <p>{detail}</p>
          </article>
        ))}
      </section>
      <section className="ops-command-grid">
        <article className="panel ops-priority">
          <div className="ops-panel-head">
            <div><h2>Operational control queue</h2><p>Custody, money and safety changes requiring human review</p></div>
            <OpsStatus tone="rose">76 open</OpsStatus>
          </div>
          <div className="ops-queue">
            {queues.map(({ tab, icon: Icon, title, detail, count, tone }) => (
              <button key={title} onClick={() => onTab(tab)}>
                <span className={`ops-queue-icon ${tone}`}><Icon size={17} /></span>
                <span><strong>{title}</strong><small>{detail}</small></span>
                <em>{count}</em><ChevronRight size={15} />
              </button>
            ))}
          </div>
        </article>
        <article className="panel ops-proof">
          <div className="ops-panel-head"><div><h2>Today&apos;s control evidence</h2><p>Replay-safe events across campus operations</p></div><Fingerprint size={20} /></div>
          {[
            ["Payroll control total", "PKR 12,840,250", "Separate approver", "violet"],
            ["Boarding scans", "1,142 / 1,148", "6 review events", "green"],
            ["Library circulation", "184 movements", "0 duplicate keys", "blue"],
            ["Stock movements", "39 posted", "4 below reorder", "amber"],
          ].map(([label, value, detail, tone]) => (
            <div className="ops-proof-row" key={label}>
              <span className={tone}><CheckCircle2 size={16} /></span>
              <span><small>{label}</small><strong>{value}</strong></span><em>{detail}</em>
            </div>
          ))}
        </article>
      </section>
    </div>
  );
}

function PeopleView() {
  const [payroll, setPayroll] = useState<PayrollState>("Prepared");
  const next = payroll === "Prepared" ? "Review ready" : "Approved";
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Active employees", "186", "3 onboarding", "violet"],
          ["Present today", "174", "93.5%", "green"],
          ["Leave requests", "12", "5 need review", "amber"],
          ["Payroll total", "PKR 12.84M", payroll, "blue"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Employee lifecycle register</h2><p>Employment identity, role and append-only lifecycle evidence</p></div><button className="ops-soft-button"><UserRoundCheck size={15} /> Add employee</button></div>
          <div className="ops-table-wrap"><table className="ops-table"><thead><tr><th>Employee</th><th>ID</th><th>Role</th><th>Status</th><th>Evidence</th></tr></thead><tbody>
            {[
              ["Ayesha Iqbal", "EMP-0042", "Senior Teacher", "Active", "Contract verified"],
              ["Usman Tariq", "EMP-0061", "Teacher", "Active", "Onboarding complete"],
              ["Naveed Akhtar", "EMP-0108", "Driver", "Review", "License expires in 18d"],
              ["Sana Rauf", "EMP-0124", "Librarian", "Active", "Shift assigned"],
            ].map(([name, id, role, status, evidence]) => <tr key={id}><td><strong>{name}</strong></td><td><code>{id}</code></td><td>{role}</td><td><OpsStatus tone={status === "Active" ? "green" : "amber"}>{status}</OpsStatus></td><td>{evidence}</td></tr>)}
          </tbody></table></div>
        </article>
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>July payroll run</h2><p>Period locked · integer minor-unit calculations</p></div><ReceiptText size={20} /></div>
          <div className="ops-payroll-total"><small>Control total</small><strong>PKR 12,840,250</strong><span>Gross 14.18M · deductions 1.34M</span></div>
          {["186 employee entries", "0 negative net-pay entries", "Attendance snapshot 98c4…20fa", "Prepared by Sana Rauf"].map((item) => <p className="ops-check" key={item}><Check size={14} />{item}</p>)}
          <div className="ops-state-line"><OpsStatus tone={payroll === "Approved" ? "green" : "violet"}>{payroll}</OpsStatus><ArrowRight size={15} /><span>{payroll === "Approved" ? "Immutable approval receipt issued" : `${next} requires a different actor`}</span></div>
          <button className="ops-primary-button" disabled={payroll === "Approved"} onClick={() => setPayroll(next)}>{payroll === "Prepared" ? "Submit for review" : payroll === "Review ready" ? "Approve payroll run" : "Payroll approved"}<ChevronRight size={15} /></button>
        </article>
      </section>
    </div>
  );
}

function LibraryView() {
  const [loanState, setLoanState] = useState("Issued");
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Catalog copies", "18,420", "14,238 available", "violet"],
          ["On loan", "1,284", "43 overdue", "blue"],
          ["Reservations", "17", "6 ready", "amber"],
          ["Today", "184", "issues + returns", "green"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Circulation desk</h2><p>Accession-level custody and due-date controls</p></div><button className="ops-soft-button"><ScanLine size={15} /> Scan barcode</button></div>
          <div className="ops-loan-card">
            <span className="ops-book-cover"><BookOpenCheck size={28} /></span>
            <span><small>ACC-009842 · ISBN 978-969-35-2044</small><strong>Physics for Secondary Schools</strong><p>Issued to Maryam Noor · Grade 9-A · due 12 Aug 2026</p></span>
            <OpsStatus tone={loanState === "Returned" ? "green" : "blue"}>{loanState}</OpsStatus>
          </div>
          <button className="ops-primary-button" disabled={loanState === "Returned"} onClick={() => setLoanState("Returned")}>{loanState === "Returned" ? "Return receipt recorded" : "Record return"}<ChevronRight size={15} /></button>
        </article>
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>Overdue review</h2><p>Grace periods and policy-derived fines</p></div><Clock3 size={20} /></div>
          {[
            ["Areeba Zahid", "Computer Fundamentals", "6 days", "PKR 120"],
            ["Ahmed Raza", "Urdu Adab · Vol 2", "4 days", "Grace"],
            ["Hassan Ali", "Atlas of the World", "12 days", "PKR 300"],
          ].map(([name, title, days, fine]) => <div className="ops-mini-row" key={name}><span><strong>{name}</strong><small>{title}</small></span><em>{days}</em><OpsStatus tone={fine === "Grace" ? "blue" : "amber"}>{fine}</OpsStatus></div>)}
          <button className="ops-soft-button wide">Open governed overdue queue <ArrowRight size={15} /></button>
        </article>
      </section>
    </div>
  );
}

function TransportView() {
  const [boarded, setBoarded] = useState(34);
  const riders = 38;
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Active routes", "18", "612 assigned riders", "violet"],
          ["Trips today", "36", "96% on time", "green"],
          ["Safety reviews", "3", "1 missed scan", "rose"],
          ["Documents", "2", "expire within 30d", "amber"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>Route R-07 · Morning pickup</h2><p>Vehicle LEA-7621 · driver Naveed Akhtar</p></div><BusFront size={21} /></div>
          <div className="ops-route-progress"><span><strong>{boarded}/{riders}</strong><small>boarded</small></span><i><b style={{ width: `${(boarded / riders) * 100}%` }} /></i></div>
          {["Canal View Stop", "Model Town Gate", "School arrival"].map((stop, index) => <div className="ops-stop" key={stop}><span>{index + 1}</span><strong>{stop}</strong><em>{["07:12", "07:28", "07:51 ETA"][index]}</em></div>)}
          <button className="ops-primary-button" disabled={boarded === riders} onClick={() => setBoarded((value) => Math.min(value + 1, riders))}><ScanLine size={15} />{boarded === riders ? "Roster complete" : "Record replay-safe boarding event"}</button>
        </article>
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Safety evidence</h2><p>Vehicle, guardian permission and device receipts</p></div><ShieldCheck size={20} /></div>
          {[
            ["Capacity check", "38 / 42", "Passed", "green"],
            ["Driver license", "18 days to expiry", "Review", "amber"],
            ["Guardian permissions", "38 verified", "Passed", "green"],
            ["Device replay", "0 duplicate events", "Passed", "green"],
          ].map(([label, detail, status, tone]) => <div className="ops-evidence-row" key={label}><span><strong>{label}</strong><small>{detail}</small></span><OpsStatus tone={tone}>{status}</OpsStatus></div>)}
        </article>
      </section>
    </div>
  );
}

function HostelView() {
  const [allocated, setAllocated] = useState(false);
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Residents", "286", "4 hostels", "violet"],
          ["Available beds", allocated ? "25" : "26", "8 pending requests", "green"],
          ["Leave requests", "11", "4 guardian verified", "amber"],
          ["Welfare flags", "2", "Warden review", "rose"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Bed allocation review</h2><p>No overlapping resident or bed assignments</p></div><BedDouble size={20} /></div>
          <div className="ops-allocation">
            <span><small>Resident</small><strong>Hafsa Iqbal · STU-1048</strong><p>Guardian consent verified · 28 Jul 2026</p></span>
            <ArrowRight size={18} />
            <span><small>Placement</small><strong>Girls Hostel A · Room 204 · Bed B</strong><p>Check-in planned 03 Aug 2026</p></span>
          </div>
          <button className="ops-primary-button" disabled={allocated} onClick={() => setAllocated(true)}>{allocated ? <CheckCircle2 size={15} /> : <BedDouble size={15} />}{allocated ? "Allocation receipt issued" : "Approve bed allocation"}</button>
        </article>
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>Residence controls</h2><p>Occupancy, safeguarding and clearance</p></div><ClipboardCheck size={20} /></div>
          {[
            ["Room 204 capacity", allocated ? "4 / 4" : "3 / 4", allocated ? "Full" : "Open", allocated ? "amber" : "green"],
            ["Guardian evidence", "Hash 2fc1…9db8", "Verified", "green"],
            ["Hostel fee link", "Family ledger FA-0084", "Linked", "blue"],
            ["Prior allocation", "None active", "Passed", "green"],
          ].map(([label, detail, status, tone]) => <div className="ops-evidence-row" key={label}><span><strong>{label}</strong><small>{detail}</small></span><OpsStatus tone={tone}>{status}</OpsStatus></div>)}
        </article>
      </section>
    </div>
  );
}

function InventoryView() {
  const [movement, setMovement] = useState("Review ready");
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Stock items", "3,842", "18 stores", "violet"],
          ["Below reorder", "4", "2 critical", "rose"],
          ["Open requisitions", "7", "PKR 248K", "amber"],
          ["Movements today", "39", "0 replay conflicts", "green"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Inventory movement</h2><p>Integer quantity, custody purpose and idempotency identity</p></div><PackageCheck size={20} /></div>
          <div className="ops-form-grid">
            <label><span>Item</span><strong>LAB-CHEM-250 · Beaker 250ml</strong></label>
            <label><span>Movement</span><strong>Issue · Science Lab</strong></label>
            <label><span>Quantity</span><strong>24 EA</strong></label>
            <label><span>Available after</span><strong>136 EA</strong></label>
          </div>
          <div className="ops-state-line"><OpsStatus tone={movement === "Posted" ? "green" : "violet"}>{movement}</OpsStatus><span>{movement === "Posted" ? "Immutable stock receipt 31f2…0ca9" : "Requester cannot approve own movement"}</span></div>
          <button className="ops-primary-button" disabled={movement === "Posted"} onClick={() => setMovement("Posted")}>{movement === "Posted" ? "Movement posted" : "Approve & post movement"}<ChevronRight size={15} /></button>
        </article>
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>Reorder watch</h2><p>Policy thresholds and assigned stores</p></div><RefreshCcw size={20} /></div>
          {[
            ["Printer toner 85A", "6 / min 12", "Admin Store", "rose"],
            ["First aid refill", "3 / min 8", "Clinic Store", "rose"],
            ["A4 paper 80gsm", "18 / min 25", "Central Store", "amber"],
            ["Whiteboard marker", "42 / min 50", "Academic Store", "amber"],
          ].map(([item, stock, store, tone]) => <div className="ops-mini-row" key={item}><span><strong>{item}</strong><small>{store}</small></span><OpsStatus tone={tone}>{stock}</OpsStatus></div>)}
        </article>
      </section>
    </div>
  );
}

function FrontOfficeView() {
  const [visit, setVisit] = useState<VisitState>("Expected");
  const next: Record<VisitState, VisitState> = { Expected: "Checked in", "Checked in": "Checked out", "Checked out": "Checked out" };
  return (
    <div className="ops-stack">
      <section className="ops-kpis">
        {[
          ["Expected today", "6", "4 pre-verified", "violet"],
          ["On campus", visit === "Checked in" ? "4" : "3", "All passes valid", "green"],
          ["Postal dispatch", "2", "1 awaiting receipt", "blue"],
          ["Service requests", "9", "3 due today", "amber"],
        ].map(([label, value, detail, tone]) => <article className={`panel ops-kpi ops-kpi-${tone}`} key={label}><small>{label}</small><strong>{value}</strong><p>{detail}</p></article>)}
      </section>
      <section className="ops-two-column">
        <article className="panel ops-table-panel">
          <div className="ops-panel-head"><div><h2>Visitor control</h2><p>Hashed identity, consent, host and gate-pass evidence</p></div><IdCard size={20} /></div>
          <div className="ops-visitor-card">
            <span className="ops-visitor-icon"><UserRoundCheck size={24} /></span>
            <span><small>VIS-2026-0184 · Appointment</small><strong>Guardian meeting · Grade 8-A</strong><p>Host: Ayesha Iqbal · identity hash 6a81…11dc</p></span>
            <OpsStatus tone={visit === "Checked out" ? "green" : visit === "Checked in" ? "blue" : "violet"}>{visit}</OpsStatus>
          </div>
          <div className="ops-form-grid"><label><span>Gate pass</span><strong>GP-260728-084</strong></label><label><span>Allowed area</span><strong>Reception → Meeting Room 2</strong></label><label><span>Retention</span><strong>90 days</strong></label><label><span>Consent</span><strong>Notice acknowledged</strong></label></div>
          <button className="ops-primary-button" disabled={visit === "Checked out"} onClick={() => setVisit(next[visit])}>{visit === "Expected" ? "Check visitor in" : visit === "Checked in" ? "Check visitor out" : "Visit receipt complete"}<ChevronRight size={15} /></button>
        </article>
        <article className="panel ops-action-card">
          <div className="ops-panel-head"><div><h2>Desk activity</h2><p>Purpose-limited operational receipts</p></div><FileCheck2 size={20} /></div>
          {[
            ["09:12", "Courier dispatch", "Receipt pending", "amber"],
            ["09:35", "Parent appointment", "Checked out", "green"],
            ["10:05", "Vendor service visit", "On campus", "blue"],
            ["10:20", "Certificate collection", "Expected", "violet"],
          ].map(([time, title, status, tone]) => <div className="ops-mini-row" key={`${time}-${title}`}><em>{time}</em><span><strong>{title}</strong><small>Reception desk</small></span><OpsStatus tone={tone}>{status}</OpsStatus></div>)}
        </article>
      </section>
    </div>
  );
}

function ExtendedControlsView() {
  const [recruitment, setRecruitment] = useState("Screening");
  const [leave, setLeave] = useState("Pending");
  const [bankExport, setBankExport] = useState("Approval ready");
  const [reservation, setReservation] = useState("Queued · #1");
  const [location, setLocation] = useState("Provider received");
  const [hostelLeave, setHostelLeave] = useState("Guardian verified");
  const [procurement, setProcurement] = useState("Review ready");
  const [ticket, setTicket] = useState("Open");

  const controls = [
    {
      icon: UserPlus,
      title: "Recruitment pipeline",
      detail: "Candidate references stay hashed; documents are checksum-bound.",
      metric: "4 open roles · 28 applicants",
      state: recruitment,
      next: "Interview panel",
      action: () => setRecruitment("Interview panel"),
      tone: "violet",
    },
    {
      icon: CalendarCheck2,
      title: "Leave & benefits",
      detail: "Balance snapshot, overlapping dates and separate approver enforced.",
      metric: "12 leave · 186 benefit records",
      state: leave,
      next: "Approved",
      action: () => setLeave("Approved"),
      tone: "green",
    },
    {
      icon: WalletCards,
      title: "Payroll bank artifact",
      detail: "Approved payroll only; purpose-limited, expiring and checksummed.",
      metric: "PKR 12.84M · 186 entries",
      state: bankExport,
      next: "Queued securely",
      action: () => setBankExport("Queued securely"),
      tone: "blue",
    },
    {
      icon: BookOpenCheck,
      title: "Reservations & fines",
      detail: "Fair queue position and immutable charge, waiver or payment entries.",
      metric: "17 reservations · PKR 4,860",
      state: reservation,
      next: "Ready for pickup",
      action: () => setReservation("Ready for pickup"),
      tone: "amber",
    },
    {
      icon: MapPinned,
      title: "GPS & fleet maintenance",
      detail: "Replay-safe coarse location evidence with explicit retention window.",
      metric: "18 vehicles · 2 service due",
      state: location,
      next: "Evidence accepted",
      action: () => setLocation("Evidence accepted"),
      tone: "cyan",
    },
    {
      icon: HeartHandshake,
      title: "Hostel welfare & meals",
      detail: "Guardian-evidenced leave, safeguarded cases and meal receipts.",
      metric: "11 leave · 2 welfare flags",
      state: hostelLeave,
      next: "Leave approved",
      action: () => setHostelLeave("Leave approved"),
      tone: "rose",
    },
    {
      icon: ShoppingCart,
      title: "Procurement & assets",
      detail: "Integer line totals, maker-checker approval and custody history.",
      metric: "7 requisitions · 1,248 assets",
      state: procurement,
      next: "Approved",
      action: () => setProcurement("Approved"),
      tone: "violet",
    },
    {
      icon: Wrench,
      title: "Service desk",
      detail: "Privacy-safe requester identity, SLA due time and retention policy.",
      metric: "9 open · 3 due today",
      state: ticket,
      next: "Assigned",
      action: () => setTicket("Assigned"),
      tone: "green",
    },
  ];

  return (
    <div className="ops-stack">
      <section className="ops-control-summary panel">
        <div>
          <span><ShieldCheck size={19} /></span>
          <div><small>Phase 7 completion controls</small><strong>Extended operations assurance</strong><p>Every money, safety, custody and privacy change keeps an idempotency identity, separate decision evidence and tenant boundary.</p></div>
        </div>
        <div>
          <OpsStatus tone="green">24 controls passed</OpsStatus>
          <OpsStatus tone="amber">5 runtime gates</OpsStatus>
        </div>
      </section>
      <section className="ops-control-grid">
        {controls.map(({ icon: Icon, title, detail, metric, state, next, action, tone }) => (
          <article className="panel ops-control-card" key={title}>
            <div className="ops-control-head">
              <span className={`ops-queue-icon ${tone}`}><Icon size={18} /></span>
              <OpsStatus tone={state === next || state.includes("approved") || state.includes("accepted") ? "green" : tone}>{state}</OpsStatus>
            </div>
            <h2>{title}</h2>
            <p>{detail}</p>
            <strong>{metric}</strong>
            <button disabled={state === next} onClick={action}>
              {state === next ? <CheckCircle2 size={14} /> : <ArrowRight size={14} />}
              {state === next ? "Receipt recorded" : next}
            </button>
          </article>
        ))}
      </section>
      <section className="ops-assurance-grid">
        <article className="panel">
          <Siren size={20} />
          <span><strong>Safety evidence</strong><small>GPS/device events, vehicle maintenance, hostel welfare and allowed-area policies.</small></span>
          <OpsStatus tone="green">Enforced</OpsStatus>
        </article>
        <article className="panel">
          <UtensilsCrossed size={20} />
          <span><strong>Residence care</strong><small>Leave, welfare and meal identities preserve safeguarding without exposing sensitive notes.</small></span>
          <OpsStatus tone="green">Governed</OpsStatus>
        </article>
        <article className="panel">
          <Fingerprint size={20} />
          <span><strong>Migration review</strong><small>Legacy staff, routes, books, hostel, stock and visitors reconcile to reversible IDs.</small></span>
          <OpsStatus tone="amber">Runtime pending</OpsStatus>
        </article>
      </section>
    </div>
  );
}

export default function OperationsWorkspace({
  activeModule,
  onOpenDelivery,
}: {
  activeModule: string;
  onOpenDelivery: () => void;
}) {
  const [tab, setTab] = useState<OperationsTab>(moduleTabs[activeModule] ?? "command");
  const [runtime, setRuntime] = useState<ConnectedOperationsRuntime | null>(null);
  const [runtimeOpen, setRuntimeOpen] = useState(false);
  const [runtimeState, setRuntimeState] = useState(emptyRuntimeState);
  const [overview, setOverview] = useState<OperationsOverviewDocument | null>(null);
  const [peopleDocument, setPeopleDocument] = useState<OperationsPeopleDocument | null>(null);
  const [libraryDocument, setLibraryDocument] = useState<OperationsLibraryDocument | null>(null);
  const [transportDocument, setTransportDocument] = useState<OperationsTransportDocument | null>(null);
  const [hostelDocument, setHostelDocument] = useState<OperationsHostelDocument | null>(null);
  const [inventoryDocument, setInventoryDocument] = useState<OperationsInventoryDocument | null>(null);
  const [frontOfficeDocument, setFrontOfficeDocument] = useState<OperationsFrontOfficeDocument | null>(null);
  const title = useMemo(() => tabs.find((item) => item.id === tab)?.label ?? "Operations", [tab]);

  const loadAll = useCallback(async (activeRuntime: ConnectedOperationsRuntime) => {
    setRuntimeState({ loading: true, error: "" });
    const results = await Promise.allSettled([
      activeRuntime.client.getOverview(), activeRuntime.client.getPeople({ perPage: 100 }),
      activeRuntime.client.getLibrary({ perPage: 100 }), activeRuntime.client.getTransport(),
      activeRuntime.client.getHostel(), activeRuntime.client.getInventory({ perPage: 100 }),
      activeRuntime.client.getFrontOffice(),
    ] as const);
    let loaded = 0;
    const accept = <T,>(result: PromiseSettledResult<T>, setter: (value: T) => void) => {
      if (result.status === "fulfilled") { setter(result.value); loaded++; }
    };
    accept(results[0], setOverview); accept(results[1], setPeopleDocument); accept(results[2], setLibraryDocument);
    accept(results[3], setTransportDocument); accept(results[4], setHostelDocument); accept(results[5], setInventoryDocument);
    accept(results[6], setFrontOfficeDocument);
    if (loaded === 0) {
      const failure = results.find((result) => result.status === "rejected");
      const message = failure?.status === "rejected" && failure.reason instanceof Error ? failure.reason.message : "No authorized operations view could be loaded.";
      setRuntimeState({ loading: false, error: message });
      throw new Error(message);
    }
    const denied = results.length - loaded;
    setRuntimeState({ loading: false, error: denied ? `${denied} role-restricted operations views were withheld; authorized domains are connected.` : "" });
  }, []);

  const acceptRuntime = async (connected: ConnectedOperationsRuntime) => {
    setOverview(null); setPeopleDocument(null); setLibraryDocument(null); setTransportDocument(null);
    setHostelDocument(null); setInventoryDocument(null); setFrontOfficeDocument(null);
    await loadAll(connected); setRuntime(connected);
  };
  const refreshOverview = async () => { if (runtime) setOverview(await runtime.client.getOverview()); };
  const refreshPeople = async () => { if (runtime) { setPeopleDocument(await runtime.client.getPeople({ perPage: 100 })); await refreshOverview(); } };
  const refreshHostel = async () => { if (runtime) { setHostelDocument(await runtime.client.getHostel()); await refreshOverview(); } };
  const refreshInventory = async () => { if (runtime) { setInventoryDocument(await runtime.client.getInventory({ perPage: 100 })); await refreshOverview(); } };
  const refreshFrontOffice = async () => { if (runtime) { setFrontOfficeDocument(await runtime.client.getFrontOffice()); await refreshOverview(); } };
  const connectedDocuments = [overview, peopleDocument, libraryDocument, transportDocument, hostelDocument, inventoryDocument, frontOfficeDocument];

  return (
    <div className="ops-workspace">
      <header className="ops-heading">
        <div>
          <div className="eyebrow"><span>Phase 7</span><ChevronRight size={13} /><span>Operational modules</span></div>
          <h1>{title}</h1>
          <p>Governed people, custody, safety and service workflows across Allahabad Campus.</p>
        </div>
        <div><OpsStatus tone={runtime ? "green" : "violet"}>{runtime ? `${connectedDocuments.filter(Boolean).length}/7 API views connected` : "Connected UI ready"}</OpsStatus><button className="button secondary" onClick={() => setRuntimeOpen(true)}>{runtime ? <RefreshCcw size={14} /> : <Cable size={14} />} {runtime ? "Change role" : "Connect runtime"}</button><button className="button secondary" onClick={onOpenDelivery}>Delivery evidence <ArrowRight size={15} /></button></div>
      </header>

      <nav className="ops-tabs" aria-label="Operational module tabs">
        {tabs.map(({ id, label, icon: Icon }) => <button className={tab === id ? "active" : ""} key={id} onClick={() => setTab(id)}><Icon size={15} /><span>{label}</span></button>)}
      </nav>

      <section className={`learn-truth-banner ${runtime ? "connected" : ""}`}><ShieldCheck size={16} /><span><strong>Purpose-limited operations boundary</strong><small>{runtime ? "Authenticated institution/campus reads are active. Bank profiles, artifact paths, raw GPS/device identities, visitor/requester hashes and safeguarding narratives remain withheld." : "Visible records are rehearsal data until Laravel is connected. Connected mode never substitutes sample counts or fake custody, money or safety actions."}</small></span></section>
      {runtimeState.error && tab === "command" && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{runtimeState.error}</span></div>}

      {tab === "command" && (runtime ? (overview ? <ConnectedCommandView document={overview} onTab={setTab} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <CommandView onTab={setTab} />)}
      {tab === "people" && (runtime ? (peopleDocument ? <ConnectedPeopleView key={JSON.stringify(peopleDocument.data.attributes.payroll_runs.map((row) => [row.id, row.status]))} document={peopleDocument} runtime={runtime} onRefresh={refreshPeople} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <PeopleView />)}
      {tab === "library" && (runtime ? (libraryDocument ? <ConnectedLibraryView document={libraryDocument} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <LibraryView />)}
      {tab === "transport" && (runtime ? (transportDocument ? <ConnectedTransportView document={transportDocument} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <TransportView />)}
      {tab === "hostel" && (runtime ? (hostelDocument ? <ConnectedHostelView key={JSON.stringify(hostelDocument.data.attributes.leave_requests.map((row) => [row.id, row.status]))} document={hostelDocument} runtime={runtime} onRefresh={refreshHostel} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <HostelView />)}
      {tab === "inventory" && (runtime ? (inventoryDocument ? <ConnectedInventoryView key={JSON.stringify(inventoryDocument.data.attributes.requisitions.map((row) => [row.id, row.status]))} document={inventoryDocument} runtime={runtime} onRefresh={refreshInventory} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <InventoryView />)}
      {tab === "front-office" && (runtime ? (frontOfficeDocument ? <ConnectedFrontOfficeView key={JSON.stringify(frontOfficeDocument.data.attributes.visits.map((row) => [row.id, row.status]))} document={frontOfficeDocument} runtime={runtime} onRefresh={refreshFrontOffice} /> : <ConnectedUnavailable state={runtimeState} onConnect={() => setRuntimeOpen(true)} />) : <FrontOfficeView />)}
      {tab === "assurance" && (runtime ? <ConnectedAssuranceView documents={connectedDocuments} /> : <ExtendedControlsView />)}

      <footer className="ops-trust-strip">
        <span><ShieldCheck size={16} /><strong>Tenant isolated</strong><small>Fail-closed context and RLS source</small></span>
        <span><BadgeCheck size={16} /><strong>Maker-checker</strong><small>Money, custody and safety decisions</small></span>
        <span><Fingerprint size={16} /><strong>Replay safe</strong><small>Idempotent operational event identities</small></span>
        <span><MapPin size={16} /><strong>Campus scoped</strong><small>Institution and location evidence</small></span>
      </footer>
      <OperationsRuntimeModal open={runtimeOpen} onClose={() => setRuntimeOpen(false)} onConnected={acceptRuntime} />
    </div>
  );
}
