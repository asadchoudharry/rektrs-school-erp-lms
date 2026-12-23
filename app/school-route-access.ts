import { schoolRoutes, type SchoolRouteDefinition, type SchoolRouteId } from "./school-routes";

export type SchoolRouteAccessPolicy = {
  allOf?: readonly string[];
  anyOf?: readonly string[];
};

const permission = (value: string) => `permission:${value}`;

const commandCenterReads = [
  permission("sis.students.read"),
  permission("academic_operations.overview.read"),
  permission("admissions.applications.read"),
  permission("finance.family_accounts.read"),
  permission("lms.overview.read"),
  permission("operations.overview.read"),
  permission("student_care.overview.read"),
] as const;

export const schoolRouteAccess: Record<SchoolRouteId, SchoolRouteAccessPolicy> = {
  dashboard: { allOf: ["tenant:access"] },
  rewards: { allOf: ["tenant:access"], anyOf: [permission("rewards.points.read"), permission("rewards.badges.read"), permission("rewards.leaderboard.read"), permission("rewards.points.award"), permission("rewards.badges.manage"), permission("rewards.badges.award")] },
  students: { allOf: [permission("sis.students.read")] },
  "digital-id": { allOf: ["tenant:access"], anyOf: [permission("sis.students.read"), permission("operations.people.read")] },
  admissions: { allOf: [permission("admissions.applications.read")] },
  academics: { allOf: [permission("academics.structure.read")] },
  attendance: { allOf: [permission("attendance.registers.read")] },
  timetable: { allOf: [permission("timetable.entries.read")] },
  examinations: { allOf: [permission("exams.read")] },
  finance: { anyOf: [permission("finance.family_accounts.read"), permission("sis.portal.self")] },
  lms: { anyOf: [permission("lms.overview.read"), permission("lms.courses.read"), permission("lms.assessments.read"), permission("sis.portal.self")] },
  communications: { anyOf: [permission("communications.campaigns.read"), permission("sis.portal.self")] },
  hr: { allOf: [permission("operations.people.read")] },
  library: { allOf: [permission("operations.library.read")] },
  transport: { allOf: [permission("operations.transport.read")] },
  hostel: { allOf: [permission("operations.hostel.read")] },
  inventory: { allOf: [permission("operations.inventory.read")] },
  cafeteria: { anyOf: [permission("cafeteria.catalog.read"), permission("cafeteria.catalog.manage"), permission("cafeteria.orders.read"), permission("cafeteria.orders.create"), permission("cafeteria.orders.serve")] },
  "student-care": {
    anyOf: [
      permission("student_care.overview.read"),
      permission("family_engagement.services.read"),
      permission("campus_safety.readiness.read"),
      permission("wellbeing.support.read"),
      permission("sis.portal.self"),
    ],
  },
  reports: { anyOf: [permission("academic_reports.read"), permission("analytics.metrics.read")] },
  ai: {
    anyOf: [
      permission("intelligence.overview.read"),
      permission("intelligence.risk_signals.read"),
      permission("intelligence.ai_governance.read"),
    ],
  },
  settings: { allOf: ["tenant:access"] },
  staff: { allOf: ["tenant:access", "role:staff"] },
  teacher: { allOf: ["tenant:access", "role:teacher"] },
  student: { allOf: ["tenant:access", "role:student", permission("sis.portal.self")] },
  parent: { allOf: ["tenant:access", "role:guardian", permission("sis.portal.self")] },
  principal: { allOf: ["tenant:access"], anyOf: ["role:principal", "role:institution_owner"] },
  admin: { allOf: ["tenant:access", "role:institution_admin"] },
};

export function hasSchoolAbility(abilities: readonly string[], ability: string): boolean {
  // Laravel may authorize tenant owners with membership permission '*'.
  // A wildcard is a permission grant, never a role or tenant-login grant.
  return abilities.includes(ability)
    || (ability.startsWith("permission:") && abilities.includes("permission:*"));
}

export function hasAnySchoolAbility(abilities: readonly string[], required: readonly string[]): boolean {
  return required.some((ability) => hasSchoolAbility(abilities, ability));
}

export function canAccessSchoolRoute(routeId: SchoolRouteId, abilities: readonly string[]): boolean {
  if (routeId === "rewards" && !hasAnySchoolAbility(abilities, ["role:institution_admin", "role:teacher"])) return false;
  const policy = schoolRouteAccess[routeId];
  const allAllowed = (policy.allOf ?? []).every((ability) => hasSchoolAbility(abilities, ability));
  const anyAllowed = !policy.anyOf || policy.anyOf.length === 0 || hasAnySchoolAbility(abilities, policy.anyOf);
  return allAllowed && anyAllowed;
}

export function visibleSchoolRoutes(abilities: readonly string[]): SchoolRouteDefinition[] {
  return schoolRoutes.filter((route) => canAccessSchoolRoute(route.id, abilities));
}

export function commandCenterAbilityNames(): readonly string[] {
  return commandCenterReads;
}

export function schoolPermissionAbility(permissionName: string): string {
  return permission(permissionName);
}
