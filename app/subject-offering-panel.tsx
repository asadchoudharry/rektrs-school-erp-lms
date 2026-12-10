"use client";

import { useCallback, useEffect, useState } from "react";
import type { FormEvent } from "react";
import type { AcademicStructureDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import type { OfferingRow, SubjectInput, SubjectRow } from "../packages/api-contracts/generated/typescript/academic-operations-client";
import type { SchoolSession } from "./school-session";
import { academicError, schoolAcademicPermission } from "./school-academic-runtime";

type Structure = AcademicStructureDocument["data"]["attributes"];
const initialSubject: SubjectInput = { code: "", name: "", subject_type: "theory", status: "active" };
type AssessmentDraft = { title: string; maximumMarks: string; passMarks: string };
function validAssessmentDraft(draft: AssessmentDraft | undefined): boolean {
  if (!draft || !draft.title.trim() || draft.title.trim().length > 160) return false;
  const decimal = /^\d{1,6}(?:\.\d{1,2})?$/;
  return decimal.test(draft.maximumMarks) && decimal.test(draft.passMarks)
    && Number(draft.maximumMarks) > 0 && Number(draft.passMarks) <= Number(draft.maximumMarks);
}

export default function SubjectOfferingPanel({ session, structure, mode, onSaved }: {
  session: SchoolSession; structure?: Structure; mode: "subjects" | "exam"; onSaved: () => Promise<void>;
}) {
  const client = session.clients.academic;
  const [subjects, setSubjects] = useState<SubjectRow[]>([]);
  const [offerings, setOfferings] = useState<OfferingRow[]>([]);
  const [draft, setDraft] = useState(initialSubject);
  const [subjectId, setSubjectId] = useState("");
  const [sectionId, setSectionId] = useState("");
  const [offeringCredits, setOfferingCredits] = useState("");
  const [selectedOfferings, setSelectedOfferings] = useState<string[]>([]);
  const [examName, setExamName] = useState("");
  const [examCode, setExamCode] = useState("");
  const [start, setStart] = useState("");
  const [end, setEnd] = useState("");
  const [assessmentDrafts, setAssessmentDrafts] = useState<Record<string, { title: string; maximumMarks: string; passMarks: string }>>({});
  const [editing, setEditing] = useState<{ id: string; credits: string; status: "active" | "inactive" } | null>(null);
  const [deleteId, setDeleteId] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const readable = schoolAcademicPermission(session, "academics.structure.read");
  const writable = schoolAcademicPermission(session, mode === "exam" ? "exams.setup.manage" : "academics.sessions.manage");
  const sessionId = session.academicSessionId;
  const reload = useCallback(async () => {
    await Promise.resolve();
    if (!readable || !sessionId) { setSubjects([]); setOfferings([]); setLoading(false); return; }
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
  useEffect(() => {
    const timer = window.setTimeout(() => { void reload(); }, 0);
    return () => window.clearTimeout(timer);
  }, [reload]);
  const sections = structure?.programs.flatMap(p => p.classes.flatMap(c => c.sections.filter(s => s.campus_id === session.campusId).map(s => ({ id: s.id, label: c.name + " · " + s.name })))) ?? [];
  const availableSubjects = subjects.filter(subject => subject.attributes.status === "active"
    && !offerings.some(offering => offering.attributes.academic_section_id === sectionId
      && offering.attributes.subject_id === subject.id));
  const validOfferingCredits = offeringCredits.trim() === "" || /^\d{1,4}(?:\.\d{1,2})?$/.test(offeringCredits.trim());
  async function save(event: FormEvent, kind: "subject" | "offering" | "exam") {
    event.preventDefault();
    if (busy || loading || !writable || !sessionId) return;
    setBusy(true); setError(""); setNotice("");
    try {
      if (kind === "subject") { await client.createSubject(draft); setDraft(initialSubject); }
      else if (kind === "offering") {
        if (!sections.some(s => s.id === sectionId) || !availableSubjects.some(subject => subject.id === subjectId)) {
          setError("Select an available subject and section. Already assigned subjects are excluded.");
          return;
        }
        if (!validOfferingCredits) {
          setError("Credits must be between 0 and 9999.99, with at most two decimal places.");
          return;
        }
        await client.createSubjectOffering({
          academic_session_id: sessionId, academic_section_id: sectionId, subject_id: subjectId,
          credits: offeringCredits.trim() === "" ? null : Number(offeringCredits),
        });
        setSubjectId(""); setSectionId(""); setOfferingCredits("");
      } else {
        if (selectedOfferings.length === 0) return;
        if (new Set(selectedOfferings).size !== selectedOfferings.length) throw new Error("Each subject offering can be selected only once.");
        const assessments = selectedOfferings.map(id => {
          const row = offerings.find(item => item.id === id && item.attributes.status === "active");
          const draft = assessmentDrafts[id];
          if (!row || !draft) throw new Error("Complete every selected assessment.");
          if (!validAssessmentDraft(draft)) {
            throw new Error("Each assessment requires a title and valid pass/maximum marks.");
          }
          return {
            academic_section_id: row.attributes.academic_section_id,
            subject_offering_id: row.id,
            title: draft.title.trim(),
            maximum_marks: draft.maximumMarks,
            pass_marks: draft.passMarks,
          };
        });
        await client.createExamSetup({ name: examName, code: examCode, exam_type: "term", starts_on: start, ends_on: end, assessments });
        setExamName(""); setExamCode(""); setSelectedOfferings([]); setAssessmentDrafts({});
      }
      setNotice("Saved successfully."); await reload(); await onSaved();
    } catch (cause) { setError(academicError(cause, "Unable to save. Review the selected values.")); }
    finally { setBusy(false); }
  }
  const deleting = offerings.find(row => row.id === deleteId);
  async function updateOffering(event: FormEvent) {
    event.preventDefault();
    if (!editing || !writable || busy || loading) return;
    const credits = editing.credits.trim();
    if (credits && (!/^\d{1,4}(?:\.\d{1,2})?$/.test(credits) || Number(credits) > 9999.99)) {
      setError("Credits must be between 0 and 9999.99, with at most two decimal places.");
      return;
    }
    setBusy(true); setError(""); setNotice("");
    try {
      await client.updateSubjectOffering(editing.id, { credits: credits === "" ? null : Number(credits), status: editing.status });
      setEditing(null);
      setNotice("Offering updated.");
      await reload(); await onSaved();
    } catch (cause) { setError(academicError(cause, "Unable to update offering.")); }
    finally { setBusy(false); }
  }

  async function confirmDelete() {
    if (!deleting || !writable || busy || loading) return;
    setBusy(true); setError(""); setNotice("");
    try {
      await client.deleteSubjectOffering(deleting.id);
      setDeleteId(null);
      setNotice("Offering deleted.");
      await reload(); await onSaved();
    } catch (cause) { setError(academicError(cause, "Unable to delete offering.")); }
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
      <div className="school-academic-table-wrap">
        <table>
          <thead><tr><th>Section</th><th>Subject</th><th>Credits</th><th>Status</th>{writable && <th>Actions</th>}</tr></thead>
          <tbody>{offerings.map(o => <tr key={o.id}>
            <td>{`${o.attributes.class_name} · ${o.attributes.section_name}`}</td>
            <td>{o.attributes.subject.attributes.name}</td>
            <td>{o.attributes.credits ?? "—"}</td><td>{o.attributes.status}</td>
            {writable && <td>
              <button type="button" disabled={busy || loading || Boolean(editing) || Boolean(deleteId)} onClick={() => { setError(""); setNotice(""); setEditing({ id: o.id, credits: String(o.attributes.credits ?? ""), status: o.attributes.status === "active" ? "active" : "inactive" }); }}>Edit</button>
              <button type="button" disabled={busy || loading || Boolean(editing) || Boolean(deleteId)} onClick={() => { setError(""); setNotice(""); setDeleteId(o.id); }}>Delete</button>
            </td>}
          </tr>)}</tbody>
        </table>
        {!loading && !offerings.length && <p>No offerings yet.</p>}
      </div>
      {writable && editing && <form className="school-academic-form" onSubmit={updateOffering} aria-label="Edit subject offering">
        <label>Credits<input autoFocus type="number" min="0" max="9999.99" step="0.01" value={editing.credits} onChange={event => setEditing({ ...editing, credits: event.target.value })} disabled={busy} /></label>
        <label>Status<select value={editing.status} disabled={busy} onChange={event => setEditing({ ...editing, status: event.target.value as "active" | "inactive" })}><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
        <button type="submit" disabled={busy || loading}>Save changes</button>
        <button type="button" disabled={busy} onClick={() => setEditing(null)}>Cancel</button>
      </form>}
      {writable && deleting && <section className="school-academic-card" role="group" aria-label="Confirm offering deletion">
        <h4>Delete {deleting.attributes.subject.attributes.name} offering?</h4>
        <p>This removes the section offering permanently. Linked academic or LMS records prevent deletion.</p>
        <div className="school-academic-actions">
          <button type="button" disabled={busy || loading} onClick={() => void confirmDelete()}>Confirm deletion</button>
          <button type="button" disabled={busy} onClick={() => setDeleteId(null)}>Cancel</button>
        </div>
      </section>}
      {writable && <form className="school-academic-form" onSubmit={e => void save(e,"offering")}><label>Section<select required value={sectionId} onChange={e => { setSectionId(e.target.value); setSubjectId(""); }}><option value="">Select section</option>{sections.map(s => <option key={s.id} value={s.id}>{s.label}</option>)}</select></label><label>Subject<select required value={subjectId} onChange={e => setSubjectId(e.target.value)}><option value="">Select subject</option>{availableSubjects.map(s => <option key={s.id} value={s.id}>{s.attributes.name} · {s.attributes.code}</option>)}</select></label><label>Credits (optional)<input type="number" min="0" max="9999.99" step="0.01" value={offeringCredits} onChange={e => setOfferingCredits(e.target.value)} disabled={busy}/></label>{sectionId && !availableSubjects.length && <p role="status">No unassigned active subjects for this section.</p>}<button disabled={busy || loading || !sectionId || !availableSubjects.some(subject => subject.id === subjectId) || !validOfferingCredits}>Create offering</button></form>}
    </>}
    {mode === "exam" && writable && <form className="school-academic-form" onSubmit={e => void save(e,"exam")}><label>Exam name<input required maxLength={160} value={examName} onChange={e => setExamName(e.target.value)}/></label><label>Exam code<input required maxLength={60} value={examCode} onChange={e => setExamCode(e.target.value)}/></label><label>Start<input required type="date" value={start} onChange={e => setStart(e.target.value)}/></label><label>End<input required type="date" min={start} value={end} onChange={e => setEnd(e.target.value)}/></label><label className="wide">Subject offerings<select multiple required value={selectedOfferings} onChange={e => {
        const ids = Array.from(e.target.selectedOptions, option => option.value);
        setSelectedOfferings(ids);
        setAssessmentDrafts(current => Object.fromEntries(ids.map(id => [id, current[id] ?? {
          title: offerings.find(row => row.id === id)?.attributes.subject.attributes.name ?? "",
          maximumMarks: "100",
          passMarks: "40",
        }])));
      }}>{offerings.filter(o => o.attributes.status === "active").map(o => <option key={o.id} value={o.id}>{o.attributes.subject.attributes.name} · {`${o.attributes.class_name} · ${o.attributes.section_name}`}</option>)}</select></label>{selectedOfferings.map(id => {
        const row = offerings.find(item => item.id === id);
        const draft = assessmentDrafts[id];
        if (!row || !draft) return null;
        const sectionLabel = `${row.attributes.class_name} · ${row.attributes.section_name}`;
        return <fieldset key={id} className="school-academic-form wide">
          <legend>{row.attributes.subject.attributes.name} · {sectionLabel}</legend>
          <label>Assessment title<input required maxLength={160} value={draft.title} onChange={event => setAssessmentDrafts(current => ({ ...current, [id]: { ...draft, title: event.target.value } }))}/></label>
          <label>Maximum marks<input required type="number" min="0.01" step="0.01" value={draft.maximumMarks} onChange={event => setAssessmentDrafts(current => ({ ...current, [id]: { ...draft, maximumMarks: event.target.value } }))}/></label>
          <label>Pass marks<input required type="number" min="0" max={draft.maximumMarks} step="0.01" value={draft.passMarks} onChange={event => setAssessmentDrafts(current => ({ ...current, [id]: { ...draft, passMarks: event.target.value } }))}/></label>
        </fieldset>;
      })}<button disabled={busy || loading || !sessionId || !examName.trim() || !examCode.trim() || !start || !end || end < start || selectedOfferings.length===0 || selectedOfferings.some(id => {
        return !offerings.some(row => row.id === id && row.attributes.status === "active")
          || !validAssessmentDraft(assessmentDrafts[id]);
      })}>Create exam</button></form>}
  </section>;
}
