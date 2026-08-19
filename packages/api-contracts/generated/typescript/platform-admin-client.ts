export type UUID = string;

export type PlatformAdminContext = {
  accessToken: string;
};

export type PlatformPlanSummary = {
  id: UUID;
  code: string;
  name: string;
};

export type PlatformSubscriptionSummary = {
  id: UUID;
  plan_id: UUID;
  provider: string | null;
  status: string;
  cycle: string;
  seats: number;
  version: number;
  trial_ends_at: string | null;
  ends_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type PlatformOnboardingSummary = {
  id: UUID;
  status: string;
  required_steps: unknown[];
  completed_step_count: number;
  blocking_item_count: number;
  activation_requested_at: string | null;
  activated_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type PlatformTenantPortfolio = {
  institution_count: number;
  campus_count: number;
  entitlements: { enabled: number; total: number };
  subscription: PlatformSubscriptionSummary | null;
  onboarding: PlatformOnboardingSummary | null;
  institutions?: Array<{
    id: UUID;
    name: string;
    status: string;
    timezone: string;
    locale: string;
    created_at: string | null;
    updated_at: string | null;
  }>;
  campuses?: Array<{
    id: UUID;
    institution_id: UUID;
    name: string;
    code: string;
    status: string;
    timezone: string;
    created_at: string | null;
    updated_at: string | null;
  }>;
  feature_entitlements?: Array<{
    feature_key: string;
    enabled: boolean;
    source: string;
    limits: Record<string, unknown>;
    created_at: string | null;
    updated_at: string | null;
  }>;
  onboarding_steps?: Array<{
    step_key: string;
    status: string;
    template_version: string | null;
    completed_at: string | null;
    created_at: string | null;
  }>;
  recent_audit_actions?: Array<{
    id: UUID;
    action: string;
    aggregate_type: string;
    aggregate_id: UUID | null;
    occurred_at: string | null;
  }>;
};

export type PlatformTenant = {
  id: UUID;
  slug: string;
  legal_name: string;
  status: string;
  data_region: string;
  currency: string;
  locale: string;
  timezone: string;
  trial_ends_at: string | null;
  archived_at: string | null;
  created_at: string | null;
  updated_at: string | null;
  plan: PlatformPlanSummary;
  portfolio?: PlatformTenantPortfolio;
};

export type PlatformOverview = {
  tenants: {
    total: number;
    by_status: Record<string, number>;
  };
  plans: {
    total: number;
    active: number;
  };
  recent_tenants: PlatformTenant[];
  privacy_boundary: Record<string, boolean>;
};

export type PlatformPlan = {
  id: UUID;
  code: string;
  name: string;
  description: string | null;
  billing_intervals: Record<string, unknown>;
  features: unknown[];
  limits: Record<string, unknown>;
  is_active: boolean;
  tenant_count: number;
  created_at: string | null;
  updated_at: string | null;
};

export type PlatformProvisionTenantInput = {
  legal_name: string;
  slug: string;
  plan_code: string;
  data_region: string;
  currency: string;
  locale: string;
  timezone: string;
  institution_name: string;
  campus_name: string;
  campus_code: string;
  owner_email: string;
};

export type PlatformProvisionedTenant = Omit<PlatformTenant, "plan" | "portfolio" | "archived_at" | "created_at" | "updated_at">;

export class PlatformAdminClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: PlatformAdminContext,
  ) {}

  async overview(): Promise<PlatformOverview> {
    const document = await this.get<{ data: { attributes: PlatformOverview } }>("/api/v1/platform/overview");
    return document.data.attributes;
  }

  async tenants(input: { q?: string; status?: string; plan?: string; page?: number; limit?: number } = {}): Promise<{
    tenants: PlatformTenant[];
    meta: { page: number; limit: number; total: number; pages: number };
  }> {
    const query = new URLSearchParams();
    if (input.q) query.set("q", input.q);
    if (input.status) query.set("status", input.status);
    if (input.plan) query.set("plan", input.plan);
    if (input.page) query.set("page", String(input.page));
    if (input.limit) query.set("limit", String(input.limit));
    const suffix = query.size > 0 ? `?${query.toString()}` : "";
    const document = await this.get<{
      data: { attributes: { tenants: PlatformTenant[] } };
      meta: { page: number; limit: number; total: number; pages: number };
    }>(`/api/v1/platform/tenants${suffix}`);
    return { tenants: document.data.attributes.tenants, meta: document.meta };
  }

  async tenant(tenantId: UUID): Promise<PlatformTenant> {
    const document = await this.get<{ data: { attributes: PlatformTenant } }>(
      `/api/v1/platform/tenants/${encodeURIComponent(tenantId)}`,
    );
    return document.data.attributes;
  }

  async plans(): Promise<PlatformPlan[]> {
    const document = await this.get<{ data: { attributes: { plans: PlatformPlan[] } } }>("/api/v1/platform/plans");
    return document.data.attributes.plans;
  }

  async provisionTenant(input: PlatformProvisionTenantInput, idempotencyKey: string): Promise<PlatformProvisionedTenant> {
    const document = await this.request<{
      data: { id: UUID; attributes: Omit<PlatformProvisionedTenant, "id"> };
    }>("POST", "/api/v1/platform/tenants", input, {
      "Idempotency-Key": idempotencyKey,
    });
    return { id: document.data.id, ...document.data.attributes };
  }

  private async get<T>(path: string): Promise<T> {
    return this.request<T>("GET", path);
  }

  private async request<T>(
    method: "GET" | "POST",
    path: string,
    body?: unknown,
    extraHeaders: Record<string, string> = {},
  ): Promise<T> {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: {
        accept: "application/json",
        authorization: `Bearer ${this.context.accessToken}`,
        ...(body === undefined ? {} : { "content-type": "application/json" }),
        ...extraHeaders,
      },
      ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    });
    if (!response.ok) {
      const payload = await response.json().catch(() => null) as { message?: string; errors?: Record<string, string[]> } | null;
      const validation = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
      throw new Error(validation ?? payload?.message ?? `Platform administration request failed with ${response.status}`);
    }
    return response.json() as Promise<T>;
  }
}
