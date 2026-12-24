"use client";

import Link from "next/link";
import { ArrowRight, ChartColumnIncreasing } from "lucide-react";
import { canAccessSchoolRoute } from "./school-route-access";
import type { ReactNode } from "react";
import type { SchoolSession } from "./school-session";
import { schoolRouteById, type SchoolRouteDefinition, type SchoolRouteId } from "./school-routes";

type Row = Record<string, unknown>;
type Column = { label: string; render: (row: Row) => ReactNode };
type Metric = { label: string; value: ReactNode; detail: string };

export default function SchoolModuleDashboard({
  route,
  data,
  session,
  onRefresh,
}: {
  route: SchoolRouteDefinition;
  data: unknown;
  session: SchoolSession;
  onRefresh: () => Promise<void>;
}) {
  const body = renderRoute(route.id, data, session);
  return (
    <div className="school-module-stack">
      <section className="school-live-banner">
        <div><strong>Live Laravel API</strong><span>Shared tenant session · PostgreSQL RLS · server-authoritative permissions</span></div>
        <button onClick={() => void onRefresh()}>Refresh</button>
      </section>
      {body}
    </div>
  );
}

function renderRoute(routeId: SchoolRouteId, data: unknown, session: SchoolSession): ReactNode {
  switch (routeId) {
    case "dashboard":
    case "admin":
    case "principal": return <CommandCenter routeId={routeId} data={data} session={session} />;
    case "rewards": return null; // Dedicated connected workspace owns this route.
    case "students": return <StudentsDashboard data={data} />;
    case "academics": return <AcademicsDashboard data={data} />;
    case "admissions": return <AdmissionsDashboard data={data} />;
    case "finance": return <FinanceDashboard data={data} />;
    case "attendance": return <AttendanceDashboard data={data} />;
    case "timetable": return <TimetableDashboard data={data} />;
    case "examinations": return <ExaminationsDashboard data={data} />;
    case "lms": return <LmsDashboard data={data} />;
    case "communications": return <CommunicationsDashboard data={data} />;
    case "hr": return <HrDashboard data={data} />;
    case "library": return <LibraryDashboard data={data} />;
    case "transport": return <TransportDashboard data={data} />;
    case "hostel": return <HostelDashboard data={data} />;
    case "inventory": return <InventoryDashboard data={data} />;
    case "student-care": return <StudentCareDashboard data={data} />;
    case "reports": return <ReportsDashboard data={data} />;
    case "ai": return <AiDashboard data={data} />;
    case "student":
    case "parent": return <FamilyPortal routeId={routeId} data={data} />;
    case "teacher": return <TeacherPortal data={data} />;
    case "settings": return <SettingsDashboard session={session} />;
  }
}

function CommandCenter({ routeId, data, session }: { routeId: "dashboard" | "admin" | "principal"; data: unknown; session: SchoolSession }) {
  const docs = documentList(data);
  const academic = attributes(docs[1]);
  const admissions = attributes(docs[2]);
  const finance = attributes(docs[3]);
  const learning = attributes(docs[4]);
  const operations = attributes(docs[5]);
  const care = attributes(docs[6]);
  const attendance = object(academic.attendance);
  const courses = object(learning.courses);
  const people = object(operations.people);
  const safety = object(care.safety);
  // A null document means the server did not return that read for this role.
  // Never turn a denied/unavailable read into an invented zero.
  const verified = (index: number, value: ReactNode): ReactNode => docs[index] == null ? "—" : value;
  const metrics: Metric[] = [
    { label: "Students", value: verified(0, metaNumber(docs[0], "total")), detail: "Current school records" },
    { label: "Present today", value: verified(1, number(attendance.present)), detail: docs[1] == null ? "Not available for this role" : `${number(attendance.absent)} absent · ${number(attendance.late)} late` },
    { label: "Admissions", value: verified(2, number(admissions.total)), detail: docs[2] == null ? "Not available for this role" : `${number(admissions.decision_ready)} decision ready` },
    { label: "Open fees", value: verified(3, amount(finance.open_minor)), detail: docs[3] == null ? "Not available for this role" : `${number(finance.overdue_documents)} overdue documents` },
    { label: "Published courses", value: verified(4, number(courses.published)), detail: docs[4] == null ? "Not available for this role" : `${number(courses.total)} courses` },
    { label: "Active staff", value: verified(5, number(people.active_employees)), detail: docs[5] == null ? "Not available for this role" : `${number(people.pending_leave)} leave requests` },
    { label: "Safety incidents", value: verified(6, number(safety.active_incidents)), detail: docs[6] == null ? "Not available for this role" : `${number(safety.critical_incidents)} critical` },
  ];
  const title = routeId === "principal" ? "Principal command center" : routeId === "admin" ? "School administrator command center" : "School command center";
  const heroActions: SchoolRouteId[] = ["students", "admissions", "attendance", "finance"];
  const availableActions = heroActions.filter(id => canAccessSchoolRoute(id, session.abilities)).slice(0, 2);
  return <>
    <section className="school-dashboard-hero" aria-label="School overview">
      <div className="school-dashboard-hero-copy">
        <span className="school-dashboard-eyebrow"><span className="school-dashboard-eyebrow-dot" /> REKTRS SCHOOL COMMAND CENTER</span>
        <h2>Your school, all in one place.</h2>
        <p>Stay on top of students, learning, collections and daily school operations. Everything below is read from your authorized school data.</p>
        <div className="school-dashboard-hero-actions">
          {availableActions.map((id, i) => {
            const destination = schoolRouteById(id);
            return <Link key={id} className={i === 0 ? "" : "secondary"} href={destination.href}>{destination.shortLabel}<ArrowRight size={15} aria-hidden="true"/></Link>;
          })}
          {availableActions.length === 0 && <span>Available workspaces depend on your school role.</span>}
        </div>
      </div>
      <div className="school-dashboard-hero-panel">
        <header><ChartColumnIncreasing size={18} aria-hidden="true"/> Live school snapshot</header>
        <div className="school-dashboard-highlights">
          <div className="school-dashboard-highlight"><span>Student records</span><strong>{verified(0, metaNumber(docs[0], "total"))}</strong></div>
          <div className="school-dashboard-highlight"><span>Admissions ready</span><strong>{verified(2, number(admissions.decision_ready))}</strong></div>
          <div className="school-dashboard-highlight"><span>Students present</span><strong>{verified(1, number(attendance.present))}</strong></div>
        </div>
        <small>— indicates that a read is unavailable for this role.</small>
      </div>
    </section>
    <SectionHeading eyebrow="INSTITUTION OVERVIEW" title={title} description="One authenticated school context across SIS, academic operations, finance, learning, operations and student care." />
    <MetricGrid metrics={metrics} />
    <QuickLinks abilities={session.abilities} />
  </>;
}

