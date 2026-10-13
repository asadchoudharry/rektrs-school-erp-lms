import { Link } from "@inertiajs/react";
import { ArrowRight, BookOpen, CheckCircle2, GraduationCap, LogOut, RefreshCw, School, ShieldCheck, Users } from "lucide-react";
import { useRef, useState, type FormEvent } from "react";

type Session = { id: string; code: string; name: string; starts_on: string | null; ends_on: string | null; is_current: boolean };
type Campus = { id: string; name: string; code: string; academic_sessions: Session[] };
type Institution = { id: string; name: string; campuses: Campus[] };
type Context = {
  tenant: { id: string; name: string };
  membership: { role_key: string; access_state: string };
  institutions: Institution[];
};
type AcademicSection = { id: string; campus_id: string; name: string; code: string; capacity: number | null; active_enrollments: number };
type AcademicProgram = {
  id: string; name: string; classes: { id: string; name: string; sections: AcademicSection[] }[];
};
type Structure = {
  current_campus_id: string;
  sessions: (Session & { campus_id: string; status: string })[];
  programs: AcademicProgram[];
  number_sequences: { student: string | null; household: string | null };
  totals: { sessions: number; classes: number; sections: number; active_enrollments: number };
};
type Student = {
  id: string; attributes: {
    student_number: string; given_name: string; family_name: string | null;
    status: string; household: { name: string } | null;
  };
};
type Admission = {
  given_name: string; family_name: string; date_of_birth: string;
  admitted_on: string; academic_section_id: string;
  household_name: string; guardian_given_name: string;
  guardian_family_name: string; guardian_phone: string;
  guardian_email: string; guardian_relationship: string;
};
type Scope = { tenantId: string; institutionId: string; campusId: string; sessionId: string };
const empty: Admission = {
  given_name: "", family_name: "", date_of_birth: "", admitted_on: "",
  academic_section_id: "", household_name: "", guardian_given_name: "",
  guardian_family_name: "", guardian_phone: "", guardian_email: "",
  guardian_relationship: "parent",
};
const fieldStyle = "mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm outline-none focus:border-blue-600 focus:ring-4 focus:ring-blue-100 disabled:bg-slate-100";
const labelStyle = "block text-sm font-semibold text-slate-700";
const statusMessage = (code: number) => {
  if (code === 401 || code === 403) return "Your school access is not authorized. Sign in again or ask your school administrator to check your role.";
  if (code === 404) return "The selected school, campus or record is not available to this account.";
  if (code === 409) return "This record changed. Refresh the school data and review before retrying.";
  if (code === 429) return "Too many requests. Try again later.";
  if (code === 422) return "Some details are invalid for this school's current academic structure.";
  return "The server could not confirm the operation. Keep your details and retry safely.";
};
async function explain(response: Response): Promise<string> {
  if (response.status === 422) {
    const data: unknown = await response.json().catch(() => ({}));
    if (data && typeof data === "object" && "errors" in data) {
      const errs = (data as { errors?: Record<string, string[]> }).errors;
      const first = errs && Object.values(errs).flat()[0];
      if (first) return first;
    }
  }
  return statusMessage(response.status);
}
function periodFor(session: Session): string {
  const code = session.code.toUpperCase().replace(/[^0-9A-Z_.-]/g, "");
  return code.length >= 4 && code.length <= 24 ? code : `YR-${code}`.slice(0, 24);
}
function safeDay(value: string | null): string {
  if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";
  return value;
}
function activeSession(campus: Campus): Session | undefined {
  return campus.academic_sessions.find(session => session.is_current)
    ?? campus.academic_sessions[0];
}

