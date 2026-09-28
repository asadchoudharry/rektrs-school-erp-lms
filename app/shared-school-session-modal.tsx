"use client";

import { Cable, CircleAlert, LoaderCircle, LockKeyhole, X } from "lucide-react";
import { useMemo, useState } from "react";
import type { SchoolTenantContextOption } from "../packages/api-contracts/generated/typescript/authentication-client";
import {
  autoSelectSchoolContext,
  initialSchoolCredentials,
  selectionExists,
  type SchoolContextSelection,
  type SchoolSession,
  type SchoolSessionCredentials,
  useSchoolSession,
} from "./school-session";

type ConnectionStep = "credentials" | "context";

type SharedSchoolSessionModalProps = {
  open: boolean;
  onClose: () => void;
  onConnected?: (session: SchoolSession) => Promise<void> | void;
};

const emptySelection: SchoolContextSelection = {
  tenantId: "",
  institutionId: "",
  campusId: "",
  academicSessionId: "",
};

export default function SharedSchoolSessionModal({
  open,
  onClose,
  onConnected,
}: SharedSchoolSessionModalProps) {
  const { discover, connect } = useSchoolSession();
  const [credentials, setCredentials] = useState<SchoolSessionCredentials>(initialSchoolCredentials);
  const [contexts, setContexts] = useState<SchoolTenantContextOption[]>([]);
  const [selection, setSelection] = useState<SchoolContextSelection>(emptySelection);
  const [step, setStep] = useState<ConnectionStep>("credentials");
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState("");

  const readyContexts = useMemo(
    () => contexts.filter((context) => context.membership.access_state === "ready"),
    [contexts],
  );
  const tenant = readyContexts.find((context) => context.tenant.id === selection.tenantId);
  const institution = tenant?.institutions.find((item) => item.id === selection.institutionId);
  const campus = institution?.campuses.find((item) => item.id === selection.campusId);

  if (!open) return null;

  const updateCredential = (key: keyof SchoolSessionCredentials, value: string) => {
    setCredentials((current) => ({ ...current, [key]: value }));
  };

  const discoverContexts = async (event: React.FormEvent) => {
    event.preventDefault();
    setLoading(true);
    setError("");
    try {
      const discovered = await discover(credentials);
      const ready = discovered.filter((context) => context.membership.access_state === "ready");
      if (ready.length === 0) {
        const requiresMfa = discovered.some((context) => context.membership.access_state !== "ready");
        throw new Error(requiresMfa
          ? "This account requires MFA enrollment or verification before a school workspace can be opened."
          : "No authorized school context is available for this account.");
      }
      setContexts(discovered);
      const automatic = autoSelectSchoolContext(discovered);
      setSelection(automatic ?? {
        tenantId: ready[0]?.tenant.id ?? "",
        institutionId: "",
        campusId: "",
        academicSessionId: "",
      });
      setStep("context");
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Unable to discover authorized school contexts.");
    } finally {
      setLoading(false);
    }
  };

  const connectSelected = async (event: React.FormEvent) => {
    event.preventDefault();
    setLoading(true);
    setError("");
    try {
      if (!selectionExists(contexts, selection)) {
        throw new Error("Select an authorized institution, campus and academic session.");
      }
      const connected = await connect(credentials, selection);
      setCredentials((current) => ({ ...current, password: "", mfaCode: "" }));
      setError("");
      await onConnected?.(connected);
      onClose();
    } catch (cause) {
      setError(cause instanceof Error ? cause.message : "Unable to open the selected school workspace.");
    } finally {
      setLoading(false);
    }
  };

  const chooseTenant = (tenantId: string) => {
    setSelection({ tenantId, institutionId: "", campusId: "", academicSessionId: "" });
  };
  const chooseInstitution = (institutionId: string) => {
    setSelection((current) => ({ ...current, institutionId, campusId: "", academicSessionId: "" }));
  };
  const chooseCampus = (campusId: string) => {
    const selectedCampus = institution?.campuses.find((item) => item.id === campusId);
    const currentSessions = selectedCampus?.academic_sessions.filter((item) => item.is_current) ?? [];
    const academicSessionId = currentSessions.length === 1
      ? currentSessions[0].id
      : selectedCampus?.academic_sessions.length === 1
        ? selectedCampus.academic_sessions[0].id
        : "";
    setSelection((current) => ({ ...current, campusId, academicSessionId }));
  };

  return <div className="modal-layer sis-modal-layer" role="dialog" aria-modal="true" aria-label="Connect shared school session">
    <button className="modal-backdrop" onClick={onClose} aria-label="Close school connection" />
    <form className="sis-modal sis-runtime-modal" onSubmit={step === "credentials" ? discoverContexts : connectSelected}>
      <div className="sis-modal-head">
        <span><Cable size={20} /></span>
        <div>
          <strong>{step === "credentials" ? "Connect school workspace" : "Select authorized school context"}</strong>
          <small>One in-memory sign-in is reused across SIS, academics, finance, LMS, operations and care modules.</small>
        </div>
        <button type="button" onClick={onClose} aria-label="Close"><X size={18} /></button>
      </div>

      {step === "credentials" ? <div className="sis-form-grid">
        <label className="wide"><span>Laravel API URL</span><input required value={credentials.baseUrl} onChange={(event) => updateCredential("baseUrl", event.target.value)} placeholder="https://school-api.example.com" /></label>
        <label><span>Email</span><input required type="email" autoComplete="username" value={credentials.email} onChange={(event) => updateCredential("email", event.target.value)} /></label>
        <label><span>Password</span><input required type="password" autoComplete="current-password" value={credentials.password} onChange={(event) => updateCredential("password", event.target.value)} /></label>
        <label className="wide"><span>MFA code</span><input inputMode="numeric" autoComplete="one-time-code" value={credentials.mfaCode ?? ""} onChange={(event) => updateCredential("mfaCode", event.target.value)} placeholder="If required" /></label>
      </div> : <div className="sis-form-grid">
        <label className="wide"><span>School / tenant</span><select required value={selection.tenantId} onChange={(event) => chooseTenant(event.target.value)}><option value="">Select school</option>{readyContexts.map((context) => <option value={context.tenant.id} key={context.tenant.id}>{context.tenant.name} · {context.membership.role_key}</option>)}</select></label>
        <label className="wide"><span>Institution</span><select required value={selection.institutionId} onChange={(event) => chooseInstitution(event.target.value)} disabled={!tenant}><option value="">Select institution</option>{tenant?.institutions.map((item) => <option value={item.id} key={item.id}>{item.name}</option>)}</select></label>
        <label><span>Campus</span><select required value={selection.campusId} onChange={(event) => chooseCampus(event.target.value)} disabled={!institution}><option value="">Select campus</option>{institution?.campuses.map((item) => <option value={item.id} key={item.id}>{item.name} · {item.code}</option>)}</select></label>
        <label><span>Academic session</span><select required value={selection.academicSessionId} onChange={(event) => setSelection((current) => ({ ...current, academicSessionId: event.target.value }))} disabled={!campus}><option value="">Select session</option>{campus?.academic_sessions.map((item) => <option value={item.id} key={item.id}>{item.name} · {item.code}{item.is_current ? " · Current" : ""}</option>)}</select></label>
      </div>}

      <div className="sis-form-notice"><LockKeyhole size={16} /><span>Password, MFA code and bearer token remain in memory only. Context UUIDs are selected from the authenticated discovery response instead of being typed manually.</span></div>
      {error && <div className="sis-runtime-error"><CircleAlert size={16} /><span>{error}</span></div>}
      <div className="sis-modal-actions">
        {step === "context" && <button type="button" onClick={() => { setStep("credentials"); setError(""); }}>Back</button>}
        <button type="button" onClick={onClose}>Cancel</button>
        <button className="primary" disabled={loading} type="submit">{loading ? <LoaderCircle className="spin" size={16} /> : <Cable size={16} />} {step === "credentials" ? "Continue" : "Open school workspace"}</button>
      </div>
    </form>
  </div>;
}
