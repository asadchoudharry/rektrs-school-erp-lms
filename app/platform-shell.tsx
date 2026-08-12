"use client";

import {
  ArrowRight,
  ArrowUpRight,
  BarChart3,
  BedDouble,
  Bell,
  Blocks,
  BookOpen,
  BookOpenCheck,
  BriefcaseBusiness,
  Building2,
  BusFront,
  CalendarDays,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  CircleDollarSign,
  ClipboardCheck,
  ClipboardList,
  Command,
  Database,
  Download,
  FileCheck2,
  FileText,
  Files,
  Filter,
  GraduationCap,
  GitBranch,
  Globe2,
  HandHeart,
  HeartPulse,
  Languages,
  LayoutDashboard,
  Library,
  MapPin,
  Menu,
  MessageSquareText,
  Moon,
  MoreHorizontal,
  PackageSearch,
  PanelLeftClose,
  PlugZap,
  Plus,
  ReceiptText,
  Rocket,
  ScanLine,
  School,
  Search,
  Send,
  Settings2,
  ShieldCheck,
  Siren,
  Sparkles,
  Smartphone,
  Sun,
  TrendingUp,
  UserCog,
  UserRoundPlus,
  UsersRound,
  Video,
  WalletCards,
  X,
  type LucideIcon,
} from "lucide-react";
import { useEffect, useMemo, useState } from "react";
import {
  addOns,
  dashboardKpis,
  moduleCatalog,
  portalRoles,
  roleTemplates,
  students,
  timetable,
  type ModuleRecord,
  type ModuleSource,
} from "./product-data";
import SaasAdminWorkspace from "./saas-admin-workspace";
import DeliveryWorkspace from "./delivery-workspace";
import SisWorkspace from "./sis-workspace";
import AcademicOperationsWorkspace from "./academic-operations-workspace";
import AdmissionsFinanceWorkspace from "./admissions-finance-workspace";
import LmsCommunicationsWorkspace from "./lms-communications-workspace";
import OperationsWorkspace from "./operations-workspace";
import AnalyticsAiWorkspace from "./analytics-ai-workspace";
import MobileWorkspace from "./mobile-workspace";
import ReleaseWorkspace from "./release-workspace";
import ImportCenterWorkspace from "./import-center-workspace";
import DocumentCenterWorkspace from "./document-center-workspace";
import AcademicYearRolloverWorkspace from "./academic-year-rollover-workspace";
import WorkflowCenterWorkspace from "./workflow-center-workspace";
import IntegrationCenterWorkspace from "./integration-center-workspace";
import ConfigurationCenterWorkspace from "./configuration-center-workspace";
import DataQualityCenterWorkspace from "./data-quality-center-workspace";
import StudentCareWorkspace from "./student-care-workspace";
import CareerAlumniWorkspace from "./career-alumni-workspace";
import CurriculumQualityWorkspace from "./curriculum-quality-workspace";
import AddonControlWorkspace from "./addon-control-workspace";

const iconMap: Record<string, LucideIcon> = {
  admissions: UserRoundPlus,
  academics: BookOpenCheck,
  ai: Sparkles,
  attendance: ClipboardCheck,
  care: HeartPulse,
  safety: Siren,
  communication: MessageSquareText,
  documents: Files,
  ecosystem: Blocks,
  exams: FileText,
  finance: WalletCards,
  family: HandHeart,
  hostel: BedDouble,
  hr: BriefcaseBusiness,
  inventory: PackageSearch,
  library: Library,
  live: Video,
  lms: BookOpen,
  mobile: Smartphone,
  release: ShieldCheck,
  localization: Languages,
  platform: Building2,
  reports: BarChart3,
  specialist: GraduationCap,
  students: UsersRound,
  timetable: CalendarDays,
  transport: BusFront,
};

const quickActions = [
  { label: "New admission", detail: "Start applicant record", icon: UserRoundPlus, tone: "violet", target: "admissions" },
  { label: "Collect fee", detail: "Receipt or online payment", icon: ReceiptText, tone: "amber", target: "finance" },
  { label: "Mark attendance", detail: "Class, QR or staff", icon: ScanLine, tone: "green", target: "attendance" },
  { label: "Create exam", detail: "Schedule or assessment", icon: ClipboardList, tone: "rose", target: "examinations" },
  { label: "Send message", detail: "Notice, SMS or WhatsApp", icon: Send, tone: "blue", target: "communications" },
];

const sourceCopy: Record<ModuleSource, string> = {
  "Smart School core": "Smart School",
  "Authorized add-on": "Authorized add-on",
  "Expanded scope": "Expanded platform",
};

function Avatar({ initials = "AW", tone = "blue", small = false }: { initials?: string; tone?: string; small?: boolean }) {
  return <span className={`avatar avatar-${tone} ${small ? "avatar-small" : ""}`}>{initials}</span>;
}

function StatusPill({ children, tone = "neutral" }: { children: React.ReactNode; tone?: string }) {
  return <span className={`status-pill status-${tone}`}>{children}</span>;
}

function SourcePills({ sources }: { sources: ModuleSource[] }) {
  return (
    <div className="source-pills">
      {sources.map((source) => (
        <span className={`source-pill source-${source.toLowerCase().replaceAll(" ", "-")}`} key={source}>
          {sourceCopy[source]}
        </span>
      ))}
    </div>
  );
}

