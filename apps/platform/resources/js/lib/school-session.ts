import type {
  IssuedAccessToken,
  SchoolAcademicSessionOption,
  SchoolCampusOption,
  SchoolInstitutionOption,
  SchoolTenantContextOption,
} from "@contracts/authentication-client";

export type SchoolSession = {
  accessToken: string;
  expiresAt: string;
  abilities: string[];
  email: string;
  context: SchoolTenantContextOption;
  institution: SchoolInstitutionOption;
  campus: SchoolCampusOption;
  academicSession: SchoolAcademicSessionOption | null;
};

export function createSchoolSession(input: {
  token: IssuedAccessToken;
  email: string;
  context: SchoolTenantContextOption;
  institutionId?: string;
  campusId?: string;
  academicSessionId?: string | null;
}): SchoolSession {
  const institution =
    input.context.institutions.find((item) => item.id === input.institutionId) ??
    input.context.institutions[0];

  if (!institution) {
    throw new Error("The selected school has no active institution available.");
  }

  const campus =
    institution.campuses.find((item) => item.id === input.campusId) ??
    institution.campuses[0];

  if (!campus) {
    throw new Error("The selected institution has no active campus available.");
  }

  const academicSession =
    campus.academic_sessions.find((item) => item.id === input.academicSessionId) ??
    campus.academic_sessions.find((item) => item.is_current) ??
    campus.academic_sessions[0] ??
    null;

  if (input.token.tenant_id !== input.context.tenant.id) {
    throw new Error("The issued token does not match the selected school tenant.");
  }

  return {
    accessToken: input.token.token,
    expiresAt: input.token.expires_at,
    abilities: input.token.abilities,
    email: input.email,
    context: input.context,
    institution,
    campus,
    academicSession,
  };
}

export function updateSchoolScope(
  session: SchoolSession,
  input: { institutionId: string; campusId?: string; academicSessionId?: string | null },
): SchoolSession {
  const institution = session.context.institutions.find((item) => item.id === input.institutionId);
  if (!institution) throw new Error("Selected institution is not available in this school context.");

  const campus =
    institution.campuses.find((item) => item.id === input.campusId) ??
    institution.campuses[0];
  if (!campus) throw new Error("Selected institution has no active campus.");

  const academicSession =
    campus.academic_sessions.find((item) => item.id === input.academicSessionId) ??
    campus.academic_sessions.find((item) => item.is_current) ??
    campus.academic_sessions[0] ??
    null;

  return { ...session, institution, campus, academicSession };
}

export function can(session: SchoolSession, permission: string): boolean {
  return session.abilities.includes("permission:*") ||
    session.abilities.includes(`permission:${permission}`);
}

export function canAny(session: SchoolSession, permissions: string[]): boolean {
  return permissions.some((permission) => can(session, permission));
}

export function scopedContext(session: SchoolSession) {
  return {
    accessToken: session.accessToken,
    tenantId: session.context.tenant.id,
    institutionId: session.institution.id,
    campusId: session.campus.id,
  };
}

export function academicScopedContext(session: SchoolSession) {
  if (!session.academicSession) {
    throw new Error("An academic session must be selected for this workspace.");
  }

  return {
    ...scopedContext(session),
    academicSessionId: session.academicSession.id,
  };
}

export function isTokenExpired(session: SchoolSession): boolean {
  const expiresAt = Date.parse(session.expiresAt);
  return Number.isFinite(expiresAt) && expiresAt <= Date.now();
}
