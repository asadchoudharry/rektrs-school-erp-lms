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
  data_setup_mode: "fresh_start" | "legacy_import";
  status: string;
  required_steps: unknown[];
  completed_step_count: number;
  blocking_item_count: number;
  activation_requested_at: string | null;
  activated_at: string | null;
  created_at: string | null;
  updated_at: string | null;
};

export type PlatformFreshSetup = {
  required_steps: string[];
  completed_steps: string[];
  activated: boolean;
  empty_database_verified: boolean | null;
  activation_ready: boolean;
  owner_claimed: boolean;
  academic_integrity: boolean | null;
  academic_configuration: {
    session: { id: UUID; code: string; name: string; starts_on: string; ends_on: string };
    program: { id: UUID; code: string; name: string };
    classes: Array<{ id: UUID; code: string; name: string; sequence: number; sections: Array<{ id: UUID; code: string; name: string; capacity: number | null }> }>;
    class_count: number;
    section_count: number;
  } | null;
  can_configure_academics: boolean;
  can_verify_launch: boolean;
  can_invite_owner: boolean;
  recordable_steps: Array<"academic_setup" | "launch_readiness">;
  can_request_activation: boolean;
  activation_requests: Array<{
    id: UUID;
    status: string;
    requested_at: string | null;
    approved_at: string | null;
    can_approve: boolean;
  }>;
};

export type PlatformTenantPortfolio = {
  institution_count: number;
  campus_count: number;
  entitlements: { enabled: number; total: number };
  subscription: PlatformSubscriptionSummary | null;
  onboarding: PlatformOnboardingSummary | null;
  fresh_setup?: PlatformFreshSetup | null;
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

  private async get<T>(path: string): Promise<T> {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method: "GET",
      headers: {
        accept: "application/json",
        authorization: `Bearer ${this.context.accessToken}`,
      },
    });
    if (!response.ok) {
      throw new Error(`Platform administration request failed with ${response.status}`);
    }
    return response.json() as Promise<T>;
  }
}
