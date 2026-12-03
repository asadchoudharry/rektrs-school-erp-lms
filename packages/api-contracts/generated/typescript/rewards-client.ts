// Contract snapshot: OpenAPI reward point and badge definition read operations.
export type RewardsContext = {
  accessToken: string;
  tenantId: string;
  institutionId: string;
  campusId: string;
  academicSessionId: string;
};
export type PointEntry = {
  type: "reward_point_entries";
  id: string;
  attributes: {
    student_id: string;
    academic_session_id: string;
    campus_id: string;
    points_delta: number;
    reason: string;
    created_at: string;
  };
};
export type BadgeIcon = "medal" | "trophy" | "star";
export type BadgeDefinition = {
  type: "reward_badge_definitions";
  id: string;
  attributes: { name: string; icon: BadgeIcon; criteria: string };
};
export type RewardsPage<T> = {
  data: T[];
  links: Record<string, unknown>;
  meta: { current_page: number; last_page: number; total: number; per_page: number };
};
export class RewardsApiError extends Error {
  constructor(readonly status: number) {
    super(status === 401 ? "School session expired. Sign in again."
      : status === 403 ? "Access restricted."
      : status === 404 ? "Record or rewards API unavailable."
      : status === 422 ? "Invalid school context or filters."
      : "Unable to retrieve rewards. Try again.");
  }
}
export class RewardsApiClient {
  constructor(private readonly baseUrl: string, private readonly context: RewardsContext, private readonly transport: typeof fetch = (...args) => fetch(...args)) {}
  listPoints(filters: { page: number; per_page: number; student_id?: string }, signal?: AbortSignal) {
    return this.read<RewardsPage<PointEntry>>("point-entries", filters, signal);
  }
  getPoint(id: string, signal?: AbortSignal) {
    return this.read<{ data: PointEntry }>("point-entries/" + encodeURIComponent(id), {}, signal);
  }
  listBadges(filters: { page: number; per_page: number; icon?: BadgeIcon; q?: string }, signal?: AbortSignal) {
    return this.read<RewardsPage<BadgeDefinition>>("badge-definitions", filters, signal);
  }
  getBadge(id: string, signal?: AbortSignal) {
    return this.read<{ data: BadgeDefinition }>("badge-definitions/" + encodeURIComponent(id), {}, signal);
  }
  private async read<T>(path: string, filters: Record<string, string | number | undefined>, signal?: AbortSignal): Promise<T> {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(filters)) if (value !== undefined && value !== "") query.set(key, String(value));
    const suffix = query.size ? "?" + query.toString() : "";
    const response = await this.transport(this.baseUrl.replace(/\/+$/, "") + "/api/v1/rewards/" + path + suffix, {
      method: "GET", signal, cache: "no-store",
      headers: {
        Accept: "application/json",
        Authorization: "Bearer " + this.context.accessToken,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
        "X-Academic-Session-ID": this.context.academicSessionId,
      },
    });
    if (!response.ok) throw new RewardsApiError(response.status);
    return response.json() as Promise<T>;
  }
}
