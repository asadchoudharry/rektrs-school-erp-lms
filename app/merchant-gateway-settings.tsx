"use client";
import { useCallback, useEffect, useState } from "react";
import type { ConnectedAdmissionsFinanceRuntime } from "./admissions-finance-runtime";

type Profile = { id: string; provider: string; mode: string; status: string; allowed_currencies: string[]; configuration_version: number; verified_at: string | null; system_actor_id: string; credentials_configured: boolean };

export function MerchantGatewaySettings({ runtime }: { runtime: ConnectedAdmissionsFinanceRuntime }) {
  const [profiles, setProfiles] = useState<Profile[]>([]);
  const [provider, setProvider] = useState("jazzcash");
  const [currency, setCurrency] = useState("PKR");
  const [busy, setBusy] = useState(false);
  const [loaded, setLoaded] = useState(false);
  const [error, setError] = useState("");
  const [credentialsProfile, setCredentialsProfile] = useState<string | null>(null);
  const [merchant, setMerchant] = useState("");
  const [secret, setSecret] = useState("");
  const [workerId, setWorkerId] = useState("");
  const [oneTimeToken, setOneTimeToken] = useState("");
  const request = useCallback(async (path = "", body?: object) => {
    const c = runtime.context;
    const response = await fetch(runtime.baseUrl + "/api/v1/finance/gateway-profiles" + path, {
      method: body ? "POST" : "GET",
      headers: { Accept: "application/json", "Content-Type": "application/json", Authorization: "Bearer " + c.accessToken,
        "X-Tenant-ID": c.tenantId, "X-Institution-ID": c.institutionId, "X-Campus-ID": c.campusId, "X-Academic-Session-ID": c.academicSessionId },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok) throw new Error("Gateway request failed (" + response.status + "). Refresh before retrying.");
    return response.json();
  }, [runtime]);
  async function run(path?: string, body?: object) {
    setBusy(true); setError("");
    try {
      if (body) {
        const response = await request(path, body);
        if (path?.endsWith('/service-actors')) { setOneTimeToken(response.data.token); setWorkerId(response.data.service_actor_id); }
        if (path?.endsWith('/credentials')) { setCredentialsProfile(null); setSecret(''); setMerchant(''); setWorkerId(''); }
      }
      const result = await request();
      setProfiles(result.data); setLoaded(true);
    } catch (e) { setError(e instanceof Error ? e.message : "Gateway request failed."); }
    finally { setBusy(false); }
  }
  useEffect(() => {
    let active = true;
    const timer = window.setTimeout(async () => {
      setBusy(true);
      setError("");
      setLoaded(false);
      try {
        const result = await request();
        if (active) { setProfiles(result.data); setLoaded(true); }
      } catch (cause) {
        if (active) setError(cause instanceof Error ? cause.message : "Gateway request failed.");
      } finally {
        if (active) setBusy(false);
      }
    }, 0);
    return () => { active = false; window.clearTimeout(timer); };
  }, [request]);
  return <section className="panel fin-stack" aria-busy={busy}>
    <h2>Merchant payment settings</h2>
    <p>Sandbox profiles only. Provider credentials and approved adapters are required before activation.</p>
    {error && <p role="alert">{error}</p>}
    <button className="button" disabled={busy} onClick={() => void run()}>Refresh</button>
    {busy && <p role="status">Loading gateway settings…</p>}
    {loaded && profiles.length === 0 && <p>No configured gateways.</p>}
    {loaded && <form className="fin-payment-form" onSubmit={e => { e.preventDefault(); void run("", {provider, mode:"sandbox", allowed_currencies:[currency]}); }}>
      <label>Provider<select value={provider} onChange={e => setProvider(e.target.value)}>{["jazzcash","easypaisa","stripe","paypal","2checkout"].map(p => <option key={p}>{p}</option>)}</select></label>
      <label>Currency<input required pattern="[A-Z]{3}" maxLength={3} value={currency} onChange={e => setCurrency(e.target.value.toUpperCase())}/></label>
      <button className="button primary" disabled={busy}>Create disabled profile</button>
    </form>}
    {oneTimeToken && <section className="panel" role="status"><h3>Service token — shown once</h3><input readOnly type="password" value={oneTimeToken} aria-label="One-time gateway service token" /><button type="button" onClick={() => { void navigator.clipboard.writeText(oneTimeToken).then(() => setOneTimeToken('')).catch(() => setError('Copy failed. Token remains available.')); }}>Copy token and close</button></section>}
    {profiles.map(p => <article key={p.id} className="panel">
      <h3>{p.provider} — {p.mode}</h3><p>{p.status} · {p.allowed_currencies.join(", ")} · Version {p.configuration_version}</p>
      <button className="button" disabled={busy || p.mode !== "sandbox"} onClick={() => { setSecret(''); setMerchant(''); setWorkerId(p.system_actor_id); setCredentialsProfile(credentialsProfile === p.id ? null : p.id); }}>{p.credentials_configured ? 'Replace credentials' : 'Configure credentials'}</button>
      {credentialsProfile === p.id && <form className="fin-payment-form" onSubmit={e => { e.preventDefault(); void run("/"+p.id+"/credentials", {configuration_version:p.configuration_version, merchant_reference:merchant, secret, service_actor_id:workerId}); }}><label>Merchant reference<input required maxLength={160} value={merchant} onChange={e=>setMerchant(e.target.value)} /></label><label>New secret<input required type="password" minLength={16} maxLength={4096} autoComplete="new-password" value={secret} onChange={e=>setSecret(e.target.value)} /></label><label>Bound service actor<input required readOnly value={workerId} /></label><button className="button primary" disabled={busy || !workerId}>Save encrypted credentials</button></form>}
      <button className="button" disabled={busy || p.status !== "active"} onClick={() => void run("/"+p.id+"/transitions", {operation:"disable", configuration_version:p.configuration_version})}>Disable</button>
      <button className="button" disabled={busy || p.status !== "disabled"} onClick={() => { if (window.confirm('Issue a new service token? Previous tokens for this actor will be revoked.')) void run("/"+p.id+"/service-actors", {configuration_version:p.configuration_version}); }}>Issue service actor token</button>
      <button className="button" disabled={busy || p.status !== "disabled" || !p.credentials_configured} onClick={() => void run("/"+p.id+"/transitions", {operation:"verify", configuration_version:p.configuration_version})}>Verify</button>
      <button className="button" disabled={busy || !p.verified_at || p.status !== "disabled"} onClick={() => void run("/"+p.id+"/transitions", {operation:"enable", configuration_version:p.configuration_version})}>Enable</button>
    </article>)}
  </section>;
}
