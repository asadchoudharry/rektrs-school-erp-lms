import type { StudentDocument } from "../packages/api-contracts/generated/typescript/sis-client";

export type SchoolSisStudent = {
  apiId: string;
  studentNumber: string;
  name: string;
  initials: string;
  status: string;
  profileVersion: number;
  dateOfBirth: string | null;
  admittedOn: string;
  household: { id: string; number: string; name: string; profileVersion: number } | null;
  primaryGuardian: { id: string; name: string; profileVersion: number } | null;
  enrollment: {
    id: string;
    version: number;
    campusId: string;
    academicSessionId: string;
    academicSectionId: string;
    rollNumber: string | null;
    status?: string;
  } | null;
  lifecycleEvents: Array<{ id: string; type: string; reason: string | null; occurredAt: string }>;
};

export function mapSchoolSisStudent(document: StudentDocument["data"]): SchoolSisStudent {
  const attributes = document.attributes;
  const guardian = attributes.guardians.find((item) => item.is_primary) ?? attributes.guardians[0] ?? null;
  const enrollment = attributes.active_enrollment ?? attributes.latest_enrollment;
  const name = [attributes.given_name, attributes.middle_name, attributes.family_name].filter(Boolean).join(" ");
  const initials = name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("") || "ST";

  return {
    apiId: document.id,
    studentNumber: attributes.student_number,
    name,
    initials,
    status: attributes.status,
    profileVersion: attributes.profile_version,
    dateOfBirth: attributes.date_of_birth,
    admittedOn: attributes.admitted_on,
    household: attributes.household ? {
      id: attributes.household.id,
      number: attributes.household.number,
      name: attributes.household.name,
      profileVersion: attributes.household.profile_version,
    } : null,
    primaryGuardian: guardian ? {
      id: guardian.id,
      name: [guardian.given_name, guardian.family_name].filter(Boolean).join(" "),
      profileVersion: guardian.profile_version,
    } : null,
    enrollment: enrollment ? {
      id: enrollment.id,
      version: enrollment.version,
      campusId: enrollment.campus_id,
      academicSessionId: enrollment.academic_session_id,
      academicSectionId: enrollment.academic_section_id,
      rollNumber: enrollment.roll_number,
      ...(attributes.latest_enrollment === enrollment ? { status: attributes.latest_enrollment.status } : {}),
    } : null,
    lifecycleEvents: (attributes.lifecycle_events ?? []).map((event) => ({
      id: event.id,
      type: event.type,
      reason: event.reason,
      occurredAt: event.occurred_at,
    })),
  };
}

export async function schoolSisEvidenceChecksum(value: unknown): Promise<string> {
  const bytes = new TextEncoder().encode(JSON.stringify(value));
  const digest = await crypto.subtle.digest("SHA-256", bytes);
  return Array.from(new Uint8Array(digest)).map((byte) => byte.toString(16).padStart(2, "0")).join("");
}

export function schoolSisIdempotencyKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

export function humanizeSchoolSisState(value: string): string {
  return value.replaceAll("_", " ").replace(/\b\w/g, (letter) => letter.toUpperCase());
}
