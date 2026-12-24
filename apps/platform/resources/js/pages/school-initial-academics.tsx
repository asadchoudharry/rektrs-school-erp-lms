import { Link } from "@inertiajs/react";
import { ArrowLeft, ArrowRight, BookOpen, CheckCircle2, LockKeyhole, Plus, School, ShieldCheck, Trash2 } from "lucide-react";
import { useEffect, useRef, useState, type FormEvent } from "react";

type SchoolClass = { code: string; name: string; sections: { code: string; name: string; capacity: number | null }[] };
type Config = {
  session: { code: string; name: string; starts_on: string; ends_on: string };
  program: { code: string; name: string };
  classes: SchoolClass[];
};
type SavedStructure = { session: { name: string }; program: { name: string }; class_count: number; section_count: number };
type Status = { status: "awaiting_academic_setup" | "academic_setup_completed"; academic_configuration: SavedStructure | null; next_step: string };
const initial: Config = {
  session: { code: "", name: "", starts_on: "", ends_on: "" },
  program: { code: "SCHOOL", name: "School academics" },
  classes: [{ code: "G1", name: "Grade 1", sections: [{ code: "A", name: "Section A", capacity: 30 }] }],
};
const field = "mt-1.5 block w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 outline-none focus:border-blue-700 focus:ring-4 focus:ring-blue-100 disabled:bg-slate-100";
const label = "block text-sm font-semibold text-slate-700";
async function responseError(response: Response): Promise<string> {
  if (response.status === 422) {
    const data = (await response.json().catch(() => ({}))) as { errors?: Record<string, string[]> };
    const first = Object.values(data.errors ?? {}).flat()[0];
    if (first) return first;
  }
  if (response.status === 401 || response.status === 403) return "Your owner setup session is no longer authorized. Sign in again.";
  if (response.status === 404) return "This school is not awaiting academic setup. Check your owner invitation.";
  if (response.status === 429) return "Too many requests. Try again later.";
  return "The server did not confirm the result. Check saved setup status before submitting again.";
}
const newClass = (index: number): SchoolClass => ({
  code: `G${index + 1}`, name: `Grade ${index + 1}`,
  sections: [{ code: "A", name: "Section A", capacity: 30 }],
});

