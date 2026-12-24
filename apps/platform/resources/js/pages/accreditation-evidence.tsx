import { Link } from "@inertiajs/react";
import { useRef, useState, type FormEvent } from "react";

type Campus = { id: string; name: string; academic_sessions: { id: string; is_current: boolean }[] };
type School = {
  tenant: { id: string; name: string };
  membership: { access_state: string; role_key: string };
  institutions: { id: string; name: string; campuses: Campus[] }[];
};
type Session = { token: string; abilities: string[]; name: string; scope: Record<string, string> };
type Framework = { code: string; label: string; description: string; standards: { code: string; label: string }[] };
type Artifact = { id: string; media_type: string; rendered_at: string; expires_at: string };
type EvidenceStatus = "submitted" | "accepted" | "revision_required" | "rejected";
type Evidence = { id: string; attributes: {
  framework_label: string; standard_label: string; title: string; summary: string | null;
  document_artifact_id: string; revision: number; status: EvidenceStatus;
  submitted_at: string; reviewed_at: string | null; review_comment: string | null;
} };
type EvidenceEvent = { id: string; event_code: string; from_status: string | null; to_status: string; revision: number; comment: string | null; occurred_at: string };
type EvidencePage = { data: Evidence[]; meta: { page: number; per_page: number; total: number; last_page: number } };
type Draft = { framework_code: string; standard_code: string; title: string; summary: string; document_artifact_id: string };
type Action = { kind: "review"; item: Evidence; decision: Exclude<EvidenceStatus, "submitted">; comment: string }
  | { kind: "resubmit"; item: Evidence; document_artifact_id: string };
const base = "/api/v1/accreditation";
const field = "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm";
const button = "rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50";
const secondary = "rounded-md border border-slate-300 px-3 py-2 text-sm disabled:opacity-50";
const panel = "rounded-lg border border-slate-200 bg-white p-5";
const statuses: EvidenceStatus[] = ["submitted", "accepted", "revision_required", "rejected"];
const labels: Record<EvidenceStatus, string> = { submitted: "Submitted", accepted: "Accepted", revision_required: "Revision required", rejected: "Rejected" };
const blank = (): Draft => ({ framework_code: "", standard_code: "", title: "", summary: "", document_artifact_id: "" });
const emptyPage = (): EvidencePage => ({ data: [], meta: { page: 1, per_page: 25, total: 0, last_page: 1 } });
const permitted = (session: Session, action: string) => session.abilities.includes("permission:*") || session.abilities.includes("permission:accreditation.evidence." + action);

