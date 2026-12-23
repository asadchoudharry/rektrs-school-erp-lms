import { Link } from "@inertiajs/react";
import { useRef, useState, type FormEvent } from "react";
import * as Dialog from "@radix-ui/react-dialog";

type Row = { id: string; [key: string]: string | number | null };
type Page = { data: Row[]; meta: { page: number; per_page: number; total: number } };
type School = { tenant: { id: string; name: string }; membership: { access_state: string }; institutions: { id: string; name: string; campuses: { id: string; name: string; academic_sessions: { id: string; is_current: boolean }[] }[] }[] };
type Session = { token: string; abilities: string[]; scope: Record<string,string>; name: string };
type Field = { key: string; label: string; source?: string; options?: string[]; type?: string; optional?: boolean };
const name: Field = {key:"name",label:"Name"};
const sport: Field = {key:"sport_id",label:"Sport",source:"sports"};
const team: Field = {key:"team_id",label:"Team",source:"teams"};
const venue: Field = {key:"venue_id",label:"Venue",source:"venues",optional:true};
const event: Field = {key:"sporting_event_id",label:"Event",source:"sporting-events"};
const competition: Field = {key:"competition_id",label:"Competition",source:"competitions"};
const student: Field = {key:"student_id",label:"Student",source:"selection/students"};
const employee: Field = {key:"employee_id",label:"Coach",source:"selection/employees"};
const role: Field = {key:"role",label:"Role",options:["head","assistant"]};
const year: Field = {key:"year",label:"Year",type:"number"};
const medal: Field = {key:"medal",label:"Medal",options:["gold","silver","trophy"]};
const times: Field[] = [{key:"starts_at",label:"Starts at",type:"datetime-local"},{key:"ends_at",label:"Ends at",type:"datetime-local"}];
const registers: Record<string,{label:string;fields:Field[];filters:Field[]}> = {
 sports:{label:"Sports",fields:[name],filters:[name]},
 teams:{label:"Teams",fields:[name,sport],filters:[name,sport]},
 "team-memberships":{label:"Assign students",fields:[team,student],filters:[team,student]},
 "team-coaches":{label:"Assign coaches",fields:[team,employee,role],filters:[team,employee,role]},
 "sporting-events":{label:"Sporting events",fields:[name,sport,...times,venue],filters:[name,sport,venue]},
 competitions:{label:"Competitions",fields:[name,event,team],filters:[name,sport,team,event]},
 "practice-schedules":{label:"Practice schedule",fields:[team,...times,venue],filters:[sport,team,venue]},
 achievements:{label:"Achievements",fields:[name,competition,year,medal],filters:[name,sport,competition,year,medal]},
 venues:{label:"Venues",fields:[name],filters:[name]},
};
const base="/api/v1/sports/";
const field="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500";
const primary="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50";
const secondary="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm disabled:opacity-50";
const panel="rounded-lg border border-slate-200 bg-white p-5";
const empty=():Page=>({data:[],meta:{page:1,per_page:25,total:0}});
const allowed=(s:Session,ability:string)=>s.abilities.includes("permission:*")||s.abilities.includes("permission:sports.registers."+ability);
async function request<T>(path:string,s?:Session,method="GET",body?:unknown,key?:string):Promise<T>{
 const res=await fetch(path,{method,cache:"no-store",credentials:"omit",headers:{accept:"application/json",...(s?{...s.scope,authorization:"Bearer "+s.token}:{}),...(body!==undefined?{"content-type":"application/json"}:{}),...(key?{"Idempotency-Key":key}:{})},...(body!==undefined?{body:JSON.stringify(body)}:{})});
 const result=await res.json().catch(()=>null);
 if(!res.ok)throw new Error(res.status===422?Object.values(result?.errors??{}).flat().join(" ")||"Check the submitted values.":res.status===409?(result?.message||"Record changed or has dependencies. Refresh and review."):res.status===403||res.status===401?"Access denied. Check your school role.":res.status===404?"Record is no longer available.": "Request failed. Retry safely.");
 return result as T;
}
function dateValue(v:string){return new Date(v).toISOString().replace(/\.\d{3}Z$/,"+00:00")}
function display(r:Row,f:Field,labels:Record<string,string>){const v=r[f.key];return v===null||v===undefined?"—":f.source?labels[String(v)]??String(v):f.type==="datetime-local"?new Date(String(v)).toLocaleString():String(v)}
function Picker({f,value,onChange,session,disabled}:{f:Field;value:string;onChange:(v:string)=>void;session:Session;disabled:boolean}){
 const [q,setQ]=useState(""),[data,setData]=useState<Page>(empty),[error,setError]=useState(""),[busy,setBusy]=useState(false);
 const lock=useRef(false);
 async function load(p=1){if(lock.current)return;lock.current=true;setBusy(true);setError("");try{const params=new URLSearchParams({page:String(p),per_page:"25"});if(q.trim()&&(f.source?.startsWith("selection/")||["sports","teams","sporting-events","competitions","venues"].includes(f.source??"")))params.set(f.source?.startsWith("selection/")?"q":"name",q.trim());setData(await request<Page>(base+f.source+"?"+params,session));}catch(e){setError(e instanceof Error?e.message:"Lookup failed")}finally{lock.current=false;setBusy(false)}}
 return <div className="space-y-1"><label className="block text-sm font-medium">{f.label}<select className={field} disabled={disabled||busy} value={value} onChange={e=>onChange(e.target.value)} required={!f.optional}><option value="">Select {f.label.toLowerCase()}</option>{value&&!data.data.some(r=>r.id===value)&&<option value={value}>Selected record</option>}{data.data.map(r=><option key={r.id} value={r.id}>{String(r.name??r.display_name??r.id)}{r.class?" — "+r.class:r.role?" — "+r.role:""}</option>)}</select></label><div className="flex gap-2"><input aria-label={"Search "+f.label} className={field} value={q} onChange={e=>setQ(e.target.value)} disabled={disabled||busy}/><button type="button" className={secondary} disabled={disabled||busy} onClick={()=>void load()}>Find</button></div><div className="flex gap-2 text-xs"><button type="button" disabled={disabled||busy||data.meta.page<=1} onClick={()=>void load(data.meta.page-1)}>Previous</button><span>{busy?"Loading…":data.meta.total+" options"}</span><button type="button" disabled={disabled||busy||data.meta.page*data.meta.per_page>=data.meta.total} onClick={()=>void load(data.meta.page+1)}>Next</button></div>{error&&<p role="alert">{error}</p>}</div>
}
function InputField({f,value,onChange,session,disabled,filter=false}:{f:Field;value:string;onChange:(v:string)=>void;session:Session;disabled:boolean;filter?:boolean}){
 if(f.source)return <Picker f={{...f,optional:filter||f.optional}} value={value} onChange={onChange} session={session} disabled={disabled}/>;
 return <label className="block text-sm font-medium">{f.label}{f.options?<select className={field} value={value} onChange={e=>onChange(e.target.value)} required={!filter&&!f.optional} disabled={disabled}><option value="">Select</option>{f.options.map(o=><option key={o}>{o}</option>)}</select>:<input className={field} value={value} onChange={e=>onChange(e.target.value)} type={f.type??"text"} maxLength={120} min={f.type==="number"?1900:undefined} max={f.type==="number"?2100:undefined} required={!filter&&!f.optional} disabled={disabled}/>}</label>
}
export default function Sports(){
 const [email,setEmail]=useState(""),[password,setPassword]=useState(""),[mfa,setMfa]=useState(""),[schools,setSchools]=useState<School[]>([]),[choice,setChoice]=useState("");
 const [session,setSession]=useState<Session|null>(null),[register,setRegister]=useState("sports"),[page,setPage]=useState<Page>(empty),[filters,setFilters]=useState<Record<string,string>>({}),[applied,setApplied]=useState<Record<string,string>>({});
 const [totals,setTotals]=useState<Record<string,number>>({}),[labels,setLabels]=useState<Record<string,string>>({}),[draft,setDraft]=useState<Record<string,string>>({}),[modal,setModal]=useState<{mode:"create"|"edit"|"delete";row?:Row}|null>(null),[busy,setBusy]=useState(false),[error,setError]=useState(""),[notice,setNotice]=useState("");
 const lock=useRef(false),keys=useRef(new Map<string,string>());
 const choices=schools.flatMap(s=>s.institutions.flatMap(i=>i.campuses.map(c=>({key:[s.tenant.id,i.id,c.id].join("|"),s,i,c}))));
 const config=registers[register];
 async function run(fn:()=>Promise<void>){if(lock.current)return;lock.current=true;setBusy(true);setError("");setNotice("");try{await fn()}catch(e){setError(e instanceof Error?e.message:"Request failed.")}finally{lock.current=false;setBusy(false)}}
 async function load(s:Session,r:string,p=1,f:Record<string,string>={}){
 const params=new URLSearchParams({page:String(p),per_page:"25"});Object.entries(f).forEach(([k,v])=>{if(v.trim())params.set(k,v.trim())});
 const result=await request<Page>(base+r+"?"+params,s);setPage(result);
 const refs=registers[r].fields.filter(x=>x.source&&!x.source.startsWith("selection/"));
 const pairs=await Promise.all(result.data.flatMap(row=>refs.filter(x=>row[x.key]).map(async x=>{const id=String(row[x.key]);try{const ref=await request<{data:Row}>(base+x.source+"/"+id,s);return [id,String(ref.data.name??id)] as const}catch{return [id,id] as const}})));
 setLabels(Object.fromEntries(pairs));
 }
 async function dashboard(s:Session){const counts=await Promise.all(Object.keys(registers).map(async r=>[r,(await request<Page>(base+r+"?per_page=1",s)).meta.total] as const));setTotals(Object.fromEntries(counts))}
 async function revoke(s:Session){await request("/api/v1/auth/token",s,"DELETE").catch(()=>undefined)}
 async function signIn(e:FormEvent){e.preventDefault();await run(async()=>{
 if(!schools.length){const r=await request<{data:{attributes:{contexts:School[]}}}>("/api/v1/auth/school-contexts",undefined,"POST",{email,password});const ready=r.data.attributes.contexts.filter(s=>s.membership.access_state==="ready");if(!ready.length)throw new Error("No active school access.");setSchools(ready);const all=ready.flatMap(s=>s.institutions.flatMap(i=>i.campuses.map(c=>[s.tenant.id,i.id,c.id].join("|"))));setChoice(all.length===1?all[0]:"");return}
 const c=choices.find(x=>x.key===choice);if(!c)throw new Error("Choose a school and campus.");const current=c.c.academic_sessions.find(x=>x.is_current)??c.c.academic_sessions[0];
 const r=await request<{data:{attributes:{token:string;tenant_id:string;abilities:string[]}}}>("/api/v1/auth/tokens",undefined,"POST",{email,password,tenant_id:c.s.tenant.id,device_name:"sports-web",...(mfa?{mfa_code:mfa}:{})});
 const t=r.data.attributes;const s:Session={token:t.token,abilities:t.abilities,name:c.s.tenant.name,scope:{"X-Tenant-ID":c.s.tenant.id,"X-Institution-ID":c.i.id,"X-Campus-ID":c.c.id,...(current?{"X-Academic-Session-ID":current.id}:{})}};
 try{if(t.tenant_id!==c.s.tenant.id||!t.abilities.includes("tenant:access")||!allowed(s,"read"))throw new Error("Sports read permission is required.");await load(s,"sports");await dashboard(s)}catch(e){await revoke(s);throw e}setSession(s);setPassword("");setMfa("");setSchools([]);setChoice("");
 })}
 function switchRegister(r:string){if(!session)return;void run(async()=>{await load(session,r);setRegister(r);setFilters({});setApplied({});setModal(null)})}
 function open(mode:"create"|"edit"|"delete",row?:Row){setDraft(mode==="edit"?{name:String(row?.name??"")}:{});setModal({mode,row});setError("")}
 async function save(e:FormEvent){e.preventDefault();if(!session||!modal)return;const s=session,m=modal;await run(async()=>{
 const payload:Record<string,string|number>={};if(m.mode==="create"){for(const f of config.fields){const v=draft[f.key];if(v)payload[f.key]=f.type==="datetime-local"?dateValue(v):v}}else{if(register==="sports")payload.version=Number(m.row?.version);if(m.mode==="edit")payload.name=draft.name}
 const method=m.mode==="create"?"POST":m.mode==="edit"?"PATCH":"DELETE";const path=base+register+(m.row?"/"+m.row.id:"");const fingerprint=method+path+JSON.stringify(payload);let key=keys.current.get(fingerprint);if(!key){key=crypto.randomUUID();keys.current.set(fingerprint,key)}await request(path,s,method,payload,key);keys.current.delete(fingerprint);setModal(null);setDraft({});setNotice(m.mode==="delete"?"Record deleted.":"Record saved.");try{await load(s,register,1,applied);await dashboard(s)}catch{setError("Saved, but refresh failed. Use Refresh.")}
 })}
 return <main className="min-h-screen bg-slate-50 text-slate-900"><header className="flex justify-between border-b bg-white px-6 py-4"><Link href="/" className="font-bold text-blue-800">REKTRS School ERP</Link>{session&&<button className={secondary} disabled={busy} onClick={()=>void run(async()=>{await revoke(session);setSession(null);setPage(empty());setRegister("sports");setFilters({});setApplied({});setTotals({});setLabels({});setModal(null);setDraft({});keys.current.clear();setEmail("")})}>Sign out</button>}</header><div className="mx-auto max-w-7xl space-y-5 p-5"><p className="text-sm text-slate-500">School / Activities / Sports</p><h1 className="text-2xl font-bold">Sports Management</h1>{error&&<p role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-red-800">{error}</p>}{notice&&<p role="status" className="rounded bg-green-50 p-3">{notice}</p>}{busy&&<p role="status">Loading…</p>}
 {!session?<section className={panel+" max-w-md"}><h2 className="font-semibold">School sign-in</h2><form onSubmit={signIn} className="space-y-3"><label>Email<input className={field} type="email" required autoComplete="username" value={email} disabled={busy||!!schools.length} onChange={e=>setEmail(e.target.value)}/></label><label>Password<input className={field} type="password" required autoComplete="current-password" value={password} disabled={busy||!!schools.length} onChange={e=>setPassword(e.target.value)}/></label>{!!schools.length&&<><label>School and campus<select className={field} required value={choice} onChange={e=>setChoice(e.target.value)}><option value="">Select school</option>{choices.map(c=><option key={c.key} value={c.key}>{c.s.tenant.name} / {c.i.name} / {c.c.name}</option>)}</select></label><label>Authenticator code<input className={field} value={mfa} autoComplete="one-time-code" onChange={e=>setMfa(e.target.value)}/></label><button type="button" className={secondary} disabled={busy} onClick={()=>{setSchools([]);setPassword("");setMfa("");setChoice("")}}>Change account</button></>}<button className={primary} disabled={busy}>{schools.length?"Sign in":"Find school"}</button></form></section>:<>
 <div className="flex flex-wrap justify-between gap-3"><p>{session.name} · {session.abilities.find(a=>a.startsWith("role:"))?.slice(5)}</p><button className={secondary} disabled={busy} onClick={()=>void run(async()=>{await load(session,register,page.meta.page,applied);await dashboard(session)})}>Refresh</button></div>
 <nav aria-label="Sports registers" className="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-5">{Object.entries(registers).map(([r,c])=><button key={r} type="button" aria-current={register===r?"page":undefined} disabled={busy} onClick={()=>switchRegister(r)} className={panel+" text-left "+(register===r?"ring-2 ring-blue-600":"")}><span className="block text-sm text-slate-600">{c.label}</span><strong className="text-xl">{totals[r]??"—"}</strong></button>)}</nav>
 <section className={panel}><div className="flex flex-wrap items-center justify-between gap-3"><h2 className="text-lg font-semibold">{config.label}</h2>{allowed(session,"create")&&<button className={primary} disabled={busy} onClick={()=>open("create")}>Add record</button>}</div><form key={register} className="my-4 grid gap-3 sm:grid-cols-3" onSubmit={e=>{e.preventDefault();void run(async()=>{await load(session,register,1,filters);setApplied({...filters})})}}>{config.filters.filter(f=>!f.source?.startsWith("selection/")||allowed(session,"create")).map(f=><InputField key={f.key} f={f} value={filters[f.key]??""} onChange={v=>setFilters(old=>({...old,[f.key]:v}))} session={session} disabled={busy} filter/>)}<div className="flex items-end gap-2"><button className={secondary} disabled={busy}>Apply filters</button><button type="button" className={secondary} disabled={busy} onClick={()=>void run(async()=>{await load(session,register);setFilters({});setApplied({})})}>Clear</button></div></form>
 {!page.data.length?<p className="py-10 text-center text-slate-500">{busy?"Loading records…":"No records match your filters."}</p>:<div className="overflow-x-auto"><table className="w-full text-left text-sm"><thead className="bg-slate-50"><tr>{config.fields.map(f=><th scope="col" className="p-3" key={f.key}>{f.label}</th>)}<th scope="col" className="p-3">Actions</th></tr></thead><tbody>{page.data.map(r=><tr key={r.id} className="border-b">{config.fields.map(f=><td className="p-3" key={f.key}>{display(r,f,labels)}</td>)}<td className="p-3"><div className="flex gap-2">{register==="sports"&&allowed(session,"update")&&<button className={secondary} disabled={busy} onClick={()=>open("edit",r)}>Edit</button>}{allowed(session,"delete")&&<button className={secondary+" text-red-700"} disabled={busy} onClick={()=>open("delete",r)}>Delete</button>}</div></td></tr>)}</tbody></table></div>}
 <div className="mt-4 flex items-center gap-3 text-sm"><button className={secondary} disabled={busy||page.meta.page<=1} onClick={()=>void run(()=>load(session,register,page.meta.page-1,applied))}>Previous</button><span>Page {page.meta.page} · {page.meta.total} records</span><button className={secondary} disabled={busy||page.meta.page*page.meta.per_page>=page.meta.total} onClick={()=>void run(()=>load(session,register,page.meta.page+1,applied))}>Next</button></div></section>
 <Dialog.Root open={!!modal} onOpenChange={v=>{if(!v&&!busy)setModal(null)}}><Dialog.Portal><Dialog.Overlay className="fixed inset-0 bg-black/40"/><Dialog.Content className="fixed left-1/2 top-1/2 max-h-[90vh] w-[92vw] max-w-lg -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-xl bg-white p-6 shadow-xl"><Dialog.Title className="text-xl font-semibold">{modal?.mode==="delete"?"Confirm deletion":modal?.mode==="edit"?"Edit sport":"Add "+config.label}</Dialog.Title><Dialog.Description className="my-2 text-sm text-slate-600">{modal?.mode==="delete"?"Remove this record from the active register. Active dependencies must be removed first.":"Complete the required details."}</Dialog.Description>{error&&<p role="alert" className="text-red-700">{error}</p>}<form onSubmit={save} className="space-y-3">{modal?.mode==="delete"?<p>{String(modal.row?.name??modal.row?.id??"")}</p>:(modal?.mode==="edit"?[name]:config.fields).map(f=><InputField key={f.key} f={f} value={draft[f.key]??""} onChange={v=>setDraft(old=>({...old,[f.key]:v}))} session={session} disabled={busy}/>)}<div className="flex justify-end gap-2"><Dialog.Close asChild><button type="button" className={secondary} disabled={busy}>Cancel</button></Dialog.Close><button className={modal?.mode==="delete"?"rounded bg-red-700 px-4 py-2 text-white disabled:opacity-50":primary} disabled={busy}>{modal?.mode==="delete"?"Yes, delete":"Save"}</button></div></form></Dialog.Content></Dialog.Portal></Dialog.Root>
 </>}</div></main>
}
