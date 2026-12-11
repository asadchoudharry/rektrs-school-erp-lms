import { Link } from "@inertiajs/react";
import { ArrowLeft, ArrowRight, CheckCircle2, ClipboardCopy, Clock3, LockKeyhole, School, Search, ShieldCheck } from "lucide-react";
import { useEffect, useRef, useState, type FormEvent } from "react";

type Application = {
  school_name: string;
  campus_name: string;
  city: string;
  school_level: string;
  owner_name: string;
  owner_email: string;
  website: string;
};
type Receipt = { id: string; tracking_key: string | null; status: string; next_step: string };
type Tracking = { id: string; status: string; received_at: string; updated_at: string };

const empty: Application = {
  school_name: "", campus_name: "Main Campus", city: "", school_level: "",
  owner_name: "", owner_email: "", website: "",
};
const inputClass = "mt-2 block w-full rounded-xl border border-slate-300 bg-white px-4 py-3.5 text-sm text-slate-900 outline-none transition focus:border-blue-600 focus:ring-4 focus:ring-blue-100 disabled:bg-slate-100";
const labelClass = "block text-sm font-semibold text-slate-700";
const stateNames: Record<string,string> = {
  submitted: "Application received",
  under_review: "Under review",
  needs_information: "More information needed",
  declined: "Application not approved",
  approved: "Approved for onboarding",
};

function createKey() {
  return globalThis.crypto.randomUUID() + "-" + globalThis.crypto.randomUUID();
}
async function errorText(response: Response) {
  if (response.status === 422) {
    const body: unknown = await response.json().catch(() => ({}));
    if (body && typeof body === "object" && "errors" in body) {
      const errors = (body as { errors?: Record<string,string[]> }).errors;
      const first = errors && Object.values(errors).flat()[0];
      if (first) return first;
    }
    return "Some details need correction. Please check your form.";
  }
  if (response.status === 429) return "Too many requests. Please try again later.";
  return "The service could not confirm this request. Please keep your details and try again.";
}

type PublicPlan = { code: string; name: string; description: string | null };

