"use client";

import { useEffect, useRef, useState, type ReactNode } from "react";
import { Medal, Star, Trophy } from "lucide-react";
import { RewardsApiError, type BadgeDefinition, type BadgeIcon, type PointEntry, type RewardsPage } from "../packages/api-contracts/generated/typescript/rewards-client";
import { hasSchoolAbility } from "./school-route-access";
import type { SchoolSession } from "./school-session";

type ReadState<T> = { status: "loading" } | { status: "ready"; data: T } | { status: "error"; message: string };

function useRead<T>(load: (signal: AbortSignal) => Promise<T>, key: string) {
  const [attempt, setAttempt] = useState(0);
  const [result, setResult] = useState<{ key: string; attempt: number; value: ReadState<T> } | null>(null);
  useEffect(() => {
    const controller = new AbortController();
    void load(controller.signal).then(data => {
      if (!controller.signal.aborted) setResult({ key, attempt, value: { status: "ready", data } });
    }).catch((error: unknown) => {
      if (!controller.signal.aborted) setResult({ key, attempt, value: { status: "error", message: error instanceof RewardsApiError ? error.message : "Unable to retrieve rewards. Try again." } });
    });
    return () => controller.abort();
    // The caller supplies a stable operation key; the loader captures that exact intent.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, attempt]);
  const state: ReadState<T> = result?.key === key && result.attempt === attempt ? result.value : { status: "loading" };
  return { state, retry: () => setAttempt(value => value + 1) };
}

function ReadContent<T>({ state, retry, children }: { state: ReadState<T>; retry: () => void; children: (data: T) => ReactNode }) {
  if (state.status === "loading") return <p role="status">Loading rewards…</p>;
  if (state.status === "error") return <div role="alert"><p>{state.message}</p><button type="button" onClick={retry}>Retry</button></div>;
  return <>{children(state.data)}</>;
}

function Pagination<T>({ data, onPage }: { data: RewardsPage<T>; onPage: (page: number) => void }) {
  return <nav className="rewards-pagination" aria-label="Collection pagination">
    <button type="button" disabled={data.meta.current_page <= 1} onClick={() => onPage(data.meta.current_page - 1)}>Previous</button>
    <span>Page {data.meta.current_page} of {data.meta.last_page} · {data.meta.total} records</span>
    <button type="button" disabled={data.meta.current_page >= data.meta.last_page} onClick={() => onPage(data.meta.current_page + 1)}>Next</button>
  </nav>;
}

function Points({ session }: { session: SchoolSession }) {
  const [page, setPage] = useState(1);
  const [student, setStudent] = useState("");
  const [selected, setSelected] = useState("");
  const client = session.clients.rewards;
  const { state, retry } = useRead(signal => client.listPoints({ page, per_page: 25, student_id: student || undefined }, signal), JSON.stringify([page, student]));
  return <section className="rewards-card" aria-label="Point entries">
    <h2>Point entries</h2>
    <p className="rewards-note">Ledger history, not leaderboard rankings.</p>
    {student && <button type="button" onClick={() => { setStudent(""); setSelected(""); setPage(1); }}>Clear student filter</button>}
    <ReadContent state={state} retry={retry}>{data => <>
      {data.data.length === 0 ? <p role="status">No point entries found.</p> : <div className="rewards-table-wrap"><table>
        <thead><tr><th scope="col">Student reference</th><th scope="col">Points</th><th scope="col">Reason</th><th scope="col">Date</th></tr></thead>
        <tbody>{data.data.map(entry => <tr key={entry.id}>
          <td><button type="button" title={entry.attributes.student_id} onClick={() => { setStudent(entry.attributes.student_id); setSelected(""); setPage(1); }}>{entry.attributes.student_id.slice(0, 8)}…</button></td>
          <td><button type="button" aria-label={"View point entry " + entry.id} onClick={() => setSelected(entry.id)}>{entry.attributes.points_delta}</button></td>
          <td>{entry.attributes.reason}</td><td>{new Date(entry.attributes.created_at).toLocaleDateString()}</td>
        </tr>)}</tbody>
      </table></div>}
      <Pagination data={data} onPage={value => { setSelected(""); setPage(value); }} />
    </>}</ReadContent>
    {selected && <PointDetail key={selected} session={session} id={selected} close={() => setSelected("")} />}
  </section>;
}

function PointDetail({ session, id, close }: { session: SchoolSession; id: string; close: () => void }) {
  const { state, retry } = useRead(signal => session.clients.rewards.getPoint(id, signal), id);
  return <section className="rewards-detail" aria-label="Point entry detail">
    <h3>Point entry</h3><button type="button" onClick={close}>Close details</button>
    <ReadContent state={state} retry={retry}>{({ data }: { data: PointEntry }) => <dl>
      <dt>Student reference</dt><dd>{data.attributes.student_id}</dd>
      <dt>Points</dt><dd>{data.attributes.points_delta}</dd>
      <dt>Reason</dt><dd>{data.attributes.reason}</dd>
      <dt>Date</dt><dd>{new Date(data.attributes.created_at).toLocaleString()}</dd>
    </dl>}</ReadContent>
  </section>;
}

function Badges({ session }: { session: SchoolSession }) {
  const [page, setPage] = useState(1);
  const [icon, setIcon] = useState<BadgeIcon | "">("");
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [selected, setSelected] = useState("");
  const { state, retry } = useRead(signal => session.clients.rewards.listBadges({ page, per_page: 24, icon: icon || undefined, q: query || undefined }, signal), JSON.stringify([page, icon, query]));
  const icons = { medal: Medal, trophy: Trophy, star: Star };
  return <section className="rewards-card" aria-label="Badges">
    <h2>Badges</h2>
    <form className="rewards-filters" onSubmit={event => { event.preventDefault(); setSelected(""); setPage(1); setQuery(search.trim()); }}>
      <label>Badge name<input value={search} maxLength={100} onChange={event => setSearch(event.target.value)} /></label>
      <label>Icon<select value={icon} onChange={event => { setIcon(event.target.value as BadgeIcon | ""); setPage(1); setSelected(""); }}>
        <option value="">All icons</option><option value="medal">Medal</option><option value="trophy">Trophy</option><option value="star">Star</option>
      </select></label><button type="submit">Search</button>
    </form>
    <ReadContent state={state} retry={retry}>{data => <>
      {data.data.length === 0 ? <p role="status">No badges found.</p> : <div className="rewards-badge-grid">
        {data.data.map(badge => { const Icon = icons[badge.attributes.icon]; return <button type="button" className="rewards-badge" key={badge.id} onClick={() => setSelected(badge.id)}>
          <span className="rewards-badge-icon">{Icon && <Icon size={22} aria-hidden="true" />}</span><span>{badge.attributes.name}</span>
        </button>; })}
      </div>}
      <Pagination data={data} onPage={value => { setSelected(""); setPage(value); }} />
    </>}</ReadContent>
    {selected && <BadgeDetail key={selected} session={session} id={selected} close={() => setSelected("")} />}
  </section>;
}

function BadgeDetail({ session, id, close }: { session: SchoolSession; id: string; close: () => void }) {
  const { state, retry } = useRead(signal => session.clients.rewards.getBadge(id, signal), id);
  return <section className="rewards-detail" aria-label="Badge definition detail">
    <h3>Badge definition</h3><button type="button" onClick={close}>Close details</button>
    <ReadContent state={state} retry={retry}>{({ data }: { data: BadgeDefinition }) => <dl>
      <dt>Badge name</dt><dd>{data.attributes.name}</dd>
      <dt>Icon</dt><dd>{data.attributes.icon}</dd>
      <dt>Criteria</dt><dd>{data.attributes.criteria}</dd>
    </dl>}</ReadContent>
  </section>;
}

function RewardsCommands({ session, refresh }: { session: SchoolSession; refresh: () => void }) {
  const permitted = (name: string) => (name !== "rewards.badges.manage" || hasSchoolAbility(session.abilities, "role:institution_admin")) && hasSchoolAbility(session.abilities, "permission:" + name);
  const [mode, setMode] = useState<"points" | "badge" | "create">(() => permitted("rewards.points.award") ? "points" : permitted("rewards.badges.award") ? "badge" : "create");
  const [student, setStudent] = useState("");
  const [badge, setBadge] = useState("");
  const [name, setName] = useState("");
  const [icon, setIcon] = useState<BadgeIcon>("medal");
  const [reason, setReason] = useState("");
  const [points, setPoints] = useState(10);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const lock = useRef(false);
  const key = useRef("");
  const [studentPage, setStudentPage] = useState(1);
  const students = useRead(signal => session.clients.rewards.listStudents(studentPage, signal), "reward-students-" + studentPage);
  const badges = useRead(signal => session.clients.rewards.listBadges({ page: 1, per_page: 100 }, signal), "reward-badges");
  const client = session.clients.rewards;
  const choose = (next: typeof mode) => { setMode(next); setMessage(""); key.current = ""; };
  return <section className="rewards-card" aria-label="Rewards actions">
    <h2>Rewards actions</h2>
    <div className="rewards-filters">
      {permitted("rewards.points.award") && <button disabled={busy} onClick={() => choose("points")}>Award Points</button>}
      {permitted("rewards.badges.manage") && <button disabled={busy} onClick={() => choose("create")}>New Badge</button>}
      {permitted("rewards.badges.award") && <button disabled={busy} onClick={() => choose("badge")}>Award Badge</button>}
    </div>
    {permitted(mode === "points" ? "rewards.points.award" : mode === "badge" ? "rewards.badges.award" : "rewards.badges.manage") &&
    <form className="rewards-filters" onChange={() => { key.current = ""; }} onSubmit={async event => {
      event.preventDefault();
      if (lock.current) return;
      lock.current = true; setBusy(true); setMessage("");
      try {
        if (mode === "create") await client.createBadge({ name, icon, criteria: reason });
        else if (mode === "badge") await client.awardBadge({ student_id: student, badge_definition_id: badge, reason });
        else { key.current ||= crypto.randomUUID(); await client.awardPoints({ student_id: student, points, reason }, key.current); }
        key.current = ""; setMessage("Saved successfully."); setReason(""); setName(""); setStudent(""); setBadge(""); refresh(); badges.retry();
      } catch (error) { setMessage(error instanceof Error ? error.message : "Save failed."); }
      finally { lock.current = false; setBusy(false); }
    }}>
      {mode === "create" ? <>
        <label>Badge Name<input required maxLength={120} value={name} disabled={busy} onChange={e => setName(e.target.value)} /></label>
        <label>Icon<select value={icon} disabled={busy} onChange={e => setIcon(e.target.value as BadgeIcon)}><option value="medal">Medal</option><option value="trophy">Trophy</option><option value="star">Star</option></select></label>
      </> : <ReadContent state={students.state} retry={students.retry}>{data => <><label>Student<select required value={student} disabled={busy} onChange={e => setStudent(e.target.value)}><option value="">Select student</option>{data.data.map(row => <option key={row.id} value={row.id}>{row.attributes.student_number} · {row.attributes.given_name} {row.attributes.family_name}</option>)}</select></label>{data.data.length === 0 && <p>No eligible students.</p>}<Pagination data={data} onPage={value => { if (!busy) { setStudent(""); key.current = ""; setStudentPage(value); } }} /></>}</ReadContent>}
      {mode === "points" && <label>Points<input type="number" required min={1} max={1000000} value={points} disabled={busy} onChange={e => setPoints(Number(e.target.value))} /></label>}
      {mode === "badge" && <ReadContent state={badges.state} retry={badges.retry}>{data => <label>Badge<select required value={badge} disabled={busy} onChange={e => setBadge(e.target.value)}><option value="">Select badge</option>{data.data.map(row => <option key={row.id} value={row.id}>{row.attributes.name}</option>)}</select></label>}</ReadContent>}
      <label>{mode === "create" ? "Criteria" : "Reason"}<input required maxLength={250} value={reason} disabled={busy} onChange={e => setReason(e.target.value)} /></label>
      <button type="submit" disabled={busy || !reason.trim() || (mode === "create" ? !name.trim() : !student || (mode === "badge" && !badge))}>{busy ? "Saving…" : "Save"}</button>
    </form>}
    {message && <p role="status">{message}</p>}
  </section>;
}

function Leaderboard({ session }: { session: SchoolSession }) {
  const { state, retry } = useRead(signal => session.clients.rewards.getLeaderboard(signal), "leaderboard");
  return <section className="rewards-card"><h2>Leaderboard</h2><ReadContent state={state} retry={retry}>{data => data.data.length === 0 ? <p>No rankings yet.</p> : <div className="rewards-table-wrap"><table><thead><tr><th>Rank</th><th>Student</th><th>Points</th></tr></thead><tbody>{data.data.map(row => <tr key={row.student_id}><td>{row.rank}</td><td>{row.student_name}</td><td>{row.total_points}</td></tr>)}</tbody></table></div>}</ReadContent></section>;
}

function BadgeAwards({ session }: { session: SchoolSession }) {
  const [page, setPage] = useState(1);
  const { state, retry } = useRead(signal => session.clients.rewards.listBadgeAwards(page, signal), String(page));
  return <section className="rewards-card"><h2>Badge awards</h2><ReadContent state={state} retry={retry}>{data => <>{data.data.length === 0 ? <p>No badge awards yet.</p> : <ul>{data.data.map(row => <li key={row.id}>{row.attributes.badge_name ?? row.attributes.badge_definition_id} · {row.attributes.student_id} · {row.attributes.reason}</li>)}</ul>}<Pagination data={data} onPage={setPage} /></>}</ReadContent></section>;
}

export default function SchoolRewardsWorkspace({ session }: { session: SchoolSession }) {
  const allowed = (permission: string) => (hasSchoolAbility(session.abilities, "role:institution_admin") || (hasSchoolAbility(session.abilities, "role:teacher") && permission !== "rewards.badges.manage")) && hasSchoolAbility(session.abilities, "permission:" + permission);
  const [revision, setRevision] = useState(0);
  return <div className="school-rewards-workspace">
    {["rewards.points.award", "rewards.badges.manage", "rewards.badges.award"].some(allowed) && <RewardsCommands session={session} refresh={() => setRevision(value => value + 1)} />}
    {allowed("rewards.leaderboard.read") && <Leaderboard key={"leaderboard-" + revision} session={session} />}
    {allowed("rewards.badges.read") && <BadgeAwards key={"awards-" + revision} session={session} />}
    {allowed("rewards.points.read") && <Points key={revision} session={session} />}
    {allowed("rewards.badges.read") && <Badges key={revision} session={session} />}
  </div>;
}
