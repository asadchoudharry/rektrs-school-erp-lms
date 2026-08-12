import {
  SisApiClient,
  type SisRequestContext,
  type StudentDocument,
} from "../packages/api-contracts/generated/typescript/sis-client";

export type SisRuntimeCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode?: string;
  tenantId: string;
  institutionId: string;
  campusId: string;
  academicSessionId?: string;
};

export type ConnectedSisRuntime = {
  client: SisApiClient;
  context: SisRequestContext;
  baseUrl: string;
  expiresAt: string;
};

export async function connectSisRuntime(credentials: SisRuntimeCredentials): Promise<ConnectedSisRuntime> {
  const baseUrl = credentials.baseUrl.trim().replace(/\/+$/, "");
  if (!/^https:\/\//i.test(baseUrl) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(baseUrl)) {
    throw new Error("Use HTTPS for a deployed School API, or localhost for development.");
  }
  const response = await fetch(`${baseUrl}/api/v1/auth/tokens`, {
    method: "POST",
    headers: { Accept: "application/vnd.api+json", "Content-Type": "application/json" },
    body: JSON.stringify({
      email: credentials.email.trim().toLowerCase(),
      password: credentials.password,
      device_name: "school-erp-web-sis",
      tenant_id: credentials.tenantId.trim(),
      ...(credentials.mfaCode?.trim() ? { mfa_code: credentials.mfaCode.trim() } : {}),
    }),
  });
  const payload = await response.json().catch(() => null) as {
    data?: { attributes?: { token?: string; expires_at?: string; tenant_id?: string } };
    message?: string;
  } | null;
  if (!response.ok || !payload?.data?.attributes?.token) {
    throw new Error(payload?.message ?? `School API sign-in failed with status ${response.status}.`);
  }
  if (payload.data.attributes.tenant_id !== credentials.tenantId.trim()) {
    throw new Error("The issued token does not match the selected tenant.");
  }

  const context: SisRequestContext = {
    accessToken: payload.data.attributes.token,
    tenantId: credentials.tenantId.trim(),
    institutionId: credentials.institutionId.trim(),
    campusId: credentials.campusId.trim(),
    ...(credentials.academicSessionId?.trim() ? { academicSessionId: credentials.academicSessionId.trim() } : {}),
  };

  return {
    baseUrl,
    context,
    client: new SisApiClient(baseUrl, context),
    expiresAt: payload.data.attributes.expires_at ?? "",
  };
}

export function mapStudentDocument(document: StudentDocument["data"]) {
  const attributes = document.attributes;
  const primaryGuardian = attributes.guardians.find((guardian) => guardian.is_primary) ?? attributes.guardians[0];
  const lifecycleEnrollment = attributes.active_enrollment ?? attributes.latest_enrollment;
  const fullName = [attributes.given_name, attributes.middle_name, attributes.family_name].filter(Boolean).join(" ");
  const initials = fullName.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("");

  return {
    apiId: document.id,
    id: attributes.student_number,
    name: fullName,
    initials: initials || "ST",
    className: attributes.active_enrollment ? `Section ${shortId(attributes.active_enrollment.academic_section_id)}` : "No active enrollment",
    roll: attributes.active_enrollment?.roll_number ?? "—",
    guardian: primaryGuardian ? [primaryGuardian.given_name, primaryGuardian.family_name].filter(Boolean).join(" ") : "No primary guardian",
    household: attributes.household?.number ?? "Not linked",
    householdId: attributes.household?.id ?? null,
    householdVersion: attributes.household?.profile_version ?? null,
    guardianId: primaryGuardian?.id ?? null,
    guardianVersion: primaryGuardian?.profile_version ?? null,
    enrollmentId: attributes.active_enrollment?.id ?? null,
    enrollmentVersion: attributes.active_enrollment?.version ?? null,
    lifecycleEnrollmentId: lifecycleEnrollment?.id ?? null,
    lifecycleEnrollmentVersion: lifecycleEnrollment?.version ?? null,
    lifecycleCampusId: lifecycleEnrollment?.campus_id ?? null,
    lifecycleSessionId: lifecycleEnrollment?.academic_session_id ?? null,
    lifecycleSectionId: lifecycleEnrollment?.academic_section_id ?? null,
    attendance: 0,
    status: titleCase(attributes.status),
    profile: profileCompletion(attributes),
    profileVersion: attributes.profile_version,
    admitted: formatDate(attributes.admitted_on),
    dateOfBirth: attributes.date_of_birth,
    lifecycleEvents: attributes.lifecycle_events ?? [],
    source: "connected" as const,
  };
}

export async function evidenceChecksum(value: unknown): Promise<string> {
  const bytes = new TextEncoder().encode(JSON.stringify(value));
  const digest = await crypto.subtle.digest("SHA-256", bytes);
  return Array.from(new Uint8Array(digest)).map((byte) => byte.toString(16).padStart(2, "0")).join("");
}

export function idempotencyKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

function shortId(value: string): string {
  return value.slice(0, 8).toUpperCase();
}

function titleCase(value: string): string {
  return value ? `${value[0].toUpperCase()}${value.slice(1).replaceAll("_", " ")}` : "Unknown";
}

function formatDate(value: string): string {
  const date = new Date(`${value}T00:00:00`);
  return Number.isNaN(date.valueOf()) ? value : new Intl.DateTimeFormat("en-PK", { day: "2-digit", month: "short", year: "numeric" }).format(date);
}

function profileCompletion(attributes: StudentDocument["data"]["attributes"]): number {
  const values = [attributes.given_name, attributes.family_name, attributes.date_of_birth, attributes.gender, attributes.admitted_on, attributes.household, attributes.guardians.length > 0, attributes.active_enrollment];
  return Math.round((values.filter(Boolean).length / values.length) * 100);
}