export default function SchoolInitialAcademics() {
  const [tenantId] = useState(() => {
    if (typeof window === "undefined") return "";
    return new URLSearchParams(window.location.search).get("school") ?? "";
  });
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [token, setToken] = useState<string | null>(null);
  const liveToken = useRef<string | null>(null);
  const [config, setConfig] = useState<Config>(initial);
  const [status, setStatus] = useState<Status | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [uncertain, setUncertain] = useState(false);
  const [activated, setActivated] = useState(false);
  const inflight = useRef(false);
  const validSchool = /^[a-f0-9-]{36}$/i.test(tenantId);

  useEffect(() => () => {
    if (liveToken.current) {
      void fetch("/api/v1/auth/token", {
        method: "DELETE", cache: "no-store", credentials: "omit",
        headers: { authorization: `Bearer ${liveToken.current}` },
      }).catch(() => undefined);
      liveToken.current = null;
    }
  }, []);

  async function run(fn: () => Promise<void>) {
    if (inflight.current) return;
    inflight.current = true; setBusy(true); setError("");
    try { await fn(); }
    catch (cause) { setError(cause instanceof Error ? cause.message : "The request could not be completed."); }
    finally { inflight.current = false; setBusy(false); }
  }

  async function scopedRequest(bearer: string, method: "GET" | "POST", path: string, body?: Config): Promise<Response> {
    return fetch(path, {
      method, cache: "no-store", credentials: "omit",
      headers: {
        accept: "application/json", authorization: `Bearer ${bearer}`,
        "X-Onboarding-Tenant-ID": tenantId,
        ...(body ? { "content-type": "application/json" } : {}),
      },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
  }

  async function loadStatus(bearer: string) {
    const res = await scopedRequest(bearer, "GET", "/api/v1/auth/fresh-school-owner/setup-status");
    if (!res.ok) throw new Error(await responseError(res));
    const document = (await res.json()) as { data: Status };
    if (!document.data?.status) throw new Error("The setup status response was incomplete.");
    setStatus(document.data);
    setUncertain(false);
  }

  async function signIn(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!validSchool) return;
    await run(async () => {
      const res = await fetch("/api/v1/auth/fresh-school-owner/setup-session", {
        method: "POST", cache: "no-store", credentials: "omit",
        headers: { accept: "application/json", "content-type": "application/json" },
        body: JSON.stringify({ tenant_id: tenantId, email: email.trim().toLowerCase(), password }),
      });
      if (!res.ok) throw new Error(await responseError(res));
      const doc = (await res.json()) as {
        data?: { token?: string; tenant_id?: string; abilities?: string[] };
      };
      const issued = doc.data;
      if (!issued?.token || issued.tenant_id !== tenantId
        || !issued.abilities?.includes("onboarding:academic-setup")
        || issued.abilities.includes("tenant:access")) {
        throw new Error("The server returned an invalid restricted setup session.");
      }
      setPassword("");
      try { await loadStatus(issued.token); }
      catch (cause) {
        await fetch("/api/v1/auth/token", {
          method: "DELETE", headers: { authorization: `Bearer ${issued.token}` },
        }).catch(() => undefined);
        throw cause;
      }
      liveToken.current = issued.token;
      setToken(issued.token);
    });
  }

  function setClass(index: number, patch: Partial<SchoolClass>) {
    setConfig(prev => ({ ...prev, classes: prev.classes.map((item, i) => i === index ? { ...item, ...patch } : item) }));
  }
  function setSection(classIndex: number, sectionIndex: number, patch: Partial<SchoolClass["sections"][number]>) {
    setConfig(prev => ({ ...prev, classes: prev.classes.map((item, i) => i !== classIndex ? item : {
      ...item, sections: item.sections.map((section, j) => j === sectionIndex ? { ...section, ...patch } : section),
    }) }));
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!token || status?.status !== "awaiting_academic_setup" || uncertain) return;
    await run(async () => {
      if (config.session.ends_on <= config.session.starts_on) {
        setError("The academic year end date must be after the start date."); return;
      }
      let result: Response;
      try {
        result = await scopedRequest(token, "POST", "/api/v1/auth/fresh-school-owner/academic-setup", config);
      } catch {
        setUncertain(true);
        setError("Submission outcome is uncertain. Check school setup status before trying again.");
        return;
      }
      if (!result.ok) {
        if (result.status >= 500) setUncertain(true);
        setError(await responseError(result)); return;
      }
      const body = (await result.json()) as { data?: { step_key: string; status: string; tenant_status?: string } };
      if (body.data?.step_key !== "academic_setup" || body.data.status !== "completed") {
        setUncertain(true);
        setError("Academic setup may have saved, but its receipt was not confirmed. Refresh setup status.");
        return;
      }
      if (body.data.tenant_status === "active") { setActivated(true); return; }
      try { await loadStatus(token); }
      catch { setUncertain(true); setError("Academic setup was saved, but status refresh failed. Refresh status to verify it."); }
    });
  }

  async function signOut() {
    if (inflight.current) return;
    const previous = liveToken.current;
    liveToken.current = null; setToken(null); setStatus(null); setPassword("");
    setConfig(initial); setUncertain(false);
    if (previous) await fetch("/api/v1/auth/token", {
      method: "DELETE", headers: { authorization: `Bearer ${previous}` },
    }).catch(() => undefined);
  }

  return <main className="min-h-screen bg-[#f5f8fc] text-slate-900">
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-5">
        <Link href="/" className="flex items-center gap-3 font-bold text-[#172b53]"><span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#16284c] text-white"><School size={21}/></span> REKTRS <span className="hidden text-xs font-medium text-slate-500 sm:block">School ERP + LMS</span></Link>
        {token ? <button type="button" onClick={() => void signOut()} className="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Sign out</button> : <Link href="/school-owner/onboarding" className="inline-flex items-center gap-2 text-sm text-slate-600"><ArrowLeft size={16}/> Owner invitation</Link>}
      </div>
    </header>
    <div className="mx-auto grid max-w-6xl gap-8 px-5 py-10 sm:px-8 lg:grid-cols-[0.8fr_1.2fr]">
      <aside className="lg:pt-5">
        <span className="text-xs font-bold uppercase tracking-widest text-blue-700">Owner setup · Before activation</span>
        <h1 className="mt-3 text-4xl font-bold leading-tight tracking-tight">Set up your school, your way.</h1>
        <p className="mt-5 leading-8 text-slate-600">Choose the academic year, program, classes and sections for your new school. No database identifiers or platform operator login required.</p>
        <div className="mt-8 space-y-4">
          {[["1", "Claim your owner invitation"],["2", "Configure initial academics"],["3", "Independent launch review"],["4", "Activate school & secure your sign-in"]].map(([n,desc],i)=><div key={n} className="flex items-center gap-3"><span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${i===1?"bg-blue-700 text-white":"bg-blue-50 text-blue-700"} font-bold`}>{n}</span><span className="text-sm font-semibold">{desc}</span></div>)}
        </div>
        <p className="mt-8 flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50 p-5 text-sm leading-6 text-blue-900"><ShieldCheck className="mt-1 shrink-0" size={20}/> This restricted setup cannot access students, fees or other school records. Setup does not approve or activate your school.</p>
      </aside>
      <section className="min-w-0 rounded-3xl border border-slate-200 bg-white p-6 shadow-lg shadow-slate-200/50 sm:p-9">
        {error && <p role="alert" className="mb-5 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">{error}</p>}
        {activated ? <div role="status"><h2 className="text-2xl font-bold">Your school is active</h2><p className="mt-3 text-slate-600">Complete owner MFA before accessing school data.</p><Link href="/school-owner/onboarding" className="mt-5 inline-flex rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white">Continue to owner MFA</Link></div> : !validSchool ? <div><h2 className="text-xl font-bold">Owner invitation required</h2><p className="mt-3 text-sm leading-6 text-slate-600">Use the Set up my school link shown after claiming your invitation. That link provides your authorized school context automatically.</p><Link href="/school-owner/onboarding" className="mt-5 inline-flex items-center gap-2 rounded-xl bg-blue-700 px-5 py-3 font-semibold text-white">Open owner onboarding <ArrowRight size={17}/></Link></div> :
        !token ? <form onSubmit={signIn} className="space-y-5">
          <h2 className="flex items-center gap-2 text-2xl font-bold"><LockKeyhole size={23} className="text-blue-700"/> Verify school owner</h2>
          <p className="text-sm leading-6 text-slate-600">Sign in with the owner account you claimed through the invitation. A 10-minute setup-only session will be issued.</p>
          <label className={label}>Owner email<input className={field} required type="email" autoComplete="username" value={email} disabled={busy} onChange={e=>setEmail(e.target.value)}/></label>
          <label className={label}>Account password<input className={field} required type="password" autoComplete="current-password" value={password} disabled={busy} onChange={e=>setPassword(e.target.value)}/></label>
          <button disabled={busy} type="submit" className="w-full rounded-xl bg-blue-700 px-5 py-3.5 font-semibold text-white disabled:opacity-50">{busy?"Verifying…":"Continue to academic setup"}</button>
        </form> : status?.status==="academic_setup_completed" ? <div role="status">
          <div className="flex h-14 w-14 items-center justify-center rounded-full bg-emerald-50 text-emerald-700"><CheckCircle2 size={28}/></div>
          <h2 className="mt-5 text-2xl font-bold">School academic setup saved</h2>
          <p className="mt-3 leading-7 text-slate-600">{status.next_step}</p>
          <dl className="mt-6 grid gap-3 rounded-xl bg-slate-50 p-5 text-sm sm:grid-cols-2">
            <div><dt className="text-slate-500">Academic year</dt><dd className="font-semibold">{status.academic_configuration?.session.name}</dd></div>
            <div><dt className="text-slate-500">School program</dt><dd className="font-semibold">{status.academic_configuration?.program.name}</dd></div>
            <div><dt className="text-slate-500">Classes</dt><dd className="font-semibold">{status.academic_configuration?.class_count}</dd></div>
            <div><dt className="text-slate-500">Sections</dt><dd className="font-semibold">{status.academic_configuration?.section_count}</dd></div>
          </dl>
          <p className="mt-5 text-sm text-amber-800">The platform team must independently verify readiness and approve school activation. You cannot activate the school from this page.</p>
        </div> : <div>
          <div className="flex flex-wrap items-center justify-between gap-3"><div><h2 className="text-2xl font-bold">Initial academic structure</h2><p className="mt-1 text-sm text-slate-500">Saved once for onboarding; changes afterward require governed school updates.</p></div><button type="button" disabled={busy} onClick={()=>token && void run(()=>loadStatus(token))} className="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold">Refresh status</button></div>
          <form onSubmit={submit} className="mt-7 space-y-7">
            <fieldset className="grid gap-4 sm:grid-cols-2"><legend className="mb-4 text-xs font-bold uppercase tracking-widest text-blue-700">1. Academic year</legend>
              <label className={label}>Year name<input className={field} required minLength={3} maxLength={120} value={config.session.name} onChange={e=>setConfig(x=>({...x,session:{...x.session,name:e.target.value}}))} placeholder="Academic Year 2026–2027" disabled={busy||uncertain}/></label>
              <label className={label}>Year code<input className={field} required minLength={2} maxLength={40} pattern="[A-Za-z0-9_-]+" value={config.session.code} onChange={e=>setConfig(x=>({...x,session:{...x.session,code:e.target.value}}))} placeholder="AY2026" disabled={busy||uncertain}/></label>
              <label className={label}>Starts on<input className={field} required type="date" value={config.session.starts_on} onChange={e=>setConfig(x=>({...x,session:{...x.session,starts_on:e.target.value}}))} disabled={busy||uncertain}/></label>
              <label className={label}>Ends on<input className={field} required type="date" min={config.session.starts_on} value={config.session.ends_on} onChange={e=>setConfig(x=>({...x,session:{...x.session,ends_on:e.target.value}}))} disabled={busy||uncertain}/></label>
            </fieldset>
            <fieldset className="grid gap-4 border-t border-slate-200 pt-6 sm:grid-cols-2"><legend className="mb-4 text-xs font-bold uppercase tracking-widest text-blue-700">2. Academic program</legend>
              <label className={label}>Program name<input className={field} required minLength={3} maxLength={140} value={config.program.name} onChange={e=>setConfig(x=>({...x,program:{...x.program,name:e.target.value}}))} disabled={busy||uncertain}/></label>
              <label className={label}>Program code<input className={field} required minLength={2} maxLength={40} pattern="[A-Za-z0-9_-]+" value={config.program.code} onChange={e=>setConfig(x=>({...x,program:{...x.program,code:e.target.value}}))} disabled={busy||uncertain}/></label>
            </fieldset>
            <fieldset className="space-y-4 border-t border-slate-200 pt-6"><legend className="mb-4 text-xs font-bold uppercase tracking-widest text-blue-700">3. Classes and sections</legend>
              {config.classes.map((item,i)=><div key={i} className="rounded-xl border border-slate-200 bg-[#fafcff] p-4">
                <div className="mb-4 flex items-center justify-between"><h3 className="flex items-center gap-2 font-bold"><BookOpen size={17} className="text-blue-700"/> Class {i+1}</h3>{config.classes.length>1 && <button type="button" disabled={busy||uncertain} onClick={()=>setConfig(x=>({...x,classes:x.classes.filter((_,j)=>j!==i)}))} className="flex items-center gap-1 text-xs font-semibold text-red-700"><Trash2 size={14}/> Remove class</button>}</div>
                <div className="grid gap-3 sm:grid-cols-2"><label className={label}>Class name<input className={field} required minLength={2} maxLength={120} disabled={busy||uncertain} value={item.name} onChange={e=>setClass(i,{name:e.target.value})}/></label><label className={label}>Class code<input className={field} required maxLength={40} pattern="[A-Za-z0-9_-]+" disabled={busy||uncertain} value={item.code} onChange={e=>setClass(i,{code:e.target.value})}/></label></div>
                <div className="mt-4 space-y-3">{item.sections.map((section,j)=><div key={j} className="grid gap-3 rounded-lg border border-slate-100 bg-white p-3 sm:grid-cols-[1fr_0.7fr_0.7fr_auto] sm:items-end">
                  <label className={label}>Section name<input className={field} required maxLength={120} disabled={busy||uncertain} value={section.name} onChange={e=>setSection(i,j,{name:e.target.value})}/></label>
                  <label className={label}>Code<input className={field} required maxLength={40} pattern="[A-Za-z0-9_-]+" disabled={busy||uncertain} value={section.code} onChange={e=>setSection(i,j,{code:e.target.value})}/></label>
                  <label className={label}>Capacity<input className={field} type="number" min={1} max={1000} disabled={busy||uncertain} value={section.capacity??""} onChange={e=>setSection(i,j,{capacity:e.target.value?Number(e.target.value):null})}/></label>
                  <button type="button" aria-label={`Remove section ${j+1} of class ${i+1}`} disabled={busy||uncertain||item.sections.length===1} onClick={()=>setClass(i,{sections:item.sections.filter((_,idx)=>idx!==j)})} className="rounded-lg border border-slate-200 p-3 text-red-700 disabled:opacity-30"><Trash2 size={17}/></button>
                </div>)}</div>
                {item.sections.length<4 && <button type="button" disabled={busy||uncertain} onClick={()=>setClass(i,{sections:[...item.sections,{code:String.fromCharCode(65+item.sections.length),name:`Section ${String.fromCharCode(65+item.sections.length)}`,capacity:30}]})} className="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-blue-700"><Plus size={16}/> Add section</button>}
              </div>)}
              {config.classes.length<12 && <button type="button" disabled={busy||uncertain} onClick={()=>setConfig(x=>({...x,classes:[...x.classes,newClass(x.classes.length)]}))} className="inline-flex items-center gap-2 rounded-lg border border-blue-200 px-4 py-3 text-sm font-semibold text-blue-700"><Plus size={16}/> Add class</button>}
            </fieldset>
            {uncertain && <p role="alert" className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">The previous submission might have succeeded. Use Refresh status before making another change or retry.</p>}
            <button type="submit" disabled={busy||uncertain} className="w-full rounded-xl bg-blue-700 px-6 py-4 font-semibold text-white disabled:opacity-40">{busy?"Saving your school…":"Save academic setup"}</button>
            <p className="text-center text-xs leading-5 text-slate-500">Only configuration data is saved. Student, guardian and finance records are not created here.</p>
          </form>
        </div>}
      </section>
    </div>
  </main>;
}