function StudentsDashboard({ data }: { data: unknown }) {
  const rows = resources(data).map(resourceAttributes);
  const active = rows.filter((row) => text(row.status).toLowerCase() === "active").length;
  return <>
    <SectionHeading eyebrow="STUDENT INFORMATION SYSTEM" title="Student register" description="Operational student records from the tenant-scoped SIS read model." />
    <MetricGrid metrics={[
      { label: "Students", value: metaNumber(data, "total") || rows.length, detail: "matching the current scope" },
      { label: "Active", value: active, detail: "visible active learners" },
      { label: "Loaded", value: rows.length, detail: "records in this page" },
      { label: "Isolation", value: "RLS", detail: "tenant enforced" },
    ]} />
    <DataCard title="Students" description="Student number, enrollment and guardian summary without a second login.">
      <Table rows={rows} columns={[
        { label: "Student", render: (row) => <StrongWithSub primary={personName(row)} secondary={text(row.student_number)} /> },
        { label: "Status", render: (row) => <Status value={text(row.status)} /> },
        { label: "Household", render: (row) => text(object(row.household).name) || "—" },
        { label: "Guardian", render: (row) => firstGuardian(row) },
        { label: "Enrollment", render: (row) => enrollmentSummary(row) },
      ]} />
    </DataCard>
  </>;
}

function AcademicsDashboard({ data }: { data: unknown }) {
  const a = attributes(data);
  const totals = object(a.totals);
  const sessions = array(a.sessions).map(object);
  const programs = array(a.programs).map(object);
  return <>
    <SectionHeading eyebrow="ACADEMIC STRUCTURE" title="Programs, sessions and capacity" description="Live academic structure for the selected institution and campus." />
    <MetricGrid metrics={[
      { label: "Programs", value: number(totals.programs), detail: "academic programs" },
      { label: "Classes", value: number(totals.classes), detail: "configured classes" },
      { label: "Sections", value: number(totals.sections), detail: "teaching sections" },
      { label: "Enrollments", value: number(totals.active_enrollments), detail: `${number(totals.capacity)} total capacity` },
    ]} />
    <SplitCards>
      <DataCard title="Academic sessions" description="Current and historical session windows."><Table rows={sessions} columns={[
        { label: "Session", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.code)} /> },
        { label: "Status", render: (row) => <Status value={text(row.status)} /> },
        { label: "Period", render: (row) => `${text(row.starts_on)} → ${text(row.ends_on)}` },
        { label: "Enrollments", render: (row) => number(row.active_enrollments) },
      ]} /></DataCard>
      <DataCard title="Programs" description="Program-level class and section structure."><Table rows={programs} columns={[
        { label: "Program", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.code)} /> },
        { label: "Kind", render: (row) => text(row.kind) || "—" },
        { label: "Classes", render: (row) => array(row.classes).length },
      ]} /></DataCard>
    </SplitCards>
  </>;
}

