"use client";

import Link from "next/link";
import { useRef, useState, type FormEvent } from "react";
import { AuthenticationClient, type SchoolTenantContextOption } from "../../../packages/api-contracts/generated/typescript/authentication-client";
import { IdentityAccessClient } from "../../../packages/api-contracts/generated/typescript/identity-access-client";
import { defaultRuntimeBaseUrl } from "../../runtime-origin";
import styles from "../../platform-admin/platform-admin-console.module.css";

type Step = "credentials" | "school" | "authenticator" | "recovery" | "complete";
type PendingStaff = SchoolTenantContextOption & {
  membership: SchoolTenantContextOption["membership"] & { access_state: "mfa_enrollment_required" };
};

function pendingStaff(context: SchoolTenantContextOption): context is PendingStaff {
  return context.membership.role_key !== "tenant_owner"
    && context.membership.access_state === "mfa_enrollment_required";
}

function enrollmentIdOf(value: unknown): string | null {
  if (typeof value !== "object" || value === null || !("id" in value)) return null;
  return typeof value.id === "string" && /^[a-f0-9-]{36}$/i.test(value.id) ? value.id : null;
}

function authenticatorSecret(uri: string): string | null {
  try {
    const url = new URL(uri);
    if (url.protocol !== "otpauth:" || url.hostname !== "totp") return null;
    const secret = url.searchParams.get("secret");
    return secret && /^[A-Z2-7]+$/i.test(secret) ? secret : null;
  } catch {
    return null;
  }
}