async function request<T>(path: string, session?: Session, body?: unknown, key?: string): Promise<T> {
  const response = await fetch(path, {
    method: body === undefined ? "GET" : "POST",
    credentials: "omit", cache: "no-store",
    headers: {
      accept: "application/json",
      ...(body === undefined ? {} : { "content-type": "application/json" }),
      ...(session ? { ...session.scope, authorization: "Bearer " + session.token } : {}),
      ...(key ? { "Idempotency-Key": key } : {}),
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
  });
  const result = await response.json().catch(() => null);
  if (!response.ok) {
    const message = response.status === 422
      ? Object.values(result?.errors ?? {}).flat().join(" ") || "Check the submitted values."
      : response.status === 401 ? "Session expired. Sign out and sign in again."
      : response.status === 403 ? "You do not have permission for this action."
      : response.status === 409 ? "The evidence changed. Refresh before retrying."
      : response.status === 429 ? "Too many requests. Try again later."
      : "Request failed. You can retry safely.";
    throw new Error(message);
  }
  return result as T;
}

async function revoke(token: string) {
  const result = await fetch("/api/v1/auth/token", {
    method: "DELETE", credentials: "omit", headers: { authorization: "Bearer " + token, accept: "application/json" },
  });
  if (!result.ok && result.status !== 401) throw new Error("Remote sign-out could not be confirmed.");
}

export default function AccreditationEvidence() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [mfa, setMfa] = useState("");
  const [schools, setSchools] = useState<School[]>([]);
  const [choice, setChoice] = useState("");
  const [session, setSession] = useState<Session | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [frameworks, setFrameworks] = useState<Framework[]>([]);
  const [authorityNotice, setAuthorityNotice] = useState("");
  const [artifacts, setArtifacts] = useState<Artifact[]>([]);
  const [items, setItems] = useState<EvidencePage>(emptyPage);
  const [status, setStatus] = useState<"" | EvidenceStatus>("");
  const [draft, setDraft] = useState<Draft>(blank);
  const [action, setAction] = useState<Action | null>(null);
  const [history, setHistory] = useState<{ item: Evidence; events: EvidenceEvent[] } | null>(null);
  const keys = useRef(new Map<string, string>());
  const lock = useRef(false);
  const choices = schools.flatMap(s => s.institutions.flatMap(i => i.campuses.map(c => ({
    key: [s.tenant.id, i.id, c.id].join("|"), s, i, c,
  }))));
  const selectedFramework = frameworks.find(f => f.code === draft.framework_code);

  async function run(fn: () => Promise<void>) {
    if (lock.current) return;
    lock.current = true;
    setBusy(true); setError(""); setNotice("");
    try { await fn(); }
    catch (e) { setError(e instanceof Error ? e.message : "Request failed."); }
    finally { lock.current = false; setBusy(false); }
  }

  async function load(s: Session, filter: "" | EvidenceStatus, page: number) {
    const params = new URLSearchParams({ page: String(page), per_page: "25" });
    if (filter) params.set("status", filter);
    const [catalog, records, documents] = await Promise.all([
      request<{ data: { attributes: { frameworks: Framework[]; authority_notice: string } } }>(base + "/catalog", s),
      request<EvidencePage>(base + "/evidence?" + params, s),
      request<{ data: Artifact[] }>(base + "/evidence/artifacts", s),
    ]);
    setFrameworks(catalog.data.attributes.frameworks);
    setAuthorityNotice(catalog.data.attributes.authority_notice);
    setItems(records); setArtifacts(documents.data); setStatus(filter);
  }

  async function discover(e: FormEvent) {
    e.preventDefault();
    await run(async () => {
      const result = await request<{ data: { attributes: { contexts: School[] } } }>("/api/v1/auth/school-contexts", undefined, { email, password });
      const ready = result.data.attributes.contexts.filter(s => s.membership.access_state === "ready");
      if (!ready.some(s => s.institutions.some(i => i.campuses.length))) throw new Error("No active school and campus access. Complete school setup first.");
      setSchools(ready); setChoice("");
    });
  }

  async function enter(e: FormEvent) {
    e.preventDefault();
    await run(async () => {
      const c = choices.find(x => x.key === choice);
      if (!c) throw new Error("Select your school and campus.");
      const current = c.c.academic_sessions.find(x => x.is_current);
      const result = await request<{ data: { attributes: { token: string; tenant_id: string; abilities: string[] } } }>(
        "/api/v1/auth/tokens", undefined, {
          email, password, tenant_id: c.s.tenant.id, device_name: "accreditation-evidence-web", ...(mfa ? { mfa_code: mfa } : {}),
        },
      );
      const t = result.data.attributes;
      const next: Session = {
        token: t.token, abilities: t.abilities,
        name: [c.s.tenant.name, c.i.name, c.c.name].join(" / "),
        scope: { "X-Tenant-ID": c.s.tenant.id, "X-Institution-ID": c.i.id, "X-Campus-ID": c.c.id,
          ...(current ? { "X-Academic-Session-ID": current.id } : {}) },
      };
      try {
        if (t.tenant_id !== c.s.tenant.id || !t.abilities.includes("tenant:access") || !permitted(next, "read")) {
          throw new Error("Accreditation evidence read permission is required.");
        }
        await load(next, "", 1);
      } catch (e) { await revoke(t.token).catch(() => undefined); throw e; }
      setSession(next); setPassword(""); setMfa(""); setSchools([]); setChoice("");
    });
  }

  function clearSession() {
    setSession(null); setEmail(""); setPassword(""); setMfa(""); setSchools([]); setChoice("");
    setFrameworks([]); setAuthorityNotice(""); setArtifacts([]); setItems(emptyPage()); setStatus("");
    setDraft(blank()); setAction(null); setHistory(null); keys.current.clear();
  }

  async function signOut() {
    if (!session) return;
    const token = session.token;
    await run(async () => { try { await revoke(token); } finally { clearSession(); } });
  }

  async function mutate(path: string, payload: unknown, reset: () => void) {
    if (!session) return;
    const s = session;
    await run(async () => {
      const fingerprint = path + JSON.stringify(payload);
      let key = keys.current.get(fingerprint);
      if (!key) { key = crypto.randomUUID(); keys.current.set(fingerprint, key); }
      await request(base + path, s, payload, key);
      keys.current.delete(fingerprint);
      reset(); setHistory(null); setNotice("Evidence saved.");
      try { await load(s, status, 1); }
      catch { setError("Saved successfully, but refresh failed. Use Refresh to see the current evidence."); }
    });
  }

  async function showHistory(item: Evidence) {
    if (!session) return;
    const s = session;
    await run(async () => {
      setHistory(null);
      const result = await request<{ data: EvidenceEvent[] }>(base + "/evidence/" + item.id + "/history", s);
      setHistory({ item, events: result.data });
    });
  }

  function artifactOptions(exclude?: string) {
    return artifacts.filter(a => a.id !== exclude).map(a => (
      <option key={a.id} value={a.id}>{a.media_type} · {a.rendered_at} · {a.id}</option>
    ));
  }

  return <main className="min-h-screen bg-[#f5f7fa] text-slate-900">
    <header className="flex items-center justify-between border-b bg-white px-6 py-4">
      <Link href="/" className="font-bold text-blue-800">REKTRS School ERP</Link>
      {session && <button className={secondary} disabled={busy} onClick={() => void signOut()}>Sign out</button>}
    </header>
    <div className="mx-auto max-w-7xl space-y-5 p-5">
      <h1 className="text-2xl font-bold">Accreditation evidence</h1>
      {error && <p role="alert" className="rounded bg-red-50 p-3 text-red-800">{error}</p>}
      {notice && <p role="status" className="rounded bg-green-50 p-3 text-green-800">{notice}</p>}
      {busy && <p role="status">Processing…</p>}
      {!session ? <section className={panel + " max-w-md"}>
        <h2 className="mb-4 font-semibold">School sign-in</h2>
        <form className="space-y-3" onSubmit={schools.length ? enter : discover}>
          <label className="block">Email<input className={field} required type="email" autoComplete="username" value={email} disabled={busy || !!schools.length} onChange={e => setEmail(e.target.value)} /></label>
          <label className="block">Password<input className={field} required type="password" autoComplete="current-password" value={password} disabled={busy || !!schools.length} onChange={e => setPassword(e.target.value)} /></label>
          {!!schools.length && <>
            <label className="block">School and campus<select className={field} required value={choice} disabled={busy} onChange={e => setChoice(e.target.value)}>
              <option value="">Select your school and campus</option>
              {choices.map(c => <option key={c.key} value={c.key}>{c.s.tenant.name} / {c.i.name} / {c.c.name}</option>)}
            </select></label>
            <label className="block">Authenticator code (if required)<input className={field} disabled={busy} value={mfa} inputMode="numeric" autoComplete="one-time-code" onChange={e => setMfa(e.target.value)} /></label>
            <button type="button" className={secondary} disabled={busy} onClick={() => { setSchools([]); setChoice(""); setPassword(""); setMfa(""); }}>Change account</button>
          </>}
          <button className={button} disabled={busy}>{schools.length ? "Sign in" : "Find school"}</button>
        </form>
      </section> : <>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <p className="text-sm text-slate-600">{session.name}</p>
          <button className={secondary} disabled={busy} onClick={() => void run(() => load(session, status, items.meta.page))}>Refresh</button>
        </div>
        <p className="rounded bg-blue-50 p-3 text-sm text-blue-900">{authorityNotice}</p>
        {permitted(session, "submit") && <section className={panel}>
          <h2 className="mb-4 font-semibold">Submit evidence</h2>
          {!artifacts.length && <p className="mb-3 text-sm text-slate-600">No released accreditation documents are available for this institution. Release an eligible document before submitting.</p>}
          <form className="grid gap-3 md:grid-cols-2" onSubmit={e => { e.preventDefault(); void mutate("/evidence", draft, () => setDraft(blank())); }}>
            <label>Framework<select className={field} required disabled={busy} value={draft.framework_code} onChange={e => setDraft({ ...draft, framework_code: e.target.value, standard_code: "" })}>
              <option value="">Select framework</option>{frameworks.map(f => <option key={f.code} value={f.code}>{f.label}</option>)}
            </select></label>
            <label>Standard<select className={field} required disabled={busy || !selectedFramework} value={draft.standard_code} onChange={e => setDraft({ ...draft, standard_code: e.target.value })}>
              <option value="">Select standard</option>{selectedFramework?.standards.map(s => <option key={s.code} value={s.code}>{s.label}</option>)}
            </select></label>
            <label>Title<input className={field} required maxLength={180} disabled={busy} value={draft.title} onChange={e => setDraft({ ...draft, title: e.target.value })} /></label>
            <label>Released document<select className={field} required disabled={busy || !artifacts.length} value={draft.document_artifact_id} onChange={e => setDraft({ ...draft, document_artifact_id: e.target.value })}><option value="">Select document</option>{artifactOptions()}</select></label>
            <label className="md:col-span-2">Summary<textarea className={field} maxLength={2000} disabled={busy} value={draft.summary} onChange={e => setDraft({ ...draft, summary: e.target.value })} /></label>
            <div><button className={button} disabled={busy || !artifacts.length}>Submit evidence</button></div>
          </form>
        </section>}
        <section className={panel}>
          <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
            <h2 className="font-semibold">Evidence register</h2>
            <label className="flex items-center gap-2 text-sm">Status<select className={field} value={status} disabled={busy} onChange={e => { const next = e.target.value as "" | EvidenceStatus; void run(() => load(session, next, 1)); }}>
              <option value="">All statuses</option>{statuses.map(s => <option key={s} value={s}>{labels[s]}</option>)}
            </select></label>
          </div>
          {!items.data.length ? <p className="text-sm text-slate-600">No evidence matches this selection.</p> :
            <div className="overflow-x-auto"><table className="w-full text-left text-sm">
              <thead className="border-b text-slate-600"><tr><th className="p-2">Evidence</th><th className="p-2">Status</th><th className="p-2">Revision</th><th className="p-2">Submitted</th><th className="p-2">Actions</th></tr></thead>
              <tbody>{items.data.map(item => {
                const a = item.attributes;
                return <tr className="border-b align-top" key={item.id}>
                  <td className="p-2"><strong>{a.title}</strong><div className="text-slate-600">{a.framework_label} / {a.standard_label}</div>{a.summary && <p>{a.summary}</p>}{a.review_comment && <p className="mt-1 text-slate-600">Review: {a.review_comment}</p>}</td>
                  <td className="p-2">{labels[a.status]}</td><td className="p-2">{a.revision}</td><td className="p-2">{a.submitted_at}</td>
                  <td className="space-y-1 p-2">
                    <button className={secondary} disabled={busy} onClick={() => void showHistory(item)}>History</button>
                    {a.status === "submitted" && permitted(session, "review") && <button className={secondary} disabled={busy} onClick={() => setAction({ kind: "review", item, decision: "accepted", comment: "" })}>Review</button>}
                    {a.status === "revision_required" && permitted(session, "submit") && <button className={secondary} disabled={busy} onClick={() => setAction({ kind: "resubmit", item, document_artifact_id: "" })}>Resubmit</button>}
                  </td>
                </tr>;
              })}</tbody>
            </table></div>}
          <div className="mt-4 flex flex-wrap items-center gap-3 text-sm">
            <button className={secondary} disabled={busy || items.meta.page <= 1} onClick={() => void run(() => load(session, status, items.meta.page - 1))}>Previous</button>
            <span>Page {items.meta.page} of {items.meta.last_page} · {items.meta.total} records</span>
            <button className={secondary} disabled={busy || items.meta.page >= items.meta.last_page} onClick={() => void run(() => load(session, status, items.meta.page + 1))}>Next</button>
          </div>
        </section>
        {action && <section className={panel} aria-label={action.kind === "review" ? "Review evidence" : "Resubmit evidence"}>
          <div className="mb-4 flex justify-between gap-3"><h2 className="font-semibold">{action.kind === "review" ? "Review" : "Resubmit"}: {action.item.attributes.title}</h2><button className={secondary} disabled={busy} onClick={() => setAction(null)}>Cancel</button></div>
          {action.kind === "review" ? <form className="space-y-3" onSubmit={e => { e.preventDefault(); void mutate("/evidence/" + action.item.id + "/review", { decision: action.decision, comment: action.comment }, () => setAction(null)); }}>
            <p className="text-sm text-slate-600">Reviews require an independent reviewer. Your own submission cannot be reviewed by you.</p>
            <label className="block">Decision<select className={field} disabled={busy} value={action.decision} onChange={e => setAction({ ...action, decision: e.target.value as Exclude<EvidenceStatus, "submitted"> })}>
              <option value="accepted">Accept</option><option value="revision_required">Request revision</option><option value="rejected">Reject</option>
            </select></label>
            <label className="block">Comment<textarea className={field} required={action.decision !== "accepted"} maxLength={2000} disabled={busy} value={action.comment} onChange={e => setAction({ ...action, comment: e.target.value })} /></label>
            <button className={button} disabled={busy}>Save review</button>
          </form> : <form className="space-y-3" onSubmit={e => { e.preventDefault(); void mutate("/evidence/" + action.item.id + "/resubmissions", { document_artifact_id: action.document_artifact_id }, () => setAction(null)); }}>
            <p className="text-sm text-slate-600">The original submitter must select a different, released document.</p>
            <label className="block">Revised document<select className={field} required value={action.document_artifact_id} disabled={busy} onChange={e => setAction({ ...action, document_artifact_id: e.target.value })}>
              <option value="">Select replacement document</option>{artifactOptions(action.item.attributes.document_artifact_id)}
            </select></label>
            <button className={button} disabled={busy || !action.document_artifact_id}>Resubmit evidence</button>
          </form>}
        </section>}
        {history && <section className={panel}>
          <div className="mb-4 flex justify-between gap-3"><h2 className="font-semibold">History: {history.item.attributes.title}</h2><button className={secondary} disabled={busy} onClick={() => setHistory(null)}>Close</button></div>
          {!history.events.length ? <p>No recorded events.</p> : <ol className="space-y-3">{history.events.map(event => <li key={event.id} className="border-l-2 border-blue-300 pl-3">
            <strong>{event.event_code}</strong><p className="text-sm">{event.from_status ?? "New"} → {event.to_status} · Revision {event.revision} · {event.occurred_at}</p>{event.comment && <p>{event.comment}</p>}
          </li>)}</ol>}
        </section>}
      </>}
    </div>
  </main>;
}
