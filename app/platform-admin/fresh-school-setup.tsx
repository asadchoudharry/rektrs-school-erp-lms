"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import type { PlatformTenant } from "../../packages/api-contracts/generated/typescript/platform-admin-client";
import type { FreshSetupReceipt, NativeAcademicSetupInput } from "../../packages/api-contracts/generated/typescript/platform-fresh-setup-client";
import type { ConnectedPlatformAdminRuntime } from "../platform-admin-runtime";
import styles from "./platform-admin-console.module.css";

const labels: Record<string, string> = {
  organization: "Organization", region_locale: "Region and locale", commercial_contract: "Commercial contract",
  fresh_database: "Fresh database", owner_identity: "Owner identity", academic_setup: "Academic setup", launch_readiness: "Launch readiness",
};
const validChecksum = (value: string) => /^[a-f0-9]{64}$/.test(value.trim());

type SectionDraft = { id: string; code: string; name: string; capacity: string };
type ClassDraft = { id: string; code: string; name: string; sections: SectionDraft[] };
const initialClasses: ClassDraft[] = [{
  id: "initial-class", code: "GRADE-1", name: "Grade 1",
  sections: [{ id: "initial-section", code: "A", name: "Section A", capacity: "30" }],
}];


export default function FreshSchoolSetup({ tenant, runtime, onRefresh }: {
  tenant: PlatformTenant;
  runtime: ConnectedPlatformAdminRuntime;
  onRefresh: (tenant: PlatformTenant) => void;
}) {
  const setup = tenant.portfolio?.fresh_setup;
  const [session, setSession] = useState({ code: "", name: "", starts_on: "", ends_on: "" });
  const [program, setProgram] = useState({ code: "PRIMARY", name: "Primary School" });
  const [academicClasses, setAcademicClasses] = useState<ClassDraft[]>(initialClasses);
  const [ownerEmail, setOwnerEmail] = useState("");
  const [ownerInvite, setOwnerInvite] = useState<{ invitationId: string; token: string } | null>(null);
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

  function configureAcademics(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!setup?.can_configure_academics || academicClasses.length === 0 || academicClasses.length > 12) return;
    if (!session.starts_on || !session.ends_on || session.ends_on <= session.starts_on) {
      setError("The academic end date must be after the start date.");
      return;
    }
    const codes = academicClasses.map(item => item.code.trim().toLowerCase());
    if (new Set(codes).size !== codes.length || academicClasses.some(item =>
      !item.sections.length || item.sections.length > 4 ||
      new Set(item.sections.map(section => section.code.trim().toLowerCase())).size !== item.sections.length)) {
      setError("Class codes and sections must be unique in their respective groups.");
      return;
    }
    const input: NativeAcademicSetupInput = {
      session: { ...session, code: session.code.trim(), name: session.name.trim() },
      program: { code: program.code.trim(), name: program.name.trim() },
      classes: academicClasses.map(item => ({
        code: item.code.trim(), name: item.name.trim(),
        sections: item.sections.map(section => ({
          code: section.code.trim(), name: section.name.trim(),
          capacity: section.capacity ? Number(section.capacity) : null,
        })),
      })),
    };
    void submit(() => runtime.configureFreshAcademics(tenant.id, input), "Academic configuration");
  }

  function verifyLaunch(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!setup?.can_verify_launch) return;
    void submit(() => runtime.verifyFreshLaunch(tenant.id), "Launch preflight");
  }

  function updateClass(id: string, values: Partial<Pick<ClassDraft, "code" | "name">>) {
    setAcademicClasses(items => items.map(item => item.id === id ? { ...item, ...values } : item));
  }

  function updateSection(classId: string, id: string, values: Partial<Omit<SectionDraft, "id">>) {
    setAcademicClasses(items => items.map(item => item.id !== classId ? item : {
      ...item, sections: item.sections.map(section => section.id === id ? { ...section, ...values } : section),
    }));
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
    {setup.can_configure_academics && <form onSubmit={configureAcademics} className={styles.setupForm}>
      <h4>1. Configure the school's academic structure</h4>
      <p className={styles.muted}>Create real academic records for the onboarding campus. Dates, program, classes and sections will be persisted atomically and verified by the server. No learners are added.</p>
      <fieldset disabled={busy || requiresRefresh}>
        <div className={styles.formGrid}>
          <label><span>Academic year code</span><input required pattern="[A-Za-z0-9_-]+" minLength={2} maxLength={40} placeholder="2026-27" value={session.code} onChange={e => setSession(v => ({ ...v, code: e.target.value }))}/></label>
          <label><span>Academic year name</span><input required minLength={3} maxLength={120} placeholder="Academic Year 2026–2027" value={session.name} onChange={e => setSession(v => ({ ...v, name: e.target.value }))}/></label>
          <label><span>Starts on</span><input required type="date" value={session.starts_on} onChange={e => setSession(v => ({ ...v, starts_on: e.target.value }))}/></label>
          <label><span>Ends on</span><input required type="date" min={session.starts_on || undefined} value={session.ends_on} onChange={e => setSession(v => ({ ...v, ends_on: e.target.value }))}/></label>
          <label><span>Program code</span><input required pattern="[A-Za-z0-9_-]+" minLength={2} maxLength={40} value={program.code} onChange={e => setProgram(v => ({ ...v, code: e.target.value }))}/></label>
          <label><span>Program name</span><input required minLength={3} maxLength={140} value={program.name} onChange={e => setProgram(v => ({ ...v, name: e.target.value }))}/></label>
        </div>
        {academicClasses.map((item, index) => <section key={item.id} className={styles.setupRequest}>
          <div className={styles.cardHeading}><h4>Class {index + 1}</h4><button className={styles.secondaryButton} type="button" disabled={academicClasses.length === 1} onClick={() => setAcademicClasses(v => v.filter(row => row.id !== item.id))}>Remove class</button></div>
          <div className={styles.formGrid}>
            <label><span>Class code</span><input required pattern="[A-Za-z0-9_-]+" maxLength={40} value={item.code} onChange={e => updateClass(item.id, { code: e.target.value })}/></label>
            <label><span>Class name</span><input required minLength={2} maxLength={120} value={item.name} onChange={e => updateClass(item.id, { name: e.target.value })}/></label>
          </div>
          {item.sections.map((section, sectionIndex) => <div key={section.id} className={styles.formGrid}>
            <label><span>Section {sectionIndex + 1} code</span><input required pattern="[A-Za-z0-9_-]+" maxLength={40} value={section.code} onChange={e => updateSection(item.id, section.id, { code: e.target.value })}/></label>
            <label><span>Section name</span><input required maxLength={120} value={section.name} onChange={e => updateSection(item.id, section.id, { name: e.target.value })}/></label>
            <label><span>Capacity (optional)</span><input type="number" min={1} max={1000} value={section.capacity} onChange={e => updateSection(item.id, section.id, { capacity: e.target.value })}/></label>
            <button className={styles.secondaryButton} type="button" disabled={item.sections.length === 1} onClick={() => setAcademicClasses(v => v.map(row => row.id !== item.id ? row : { ...row, sections: row.sections.filter(x => x.id !== section.id) }))}>Remove section</button>
          </div>)}
          <button className={styles.secondaryButton} type="button" disabled={item.sections.length >= 4} onClick={() => setAcademicClasses(v => v.map(row => row.id !== item.id ? row : { ...row, sections: [...row.sections, { id: crypto.randomUUID(), code: "", name: "", capacity: "" }] }))}>Add section</button>
        </section>)}
        <div className={styles.formGrid}><button className={styles.secondaryButton} type="button" disabled={academicClasses.length >= 12} onClick={() => setAcademicClasses(v => [...v, { id: crypto.randomUUID(), code: "", name: "", sections: [{ id: crypto.randomUUID(), code: "A", name: "Section A", capacity: "" }] }])}>Add class</button></div>
        <button className={styles.primaryButton} disabled={busy || requiresRefresh}>Save and verify academic setup</button>
      </fieldset>
    </form>}
    {setup.academic_configuration && <section className={styles.setupForm}>
      <h4>Persisted academic configuration</h4>
      <p className={styles.muted}>{setup.academic_configuration.session.name} · {setup.academic_configuration.program.name} · {setup.academic_configuration.class_count} classes · {setup.academic_configuration.section_count} sections</p>
      <ul>{setup.academic_configuration.classes.map(item => <li key={item.id}>{item.name}: {item.sections.map(section => section.name).join(", ")}</li>)}</ul>
    </section>}
    {setup.academic_integrity === false && <p className={styles.errorBanner} role="alert">Academic records no longer match locked onboarding evidence. Do not activate this school; investigate the drift.</p>}
    {setup.can_verify_launch && <form onSubmit={verifyLaunch} className={styles.setupForm}>
      <h4>2. Run internal launch preflight</h4>
      <p className={styles.muted}>Checks owner identity, persisted academics, fresh learner database, subscription, entitlements and zero blockers. External email, DNS, provider and browser acceptance remain separate.</p>
      <button className={styles.primaryButton} disabled={busy || requiresRefresh}>Verify launch readiness</button>
    </form>}
    {setup.completed_steps.includes("launch_readiness") && <p className={styles.setupReceipt} role="status">Internal launch preflight recorded. Independent platform approval is still required before the school can log in.</p>}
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
