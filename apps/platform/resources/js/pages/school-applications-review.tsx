import { Link } from "@inertiajs/react";
import { ArrowLeft, CheckCircle2, ClipboardList, LockKeyhole, RefreshCw, School, ShieldCheck } from "lucide-react";
import { useCallback, useRef, useState, type FormEvent } from "react";

type Application = {
  id: string;
  school_name: string;
  campus_name: string;
  city: string;
  school_level: string;
  owner_name: string;
  owner_email: string;
  status: string;
  provisioned_tenant_id: string | null;
  created_at: string;
};
type Plan = { code: string; name: string; is_active: boolean };
type ProvisionForm = {
  plan_code: string; slug: string; data_region: string; currency: string;
  locale: string; timezone: string; campus_code: string; review_acknowledged: boolean;
};
const initialForm: ProvisionForm = {
  plan_code: "", slug: "", data_region: "pk-south", currency: "PKR",
  locale: "en-PK", timezone: "Asia/Karachi", campus_code: "MAIN",
  review_acknowledged: false,
};
type TokenResponse = { data?: { attributes?: { token?: string; abilities?: string[]; tenant_id?: string | null } } };
type ApplicationsResponse = { data?: Application[] };
type PlansResponse = { data?: { attributes?: { plans?: Plan[] } } };
type ProvisionResponse = { data?: { tenant_id: string; status: string; next_action: string } };

function proposedSlug(name: string): string {
  return name.toLowerCase().normalize("NFKD").replace(/[^a-z0-9\s-]/g, "").trim()
    .replace(/\s+/g, "-").replace(/-+/g, "-").slice(0, 70);
}
async function readError(response: Response) {
  if (response.status === 401 || response.status === 403) return "Platform access is not authorized. Sign in again.";
  if (response.status === 409) return "This application changed. Refresh the list before making another decision.";
  if (response.status === 422) {
    const doc = (await response.json().catch(() => ({}))) as { errors?: Record<string, string[]> };
    return Object.values(doc.errors ?? {}).flat()[0] ?? "Review the entered school details.";
  }
  if (response.status === 429) return "Too many attempts. Try again later.";
  return "The action could not be confirmed. Refresh the applications before resubmitting.";
}
const field = "mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-sm outline-none focus:border-blue-600 focus:ring-4 focus:ring-blue-100 disabled:bg-slate-100";
const label = "block text-sm font-semibold text-slate-700";