function AdmissionsDashboard({ data }: { data: unknown }) {
  const [overviewDoc, listDoc] = documentList(data);
  const a = attributes(overviewDoc);
  const rows = resources(listDoc).map(resourceAttributes);
  return <>
    <SectionHeading eyebrow="ADMISSIONS" title="Admissions pipeline" description="Application volume, decision readiness and candidate status from the connected admissions API." />
    <MetricGrid metrics={[
      { label: "Applications", value: number(a.total), detail: "total in current scope" },
      { label: "Last 7 days", value: number(a.submitted_last_7_days), detail: "new submissions" },
      { label: "Decision ready", value: number(a.decision_ready), detail: "awaiting authorized decision" },
      { label: "Loaded", value: rows.length, detail: "pipeline records" },
    ]} />
    <DataCard title="Application pipeline" description="Applicant, source, class and current lifecycle state."><Table rows={rows} columns={[
      { label: "Applicant", render: (row) => <StrongWithSub primary={text(row.applicant_name)} secondary={text(row.application_number)} /> },
      { label: "Class", render: (row) => text(row.class_name) || text(row.class_code) || "—" },
      { label: "Source", render: (row) => text(row.source) || "—" },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
      { label: "Submitted", render: (row) => dateTime(row.submitted_at) },
    ]} /></DataCard>
  </>;
}

function FinanceDashboard({ data }: { data: unknown }) {
  const [overviewDoc, accountsDoc] = documentList(data);
  const a = attributes(overviewDoc);
  const rows = resources(accountsDoc).map(resourceAttributes);
  return <>
    <SectionHeading eyebrow="FEES & FINANCE" title="Receivables and family accounts" description="Live billing, collection and family-account truth from the immutable finance read model." />
    <MetricGrid metrics={[
      { label: "Family accounts", value: number(a.family_accounts), detail: "within current role scope" },
      { label: "Billed", value: amount(a.billed_minor), detail: `${number(a.invoices)} invoices` },
      { label: "Open", value: amount(a.open_minor), detail: `${number(a.overdue_documents)} overdue` },
      { label: "Collected", value: amount(a.collected_minor), detail: `${number(a.pending_adjustments)} pending adjustments` },
    ]} />
    <DataCard title="Family accounts" description="Balances and payment position by household account."><Table rows={rows} columns={[
      { label: "Account", render: (row) => <StrongWithSub primary={text(row.display_name) || "Family account"} secondary={text(row.account_number)} /> },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
      { label: "Billed", render: (row) => amount(row.billed_minor) },
      { label: "Open", render: (row) => amount(row.open_minor) },
      { label: "Collected", render: (row) => amount(row.collected_minor) },
    ]} /></DataCard>
  </>;
}

function AttendanceDashboard({ data }: { data: unknown }) {
  const [overviewDoc, attendanceDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).attendance);
  const a = attributes(attendanceDoc);
  const roster = array(a.roster).map(object);
  const corrections = array(a.corrections).map(object);
  return <>
    <SectionHeading eyebrow="ACADEMIC OPERATIONS" title="Attendance command" description="Daily learner attendance with server-authoritative roster and correction state." />
    <MetricGrid metrics={[
      { label: "Present", value: number(overview.present), detail: "today" },
      { label: "Absent", value: number(overview.absent), detail: "today" },
      { label: "Late", value: number(overview.late), detail: "today" },
      { label: "Corrections", value: corrections.length, detail: "visible review records" },
    ]} />
    <DataCard title="Current roster" description="Selected-section learner roster from the attendance API."><Table rows={roster} columns={[
      { label: "Student", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.student_number)} /> },
      { label: "Roll", render: (row) => text(row.roll_number) || "—" },
      { label: "Enrollment", render: (row) => text(row.enrollment_id) || "—" },
    ]} /></DataCard>
  </>;
}