function Sidebar({
  active,
  collapsed,
  mobileOpen,
  onClose,
  onCollapse,
  onSelect,
}: {
  active: string;
  collapsed: boolean;
  mobileOpen: boolean;
  onClose: () => void;
  onCollapse: () => void;
  onSelect: (id: string) => void;
}) {
  const grouped = useMemo(
    () =>
      ["School core", "Learning", "Operations", "Platform"].map((category) => ({
        category,
        modules: moduleCatalog.filter((module) => module.category === category),
      })),
    [],
  );

  const choose = (id: string) => {
    onSelect(id);
    onClose();
  };

  return (
    <>
      <button
        aria-label="Close navigation"
        className={`sidebar-backdrop ${mobileOpen ? "show" : ""}`}
        onClick={onClose}
      />
      <aside className={`sidebar ${collapsed ? "collapsed" : ""} ${mobileOpen ? "open" : ""}`}>
        <div className="brand">
          <span className="brand-mark">
            <School size={21} />
          </span>
          <span className="brand-copy">
            <strong>School ERP + LMS</strong>
            <small>Universal education platform</small>
          </span>
          <button className="icon-button collapse-button" onClick={onCollapse} aria-label="Collapse sidebar">
            <PanelLeftClose size={18} />
          </button>
          <button className="icon-button mobile-close" onClick={onClose} aria-label="Close sidebar">
            <X size={18} />
          </button>
        </div>

        <button className="tenant-card">
          <span className="tenant-logo">{active === "saas-admin" || active === "delivery" || active === "release" || active === "import-center" || active === "workflow-center" || active === "integration-center" || active === "configuration-center" || active === "data-quality-center" || active === "addon-control" ? "SA" : "IM"}</span>
          <span className="tenant-copy">
            <strong>{active === "saas-admin" || active === "delivery" || active === "release" || active === "import-center" || active === "workflow-center" || active === "integration-center" || active === "configuration-center" || active === "data-quality-center" || active === "addon-control" ? "All institutions" : "Islamia Model Public School"}</strong>
            <small>{active === "saas-admin" || active === "delivery" || active === "release" || active === "import-center" || active === "workflow-center" || active === "integration-center" || active === "configuration-center" || active === "data-quality-center" || active === "addon-control" ? "Global platform scope" : "Allahabad Campus · 2026–27"}</small>
          </span>
          <ChevronDown size={15} />
        </button>

        <nav className="primary-nav" aria-label="Product navigation">
          <div className="nav-group">
            <p className="nav-section">Command center</p>
            <button
              className={`nav-item ${active === "saas-admin" ? "active" : ""}`}
              onClick={() => choose("saas-admin")}
              title={collapsed ? "SaaS Admin" : undefined}
            >
              <ShieldCheck size={18} />
              <span>SaaS Admin</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "delivery" ? "active" : ""}`}
              onClick={() => choose("delivery")}
              title={collapsed ? "Delivery center" : undefined}
            >
              <Rocket size={18} />
              <span>Delivery center</span>
              <em>2</em>
            </button>
            <button
              className={`nav-item ${active === "import-center" ? "active" : ""}`}
              onClick={() => choose("import-center")}
              title={collapsed ? "Import Center" : undefined}
            >
              <Database size={18} />
              <span>Import Center</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "document-center" ? "active" : ""}`}
              onClick={() => choose("document-center")}
              title={collapsed ? "Document Center" : undefined}
            >
              <Files size={18} />
              <span>Document Center</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "academic-year-rollover" ? "active" : ""}`}
              onClick={() => choose("academic-year-rollover")}
              title={collapsed ? "Year rollover" : undefined}
            >
              <CalendarDays size={18} />
              <span>Year rollover</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "workflow-center" ? "active" : ""}`}
              onClick={() => choose("workflow-center")}
              title={collapsed ? "Workflow Center" : undefined}
            >
              <GitBranch size={18} />
              <span>Workflow Center</span>
              <em>24</em>
            </button>
            <button
              className={`nav-item ${active === "integration-center" ? "active" : ""}`}
              onClick={() => choose("integration-center")}
              title={collapsed ? "Integration Center" : undefined}
            >
              <PlugZap size={18} />
              <span>Integration Center</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "configuration-center" ? "active" : ""}`}
              onClick={() => choose("configuration-center")}
              title={collapsed ? "Configuration Center" : undefined}
            >
              <Settings2 size={18} />
              <span>Configuration Center</span>
              <i />
            </button>
            <button
              className={`nav-item ${active === "data-quality-center" ? "active" : ""}`}
              onClick={() => choose("data-quality-center")}
              title={collapsed ? "Data Quality Center" : undefined}
            >
              <FileCheck2 size={18} />
              <span>Data Quality Center</span>
              <em>12</em>
            </button>
            <button
              className={`nav-item ${active === "addon-control" ? "active" : ""}`}
              onClick={() => choose("addon-control")}
              title={collapsed ? "Add-on Control" : undefined}
            >
              <PackageSearch size={18} />
              <span>Add-on Control</span>
              <em>11</em>
            </button>
            <button
              className={`nav-item ${active === "dashboard" ? "active" : ""}`}
              onClick={() => choose("dashboard")}
              title={collapsed ? "Dashboard" : undefined}
            >
              <LayoutDashboard size={18} />
              <span>Dashboard</span>
            </button>
            <button
              className={`nav-item ${active === "module-map" ? "active" : ""}`}
              onClick={() => choose("module-map")}
              title={collapsed ? "All modules" : undefined}
            >
              <Blocks size={18} />
              <span>All modules</span>
              <em>{moduleCatalog.length}</em>
            </button>
          </div>

          {grouped.map((group) => (
            <div className="nav-group" key={group.category}>
              <p className="nav-section">{group.category}</p>
              {group.modules.map((module) => {
                const Icon = iconMap[module.icon] ?? Blocks;
                return (
                  <button
                    className={`nav-item ${active === module.id ? "active" : ""}`}
                    key={module.id}
                    onClick={() => choose(module.id)}
                    title={collapsed ? module.shortLabel : undefined}
                  >
                    <Icon size={18} />
                    <span>{module.shortLabel}</span>
                    {module.sources.includes("Authorized add-on") && <i />}
                  </button>
                );
              })}
            </div>
          ))}
        </nav>

        <div className="sidebar-footer">
          <button className="nav-item utility-item" onClick={() => choose("settings")}>
            <Settings2 size={18} />
            <span>Settings & setup</span>
          </button>
          <div className="sidebar-user">
            <Avatar small />
            <span>
              <strong>Abdul Wahab</strong>
              <small>Platform owner</small>
            </span>
            <MoreHorizontal size={17} />
          </div>
        </div>
      </aside>
    </>
  );
}

function Header({
  globalContext,
  dark,
  role,
  onMenu,
  onSearch,
  onTheme,
  onRole,
}: {
  globalContext: boolean;
  dark: boolean;
  role: string;
  onMenu: () => void;
  onSearch: () => void;
  onTheme: () => void;
  onRole: (role: string) => void;
}) {
  const [roleOpen, setRoleOpen] = useState(false);
  const [notificationsOpen, setNotificationsOpen] = useState(false);

  return (
    <header className="topbar">
      <div className="mobile-heading">
        <button className="icon-button menu-button" onClick={onMenu} aria-label="Open navigation">
          <Menu size={20} />
        </button>
        <span className="mobile-brand">School ERP + LMS</span>
      </div>

      <button className="command-trigger" onClick={onSearch}>
        <Search size={18} />
        <span>Search students, modules, reports or actions…</span>
        <kbd>
          <Command size={12} /> K
        </kbd>
      </button>

      <div className="topbar-actions">
        <button className="context-pill">
          {globalContext ? <Building2 size={14} /> : <MapPin size={14} />}
          <span>{globalContext ? "All institutions" : "Allahabad Campus"}</span>
          <ChevronDown size={13} />
        </button>
        <button className="context-pill session-pill">
          {globalContext ? <Globe2 size={14} /> : <CalendarDays size={14} />}
          <span>{globalContext ? "All regions" : "2026–27"}</span>
          <ChevronDown size={13} />
        </button>
        <button className="icon-button" onClick={onTheme} aria-label={dark ? "Use light theme" : "Use dark theme"}>
          {dark ? <Sun size={18} /> : <Moon size={18} />}
        </button>

        <div className="popover-wrap">
          <button
            className="icon-button notification-button"
            onClick={() => setNotificationsOpen((value) => !value)}
            aria-label="Notifications"
          >
            <Bell size={18} />
            <span />
          </button>
          {notificationsOpen && (
            <div className="popover notification-popover">
              <div className="popover-head">
                <div>
                  <strong>Notifications</strong>
                  <small>5 require attention</small>
                </div>
                <button className="text-button" onClick={() => setNotificationsOpen(false)}>Mark all read</button>
              </div>
              {[
                ["Attendance not submitted", "Grade 7-B · 2 periods", "rose"],
                ["Payment promise due", "5 family accounts today", "amber"],
                ["Result approval", "Grade 8 Term I is ready", "violet"],
                ["Route R-07 delayed", "Parents already notified", "blue"],
              ].map(([title, detail, tone]) => (
                <button className="notification-row" key={title}>
                  <span className={`notification-dot ${tone}`} />
                  <span>
                    <strong>{title}</strong>
                    <small>{detail}</small>
                  </span>
                  <ChevronRight size={15} />
                </button>
              ))}
            </div>
          )}
        </div>

        <div className="popover-wrap role-wrap">
          <button className="role-trigger" onClick={() => setRoleOpen((value) => !value)}>
            <Avatar small />
            <span>
              <strong>{role}</strong>
              <small>Role workspace</small>
            </span>
            <ChevronDown size={14} />
          </button>
          {roleOpen && (
            <div className="popover role-popover">
              <div className="popover-head">
                <div>
                  <strong>Preview role workspace</strong>
                  <small>Navigation and priorities adapt by role</small>
                </div>
              </div>
              {portalRoles.map((portalRole) => (
                <button
                  className={portalRole === role ? "selected" : ""}
                  key={portalRole}
                  onClick={() => {
                    onRole(portalRole);
                    setRoleOpen(false);
                  }}
                >
                  <span className="role-icon"><UserCog size={16} /></span>
                  <span>{portalRole}</span>
                  {portalRole === role && <Check size={15} />}
                </button>
              ))}
            </div>
          )}
        </div>
      </div>
    </header>
  );
}

function PageHeading({
  eyebrow,
  title,
  description,
  onQuickAdd,
}: {
  eyebrow: string;
  title: string;
  description: string;
  onQuickAdd: () => void;
}) {
  return (
    <div className="page-heading">
      <div>
        <div className="eyebrow">
          <span>{eyebrow}</span>
          <ChevronRight size={13} />
          <span>Allahabad Campus</span>
        </div>
        <h1>{title}</h1>
        <p>{description}</p>
      </div>
      <div className="page-actions">
        <button className="button secondary">
          <Download size={16} />
          <span>Export</span>
        </button>
        <button className="button primary" onClick={onQuickAdd}>
          <Plus size={17} />
          <span>Quick add</span>
        </button>
      </div>
    </div>
  );
}

function Dashboard({ role, onSelect, onQuickAdd }: { role: string; onSelect: (id: string) => void; onQuickAdd: () => void }) {
  const attendanceBars = [82, 89, 91, 87, 93, 92, 94, 90, 92, 95, 91, 92];

  return (
    <>
      <PageHeading
        eyebrow={role}
        title="School command center"
        description="One operational view across admissions, academics, learning, finance, people and student care."
        onQuickAdd={onQuickAdd}
      />

      <section className="quick-actions" aria-label="Quick actions">
        {quickActions.map((action) => {
          const Icon = action.icon;
          return (
            <button key={action.label} onClick={() => onSelect(action.target)}>
              <span className={`quick-icon ${action.tone}`}><Icon size={19} /></span>
              <span>
                <strong>{action.label}</strong>
                <small>{action.detail}</small>
              </span>
              <ArrowUpRight size={16} />
            </button>
          );
        })}
      </section>

      <section className="kpi-grid">
        {dashboardKpis.map((kpi) => {
          const Icon = iconMap[kpi.icon] ?? BarChart3;
          return (
            <article className={`kpi-card tone-${kpi.tone}`} key={kpi.label}>
              <div className="kpi-card-head">
                <span className="kpi-icon"><Icon size={18} /></span>
                <TrendingUp size={15} />
              </div>
              <p>{kpi.label}</p>
              <strong>{kpi.value}</strong>
              <small>{kpi.detail}</small>
            </article>
          );
        })}
      </section>

      <section className="dashboard-grid">
        <article className="panel attendance-panel">
          <div className="panel-heading">
            <div>
              <div className="heading-line">
                <h2>Attendance pulse</h2>
                <StatusPill tone="green">Live today</StatusPill>
              </div>
              <p>Student presence by period · 27 July 2026</p>
            </div>
            <button className="text-button" onClick={() => onSelect("attendance")}>Open attendance <ArrowRight size={14} /></button>
          </div>
          <div className="mini-stats">
            <span><strong>1,430</strong><small>Present</small></span>
            <span><strong>82</strong><small>Absent</small></span>
            <span><strong>36</strong><small>Late / excused</small></span>
            <span><strong>94%</strong><small>Staff present</small></span>
          </div>
          <div className="attendance-chart" role="img" aria-label="Attendance varies between 82 and 95 percent across twelve periods">
            <div className="chart-grid-lines"><i /><i /><i /><i /></div>
            <div className="attendance-bars">
              {attendanceBars.map((value, index) => (
                <span key={`${value}-${index}`} style={{ height: `${value}%` }}>
                  {index === attendanceBars.length - 1 && <em>{value}%</em>}
                </span>
              ))}
            </div>
          </div>
          <div className="chart-labels"><span>Period 1</span><span>Period 6</span><span>Period 12</span></div>
        </article>

        <article className="panel collection-panel">
          <div className="panel-heading">
            <div>
              <div className="heading-line">
                <h2>Fee collection</h2>
                <StatusPill tone="amber">July cycle</StatusPill>
              </div>
              <p>Invoices, payments and outstanding</p>
            </div>
            <button className="icon-button"><MoreHorizontal size={18} /></button>
          </div>
          <div className="collection-content">
            <div className="donut">
              <div><strong>78.3%</strong><small>collected</small></div>
            </div>
            <div className="collection-legend">
              <span><i className="green" /><small>Collected</small><strong>PKR 3.2M</strong></span>
              <span><i className="amber" /><small>Outstanding</small><strong>PKR 886K</strong></span>
              <span><i className="violet" /><small>Concessions</small><strong>PKR 164K</strong></span>
            </div>
          </div>
          <button className="panel-action" onClick={() => onSelect("finance")}>Open family ledgers <ChevronRight size={15} /></button>
        </article>

        <article className="panel operations-panel">
          <div className="panel-heading">
            <div>
              <div className="heading-line">
                <h2>Operations requiring action</h2>
                <StatusPill tone="rose">18 open</StatusPill>
              </div>
              <p>Prioritized for authorized human review</p>
            </div>
            <button className="text-button">View all</button>
          </div>
          <div className="operation-list">
            {[
              { icon: ClipboardCheck, title: "Attendance not submitted", detail: "Grade 7-B · 2 periods", count: "2", tone: "rose", target: "attendance" },
              { icon: WalletCards, title: "Payment promises due", detail: "Family account follow-up", count: "5", tone: "amber", target: "finance" },
              { icon: FileCheck2, title: "Results awaiting approval", detail: "Grade 8 Term I", count: "7", tone: "violet", target: "examinations" },
              { icon: BusFront, title: "Transport alerts", detail: "Delay and document expiry", count: "3", tone: "blue", target: "transport" },
            ].map((item) => {
              const Icon = item.icon;
              return (
                <button key={item.title} onClick={() => onSelect(item.target)}>
                  <span className={`operation-icon ${item.tone}`}><Icon size={17} /></span>
                  <span><strong>{item.title}</strong><small>{item.detail}</small></span>
                  <em>{item.count}</em>
                  <ChevronRight size={15} />
                </button>
              );
            })}
          </div>
        </article>

        <article className="panel admissions-panel">
          <div className="panel-heading">
            <div>
              <h2>Admissions funnel</h2>
              <p>2026–27 intake · all grades</p>
            </div>
            <button className="text-button" onClick={() => onSelect("admissions")}>Open CRM</button>
          </div>
          <div className="funnel-list">
            {[
              ["Enquiries", 186, 100, "violet"],
              ["Applications", 92, 72, "blue"],
              ["Eligible", 68, 54, "cyan"],
              ["Offers", 47, 39, "amber"],
              ["Enrolled", 38, 31, "green"],
            ].map(([label, value, width, tone]) => (
              <div key={String(label)}>
                <span><strong>{label}</strong><em>{value}</em></span>
                <i><b className={String(tone)} style={{ width: `${width}%` }} /></i>
              </div>
            ))}
          </div>
          <div className="funnel-foot"><span>20.4% enquiry-to-enrollment</span><strong>128 seats remaining</strong></div>
        </article>

        <article className="panel schedule-panel">
          <div className="panel-heading">
            <div>
              <h2>Today across campus</h2>
              <p>Classes, approvals and operational events</p>
            </div>
            <button className="text-button" onClick={() => onSelect("timetable")}>Full calendar</button>
          </div>
          <div className="timeline">
            {[
              ["08:00", "Morning attendance closes", "All grades", "blue"],
              ["09:30", "Grade 8 weekly assessment", "Examination Hall A", "violet"],
              ["11:15", "Fee reconciliation review", "Finance office", "amber"],
              ["13:30", "Parent-teacher appointments", "12 confirmed", "green"],
            ].map(([time, title, detail, tone]) => (
              <div className="timeline-row" key={time}>
                <span className="timeline-time">{time}</span>
                <span className={`timeline-node ${tone}`} />
                <span><strong>{title}</strong><small>{detail}</small></span>
              </div>
            ))}
          </div>
        </article>

        <article className="panel ecosystem-panel">
          <div className="panel-heading">
            <div>
              <h2>Complete product coverage</h2>
              <p>Smart School parity plus the agreed universal platform</p>
            </div>
            <ShieldCheck size={20} />
          </div>
          <div className="coverage-grid">
            <button onClick={() => onSelect("module-map")}><strong>{moduleCatalog.length}</strong><span>Domain modules</span></button>
            <button onClick={() => onSelect("module-map")}><strong>{moduleCatalog.reduce((sum, module) => sum + module.features.length, 0)}+</strong><span>Mapped capabilities</span></button>
            <button onClick={() => onSelect("module-map")}><strong>{addOns.length}</strong><span>Authorized add-ons</span></button>
            <button onClick={() => onSelect("settings")}><strong>{roleTemplates.length}</strong><span>Role templates</span></button>
          </div>
          <button className="panel-action" onClick={() => onSelect("module-map")}>Explore complete module map <ArrowRight size={15} /></button>
        </article>
      </section>
    </>
  );
}

function StudentDirectory() {
  const [search, setSearch] = useState("");
  const filteredStudents = students.filter((student) =>
    `${student.name} ${student.id} ${student.className} ${student.guardian}`.toLowerCase().includes(search.toLowerCase()),
  );

  return (
    <article className="panel directory-panel">
      <div className="panel-heading directory-heading">
        <div>
          <h2>Student directory</h2>
          <p>Identity, family, enrollment, attendance and ledger context</p>
        </div>
        <div className="table-tools">
          <label>
            <Search size={15} />
            <input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Search students…" />
          </label>
          <button className="button secondary"><Filter size={15} /> Filter</button>
          <button className="button primary"><UserRoundPlus size={16} /> Add student</button>
        </div>
      </div>
      <div className="data-table-wrap">
        <table className="data-table">
          <thead>
            <tr><th>Student</th><th>Admission ID</th><th>Class</th><th>Guardian</th><th>Attendance</th><th>Fee balance</th><th>Status</th><th /></tr>
          </thead>
          <tbody>
            {filteredStudents.map((student) => (
              <tr key={student.id}>
                <td><span className="student-cell"><Avatar initials={student.initials} tone={student.tone} small /><strong>{student.name}</strong></span></td>
                <td><code>{student.id}</code></td>
                <td>{student.className}</td>
                <td>{student.guardian}</td>
                <td><span className={student.attendance < 80 ? "metric-danger" : ""}>{student.attendance}%</span></td>
                <td><span className={student.balance === "Paid" ? "metric-success" : ""}>{student.balance}</span></td>
                <td><StatusPill tone={student.status === "Active" ? "green" : "amber"}>{student.status}</StatusPill></td>
                <td><button className="icon-button"><MoreHorizontal size={17} /></button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <div className="table-footer"><span>Showing {filteredStudents.length} of 1,548 students</span><div><button><ChevronLeft size={15} /></button><button className="active">1</button><button>2</button><button>3</button><button><ChevronRight size={15} /></button></div></div>
    </article>
  );
}

function TimetableWorkspace() {
  const days = ["Mon", "Tue", "Wed", "Thu", "Fri"];
  return (
    <article className="panel timetable-panel">
      <div className="panel-heading">
        <div>
          <h2>Weekly timetable</h2>
          <p>Classes, teachers, rooms and conflicts · 27–31 July</p>
        </div>
        <div className="segmented"><button>Day</button><button className="active">Week</button><button>Month</button></div>
      </div>
      <div className="timetable-grid">
        <div className="time-column">
          <span />
          {["08:00", "09:00", "10:00", "11:00", "12:00"].map((time) => <span key={time}>{time}</span>)}
        </div>
        {days.map((day, dayIndex) => (
          <div className="day-column" key={day}>
            <div className="day-head"><span>{day}</span><strong>{27 + dayIndex}</strong></div>
            <div className="day-slots">{[0, 1, 2, 3, 4].map((row) => <i key={row} />)}</div>
            {timetable.filter((item) => item.day === day).map((item) => (
              <button className={`class-event ${item.tone}`} key={item.subject} style={{ gridRow: item.row + 2 }}>
                <small>{item.time}</small><strong>{item.subject}</strong><span>{item.detail}</span>
              </button>
            ))}
          </div>
        ))}
      </div>
    </article>
  );
}

function ModuleWorkspace({
  module,
  onQuickAdd,
}: {
  module: ModuleRecord;
  onQuickAdd: () => void;
}) {
  const [tab, setTab] = useState<"overview" | "capabilities" | "reports">("overview");
  const Icon = iconMap[module.icon] ?? Blocks;

  return (
    <>
      <PageHeading
        eyebrow={module.category}
        title={module.label}
        description={module.description}
        onQuickAdd={onQuickAdd}
      />

      <section className="module-hero panel">
        <span className={`module-hero-icon icon-${module.icon}`}><Icon size={25} /></span>
        <div className="module-hero-copy">
          <SourcePills sources={module.sources} />
          <h2>{module.shortLabel} workspace</h2>
          <p>{module.features.length} mapped capabilities are organized into daily work, approvals, reports and setup.</p>
        </div>
        <div className="module-hero-meta">
          <span><CheckCircle2 size={16} /><strong>Role aware</strong><small>Scoped access</small></span>
          <span><ShieldCheck size={16} /><strong>Auditable</strong><small>Human authority</small></span>
        </div>
      </section>

      <section className="metric-grid">
        {module.metrics.map((metric, index) => (
          <article className="metric-card" key={metric.label}>
            <div><span className={`metric-index metric-${index + 1}`}>{String(index + 1).padStart(2, "0")}</span><ArrowUpRight size={15} /></div>
            <p>{metric.label}</p><strong>{metric.value}</strong><small>{metric.detail}</small>
          </article>
        ))}
      </section>

      <div className="workspace-tabs">
        <button className={tab === "overview" ? "active" : ""} onClick={() => setTab("overview")}>Overview & work queue</button>
        <button className={tab === "capabilities" ? "active" : ""} onClick={() => setTab("capabilities")}>All capabilities <em>{module.features.length}</em></button>
        <button className={tab === "reports" ? "active" : ""} onClick={() => setTab("reports")}>Reports & controls</button>
      </div>

      {tab === "overview" && (
        <section className="module-layout">
          <article className="panel work-queue">
            <div className="panel-heading">
              <div><h2>Work queue</h2><p>Current campus · prioritized operational records</p></div>
              <button className="text-button">View complete queue</button>
            </div>
            <div className="queue-list">
              {module.queue.map((item) => (
                <button key={item.title}>
                  <span className={`queue-status ${item.tone}`} />
                  <span><strong>{item.title}</strong><small>{item.meta}</small></span>
                  <StatusPill tone={item.tone}>{item.status}</StatusPill>
                  <ChevronRight size={15} />
                </button>
              ))}
            </div>
            <button className="panel-action">Open operational register <ArrowRight size={15} /></button>
          </article>

          <article className="panel capability-summary">
            <div className="panel-heading">
              <div><h2>Primary capabilities</h2><p>Daily work available in this module</p></div>
              <StatusPill tone="blue">{module.features.length} mapped</StatusPill>
            </div>
            <div className="capability-mini-list">
              {module.features.slice(0, 7).map((feature) => (
                <button key={feature}><span><Check size={14} /></span><strong>{feature}</strong><ChevronRight size={14} /></button>
              ))}
            </div>
            <button className="panel-action" onClick={() => setTab("capabilities")}>View all capabilities <ArrowRight size={15} /></button>
          </article>
        </section>
      )}

      {tab === "capabilities" && (
        <article className="panel capability-catalog">
          <div className="panel-heading">
            <div><h2>{module.label} capability map</h2><p>Visible scope from Smart School parity, authorized add-ons and our expanded platform baseline.</p></div>
            <SourcePills sources={module.sources} />
          </div>
          <div className="capability-grid">
            {module.features.map((feature, index) => (
              <button key={feature}>
                <span>{String(index + 1).padStart(2, "0")}</span>
                <strong>{feature}</strong>
                <ArrowUpRight size={15} />
              </button>
            ))}
          </div>
        </article>
      )}

      {tab === "reports" && (
        <section className="report-layout">
          <article className="panel report-builder-card">
            <div className="report-illustration"><BarChart3 size={30} /></div>
            <div><StatusPill tone="violet">Role-aware BI</StatusPill><h2>Reports and operational analytics</h2><p>Save filters, compare campuses, schedule delivery and export only the records this role is authorized to see.</p></div>
            <button className="button primary">Open report library</button>
          </article>
          <article className="panel control-list">
            <div className="panel-heading"><div><h2>Governance controls</h2><p>Applied across every workflow</p></div></div>
            {[
              ["Campus and session context", "Required for every write"],
              ["Role and field permissions", "Fail closed"],
              ["Approval and audit history", "Immutable evidence"],
              ["Export and print authorization", "Purpose limited"],
              ["AI recommendation boundary", "Human decision required"],
            ].map(([title, detail]) => <span key={title}><ShieldCheck size={17} /><span><strong>{title}</strong><small>{detail}</small></span><CheckCircle2 size={16} /></span>)}
          </article>
        </section>
      )}

      {module.id === "students" && <StudentDirectory />}
      {module.id === "timetable" && <TimetableWorkspace />}
    </>
  );
}

function ModuleMap({ onSelect, onQuickAdd }: { onSelect: (id: string) => void; onQuickAdd: () => void }) {
  const [query, setQuery] = useState("");
  const [filter, setFilter] = useState<"All" | ModuleSource>("All");

  const filtered = moduleCatalog.filter((module) => {
    const matchesQuery = `${module.label} ${module.description} ${module.features.join(" ")}`.toLowerCase().includes(query.toLowerCase());
    const matchesFilter = filter === "All" || module.sources.includes(filter);
    return matchesQuery && matchesFilter;
  });

  const counts = {
    features: moduleCatalog.reduce((sum, module) => sum + module.features.length, 0),
    smart: moduleCatalog.filter((module) => module.sources.includes("Smart School core")).length,
    addon: moduleCatalog.filter((module) => module.sources.includes("Authorized add-on")).length,
  };

  return (
    <>
      <PageHeading
        eyebrow="Complete product scope"
        title="All modules & feature coverage"
        description="The complete School Management System, ERP and LMS—not a generic dashboard template."
        onQuickAdd={onQuickAdd}
      />

      <section className="scope-banner">
        <div><span><Blocks size={22} /></span><strong>{moduleCatalog.length}</strong><small>Domain modules</small></div>
        <div><span><CheckCircle2 size={22} /></span><strong>{counts.features}+</strong><small>Mapped capabilities</small></div>
        <div><span><School size={22} /></span><strong>{counts.smart}</strong><small>Smart School core areas</small></div>
        <div><span><PackageSearch size={22} /></span><strong>{addOns.length}</strong><small>Authorized add-ons</small></div>
        <div><span><UserCog size={22} /></span><strong>{roleTemplates.length}</strong><small>Role templates</small></div>
      </section>

      <section className="catalog-toolbar">
        <label><Search size={16} /><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search any module or capability…" /></label>
        <div className="filter-pills">
          {(["All", "Smart School core", "Authorized add-on", "Expanded scope"] as const).map((option) => (
            <button className={filter === option ? "active" : ""} key={option} onClick={() => setFilter(option)}>{option === "All" ? "All coverage" : sourceCopy[option]}</button>
          ))}
        </div>
      </section>

      <section className="module-card-grid">
        {filtered.map((module) => {
          const Icon = iconMap[module.icon] ?? Blocks;
          return (
            <button className="module-card" key={module.id} onClick={() => onSelect(module.id)}>
              <div className="module-card-top">
                <span className={`module-card-icon icon-${module.icon}`}><Icon size={22} /></span>
                <span className="module-number">{String(moduleCatalog.indexOf(module) + 1).padStart(2, "0")}</span>
              </div>
              <span className="module-category">{module.category}</span>
              <h2>{module.label}</h2>
              <p>{module.description}</p>
              <SourcePills sources={module.sources} />
              <div className="module-card-foot"><span>{module.features.length} capabilities</span><strong>Open module <ArrowRight size={14} /></strong></div>
            </button>
          );
        })}
      </section>

      <article className="panel addon-register">
        <div className="panel-heading">
          <div><h2>Authorized Smart School add-ons</h2><p>All eleven supplied add-ons are represented inside their functional modules.</p></div>
          <StatusPill tone="green">{addOns.length} / {addOns.length} mapped</StatusPill>
        </div>
        <div className="addon-grid">
          {addOns.map((addon) => (
            <span key={addon.name}><span><PackageSearch size={16} /></span><span><strong>{addon.name}</strong><small>{addon.area}</small></span><em>v{addon.version}</em></span>
          ))}
        </div>
      </article>
    </>
  );
}

function SettingsWorkspace({ onQuickAdd }: { onQuickAdd: () => void }) {
  return (
    <>
      <PageHeading
        eyebrow="Platform administration"
        title="Settings, roles & implementation scope"
        description="Institution, campus, academic, security, integration and role configuration."
        onQuickAdd={onQuickAdd}
      />
      <section className="settings-grid">
        <article className="panel settings-card">
          <div className="panel-heading"><div><h2>Institution context</h2><p>Current workspace configuration</p></div><Building2 size={19} /></div>
          {[
            ["Institution", "Islamia Model Public School"],
            ["Campus", "Allahabad Campus"],
            ["Academic session", "2026–27"],
            ["Default locale", "English · Urdu · RTL ready"],
            ["Currency", "PKR · Pakistan"],
          ].map(([label, value]) => <button key={label}><span><small>{label}</small><strong>{value}</strong></span><ChevronRight size={15} /></button>)}
        </article>
        <article className="panel settings-card">
          <div className="panel-heading"><div><h2>Security & access</h2><p>Fail-closed platform controls</p></div><ShieldCheck size={19} /></div>
          {[
            ["Multi-factor authentication", "Required for privileged roles"],
            ["Role and permission policies", `${roleTemplates.length} templates`],
            ["Audit trail", "Enabled for every write"],
            ["Data export controls", "Purpose and approval required"],
            ["AI decision boundary", "Human authority enforced"],
          ].map(([label, value]) => <button key={label}><span><small>{label}</small><strong>{value}</strong></span><CheckCircle2 size={16} /></button>)}
        </article>
      </section>
      <article className="panel role-register">
        <div className="panel-heading"><div><h2>Complete role catalogue</h2><p>Institution-ready templates that can be narrowed or extended per tenant.</p></div><StatusPill tone="blue">{roleTemplates.length} groups</StatusPill></div>
        <div className="role-grid">{roleTemplates.map((role, index) => <span key={role}><em>{String(index + 1).padStart(2, "0")}</em><strong>{role}</strong></span>)}</div>
      </article>
    </>
  );
}

function CommandPalette({
  open,
  onClose,
  onSelect,
}: {
  open: boolean;
  onClose: () => void;
  onSelect: (id: string) => void;
}) {
  const [query, setQuery] = useState("");
  const results = moduleCatalog.filter((module) =>
    `${module.label} ${module.features.join(" ")}`.toLowerCase().includes(query.toLowerCase()),
  ).slice(0, 8);

  if (!open) return null;
  return (
    <div className="modal-layer" role="dialog" aria-modal="true" aria-label="Command search">
      <button className="modal-backdrop" onClick={onClose} aria-label="Close command search" />
      <div className="command-modal">
        <label><Search size={20} /><input autoFocus value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Search modules, features and actions…" /><kbd>ESC</kbd></label>
        <div className="command-results">
          <p>Modules and capabilities</p>
          {results.map((module) => {
            const Icon = iconMap[module.icon] ?? Blocks;
            return (
              <button key={module.id} onClick={() => { onSelect(module.id); onClose(); }}>
                <span className={`command-icon icon-${module.icon}`}><Icon size={17} /></span>
                <span><strong>{module.label}</strong><small>{module.features.slice(0, 2).join(" · ")}</small></span>
                <kbd>↵</kbd>
              </button>
            );
          })}
        </div>
        <div className="command-footer"><span><kbd>↑↓</kbd> Navigate</span><span><kbd>↵</kbd> Open</span><span><kbd>Esc</kbd> Close</span></div>
      </div>
    </div>
  );
}

function QuickAdd({
  open,
  onClose,
  onSelect,
}: {
  open: boolean;
  onClose: () => void;
  onSelect: (id: string) => void;
}) {
  if (!open) return null;
  return (
    <div className="modal-layer" role="dialog" aria-modal="true" aria-label="Quick add">
      <button className="modal-backdrop" onClick={onClose} aria-label="Close quick add" />
      <div className="quick-modal">
        <div className="quick-modal-head"><div><strong>Quick add</strong><small>Start a common workflow in the current campus</small></div><button className="icon-button" onClick={onClose}><X size={18} /></button></div>
        <div className="quick-modal-grid">
          {quickActions.map((action) => {
            const Icon = action.icon;
            return <button key={action.label} onClick={() => { onSelect(action.target); onClose(); }}><span className={`quick-icon ${action.tone}`}><Icon size={20} /></span><span><strong>{action.label}</strong><small>{action.detail}</small></span><ChevronRight size={15} /></button>;
          })}
        </div>
      </div>
    </div>
  );
}

export default function PlatformShell() {
  const [active, setActive] = useState("saas-admin");
  const [role, setRole] = useState("Platform Owner");
  const [dark, setDark] = useState(false);
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [commandOpen, setCommandOpen] = useState(false);
  const [quickAddOpen, setQuickAddOpen] = useState(false);

  const activeModule = moduleCatalog.find((module) => module.id === active);
  const isAcademicOperations = ["attendance", "timetable", "examinations"].includes(active);
  const isAdmissionsFinance = ["admissions", "finance"].includes(active);
  const isLearningOperations = ["lms", "live-classes", "communications"].includes(active);
  const isOperationalSuite = ["hr", "library", "transport", "hostel", "inventory"].includes(active);
  const isIntelligenceSuite = ["reports", "ai"].includes(active);
  const isMobileSuite = active === "mobile-apps";
  const isReleaseSuite = active === "release";
  const isWellbeingSuite = active === "care";
  const isFamilyEngagementSuite = active === "family-engagement";
  const isCampusSafetySuite = active === "campus-safety";
  const isCareerAlumniSuite = active === "ecosystem";
  const isCurriculumQualitySuite = active === "academics";

  useEffect(() => {
    const handler = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
        event.preventDefault();
        setCommandOpen(true);
      }
      if (event.key === "Escape") {
        setCommandOpen(false);
        setQuickAddOpen(false);
      }
    };
    window.addEventListener("keydown", handler);
    return () => window.removeEventListener("keydown", handler);
  }, []);

  return (
    <div className={`platform ${dark ? "dark" : ""} ${collapsed ? "sidebar-collapsed" : ""}`}>
      <Sidebar
        active={active}
        collapsed={collapsed}
        mobileOpen={mobileOpen}
        onClose={() => setMobileOpen(false)}
        onCollapse={() => setCollapsed((value) => !value)}
        onSelect={setActive}
      />
      <div className="app-frame">
        <Header
          globalContext={active === "saas-admin" || active === "delivery" || active === "release" || active === "import-center" || active === "workflow-center" || active === "integration-center" || active === "configuration-center" || active === "data-quality-center" || active === "addon-control"}
          dark={dark}
          role={role}
          onMenu={() => setMobileOpen(true)}
          onRole={setRole}
          onSearch={() => setCommandOpen(true)}
          onTheme={() => setDark((value) => !value)}
        />
        <main>
          {active === "saas-admin" && <SaasAdminWorkspace onQuickAdd={() => setQuickAddOpen(true)} />}
          {active === "delivery" && <DeliveryWorkspace />}
          {active === "import-center" && <ImportCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "document-center" && <DocumentCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "academic-year-rollover" && <AcademicYearRolloverWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "workflow-center" && <WorkflowCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "integration-center" && <IntegrationCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "configuration-center" && <ConfigurationCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "data-quality-center" && <DataQualityCenterWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "addon-control" && <AddonControlWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {active === "dashboard" && <Dashboard role={role} onSelect={setActive} onQuickAdd={() => setQuickAddOpen(true)} />}
          {active === "module-map" && <ModuleMap onSelect={setActive} onQuickAdd={() => setQuickAddOpen(true)} />}
          {active === "settings" && <SettingsWorkspace onQuickAdd={() => setQuickAddOpen(true)} />}
          {active === "students" && <SisWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {isAcademicOperations && <AcademicOperationsWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isAdmissionsFinance && <AdmissionsFinanceWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isLearningOperations && <LmsCommunicationsWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isOperationalSuite && <OperationsWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isIntelligenceSuite && <AnalyticsAiWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isMobileSuite && <MobileWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {isReleaseSuite && <ReleaseWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {(isWellbeingSuite || isFamilyEngagementSuite || isCampusSafetySuite) && <StudentCareWorkspace key={active} activeModule={active} onOpenDelivery={() => setActive("delivery")} />}
          {isCareerAlumniSuite && <CareerAlumniWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {isCurriculumQualitySuite && <CurriculumQualityWorkspace onOpenDelivery={() => setActive("delivery")} />}
          {activeModule && activeModule.id !== "students" && !isAcademicOperations && !isAdmissionsFinance && !isLearningOperations && !isOperationalSuite && !isIntelligenceSuite && !isMobileSuite && !isReleaseSuite && !isWellbeingSuite && !isFamilyEngagementSuite && !isCampusSafetySuite && !isCareerAlumniSuite && !isCurriculumQualitySuite && <ModuleWorkspace module={activeModule} onQuickAdd={() => setQuickAddOpen(true)} />}
        </main>
      </div>

      <nav className="mobile-nav" aria-label="Mobile navigation">
        {[
          ["dashboard", LayoutDashboard, "Home"],
          ["students", UsersRound, "Students"],
          ["finance", CircleDollarSign, "Fees"],
          ["lms", BookOpen, "Learning"],
          ["module-map", Blocks, "More"],
        ].map(([id, Icon, label]) => {
          const IconComponent = Icon as LucideIcon;
          return <button className={active === id ? "active" : ""} key={id as string} onClick={() => setActive(id as string)}><IconComponent size={19} /><span>{label as string}</span></button>;
        })}
      </nav>

      <CommandPalette open={commandOpen} onClose={() => setCommandOpen(false)} onSelect={setActive} />
      <QuickAdd open={quickAddOpen} onClose={() => setQuickAddOpen(false)} onSelect={setActive} />
    </div>
  );
}
