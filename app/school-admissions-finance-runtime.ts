import type { SchoolSession } from "./school-session";

export type SchoolAdmissionsFinanceCapabilities = {
  submit_application: boolean;
  decide_application: boolean;
  convert_application: boolean;
  read_fee_plans: boolean;
  publish_fee_plan: boolean;
  assign_fee_plan: boolean;
  post_invoice: boolean;
  collect_payment: boolean;
  read_adjustments: boolean;
  decide_concession: boolean;
  decide_refund: boolean;
  read_operations: boolean;
  queue_receipt: boolean;
  manage_reminders: boolean;
  approve_reminders: boolean;
  request_period_close: boolean;
  decide_period_close: boolean;
  queue_export: boolean;
};

export type SchoolAdmissionsFinanceWorkspaceContextDocument = {
  data: {
    type: "admissions_finance_workspace_contexts";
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
      admission_campaigns: Array<{
        id: string;
        name: string;
        code: string;
        opens_on: string;
        closes_on: string;
        status: string;
      }>;
      number_sequences: Partial<Record<
        "ADMISSION_APPLICATION" | "STUDENT" | "HOUSEHOLD" | "FAMILY_ACCOUNT" | "FINANCE_INVOICE" | "FINANCE_RECEIPT",
        { id: string; code: string }
      >>;
      capabilities: SchoolAdmissionsFinanceCapabilities;
    };
  };
};

export async function loadSchoolAdmissionsFinanceContext(
  session: SchoolSession,
): Promise<SchoolAdmissionsFinanceWorkspaceContextDocument> {
  const response = await fetch(`${session.baseUrl}/api/v1/finance/workspace-context`, {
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
    throw new Error(payload?.message ?? `Finance workspace context failed with ${response.status}.`);
  }
  return response.json() as Promise<SchoolAdmissionsFinanceWorkspaceContextDocument>;
}

export function schoolFinanceIdempotencyKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

export function schoolFinanceAssignmentKey(scope: string): string {
  return `${scope}-${crypto.randomUUID()}`;
}

export function strictMajorToMinor(value: string): number {
  const normalized = value.trim();
  if (!/^\d+(?:\.\d{1,2})?$/.test(normalized)) {
    throw new Error("Enter a non-negative amount with no more than two decimal places.");
  }
  const [whole, fraction = ""] = normalized.split(".");
  const minor = Number(whole) * 100 + Number(fraction.padEnd(2, "0"));
  if (!Number.isSafeInteger(minor) || minor < 0) {
    throw new Error("The amount is outside the supported range.");
  }
  return minor;
}