export default function SchoolApplicationsReview() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [otp, setOtp] = useState("");
  const [token, setToken] = useState<string | null>(null);
  const [rows, setRows] = useState<Application[]>([]);
  const [plans, setPlans] = useState<Plan[]>([]);
  const [selected, setSelected] = useState<string | null>(null);
  const [form, setForm] = useState<ProvisionForm>(initialForm);
  const [result, setResult] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [message, setMessage] = useState("");
  const inFlight = useRef(false);
  const selection = rows.find(item => item.id === selected) ?? null;

  const authorized = useCallback(async (bearer: string, url: string, init: RequestInit = {}) => {
    const response = await fetch(url, {
      ...init, cache: "no-store", credentials: "omit",
      headers: {
        accept: "application/json", authorization: `Bearer ${bearer}`,
        ...(init.body ? { "content-type": "application/json" } : {}),
        ...init.headers,
      },
    });
    if (!response.ok) throw new Error(await readError(response));
    return response;
  }, []);

  async function reload(bearer: string) {
    const [applications, activePlans] = await Promise.all([
      authorized(bearer, "/api/v1/platform/school-applications").then(async res => (await res.json()) as ApplicationsResponse),
      authorized(bearer, "/api/v1/platform/plans").then(async res => (await res.json()) as PlansResponse),
    ]);
    setRows(applications.data ?? []);
    setPlans((activePlans.data?.attributes?.plans ?? []).filter(item => item.is_active));
  }

  async function run(callback: () => Promise<void>) {
    if (inFlight.current) return;
    inFlight.current = true; setBusy(true); setError(""); setMessage("");
    try { await callback(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : "Request could not be completed."); }
    finally { inFlight.current = false; setBusy(false); }
  }

  async function signIn(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await run(async () => {
      const response = await fetch("/api/v1/auth/tokens", {
        method: "POST", cache: "no-store", credentials: "omit",
        headers: { accept: "application/json", "content-type": "application/json" },
        body: JSON.stringify({
          email: email.trim().toLowerCase(), password, mfa_code: otp,
          device_name: "school-applications-platform-review",
        }),
      });
      if (!response.ok) throw new Error(await readError(response));
      const doc = (await response.json()) as TokenResponse;
      const access = doc.data?.attributes;
      if (!access?.token || access.tenant_id || !access.abilities?.includes("platform:operator")) {
        throw new Error("A verified platform operator account is required.");
      }
      setToken(access.token);
      setPassword(""); setOtp("");
      try { await reload(access.token); }
      catch (reason) { setToken(null); throw reason; }
    });
  }

  async function signOut() {
    if (!token || inFlight.current) return;
    const bearer = token;
    setToken(null); setRows([]); setPlans([]); setSelected(null); setResult(null);
    await fetch("/api/v1/auth/token", {
      method: "DELETE", cache: "no-store", credentials: "omit",
      headers: { accept: "application/json", authorization: `Bearer ${bearer}` },
    }).catch(() => undefined);
  }

  function choose(item: Application) {
    setSelected(item.id); setError(""); setMessage(""); setResult(null);
    setForm({ ...initialForm, slug: proposedSlug(item.school_name) });
  }

  async function review(next: string) {
    if (!token || !selection) return;
    const id = selection.id;
    await run(async () => {
      await authorized(token, `/api/v1/platform/school-applications/${id}/review`, {
        method: "PATCH", body: JSON.stringify({ status: next }),
      });
      await reload(token);
      setMessage("Review status saved on the server.");
    });
  }

  async function provision(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!token || !selection || selection.status !== "under_review" || !form.review_acknowledged) return;
    const id = selection.id;
    await run(async () => {
      const response = await authorized(token, `/api/v1/platform/school-applications/${id}/provision`, {
        method: "POST", body: JSON.stringify(form),
      });
      const doc = (await response.json()) as ProvisionResponse;
      if (!doc.data?.tenant_id || doc.data.status !== "provisioned") {
        throw new Error("Conversion receipt was incomplete; refresh before retrying.");
      }
      setResult(doc.data.tenant_id);
      await reload(token);
      setMessage("Fresh school created in onboarding state. Owner invitation and independent activation are still required.");
    });
  }

  return <main className="min-h-screen bg-[#f5f7fb] text-slate-900">
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-5">
        <div className="flex items-center gap-3"><span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#16284c] text-white"><School size={20}/></span><div><strong className="text-lg">REKTRS</strong><p className="text-xs text-slate-500">School application review</p></div></div>
        {token ? <button type="button" onClick={() => void signOut()} className="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">Sign out</button> : <Link href="/" className="flex items-center gap-2 text-sm text-slate-600"><ArrowLeft size={16}/> Homepage</Link>}
      </div>
    </header>
    <div className="mx-auto max-w-7xl px-5 py-10">
      <div className="max-w-2xl"><span className="text-xs font-bold uppercase tracking-widest text-blue-700">Authorized team only</span><h1 className="mt-2 text-3xl font-bold">Applications & school creation</h1><p className="mt-3 leading-7 text-slate-600">Review submitted schools, select a current plan, and create an empty school using the governed provisioning workflow. Creation does not activate the school.</p></div>
      {error && <p role="alert" className="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">{error}</p>}
      {message && <p role="status" className="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">{message}</p>}
      {!token ? <form onSubmit={signIn} className="mt-8 max-w-xl space-y-5 rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
        <h2 className="flex items-center gap-2 text-xl font-bold"><LockKeyhole size={21}/> Platform operator sign-in</h2>
        <p className="text-sm leading-6 text-slate-600">Use your verified operator account and current platform MFA code. Tokens remain in this browser tab memory only.</p>
        <label className={label}>Email<input className={field} type="email" autoComplete="username" required value={email} onChange={e=>setEmail(e.target.value)}/></label>
        <label className={label}>Password<input className={field} type="password" autoComplete="current-password" required value={password} onChange={e=>setPassword(e.target.value)}/></label>
        <label className={label}>Platform MFA code<input className={field} type="text" inputMode="numeric" autoComplete="one-time-code" required value={otp} onChange={e=>setOtp(e.target.value)} maxLength={12}/></label>
        <button disabled={busy} className="w-full rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white disabled:opacity-50">{busy ? "Authenticating…" : "Sign in"}</button>
      </form> : <div className="mt-8 grid gap-6 lg:grid-cols-[0.92fr_1.08fr]">
        <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="flex items-center justify-between gap-2"><h2 className="flex items-center gap-2 text-lg font-semibold"><ClipboardList size={19}/> Recent applications</h2><button type="button" disabled={busy} onClick={() => token && void run(()=>reload(token))} className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm"><RefreshCw size={15}/> Refresh</button></div>
          <p className="mt-1 text-xs text-slate-500">Latest 50 requests. Status and tenant creation are verified from the server.</p>
          {rows.length===0 ? <p className="mt-6 rounded-lg bg-slate-50 p-5 text-sm text-slate-600">No applications found.</p> : <div className="mt-4 space-y-2">{rows.map(item=><button key={item.id} type="button" disabled={busy} onClick={()=>choose(item)}
            className={`w-full rounded-xl border p-4 text-left transition ${selected===item.id?"border-blue-600 bg-blue-50":"border-slate-200 hover:bg-slate-50"}`}>
            <span className="flex items-center justify-between gap-3"><strong className="text-sm">{item.school_name}</strong><span className="rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600">{item.status.replaceAll("_"," ")}</span></span>
            <span className="mt-1 block text-xs text-slate-500">{item.city} · {item.campus_name}</span>
          </button>)}</div>}
        </section>
        <section className="min-w-0 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
          {!selection ? <div className="py-16 text-center text-slate-500"><ShieldCheck className="mx-auto mb-4 text-blue-600" size={33}/><p>Select an application to inspect its approved next actions.</p></div> : <>
            <span className="text-xs font-semibold uppercase tracking-widest text-blue-700">Application review</span><h2 className="mt-2 text-2xl font-bold">{selection.school_name}</h2>
            <dl className="mt-4 grid gap-3 rounded-xl bg-slate-50 p-4 text-sm sm:grid-cols-2">
              <div><dt className="text-slate-500">Owner</dt><dd className="font-medium">{selection.owner_name}</dd></div>
              <div><dt className="text-slate-500">Email</dt><dd className="break-all font-medium">{selection.owner_email}</dd></div>
              <div><dt className="text-slate-500">School level</dt><dd className="font-medium">{selection.school_level}</dd></div>
              <div><dt className="text-slate-500">Status</dt><dd className="font-medium">{selection.status}</dd></div>
            </dl>
            {selection.provisioned_tenant_id ? <div className="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-5"><p className="flex items-center gap-2 font-semibold text-emerald-800"><CheckCircle2 size={19}/> School provisioned</p><p className="mt-2 break-all font-mono text-xs">{selection.provisioned_tenant_id}</p><p className="mt-3 text-sm leading-6 text-slate-700">Next: invite the named owner through the platform fresh-setup workflow, configure academic structure and obtain independent activation approval.</p></div> : <>
              <div className="mt-5 flex flex-wrap gap-2">
                {selection.status!=="declined" && <><button type="button" disabled={busy} onClick={()=>void review("under_review")} className="rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700">Mark under review</button><button type="button" disabled={busy} onClick={()=>void review("needs_information")} className="rounded-lg border border-slate-200 px-3 py-2 text-sm">Needs information</button><button type="button" disabled={busy} onClick={()=>void review("declined")} className="rounded-lg border border-red-200 px-3 py-2 text-sm text-red-700">Decline</button></>}
              </div>
              {selection.status==="under_review" && <form onSubmit={provision} className="mt-6 space-y-4 border-t border-slate-200 pt-6">
                <div><h3 className="text-lg font-bold">Create a fresh school</h3><p className="mt-1 text-sm leading-6 text-slate-600">Review the owner details above through the approved operational process before confirming. This action creates an onboarding tenant, not an active subscription.</p></div>
                <label className={label}>Plan<select className={field} value={form.plan_code} onChange={e=>setForm(old=>({...old,plan_code:e.target.value}))} required><option value="">Choose active plan</option>{plans.map(plan=><option key={plan.code} value={plan.code}>{plan.name} ({plan.code})</option>)}</select></label>
                <label className={label}>School web slug<input className={field} required pattern="[a-z][a-z0-9]*(?:-[a-z0-9]+)*" maxLength={80} value={form.slug} onChange={e=>setForm(old=>({...old,slug:e.target.value}))}/></label>
                <div className="grid gap-4 sm:grid-cols-2">
                  <label className={label}>Data region<input className={field} required value={form.data_region} onChange={e=>setForm(old=>({...old,data_region:e.target.value}))}/></label>
                  <label className={label}>Currency<input className={field} required maxLength={3} value={form.currency} onChange={e=>setForm(old=>({...old,currency:e.target.value.toUpperCase()}))}/></label>
                  <label className={label}>Locale<input className={field} required value={form.locale} onChange={e=>setForm(old=>({...old,locale:e.target.value}))}/></label>
                  <label className={label}>Time zone<input className={field} required value={form.timezone} onChange={e=>setForm(old=>({...old,timezone:e.target.value}))}/></label>
                  <label className={label+" sm:col-span-2"}>Campus code<input className={field} required value={form.campus_code} maxLength={30} onChange={e=>setForm(old=>({...old,campus_code:e.target.value}))}/></label>
                </div>
                <label className="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6"><input type="checkbox" checked={form.review_acknowledged} onChange={e=>setForm(old=>({...old,review_acknowledged:e.target.checked}))} className="mt-1"/><span>I reviewed this application and confirm school creation can proceed under platform governance. I understand no owner account or activation is completed by this action.</span></label>
                <button disabled={busy || !form.review_acknowledged || !form.plan_code} className="w-full rounded-xl bg-blue-700 px-5 py-3.5 font-semibold text-white disabled:opacity-50">{busy ? "Creating…" : "Create onboarding school"}</button>
                {result && <p className="break-all text-sm text-emerald-700" role="status">School created: {result}</p>}
              </form>}
            </>}
          </>}
        </section>
      </div>}
      <p className="mt-7 text-xs text-slate-500">Access is restricted to MFA-verified platform operators. Public applicants cannot access or execute this console. No legacy student data is imported.</p>
    </div>
  </main>;
}
