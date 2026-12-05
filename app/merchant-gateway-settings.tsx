"use client";
import { useEffect, useRef, useState } from "react";
import type { ConnectedAdmissionsFinanceRuntime } from "./admissions-finance-runtime";

type Profile = { id: string; provider: string; mode: string; status: string; allowed_currencies: string[]; configuration_version: number; verified_at: string | null };

export function MerchantGatewaySettings({ runtime }: { runtime: ConnectedAdmissionsFinanceRuntime }) {
  const [profiles, setProfiles] = useState<Profile[]>([]);
  const [provider, setProvider] = useState("jazzcash");
  const [currency, setCurrency] = useState("PKR");
  const pending = useRef(false);
  const [selected, setSelected] = useState<string | null>(null);
  const [merchant, setMerchant] = useState("");
  const [secret, setSecret] = useState("");
  const [worker, setWorker] = useState("");
  const [confirmed, setConfirmed] = useState(false);
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState(false);
  const [loaded, setLoaded] = useState(false);
  const [error, setError] = useState("");
  async function request(path = "", body?: object) {
    const c = runtime.context;
    const response = await fetch(runtime.baseUrl + "/api/v1/finance/gateway-profiles" + path, {
      method: body ? "POST" : "GET",
      headers: { Accept: "application/json", "Content-Type": "application/json", Authorization: "Bearer " + c.accessToken,
        "X-Tenant-ID": c.tenantId, "X-Institution-ID": c.institutionId, "X-Campus-ID": c.campusId, "X-Academic-Session-ID": c.academicSessionId },
      ...(body ? { body: JSON.stringify(body) } : {}),
    });
    if (!response.ok) throw new Error("Gateway request failed (" + response.status + "). Refresh before retrying.");
    return response.json();
  }
  async function run(path?: string, body?: object) {
    if (pending.current) return;
    pending.current = true;
    setBusy(true); setError(""); setNotice("");
    try {
      if (body) {
        await request(path, body);
        if (path?.endsWith("/credentials")) {
          setSelected(null); setMerchant(""); setSecret(""); setWorker(""); setConfirmed(false);
          setNotice("Credentials replaced. Gateway disabled until independently verified.");
        }
      }
      const result = await request();
      setProfiles(result.data); setLoaded(true);
    } catch (e) { setError(e instanceof Error ? e.message : "Gateway request failed."); }
    finally { pending.current = false; setBusy(false); }
  }
  useEffect(() => { void run(); }, []); // eslint-disable-line react-hooks/exhaustive-deps
  return <section className="panel fin-stack" aria-busy={busy}>
    <h2>Merchant payment settings</h2>
    <p>Sandbox profiles only. Provider credentials and approved adapters are required before activation.</p>
    {notice && <p role="status">{notice}</p>}
    {error && <p role="alert">{error}</p>}
    <button className="button" disabled={busy} onClick={() => void run()}>Refresh</button>
    {busy && <p role="status">Loading gateway settings…</p>}
    {loaded && profiles.length === 0 && <p>No configured gateways.</p>}
    {loaded && <form className="fin-payment-form" onSubmit={e => { e.preventDefault(); void run("", {provider, mode:"sandbox", allowed_currencies:[currency]}); }}>
      <label>Provider<select value={provider} onChange={e => setProvider(e.target.value)}>{["jazzcash","easypaisa","stripe","paypal","2checkout"].map(p => <option key={p}>{p}</option>)}</select></label>
      <label>Currency<input required pattern="[A-Z]{3}" maxLength={3} value={currency} onChange={e => setCurrency(e.target.value.toUpperCase())}/></label>
      <button className="button primary" disabled={busy}>Create disabled profile</button>
    </form>}
    {profiles.map(p => <article key={p.id} className="panel">
      <h3>{p.provider} — {p.mode}</h3><p>{p.status} · {p.allowed_currencies.join(", ")} · Version {p.configuration_version}</p>
      <button className="button" disabled={busy || p.mode !== "sandbox"} onClick={() => { setSelected(p.id); setMerchant(""); setSecret(""); setWorker(""); setConfirmed(false); }}>Provision or rotate credentials</button>
      {selected === p.id && <form className="fin-payment-form" onSubmit={e => { e.preventDefault(); if (!confirmed || pending.current) return; const replacement = secret; setSecret(""); void run("/" + p.id + "/credentials", { configuration_version: p.configuration_version, merchant_reference: merchant, secret: replacement, service_actor_id: worker }); }}>
        <p>Replacement disables the gateway and invalidates previous verification. Existing credentials cannot be viewed.</p>
        <label>Merchant reference<input required maxLength={160} autoComplete="off" value={merchant} onChange={e => setMerchant(e.target.value)} /></label>
        <label>New secret<input required type="password" autoComplete="new-password" minLength={16} maxLength={4096} value={secret} onChange={e => setSecret(e.target.value)} /></label>
        <label>Dedicated service actor UUID<input required pattern="[0-9a-fA-F-]{36}" value={worker} onChange={e => setWorker(e.target.value)} /></label>
        <label><input type="checkbox" checked={confirmed} onChange={e => setConfirmed(e.target.checked)} /> I confirm gateway deactivation and credential replacement.</label>
        <button className="button primary" disabled={busy || !confirmed}>Replace credentials</button>
        <button type="button" className="button" disabled={busy} onClick={() => { setSelected(null); setSecret(""); setMerchant(""); setWorker(""); setConfirmed(false); }}>Cancel</button>
      </form>}
      <button className="button" disabled={busy || p.status !== "active"} onClick={() => void run("/"+p.id+"/transitions", {operation:"disable", configuration_version:p.configuration_version})}>Disable</button>
      <button className="button" disabled={busy || p.status !== "disabled"} onClick={() => void run("/"+p.id+"/transitions", {operation:"verify", configuration_version:p.configuration_version})}>Verify</button>
      <button className="button" disabled={busy || !p.verified_at || p.status !== "disabled"} onClick={() => void run("/"+p.id+"/transitions", {operation:"enable", configuration_version:p.configuration_version})}>Enable</button>
    </article>)}
  </section>;
}