function SelfServiceSignup({ plans }: { plans: PublicPlan[] }) {
  const [form, setForm] = useState({ school_name: "", campus_name: "Main Campus", owner_email: "", plan_code: plans[0]?.code ?? "", privacy_accepted: false });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [receipt, setReceipt] = useState("");
  const key = useRef<string | null>(null);
  const pending = useRef(false);
  const [uncertain, setUncertain] = useState(false);
  function change(patch: Partial<typeof form>) { key.current = null; setForm(old => ({ ...old, ...patch })); setError(""); }
  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending.current || receipt || !form.privacy_accepted) return;
    pending.current = true; setBusy(true); setError("");
    key.current ??= createKey();
    try {
      const response = await fetch("/api/v1/public/self-service-signup", {
        method: "POST", cache: "no-store",
        headers: { accept: "application/json", "content-type": "application/json", "Idempotency-Key": key.current },
        body: JSON.stringify(form),
      });
      if (!response.ok) {
        if (response.status >= 500) setUncertain(true);
        setError(await errorText(response)); return;
      }
      const doc = await response.json() as { data?: { id?: string; status?: string } };
      if (response.status !== 202 || doc.data?.status !== "accepted" || !doc.data.id) throw new Error("Unconfirmed receipt");
      setReceipt(doc.data.id);
    } catch { setUncertain(true); setError("Outcome uncertain. Retry unchanged details to avoid duplicate schools."); }
    finally { pending.current = false; setBusy(false); }
  }
  return <section className="mx-auto max-w-xl rounded-3xl border border-slate-200 bg-white p-6 shadow-xl sm:p-9">
    <h1 className="text-3xl font-bold text-[#172b53]">Start your school</h1>
    {error && <p role="alert" className="mt-4 text-rose-800">{error}</p>}
    {receipt ? <div role="status" className="mt-5"><h2 className="text-xl font-semibold">Request accepted</h2><p>Check your email for the private owner claim link. Your school is not active yet.</p><p className="break-all text-sm">Reference: {receipt}</p></div> :
    <form onSubmit={submit} className="mt-6 space-y-5">
      <label className={labelClass}>School name<input className={inputClass} required minLength={3} maxLength={180} disabled={busy || uncertain} value={form.school_name} onChange={e=>change({school_name:e.target.value})}/></label>
      <label className={labelClass}>Campus name<input className={inputClass} required minLength={2} maxLength={180} disabled={busy || uncertain} value={form.campus_name} onChange={e=>change({campus_name:e.target.value})}/></label>
      <label className={labelClass}>Owner email<input className={inputClass} required type="email" maxLength={254} disabled={busy || uncertain} value={form.owner_email} onChange={e=>change({owner_email:e.target.value})}/></label>
      <label className={labelClass}>Plan<select className={inputClass} required disabled={busy || uncertain} value={form.plan_code} onChange={e=>change({plan_code:e.target.value})}>{plans.map(p=><option key={p.code} value={p.code}>{p.name}</option>)}</select></label>
      <p className="text-sm text-slate-600">{plans.find(p=>p.code===form.plan_code)?.description}</p>
      <label className="flex gap-2 text-sm"><input type="checkbox" required checked={form.privacy_accepted} disabled={busy || uncertain} onChange={e=>change({privacy_accepted:e.target.checked})}/> I consent to processing my school and owner details for onboarding.</label>
      <button disabled={busy || !form.privacy_accepted || !form.plan_code} className="rounded-xl bg-[#165cc7] px-5 py-3 font-semibold text-white disabled:opacity-50">{busy?"Submitting…":"Start school setup"}</button>
    </form>}
    <Link href="/" className="mt-5 inline-block text-sm text-blue-700">Back to overview</Link>
  </section>;
}

