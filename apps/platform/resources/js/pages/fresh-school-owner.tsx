"use client";

import { Link } from "@inertiajs/react";
import { useEffect, useRef, useState, type FormEvent } from "react";
import {
  beginOwnerMfa, claimSchoolOwner, issueOwnerMfaToken, ownerTotpSecret,
  revokeOwnerMfaToken, verifyOwnerMfa,
  type LimitedOwnerSession, type PendingMfaEnrollment,
} from "../lib/owner-onboarding-api";

type Stage = "claim" | "setup" | "login" | "enroll" | "verify" | "complete";
const uuid = /^[a-f0-9-]{36}$/i;

export default function FreshSchoolOwner() {
  const [stage, setStage] = useState<Stage>("claim");
  const [tenantId, setTenantId] = useState("");
  const [invitationId, setInvitationId] = useState("");
  const [invitationToken, setInvitationToken] = useState("");
  const [email, setEmail] = useState("");
  const [name, setName] = useState("");
  const [password, setPassword] = useState("");
  const [code, setCode] = useState("");
  const [session, setSession] = useState<LimitedOwnerSession | null>(null);
  const [enrollment, setEnrollment] = useState<PendingMfaEnrollment | null>(null);
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [uncertain, setUncertain] = useState(false);
  const [error, setError] = useState("");
  const pending = useRef(false);
  const liveSession = useRef<LimitedOwnerSession | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => {
      const values = new URLSearchParams(window.location.hash.slice(1));
      const tenant = values.get("tenant_id");
      const invitation = values.get("invitation_id");
      const secret = values.get("invitation_token");
      if (tenant && invitation && secret) {
        setTenantId(tenant); setInvitationId(invitation); setInvitationToken(secret);
        window.history.replaceState(null, "", window.location.pathname);
      }
    }, 0);
    return () => window.clearTimeout(timer);
  }, []);

  useEffect(() => () => {
    if (liveSession.current) void revokeOwnerMfaToken(liveSession.current);
  }, []);

  function resumeMfa() {
    if (pending.current) return;
    const previous = liveSession.current;
    liveSession.current = null;
    if (previous) void revokeOwnerMfaToken(previous);
    setSession(null);
    setEnrollment(null);
    setRecoveryCodes([]);
    setCode("");
    setPassword("");
    setInvitationToken("");
    setInvitationId("");
    setError("");
    setUncertain(false);
    setStage("login");
  }

  function showError(value: unknown, fallback: string) {
    setError(value instanceof Error ? value.message : fallback);
  }

  async function claim(event: FormEvent) {
    event.preventDefault();
    if (pending.current || uncertain || !uuid.test(tenantId) || !uuid.test(invitationId)) return;
    pending.current = true; setBusy(true); setError("");
    try {
      await claimSchoolOwner({
        tenant_id: tenantId, invitation_id: invitationId,
        invitation_token: invitationToken, email: email.trim().toLowerCase(),
        name: name.trim(), password,
      });
      setInvitationToken(""); setInvitationId(""); setPassword("");
      setStage("setup");
    } catch (reason) {
      if (reason instanceof Error && /request could not be completed/i.test(reason.message)) setUncertain(true);
      showError(reason, "Could not verify owner invitation.");
    } finally { pending.current = false; setBusy(false); }
  }

  async function login(event: FormEvent) {
    event.preventDefault();
    if (pending.current || !uuid.test(tenantId)) return;
    pending.current = true; setBusy(true); setError("");
    try {
      const issued = await issueOwnerMfaToken({ tenant_id: tenantId, email, password });
      liveSession.current = issued; setSession(issued); setPassword("");
      setStage("enroll");
    } catch (reason) { showError(reason, "Unable to issue MFA setup session."); }
    finally { pending.current = false; setBusy(false); }
  }

  async function begin(event: FormEvent) {
    event.preventDefault();
    if (pending.current || !session) return;
    pending.current = true; setBusy(true); setError("");
    try {
      const result = await beginOwnerMfa(session);
      setEnrollment(result); setStage("verify");
    } catch (reason) { showError(reason, "Unable to start MFA enrollment."); }
    finally { pending.current = false; setBusy(false); }
  }

  async function verify(event: FormEvent) {
    event.preventDefault();
    if (pending.current || !session || !enrollment) return;
    pending.current = true; setBusy(true); setError("");
    try {
      const result = await verifyOwnerMfa(session, enrollment.id, code);
      setCode(""); setEnrollment(null); setRecoveryCodes(result.recoveryCodes);
      setStage("complete");
      await revokeOwnerMfaToken(session);
      liveSession.current = null; setSession(null);
    } catch (reason) { showError(reason, "MFA challenge was not verified."); }
    finally { pending.current = false; setBusy(false); }
  }

  return <main className="min-h-screen bg-slate-950 p-5 text-slate-100 sm:p-10">
    <section className="mx-auto max-w-xl rounded-2xl border border-slate-700 bg-slate-900 p-6 shadow-2xl sm:p-9">
      <p className="text-xs font-semibold uppercase tracking-widest text-violet-300">REKTRS · New school</p>
      <h1 className="mt-3 text-3xl font-semibold">School owner onboarding</h1>
      <p className="mt-3 text-sm leading-6 text-slate-300">Claim your invited school account, set up your classes before activation, and complete authenticator verification after independent approval. Normal school access remains blocked before activation.</p>
      <div role="status" className="mt-5 rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Step: {stage === "claim" ? "Verify invitation" : stage === "setup" ? "Configure your school" : stage === "login" ? "Sign in after activation" : stage === "enroll" ? "Prepare authenticator" : stage === "verify" ? "Verify authenticator" : "MFA verified"}</div>
      {error && <p role="alert" className="mt-4 rounded-lg border border-red-800 bg-red-950 p-3 text-sm">{error}</p>}
      {stage === "claim" && <form onSubmit={claim} className="mt-6 space-y-4">
        <label className="block text-sm">School ID<input required aria-label="School ID" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={tenantId} onChange={e => setTenantId(e.target.value)}/></label>
        <label className="block text-sm">Invitation ID<input required aria-label="Invitation ID" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={invitationId} onChange={e => setInvitationId(e.target.value)}/></label>
        <label className="block text-sm">One-time invitation token<input required type="password" autoComplete="off" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={invitationToken} onChange={e => setInvitationToken(e.target.value)}/></label>
        <label className="block text-sm">Invited email<input required type="email" autoComplete="email" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={email} onChange={e => setEmail(e.target.value)}/></label>
        <label className="block text-sm">Full name<input required minLength={2} maxLength={120} autoComplete="name" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={name} onChange={e => setName(e.target.value)}/></label>
        <label className="block text-sm">New or existing password<input required type="password" minLength={14} autoComplete="new-password" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={password} onChange={e => setPassword(e.target.value)}/></label>
        <button disabled={busy || uncertain} className="rounded-lg bg-violet-500 px-5 py-3 font-semibold text-slate-950 disabled:opacity-50">{busy ? "Verifying…" : "Claim owner account"}</button>
        <button type="button" disabled={busy} onClick={resumeMfa} className="ml-3 rounded-lg border border-slate-600 px-4 py-3 text-sm">Already claimed? Continue with MFA</button>
        {uncertain && <p role="alert" className="text-sm text-amber-200">The request outcome is uncertain. Ask your onboarding administrator to confirm it before resubmitting.</p>}
      </form>}
      {stage === "login" && <form onSubmit={login} className="mt-6 space-y-4">
        <p className="text-sm text-slate-300">Owner claim accepted. After independent school activation, enter the password to obtain a temporary MFA-only session. This session cannot access school data.</p>
        <label className="block text-sm">School ID<input required aria-label="Claimed school ID" value={tenantId} onChange={e => setTenantId(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" /></label>
        <label className="block text-sm">Owner email<input required type="email" autoComplete="email" value={email} onChange={e => setEmail(e.target.value)} className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" /></label>
        <label className="block text-sm">Account password<input required type="password" autoComplete="current-password" minLength={14} className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={password} onChange={e => setPassword(e.target.value)}/></label>
        <button disabled={busy} className="rounded-lg bg-violet-500 px-5 py-3 font-semibold text-slate-950 disabled:opacity-50">Sign in for MFA setup</button>
      </form>}
      {stage === "setup" && <div className="mt-6 space-y-4 rounded-xl border border-blue-400/30 bg-blue-950/40 p-5">
        <h2 className="text-xl font-semibold">Owner account claimed</h2>
        <p className="text-sm leading-6 text-slate-300">You can now configure your initial academic year, classes and sections yourself. School activation remains subject to separate platform review.</p>
        <Link href={`/school/academic-setup?school=${encodeURIComponent(tenantId)}`} className="inline-flex rounded-xl bg-blue-500 px-5 py-3 font-semibold text-white">Set up my school academics</Link>
        <p className="text-xs text-slate-400">Keep this link for later. You will re-enter your owner credentials; no password or invitation secret is added to the URL.</p>
        <button type="button" onClick={() => setStage("login")} className="block text-sm font-semibold text-blue-200 underline">My school is activated — continue to MFA</button>
      </div>}
      {stage === "enroll" && <form onSubmit={begin} className="mt-6 space-y-4">
        <p className="text-sm text-slate-300">This is a short-lived restricted session. Register your authenticator now; other school operations remain blocked.</p>
        <button disabled={busy} className="rounded-lg bg-violet-500 px-5 py-3 font-semibold text-slate-950 disabled:opacity-50">Create authenticator secret</button>
      </form>}
      {stage === "verify" && enrollment && <form onSubmit={verify} className="mt-6 space-y-4">
        <p className="text-sm text-slate-300">Add this account to your authenticator using the secret below, then enter its current six-digit code. Keep the secret private.</p>
        <label className="block text-sm">Authenticator secret<input readOnly aria-label="Authenticator secret" className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3 font-mono" value={ownerTotpSecret(enrollment.activationPayload)}/></label>
        <label className="block text-sm">6-digit code<input required inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 p-3" value={code} onChange={e => setCode(e.target.value)}/></label>
        <button disabled={busy} className="rounded-lg bg-violet-500 px-5 py-3 font-semibold text-slate-950 disabled:opacity-50">Verify MFA</button>
        <button type="button" disabled={busy} onClick={resumeMfa} className="ml-3 rounded-lg border border-slate-600 px-4 py-3 text-sm">Restart MFA setup</button>
      </form>}
      {stage === "complete" && <section className="mt-6 space-y-4" role="status">
        <h2 className="text-xl font-semibold text-emerald-300">Authenticator verified</h2>
        {recoveryCodes.length > 0 ? <>
          <p className="text-sm text-amber-200">Save these one-time recovery codes offline now. They cannot be retrieved again. Do not share them or store them in screenshots.</p>
          <ul className="grid grid-cols-2 gap-2" aria-label="One-time recovery codes">{recoveryCodes.map((value, index) => <li className="rounded border border-slate-700 bg-slate-800 p-2 font-mono text-sm" key={index}>{value}</li>)}</ul>
          <button className="rounded-lg border border-slate-600 px-4 py-2 text-sm" onClick={() => setRecoveryCodes([])} type="button">I have saved the codes securely</button>
        </> : <div className="space-y-4"><p className="text-sm text-slate-300">MFA setup is recorded. Sign in again to enter your activated school.</p><Link href="/school/get-started" className="inline-flex rounded-lg bg-blue-600 px-5 py-3 font-semibold text-white">Open school workspace</Link></div>}
      </section>}
      <p className="mt-8 text-xs leading-5 text-slate-400">Passwords, tokens and recovery codes are kept in memory only. Closing this page clears them. This form does not import existing school data.</p>
    </section>
  </main>;
}
