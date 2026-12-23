"use client";

import { useEffect, useRef, useState } from "react";
import type { SchoolSession } from "./school-session";
import {
  createDigitalIdApi, digitalIdAllowed, digitalIdForgetKey, digitalIdPrintable,
  digitalIdRequestKey, digitalIdToday, type DigitalIdCard, type DigitalIdKind,
  type DigitalIdPage, type DigitalIdRender, type DigitalIdTemplate,
} from "./school-digital-id-runtime";

type Api = ReturnType<typeof createDigitalIdApi>;
type Subject = { id: string; label: string };
type Batch = { ids: string[]; key: string };
type TrackedRender = DigitalIdRender & { batch?: Batch };
const emptyPage: DigitalIdPage = { data: [], current_page: 1, last_page: 1 };

export default function SchoolDigitalIdWorkspace({ session }: { session: SchoolSession }) {
  const student = digitalIdAllowed(session, "student");
  const staff = digitalIdAllowed(session, "staff");
  const [requested, setRequested] = useState<DigitalIdKind>("student");
  const [locked, setLocked] = useState(false);
  const [keys] = useState<Record<DigitalIdKind, Map<string, string>>>(() => ({ student: new Map(), staff: new Map() }));
  const kind = requested === "student" ? (student ? "student" : "staff") : (staff ? "staff" : "student");
  if (!student && !staff) return <section className="school-route-error">Digital ID access is restricted.</section>;
  return <section className="school-sis-workspace">
    <div className="school-sis-tabs" aria-label="Card type">
      {student && <button type="button" className={kind === "student" ? "active" : ""} aria-pressed={kind === "student"} disabled={locked} onClick={() => setRequested("student")}>Students</button>}
      {staff && <button type="button" className={kind === "staff" ? "active" : ""} aria-pressed={kind === "staff"} disabled={locked} onClick={() => setRequested("staff")}>Staff</button>}
    </div>
    <DigitalIdRegister key={kind} session={session} kind={kind} keys={keys[kind]} onBusy={setLocked} />
  </section>;
}