export default function SchoolDayOne() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [mfaCode, setMfaCode] = useState("");
  const [contexts, setContexts] = useState<Context[]>([]);
  const [chosen, setChosen] = useState("");
  const [token, setToken] = useState<string | null>(null);
  const [canEnroll, setCanEnroll] = useState(false);
  const [scope, setScope] = useState<Scope | null>(null);
  const [schoolName, setSchoolName] = useState("");
  const [structure, setStructure] = useState<Structure | null>(null);
  const [roster, setRoster] = useState<Student[]>([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [admission, setAdmission] = useState<Admission>(empty);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [showAdmission, setShowAdmission] = useState(false);
  const [receipt, setReceipt] = useState<string | null>(null);
  const inFlight = useRef(false);
  const submissionKey = useRef<string | null>(null);
  const selected = contexts.flatMap(c => c.institutions.flatMap(i => i.campuses.map(cam => ({
    key: [c.tenant.id, i.id, cam.id].join("|"), context: c, institution: i, campus: cam,
  })))).find(x => x.key === chosen);
  const sections = (structure?.programs ?? []).flatMap(p =>
    p.classes.flatMap(c => c.sections
      .filter(s => s.campus_id === scope?.campusId)
      .map(s => ({ ...s, label: `${c.name} — ${s.name}` }))));
  const current = structure?.sessions.find(s => s.id === scope?.sessionId);
  const canAdd = Boolean(token && canEnroll && scope && current && current.status !== "closed"
    && structure?.number_sequences.student && structure?.number_sequences.household && sections.length);

  async function run(fn: () => Promise<void>) {
    if (inFlight.current) return;
    inFlight.current = true; setBusy(true); setError("");
    try { await fn(); }
    catch (reason) { setError(reason instanceof Error ? reason.message : "An unexpected error occurred."); }
    finally { setBusy(false); inFlight.current = false; }
  }

  async function discover(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await run(async () => {
      const response = await fetch("/api/v1/auth/school-contexts", {
        method: "POST", cache: "no-store", credentials: "omit",
        headers: { accept: "application/json", "content-type": "application/json" },
        body: JSON.stringify({ email: email.trim().toLowerCase(), password }),
      });
      if (!response.ok) throw new Error(await explain(response));
      const data = (await response.json()) as { data?: { attributes?: { contexts?: Context[] } } };
      const schools = (data.data?.attributes?.contexts ?? []).filter(c =>
        c.membership.access_state === "ready"
        && c.institutions.some(i => i.campuses.length));
      if (!schools.length) {
        setError("There is no active, MFA-ready school workspace for these credentials. Complete your invitation, authenticator and school activation first.");
        return;
      }
      setContexts(schools);
      const options = schools.flatMap(c => c.institutions.flatMap(i => i.campuses.map(cam =>
        [c.tenant.id, i.id, cam.id].join("|"))));
      setChosen(options.length === 1 ? options[0] : "");
    });
  }

  function headers(bearer: string, active: Scope): Record<string, string> {
    return {
      accept: "application/json", authorization: `Bearer ${bearer}`,
      "X-Tenant-ID": active.tenantId, "X-Institution-ID": active.institutionId,
      "X-Campus-ID": active.campusId, "X-Academic-Session-ID": active.sessionId,
    };
  }
  async function schoolRequest(bearer: string, active: Scope, endpoint: string, options: RequestInit = {}) {
    const response = await fetch(endpoint, {
      ...options, cache: "no-store", credentials: "omit",
      headers: { ...headers(bearer, active), ...options.headers },
    });
    if (!response.ok) throw new Error(await explain(response));
    return response;
  }
  async function load(bearer: string, active: Scope, rosterPage = 1) {
    const [academic, students] = await Promise.all([
      schoolRequest(bearer, active, "/api/v1/academics/structure"),
      schoolRequest(bearer, active, `/api/v1/sis/students?per_page=10&page=${rosterPage}`),
    ]);
    const a = (await academic.json()) as { data?: { attributes?: Structure } };
    const b = (await students.json()) as { data?: Student[]; meta?: { current_page?: number; last_page?: number } };
    if (!a.data?.attributes || !Array.isArray(b.data)) throw new Error("The server returned incomplete school data.");
    setStructure(a.data.attributes);
    setRoster(b.data);
    setPage(b.meta?.current_page ?? rosterPage);
    setLastPage(b.meta?.last_page ?? 1);
  }
  async function enter(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selected) return;
    await run(async () => {
      const session = activeSession(selected.campus);
      if (!session) throw new Error("No current academic session is available. Ask the setup team to complete academic configuration.");
      const response = await fetch("/api/v1/auth/tokens", {
        method: "POST", cache: "no-store", credentials: "omit",
        headers: { accept: "application/json", "content-type": "application/json" },
        body: JSON.stringify({
          email: email.trim().toLowerCase(), password,
          tenant_id: selected.context.tenant.id,
          device_name: "school-day-one-production",
          mfa_code: mfaCode.trim(),
        }),
      });
      if (!response.ok) throw new Error(await explain(response));
      const doc = (await response.json()) as { data?: { attributes?: { token?: string; tenant_id?: string; abilities?: string[] } } };
      const issued = doc.data?.attributes;
      if (!issued?.token || issued.tenant_id !== selected.context.tenant.id
        || !issued.abilities?.includes("tenant:access")
        || !issued.abilities.some(a => a === "permission:*" || a === "permission:sis.students.read")) {
        if (issued?.token) {
          await fetch("/api/v1/auth/token", { method: "DELETE", headers: { authorization: `Bearer ${issued.token}` } }).catch(() => undefined);
        }
        throw new Error("This membership is not authorized to access the student workspace.");
      }
      const active = {
        tenantId: selected.context.tenant.id, institutionId: selected.institution.id,
        campusId: selected.campus.id, sessionId: session.id,
      };
      try { await load(issued.token, active); }
      catch (reason) {
        await fetch("/api/v1/auth/token", { method: "DELETE", headers: { authorization: `Bearer ${issued.token}` } }).catch(() => undefined);
        throw reason;
      }
      setToken(issued.token);
      setCanEnroll(issued.abilities.includes("permission:*") || issued.abilities.includes("permission:sis.students.enroll"));
      setScope(active); setSchoolName(selected.context.tenant.name);
      setPassword(""); setMfaCode(""); setContexts([]); setChosen(""); setReceipt(null); setNotice("");
    });
  }

  function edit<K extends keyof Admission>(key: K, value: Admission[K]) {
    setAdmission(old => ({ ...old, [key]: value }));
    // Changed intent gets a new key, while unchanged transport retries preserve it.
    submissionKey.current = null;
  }
  async function enroll(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!token || !scope || !structure || !current || !canAdd) return;
    await run(async () => {
      if (submissionKey.current === null) submissionKey.current = crypto.randomUUID();
      const payload = {
        ...admission,
        guardian_phone: admission.guardian_phone.trim() || null,
        guardian_email: admission.guardian_email.trim() || null,
        family_name: admission.family_name.trim() || null,
        guardian_family_name: admission.guardian_family_name.trim() || null,
        student_number_sequence_id: structure.number_sequences.student,
        household_number_sequence_id: structure.number_sequences.household,
        period_key: periodFor(current),
      };
      const response = await schoolRequest(token, scope, "/api/v1/sis/students", {
        method: "POST", headers: { "content-type": "application/json", "Idempotency-Key": submissionKey.current },
        body: JSON.stringify(payload),
      });
      const created = (await response.json()) as { data?: Student };
      if (!created.data?.attributes.student_number) throw new Error("The server did not return a verified student receipt. Refresh before retrying.");
      const number = created.data.attributes.student_number;
      setReceipt(number);
      setShowAdmission(false);
      setAdmission(empty);
      submissionKey.current = null;
      setNotice(`Student ${number} was saved to the school record.`);
      try { await load(token, scope); }
      catch { setError("Student saved. The latest roster could not refresh; use Refresh students."); }
    });
  }

  async function refreshRoster(nextPage = 1) {
    if (!token || !scope) return;
    await run(async () => { await load(token, scope, nextPage); });
  }
  async function signOut() {
    if (inFlight.current) return;
    const old = token;
    setToken(null); setCanEnroll(false); setScope(null); setStructure(null); setRoster([]);
    setPassword(""); setMfaCode(""); setEmail(""); setAdmission(empty); setShowAdmission(false); setNotice(""); setReceipt(null);
    if (old) await fetch("/api/v1/auth/token", {
      method: "DELETE", credentials: "omit", cache: "no-store",
      headers: { accept: "application/json", authorization: `Bearer ${old}` },
    }).catch(() => undefined);
  }

  return <main className="min-h-screen bg-[#f5f7fb] text-slate-900">
    <header className="border-b border-slate-200 bg-white">
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-5">
        <Link href="/" className="flex items-center gap-3 font-bold text-[#172b53]"><span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#16284c] text-white"><School size={22}/></span><span>REKTRS <small className="block text-[10px] tracking-widest text-slate-500">SCHOOL ERP + LMS</small></span></Link>
        {token ? <button onClick={() => void signOut()} type="button" className="flex items-center gap-2 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold"><LogOut size={16}/> Sign out</button> : <Link href="/" className="text-sm font-semibold text-slate-600">Back to homepage</Link>}
      </div>
    </header>
    <div className="mx-auto max-w-7xl px-5 py-10 sm:px-8">
      {!token ? <div className="mx-auto grid max-w-5xl gap-8 lg:grid-cols-[0.9fr_1.1fr] lg:items-center">
        <section><span className="text-xs font-bold uppercase tracking-widest text-blue-700">Day-one school setup</span><h1 className="mt-3 text-4xl font-bold tracking-tight">Your school. Your first student.</h1><p className="mt-5 leading-8 text-slate-600">Sign in to your activated school, see the current classes and start entering your own new records. No tenant IDs, section IDs or numbering settings to type.</p><p className="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">Your school must be activated, your owner invitation claimed and authenticator setup completed first. Claimed school owners can configure initial academics before activation. Final activation still requires independent approval.</p><Link href="/school-owner/onboarding" className="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-blue-700">Need to claim an owner invitation? <ArrowRight size={16}/></Link></section>
        <section className="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
          <h2 className="text-xl font-bold">School sign-in</h2>
          {error && <div role="alert" className="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{error}</div>}
          <form onSubmit={discover} className="mt-5 space-y-4">
            <label className={labelStyle}>Email<input required type="email" autoComplete="username" className={fieldStyle} value={email} disabled={busy || contexts.length>0} onChange={e=>setEmail(e.target.value)}/></label>
            <label className={labelStyle}>Password<input required type="password" autoComplete="current-password" className={fieldStyle} value={password} disabled={busy || contexts.length>0} onChange={e=>setPassword(e.target.value)}/></label>
            {!contexts.length && <button type="submit" disabled={busy} className="w-full rounded-xl bg-blue-700 px-5 py-3.5 font-semibold text-white disabled:opacity-50">{busy ? "Checking school…" : "Find my school"}</button>}
          </form>
          {contexts.length > 0 && <form onSubmit={enter} className="mt-6 space-y-4 border-t border-slate-200 pt-6">
            <label className={labelStyle}>Choose school & campus<select required className={fieldStyle} value={chosen} disabled={busy} onChange={e=>setChosen(e.target.value)}>
              <option value="">Select your school and campus</option>{contexts.flatMap(c=>c.institutions.flatMap(i=>i.campuses.map(cam=><option key={[c.tenant.id,i.id,cam.id].join("|")} value={[c.tenant.id,i.id,cam.id].join("|")}>{c.tenant.name} · {i.name} · {cam.name}</option>)))}
            </select></label>
            <label className={labelStyle}>Authenticator code (if enabled)<input type="text" inputMode="numeric" pattern="[0-9]{6}" maxLength={6} autoComplete="one-time-code" className={fieldStyle} value={mfaCode} disabled={busy} onChange={e=>setMfaCode(e.target.value.replace(/[^0-9]/g, "").slice(0, 6))}/></label>
            <p className="text-xs leading-5 text-slate-500">School owners and administrators must enter a fresh six-digit authenticator code at every sign-in. Other roles can leave this blank unless MFA is enabled. Recovery uses the separate governed workflow.</p>
            <button type="submit" disabled={!chosen || busy} className="w-full rounded-xl bg-blue-700 px-5 py-3.5 font-semibold text-white disabled:opacity-50">{busy ? "Opening school…" : "Open school workspace"}</button>
            <button type="button" disabled={busy} onClick={()=>{setContexts([]);setChosen("");setMfaCode("");}} className="w-full rounded-lg border border-slate-200 py-2 text-sm">Change credentials</button>
          </form>}
        </section>
      </div> : <div className="space-y-8">
        <section className="rounded-3xl bg-[#13274d] px-7 py-9 text-white sm:px-10"><span className="text-xs font-semibold uppercase tracking-widest text-blue-200">School owner / registrar workspace</span><h1 className="mt-2 text-3xl font-bold">{schoolName}</h1><p className="mt-2 text-sm leading-6 text-blue-100">Academic setup and student records are loaded from the live school API, not sample dashboards.</p></section>
        {error && <div role="alert" className="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-800">{error}</div>}
        {notice && <div role="status" className="rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800"><CheckCircle2 size={16} className="mr-2 inline"/>{notice}</div>}
        {receipt && <p className="rounded-lg border border-emerald-200 bg-white px-5 py-3 text-sm">Student admission receipt: <strong className="font-mono">{receipt}</strong></p>}
        <section className="grid gap-4 sm:grid-cols-3">
          {[["Academic sessions",structure?.totals.sessions??0],["Classes",structure?.totals.classes??0],["Active enrollments",structure?.totals.active_enrollments??0]].map(([title,value])=><article key={title} className="rounded-2xl border border-slate-200 bg-white p-6"><p className="text-sm text-slate-500">{title}</p><strong className="mt-3 block text-3xl text-[#16284c]">{value}</strong></article>)}
        </section>
        <section className="grid gap-6 lg:grid-cols-[0.9fr_1.1fr]">
          <article className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"><h2 className="flex items-center gap-2 text-xl font-bold"><BookOpen size={20} className="text-blue-700"/> Academic setup</h2>
            {current ? <p className="mt-3 text-sm text-slate-600">Current session: <strong>{current.name}</strong> · {current.starts_on} to {current.ends_on}</p> : <p className="mt-3 text-sm text-amber-800">No current academic session is configured. Contact your platform setup team.</p>}
            <div className="mt-5 space-y-2">{(structure?.programs??[]).flatMap(p=>p.classes.map(c=><div key={c.id} className="flex items-center justify-between gap-2 rounded-xl bg-slate-50 p-3 text-sm"><span className="font-semibold">{c.name}</span><span className="text-slate-500">{c.sections.filter(x=>x.campus_id===scope?.campusId).map(x=>x.name).join(", ") || "No sections"}</span></div>))}</div>
            {sections.length===0 && <p className="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">No active class sections found. Student admission remains disabled until setup is complete.</p>}
          </article>
          <article className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3"><h2 className="flex items-center gap-2 text-xl font-bold"><Users size={20} className="text-blue-700"/> Students</h2><div className="flex gap-2"><button type="button" disabled={busy} onClick={()=>void refreshRoster(page)} className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm"><RefreshCw size={15}/> Refresh</button><button type="button" disabled={!canAdd || busy} onClick={()=>{setShowAdmission(!showAdmission);setError("");}} className="rounded-lg bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">+ Add student</button></div></div>
            <p className="mt-2 text-sm text-slate-500">New student profiles are entered here; no old Smart School records are imported.</p>
            {roster.length===0 ? <div className="mt-6 rounded-xl bg-slate-50 p-8 text-center"><GraduationCap className="mx-auto text-blue-700" size={30}/><p className="mt-3 font-semibold">No student records yet</p><p className="mt-2 text-sm text-slate-600">Add your first student with their guardian and class.</p></div> : <div className="mt-5 divide-y divide-slate-100">{roster.map(student=><div key={student.id} className="flex flex-wrap justify-between gap-2 py-3 text-sm"><div><strong>{student.attributes.given_name} {student.attributes.family_name??""}</strong><p className="text-xs text-slate-500">{student.attributes.household?.name??"No household label"}</p></div><span className="font-mono text-xs text-slate-600">{student.attributes.student_number}</span></div>)}</div>}
            {lastPage>1 && <div className="mt-4 flex items-center justify-between text-sm"><button disabled={busy||page<=1} onClick={()=>void refreshRoster(page-1)} className="rounded-lg border border-slate-200 px-3 py-2 disabled:opacity-40">Previous</button><span>Page {page} of {lastPage}</span><button disabled={busy||page>=lastPage} onClick={()=>void refreshRoster(page+1)} className="rounded-lg border border-slate-200 px-3 py-2 disabled:opacity-40">Next</button></div>}
          </article>
        </section>
        {showAdmission && canAdd && <section className="max-w-5xl rounded-2xl border border-blue-200 bg-white p-6 shadow-sm sm:p-8">
          <h2 className="text-2xl font-bold">New student admission</h2><p className="mt-2 text-sm leading-6 text-slate-600">Student and household numbers are allocated by REKTRS. Fields marked * are required.</p>
          <form onSubmit={enroll} className="mt-7 space-y-6">
            <fieldset className="grid gap-4 sm:grid-cols-2"><legend className="mb-3 text-sm font-bold uppercase tracking-widest text-blue-700">Student details</legend>
              <label className={labelStyle}>First name *<input className={fieldStyle} required maxLength={100} disabled={busy} value={admission.given_name} onChange={e=>edit("given_name",e.target.value)}/></label>
              <label className={labelStyle}>Last name<input className={fieldStyle} maxLength={100} disabled={busy} value={admission.family_name} onChange={e=>edit("family_name",e.target.value)}/></label>
              <label className={labelStyle}>Date of birth *<input className={fieldStyle} type="date" required disabled={busy} value={admission.date_of_birth} onChange={e=>edit("date_of_birth",e.target.value)}/></label>
              <label className={labelStyle}>Admission date *<input className={fieldStyle} type="date" required min={safeDay(current?.starts_on??null)} max={safeDay(current?.ends_on??null)} disabled={busy} value={admission.admitted_on} onChange={e=>edit("admitted_on",e.target.value)}/></label>
              <label className={labelStyle+" sm:col-span-2"}>Class and section *<select className={fieldStyle} required disabled={busy} value={admission.academic_section_id} onChange={e=>edit("academic_section_id",e.target.value)}><option value="">Select a class</option>{sections.map(s=><option key={s.id} value={s.id}>{s.label}</option>)}</select></label>
            </fieldset>
            <fieldset className="grid gap-4 border-t border-slate-200 pt-6 sm:grid-cols-2"><legend className="mb-3 text-sm font-bold uppercase tracking-widest text-blue-700">Family & guardian</legend>
              <label className={labelStyle+" sm:col-span-2"}>Household / family name *<input className={fieldStyle} required maxLength={180} disabled={busy} value={admission.household_name} onChange={e=>edit("household_name",e.target.value)}/></label>
              <label className={labelStyle}>Guardian first name *<input className={fieldStyle} required maxLength={100} disabled={busy} value={admission.guardian_given_name} onChange={e=>edit("guardian_given_name",e.target.value)}/></label>
              <label className={labelStyle}>Guardian last name<input className={fieldStyle} maxLength={100} disabled={busy} value={admission.guardian_family_name} onChange={e=>edit("guardian_family_name",e.target.value)}/></label>
              <label className={labelStyle}>Guardian phone<input className={fieldStyle} type="tel" maxLength={40} disabled={busy} value={admission.guardian_phone} onChange={e=>edit("guardian_phone",e.target.value)}/></label>
              <label className={labelStyle}>Guardian email<input className={fieldStyle} type="email" maxLength={254} disabled={busy} value={admission.guardian_email} onChange={e=>edit("guardian_email",e.target.value)}/></label>
              <label className={labelStyle+" sm:col-span-2"}>Relationship *<select className={fieldStyle} required disabled={busy} value={admission.guardian_relationship} onChange={e=>edit("guardian_relationship",e.target.value)}><option value="parent">Parent</option><option value="father">Father</option><option value="mother">Mother</option><option value="guardian">Guardian</option><option value="other">Other</option></select></label>
              <p className="text-xs leading-5 text-slate-500 sm:col-span-2">Enter a guardian phone or email so the family can be linked. Existing matching guardian identities are checked by the server.</p>
            </fieldset>
            <div className="flex flex-wrap gap-3"><button type="submit" disabled={busy || !(admission.guardian_phone.trim()||admission.guardian_email.trim())} className="rounded-xl bg-blue-700 px-6 py-3 font-semibold text-white disabled:opacity-50">{busy?"Saving student…":"Save student and guardian"}</button><button type="button" disabled={busy} onClick={()=>setShowAdmission(false)} className="rounded-xl border border-slate-300 px-6 py-3 font-semibold">Cancel</button></div>
          </form>
        </section>}
        <p className="flex items-center gap-2 text-xs text-slate-500"><ShieldCheck size={16}/> School API authorization and tenant isolation remain enforced. This workspace does not activate a tenant or publish academic configuration.</p>
      </div>}
    </div>
  </main>;
}
