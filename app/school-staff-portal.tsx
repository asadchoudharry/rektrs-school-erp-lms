"use client";
import { useEffect, useState } from "react";
import { watchPortalSessionExpiry } from "./portal-session-expiry.mjs";
import type { StaffSelfServiceDocument } from "../packages/api-contracts/generated/typescript/operations-client";
import type { SchoolSession } from "./school-session";
type Data = StaffSelfServiceDocument["data"]["attributes"];
export default function SchoolStaffPortal({session}:{session:SchoolSession}) {
 type Result = { session: SchoolSession; revision: number; data: Data | null };
 const [result,setResult]=useState<Result|null>(null);
 const [expired,setExpired]=useState<SchoolSession|null>(null);
 const [revision,setRevision]=useState(0);
 useEffect(()=>{
  let active=true;
  const deadline=Date.parse(session.expiresAt);
  const stopExpiry=watchPortalSessionExpiry(deadline,()=>{
   setExpired(session);
   setResult(null);
  });
  if(Number.isFinite(deadline)&&Date.now()<deadline){
   session.clients.operations.getStaffSelfService().then(r=>{
    if(active&&Date.now()<deadline)setResult({session,revision,data:r.data.type==="staff_self_service"?r.data.attributes:null});
   }).catch(()=>{if(active&&Date.now()<deadline)setResult({session,revision,data:null})});
  }
  return()=>{active=false;stopExpiry()};
 },[session,revision]);
 if(expired===session||!Number.isFinite(Date.parse(session.expiresAt)))return <section className="school-route-error" role="alert">Session expired. Sign in again.</section>;
 const current=result?.session===session&&result.revision===revision?result:null;
 const refresh=()=>{setResult(null);setRevision(v=>v+1)};
 if(!current)return <section className="school-loading-card" role="status">Loading your staff information…</section>;
 const data=current.data;
 if(!data)return <section className="school-route-error" role="alert"><strong>Staff profile unavailable</strong><span>No active employee profile is linked to this account.</span><button onClick={refresh}>Retry</button></section>;
 const money=(n:number,c:string)=>new Intl.NumberFormat(undefined,{style:"currency",currency:c}).format(n/100);
 return <div className="school-module-stack">
 <section className="school-live-banner"><div><strong>Staff self-service</strong><span>{data.profile.display_name} · {data.profile.employee_number}</span></div><button onClick={refresh}>Refresh</button></section>
 <section className="school-module-metrics">{[["Department",data.profile.department_code],["Designation",data.profile.designation_code],["Employment",data.profile.employment_type],["Status",data.profile.status]].map(([k,v])=><article key={k}><small>{k}</small><strong>{v}</strong><span>Personal record</span></article>)}</section>
 {([{title:"My attendance",empty:"No attendance records",heads:["Date","Status","Late minutes"],rows:data.attendance.map(x=>[x.attendance_on,x.status,String(x.late_minutes)])},{title:"My leave",empty:"No leave requests",heads:["Type","Dates","Minutes","Status"],rows:data.leave_requests.map(x=>[x.leave_type,x.starts_on+" – "+x.ends_on,String(x.requested_minutes),x.status])},{title:"My benefits",empty:"No benefit enrollments",heads:["Benefit","Effective","Employer","Employee","Status"],rows:data.benefits.map(x=>[x.benefit_code,x.starts_on,money(x.employer_minor,x.currency),money(x.employee_minor,x.currency),x.status])},{title:"Approved payslips",empty:"No approved payslips",heads:["Period","Gross","Deductions","Net"],rows:data.payslips.map(x=>[x.period_key,money(x.gross_minor,x.currency),money(x.deduction_minor,x.currency),money(x.net_minor,x.currency)])}]).map(section=><section className="school-data-card" key={section.title}><header><div><h3>{section.title}</h3></div></header>{!section.rows.length?<p role="status">{section.empty}</p>:<div className="school-table-wrap"><table className="school-data-table"><thead><tr>{section.heads.map(h=><th key={h}>{h}</th>)}</tr></thead><tbody>{section.rows.map((row,i)=><tr key={i}>{row.map((v,j)=><td key={j}>{v}</td>)}</tr>)}</tbody></table></div>}</section>)}
 </div>;
}