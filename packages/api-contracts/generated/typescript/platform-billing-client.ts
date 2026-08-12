export type UUID = string;

export type PlatformBillingContext = {
  accessToken: string;
  tenantId?: UUID | null;
};

export type StagePlanVersionRequest = {
  version_key: string;
  currency: string;
  billing_cycle: "month" | "year";
  price_minor: number;
  tax_behavior: "exclusive" | "inclusive" | "exempt";
  entitlements: string[];
  limits: Record<string, unknown>;
  effective_at?: string | null;
};

export type IssuePlatformInvoiceRequest = {
  invoice_key: string;
  tax_profile_key: string;
  issued_at: string;
  due_at: string;
  lines: Array<{
    line_key: string;
    line_type: "subscription" | "usage" | "adjustment";
    description: string;
    quantity: number;
    unit_amount_minor: number;
    tax_amount_minor: number;
    source_reference_hash: string;
    service_period_starts_at: string;
    service_period_ends_at: string;
  }>;
};

export type PlatformGatewayEventRequest = {
  provider: "stripe" | "paypal" | "jazzcash" | "easypaisa" | "twocheckout";
  provider_event_id: string;
  event_type: string;
  platform_invoice_id: UUID;
  amount_minor: number;
  currency: string;
  payload_checksum: string;
  signature_evidence_checksum: string;
  received_at: string;
};

export class PlatformBillingClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformBillingContext,
  ) {}

  stagePlanVersion(planId: UUID, input: StagePlanVersionRequest) {
    return this.request("POST", `/api/v1/platform/billing/plans/${planId}/versions`, input);
  }

  approvePlanVersion(versionId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/billing/plan-versions/${versionId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  requestSubscriptionChange(
    subscriptionId: UUID,
    input: {
      request_key: string;
      to_plan_version_id: UUID;
      expected_subscription_version: number;
      effective_timing: "immediate" | "next_cycle";
    },
  ) {
    return this.request(
      "POST",
      `/api/v1/platform/billing/subscriptions/${subscriptionId}/change-requests`,
      input,
    );
  }

  approveSubscriptionChange(changeId: UUID, approvalEvidenceChecksum: string) {
    return this.request(
      "POST",
      `/api/v1/platform/billing/subscription-change-requests/${changeId}/approval`,
      { approval_evidence_checksum: approvalEvidenceChecksum },
    );
  }

  issuePlatformInvoice(subscriptionId: UUID, input: IssuePlatformInvoiceRequest) {
    return this.request(
      "POST",
      `/api/v1/platform/billing/subscriptions/${subscriptionId}/invoices`,
      input,
    );
  }

  processGatewayEvent(
    input: PlatformGatewayEventRequest,
    providerSignature: string,
  ) {
    return this.request(
      "POST",
      "/api/v1/platform/billing/gateway-events",
      input,
      { "x-provider-signature": providerSignature },
    );
  }

  recordBillingReconciliation(input: {
    run_key: string;
    source_system: string;
    source_checksum: string;
    source_row_count: number;
    target_row_count: number;
    invoice_total_minor: number;
    ledger_debit_minor: number;
    ledger_credit_minor: number;
    gateway_event_count: number;
    unmatched_gateway_event_count: number;
    blocking_item_count: number;
    report_checksum: string;
    reconciled_at: string;
  }) {
    return this.request("POST", "/api/v1/platform/billing/reconciliations", input);
  }

  private async request(
    method: "POST",
    path: string,
    body: unknown,
    additionalHeaders: Record<string, string> = {},
  ) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        authorization: `Bearer ${this.context.accessToken}`,
        "content-type": "application/json",
        ...(this.context.tenantId ? { "x-tenant-id": this.context.tenantId } : {}),
        ...additionalHeaders,
      },
      body: JSON.stringify(body),
    });

    if (!response.ok) {
      throw new Error(`Platform billing request failed with ${response.status}`);
    }

    return response.json() as Promise<{
      data: unknown;
      meta?: { replayed?: boolean };
    }>;
  }
}
