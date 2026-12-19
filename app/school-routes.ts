export type SchoolRouteId =
  | "dashboard"
  | "students"
  | "digital-id"
  | "rewards"
  | "admissions"
  | "academics"
  | "attendance"
  | "timetable"
  | "examinations"
  | "finance"
  | "lms"
  | "communications"
  | "hr"
  | "library"
  | "transport"
  | "hostel"
  | "inventory"
  | "cafeteria"
  | "student-care"
  | "reports"
  | "ai"
  | "settings"
  | "teacher"
  | "staff"
  | "student"
  | "parent"
  | "principal"
  | "admin";

export type SchoolRouteGroup = "School" | "Learning" | "Operations" | "Insights" | "Portals";

export type SchoolRouteDefinition = {
  id: SchoolRouteId;
  href: `/${string}`;
  label: string;
  shortLabel: string;
  description: string;
  group: SchoolRouteGroup;
  portal?: boolean;
};

export const schoolRoutes: SchoolRouteDefinition[] = [
  { id: "dashboard", href: "/dashboard", label: "School Dashboard", shortLabel: "Dashboard", group: "School", description: "Institution command center across students, academics, finance, learning and operations." },
  { id: "students", href: "/students", label: "Students", shortLabel: "Students", group: "School", description: "Live student information, households, guardians and enrollment context." },
  { id: "digital-id", href: "/digital-id", label: "Digital ID Cards", shortLabel: "Digital IDs", group: "School", description: "Issue, release, verify and print institution-scoped student and staff identity cards." },
  { id: "rewards", href: "/rewards", label: "Rewards & Gamification", shortLabel: "Rewards", group: "School", description: "Authorized point entries and badge definitions." },
  { id: "admissions", href: "/admissions", label: "Admissions", shortLabel: "Admissions", group: "School", description: "Applications, decisions and admission conversion status." },
  { id: "academics", href: "/academics", label: "Academics", shortLabel: "Academics", group: "School", description: "Programs, classes, sections, academic sessions and campus structure." },
  { id: "attendance", href: "/attendance", label: "Attendance", shortLabel: "Attendance", group: "School", description: "Student and staff attendance truth from the academic operations API." },
  { id: "timetable", href: "/timetable", label: "Timetable", shortLabel: "Timetable", group: "School", description: "Timetable entries, conflicts and substitutions." },
  { id: "examinations", href: "/examinations", label: "Examinations", shortLabel: "Exams", group: "School", description: "Exam setup, assessments, result state and publication." },
  { id: "finance", href: "/finance", label: "Fees & Finance", shortLabel: "Finance", group: "School", description: "Family accounts, billed/open balances and collection status." },
  { id: "lms", href: "/lms", label: "LMS", shortLabel: "LMS", group: "Learning", description: "Courses, enrollments, assessments and live-class operations." },
  { id: "communications", href: "/communications", label: "Communications", shortLabel: "Messages", group: "Learning", description: "Approved communication campaigns and delivery status." },
  { id: "hr", href: "/hr", label: "HR & Staff", shortLabel: "HR", group: "Operations", description: "Employees, leave, benefits and payroll review." },
  { id: "library", href: "/library", label: "Library", shortLabel: "Library", group: "Operations", description: "Catalog, active loans and reservations." },
  { id: "transport", href: "/transport", label: "Transport", shortLabel: "Transport", group: "Operations", description: "Routes, vehicles, rider assignments and maintenance status." },
  { id: "hostel", href: "/hostel", label: "Hostel", shortLabel: "Hostel", group: "Operations", description: "Rooms, allocations, leave requests and welfare queue." },
  { id: "inventory", href: "/inventory", label: "Inventory & Procurement", shortLabel: "Inventory", group: "Operations", description: "Stock, movements, requisitions and asset status." },
  { id: "cafeteria", href: "/cafeteria", label: "Cafeteria", shortLabel: "Cafeteria", group: "Operations", description: "Campus menus, meal plans, student orders and food-service records." },
  { id: "student-care", href: "/student-care", label: "Student Care", shortLabel: "Student Care", group: "Operations", description: "Family service, wellbeing and campus-safety summaries with privacy boundaries." },
  { id: "reports", href: "/reports", label: "Reports", shortLabel: "Reports", group: "Insights", description: "Academic report jobs and published analytics metrics." },
  { id: "ai", href: "/ai", label: "AI & Intelligence", shortLabel: "AI", group: "Insights", description: "Human-review analytics and governed AI runtime status." },
  { id: "settings", href: "/settings", label: "School Context & Settings", shortLabel: "Settings", group: "Insights", description: "Authenticated tenant, institution, campus and academic-session context." },
  { id: "staff", href: "/staff", label: "Staff Self-Service", shortLabel: "Staff", group: "Portals", portal: true, description: "Personal employee profile, attendance, leave, benefits and approved payslips." },
  { id: "teacher", href: "/teacher", label: "Teacher Dashboard", shortLabel: "Teacher", group: "Portals", portal: true, description: "Teacher-scoped academic operations dashboard." },
  { id: "student", href: "/student", label: "Student Dashboard", shortLabel: "Student", group: "Portals", portal: true, description: "Linked student portal view with learning and finance summaries." },
  { id: "parent", href: "/parent", label: "Parent / Guardian Dashboard", shortLabel: "Parent", group: "Portals", portal: true, description: "Guardian-linked child, learning and finance summaries." },
  { id: "principal", href: "/principal", label: "Principal Dashboard", shortLabel: "Principal", group: "Portals", portal: true, description: "Institution leadership command center." },
  { id: "admin", href: "/admin", label: "School Administrator Dashboard", shortLabel: "School Admin", group: "Portals", portal: true, description: "Administrator command center under the current school context." },
];

const routeIndex = new Map<SchoolRouteId, SchoolRouteDefinition>(schoolRoutes.map((route) => [route.id, route]));

export function schoolRouteById(id: SchoolRouteId): SchoolRouteDefinition {
  const route = routeIndex.get(id);
  if (!route) throw new Error(`Unknown school route: ${id}`);
  return route;
}

export function isSchoolRouteId(value: string): value is SchoolRouteId {
  return routeIndex.has(value as SchoolRouteId);
}

export const schoolRouteGroups: SchoolRouteGroup[] = ["School", "Learning", "Operations", "Insights", "Portals"];
