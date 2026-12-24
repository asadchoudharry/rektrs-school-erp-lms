import type { SchoolSession } from "./school-session";

export type SchoolLmsWorkspaceCapabilities = {
  schedule_live_class: boolean;
  import_package: boolean;
  approve_package: boolean;
  ingest_xapi: boolean;
  launch_lti: boolean;
  moderate_discussion: boolean;
  issue_certificate: boolean;
  queue_realtime: boolean;
};

export type SchoolLmsWorkspaceContextDocument = {
  data: {
    type: "lms_workspace_contexts";
    id: string;
    attributes: {
      academic_session: {
        id: string;
        code: string;
        name: string;
        starts_on: string;
        ends_on: string;
        status: string;
        is_current: boolean;
      };
      provider_profiles: Array<{
        id: string;
        provider: "zoom" | "google_meet" | "bigbluebutton";
        status: string;
        capabilities: string[];
        configuration_version: number;
        verified_at: string | null;
      }>;
      certificate_templates: Array<{
        id: string;
        template_key: string;
        title: string;
        version: number;
        status: string;
        published_at: string | null;
      }>;
      lti_tools: Array<{
        id: string;
        tool_key: string;
        status: string;
        scopes: string[];
        verified_at: string | null;
      }>;
      interoperability_review: Array<{
        id: string;
        lms_course_id: string;
        package_key: string;
        standard: string;
        standard_version: string;
        status: string;
        created_at: string;
        course_code: string;
        course_title: string;
      }>;
      moderation_queue: Array<{
        id: string;
        discussion_title: string;
        course_code: string;
        course_title: string;
        author_type: string;
        body_excerpt: string;
        moderation_status: string;
        created_at: string;
      }>;
      capabilities: SchoolLmsWorkspaceCapabilities;
    };
  };
};

export async function loadSchoolLmsWorkspaceContext(
  session: SchoolSession,
): Promise<SchoolLmsWorkspaceContextDocument> {
  const response = await fetch(`${session.baseUrl}/api/v1/lms/workspace-context`, {
    method: "GET",
    headers: {
      Accept: "application/vnd.api+json",
      Authorization: `Bearer ${session.accessToken}`,
      "X-Tenant-ID": session.tenantId,
      "X-Institution-ID": session.institutionId,
      "X-Campus-ID": session.campusId,
      "X-Academic-Session-ID": session.academicSessionId,
    },
  });
  if (!response.ok) {
    const payload = await response.json().catch(() => null) as { message?: string } | null;
    throw new Error(payload?.message ?? `LMS workspace context failed with ${response.status}.`);
  }
  return response.json() as Promise<SchoolLmsWorkspaceContextDocument>;
}

export function schoolLearningIdempotencyKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

export function strictPercentToBasisPoints(value: string): number {
  const normalized = value.trim();
  if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(normalized)) {
    throw new Error("Enter a percentage from 0 to 100 with no more than two decimal places.");
  }
  const [wholeText, fractionText = ""] = normalized.split(".");
  const whole = Number(wholeText);
  const fraction = Number(fractionText.padEnd(2, "0"));
  if (whole > 100 || (whole === 100 && fraction !== 0)) {
    throw new Error("Percentage cannot exceed 100.");
  }
  const basisPoints = whole * 100 + fraction;
  if (!Number.isSafeInteger(basisPoints)) {
    throw new Error("Percentage is outside the supported range.");
  }
  return basisPoints;
}

export async function sha256Hex(value: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(value));
  return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, "0")).join("");
}
