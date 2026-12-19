export type DigitalIdKind = "student" | "staff";
export type DigitalIdContext = {
  baseUrl: string; accessToken: string; tenantId: string; institutionId: string;
  campusId: string; academicSessionId: string; abilities: readonly string[];
};
export type DigitalIdCard = {
  id: string; student_id?: string; employee_id?: string; template_id: string;
  subject_name?: string | null; subject_number?: string | null; valid_until: string; status: string; qr_released_at: string | null; created_at: string;
};
export type DigitalIdPage = { data: DigitalIdCard[]; current_page: number; last_page: number };
export type DigitalIdTemplate = { id: string; version: number; locale: string; page_profile: string };
export type DigitalIdRender = { card_id: string; render_id: string | null; status: string };
type Subject = { id: string; label: string };
type Result<T> = { data: T; replayed: boolean };
const routes = {
  student: { cards: "/api/v1/sis/digital-id-cards", templates: "/api/v1/sis/digital-id-card-templates", read: "sis.students.read", permission: "sis.student_id", subject: "student_id" },
  staff: { cards: "/api/v1/operations/staff-digital-id-cards", templates: "/api/v1/operations/staff-digital-id-card-templates", read: "operations.people.read", permission: "operations.staff_id", subject: "employee_id" },
} as const;
export function digitalIdAllowed(context: DigitalIdContext, kind: DigitalIdKind, action?: "issue" | "print" | "qr.release" | "qr.verify") {
  const has = (permission: string) => context.abilities.includes("permission:*") || context.abilities.includes("permission:" + permission);
  return context.abilities.includes("tenant:access") && has(routes[kind].read) && (!action || has(routes[kind].permission + "." + action));
}
export function digitalIdPrintable(card: DigitalIdCard, today: string) {
  return card.status === "active" && Boolean(card.qr_released_at) && card.valid_until.slice(0, 10) >= today;
}
export function digitalIdToday() {
  const now = new Date();
  return [now.getFullYear(), String(now.getMonth() + 1).padStart(2, "0"), String(now.getDate()).padStart(2, "0")].join("-");
}
export function digitalIdRequestKey(keys: Map<string, string>, action: string, input: unknown) {
  const fingerprint = JSON.stringify([action, input]);
  let key = keys.get(fingerprint);
  if (!key) {
    key = "digital-id-" + crypto.randomUUID();
    keys.set(fingerprint, key);
  }
  return key;
}
export function digitalIdForgetKey(keys: Map<string, string>, action: string, input: unknown) {
  keys.delete(JSON.stringify([action, input]));
}
export function digitalIdPdfFromPrintView(html: string): Blob {
  // Never mount server HTML or follow its links. Extract only the known PDF frame.
  const match = html.match(/<iframe\b[^>]*\bid="digital-id-pdf"[^>]*\bsrc="data:application\/pdf;base64,([A-Za-z0-9+/]+={0,2})#toolbar=0&amp;navpanes=0&amp;scrollbar=0"[^>]*>/i);
  if (!match || match[1].length > 24_000_000) throw new Error("The print view did not contain a valid PDF.");
  let decoded: string;
  try { decoded = atob(match[1]); } catch { throw new Error("The print view did not contain a valid PDF."); }
  if (!decoded.startsWith("%PDF-")) throw new Error("The print view did not contain a valid PDF.");
  return new Blob([Uint8Array.from(decoded, (character) => character.charCodeAt(0))], { type: "application/pdf" });
}
function segment(id: string) {
  if (!/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(id)) throw new Error("Select a valid record.");
  return id;
}
export function createDigitalIdApi(context: DigitalIdContext, kind: DigitalIdKind, signal: AbortSignal, transport: typeof fetch = fetch) {
  const route = routes[kind];
  async function request(path: string, options: { body?: unknown; key?: string; accept?: string } = {}) {
    const headers: Record<string, string> = {
      Accept: options.accept ?? "application/json", Authorization: "Bearer " + context.accessToken,
      "X-Tenant-ID": context.tenantId, "X-Institution-ID": context.institutionId, "X-Campus-ID": context.campusId,
      ...(kind === "student" ? { "X-Academic-Session-ID": context.academicSessionId } : {}),
    };
    if (options.body !== undefined) headers["Content-Type"] = "application/json";
    if (options.key) headers["Idempotency-Key"] = options.key;
    const response = await transport(context.baseUrl.replace(/\/+$/, "") + path, {
      method: options.body === undefined ? "GET" : "POST", headers, signal, cache: "no-store",
      credentials: "omit", redirect: "error", ...(options.body === undefined ? {} : { body: JSON.stringify(options.body) }),
    });
    if (!response.ok) {
      const message = response.status === 403 || response.status === 401 ? "Access denied. Check your school role or sign in again."
        : response.status === 409 ? "The card or render is no longer eligible, or the PDF needs release approval."
        : response.status === 422 ? "The selection or validity is not accepted. Check the current record."
        : "Digital ID request failed (" + response.status + "). Retry the same action.";
      throw new Error(message);
    }
    return response;
  }
  function authorize(action?: "issue" | "print" | "qr.release" | "qr.verify") {
    if (!digitalIdAllowed(context, kind, action)) throw new Error("Access restricted.");
  }
  async function json<T>(path: string, options?: {body?: unknown; key?: string}): Promise<T> {
    return await (await request(path, options)).json() as T;
  }
  return {
    async cards(page: number) { authorize(); return json<DigitalIdPage>(route.cards + "?page=" + page); },
    async templates() { authorize("issue"); return (await json<{ data: DigitalIdTemplate[] }>(route.templates)).data; },
    async subjects(query: string): Promise<Subject[]> {
      authorize();
      const search = new URLSearchParams({ q: query.trim(), per_page: "100" });
      if (kind === "student") {
        search.set("status", "active");
        const document = await json<{ data: Array<{ id: string; attributes: {status: string; given_name: string; middle_name?: string; family_name: string; student_number: string} }> }>("/api/v1/sis/students?" + search);
        return document.data.filter(row => row.attributes.status === "active").map(row => ({ id: row.id, label: [row.attributes.given_name, row.attributes.middle_name, row.attributes.family_name].filter(Boolean).join(" ") + " · " + row.attributes.student_number }));
      }
      const document = await json<{ data: { attributes: { employees: Array<{id: string; status: string; display_name: string; employee_number: string}> } } }>("/api/v1/operations/people?" + search);
      return document.data.attributes.employees.filter(row => row.status === "active").map(row => ({ id: row.id, label: row.display_name + " · " + row.employee_number }));
    },
    async issue(subject: string, template: string, validUntil: string, key: string) {
      authorize("issue");
      return json<Result<DigitalIdCard>>(route.cards, { body: { [route.subject]: segment(subject), template_id: segment(template), valid_until: validUntil }, key });
    },
    async release(card: string, key: string) {
      authorize("qr.release");
      return json<Result<{ id: string; qr_payload: string; released_at: string }>>(route.cards + "/" + segment(card) + "/qr-release", { body: {}, key });
    },
    async verify(payload: string) {
      authorize("qr.verify"); return json<{valid: boolean}>(route.cards + "/qr-verify", { body: {qr_payload: payload} });
    },
    async print(card: string, key: string): Promise<DigitalIdRender> {
      authorize("print");
      const result = await json<Result<Omit<DigitalIdRender, "card_id">>>(route.cards + "/" + segment(card) + "/print", {body: {}, key});
      return { card_id: card, ...result.data };
    },
    async bulkPrint(cards: string[], key: string) {
      authorize("print");
      const cardIds = [...new Set(cards)].sort();
      if (cardIds.length !== cards.length || cardIds.length < 1 || cardIds.length > 50) throw new Error("Select 1–50 distinct cards.");
      return (await json<Result<DigitalIdRender[]>>(route.cards + "/bulk-print", {body: {card_ids: cardIds.map(segment)}, key})).data;
    },
    async printView(card: string, render: string) {
      authorize("print");
      const response = await request(route.cards + "/" + segment(card) + "/renders/" + segment(render) + "/print", {accept: "text/html"});
      if (!response.headers.get("content-type")?.toLowerCase().startsWith("text/html")) throw new Error("Unexpected print-view format.");
      return digitalIdPdfFromPrintView(await response.text());
    },
  };
}
