export type CafeteriaContext = { accessToken: string; tenantId: string; institutionId: string; campusId: string; academicSessionId: string };
export type CafeteriaRecord = { id: string; name: string; description: string | null; status: "active" | "inactive"; menu_id?: string; price_minor?: number; currency?: string; starts_on?: string; ends_on?: string };
export type CafeteriaPage<T> = { data: T[]; meta: { page: number; per_page: number; total: number; last_page: number } };
export type CafeteriaOptions = { period_key: string; currency: string; menus: CafeteriaRecord[]; items: CafeteriaRecord[]; students: Array<{ id: string; student_number: string; given_name: string; family_name: string | null }> };
export type CafeteriaOrder = { id: string; student_id: string; menu_id: string; finance_document_id: string; currency: string; total_minor: number; status: "placed" | "served"; student?: { id: string; student_number: string; given_name: string; family_name: string | null }; lines: Array<{ id: string; menu_item_id: string; item_name: string; quantity: number; unit_price_minor: number; line_total_minor: number }>; service_events: Array<{ id: string; event_type: string; served_at: string }> };
export type CafeteriaOrderInput = { student_id: string; menu_id: string; period_key: string; issued_on: string; due_on: string; items: Array<{ menu_item_id: string; quantity: number }> };
type Transport = (url: string, init: RequestInit) => Promise<Response>;

export class CafeteriaApiClient {
  constructor(private readonly baseUrl: string, private readonly context: CafeteriaContext, private readonly transport: Transport = (url, init) => globalThis.fetch(url, init)) {}
  listMenus(q: { page?: number; perPage?: number; status?: string; q?: string } = {}): Promise<CafeteriaPage<CafeteriaRecord>> { return this.request("GET", this.query("/api/v1/cafeteria/menus", q)) as Promise<CafeteriaPage<CafeteriaRecord>>; }
  listMenuItems(q: { page?: number; perPage?: number; status?: string; q?: string } = {}): Promise<CafeteriaPage<CafeteriaRecord>> { return this.request("GET", this.query("/api/v1/cafeteria/menu-items", q)) as Promise<CafeteriaPage<CafeteriaRecord>>; }
  listMealPlans(q: { page?: number; perPage?: number; status?: string; q?: string } = {}): Promise<CafeteriaPage<CafeteriaRecord>> { return this.request("GET", this.query("/api/v1/cafeteria/meal-plans", q)) as Promise<CafeteriaPage<CafeteriaRecord>>; }
  createMenu(body: { name: string; request_key: string; description?: string | null }): Promise<unknown> { return this.request("POST", "/api/v1/cafeteria/menus", body); }
  createMenuItem(body: { menu_id: string; name: string; price_minor: number; request_key: string }): Promise<unknown> { return this.request("POST", "/api/v1/cafeteria/menu-items", body); }
  createMealPlan(body: { menu_id: string; name: string; price_minor: number; starts_on: string; ends_on: string; request_key: string }): Promise<unknown> { return this.request("POST", "/api/v1/cafeteria/meal-plans", body); }
  getOrderOptions(): Promise<{ data: CafeteriaOptions }> { return this.request("GET", "/api/v1/cafeteria/orders/options") as Promise<{ data: CafeteriaOptions }>; }
  listOrders(q: { page?: number; perPage?: number } = {}): Promise<CafeteriaPage<CafeteriaOrder>> { return this.request("GET", this.query("/api/v1/cafeteria/orders", q)) as Promise<CafeteriaPage<CafeteriaOrder>>; }
  placeOrder(body: CafeteriaOrderInput, key: string): Promise<{ data: CafeteriaOrder; meta: { replayed: boolean } }> { this.assertKey(key); return this.request("POST", "/api/v1/cafeteria/orders", body, key) as Promise<{ data: CafeteriaOrder; meta: { replayed: boolean } }>; }
  serveOrder(id: string, key: string): Promise<{ data: unknown; meta: { replayed: boolean } }> { this.assertKey(key); return this.request("POST", "/api/v1/cafeteria/orders/" + encodeURIComponent(id) + "/serve", {}, key) as Promise<{ data: unknown; meta: { replayed: boolean } }>; }
  private query(path: string, q: { page?: number; perPage?: number; status?: string; q?: string }): string {
    const p = new URLSearchParams(); if (q.page) p.set("page", String(q.page)); if (q.perPage) p.set("per_page", String(q.perPage)); if (q.status) p.set("status", q.status); if (q.q?.trim()) p.set("q", q.q.trim());
    return p.toString() ? path + "?" + p.toString() : path;
  }
  private assertKey(key: string): void { if (key.length < 16 || key.length > 180) throw new Error("Cafeteria idempotency keys must contain 16–180 characters."); }
  private async request(method: "GET" | "POST", path: string, body?: unknown, key?: string): Promise<unknown> {
    const response = await this.transport(this.baseUrl + path, { method, headers: {
      Accept: "application/vnd.api+json", "Content-Type": "application/json",
      Authorization: "Bearer " + this.context.accessToken,
      "X-Tenant-ID": this.context.tenantId, "X-Institution-ID": this.context.institutionId,
      "X-Campus-ID": this.context.campusId, "X-Academic-Session-ID": this.context.academicSessionId,
      ...(key ? { "Idempotency-Key": key } : {}),
    }, ...(method === "POST" ? { body: JSON.stringify(body ?? {}) } : {}), cache: "no-store" });
    if (!response.ok) {
      const payload = await response.json().catch(() => null) as { message?: string; errors?: Record<string, string[]> } | null;
      const detail = payload?.errors ? Object.values(payload.errors).flat().join(" ") : payload?.message;
      throw new Error(detail || "Cafeteria request failed with " + response.status + ".");
    }
    return response.json();
  }
}
