import { Link } from "@inertiajs/react";
import { useState, type FormEvent } from "react";

type Campus = { id: string; name: string; academic_sessions: { id: string; is_current: boolean }[] };
type School = { tenant: { id: string; name: string }; membership: { access_state: string; role_key: string }; institutions: { id: string; name: string; campuses: Campus[] }[] };
type Item = { id: string; title: string; prompt: string; options: string[]; difficulty: string; status: string; created_by: string };
type Quotas = { easy: number; medium: number; hard: number };
type Blueprint = { id: string; title: string; quotas: Quotas };
type Assembly = { id: string; blueprint_id: string; quiz_id: string; item_ids: string[] };
type Quiz = { id: string; title: string; course_title: string };
type Analysis = { item_id: string; observed_count: number; correct_count: number; facility_basis_points: number | null; unverified_count: number; selection_unavailable_count: number; option_counts: { selected_index: number; count: number }[] };
type Session = { token: string; actor: string; abilities: string[]; scope: Record<string, string>; name: string };
type Page<T> = { data: T[]; meta: { total: number; page: number; per_page: number } };
const base = "/api/v1/question-bank";
const field = "w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm";
const button = "rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50";
const panel = "rounded-lg border border-slate-200 bg-white p-5";
async function request<T>(path: string, session?: Session, body?: unknown, key?: string): Promise<T> {
  const res = await fetch(path, { method: body === undefined ? "GET" : "POST", cache: "no-store", credentials: "omit",
    headers: { accept: "application/json", ...(body === undefined ? {} : {"content-type": "application/json"}),
      ...(session ? {...session.scope, authorization: "Bearer "+session.token} : {}), ...(key ? {"Idempotency-Key": key} : {}) },
    ...(body === undefined ? {} : {body: JSON.stringify(body)}) });
  const result = await res.json().catch(() => null);
  if (!res.ok) throw new Error(res.status === 422 ? Object.values(result?.errors ?? {}).flat().join(" ") || "Check the submitted values."
    : res.status === 401 || res.status === 403 ? "Access denied. Check your school role or sign in again."
    : res.status === 409 ? "Record changed. Refresh before retrying." : res.status === 429 ? "Too many requests. Try later." : "Request failed. Retry safely.");
  return result as T;
}
const permitted = (s: Session, p: string) => s.abilities.includes("permission:*") || s.abilities.includes("permission:"+p);
const blank = { title: "", prompt: "", options: ["",""], correct_index: 0, difficulty: "medium" };
const emptyPage = <T,>(): Page<T> => ({data: [], meta: {total: 0,page: 1,per_page: 25}});
export default function QuestionBank() {
  const [email,setEmail]=useState(""), [password,setPassword]=useState(""), [mfa,setMfa]=useState("");
  const [schools,setSchools]=useState<School[]>([]), [choice,setChoice]=useState("");
  const [session,setSession]=useState<Session|null>(null);
  const [busy,setBusy]=useState(false), [error,setError]=useState(""), [notice,setNotice]=useState("");
  const [items,setItems]=useState<Page<Item>>(emptyPage), [blueprints,setBlueprints]=useState<Page<Blueprint>>(emptyPage);
  const [assemblies,setAssemblies]=useState<Page<Assembly>>(emptyPage), [quizzes,setQuizzes]=useState<Page<Quiz>>(emptyPage);
  const [draft,setDraft]=useState(blank), [title,setTitle]=useState(""), [quotas,setQuotas]=useState<Quotas>({easy:1,medium:0,hard:0});
  const [blueprint,setBlueprint]=useState(""), [quiz,setQuiz]=useState("");
  const [review,setReview]=useState<{item:Item;correct:number}|null>(null);
  const [analysis,setAnalysis]=useState<{id:string;rows:Analysis[]}|null>(null);
  const [keys,setKeys]=useState<Map<string,string>>(()=>new Map());
  const choices=schools.flatMap(s=>s.institutions.flatMap(i=>i.campuses.map(c=>({key:[s.tenant.id,i.id,c.id].join("|"),s,i,c}))));
  async function run(fn:()=>Promise<void>) { if(busy)return; setBusy(true);setError("");setNotice("");
    try{await fn()}catch(e){setError(e instanceof Error?e.message:"Request failed.")}finally{setBusy(false)} }
  async function load(s:Session, ip=1,bp=1,ap=1,qp=1){
    const [i,b,a,q]=await Promise.all([request<Page<Item>>(base+"/items?page="+ip,s),request<Page<Blueprint>>(base+"/blueprints?page="+bp,s),
      request<Page<Assembly>>(base+"/assemblies?page="+ap,s),permitted(s,"question_bank.assemble")?request<Page<Quiz>>(base+"/quiz-options?page="+qp,s):Promise.resolve(emptyPage<Quiz>())]);
    setItems(i);setBlueprints(b);setAssemblies(a);setQuizzes(q);
  }
  async function discover(e:FormEvent){e.preventDefault();await run(async()=>{
    const r=await request<{data:{attributes:{contexts:School[]}}}>("/api/v1/auth/school-contexts",undefined,{email,password});
    const ready=r.data.attributes.contexts.filter(s=>s.membership.access_state==="ready");
    if(!ready.length)throw new Error("No active, MFA-ready school access. Complete school setup first.");
    setSchools(ready); const all=ready.flatMap(s=>s.institutions.flatMap(i=>i.campuses.map(c=>[s.tenant.id,i.id,c.id].join("|"))));setChoice(all.length===1?all[0]:"");
  })}
  async function revoke(token:string){await fetch("/api/v1/auth/token",{method:"DELETE",credentials:"omit",headers:{authorization:"Bearer "+token,accept:"application/json"}}).catch(()=>undefined)}
  async function enter(e:FormEvent){e.preventDefault();await run(async()=>{
    const c=choices.find(x=>x.key===choice);if(!c)throw new Error("Choose a school and campus.");
    const current=c.c.academic_sessions.find(x=>x.is_current)??c.c.academic_sessions[0];
    const r=await request<{data:{attributes:{token:string;tenant_id:string;abilities:string[]}}}>("/api/v1/auth/tokens",undefined,{email,password,tenant_id:c.s.tenant.id,device_name:"question-bank-web",...(mfa?{mfa_code:mfa}:{})});
    const t=r.data.attributes; const s:Session={token:t.token,abilities:t.abilities,actor:"",name:c.s.tenant.name,scope:{"X-Tenant-ID":c.s.tenant.id,"X-Institution-ID":c.i.id,"X-Campus-ID":c.c.id,...(current?{"X-Academic-Session-ID":current.id}:{})}};
    try{if(t.tenant_id!==c.s.tenant.id||!t.abilities.includes("tenant:access")||!permitted(s,"question_bank.read"))throw new Error("Question bank permission is required.");
      const identity=await request<{data:{id:string}}>("/api/v1/auth/me",s);s.actor=identity.data.id;await load(s);
    }catch(e){await revoke(t.token);throw e}
    setSession(s);setPassword("");setMfa("");setSchools([]);setChoice("");
  })}
  async function mutate(path:string,payload:unknown,reset:()=>void){if(!session)return;const s=session;await run(async()=>{
    const fingerprint=path+JSON.stringify(payload);let key=keys.get(fingerprint);if(!key){key=crypto.randomUUID();setKeys(current=>new Map(current).set(fingerprint,key!))}
    await request(base+path,s,payload,key);setKeys(current=>{const next=new Map(current);next.delete(fingerprint);return next});reset();setNotice("Saved successfully.");
    try{await load(s,items.meta.page,blueprints.meta.page,assemblies.meta.page,quizzes.meta.page)}catch{setError("Saved, but refresh failed. Use Refresh.")}
  })}
  async function transition(item:Item,status:string){await mutate("/items/"+item.id+"/transitions",{status},()=>setReview(null))}
  function pager<T>(p:Page<T>,change:(page:number)=>void){return <div className="mt-3 flex items-center gap-3 text-sm"><button disabled={busy||p.meta.page<=1} onClick={()=>change(p.meta.page-1)}>Previous</button><span>Page {p.meta.page} · {p.meta.total} records</span><button disabled={busy||p.meta.page*p.meta.per_page>=p.meta.total} onClick={()=>change(p.meta.page+1)}>Next</button></div>}
  return <main className="min-h-screen bg-[#f5f7fa] text-slate-900"><header className="border-b bg-white px-6 py-4 flex justify-between"><Link href="/" className="font-bold text-blue-800">REKTRS School ERP</Link>{session&&<button disabled={busy} onClick={()=>void run(async()=>{await revoke(session.token);setSession(null);setItems(emptyPage());setBlueprints(emptyPage());setAssemblies(emptyPage());setQuizzes(emptyPage());setReview(null);setAnalysis(null);setDraft(blank);setTitle("");setQuotas({easy:1,medium:0,hard:0});setQuiz("");setBlueprint("");setKeys(new Map());setEmail("")})}>Sign out</button>}</header>
  <div className="mx-auto max-w-7xl p-5 space-y-5"><div className="text-sm text-slate-500">Learning / Assessments / Question Bank</div><h1 className="text-2xl font-bold">Question Bank</h1>
  {error&&<p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-red-800">{error}</p>}{notice&&<p role="status" className="bg-green-50 p-3">{notice}</p>}{busy&&<p role="status">Processing…</p>}
  {!session?<section className={panel+" max-w-md"}><h2 className="font-semibold mb-4">School sign-in</h2><form onSubmit={schools.length?enter:discover} className="space-y-3">
    <label className="block">Email<input className={field} type="email" autoComplete="username" required disabled={busy||!!schools.length} value={email} onChange={e=>setEmail(e.target.value)}/></label>
    <label className="block">Password<input className={field} type="password" autoComplete="current-password" required disabled={busy||!!schools.length} value={password} onChange={e=>setPassword(e.target.value)}/></label>
    {!!schools.length&&<><label className="block">School and campus<select className={field} required value={choice} onChange={e=>setChoice(e.target.value)}><option value="">Select school</option>{choices.map(c=><option key={c.key} value={c.key}>{c.s.tenant.name} / {c.i.name} / {c.c.name}</option>)}</select></label><label className="block">Authenticator code (if required)<input className={field} value={mfa} inputMode="numeric" autoComplete="one-time-code" onChange={e=>setMfa(e.target.value)}/></label><button type="button" disabled={busy} onClick={()=>{setSchools([]);setChoice("");setPassword("");setMfa("")}}>Change account</button></>}
    <button className={button} disabled={busy}>{schools.length?"Sign in":"Find school"}</button></form></section>:<>
    <div className="flex items-center justify-between"><p>{session.name} · {session.abilities.find(a=>a.startsWith("role:"))?.slice(5)}</p><button className={button} disabled={busy} onClick={()=>void run(()=>load(session))}>Refresh</button></div>
    {permitted(session,"question_bank.author")&&<section className={panel}><h2 className="font-semibold mb-4">Author question</h2><form className="space-y-3" onSubmit={e=>{e.preventDefault();void mutate("/items",draft,()=>setDraft(blank))}}><fieldset disabled={busy} className="space-y-3"><label className="block">Title<input required maxLength={180} className={field} value={draft.title} onChange={e=>setDraft({...draft,title:e.target.value})}/></label><label className="block">Question<textarea required maxLength={10000} className={field} value={draft.prompt} onChange={e=>setDraft({...draft,prompt:e.target.value})}/></label><label className="block">Difficulty<select className={field} value={draft.difficulty} onChange={e=>setDraft({...draft,difficulty:e.target.value})}><option>easy</option><option>medium</option><option>hard</option></select></label>
    {draft.options.map((v,i)=><label key={i} className="flex gap-2 items-center"><input type="radio" name="correct" aria-label={"Correct option "+(i+1)} checked={draft.correct_index===i} onChange={()=>setDraft({...draft,correct_index:i})}/><span>Option {i+1}</span><input required maxLength={1000} className={field} value={v} onChange={e=>setDraft({...draft,options:draft.options.map((x,j)=>j===i?e.target.value:x)})}/></label>)}<button type="button" disabled={draft.options.length>=8} onClick={()=>setDraft({...draft,options:[...draft.options,""]})}>Add option</button> <button type="button" disabled={draft.options.length<=2} onClick={()=>setDraft({...draft,options:draft.options.slice(0,-1),correct_index:Math.min(draft.correct_index,draft.options.length-2)})}>Remove last</button><div><button className={button}>Save draft</button></div></fieldset></form></section>}
    <section className={panel}><h2 className="font-semibold mb-4">Questions</h2>{!items.data.length?<p>No questions yet.</p>:<div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead><tr><th>Title / question</th><th>Difficulty</th><th>Status</th><th>Actions</th></tr></thead><tbody>{items.data.map(i=><tr className="border-t" key={i.id}><td className="py-3"><strong>{i.title}</strong><p>{i.prompt}</p><ol className="list-decimal pl-5">{i.options.map((v,n)=><li key={n}>{v}</li>)}</ol></td><td>{i.difficulty}</td><td>{i.status}</td><td>{i.status==="draft"&&permitted(session,"question_bank.author")&&<button disabled={busy} onClick={()=>void transition(i,"in_review")}>Submit for review</button>}{i.status==="in_review"&&i.created_by!==session.actor&&permitted(session,"question_bank.review")&&<button disabled={busy} onClick={()=>void run(async()=>{const r=await request<{data:{correct_index:number}}>(base+"/items/"+i.id+"/review",session);setReview({item:i,correct:r.data.correct_index})})}>Review answer</button>}{i.status==="approved"&&permitted(session,"question_bank.review")&&<button disabled={busy} onClick={()=>void transition(i,"retired")}>Retire</button>}</td></tr>)}</tbody></table></div>}{pager(items,p=>void run(()=>load(session,p,blueprints.meta.page,assemblies.meta.page,quizzes.meta.page)))}
    {review&&<div className="mt-4 border p-4"><h3 className="font-semibold">Review: {review.item.title}</h3><p>Answer: {review.item.options[review.correct]}</p><button className={button} disabled={busy} onClick={()=>void transition(review.item,"approved")}>Approve question</button> <button disabled={busy} onClick={()=>setReview(null)}>Close</button></div>}</section>
    <section className={panel}><h2 className="font-semibold mb-4">Blueprints</h2>{permitted(session,"question_bank.author")&&<form className="grid gap-3 sm:grid-cols-5" onSubmit={e=>{e.preventDefault();void mutate("/blueprints",{title,quotas},()=>{setTitle("");setQuotas({easy:1,medium:0,hard:0})})}}><label>Title<input required maxLength={180} className={field} value={title} onChange={e=>setTitle(e.target.value)}/></label>{(["easy","medium","hard"] as const).map(k=><label key={k}>{k}<input required type="number" min={0} max={100} className={field} value={quotas[k]} onChange={e=>setQuotas({...quotas,[k]:Number(e.target.value)})}/></label>)}<button className={button} disabled={busy}>Create blueprint</button></form>}{blueprints.data.length?blueprints.data.map(b=><p className="border-b py-2" key={b.id}>{b.title} — Easy {b.quotas.easy}, Medium {b.quotas.medium}, Hard {b.quotas.hard}</p>):<p>No blueprints yet.</p>}{pager(blueprints,p=>void run(()=>load(session,items.meta.page,p,assemblies.meta.page,quizzes.meta.page)))}</section>
    {permitted(session,"question_bank.assemble")&&<section className={panel}><h2 className="font-semibold mb-4">Assemble quiz</h2><form className="space-y-3" onSubmit={e=>{e.preventDefault();void mutate("/assemblies",{blueprint_id:blueprint,quiz_id:quiz},()=>{setBlueprint("");setQuiz("")})}}><label className="block">Blueprint<select required className={field} value={blueprint} onChange={e=>setBlueprint(e.target.value)}><option value="">Select blueprint</option>{blueprints.data.map(b=><option key={b.id} value={b.id}>{b.title}</option>)}</select></label><label className="block">Draft quiz<select required className={field} value={quiz} onChange={e=>setQuiz(e.target.value)}><option value="">Select draft quiz</option>{quizzes.data.map(q=><option key={q.id} value={q.id}>{q.course_title} / {q.title}</option>)}</select></label>{!quizzes.data.length&&<p>No unassembled draft quizzes available.</p>}<button className={button} disabled={busy||!blueprint||!quiz}>Assemble approved questions</button></form>{pager(quizzes,p=>void run(()=>load(session,items.meta.page,blueprints.meta.page,assemblies.meta.page,p)))}</section>}
    <section className={panel}><h2 className="font-semibold mb-4">Assemblies and item analysis</h2>{!assemblies.data.length&&<p>No assemblies yet.</p>}{assemblies.data.map(a=><div key={a.id} className="flex justify-between border-b py-3"><span>{blueprints.data.find(b=>b.id===a.blueprint_id)?.title??"Blueprint assembly"} · {a.item_ids.length} questions</span>{permitted(session,"question_bank.analysis.read")&&<button disabled={busy} onClick={()=>void run(async()=>{const r=await request<{data:Analysis[]}>(base+"/assemblies/"+a.id+"/analysis",session);setAnalysis({id:a.id,rows:r.data})})}>Item analysis</button>}</div>)}{pager(assemblies,p=>void run(()=>load(session,items.meta.page,blueprints.meta.page,p,quizzes.meta.page)))}
    {analysis&&<div className="overflow-x-auto mt-4"><h3 className="font-semibold">Verified scoring evidence</h3><table className="w-full text-sm text-left"><thead><tr><th>Item</th><th>Observed</th><th>Correct</th><th>Facility</th><th>Unverified</th><th>Option counts</th></tr></thead><tbody>{analysis.rows.map((r,i)=><tr key={r.item_id} className="border-t"><td>{items.data.find(x=>x.id===r.item_id)?.title??"Item "+(i+1)}</td><td>{r.observed_count}</td><td>{r.correct_count}</td><td>{r.facility_basis_points===null?"No evidence":(r.facility_basis_points/100).toFixed(2)+"%"}</td><td>{r.unverified_count}</td><td>{r.option_counts.map(o=>"Option "+(o.selected_index+1)+": "+o.count).join(" · ")}; unavailable {r.selection_unavailable_count}</td></tr>)}</tbody></table></div>}</section>
  </>}</div></main>
}