export default function SchoolApplication() {
  const [catalog, setCatalog] = useState<PublicPlan[] | null>(null);
  const [catalogState, setCatalogState] = useState<"loading" | "manual" | "ready" | "error">("loading");
  useEffect(() => {
    const controller = new AbortController();
    void fetch("/api/v1/public/plans", { cache: "no-store", signal: controller.signal, headers: { accept: "application/json" } }).then(async response => {
      if (response.status === 404) { setCatalogState("manual"); return; }
      if (!response.ok) throw new Error("Unavailable");
      const doc = await response.json() as { data?: PublicPlan[] };
      if (!Array.isArray(doc.data)) throw new Error("Invalid catalog");
      setCatalog(doc.data); setCatalogState("ready");
    }).catch(() => { if (!controller.signal.aborted) setCatalogState("error"); });
    return () => controller.abort();
  }, []);
  const [tab, setTab] = useState<"apply" | "track">("apply");
  const [form, setForm] = useState<Application>(empty);
  const [consent, setConsent] = useState(false);
  const [receipt, setReceipt] = useState<Receipt | null>(null);
  const [reference, setReference] = useState("");
  const [trackingKey, setTrackingKey] = useState("");
  const [tracking, setTracking] = useState<Tracking | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const pending = useRef(false);
  const requestKey = useRef<string | null>(null);

  function change(key: keyof Application, value: string) {
    setForm(old => ({ ...old, [key]: value }));
    // A changed application is a new intent; unchanged retries retain the key.
    requestKey.current = null;
    setError("");
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending.current || !consent || receipt) return;
    pending.current = true;
    setBusy(true);
    setError("");
    if (requestKey.current === null) requestKey.current = createKey();
    try {
      const response = await fetch("/api/v1/public/school-applications", {
        method: "POST", cache: "no-store",
        headers: {
          "content-type": "application/json",
          "accept": "application/json",
          "Idempotency-Key": requestKey.current,
        },
        body: JSON.stringify({ ...form, owner_email: form.owner_email.trim().toLowerCase(), privacy_accepted: consent }),
      });
      if (!response.ok) { setError(await errorText(response)); return; }
      const document = (await response.json()) as { data: Receipt };
      setReceipt(document.data);
      setReference(document.data.id);
      setTrackingKey(document.data.tracking_key ?? "");
      setForm(empty);
      setConsent(false);
    } catch {
      setError("The result is uncertain. Retry with the same form details; the request key will be reused to prevent duplicates.");
    } finally {
      pending.current = false;
      setBusy(false);
    }
  }

  async function checkStatus(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending.current) return;
    pending.current = true;
    setBusy(true);
    setError("");
    setTracking(null);
    try {
      const response = await fetch(`/api/v1/public/school-applications/${encodeURIComponent(reference.trim())}/status`, {
        method: "GET", cache: "no-store", headers: {
          "accept": "application/json",
          "X-Application-Key": trackingKey.trim().toLowerCase(),
        },
      });
      if (!response.ok) { setError(response.status === 404 ? "We could not verify that reference and tracking key." : await errorText(response)); return; }
      const document = (await response.json()) as { data: Tracking };
      setTracking(document.data);
    } catch {
      setError("Status is temporarily unavailable. Your saved reference and tracking key are still valid.");
    } finally {
      pending.current = false;
      setBusy(false);
    }
  }

  async function copyReceipt() {
    if (!receipt?.tracking_key) return;
    try {
      await navigator.clipboard.writeText(`Application reference: ${receipt.id}\nTracking key: ${receipt.tracking_key}`);
    } catch {
      setError("Copy failed. Save the reference and tracking key manually in a secure place.");
    }
  }

  if (catalogState !== "manual") return <main className="min-h-screen bg-[#f5f8fc] p-6 text-slate-900">{catalogState === "ready" && catalog?.length ? <SelfServiceSignup plans={catalog}/> : <p role="status">{catalogState === "loading" ? "Loading available plans…" : catalogState === "error" ? "Plans are unavailable. Refresh to retry." : "No self-service plans are available."}</p>}</main>;

  return <main className="min-h-screen bg-[#f5f8fc] text-slate-900">
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-6xl items-center justify-between px-5 py-5 sm:px-8">
        <Link href="/" className="flex items-center gap-3 font-bold text-[#172b53]"><span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#16284c] text-white"><School size={21}/></span><span>REKTRS <small className="block text-[10px] font-semibold tracking-widest text-slate-500">SCHOOL ERP + LMS</small></span></Link>
        <Link href="/" className="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-blue-700"><ArrowLeft size={16}/> Back to overview</Link>
      </div>
    </header>

    <div className="mx-auto grid max-w-6xl gap-10 px-5 py-10 sm:px-8 md:py-16 lg:grid-cols-[0.8fr_1.2fr]">
      <aside className="lg:pt-9">
        <span className="inline-flex rounded-full bg-blue-50 px-4 py-2 text-xs font-bold uppercase tracking-wider text-[#165cc7]">School onboarding</span>
        <h1 className="mt-6 text-4xl font-bold leading-tight tracking-tight sm:text-5xl">Start your school journey.</h1>
        <p className="mt-5 text-base leading-8 text-slate-600">No platform-admin account or technical school ID is needed to apply. Enter your school information and keep a private reference to check its status.</p>
        <div className="mt-9 space-y-6">
          {[
            ["01", "Tell us about your school", "Basic organization and owner details."],
            ["02", "Secure application review", "Your request is checked before any school account is created."],
            ["03", "Guided setup after approval", "Owner invitation, MFA, academic setup and first new student."],
          ].map(([n,title,desc])=><div key={n} className="flex gap-4"><span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#e5edfa] text-sm font-bold text-[#165cc7]">{n}</span><div><h2 className="font-semibold">{title}</h2><p className="mt-1 text-sm leading-6 text-slate-500">{desc}</p></div></div>)}
        </div>
        <div className="mt-10 flex items-start gap-3 rounded-2xl border border-blue-100 bg-blue-50 p-5 text-sm leading-6 text-[#244978]"><ShieldCheck className="mt-0.5 shrink-0" size={21}/><p>Applying does not provision a tenant, create student data, charge a fee, or promise immediate access. The approval process is separate.</p></div>
      </aside>

      <section className="rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-200/50 sm:p-9">
        <div className="flex gap-2 rounded-xl bg-slate-100 p-1.5" role="tablist" aria-label="School application">
          <button type="button" role="tab" aria-selected={tab==="apply"} onClick={()=>{setTab("apply");setError("");}} className={`flex-1 rounded-lg px-3 py-3 text-sm font-semibold ${tab==="apply"?"bg-white text-[#165cc7] shadow-sm":"text-slate-600"}`}>Apply for school setup</button>
          <button type="button" role="tab" aria-selected={tab==="track"} onClick={()=>{setTab("track");setError("");}} className={`flex-1 rounded-lg px-3 py-3 text-sm font-semibold ${tab==="track"?"bg-white text-[#165cc7] shadow-sm":"text-slate-600"}`}>Track an application</button>
        </div>

        {error && <div role="alert" className="mt-6 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{error}</div>}

        {tab==="apply" && receipt ? <div className="mt-8">
          <div className="flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-700"><CheckCircle2 size={28}/></div>
          <h2 className="mt-5 text-2xl font-bold">Application received</h2>
          <p className="mt-3 leading-7 text-slate-600">Your registration request was submitted. A school workspace has not been activated yet.</p>
          <dl className="mt-7 space-y-4 rounded-2xl border border-slate-200 bg-slate-50 p-5 text-sm">
            <div><dt className="font-semibold text-slate-500">Reference number</dt><dd className="mt-1 break-all font-mono text-slate-900">{receipt.id}</dd></div>
            <div><dt className="font-semibold text-slate-500">Private tracking key</dt><dd className="mt-1 break-all font-mono text-slate-900">{receipt.tracking_key ?? "Previously issued; cannot be displayed again"}</dd></div>
          </dl>
          <p className="mt-4 text-sm leading-6 text-amber-800">Save both values now. The private key is shown only once and cannot be recovered from this page.</p>
          <div className="mt-6 flex flex-wrap gap-3">
            {receipt.tracking_key && <button type="button" onClick={() => void copyReceipt()} className="inline-flex items-center gap-2 rounded-xl bg-[#165cc7] px-5 py-3 text-sm font-semibold text-white"><ClipboardCopy size={16}/> Copy reference and key</button>}
            <button type="button" onClick={()=>{setTab("track");setError("");}} className="inline-flex items-center gap-2 rounded-xl border border-slate-300 px-5 py-3 text-sm font-semibold">Check status <ArrowRight size={16}/></button>
          </div>
        </div> : tab==="apply" ? <form onSubmit={submit} className="mt-8 space-y-7">
          <div><h2 className="text-2xl font-bold">Tell us about your school</h2><p className="mt-2 text-sm text-slate-500">Fields marked required must be completed. No existing student data is requested.</p></div>
          <fieldset className="grid gap-5 sm:grid-cols-2">
            <legend className="mb-4 text-xs font-bold uppercase tracking-widest text-[#165cc7]">School details</legend>
            <label className={labelClass+" sm:col-span-2"}>School / organization name *<input className={inputClass} required minLength={3} maxLength={180} value={form.school_name} onChange={e=>change("school_name",e.target.value)} placeholder="e.g. Crescent Education Academy" disabled={busy}/></label>
            <label className={labelClass}>Campus name *<input className={inputClass} required minLength={2} maxLength={180} value={form.campus_name} onChange={e=>change("campus_name",e.target.value)} disabled={busy}/></label>
            <label className={labelClass}>City *<input className={inputClass} required minLength={2} maxLength={120} value={form.city} onChange={e=>change("city",e.target.value)} placeholder="e.g. Lahore" disabled={busy}/></label>
            <label className={labelClass+" sm:col-span-2"}>School level *<select className={inputClass} required value={form.school_level} onChange={e=>change("school_level",e.target.value)} disabled={busy}><option value="">Choose a school level</option><option value="primary">Primary</option><option value="secondary">Secondary</option><option value="higher_secondary">Higher secondary</option><option value="combined">Multiple levels</option></select></label>
          </fieldset>
          <fieldset className="grid gap-5 sm:grid-cols-2">
            <legend className="mb-4 text-xs font-bold uppercase tracking-widest text-[#165cc7]">Owner contact</legend>
            <label className={labelClass}>Full name *<input className={inputClass} required minLength={2} maxLength={120} value={form.owner_name} onChange={e=>change("owner_name",e.target.value)} autoComplete="name" disabled={busy}/></label>
            <label className={labelClass}>Email address *<input className={inputClass} type="email" required maxLength={254} value={form.owner_email} onChange={e=>change("owner_email",e.target.value)} autoComplete="email" disabled={busy}/></label>
          </fieldset>
          <div className="hidden" aria-hidden="true"><label>Website<input tabIndex={-1} autoComplete="off" value={form.website} onChange={e=>change("website",e.target.value)} /></label></div>
          <label className="flex items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm leading-6 text-slate-600"><input type="checkbox" required className="mt-1 h-4 w-4 accent-blue-600" checked={consent} disabled={busy} onChange={e=>setConsent(e.target.checked)}/><span>I am authorized to submit these school details. I understand that my contact information will be used to review this application and that registration does not provide immediate access.</span></label>
          <button type="submit" disabled={busy||!consent} className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#165cc7] px-6 py-4 font-semibold text-white hover:bg-[#124a9f] disabled:cursor-not-allowed disabled:opacity-50">{busy?"Submitting application…":"Submit school application"} <ArrowRight size={18}/></button>
          <p className="flex items-center justify-center gap-2 text-center text-xs leading-5 text-slate-500"><LockKeyhole size={14}/> Your private status key is not sent by email or stored on this device.</p>
        </form> : <form className="mt-8 space-y-6" onSubmit={checkStatus}>
          <div><h2 className="text-2xl font-bold">Check your application</h2><p className="mt-2 text-sm leading-6 text-slate-500">Use the reference and tracking key issued when you submitted. Status lookups do not display contact details.</p></div>
          <label className={labelClass}>Application reference *<input required className={inputClass+" font-mono"} value={reference} onChange={e=>setReference(e.target.value)} placeholder="Reference UUID" autoComplete="off"/></label>
          <label className={labelClass}>Private tracking key *<input required className={inputClass+" font-mono"} value={trackingKey} onChange={e=>setTrackingKey(e.target.value)} placeholder="64-character private key" autoComplete="off"/></label>
          <button type="submit" disabled={busy} className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-[#165cc7] px-6 py-4 font-semibold text-white disabled:opacity-50"><Search size={18}/>{busy?"Checking status…":"Check status"}</button>
          {tracking && <div role="status" className="rounded-2xl border border-blue-100 bg-blue-50 p-5"><div className="flex items-center gap-2 text-[#1758aa]"><Clock3 size={20}/><strong>{stateNames[tracking.status] ?? "Application in progress"}</strong></div><p className="mt-2 text-sm leading-6 text-slate-600">{tracking.status==="submitted"?"Your application is recorded and awaiting review. No school workspace has been activated.":"This is the latest recorded application status. For next steps, use your verified communication channel with REKTRS."}</p><p className="mt-3 text-xs text-slate-500">Updated: {tracking.updated_at}</p></div>}
        </form>}
      </section>
    </div>
    <footer className="border-t border-slate-200 py-6 text-center text-xs text-slate-500">REKTRS School ERP + LMS · Application status does not guarantee onboarding approval</footer>
  </main>;
}
