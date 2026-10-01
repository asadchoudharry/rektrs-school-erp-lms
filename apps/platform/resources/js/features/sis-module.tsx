import {
  BookOpenCheck,
  Building2,
  CalendarDays,
  GraduationCap,
  Search,
  Users,
} from "lucide-react";
import { FormEvent, useEffect, useMemo, useState } from "react";

import {
  SisApiClient,
  type AcademicStructureDocument,
  type SisPortalViewDocument,
  type StudentCollectionDocument,
  type StudentDocument,
} from "@contracts/sis-client";
import {
  EmptyState,
  ErrorState,
  LoadingState,
  MetricCard,
  PageIntro,
  Panel,
  PermissionNotice,
  StatusPill,
} from "../components/school-ui";
import { can, type SchoolSession } from "../lib/school-session";

type AsyncState<T> =
  | { status: "loading" }
  | { status: "ready"; data: T }
  | { status: "error"; message: string };

export function SisModule({ session }: { session: SchoolSession }) {
  const canReadDirectory = can(session, "sis.students.read");
  const canReadStructure = can(session, "academics.structure.read");
  const canReadPortal = can(session, "sis.portal.self");

  const [queryInput, setQueryInput] = useState("");
  const [query, setQuery] = useState("");
  const [students, setStudents] = useState<AsyncState<StudentCollectionDocument>>({ status: "loading" });
  const [structure, setStructure] = useState<AsyncState<AcademicStructureDocument>>({ status: "loading" });
  const [portal, setPortal] = useState<AsyncState<SisPortalViewDocument>>({ status: "loading" });
  const [reloadKey, setReloadKey] = useState(0);

  const client = useMemo(
    () =>
      new SisApiClient(window.location.origin, {
        accessToken: session.accessToken,
        tenantId: session.context.tenant.id,
        institutionId: session.institution.id,
        campusId: session.campus.id,
        ...(session.academicSession ? { academicSessionId: session.academicSession.id } : {}),
      }),
    [
      session.accessToken,
      session.context.tenant.id,
      session.institution.id,
      session.campus.id,
      session.academicSession?.id,
    ],
  );

  useEffect(() => {
    let live = true;

    if (canReadDirectory) {
      setStudents({ status: "loading" });
      client
        .listStudents({ q: query || undefined, perPage: 50 })
        .then((data) => live && setStudents({ status: "ready", data }))
        .catch((error: unknown) => {
          if (live) setStudents({ status: "error", message: errorMessage(error) });
        });
    } else {
      setStudents({ status: "ready", data: { data: [], meta: {} } });
    }

    if (canReadStructure) {
      setStructure({ status: "loading" });
      client
        .getAcademicStructure()
        .then((data) => live && setStructure({ status: "ready", data }))
        .catch((error: unknown) => {
          if (live) setStructure({ status: "error", message: errorMessage(error) });
        });
    } else {
      setStructure({ status: "ready", data: emptyStructure(session) });
    }

    if (!canReadDirectory && canReadPortal) {
      setPortal({ status: "loading" });
      client
        .getPortalView()
        .then((data) => live && setPortal({ status: "ready", data }))
        .catch((error: unknown) => {
          if (live) setPortal({ status: "error", message: errorMessage(error) });
        });
    } else {
      setPortal({
        status: "ready",
        data: { data: { type: "sis_portal_views", id: session.context.tenant.id, attributes: { role_type: "student", students: [], capabilities: [] } } },
      });
    }

    return () => {
      live = false;
    };
  }, [client, canReadDirectory, canReadStructure, canReadPortal, query, reloadKey, session]);

  const visibleStudents =
    students.status === "ready"
      ? students.data.data
      : portal.status === "ready"
        ? portal.data.data.attributes.students
        : [];
  const activeStudents = visibleStudents.filter((student) => student.attributes.status === "active").length;
  const totals = structure.status === "ready" ? structure.data.data.attributes.totals : null;

  const submitSearch = (event: FormEvent) => {
    event.preventDefault();
    setQuery(queryInput.trim());
  };

  return (
    <>
      <PageIntro
        eyebrow="Student information system"
        title="Students, households and academic structure"
        description="Authoritative student and structure data for the selected tenant, institution and campus. Access is permission-scoped and no rehearsal rows are substituted when the API is unavailable."
        actions={
          <button
            type="button"
            onClick={() => setReloadKey((value) => value + 1)}
            className="inline-flex h-10 items-center rounded-lg bg-brand-600 px-4 text-sm font-semibold text-white shadow-sm hover:bg-brand-700"
          >
            Refresh data
          </button>
        }
      />

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <MetricCard
          label={canReadDirectory ? "Visible students" : "Portal learners"}
          value={visibleStudents.length.toLocaleString()}
          hint="Current permission scope"
          icon={Users}
          tone="brand"
        />
        <MetricCard
          label="Active students"
          value={activeStudents.toLocaleString()}
          hint="Visible records marked active"
          icon={GraduationCap}
          tone="success"
        />
        <MetricCard
          label="Active enrollments"
          value={totals?.active_enrollments?.toLocaleString() ?? "—"}
          hint={canReadStructure ? "Academic structure total" : "Structure permission required"}
          icon={BookOpenCheck}
          tone="info"
        />
        <MetricCard
          label="Current session"
          value={session.academicSession?.code ?? "Not selected"}
          hint={session.campus.name}
          icon={CalendarDays}
          tone="neutral"
        />
      </div>

      {!canReadDirectory && !canReadPortal && (
        <div className="mt-5">
          <PermissionNotice>
            Your current role does not include student-directory or self-portal read access. The interface is intentionally not showing substitute data.
          </PermissionNotice>
        </div>
      )}

      <div className="mt-5 grid gap-5 2xl:grid-cols-[minmax(0,1.45fr)_minmax(360px,0.75fr)]">
        <Panel
          title={canReadDirectory ? "Student directory" : "My learners"}
          description={
            canReadDirectory
              ? "Search is server-side and limited to the active institution scope."
              : "Minimum-disclosure learner records returned by the self portal."
          }
          action={
            canReadDirectory ? (
              <form onSubmit={submitSearch} className="flex items-center gap-2">
                <label className="relative">
                  <span className="sr-only">Search students</span>
                  <Search className="pointer-events-none absolute left-3 top-2.5 text-text-muted" size={15} />
                  <input
                    value={queryInput}
                    onChange={(event) => setQueryInput(event.target.value)}
                    placeholder="Name, number or household"
                    className="h-9 w-52 rounded-lg border border-border-default bg-white pl-9 pr-3 text-xs outline-none transition focus:border-brand-500 focus:ring-2 focus:ring-brand-100 sm:w-64"
                  />
                </label>
                <button
                  type="submit"
                  className="h-9 rounded-lg border border-border-default bg-white px-3 text-xs font-semibold text-text-secondary hover:bg-surface-subtle"
                >
                  Search
                </button>
              </form>
            ) : undefined
          }
        >
          <StudentDirectory
            state={canReadDirectory ? students : portalToStudentState(portal)}
            onRetry={() => setReloadKey((value) => value + 1)}
          />
        </Panel>

        <Panel
          title="Academic structure"
          description="Current campus sessions, programmes, classes and sections from the scoped read API."
        >
          <AcademicStructure state={structure} onRetry={() => setReloadKey((value) => value + 1)} />
        </Panel>
      </div>
    </>
  );
}

