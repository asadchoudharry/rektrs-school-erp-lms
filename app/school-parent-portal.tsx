"use client";

import { useEffect, useState } from "react";
import type { SisPortalViewDocument } from "../packages/api-contracts/generated/typescript/sis-client";
import type { SchoolSession } from "./school-session";

type Learner = SisPortalViewDocument["data"]["attributes"]["students"][number];
type Snapshot = {
  learners: Learner[];
  activeLearning: number | null;
  overdueDocuments: number | null;
  openRequests: number | null;
};
type Result =
  | { session: SchoolSession; revision: number; kind: "ready"; snapshot: Snapshot }
  | { session: SchoolSession; revision: number; kind: "error" };

function nameOf(learner: Learner): string {
  const a = learner.attributes;
  return [a.given_name, a.middle_name, a.family_name].filter(Boolean).join(" ");
}

export default function SchoolParentPortal({ session }: { session: SchoolSession }) {
  const [revision, setRevision] = useState(0);
  const [result, setResult] = useState<Result | null>(null);
  const [selection, setSelection] = useState<{ session: SchoolSession; id: string } | null>(null);
  const [expired, setExpired] = useState<SchoolSession | null>(null);

  useEffect(() => {
    let live = true;
    const deadline = Date.parse(session.expiresAt);
    const checkExpiry = () => {
      if (!Number.isFinite(deadline) || Date.now() >= deadline) {
        setExpired(session);
        setResult(null);
        setSelection(null);
      }
    };
    checkExpiry();
    const timer = window.setInterval(checkExpiry, 1000);
    if (!Number.isFinite(deadline) || Date.now() >= deadline) {
      return () => window.clearInterval(timer);
    }
    async function load() {
      try {
        const portal: SisPortalViewDocument = await session.clients.sis.getPortalView();
        if (!live || Date.now() >= deadline) return;
        if (portal.data.attributes.role_type !== "guardian") throw new Error("Unexpected portal role");
        const learners = portal.data.attributes.students;
        // These are family-scope summaries, not selected-child totals.
        const [learning, finance, care] = learners.length ? await Promise.allSettled([
          session.clients.learning.getLearningOverview(),
          session.clients.admissionsFinance.getFinanceOverview(),
          session.clients.studentCare.getOverview(),
        ]) : [];
        if (!live || Date.now() >= deadline) return;
        const l = learning?.status === "fulfilled" ? learning.value.data.attributes : null;
        const f = finance?.status === "fulfilled" ? finance.value.data.attributes : null;
        const c = care?.status === "fulfilled" ? care.value.data.attributes : null;
        // Recheck relationship authority after the ancillary reads.
        const current = await session.clients.sis.getPortalView();
        if (!live || Date.now() >= deadline) return;
        if (current.data.attributes.role_type !== "guardian") throw new Error("Unexpected portal role");
        const authorized = current.data.attributes.students;
        const unchanged = authorized.length === learners.length
          && authorized.every(child => learners.some(previous => previous.id === child.id));
        setResult({ session, revision, kind: "ready", snapshot: {
          learners: authorized,
          activeLearning: unchanged && l?.role_scope === "guardian" ? l.enrollments.active : null,
          overdueDocuments: unchanged && f?.role_scope === "guardian" ? f.overdue_documents : null,
          openRequests: unchanged && c?.role_scope === "guardian" ? c.family.open_requests : null,
        } });
      } catch {
        if (live) setResult({ session, revision, kind: "error" });
      }
    }
    void load();
    return () => { live = false; window.clearInterval(timer); };
  }, [session, revision]);

  const refresh = () => {
    setResult(null);
    setSelection(null);
    setRevision(value => value + 1);
  };
  const current = result?.session === session && result.revision === revision ? result : null;
  const deadline = Date.parse(session.expiresAt);
  if (expired === session || !Number.isFinite(deadline) || Date.now() >= deadline) {
    return <section className="school-route-error" role="alert"><strong>Session expired</strong><span>Sign out and sign in again to view your family.</span></section>;
  }
  if (!current) return <section className="school-loading-card" role="status">Loading family information…</section>;
  if (current.kind === "error") return <section className="school-route-error" role="alert">
    <strong>Family information unavailable</strong><span>Access could not be verified. No learner information is displayed.</span>
    <button type="button" onClick={refresh}>Retry</button>
  </section>;
  const { learners, activeLearning, overdueDocuments, openRequests } = current.snapshot;
  const selected = learners.find(child => selection?.session === session && child.id === selection.id) ?? learners[0];
  return <div className="school-module-stack">
    <section className="school-live-banner"><div><strong>Parent dashboard</strong><span>Authorized family information</span></div><button type="button" onClick={refresh}>Refresh</button></section>
    {!selected ? <section className="school-data-card"><div className="school-module-empty" role="status"><strong>No linked learners</strong><span>No authorized learner records were returned.</span></div></section> : <>
      <section className="school-module-metrics" aria-label="Family overview">
        {[
          ["Linked learners", learners.length],
          ["Active learning", activeLearning],
          ["Overdue fee documents", overdueDocuments],
          ["Open family requests", openRequests],
        ].map(([label, value]) => <article key={label}><small>{label}</small><strong>{value ?? "—"}</strong><span>{value === null ? "Not available" : "Family scope"}</span></article>)}
      </section>
      <section className="school-data-card">
        <header><div><h3>Student details</h3><p>Select a linked learner.</p></div></header>
        <label>Student <select value={selected.id} onChange={event => setSelection({ session, id: event.target.value })}>
          {learners.map(child => <option key={child.id} value={child.id}>{nameOf(child)} · {child.attributes.student_number}</option>)}
        </select></label>
        <div className="school-table-wrap"><table className="school-data-table" key={selected.id}>
          <tbody>
            <tr><th scope="row">Name</th><td>{nameOf(selected)}</td></tr>
            <tr><th scope="row">Student number</th><td>{selected.attributes.student_number}</td></tr>
            <tr><th scope="row">Status</th><td>{selected.attributes.status}</td></tr>
            <tr><th scope="row">Enrollment</th><td>{selected.attributes.active_enrollment ? "Active enrollment" : "No active enrollment"}</td></tr>
            <tr><th scope="row">Roll number</th><td>{selected.attributes.active_enrollment?.roll_number ?? "—"}</td></tr>
          </tbody>
        </table></div>
      </section>
    </>}
  </div>;
}
