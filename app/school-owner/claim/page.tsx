"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { defaultRuntimeBaseUrl } from "../../runtime-origin";
import styles from "../../platform-admin/platform-admin-console.module.css";

type ClaimFields = {
  tenant_id: string;
  invitation_id: string;
  invitation_token: string;
  email: string;
  name: string;
  password: string;
};

export default function FreshSchoolOwnerClaimPage() {
  const [fields, setFields] = useState<ClaimFields>({
    tenant_id: "", invitation_id: "", invitation_token: "", email: "", name: "", password: "",
  });
  useEffect(() => {
    const timer = window.setTimeout(() => {
      const values = new URLSearchParams(window.location.hash.slice(1));
      const tenant_id = values.get("tenant_id");
      const invitation_id = values.get("invitation_id");
      const invitation_token = values.get("invitation_token");
      if (tenant_id && invitation_id && invitation_token) {
        setFields(current => ({ ...current, tenant_id, invitation_id, invitation_token }));
        window.history.replaceState(null, "", window.location.pathname);
      }
    }, 0);
    return () => window.clearTimeout(timer);
  }, []);
  const [busy, setBusy] = useState(false);
  const [confirmed, setConfirmed] = useState(false);
  const [uncertain, setUncertain] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const locked = useRef(false);

  function update(key: keyof ClaimFields, value: string) {
    setFields(current => ({ ...current, [key]: value }));
    setError(null);
  }

  async function claim(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (locked.current || busy || confirmed || uncertain) return;
    locked.current = true;
    setBusy(true);
    setError(null);

    try {
      const response = await fetch(`${defaultRuntimeBaseUrl()}/api/v1/auth/fresh-school-owner/claim`, {
        method: "POST",
        cache: "no-store",
        headers: { accept: "application/json", "content-type": "application/json" },
        body: JSON.stringify({ ...fields, email: fields.email.trim().toLowerCase(), name: fields.name.trim() }),
      });
      if (!response.ok) {
        if ([400, 404, 422, 429].includes(response.status)) {
          setError(response.status === 429
            ? "Too many attempts. Try again later."
            : "The school owner claim could not be accepted. Check the invitation and verified account details.");
        } else {
          setUncertain(true);
          setError("The claim outcome is uncertain. Contact your school onboarding administrator; do not submit again.");
        }
        return;
      }
      setConfirmed(true);
      setFields({ tenant_id: "", invitation_id: "", invitation_token: "", email: "", name: "", password: "" });
    } catch {
      setUncertain(true);
      setError("The claim outcome is uncertain. Contact your school onboarding administrator before retrying.");
    } finally {
      locked.current = false;
      setBusy(false);
    }
  }

  const labels: Array<{ key: keyof ClaimFields; label: string; type: string; autoComplete?: string }> = [
    { key: "tenant_id", label: "School ID", type: "text" },
    { key: "invitation_id", label: "Invitation ID", type: "text" },
    { key: "invitation_token", label: "One-time owner invitation token", type: "password", autoComplete: "off" },
    { key: "email", label: "Invited email address", type: "email", autoComplete: "email" },
    { key: "name", label: "Your full name", type: "text", autoComplete: "name" },
    { key: "password", label: "Create password or verify your existing password", type: "password", autoComplete: "new-password" },
  ];

  return <main className={styles.shell}>
    <header className={styles.header}>
      <div>
        <span className={styles.eyebrow}>REKTRS · Fresh school onboarding</span>
        <h1>Claim your school owner account</h1>
        <p>Only the owner invited during provisioning can claim this school. Enter the credentials supplied through your verified private invitation channel.</p>
      </div>
    </header>
    <section className={styles.connectCard} style={{ maxWidth: 720, margin: "0 auto" }}>
      {confirmed ? <div role="status" className={styles.setupReceipt}>
        <strong>School owner identity verified.</strong>
        <p><button type="button" className={styles.primaryButton} onClick={() => window.location.assign("/school-owner/mfa")}>Continue with MFA after school activation</button></p>
        <p>Your membership is pending MFA. Once your school is independently activated, sign in with the school ID and configure your authenticator. You cannot access school records before activation and MFA.</p>
      </div> : <form onSubmit={claim}>
        <h2>Verify your invitation</h2>
        <p className={styles.muted}>New passwords must have at least 14 characters with upper/lowercase letters, a number and a symbol. Existing accounts must supply their current password.</p>
        {error && <div role="alert" className={styles.errorBanner}>{error}</div>}
        <div className={styles.formGrid}>
          {labels.map(item => <label key={item.key}><span>{item.label}</span>
            <input required type={item.type} minLength={item.key === "password" ? 14 : undefined}
              maxLength={item.key === "password" ? 255 : item.key === "name" ? 120 : item.key === "email" ? 254 : undefined}
              autoComplete={item.autoComplete} value={fields[item.key]} disabled={busy || uncertain}
              onChange={event => update(item.key, event.target.value)} />
          </label>)}
        </div>
        <button type="submit" className={styles.primaryButton} disabled={busy || uncertain}> {busy ? "Verifying…" : "Claim school owner account"} </button>
      </form>}
      <p className={styles.muted}>Your invitation token is used for this request only and is not stored in browser storage. The portal never creates student or family records during onboarding.</p>
    </section>
  </main>;
}
