"use client";

import { useMemo, useRef, useState } from "react";
import {
  type PlatformOverview,
  type PlatformPlan,
  type PlatformTenant,
} from "../../packages/api-contracts/generated/typescript/platform-admin-client";
import {
  connectPlatformAdminRuntime,
  type ConnectedPlatformAdminRuntime,
} from "../platform-admin-runtime";
import { defaultRuntimeBaseUrl } from "../runtime-origin";
import styles from "./platform-admin-console.module.css";
import FreshSchoolSetup from "./fresh-school-setup";

type ConnectionState = "disconnected" | "connecting" | "connected" | "error";
type Credentials = { baseUrl: string; email: string; password: string; mfaCode: string };

const initialCredentials: Credentials = {
  baseUrl: defaultRuntimeBaseUrl(),
  email: "",
  password: "",
  mfaCode: "",
};

export default function PlatformAdminConsole() {
  const [credentials, setCredentials] = useState(initialCredentials);
  const [connection, setConnection] = useState<ConnectionState>("disconnected");
  const [runtime, setRuntime] = useState<ConnectedPlatformAdminRuntime | null>(null);
  const [overview, setOverview] = useState<PlatformOverview | null>(null);
  const [tenants, setTenants] = useState<PlatformTenant[]>([]);
  const [plans, setPlans] = useState<PlatformPlan[]>([]);
  const [selectedTenant, setSelectedTenant] = useState<PlatformTenant | null>(null);
  const [query, setQuery] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [detailLoading, setDetailLoading] = useState(false);
  const sessionEpoch = useRef(0);
  const detailEpoch = useRef(0);

  const filteredTenants = useMemo(() => {
    const needle = query.trim().toLowerCase();
    if (!needle) return tenants;
    return tenants.filter((tenant) =>
      `${tenant.legal_name} ${tenant.slug} ${tenant.status} ${tenant.plan.name} ${tenant.data_region}`
        .toLowerCase()
        .includes(needle),
    );
  }, [query, tenants]);

  const activeTenantCount = overview?.tenants.by_status.active ?? 0;
  const onboardingTenantCount = (overview?.tenants.by_status.onboarding ?? 0) + (overview?.tenants.by_status.trial ?? 0);

  async function loadPortfolio(connected: ConnectedPlatformAdminRuntime, epoch = sessionEpoch.current) {
    const [nextOverview, nextTenants, nextPlans] = await Promise.all([
      connected.overview(),
      connected.tenants({ limit: 50 }),
      connected.plans(),
    ]);
    if (epoch !== sessionEpoch.current) return;
    setOverview(nextOverview);
    setTenants(nextTenants.tenants);
    setPlans(nextPlans);
  }

  async function connect() {
    const epoch = ++sessionEpoch.current;
    setConnection("connecting");
    setError(null);
    setSelectedTenant(null);
    try {
      const connected = await connectPlatformAdminRuntime(credentials);
      await loadPortfolio(connected, epoch);
      if (epoch !== sessionEpoch.current) { await connected.disconnect(); return; }
      setRuntime(connected);
      setConnection("connected");
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
    } catch (reason) {
      if (epoch !== sessionEpoch.current) return;
      setRuntime(null);
      setOverview(null);
      setTenants([]);
      setPlans([]);
      setConnection("error");
      setError(reason instanceof Error ? reason.message : "Platform connection failed.");
    }
  }

  async function refresh() {
    if (!runtime) return;
    const epoch = sessionEpoch.current;
    const detail = ++detailEpoch.current;
    setRefreshing(true);
    setError(null);
    try {
      await loadPortfolio(runtime, epoch);
      if (selectedTenant) {
        const updated = await runtime.tenant(selectedTenant.id);
        if (epoch === sessionEpoch.current && detail === detailEpoch.current) setSelectedTenant(updated);
      }
    } catch (reason) {
      if (epoch === sessionEpoch.current) setError(reason instanceof Error ? reason.message : "Platform refresh failed.");
    } finally {
      if (epoch === sessionEpoch.current) setRefreshing(false);
    }
  }

  async function inspectTenant(tenant: PlatformTenant) {
    if (!runtime) return;
    const epoch = sessionEpoch.current;
    const detail = ++detailEpoch.current;
    setSelectedTenant(null);
    setDetailLoading(true);
    setError(null);
    try {
      const updated = await runtime.tenant(tenant.id);
      if (epoch === sessionEpoch.current && detail === detailEpoch.current) setSelectedTenant(updated);
    } catch (reason) {
      if (epoch === sessionEpoch.current && detail === detailEpoch.current) setError(reason instanceof Error ? reason.message : "Tenant detail failed to load.");
    } finally {
      if (epoch === sessionEpoch.current && detail === detailEpoch.current) setDetailLoading(false);
    }
  }

  async function disconnect() {
    const connected = runtime;
    const epoch = ++sessionEpoch.current;
    detailEpoch.current++;
    setDetailLoading(false);
    setRefreshing(false);
    setRuntime(null);
    setOverview(null);
    setTenants([]);
    setPlans([]);
    setSelectedTenant(null);
    setConnection("disconnected");
    setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
    if (!connected) return;
    try {
      await connected.disconnect();
      if (epoch === sessionEpoch.current) setError(null);
    } catch {
      if (epoch === sessionEpoch.current) setError("The local session was cleared, but the server token could not be confirmed as revoked.");
    }
  }

  return (
    <main className={styles.shell}>
      <header className={styles.header}>
        <div>
          <span className={styles.eyebrow}>School ERP · Platform control plane</span>
          <h1>Platform Administration</h1>
          <p>Live tenant, plan, subscription, entitlement and onboarding truth under PostgreSQL RLS.</p>
        </div>
        <div className={styles.headerActions}>
          <span className={`${styles.status} ${styles[connection]}`}><span />{connection === "connected" ? "Connected" : connection === "connecting" ? "Connecting" : connection === "error" ? "Connection error" : "Disconnected"}</span>
          {runtime && <button className={styles.secondaryButton} onClick={disconnect}>Disconnect</button>}
        </div>
      </header>

      {error && <div role="alert" className={styles.errorBanner}>{error}</div>}

      {!runtime && (
        <section className={styles.connectGrid}>
          <article className={styles.connectCard}>
            <div className={styles.cardHeading}>
              <div><span className={styles.kicker}>Verified operator access</span><h2>Sign in to Platform Administration</h2></div>
              <span className={styles.secureBadge}>MFA required</span>
            </div>
            <p className={styles.muted}>Credentials and the issued platform token stay in memory only. Tenant-bound tokens are rejected.</p>
            <div className={styles.formGrid}>
              <label><span>Platform email</span><input type="email" value={credentials.email} onChange={(event) => setCredentials((current) => ({ ...current, email: event.target.value }))} placeholder="owner@example.com" autoComplete="username" /></label>
              <label><span>Password</span><input type="password" value={credentials.password} onChange={(event) => setCredentials((current) => ({ ...current, password: event.target.value }))} autoComplete="current-password" /></label>
              <label><span>MFA code</span><input inputMode="numeric" value={credentials.mfaCode} onChange={(event) => setCredentials((current) => ({ ...current, mfaCode: event.target.value }))} placeholder="123456" autoComplete="one-time-code" /></label>
            </div>
            <button className={styles.primaryButton} onClick={connect} disabled={connection === "connecting"}>{connection === "connecting" ? "Signing in…" : "Sign in"}</button>
          </article>

          <aside className={styles.assuranceCard}>
            <span className={styles.kicker}>Control boundary</span>
            <h2>What this console can read</h2>
            <ul>
              <li><strong>Global roots</strong><span>Tenant and plan portfolio</span></li>
              <li><strong>RLS-scoped detail</strong><span>Institutions, campuses and entitlements</span></li>
              <li><strong>Commercial status</strong><span>Subscription state without provider customer IDs</span></li>
              <li><strong>Onboarding evidence</strong><span>Status and steps without checksums or actor hashes</span></li>
              <li><strong>Audit summary</strong><span>Actions only; no before/after payloads or metadata</span></li>
            </ul>
          </aside>
        </section>
      )}

      {runtime && overview && (
        <>
          <section className={styles.metrics}>
            <Metric label="Tenants" value={overview.tenants.total} detail={`${activeTenantCount} active`} />
            <Metric label="Onboarding / trial" value={onboardingTenantCount} detail="live root status" />
            <Metric label="Plans" value={overview.plans.total} detail={`${overview.plans.active} active`} />
            <Metric label="Loaded portfolio" value={tenants.length} detail={`token expires ${formatDate(runtime.expiresAt)}`} />
          </section>

          <section className={styles.workspaceGrid}>
            <article className={styles.tenantCard}>
              <div className={styles.cardHeading}>
                <div><span className={styles.kicker}>Live tenant portfolio</span><h2>Institutions</h2></div>
                <button className={styles.secondaryButton} onClick={refresh} disabled={refreshing}>{refreshing ? "Refreshing…" : "Refresh"}</button>
              </div>
              <label className={styles.searchBox}><span>Search</span><input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Name, slug, plan, status or region" /></label>
              <div className={styles.tableWrap}>
                <table>
                  <thead><tr><th>Tenant</th><th>Plan</th><th>Status</th><th>Institutions</th><th>Campuses</th><th>Entitlements</th><th>Subscription</th><th /></tr></thead>
                  <tbody>
                    {filteredTenants.map((tenant) => (
                      <tr key={tenant.id}>
                        <td><strong>{tenant.legal_name}</strong><small>{tenant.slug} · {tenant.data_region}</small></td>
                        <td>{tenant.plan.name}</td><td><StatusPill value={tenant.status} /></td>
                        <td>{tenant.portfolio?.institution_count ?? "—"}</td><td>{tenant.portfolio?.campus_count ?? "—"}</td>
                        <td>{tenant.portfolio ? `${tenant.portfolio.entitlements.enabled}/${tenant.portfolio.entitlements.total}` : "—"}</td>
                        <td>{tenant.portfolio?.subscription?.status ?? "—"}</td>
                        <td><button className={styles.linkButton} onClick={() => inspectTenant(tenant)}>Inspect</button></td>
                      </tr>
                    ))}
                    {filteredTenants.length === 0 && <tr><td colSpan={8} className={styles.empty}>No tenants match this filter.</td></tr>}
                  </tbody>
                </table>
              </div>
            </article>

            <aside className={styles.planCard}>
              <div className={styles.cardHeading}><div><span className={styles.kicker}>Plan catalogue</span><h2>Commercial plans</h2></div></div>
              <div className={styles.planList}>{plans.map((plan) => <div key={plan.id}><span><strong>{plan.name}</strong><small>{plan.code}</small></span><span><b>{plan.tenant_count}</b><small>tenants</small></span></div>)}</div>
              <div className={styles.boundaryNote}>Provider customer/subscription IDs, audit payloads, actor identities and onboarding checksums are intentionally withheld by the API.</div>
            </aside>
          </section>

          {detailLoading && <p role="status">Loading selected school setup…</p>}
          {selectedTenant && <TenantDetail key={selectedTenant.id} tenant={selectedTenant} runtime={runtime}
            onRefresh={(updated) => { detailEpoch.current++; setSelectedTenant((current) => current?.id === updated.id ? updated : current); }}
            onClose={() => { detailEpoch.current++; setSelectedTenant(null); }} />}
        </>
      )}
    </main>
  );
}