function TimetableDashboard({ data }: { data: unknown }) {
  const [, timetableDoc] = documentList(data);
  const a = attributes(timetableDoc);
  const entries = array(a.entries).map(object);
  return <>
    <SectionHeading eyebrow="ACADEMIC OPERATIONS" title="Timetable" description="Scheduled teaching entries with conflict and substitution evidence." />
    <MetricGrid metrics={[
      { label: "Entries", value: entries.length, detail: "loaded timetable rows" },
      { label: "Conflicts", value: array(a.conflicts).length, detail: "open or historical conflicts" },
      { label: "Substitutions", value: array(a.substitutions).length, detail: "replacement-teacher events" },
      { label: "Offerings", value: array(a.offerings).length, detail: "subject offerings" },
    ]} />
    <DataCard title="Schedule" description="Class, subject, teacher, room and time."><Table rows={entries} columns={[
      { label: "Class", render: (row) => <StrongWithSub primary={`${text(row.class_name)} · ${text(row.section_name)}`} secondary={text(row.subject_name)} /> },
      { label: "Teacher", render: (row) => text(row.teacher_name) || "Unassigned" },
      { label: "Room", render: (row) => text(row.room_code) || "—" },
      { label: "Time", render: (row) => `${text(row.starts_at)}–${text(row.ends_at)}` },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function ExaminationsDashboard({ data }: { data: unknown }) {
  const [overviewDoc, examDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).exams);
  const a = attributes(examDoc);
  const exams = array(a.exams).map(object);
  return <>
    <SectionHeading eyebrow="EXAMINATIONS" title="Exams & results" description="Exam lifecycle, assessment completion and publication state." />
    <MetricGrid metrics={[
      { label: "Exams", value: number(overview.total), detail: "current session" },
      { label: "Awaiting marks", value: number(overview.awaiting_marks), detail: "requires teacher action" },
      { label: "Awaiting approval", value: number(overview.awaiting_approval), detail: "maker-checker queue" },
      { label: "Published", value: number(overview.published), detail: "released results" },
    ]} />
    <DataCard title="Exam lifecycle" description="Current exam state and publication evidence."><Table rows={exams} columns={[
      { label: "Exam", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.code)} /> },
      { label: "Type", render: (row) => text(row.exam_type) },
      { label: "Period", render: (row) => `${text(row.starts_on)} → ${text(row.ends_on)}` },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function LmsDashboard({ data }: { data: unknown }) {
  const [overviewDoc, coursesDoc, assessmentsDoc] = documentList(data);
  const a = attributes(overviewDoc);
  const coursesSummary = object(a.courses);
  const enrollments = object(a.enrollments);
  const rows = resources(coursesDoc).map(resourceAttributes);
  const assessment = attributes(assessmentsDoc);
  return <>
    <SectionHeading eyebrow="LEARNING MANAGEMENT" title="Courses & learning" description="Published courses, enrollments and assessment activity under the shared school session." />
    <MetricGrid metrics={[
      { label: "Courses", value: number(coursesSummary.total), detail: `${number(coursesSummary.published)} published` },
      { label: "Active enrollments", value: number(enrollments.active), detail: `${number(enrollments.completed)} completed` },
      { label: "Assignments", value: array(assessment.assignments).length, detail: "visible assignments" },
      { label: "Submissions", value: array(assessment.submissions).length, detail: "visible submissions" },
    ]} />
    <DataCard title="Course catalogue" description="Connected courses with subject, teacher and learning progress."><Table rows={rows} columns={[
      { label: "Course", render: (row) => <StrongWithSub primary={text(row.title)} secondary={text(row.code)} /> },
      { label: "Subject", render: (row) => text(row.subject_name) || "—" },
      { label: "Teacher", render: (row) => text(row.teacher_name) || "—" },
      { label: "Enrollments", render: (row) => number(row.enrollment_count) },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function CommunicationsDashboard({ data }: { data: unknown }) {
  const [overviewDoc, campaignsDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).communications);
  const campaigns = array(attributes(campaignsDoc).campaigns).map(object);
  return <>
    <SectionHeading eyebrow="COMMUNICATIONS" title="Family and school communications" description="Governed campaigns, channels and delivery state." />
    <MetricGrid metrics={[
      { label: "Visible campaigns", value: number(overview.visible_campaigns), detail: "role-visible campaigns" },
      { label: "Awaiting decision", value: number(overview.awaiting_decision), detail: "maker-checker queue" },
      { label: "Loaded", value: campaigns.length, detail: "campaign records" },
      { label: "Delivery", value: "Governed", detail: "consent + quiet hours" },
    ]} />
    <DataCard title="Campaigns" description="Campaign type, channels, schedule and approval state."><Table rows={campaigns} columns={[
      { label: "Campaign", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.kind)} /> },
      { label: "Channels", render: (row) => array(row.channels).map(text).join(", ") || "—" },
      { label: "Scheduled", render: (row) => dateTime(row.scheduled_for) },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function HrDashboard({ data }: { data: unknown }) {
  const [overviewDoc, peopleDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).people);
  const a = attributes(peopleDoc);
  const employees = array(a.employees).map(object);
  return <>
    <SectionHeading eyebrow="PEOPLE OPERATIONS" title="HR & staff" description="Employee lifecycle, leave and payroll review from the operations read model." />
    <MetricGrid metrics={[
      { label: "Active employees", value: number(overview.active_employees), detail: "current staff" },
      { label: "Pending leave", value: number(overview.pending_leave), detail: "review queue" },
      { label: "Payroll review", value: number(overview.payroll_review), detail: "runs awaiting review" },
      { label: "Loaded", value: employees.length, detail: "employee records" },
    ]} />
    <DataCard title="Employees" description="Employment status by department and designation."><Table rows={employees} columns={[
      { label: "Employee", render: (row) => <StrongWithSub primary={text(row.display_name)} secondary={text(row.employee_number)} /> },
      { label: "Department", render: (row) => text(row.department_code) || "—" },
      { label: "Designation", render: (row) => text(row.designation_code) || "—" },
      { label: "Type", render: (row) => text(row.employment_type) || "—" },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function LibraryDashboard({ data }: { data: unknown }) {
  const [overviewDoc, libraryDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).library);
  const a = attributes(libraryDoc);
  const items = array(a.items).map(object);
  return <>
    <SectionHeading eyebrow="LIBRARY" title="Library circulation" description="Catalog availability, open loans and reservations." />
    <MetricGrid metrics={[
      { label: "Catalog items", value: number(overview.catalog_items), detail: "current catalog" },
      { label: "Open loans", value: number(overview.loans_open), detail: "active circulation" },
      { label: "Overdue", value: number(overview.overdue), detail: "requires follow-up" },
      { label: "Reservations", value: array(a.reservations).length, detail: "visible queue" },
    ]} />
    <DataCard title="Catalog" description="Accession, barcode, shelf and item state."><Table rows={items} columns={[
      { label: "Title", render: (row) => <StrongWithSub primary={text(row.title)} secondary={text(row.accession_number)} /> },
      { label: "Barcode", render: (row) => text(row.barcode) || "—" },
      { label: "Shelf", render: (row) => text(row.shelf_code) || "—" },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function TransportDashboard({ data }: { data: unknown }) {
  const [overviewDoc, transportDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).transport);
  const a = attributes(transportDoc);
  const routes = array(a.routes).map(object);
  return <>
    <SectionHeading eyebrow="TRANSPORT" title="Routes & fleet" description="Routes, vehicles, rider assignments and maintenance position." />
    <MetricGrid metrics={[
      { label: "Active routes", value: number(overview.active_routes), detail: "transport routes" },
      { label: "Active vehicles", value: number(overview.active_vehicles), detail: "fleet in service" },
      { label: "Assigned riders", value: number(overview.assigned_riders), detail: "student assignments" },
      { label: "Maintenance", value: array(a.maintenance_orders).length, detail: "maintenance records" },
    ]} />
    <DataCard title="Routes" description="Route capacity and operating state."><Table rows={routes} columns={[
      { label: "Route", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.route_code)} /> },
      { label: "Capacity", render: (row) => number(row.capacity) },
      { label: "Timezone", render: (row) => text(row.timezone) || "—" },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function HostelDashboard({ data }: { data: unknown }) {
  const [overviewDoc, hostelDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).hostel);
  const a = attributes(hostelDoc);
  const rooms = array(a.rooms).map(object);
  return <>
    <SectionHeading eyebrow="HOSTEL" title="Residence operations" description="Room capacity, residents, leave and welfare review." />
    <MetricGrid metrics={[
      { label: "Rooms", value: number(overview.rooms), detail: "configured rooms" },
      { label: "Residents", value: number(overview.active_residents), detail: "active allocations" },
      { label: "Pending leave", value: number(overview.pending_leave), detail: "decision queue" },
      { label: "Welfare queue", value: array(a.welfare_queue).length, detail: "open or historical cases" },
    ]} />
    <DataCard title="Rooms" description="Room capacity and resident policy."><Table rows={rooms} columns={[
      { label: "Room", render: (row) => <StrongWithSub primary={text(row.room_code)} secondary={text(row.hostel_code)} /> },
      { label: "Capacity", render: (row) => number(row.capacity) },
      { label: "Policy", render: (row) => text(row.resident_policy) || "—" },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function InventoryDashboard({ data }: { data: unknown }) {
  const [overviewDoc, inventoryDoc] = documentList(data);
  const overview = object(attributes(overviewDoc).inventory);
  const a = attributes(inventoryDoc);
  const items = array(a.items).map(object);
  return <>
    <SectionHeading eyebrow="INVENTORY & PROCUREMENT" title="Stock and requisitions" description="Inventory custody, reorder exposure and procurement review." />
    <MetricGrid metrics={[
      { label: "Items", value: number(overview.items), detail: "catalogued stock items" },
      { label: "Below reorder", value: number(overview.below_reorder), detail: "requires replenishment" },
      { label: "Requisitions", value: number(overview.review_requisitions), detail: "awaiting review" },
      { label: "Assets", value: array(a.assets).length, detail: "tracked assets" },
    ]} />
    <DataCard title="Inventory" description="On-hand quantity, reorder level and store custody."><Table rows={items} columns={[
      { label: "Item", render: (row) => <StrongWithSub primary={text(row.name)} secondary={text(row.item_code)} /> },
      { label: "Store", render: (row) => text(row.store_code) || "—" },
      { label: "On hand", render: (row) => number(row.quantity_on_hand) },
      { label: "Reorder", render: (row) => number(row.reorder_level) },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
    ]} /></DataCard>
  </>;
}

function StudentCareDashboard({ data }: { data: unknown }) {
  const [overviewDoc, familyDoc, safetyDoc, wellbeingDoc] = documentList(data);
  const a = attributes(overviewDoc);
  const family = object(a.family);
  const safety = object(a.safety);
  const wellbeing = object(a.wellbeing);
  const requests = array(attributes(familyDoc).requests).map(object);
  const drills = array(attributes(safetyDoc).drills).map(object);
  const encounters = array(attributes(wellbeingDoc).clinic_encounters).map(object);
  return <>
    <SectionHeading eyebrow="STUDENT CARE" title="Family, safety & wellbeing" description="Minimum-disclosure operational care summaries with restricted narratives withheld by the API." />
    <MetricGrid metrics={[
      { label: "Family requests", value: number(family.open_requests), detail: `${number(family.appointments_due)} appointments due` },
      { label: "Safety incidents", value: number(safety.active_incidents), detail: `${number(safety.critical_incidents)} critical` },
      { label: "Clinic follow-ups", value: number(wellbeing.clinic_follow_ups), detail: "care follow-up queue" },
      { label: "Active plans", value: number(wellbeing.active_plans), detail: "intervention plans" },
    ]} />
    <SplitCards>
      <DataCard title="Family service queue" description="Operational request state without direct identity disclosure."><Table rows={requests} columns={[
        { label: "Type", render: (row) => text(row.request_type) },
        { label: "Priority", render: (row) => text(row.priority) },
        { label: "Status", render: (row) => <Status value={text(row.status)} /> },
        { label: "SLA", render: (row) => dateTime(row.sla_due_at) },
      ]} /></DataCard>
      <DataCard title="Safety & clinic" description="Drill and wellbeing workload from privacy-minimized views."><div className="school-compact-list"><span><strong>{drills.length}</strong><small>drills visible</small></span><span><strong>{encounters.length}</strong><small>clinic encounters visible</small></span></div></DataCard>
    </SplitCards>
  </>;
}

function ReportsDashboard({ data }: { data: unknown }) {
  const [reportsDoc, analyticsDoc] = documentList(data);
  const jobs = array(attributes(reportsDoc).jobs).map(object);
  const metrics = array(attributes(analyticsDoc).metrics).map(object);
  return <>
    <SectionHeading eyebrow="REPORTS & ANALYTICS" title="Reporting center" description="Purpose-bound report jobs plus published aggregate analytics." />
    <MetricGrid metrics={[
      { label: "Report jobs", value: jobs.length, detail: "queued, rendering or ready" },
      { label: "Published metrics", value: metrics.filter((row) => text(row.status) === "published").length, detail: "analytics definitions" },
      { label: "Ready downloads", value: jobs.filter((row) => Boolean(row.download_authorized)).length, detail: "currently authorized" },
      { label: "Retention", value: "Bounded", detail: "short-lived report artifacts" },
    ]} />
    <DataCard title="Report jobs" description="Purpose, format and artifact lifecycle."><Table rows={jobs} columns={[
      { label: "Report", render: (row) => <StrongWithSub primary={text(row.report_type)} secondary={text(row.purpose)} /> },
      { label: "Format", render: (row) => text(row.format) },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
      { label: "Expires", render: (row) => dateTime(row.expires_at) },
    ]} /></DataCard>
  </>;
}

function AiDashboard({ data }: { data: unknown }) {
  const [overviewDoc, signalsDoc, governanceDoc] = documentList(data);
  const a = attributes(overviewDoc);
  const ai = object(a.ai);
  const review = object(a.human_review);
  const signals = array(attributes(signalsDoc).signals).map(object);
  const profiles = array(attributes(governanceDoc).profiles).map(object);
  return <>
    <SectionHeading eyebrow="AI & INTELLIGENCE" title="Governed intelligence" description="Aggregate analytics, human review and approved AI runtime policy without raw prompts or direct identifiers." />
    <MetricGrid metrics={[
      { label: "Approved profiles", value: number(ai.approved_profiles), detail: "AI profiles" },
      { label: "Runs in window", value: number(ai.runs_in_window), detail: "governed runtime usage" },
      { label: "Pending signals", value: number(review.pending_signals), detail: "human review required" },
      { label: "Open circuits", value: number(ai.open_circuits), detail: "runtime safety state" },
    ]} />
    <SplitCards>
      <DataCard title="Learner signals" description="No automatic consequence; human review remains authoritative."><Table rows={signals} columns={[
        { label: "Signal", render: (row) => text(row.signal_type) },
        { label: "Score", render: (row) => `${(number(row.score_basis_points) / 100).toFixed(1)}%` },
        { label: "Status", render: (row) => <Status value={text(row.status)} /> },
        { label: "Expires", render: (row) => dateTime(row.expires_at) },
      ]} /></DataCard>
      <DataCard title="Assistant profiles" description="Approved model/use-case configurations only."><Table rows={profiles} columns={[
        { label: "Profile", render: (row) => <StrongWithSub primary={text(row.profile_key)} secondary={text(row.use_case)} /> },
        { label: "Provider", render: (row) => text(row.provider) },
        { label: "Model", render: (row) => text(row.model) },
        { label: "Status", render: (row) => <Status value={text(row.status)} /> },
      ]} /></DataCard>
    </SplitCards>
  </>;
}

function FamilyPortal({ routeId, data }: { routeId: "student" | "parent"; data: unknown }) {
  const [portalDoc, learningDoc, financeDoc, careDoc] = documentList(data);
  const portal = attributes(portalDoc);
  const learners = array(portal.students).map(object);
  const learning = attributes(learningDoc);
  const finance = attributes(financeDoc);
  const care = attributes(careDoc);
  const enrollments = object(learning.enrollments);
  const family = object(care.family);
  return <>
    <SectionHeading eyebrow={routeId === "student" ? "STUDENT PORTAL" : "PARENT / GUARDIAN PORTAL"} title={routeId === "student" ? "My school" : "Family dashboard"} description="Portal-scoped records only; linked identities and server permissions determine what is visible." />
    <MetricGrid metrics={[
      { label: "Linked learners", value: learners.length, detail: "authorized portal scope" },
      { label: "Active learning", value: number(enrollments.active), detail: "course enrollments" },
      { label: "Open fees", value: amount(finance.open_minor), detail: `${number(finance.overdue_documents)} overdue documents` },
      { label: "Open requests", value: number(family.open_requests), detail: "family service requests" },
    ]} />
    <DataCard title="Linked learners" description="Only identities bound to this authenticated portal account are returned."><Table rows={learners.map(resourceAttributes)} columns={[
      { label: "Student", render: (row) => <StrongWithSub primary={personName(row)} secondary={text(row.student_number)} /> },
      { label: "Status", render: (row) => <Status value={text(row.status)} /> },
      { label: "Enrollment", render: (row) => enrollmentSummary(row) },
    ]} /></DataCard>
  </>;
}

function TeacherPortal({ data }: { data: unknown }) {
  const [overviewDoc, attendanceDoc, timetableDoc, learningDoc] = documentList(data);
  const academic = attributes(overviewDoc);
  const attendance = object(academic.attendance);
  const timetable = attributes(timetableDoc);
  const learning = attributes(learningDoc);
  const assessments = object(learning.assessments);
  return <>
    <SectionHeading eyebrow="TEACHER PORTAL" title="Teaching dashboard" description="Teacher-scoped academic, attendance and learning operations from the same authenticated school session." />
    <MetricGrid metrics={[
      { label: "Present", value: number(attendance.present), detail: "visible attendance scope" },
      { label: "Roster", value: array(attributes(attendanceDoc).roster).length, detail: "selected-section learners" },
      { label: "Timetable", value: array(timetable.entries).length, detail: "visible teaching entries" },
      { label: "Assessments", value: number(assessments.submitted), detail: `${number(assessments.graded)} graded` },
    ]} />
    <QuickLinks ids={["attendance", "timetable", "examinations", "lms", "communications"]} />
  </>;
}

function SettingsDashboard({ session }: { session: SchoolSession }) {
  const rows: Row[] = [
    { label: "Tenant", value: session.tenantId },
    { label: "Institution", value: session.institutionId },
    { label: "Campus", value: session.campusId },
    { label: "Academic session", value: session.academicSessionId },
    { label: "Token expiry", value: session.expiresAt },
  ];
  return <>
    <SectionHeading eyebrow="SCHOOL CONTEXT" title="Authenticated context" description="This shared context is reused across every school route until explicit sign-out or page refresh." />
    <MetricGrid metrics={[
      { label: "Tenant", value: short(session.tenantId), detail: "RLS scope" },
      { label: "Campus", value: short(session.campusId), detail: "operational scope" },
      { label: "Abilities", value: session.abilities.length, detail: "server-issued token abilities" },
      { label: "Storage", value: "Memory only", detail: "no local/session storage" },
    ]} />
    <DataCard title="Context identifiers" description="Current authenticated selection."><Table rows={rows} columns={[
      { label: "Context", render: (row) => <strong>{text(row.label)}</strong> },
      { label: "Value", render: (row) => text(row.value) },
    ]} /></DataCard>
  </>;
}

function SectionHeading({ eyebrow, title, description }: { eyebrow: string; title: string; description: string }) {
  return <section className="school-module-heading"><small>{eyebrow}</small><h2>{title}</h2><p>{description}</p></section>;
}

function MetricGrid({ metrics }: { metrics: Metric[] }) {
  return <section className="school-module-metrics">{metrics.map((metric) => <article key={metric.label}><small>{metric.label}</small><strong>{metric.value}</strong><span>{metric.detail}</span></article>)}</section>;
}

function DataCard({ title, description, children }: { title: string; description: string; children: ReactNode }) {
  return <section className="school-data-card"><header><div><h3>{title}</h3><p>{description}</p></div></header>{children}</section>;
}

function SplitCards({ children }: { children: ReactNode }) { return <div className="school-split-cards">{children}</div>; }

function Table({ rows, columns }: { rows: Row[]; columns: Column[] }) {
  if (rows.length === 0) return <div className="school-module-empty"><strong>No records returned</strong><span>The connected API returned an empty collection for this scope.</span></div>;
  return <div className="school-table-wrap"><table className="school-data-table"><thead><tr>{columns.map((column) => <th key={column.label}>{column.label}</th>)}</tr></thead><tbody>{rows.slice(0, 25).map((row, index) => <tr key={`${text(row.id) || "row"}-${index}`}>{columns.map((column) => <td key={column.label}>{column.render(row)}</td>)}</tr>)}</tbody></table>{rows.length > 25 && <div className="school-table-foot">Showing first 25 of {rows.length} loaded records.</div>}</div>;
}

function Status({ value }: { value: string }) {
  const normalized = value.toLowerCase();
  const tone = normalized.includes("active") || normalized.includes("published") || normalized.includes("approved") || normalized.includes("ready") || normalized.includes("present") ? "positive" : normalized.includes("pending") || normalized.includes("review") || normalized.includes("waiting") || normalized.includes("late") ? "warning" : normalized.includes("rejected") || normalized.includes("failed") || normalized.includes("critical") || normalized.includes("overdue") ? "negative" : "neutral";
  return <span className={`school-status ${tone}`}>{value || "Unknown"}</span>;
}

function StrongWithSub({ primary, secondary }: { primary: string; secondary: string }) { return <span className="school-strong-sub"><strong>{primary || "—"}</strong><small>{secondary || "—"}</small></span>; }

function QuickLinks({ ids = ["students", "attendance", "finance", "lms", "hr", "student-care", "reports", "settings"], abilities }: { ids?: SchoolRouteId[]; abilities?: readonly string[] }) {
  const visible = abilities ? ids.filter(id => canAccessSchoolRoute(id, abilities)) : ids;
  if (visible.length === 0) return null;
  return <section className="school-quick-links"><div><small>QUICK ACCESS</small><h3>Operational workspaces</h3></div><div>{visible.map((id) => { const route = schoolRouteById(id); return <Link href={route.href} key={route.id}><strong>{route.shortLabel}</strong><span>{route.description}</span></Link>; })}</div></section>;
}

function documentList(data: unknown): unknown[] { return Array.isArray(data) ? data : [data]; }
function object(value: unknown): Row { return value !== null && typeof value === "object" && !Array.isArray(value) ? value as Row : {}; }
function array(value: unknown): unknown[] { return Array.isArray(value) ? value : []; }
function attributes(document: unknown): Row { return object(object(object(document).data).attributes); }
function resources(document: unknown): Row[] { return array(object(document).data).map(object); }
function resourceAttributes(resource: unknown): Row { const row = object(resource); return { id: row.id, ...object(row.attributes) }; }
function text(value: unknown): string { return typeof value === "string" ? value : typeof value === "number" ? String(value) : ""; }
function number(value: unknown): number { return typeof value === "number" && Number.isFinite(value) ? value : 0; }
function metaNumber(document: unknown, key: string): number { return number(object(object(document).meta)[key]); }
function amount(value: unknown): string { return (number(value) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function dateTime(value: unknown): string { const raw = text(value); if (!raw) return "—"; const date = new Date(raw); return Number.isNaN(date.valueOf()) ? raw : date.toLocaleString(); }
function short(value: string): string { return value.length > 16 ? `${value.slice(0, 8)}…${value.slice(-4)}` : value; }
function personName(row: Row): string { return [text(row.given_name), text(row.middle_name), text(row.family_name)].filter(Boolean).join(" ") || text(row.name) || "Student"; }
function firstGuardian(row: Row): string { const guardian = object(array(row.guardians)[0]); return [text(guardian.given_name), text(guardian.family_name)].filter(Boolean).join(" ") || "—"; }
function enrollmentSummary(row: Row): ReactNode { const enrollment = object(row.active_enrollment); return Object.keys(enrollment).length ? <StrongWithSub primary={text(enrollment.roll_number) || "Active enrollment"} secondary={short(text(enrollment.academic_section_id))} /> : <Status value="No active enrollment" />; }