function StudentDirectory({
  state,
  onRetry,
}: {
  state: AsyncState<StudentCollectionDocument>;
  onRetry: () => void;
}) {
  if (state.status === "loading") return <LoadingState label="Loading students…" />;
  if (state.status === "error") return <ErrorState message={state.message} onRetry={onRetry} />;
  if (state.data.data.length === 0) {
    return <EmptyState title="No students in this view" description="No learner records matched the active scope and search." />;
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[860px] border-collapse text-left text-sm">
        <thead>
          <tr className="border-b border-border-default bg-surface-subtle/70 text-[11px] font-semibold uppercase tracking-[0.08em] text-text-muted">
            <th className="px-5 py-3">Student</th>
            <th className="px-4 py-3">Enrollment</th>
            <th className="px-4 py-3">Primary guardian</th>
            <th className="px-4 py-3">Household</th>
            <th className="px-4 py-3">Admitted</th>
            <th className="px-5 py-3 text-right">Status</th>
          </tr>
        </thead>
        <tbody>
          {state.data.data.map((student) => {
            const attributes = student.attributes;
            const guardian = attributes.guardians.find((item) => item.is_primary) ?? attributes.guardians[0];
            return (
              <tr key={student.id} className="border-b border-border-default last:border-0 hover:bg-surface-subtle/50">
                <td className="px-5 py-3.5">
                  <div className="font-semibold text-text-primary">{studentName(student)}</div>
                  <div className="mt-0.5 text-xs text-text-muted">{attributes.student_number}</div>
                </td>
                <td className="px-4 py-3.5">
                  {attributes.active_enrollment ? (
                    <>
                      <div className="font-medium text-text-primary">
                        Roll {attributes.active_enrollment.roll_number ?? "—"}
                      </div>
                      <div className="mt-0.5 text-xs text-text-muted">
                        Section {shortRef(attributes.active_enrollment.academic_section_id)}
                      </div>
                    </>
                  ) : (
                    <span className="text-xs text-text-muted">No active enrollment</span>
                  )}
                </td>
                <td className="px-4 py-3.5">
                  <div className="font-medium text-text-primary">
                    {guardian ? [guardian.given_name, guardian.family_name].filter(Boolean).join(" ") : "—"}
                  </div>
                  <div className="mt-0.5 text-xs text-text-muted">{guardian?.relationship ?? "No primary guardian"}</div>
                </td>
                <td className="px-4 py-3.5">
                  <div className="font-medium text-text-primary">{attributes.household?.number ?? "—"}</div>
                  <div className="mt-0.5 max-w-40 truncate text-xs text-text-muted">{attributes.household?.name ?? "Not linked"}</div>
                </td>
                <td className="px-4 py-3.5 text-xs text-text-secondary">{formatDate(attributes.admitted_on)}</td>
                <td className="px-5 py-3.5 text-right">
                  <StatusPill tone={statusTone(attributes.status)}>{titleCase(attributes.status)}</StatusPill>
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

function AcademicStructure({
  state,
  onRetry,
}: {
  state: AsyncState<AcademicStructureDocument>;
  onRetry: () => void;
}) {
  if (state.status === "loading") return <LoadingState label="Loading academic structure…" />;
  if (state.status === "error") return <ErrorState message={state.message} onRetry={onRetry} />;

  const attributes = state.data.data.attributes;
  if (attributes.sessions.length === 0 && attributes.programs.length === 0) {
    return <EmptyState title="No academic structure available" description="No sessions, programmes or class sections were returned for this campus." />;
  }

  return (
    <div className="divide-y divide-border-default">
      <div className="grid grid-cols-2 gap-3 p-5">
        <MiniStat label="Programs" value={attributes.totals.programs} icon={Building2} />
        <MiniStat label="Classes" value={attributes.totals.classes} icon={GraduationCap} />
        <MiniStat label="Sections" value={attributes.totals.sections} icon={BookOpenCheck} />
        <MiniStat label="Capacity" value={attributes.totals.capacity} icon={Users} />
      </div>

      <div className="p-5">
        <h3 className="text-xs font-bold uppercase tracking-[0.12em] text-text-muted">Sessions</h3>
        <div className="mt-3 space-y-2">
          {attributes.sessions.slice(0, 4).map((item) => (
            <div key={item.id} className="flex items-center justify-between gap-3 rounded-xl border border-border-default p-3">
              <div>
                <p className="text-sm font-semibold">{item.code}</p>
                <p className="mt-0.5 text-xs text-text-muted">
                  {formatDate(item.starts_on)} – {formatDate(item.ends_on)}
                </p>
              </div>
              <StatusPill tone={item.is_current ? "success" : "neutral"}>
                {item.is_current ? "Current" : titleCase(item.status)}
              </StatusPill>
            </div>
          ))}
        </div>
      </div>

      <div className="p-5">
        <h3 className="text-xs font-bold uppercase tracking-[0.12em] text-text-muted">Program structure</h3>
        <div className="mt-3 space-y-3">
          {attributes.programs.map((program) => (
            <div key={program.id} className="rounded-xl border border-border-default p-3">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-sm font-semibold">{program.name}</p>
                  <p className="text-xs text-text-muted">{program.code}</p>
                </div>
                <StatusPill tone="brand">{program.classes.length} classes</StatusPill>
              </div>
              <div className="mt-3 flex flex-wrap gap-2">
                {program.classes.slice(0, 12).map((classRow) => (
                  <span key={classRow.id} className="rounded-lg bg-surface-subtle px-2.5 py-1.5 text-xs text-text-secondary">
                    {classRow.name} · {classRow.sections.length} sec
                  </span>
                ))}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

function MiniStat({
  label,
  value,
  icon: Icon,
}: {
  label: string;
  value: number;
  icon: typeof Users;
}) {
  return (
    <div className="rounded-xl bg-surface-subtle p-3">
      <Icon className="text-brand-600" size={16} aria-hidden="true" />
      <p className="mt-3 text-xl font-bold">{value.toLocaleString()}</p>
      <p className="mt-0.5 text-xs text-text-muted">{label}</p>
    </div>
  );
}

function portalToStudentState(state: AsyncState<SisPortalViewDocument>): AsyncState<StudentCollectionDocument> {
  if (state.status !== "ready") return state;
  return { status: "ready", data: { data: state.data.data.attributes.students, meta: {} } };
}

function emptyStructure(session: SchoolSession): AcademicStructureDocument {
  return {
    data: {
      type: "academic_structures",
      id: session.context.tenant.id,
      attributes: {
        current_campus_id: session.campus.id,
        campuses: [],
        sessions: [],
        programs: [],
        totals: { campuses: 0, sessions: 0, programs: 0, classes: 0, sections: 0, capacity: 0, active_enrollments: 0 },
      },
    },
  };
}

function studentName(student: StudentDocument["data"]): string {
  return [student.attributes.given_name, student.attributes.middle_name, student.attributes.family_name]
    .filter(Boolean)
    .join(" ");
}

function shortRef(value: string): string {
  return value.slice(0, 8).toUpperCase();
}

function titleCase(value: string): string {
  return value
    .replaceAll("_", " ")
    .replace(/\b\w/g, (character) => character.toUpperCase());
}

function statusTone(value: string): "success" | "warning" | "danger" | "neutral" {
  if (value === "active") return "success";
  if (value === "withdrawn") return "warning";
  if (value === "graduated") return "neutral";
  return "danger";
}

function formatDate(value: string): string {
  const date = new Date(`${value}T00:00:00Z`);
  if (Number.isNaN(date.valueOf())) return value;
  return new Intl.DateTimeFormat("en-PK", { day: "2-digit", month: "short", year: "numeric", timeZone: "UTC" }).format(date);
}

function errorMessage(error: unknown): string {
  return error instanceof Error ? error.message : "The School API returned an unexpected error.";
}
