"use client";

import { useEffect, useState } from "react";
import type { GuardianStudentRecordsDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import type { SchoolSession } from "./school-session";

type Records = GuardianStudentRecordsDocument["data"]["attributes"];
type State = { session: SchoolSession; studentId: string; page: number; revision: number; data: Records | null };

export default function GuardianStudentRecords({ session, studentId }: { session: SchoolSession; studentId: string }) {
  const [page, setPage] = useState(1);
  const [revision, setRevision] = useState(0);
  const [state, setState] = useState<State | null>(null);
  useEffect(() => {
    let active = true;
    const deadline = Date.parse(session.expiresAt);
    if (!Number.isFinite(deadline) || Date.now() >= deadline) return;
    void session.clients.sis.getGuardianStudentRecords(studentId, page).then(document => {
      if (!active || Date.now() >= deadline) return;
      if (document.data.type !== "guardian_student_records" || document.data.id !== studentId || document.data.attributes.page !== page) throw new Error("Unexpected record scope");
      setState({ session, studentId, page, revision, data: document.data.attributes });
    }).catch(() => {
      if (active) setState({ session, studentId, page, revision, data: null });
    });
    return () => { active = false; };
  }, [session, studentId, page, revision]);
  const current = state?.session === session && state.studentId === studentId && state.page === page && state.revision === revision ? state : null;
  if (!current) return <section className="school-data-card" role="status">Loading student attendance and fees…</section>;
  const refresh = () => setRevision(value => value + 1);
  if (!current.data) return <section className="school-route-error" role="alert"><strong>Student records unavailable</strong><span>Access could not be verified.</span><button type="button" onClick={refresh}>Retry</button></section>;
  const records = current.data;
  const amount = (minor: number, currency: string) => new Intl.NumberFormat(undefined, { style: "currency", currency }).format(minor / 100);
  return <>
    <section className="school-data-card">
      <header><div><h3>Student attendance</h3><p>Submitted daily attendance in the selected academic session.</p></div></header>
      {records.attendance.length === 0 ? <p className="school-module-empty">No attendance records on this page.</p> : <div className="school-table-wrap"><table className="school-data-table">
        <thead><tr><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Late (min)</th></tr></thead>
        <tbody>{records.attendance.map(row => <tr key={row.id}><td>{row.attendance_on}</td><td>{row.status}</td><td>{row.late_minutes ?? "—"}</td></tr>)}</tbody>
      </table></div>}
    </section>
    <section className="school-data-card">
      <header><div><h3>Student fees</h3><p>Invoices for this learner in the selected campus.</p></div></header>
      {!records.finance_allowed ? <p className="school-module-empty">Financial access is not assigned.</p> : records.invoices.length === 0 ? <p className="school-module-empty">No invoices on this page.</p> : <div className="school-table-wrap"><table className="school-data-table">
        <thead><tr><th scope="col">Invoice</th><th scope="col">Due date</th><th scope="col">Amount</th><th scope="col">Pending</th><th scope="col">Status</th></tr></thead>
        <tbody>{records.invoices.map(row => <tr key={row.id}><td>{row.document_number}</td><td>{row.due_on}</td><td>{amount(row.total_minor, row.currency)}</td><td>{amount(row.open_minor, row.currency)}</td><td>{row.status}</td></tr>)}</tbody>
      </table></div>}
    </section>
    <nav className="school-live-banner" aria-label="Student records pagination">
      <button type="button" disabled={page === 1} onClick={() => setPage(value => value - 1)}>Previous</button>
      <span>Page {page}</span>
      <button type="button" disabled={!records.attendance_has_more && !records.finance_has_more || page >= 10000} onClick={() => setPage(value => value + 1)}>Next</button>
      <button type="button" onClick={refresh}>Refresh records</button>
    </nav>
  </>;
}
