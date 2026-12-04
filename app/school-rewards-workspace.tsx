"use client";

import { useEffect, useState, type ReactNode } from "react";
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

export default function SchoolRewardsWorkspace({ session }: { session: SchoolSession }) {
  const allowed = (permission: string) => hasSchoolAbility(session.abilities, "role:institution_admin") && hasSchoolAbility(session.abilities, "permission:" + permission);
  return <div className="school-rewards-workspace">
    {allowed("rewards.points.read") && <Points session={session} />}
    {allowed("rewards.badges.read") && <Badges session={session} />}
  </div>;
}
