"use client";

import { useCallback, useEffect, useState } from "react";
import type { FormEvent } from "react";
import type { AcademicStructureDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import type { OfferingRow, SubjectInput, SubjectRow } from "../packages/api-contracts/generated/typescript/academic-operations-client";
import type { SchoolSession } from "./school-session";
import { academicError, schoolAcademicPermission } from "./school-academic-runtime";

type Structure = AcademicStructureDocument["data"]["attributes"];
const initialSubject: SubjectInput = { code: "", name: "", subject_type: "theory", status: "active" };

export default function SubjectOfferingPanel({ session, structure, mode, onSaved }: {
  session: SchoolSession; structure?: Structure; mode: "subjects" | "exam"; onSaved: () => Promise<void>;
}) {
  const client = session.clients.academic;
  const [subjects, setSubjects] = useState<SubjectRow[]>([]);
  const [offerings, setOfferings] = useState<OfferingRow[]>([]);
  const [draft, setDraft] = useState(initialSubject);
  const [subjectId, setSubjectId] = useState("");
  const [sectionId, setSectionId] = useState("");
  const [selectedOfferings, setSelectedOfferings] = useState<string[]>([]);
  const [examName, setExamName] = useState("");
  const [examCode, setExamCode] = useState("");
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const [maximum, setMaximum] = useState("100");
  const [pass, setPass] = useState("40");
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const readable = schoolAcademicPermission(session, "academics.structure.read");
  const writable = schoolAcademicPermission(session, mode === "exam" ? "exams.setup.manage" : "academics.sessions.manage");
  const sessionId = session.academicSessionId;
  const reload = useCallback(async () => {
    if (!readable || !sessionId) return;
    setLoading(true); setError("");
    try {
      const subjectRows: SubjectRow[] = [];
      const offeringRows: OfferingRow[] = [];
      if (mode === "subjects") {
        for (let page = 1; ; page++) {
          const result = await client.getSubjects(page);
          subjectRows.push(...result.data);
          if (page >= result.meta.last_page) break;
        }
      }
      for (let page = 1; ; page++) {
        const result = await client.getSubjectOfferings(sessionId, page);
        offeringRows.push(...result.data);
        if (page >= result.meta.last_page) break;
      }
      setSubjects(subjectRows); setOfferings(offeringRows);
    } catch (cause) {
      setSubjects([]); setOfferings([]);
      setError(academicError(cause, "Unable to load subject offerings."));
    } finally { setLoading(false); }
  }, [client, mode, readable, sessionId]);
  useEffect(() => { void reload(); }, [reload]);
  const sections = structure?.programs.flatMap(p => p.classes.flatMap(c => c.sections.filter(s => s.campus_id === session.campusId).map(s => ({ id: s.id, label: c.name + " · " + s.name })))) ?? [];
  async function save(event: FormEvent, kind: "subject" | "offering" | "exam") {
    event.preventDefault();
    if (busy || loading || !writable || !sessionId) return;
    setBusy(true); setError(""); setNotice("");
    try {
      if (kind === "subject") { await client.createSubject(draft); setDraft(initialSubject); }
      else if (kind === "offering") {
        if (!sections.some(s => s.id === sectionId) || !subjects.some(s => s.id === subjectId && s.attributes.status === "active")) return;
        await client.createSubjectOffering({ academic_session_id: sessionId, academic_section_id: sectionId, subject_id: subjectId });
        setSubjectId(""); setSectionId("");
      } else {
        if (selectedOfferings.length === 0) return;
        await client.createExamSetup({ name: examName, code: examCode, exam_type: "term", starts_on: start, ends_on: end, assessments: selectedOfferings.map(id => { const row = offerings.find(item => item.id === id); if (!row) throw new Error("Invalid offering selection."); return { academic_section_id: row.attributes.academic_section_id, subject_offering_id: row.id, title: row.attributes.subject.attributes.name, maximum_marks: maximum, pass_marks: pass }; }) });
        setExamName(""); setExamCode(""); setSelectedOfferings([]);
      }
      setNotice("Saved successfully."); await reload(); await onSaved();
    } catch (cause) { setError(academicError(cause, "Unable to save. Review the selected values.")); }
    finally { setBusy(false); }
  }
  if (!readable) return null;
  return <section className="school-academic-card">
    <header className="school-academic-card-head"><div><small>ACADEMIC SETUP</small><h3>{mode === "subjects" ? "Subjects & class offerings" : "Create examination"}</h3></div><button type="button" disabled={loading || busy} onClick={() => void reload()}>Refresh</button></header>
    {error && <p role="alert">{error}</p>}{notice && <p role="status">{notice}</p>}{loading && <p role="status">Loading…</p>}
    {!sessionId && <p>Select an academic session first.</p>}
    {mode === "subjects" && <>
      <div className="school-academic-table-wrap"><table><thead><tr><th>Code</th><th>Name</th><th>Type</th><th>Status</th></tr></thead><tbody>{subjects.map(s => <tr key={s.id}><td>{s.attributes.code}</td><td>{s.attributes.name}</td><td>{s.attributes.subject_type}</td><td>{s.attributes.status}</td></tr>)}</tbody></table>{!loading && !subjects.length && <p>No subjects yet.</p>}</div>
      {writable && <form className="school-academic-form" onSubmit={e => void save(e, "subject")}><label>Code<input required maxLength={40} value={draft.code} onChange={e => setDraft({...draft, code:e.target.value})}/></label><label>Name<input required maxLength={140} value={draft.name} onChange={e => setDraft({...draft,name:e.target.value})}/></label><label>Type<select value={draft.subject_type} onChange={e => setDraft({...draft,subject_type:e.target.value as SubjectInput["subject_type"]})}><option value="theory">Theory</option><option value="practical">Practical</option></select></label><button disabled={busy || loading || !sessionId}>Create subject</button></form>}
      <div className="school-academic-table-wrap"><table><thead><tr><th>Section</th><th>Subject</th><th>Status</th><th>Actions</th></tr></thead><tbody>{offerings.map(o => <tr key={o.id}><td>{sections.find(s => s.id === o.attributes.academic_section_id)?.label ?? "Section"}</td><td>{o.attributes.subject.attributes.name}</td><td>{o.attributes.status}</td><td>{writable && <><button type="button" disabled={busy} onClick={async()=>{setBusy(true);try{await client.updateSubjectOffering(o.id,{status:o.attributes.status==="active"?"inactive":"active"});await reload();}catch(cause){setError(academicError(cause,"Unable to update offering."));}finally{setBusy(false);}}}>Toggle status</button><button type="button" disabled={busy} onClick={async()=>{setBusy(true);try{await client.deleteSubjectOffering(o.id);await reload();}catch(cause){setError(academicError(cause,"Unable to delete offering."));}finally{setBusy(false);}}}>Delete</button></>}</td></tr>)}</tbody></table>{!loading && !offerings.length && <p>No offerings yet.</p>}</div>
      {writable && <form className="school-academic-form" onSubmit={e => void save(e,"offering")}><label>Section<select required value={sectionId} onChange={e => setSectionId(e.target.value)}><option value="">Select section</option>{sections.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}</select></label><label>Subject<select required value={subjectId} onChange={e => setSubjectId(e.target.value)}><option value="">Select subject</option>{subjects.filter(s => s.attributes.status === "active").map(s => <option key={s.id} value={s.id}>{s.attributes.name} · {s.attributes.code}</option>)}</select></label><button disabled={busy || loading || !sectionId || !subjectId}>Create offering</button></form>}
    </>}
    {mode === "exam" && writable && <form className="school-academic-form" onSubmit={e => void save(e,"exam")}><label>Exam name<input required value={examName} onChange={e => setExamName(e.target.value)}/></label><label>Exam code<input required value={examCode} onChange={e => setExamCode(e.target.value)}/></label><label>Start<input required type="date" value={start} onChange={e => setStart(e.target.value)}/></label><label>End<input required type="date" min={start} value={end} onChange={e => setEnd(e.target.value)}/></label><label className="wide">Subject offerings<select multiple required value={selectedOfferings} onChange={e => setSelectedOfferings(Array.from(e.target.selectedOptions, option => option.value))}>{offerings.filter(o => o.attributes.status === "active").map(o => <option key={o.id} value={o.id}>{o.attributes.subject.attributes.name} · {o.attributes.academic_section_id}</option>)}</select></label><label>Maximum marks<input required type="number" min="1" step="0.01" value={maximum} onChange={e => setMaximum(e.target.value)}/></label><label>Pass marks<input required type="number" min="0" max={maximum} step="0.01" value={pass} onChange={e => setPass(e.target.value)}/></label><button disabled={busy || loading || selectedOfferings.length===0 || Number(pass)>Number(maximum)}>Create exam</button></form>}
  </section>;
}