function Metric({ label, value, detail }: { label: string; value: number; detail: string }) {
  return <article className={styles.metric}><span>{label}</span><strong>{value}</strong><small>{detail}</small></article>;
}

function StatusPill({ value }: { value: string }) {
  const normalized = value.toLowerCase();
  const tone = normalized === "active" || normalized === "completed" ? styles.good : normalized.includes("onboard") || normalized === "trial" || normalized.includes("progress") ? styles.warn : styles.neutral;
  return <span className={`${styles.pill} ${tone}`}>{value}</span>;
}

function TenantDetail({ tenant, runtime, onRefresh, onClose }: { tenant: PlatformTenant; runtime: ConnectedPlatformAdminRuntime; onRefresh: (tenant: PlatformTenant) => void; onClose: () => void }) {
  const portfolio = tenant.portfolio;
  return (
    <section className={styles.detailPanel}>
      <div className={styles.detailHeader}><div><span className={styles.kicker}>Tenant detail</span><h2>{tenant.legal_name}</h2><p>{tenant.slug} · {tenant.data_region} · {tenant.timezone}</p></div><button className={styles.secondaryButton} onClick={onClose}>Close</button></div>
      <div className={styles.detailMetrics}>
        <Metric label="Institutions" value={portfolio?.institution_count ?? 0} detail="RLS scoped" />
        <Metric label="Campuses" value={portfolio?.campus_count ?? 0} detail="RLS scoped" />
        <Metric label="Entitlements" value={portfolio?.entitlements.enabled ?? 0} detail={`${portfolio?.entitlements.total ?? 0} configured`} />
        <Metric label="Onboarding blockers" value={portfolio?.onboarding?.blocking_item_count ?? 0} detail={portfolio?.onboarding?.status ?? "not started"} />
      </div>
      <div className={styles.detailGrid}>
        <article><h3>Institution & campus structure</h3>{(portfolio?.institutions ?? []).map((institution) => <div className={styles.row} key={institution.id}><span><strong>{institution.name}</strong><small>{institution.locale} · {institution.timezone}</small></span><StatusPill value={institution.status} /></div>)}{(portfolio?.campuses ?? []).map((campus) => <div className={styles.row} key={campus.id}><span><strong>{campus.name}</strong><small>{campus.code} · {campus.timezone}</small></span><StatusPill value={campus.status} /></div>)}</article>
        <article><h3>Entitlements</h3>{(portfolio?.feature_entitlements ?? []).map((entitlement) => <div className={styles.row} key={entitlement.feature_key}><span><strong>{entitlement.feature_key}</strong><small>{entitlement.source}</small></span><span className={`${styles.pill} ${entitlement.enabled ? styles.good : styles.neutral}`}>{entitlement.enabled ? "Enabled" : "Disabled"}</span></div>)}</article>
        <article><h3>Onboarding</h3>{(portfolio?.onboarding_steps ?? []).map((step) => <div className={styles.row} key={step.step_key}><span><strong>{step.step_key}</strong><small>{step.template_version ?? "default template"}</small></span><StatusPill value={step.status} /></div>)}</article>
        <article><h3>Recent audit actions</h3>{(portfolio?.recent_audit_actions ?? []).map((event) => <div className={styles.row} key={event.id}><span><strong>{event.action}</strong><small>{event.aggregate_type} · {formatDate(event.occurred_at)}</small></span></div>)}</article>
      </div>
      <FreshSchoolSetup tenant={tenant} runtime={runtime} onRefresh={onRefresh} />
    </section>
  );
}

function formatDate(value: string | null) {
  if (!value) return "—";
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString(undefined, { dateStyle: "medium", timeStyle: "short" });
}
