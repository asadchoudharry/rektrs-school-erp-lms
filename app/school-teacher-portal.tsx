"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import type { AcademicAttendanceViewDocument, AcademicTimetableViewDocument, AcademicOperationsOverviewDocument } from "../packages/api-contracts/generated/typescript/academic-operations-client";
import type { SchoolSession } from "./school-session";
import { canAccessSchoolRoute, hasSchoolAbility, schoolPermissionAbility } from "./school-route-access";

type Attendance = AcademicAttendanceViewDocument["data"]["attributes"];
type Timetable = AcademicTimetableViewDocument["data"]["attributes"];
type Overview = AcademicOperationsOverviewDocument["data"]["attributes"];
type Snapshot = { session: SchoolSession; revision: number; attendance: Attendance | null; timetable: Timetable | null; overview: Overview | null; assessments: number | null };

export default function SchoolTeacherPortal({ session }: { session: SchoolSession }) {
  const [revision, setRevision] = useState(0);
  const [snapshot, setSnapshot] = useState<Snapshot | null>(null);
  const [expired, setExpired] = useState<SchoolSession | null>(null);
  useEffect(() => {
    let active = true;
    const deadline = Date.parse(session.expiresAt);
    const checkExpiry = () => {
      if (!Number.isFinite(deadline) || Date.now() >= deadline) {
        setExpired(session);
        setSnapshot(null);
      }
    };
    checkExpiry();
    const timer = window.setInterval(checkExpiry, 1000);
    const permitted = (name: string) => hasSchoolAbility(session.abilities, schoolPermissionAbility(name));
    const read = <T,>(permission: string, request: () => Promise<T>) => permitted(permission) ? request().catch(() => null) : Promise.resolve(null);
    if (Number.isFinite(deadline) && Date.now() < deadline) {
      void Promise.all([
        read("attendance.registers.read", () => session.clients.academic.getAttendance({ perPage: 50 })),
        read("timetable.entries.read", () => session.clients.academic.getTimetable({ perPage: 50 })),
        read("academic_operations.overview.read", () => session.clients.academic.getOverview()),
        read("lms.overview.read", () => session.clients.learning.getLearningOverview()),
      ]).then(([attendance, timetable, overview, learning]) => {
        if (!active || Date.now() >= deadline) return;
        const a = attendance?.data.attributes;
        const t = timetable?.data.attributes;
        const o = overview?.data.attributes;
        const l = learning?.data.attributes;
        setSnapshot({ session, revision,
          attendance: a?.role_scope === "teacher" ? a : null,
          timetable: t?.role_scope === "teacher" ? t : null,
          overview: o?.role_scope === "teacher" ? o : null,
          assessments: l?.role_scope === "teacher" ? l.assessments.submitted : null,
        });
      });
    }
    return () => { active = false; window.clearInterval(timer); };
  }, [session, revision]);
  if (expired === session || !Number.isFinite(Date.parse(session.expiresAt)) || Date.now() >= Date.parse(session.expiresAt)) return <section className="school-route-error" role="alert">Session expired. Sign in again.</section>;
  const current = snapshot?.session === session && snapshot.revision === revision ? snapshot : null;
  const refresh = () => { setSnapshot(null); setRevision(value => value + 1); };
  if (!current) return <section className="school-loading-card" role="status">Loading teaching dashboard…</section>;
  const staff = current.attendance?.staff_register;
  return <div className="school-module-stack">
    <section className="school-live-banner"><div><strong>Teacher dashboard</strong><span>Assigned academic work and personal attendance</span></div><button type="button" onClick={refresh}>Refresh</button></section>
    <section className="school-module-metrics" aria-label="Teaching overview">
      {[
        ["Students present", current.overview?.attendance.present],
        ["Assigned roster", current.attendance?.roster.length],
        ["Timetable entries", current.overview?.timetable.entries],
        ["Submitted assessments", current.assessments],
      ].map(([label, value]) => <article key={label}><small>{label}</small><strong>{value ?? "—"}</strong><span>{value == null ? "Unavailable" : "Teacher scope"}</span></article>)}
    </section>
    <section className="school-data-card"><header><div><h3>My attendance</h3><p>{current.attendance?.date ?? "Current school day"}</p></div></header>
      {!current.attendance ? <p role="status">Attendance unavailable for this session.</p> : !staff || !staff.entries.length ? <p role="status">No personal attendance record returned.</p> :
        <div className="school-table-wrap"><table className="school-data-table"><thead><tr><th scope="col">Status</th><th scope="col">Recorded at</th></tr></thead><tbody>{staff.entries.map(entry => <tr key={entry.id}><td>{entry.status}</td><td>{entry.recorded_at}</td></tr>)}</tbody></table></div>}
    </section>
    <section className="school-data-card"><header><div><h3>My timetable</h3><p>First 50 assigned entries</p></div></header>
      {!current.timetable ? <p role="status">Timetable unavailable.</p> : !current.timetable.entries.length ? <p role="status">No assigned entries.</p> : <div className="school-table-wrap"><table className="school-data-table"><thead><tr><th scope="col">Day</th><th scope="col">Time</th><th scope="col">Class</th><th scope="col">Subject</th><th scope="col">Room</th><th scope="col">Status</th></tr></thead><tbody>{current.timetable.entries.map(entry => <tr key={entry.id}><td>{["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"][entry.weekday - 1] ?? entry.weekday}</td><td>{entry.starts_at} – {entry.ends_at}</td><td>{entry.class_name} · {entry.section_name}</td><td>{entry.subject_name ?? "—"}</td><td>{entry.room_code ?? "—"}</td><td>{entry.status}</td></tr>)}</tbody></table></div>}
    </section>
    <section className="school-quick-links"><div><h3>Teaching workspaces</h3></div><div>{(["attendance", "timetable", "examinations", "lms", "communications"] as const).filter(id => canAccessSchoolRoute(id, session.abilities)).map(id => <Link key={id} href={"/" + id}>{id}</Link>)}</div></section>
  </div>;
}
