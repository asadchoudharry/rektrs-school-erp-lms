"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import type { PlatformTenant } from "../../packages/api-contracts/generated/typescript/platform-admin-client";
import type { FreshSetupReceipt, FreshSetupStep, FreshSetupStepRequest } from "../../packages/api-contracts/generated/typescript/platform-fresh-setup-client";
import type { ConnectedPlatformAdminRuntime } from "../platform-admin-runtime";
import styles from "./platform-admin-console.module.css";

const labels: Record<string, string> = {
  organization: "Organization", region_locale: "Region and locale", commercial_contract: "Commercial contract",
  fresh_database: "Fresh database", owner_identity: "Owner identity", academic_setup: "Academic setup", launch_readiness: "Launch readiness",
};
const validChecksum = (value: string) => /^[a-f0-9]{64}$/.test(value.trim());

export default function FreshSchoolSetup({ tenant, runtime, onRefresh }: {
  tenant: PlatformTenant;
  runtime: ConnectedPlatformAdminRuntime;
  onRefresh: (tenant: PlatformTenant) => void;
}) {
  const setup = tenant.portfolio?.fresh_setup;
  const [step, setStep] = useState<FreshSetupStep>("academic_setup");
  const [ownerEmail, setOwnerEmail] = useState("");
  const [ownerInvite, setOwnerInvite] = useState<{ invitationId: string; token: string } | null>(null);
  const [stepChecksum, setStepChecksum] = useState("");
  const [reference, setReference] = useState("");
  const [readinessChecksum, setReadinessChecksum] = useState("");
  const [approvalChecksum, setApprovalChecksum] = useState("");
  const [confirmedApproval, setConfirmedApproval] = useState(false);
  const [busy, setBusy] = useState(false);
  const [requiresRefresh, setRequiresRefresh] = useState(false);
  const [activationSubmitted, setActivationSubmitted] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [receipt, setReceipt] = useState<string | null>(null);
  const lock = useRef(false);
  const mounted = useRef(true);
  const activationKey = useRef<string | null>(null);
  const stepIntent = useRef<{ signature: string; input: FreshSetupStepRequest } | null>(null);
  useEffect(() => { mounted.current = true; return () => { mounted.current = false; }; }, []);

  async function refresh() {
    if (lock.current) return;
    lock.current = true;
    setBusy(true);
    setError(null);
    try {
      const updated = await runtime.tenant(tenant.id);
      if (mounted.current) { onRefresh(updated); setRequiresRefresh(false); }
    } catch {
      if (mounted.current) setError("Could not refresh this school. Your entered evidence is preserved.");
    } finally {
      lock.current = false;
      if (mounted.current) setBusy(false);
    }
  }

  async function submit(operation: () => Promise<FreshSetupReceipt>, label: string) {
    if (lock.current || requiresRefresh) return;
    lock.current = true;
    setBusy(true);
    setError(null);
    setReceipt(null);
    let accepted = false;
    try {
      const result = await operation();
      accepted = true;
      if (!mounted.current) return;
      setReceipt(`${label} ${result.meta?.replayed ? "already recorded" : "recorded"}. Reference: ${result.data.id}.`);
      const updated = await runtime.tenant(tenant.id);
      if (!mounted.current) return;
      onRefresh(updated);
      if (label === "Setup evidence") { setStepChecksum(""); setReference(""); stepIntent.current = null; }
      setConfirmedApproval(false);
    } catch (reason) {
      if (mounted.current) {
        setRequiresRefresh(true);
        setError(accepted
        ? "The server recorded your action, but its refreshed state could not be loaded. Refresh before another action."
        : `${reason instanceof Error ? reason.message : "Request could not be confirmed."} Refresh setup before retrying.`);
      }
    } finally {
      lock.current = false;
      if (mounted.current) setBusy(false);
    }
  }

  if (!setup) return <article className={styles.setupPanel}><h3>Fresh school setup</h3><p>This school has no fresh setup contract. New schools use fresh onboarding; historical runs are read only here.</p></article>;
  const selectedStep = setup.recordable_steps.includes(step) ? step : undefined;

  function recordStep(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!selectedStep || !validChecksum(stepChecksum)) return;
    const signature = JSON.stringify([selectedStep, stepChecksum.trim(), reference.trim()]);
    if (stepIntent.current?.signature !== signature) stepIntent.current = { signature, input: {
      step_key: selectedStep, evidence_checksum: stepChecksum.trim(), completed_at: new Date().toISOString(),
      evidence_summary: { verification_reference: reference.trim() },
    } };
    const input = stepIntent.current.input;
    void submit(() => runtime.recordFreshSetupStep(tenant.id, input), "Setup evidence");
  }

  function requestActivation(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!validChecksum(readinessChecksum) || !setup?.can_request_activation) return;
    activationKey.current ??= `fresh-setup-${crypto.randomUUID()}`;
    const requestKey = activationKey.current;
    setActivationSubmitted(true);
    void submit(() => runtime.requestFreshActivation(tenant.id, requestKey, readinessChecksum.trim()), "Activation request");
  }

  async function inviteOwner(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (lock.current || requiresRefresh || !ownerEmail.trim()) return;
    lock.current = true;
    setBusy(true);
    setError(null);
    setOwnerInvite(null);
    try {
      const result = await runtime.inviteFreshSchoolOwner(tenant.id, {
        invitation_key: `fresh-owner-${crypto.randomUUID()}`,
        email: ownerEmail.trim().toLowerCase(),
        expires_at: new Date(Date.now() + 48 * 3600 * 1000).toISOString(),
      });
      if (!mounted.current) return;
      if (result.meta.invitation_token) setOwnerInvite({ invitationId: result.data.id, token: result.meta.invitation_token });
      const updated = await runtime.tenant(tenant.id);
      if (mounted.current) onRefresh(updated);
    } catch (reason) {
      if (mounted.current) { setError(reason instanceof Error ? reason.message : "Owner invitation failed."); setRequiresRefresh(true); }
    } finally { lock.current = false; if (mounted.current) setBusy(false); }
  }

  return <article className={styles.setupPanel} aria-busy={busy}>
    <div className={styles.cardHeading}><div><span className={styles.kicker}>Persisted school setup</span><h3>Fresh school setup</h3></div><button className={styles.secondaryButton} onClick={refresh} disabled={busy}>{busy ? "Updating…" : "Refresh setup"}</button></div>
    <p className={styles.muted}>Complete verified setup evidence for {tenant.legal_name}. A separate authorized platform approver activates the school.</p>
    {error && <div role="alert" className={styles.errorBanner}>{error}</div>}
    {receipt && <p role="status" className={styles.setupReceipt}>{receipt}</p>}
    <ol className={styles.setupSteps}>{setup.required_steps.map((key) => <li key={key}><span>{labels[key] ?? key}</span><strong>{setup.completed_steps.includes(key) ? "Recorded" : "Pending"}</strong></li>)}</ol>
    <p className={styles.boundaryNote}>{setup.activated ? "School activated. Create new school records through native admissions and enrollment; legacy imports remain disabled."
      : setup.empty_database_verified ? "Current school records are empty and match provisioning evidence. Legacy imports are disabled."
      : "Empty-data evidence could not be verified. Activation remains blocked; refresh and review the school setup."}</p>

    {!setup.activated && !setup.owner_claimed && <section className={styles.setupForm}>
      <h4>Verify and invite the school owner</h4>
      <p className={styles.muted}>The recipient must match the owner email locked at provisioning. The owner claims the account through a one-time token; owner identity cannot be marked complete with a manually entered hash.</p>
      {setup.can_invite_owner && <form onSubmit={inviteOwner}>
        <fieldset disabled={busy || requiresRefresh} className={styles.formGrid}>
          <label><span>Provisioned owner email</span><input type="email" required maxLength={254} autoComplete="email" value={ownerEmail} onChange={event => setOwnerEmail(event.target.value)}/></label>
        </fieldset>
        <button className={styles.primaryButton} disabled={busy || requiresRefresh || !ownerEmail.trim()}>Issue one-time owner claim</button>
      </form>}
      {ownerInvite && <p role="status" className={styles.setupReceipt}>One-time owner claim credentials issued. Invitation ID: {ownerInvite.invitationId}. Token: <code>{ownerInvite.token}</code>. Deliver securely to the verified owner; the token cannot be retrieved again. Owner claim endpoint: /api/v1/auth/fresh-school-owner/claim.</p>}
    </section>}
    {setup.recordable_steps.length > 0 && <form onSubmit={recordStep} className={styles.setupForm}>
      <h4>Record reviewed setup evidence</h4><fieldset disabled={busy || requiresRefresh} className={styles.formGrid}>
        <label><span>Setup step</span><select value={selectedStep ?? ""} onChange={(event) => { setStep(event.target.value as FreshSetupStep); setStepChecksum(""); setReference(""); stepIntent.current = null; }}><option value="" disabled>Choose a pending step</option>{setup.recordable_steps.map((key) => <option key={key} value={key}>{labels[key]}</option>)}</select></label>
        <label><span>Verification reference</span><input required maxLength={120} value={reference} onChange={(event) => setReference(event.target.value)} placeholder="Reviewed verification record" /></label>
        <label><span>Evidence fingerprint (SHA-256)</span><input required pattern="[a-f0-9]{64}" maxLength={64} value={stepChecksum} onChange={(event) => setStepChecksum(event.target.value)} autoComplete="off" /></label>
      </fieldset><button className={styles.primaryButton} disabled={busy || requiresRefresh || !selectedStep || !reference.trim() || !validChecksum(stepChecksum)}>Record evidence</button>
      <p className={styles.muted}>Record evidence only after verifying this step. Saved evidence is locked by the server.</p>
    </form>}

    {setup.can_request_activation && <form onSubmit={requestActivation} className={styles.setupForm}>
      <h4>Request independent activation</h4><fieldset disabled={busy || requiresRefresh} className={styles.formGrid}>
        <label><span>Reviewed readiness fingerprint (SHA-256)</span><input required pattern="[a-f0-9]{64}" maxLength={64} value={readinessChecksum} readOnly={activationSubmitted} onChange={(event) => setReadinessChecksum(event.target.value)} autoComplete="off" /></label>
      </fieldset><button className={styles.primaryButton} disabled={busy || requiresRefresh || !validChecksum(readinessChecksum)}>Request activation review</button>
    </form>}

    {!setup.activated && !setup.activation_ready && <p className={styles.muted}>Activation needs all seven verified steps, zero blockers and current empty-data evidence.</p>}
    {setup.activation_requests.map((request) => <section className={styles.setupRequest} key={request.id}>
      <h4>Activation review · {request.status.replaceAll("_", " ")}</h4><p className={styles.muted}>Reference: {request.id}</p>
      {request.can_approve ? <form onSubmit={(event) => { event.preventDefault(); if (confirmedApproval && validChecksum(approvalChecksum)) void submit(() => runtime.approveFreshActivation(tenant.id, request.id, approvalChecksum.trim()), "Activation approval"); }}>
        <fieldset disabled={busy || requiresRefresh} className={styles.formGrid}>
          <label><span>Approval evidence fingerprint (SHA-256)</span><input required pattern="[a-f0-9]{64}" maxLength={64} value={approvalChecksum} onChange={(event) => setApprovalChecksum(event.target.value)} autoComplete="off" /></label>
          <label className={styles.approvalCheck}><input type="checkbox" checked={confirmedApproval} onChange={(event) => setConfirmedApproval(event.target.checked)} /><span>I reviewed the setup and approve activation of {tenant.legal_name}.</span></label>
        </fieldset><button className={styles.primaryButton} disabled={busy || requiresRefresh || !confirmedApproval || !validChecksum(approvalChecksum)}>Approve school activation</button>
      </form> : request.status === "pending_approval" && <p className={styles.boundaryNote}>A separate authorized approver must review this request. This identity cannot approve it.</p>}
    </section>)}
  </article>;
}