export default function FreshSchoolStaffMfaPage() {
  const baseUrl = defaultRuntimeBaseUrl();
  const [step, setStep] = useState<Step>("credentials");
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [schools, setSchools] = useState<PendingStaff[]>([]);
  const [selectedId, setSelectedId] = useState("");
  const [restrictedToken, setRestrictedToken] = useState<string | null>(null);
  const [enrollmentId, setEnrollmentId] = useState<string | null>(null);
  const [activationUri, setActivationUri] = useState<string | null>(null);
  const [otp, setOtp] = useState("");
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [uncertain, setUncertain] = useState(false);
  const submitting = useRef(false);

  async function run(task: () => Promise<void>) {
    if (submitting.current || busy || uncertain) return;
    submitting.current = true;
    setBusy(true);
    setError("");
    try {
      await task();
    } catch {
      setError("The request could not be completed. Check your network and try again if no verification was submitted.");
    } finally {
      submitting.current = false;
      setBusy(false);
    }
  }

  async function discover(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await run(async () => {
      const options = await new AuthenticationClient(baseUrl).discoverSchoolContexts({
        email: email.trim().toLowerCase(), password,
      });
      const pending = options.filter(pendingStaff);
      if (!pending.length) {
        setError("No activated school staff membership awaiting MFA was found. If already enrolled, sign in normally or ask the platform administrator to verify activation.");
        return;
      }
      setSchools(pending);
      setSelectedId(pending.length === 1 ? pending[0].tenant.id : "");
      setStep("school");
    });
  }

  async function begin(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await run(async () => {
      if (!schools.some(school => school.tenant.id === selectedId)) {
        setError("Choose a verified school staff membership.");
        return;
      }
      const authentication = new AuthenticationClient(baseUrl);
      const issued = await authentication.issueToken({
        email: email.trim().toLowerCase(),
        password,
        tenant_id: selectedId,
        device_name: "school-erp-staff-mfa-enrollment",
      });
      // A restricted bootstrap token can enroll MFA, but can never open school data.
      if (issued.tenant_id !== selectedId || !issued.abilities.includes("identity:mfa:enroll")
          || issued.abilities.includes("tenant:access")) {
        await authentication.revokeCurrent(issued.token).catch(() => undefined);
        setError("The school account is not eligible for restricted MFA enrollment.");
        return;
      }
      setRestrictedToken(issued.token);
      setPassword("");
      try {
        const document = await new IdentityAccessClient(baseUrl, {
          accessToken: issued.token, tenantId: selectedId,
        }).beginMfa("totp");
        const id = enrollmentIdOf(document.data);
        const uri = document.meta?.activation_payload;
        if (!id || typeof uri !== "string" || !authenticatorSecret(uri)) {
          setUncertain(true);
          setError("Authenticator enrollment started, but the one-time setup key was not returned. Contact the school administrator; do not restart enrollment blindly.");
          return;
        }
        setEnrollmentId(id);
        setActivationUri(uri);
        setStep("authenticator");
      } catch {
        setUncertain(true);
        setError("The authenticator request may have succeeded. Ask your administrator for a safe reset before trying again.");
      }
    });
  }

  async function verify(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    await run(async () => {
      if (!restrictedToken || !enrollmentId || !/^\d{6}$/.test(otp)) {
        setError("Enter the current six-digit authenticator code.");
        return;
      }
      let document: Awaited<ReturnType<IdentityAccessClient["verifyMfa"]>>;
      try {
        document = await new IdentityAccessClient(baseUrl, {
          accessToken: restrictedToken, tenantId: selectedId,
        }).verifyMfa(enrollmentId, otp);
      } catch (cause) {
        if (cause instanceof Error && /failed with (400|422|429)$/.test(cause.message)) {
          // Laravel validation and rate-limit rejection do not commit MFA
          // verification, so a fresh code can be entered safely.
          setError("The authenticator code was not accepted. Use a current six-digit code and retry when permitted.");
        } else {
          setUncertain(true);
          setError("Verification outcome is uncertain. Do not restart: contact your administrator to confirm MFA status and recovery codes.");
        }
        return;
      }
      setOtp("");
      setActivationUri(null);
      const codes = document.meta?.recovery_codes;
      if (document.meta?.replayed || !Array.isArray(codes) || codes.length !== 10
        || !codes.every(code => typeof code === "string" && /^[A-F0-9]{16}$/.test(code))) {
        setUncertain(true);
        setError("Authenticator status may be verified, but one-time recovery codes are unavailable. Contact the school administrator for an approved recovery process.");
        return;
      }
      setRecoveryCodes(codes);
      setRestrictedToken(null);
      setStep("recovery");
      // Best effort revocation of the short-lived, restricted bootstrap token.
      await new AuthenticationClient(baseUrl).revokeCurrent(restrictedToken).catch(() => undefined);
    });
  }

  async function copyCodes() {
    try {
      await navigator.clipboard.writeText(recoveryCodes.join("\n"));
    } catch {
      setError("Copy was unavailable. Save the displayed recovery codes manually in a secure password manager.");
    }
  }

  return <main className={styles.shell}>
    <header className={styles.header}>
      <div>
        <span className={styles.eyebrow}>REKTRS · School staff security</span>
        <h1>Activate your school authenticator</h1>
        <p>After the platform activates your school, verify your staff account with a time-based authenticator before entering school records.</p>
      </div>
    </header>
    <section className={styles.connectCard} style={{ maxWidth: 730, margin: "0 auto" }}>
      {error && <div className={styles.errorBanner} role="alert">{error}</div>}

      {step === "credentials" && <form onSubmit={discover}>
        <h2>1. Verify your owner credentials</h2>
        <p className={styles.muted}>Only active schools with an staff membership awaiting MFA appear. We do not save your password or token to browser storage.</p>
        <div className={styles.formGrid}>
          <label><span>Email</span><input type="email" autoComplete="username" required value={email}
            disabled={busy} onChange={event => setEmail(event.target.value)} /></label>
          <label><span>Password</span><input type="password" autoComplete="current-password" required value={password}
            disabled={busy} onChange={event => setPassword(event.target.value)} /></label>
        </div>
        <button type="submit" disabled={busy} className={styles.primaryButton}>{busy ? "Checking…" : "Find my school"}</button>
      </form>}

      {step === "school" && <form onSubmit={begin}>
        <h2>2. Choose your activated school</h2>
        <label><span>School</span><select required value={selectedId} disabled={busy || uncertain} onChange={event => setSelectedId(event.target.value)}>
          <option value="">Select school</option>
          {schools.map(school => <option value={school.tenant.id} key={school.tenant.id}>{school.tenant.name}</option>)}
        </select></label>
        <p className={styles.muted}>A ten-minute restricted session will be created for authenticator setup. It cannot access SIS, finance, LMS or school records.</p>
        <button type="submit" disabled={busy || uncertain || !selectedId} className={styles.primaryButton}>{busy ? "Starting…" : "Set up authenticator"}</button>
      </form>}

      {step === "authenticator" && <form onSubmit={verify}>
        <h2>3. Add REKTRS to your authenticator</h2>
        <p>Open your authenticator app (for example Microsoft Authenticator or Google Authenticator), choose manual setup, and enter the one-time key below.</p>
        <label><span>Authenticator setup key</span><input type="text" value={activationUri ? authenticatorSecret(activationUri) ?? "" : ""}
          readOnly autoComplete="off" spellCheck={false} aria-label="One-time authenticator key" /></label>
        <p className={styles.muted}>Keep this key private. It appears only during this enrollment and is never stored in browser storage.</p>
        <label><span>Current six-digit code</span><input inputMode="numeric" type="text" pattern="[0-9]{6}"
          maxLength={6} autoComplete="one-time-code" required value={otp} disabled={busy || uncertain}
          onChange={event => setOtp(event.target.value.replace(/\D/g, "").slice(0, 6))} /></label>
        <button type="submit" disabled={busy || uncertain || otp.length !== 6} className={styles.primaryButton}>{busy ? "Verifying…" : "Verify and generate recovery codes"}</button>
      </form>}

      {step === "recovery" && <div role="status">
        <h2>4. Secure your recovery codes</h2>
        <p>Your authenticator was verified. Save all ten single-use recovery codes in your password manager or an offline safe. They will not be shown again.</p>
        <div className={styles.setupReceipt}>
          <ul>{recoveryCodes.map(code => <li key={code}><code>{code}</code></li>)}</ul>
        </div>
        <button type="button" disabled={busy} onClick={() => void copyCodes()}>Copy recovery codes</button>
        <p><button type="button" className={styles.primaryButton} onClick={() => {
          setRecoveryCodes([]);
          setEmail("");
          setSchools([]);
          setSelectedId("");
          setEnrollmentId(null);
          setStep("complete");
        }}>I securely saved all recovery codes</button></p>
      </div>}

      {step === "complete" && <div role="status">
        <h2>School staff MFA is configured</h2>
        <p>Your restricted enrollment session has ended. Sign in again to open the school workspace with a new authorized token.</p>
        <Link href="/dashboard" className={styles.primaryButton}>Continue to school sign-in</Link>
      </div>}

      <p className={styles.muted}>A claimed identity alone cannot access school data. The platform must activate your tenant, and your school membership must pass MFA. For unavailable or uncertain verification, contact your platform administrator.</p>
    </section>
  </main>;
}
