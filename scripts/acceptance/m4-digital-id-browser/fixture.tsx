import { StrictMode, useState } from "react";
import { createRoot } from "react-dom/client";
import SchoolDigitalIdWorkspace from "../../../app/school-digital-id-workspace";
import type { SchoolSession } from "../../../app/school-session";

// This test-only entry is never linked from the production application.
// No live credentials, network endpoints, or production records are used.
const permissions = [
  "tenant:access",
  "permission:sis.students.read", "permission:sis.student_id.issue",
  "permission:sis.student_id.qr.release", "permission:sis.student_id.qr.verify", "permission:sis.student_id.print",
  "permission:operations.people.read", "permission:operations.staff_id.issue",
  "permission:operations.staff_id.qr.release", "permission:operations.staff_id.qr.verify", "permission:operations.staff_id.print",
];
const mode = new URLSearchParams(location.search).get("mode");
function session(scope: string): SchoolSession {
  const abilities = mode === "reader" ? ["tenant:access", "permission:sis.students.read"]
    : mode === "denied" ? ["tenant:access"]
      : permissions;
  return {
    baseUrl: location.origin,
    accessToken: "fixture-session-" + scope,
    expiresAt: "2099-01-01T00:00:00Z",
    tenantId: "fixture-tenant-" + scope,
    institutionId: "fixture-institution-" + scope,
    campusId: "fixture-campus-" + scope,
    academicSessionId: "fixture-academic-" + scope,
    abilities: [...abilities],
    clients: {} as SchoolSession["clients"], // the real Digital ID transport uses fetch, not these clients
  };
}
function Fixture() {
  const [current, setCurrent] = useState(() => session("a"));
  const key = JSON.stringify([current.tenantId, current.institutionId, current.campusId, current.academicSessionId, current.accessToken, current.abilities]);
  return <>
    <button type="button" onClick={() => setCurrent(session("b"))}>Switch synthetic school</button>
    <SchoolDigitalIdWorkspace key={key} session={current} />
  </>;
}
createRoot(document.getElementById("root")!).render(<StrictMode><Fixture /></StrictMode>);
