export type FreshOwnerClaim = {
  tenant_id: string;
  invitation_id: string;
  invitation_token: string;
  email: string;
  name: string;
  password: string;
};

export type OwnerMfaCredentials = {
  tenant_id: string;
  email: string;
  password: string;
};

export type LimitedOwnerSession = {
  tenantId: string;
  bearer: string;
};

export type PendingMfaEnrollment = {
  id: string;
  activationPayload: string;
};

export type VerifiedMfaEnrollment = {
  verified: boolean;
  replayed: boolean;
  recoveryCodes: string[];
};

export class OwnerOnboardingError extends Error {
  constructor(public readonly status: number, message?: string) {
    super(message ?? (status === 429
      ? "Too many attempts. Try again later."
      : status === 404 || status === 422
        ? "The provided details could not be verified. Check your invitation or school details."
        : status === 401 || status === 403
          ? "School access was not authorized. Sign in again."
          : "The request could not be completed. Ask the onboarding administrator to verify its outcome."));
    this.name = "OwnerOnboardingError";
  }
}

/**
 * The production web client uses same-origin Laravel APIs. Secrets and
 * bearer tokens are returned only to the React component's in-memory state.
 * Never persist them in cookies, sessionStorage, localStorage or URL params.
 */
async function jsonRequest<T>(
  path: string,
  body: unknown,
  session?: LimitedOwnerSession,
): Promise<T> {
  let response: Response;
  try {
    response = await fetch(path, {
      method: "POST",
      credentials: "omit",
      cache: "no-store",
      headers: {
        accept: "application/json",
        "content-type": "application/json",
        ...(session ? {
          authorization: `Bearer ${session.bearer}`,
          "x-tenant-id": session.tenantId,
        } : {}),
      },
      body: JSON.stringify(body),
    });
  } catch {
    throw new OwnerOnboardingError(0);
  }

  if (!response.ok) throw new OwnerOnboardingError(response.status);
  try {
    return (await response.json()) as T;
  } catch {
    throw new OwnerOnboardingError(0);
  }
}

export async function claimSchoolOwner(input: FreshOwnerClaim): Promise<void> {
  const result = await jsonRequest<{ data?: { status?: string } }>(
    "/api/v1/auth/fresh-school-owner/claim",
    input,
  );
  if (result.data?.status !== "pending_mfa") throw new OwnerOnboardingError(0);
}

export async function issueOwnerMfaToken(input: OwnerMfaCredentials): Promise<LimitedOwnerSession> {
  const result = await jsonRequest<{
    data?: { attributes?: { token?: string; tenant_id?: string; abilities?: string[] } };
  }>("/api/v1/auth/tokens", {
    email: input.email.trim().toLowerCase(),
    password: input.password,
    device_name: "fresh-school-owner-mfa",
    tenant_id: input.tenant_id,
  });

  const attrs = result.data?.attributes;
  if (
    typeof attrs?.token !== "string" || attrs.token.length < 32
    || attrs.tenant_id !== input.tenant_id
    || ! Array.isArray(attrs.abilities)
    || ! attrs.abilities.includes(`tenant:${input.tenant_id}`)
    || ! attrs.abilities.includes("identity:mfa:enroll")
    || attrs.abilities.includes("tenant:access")
  ) throw new OwnerOnboardingError(403);

  return { tenantId: input.tenant_id, bearer: attrs.token };
}

export async function beginOwnerMfa(session: LimitedOwnerSession): Promise<PendingMfaEnrollment> {
  const result = await jsonRequest<{
    data?: { id?: string };
    meta?: { activation_payload?: string };
  }>("/api/v1/identity/mfa/enrollments", { method: "totp" }, session);

  if (typeof result.data?.id !== "string"
    || typeof result.meta?.activation_payload !== "string"
    || ! result.meta.activation_payload.startsWith("otpauth://totp/")) {
    throw new OwnerOnboardingError(0);
  }
  return { id: result.data.id, activationPayload: result.meta.activation_payload };
}

export async function verifyOwnerMfa(
  session: LimitedOwnerSession,
  enrollmentId: string,
  response: string,
): Promise<VerifiedMfaEnrollment> {
  const result = await jsonRequest<{
    data?: { status?: string };
    meta?: { replayed?: boolean; recovery_codes?: string[] };
  }>(`/api/v1/identity/mfa/enrollments/${encodeURIComponent(enrollmentId)}/verify`, {
    challenge_response: response,
  }, session);
  if (result.data?.status !== "verified") throw new OwnerOnboardingError(0);

  const codes = Array.isArray(result.meta?.recovery_codes)
    ? result.meta.recovery_codes.filter((value): value is string => typeof value === "string")
    : [];
  return { verified: true, replayed: result.meta?.replayed === true, recoveryCodes: codes };
}

export async function revokeOwnerMfaToken(session: LimitedOwnerSession): Promise<void> {
  try {
    await fetch("/api/v1/auth/token", {
      method: "DELETE",
      credentials: "omit",
      cache: "no-store",
      headers: { accept: "application/json", authorization: `Bearer ${session.bearer}` },
    });
  } catch {
    // Limited-use access tokens expire quickly even if revocation is unavailable.
  }
}

export function ownerTotpSecret(payload: string): string {
  try {
    const url = new URL(payload);
    if (url.protocol !== "otpauth:" || url.hostname !== "totp") return "";
    const secret = url.searchParams.get("secret") ?? "";
    return /^[A-Z2-7]{32,}$/.test(secret) ? secret : "";
  } catch {
    return "";
  }
}