function DigitalIdRegister({ session, kind, keys, onBusy }: { session: SchoolSession; kind: DigitalIdKind; keys: Map<string, string>; onBusy: (busy: boolean) => void }) {
  const canIssue = digitalIdAllowed(session, kind, "issue");
  const canRelease = digitalIdAllowed(session, kind, "qr.release");
  const canPrint = digitalIdAllowed(session, kind, "print");
  const canVerify = digitalIdAllowed(session, kind, "qr.verify");
  const [page, setPage] = useState(emptyPage);
  const [subjects, setSubjects] = useState<Subject[]>([]);
  const [templates, setTemplates] = useState<DigitalIdTemplate[]>([]);
  const [query, setQuery] = useState("");
  const [subject, setSubject] = useState("");
  const [template, setTemplate] = useState("");
  const [validUntil, setValidUntil] = useState("");
  const [selected, setSelected] = useState<string[]>([]);
  const [busy, setBusy] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [released, setReleased] = useState<{ card: string; payload: string } | null>(null);
  const [scan, setScan] = useState("");
  const [verified, setVerified] = useState<boolean | null>(null);
  const [renders, setRenders] = useState<TrackedRender[]>([]);
  const [batch, setBatch] = useState<Batch | null>(null);
  const [preview, setPreview] = useState<{ url: string } | null>(null);
  const active = useRef<{ api: Api; controller: AbortController; busy: boolean } | null>(null);
  const previewUrl = useRef<string | null>(null);
  const label = kind === "student" ? "Student" : "Staff";
  const today = digitalIdToday();

  const clearPreview = () => {
    if (previewUrl.current) URL.revokeObjectURL(previewUrl.current);
    previewUrl.current = null;
    setPreview(null);
  };

  useEffect(() => {
    const controller = new AbortController();
    const request = { controller, api: createDigitalIdApi(session, kind, controller.signal), busy: true };
    active.current = request;
    onBusy(true);
    void (async () => {
      try {
        const [cards, people, approved] = await Promise.all([request.api.cards(1), canIssue ? request.api.subjects("") : Promise.resolve([]), canIssue ? request.api.templates() : Promise.resolve([])]);
        if (!controller.signal.aborted) {
          setPage(cards);
          setSubjects(people);
          setTemplates(approved);
        }
      } catch (cause) {
        if (!controller.signal.aborted) setError(cause instanceof Error ? cause.message : "Unable to load Digital ID.");
      } finally {
        if (!controller.signal.aborted) {
          request.busy = false;
          setBusy(false);
          onBusy(false);
        }
      }
    })();
    return () => {
      controller.abort();
      if (active.current === request) active.current = null;
      if (previewUrl.current) URL.revokeObjectURL(previewUrl.current);
      previewUrl.current = null;
    };
  }, [session, kind, canIssue, onBusy]);

  async function run(operation: (api: Api, alive: () => boolean) => Promise<void>, preserveScan = false) {
    const current = active.current;
    if (!current || current.busy || current.controller.signal.aborted) return;
    current.busy = true;
    setBusy(true);
    onBusy(true);
    setError("");
    setNotice("");
    setReleased(null);
    setVerified(null);
    if (!preserveScan) setScan("");
    clearPreview();
    const alive = () => active.current === current && !current.controller.signal.aborted;
    try { await operation(current.api, alive); }
    catch (cause) { if (alive()) setError(cause instanceof Error ? cause.message : "Digital ID request failed."); }
    finally {
      if (alive()) { current.busy = false; setBusy(false); onBusy(false); }
    }
  }

  const loadPage = (number: number) => run(async (api, alive) => {
    const data = await api.cards(number);
    if (alive()) { setPage(data); setSelected([]); }
  });
  const reload = () => run(async (api, alive) => {
    const [cards, people, approved] = await Promise.all([api.cards(page.current_page), canIssue ? api.subjects(query) : Promise.resolve([]), canIssue ? api.templates() : Promise.resolve([])]);
    if (alive()) { setPage(cards); setSubjects(people); setTemplates(approved); setSelected([]); setSubject(""); setTemplate(""); }
  });
  const search = () => run(async (api, alive) => {
    const people = await api.subjects(query);
    if (alive()) { setSubjects(people); setSubject(""); }
  });
  const issue = () => run(async (api, alive) => {
    if (!subjects.some(row => row.id === subject) || !templates.some(row => row.id === template) || validUntil < today) return;
    const payload = [subject, template, validUntil];
    const key = digitalIdRequestKey(keys, "issue", payload);
    await api.issue(subject, template, validUntil, key);
    digitalIdForgetKey(keys, "issue", payload);
    if (!alive()) return;
    setSubject(""); setTemplate(""); setValidUntil(""); setSelected([]);
    setRenders([]); setBatch(null); setPage(emptyPage);
    setNotice("Card issued. QR release and printing are separate authorized actions.");
    const data = await api.cards(1);
    if (alive()) setPage(data);
  });
  const release = (card: DigitalIdCard) => run(async (api, alive) => {
    const result = await api.release(card.id, digitalIdRequestKey(keys, "release", card.id));
    if (!alive()) return;
    setReleased({ card: card.id, payload: result.data.qr_payload });
    setNotice("QR released. Keep this credential private.");
    const data = await api.cards(page.current_page);
    if (alive()) { setPage(data); setSelected([]); }
  });
  const print = (card: DigitalIdCard, newAttempt = false) => run(async (api, alive) => {
    if (newAttempt) digitalIdForgetKey(keys, "print", card.id);
    const render = await api.print(card.id, digitalIdRequestKey(keys, "print", card.id));
    if (alive()) setRenders(current => [...current.filter(row => row.card_id !== card.id), render]);
  });
  const bulk = (retry?: Batch) => run(async (api, alive) => {
    const ids = retry ? retry.ids : [...selected].sort();
    const next = retry ?? { ids, key: digitalIdRequestKey(keys, "bulk-print", ids) };
    // Save the exact selection and key before awaiting the server.
    setBatch(next);
    const items = await api.bulkPrint(ids, next.key);
    if (alive()) setRenders(current => [...current.filter(row => !ids.includes(row.card_id)), ...items.map(item => ({ ...item, batch: next }))]);
  });
  const verify = () => run(async (api, alive) => {
    const payload = scan.trim();
    setScan("");
    const result = await api.verify(payload);
    if (alive()) setVerified(result.valid);
  }, true);
  const openPreview = (render: DigitalIdRender) => run(async (api, alive) => {
    if (!render.render_id || render.status !== "rendered") return;
    const pdf = await api.printView(render.card_id, render.render_id);
    if (!alive()) return;
    const url = URL.createObjectURL(pdf);
    previewUrl.current = url;
    setPreview({ url });
  });
  const cardLabel = (card: DigitalIdCard) => {
    const subjectId = kind === "student" ? card.student_id : card.employee_id;
    return card.subject_name ? [card.subject_name, card.subject_number].filter(Boolean).join(" · ") : subjects.find(row => row.id === subjectId)?.label ?? label + " record";
  };
  const toggle = (card: DigitalIdCard) => setSelected(current => current.includes(card.id) ? current.filter(id => id !== card.id) : [...current, card.id].slice(0, 50));

  return <>
    <section className="school-sis-card">
      <div><h2>{label} Digital ID cards</h2><p>Issue, release and print credentials using live school records.</p></div>
      <button type="button" className="school-secondary-button" disabled={busy} onClick={reload}>Refresh register</button>
      {error && <div role="alert" className="school-route-error">{error}</div>}
      {notice && <p role="status">{notice}</p>}
      {busy && <p role="status">Working…</p>}
      {canIssue && <form className="school-sis-form-grid" onSubmit={event => { event.preventDefault(); void issue(); }}>
        <label><span>Find {label.toLowerCase()}</span><input value={query} onChange={event => setQuery(event.target.value)} disabled={busy} placeholder="Search by name or number" /></label>
        <button type="button" className="school-secondary-button" disabled={busy} onClick={search}>Find</button>
        <label><span>Select {label.toLowerCase()}</span><select required disabled={busy} value={subject} onChange={event => setSubject(event.target.value)}><option value="">Choose a record</option>{subjects.map(person => <option value={person.id} key={person.id}>{person.label}</option>)}</select></label>
        <label><span>Approved PDF template</span><select required disabled={busy} value={template} onChange={event => setTemplate(event.target.value)}><option value="">Choose a template</option>{templates.map((item, index) => <option key={item.id} value={item.id}>Template {index + 1} · {item.locale} · {item.page_profile} · v{item.version}</option>)}</select></label>
        <label><span>Valid until</span><input type="date" required min={today} value={validUntil} disabled={busy} onChange={event => setValidUntil(event.target.value)} /></label>
        <p>Issuing a replacement invalidates the previous active card.</p>
        {subjects.length === 0 && !busy && <p>No eligible records found. Search or add a record in the school register.</p>}
        {templates.length === 0 && !busy && <p>No approved PDF templates are available.</p>}
        <button className="school-primary-button" disabled={busy || !subject || !template || !validUntil || validUntil < today}>Issue card</button>
      </form>}
      {canVerify && <form className="school-sis-form-grid" onSubmit={event => { event.preventDefault(); void verify(); }}>
        <label><span>Scan or paste QR payload</span><input type="password" autoComplete="off" maxLength={100} value={scan} disabled={busy} onChange={event => { setScan(event.target.value); setVerified(null); }} /></label>
        <button className="school-primary-button" disabled={busy || !scan.trim()}>Verify QR</button>
        {verified !== null && <p role="status">{verified ? "Valid credential" : "Invalid credential"}</p>}
      </form>}
    </section>
    <section className="school-sis-card">
      <h2>Card register</h2>
      {page.data.length === 0 && !busy && <p>No cards in this register.</p>}
      {canPrint && <div className="school-context-actions">
        <button className="school-primary-button" type="button" disabled={busy || !selected.length} onClick={() => void bulk()}>Print selected ({selected.length})</button>
        {batch && <button className="school-secondary-button" type="button" disabled={busy} onClick={() => void bulk(batch)}>Refresh last batch status</button>}
      </div>}
      <div className="school-sis-table-wrap" style={{ overflowX: "auto" }}>
        <table className="school-sis-table">
          <thead><tr>{canPrint && <th>Select</th>}<th>{label}</th><th>Validity</th><th>State</th><th>QR</th><th>Actions</th></tr></thead>
          <tbody>{page.data.map(card => {
            const eligible = digitalIdPrintable(card, today);
            const valid = card.status === "active" && card.valid_until.slice(0, 10) >= today;
            const render = renders.find(item => item.card_id === card.id);
            return <tr key={card.id}>
              {canPrint && <td><input type="checkbox" aria-label={"Select card for " + cardLabel(card)} checked={selected.includes(card.id)} disabled={busy || !eligible} onChange={() => toggle(card)} /></td>}
              <td>{cardLabel(card)}</td><td>{card.valid_until.slice(0, 10)}</td><td>{card.status === "active" && !valid ? "expired" : card.status}</td><td>{card.qr_released_at ? "Released" : "Not released"}</td>
              <td><div className="school-context-actions">
                {canRelease && valid && (!card.qr_released_at || keys.has(JSON.stringify(["release", card.id]))) && <button className="school-secondary-button" type="button" disabled={busy} onClick={() => void release(card)}> {card.qr_released_at ? "Retry QR release" : "Release QR"}</button>}
                {canPrint && eligible && <button className="school-secondary-button" type="button" disabled={busy} onClick={() => void (render?.batch ? bulk(render.batch) : print(card))}>{render ? "Refresh print status" : "Prepare PDF"}</button>}
                {canPrint && eligible && render?.status === "failed" && <button className="school-secondary-button" type="button" disabled={busy} onClick={() => void print(card, true)}>New print attempt</button>}
              </div>{released?.card === card.id && <div role="status"><label><span>Released QR payload</span><input readOnly value={released.payload} /></label><button type="button" onClick={() => setReleased(null)}>Hide</button></div>}</td>
            </tr>;
          })}</tbody>
        </table>
      </div>
      <div className="school-context-actions">
        <button type="button" className="school-secondary-button" disabled={busy || page.current_page <= 1} onClick={() => void loadPage(page.current_page - 1)}>Previous</button>
        <span>Page {page.current_page} of {page.last_page}</span>
        <button type="button" className="school-secondary-button" disabled={busy || page.current_page >= page.last_page} onClick={() => void loadPage(page.current_page + 1)}>Next</button>
      </div>
    </section>
    {canPrint && renders.length > 0 && <section className="school-sis-card">
      <h2>Print jobs</h2>
      <p>A rendered PDF may still require document release approval before it can be opened.</p>
      {renders.map(render => <div className="school-context-actions" key={render.card_id}>
        <span>{page.data.find(card => card.id === render.card_id) ? cardLabel(page.data.find(card => card.id === render.card_id)!) : label + " card"} · {render.status}</span>
        {render.status === "rendered" && render.render_id && <button type="button" className="school-secondary-button" disabled={busy} onClick={() => void openPreview(render)}>Open print view</button>}
      </div>)}
      {preview && <div>
        <div className="school-context-actions"><a className="school-primary-button" download={kind + "-digital-id.pdf"} href={preview.url}>Download PDF</a><button type="button" className="school-secondary-button" onClick={clearPreview}>Close preview</button></div>
        <iframe title={label + " ID PDF print preview"} src={preview.url} style={{ width: "100%", height: "65vh", border: 0 }} />
      </div>}
    </section>}
  </>;
}
