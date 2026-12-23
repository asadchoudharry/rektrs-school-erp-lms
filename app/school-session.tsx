"use client";

import { createContext, useContext, useMemo, useState } from "react";
import {
  AuthenticationClient,
  type SchoolTenantContextOption,
} from "../packages/api-contracts/generated/typescript/authentication-client";
import { RewardsApiClient } from "../packages/api-contracts/generated/typescript/rewards-client";
import { SisApiClient } from "../packages/api-contracts/generated/typescript/sis-client";
import { AcademicOperationsApiClient } from "../packages/api-contracts/generated/typescript/academic-operations-client";
import { AdmissionsFinanceApiClient } from "../packages/api-contracts/generated/typescript/admissions-finance-client";
import { LmsCommunicationsApiClient } from "../packages/api-contracts/generated/typescript/lms-communications-client";
import { OperationsApiClient } from "../packages/api-contracts/generated/typescript/operations-client";
import { StudentCareApiClient } from "../packages/api-contracts/generated/typescript/student-care-client";
import { AnalyticsAiApiClient } from "../packages/api-contracts/generated/typescript/analytics-ai-client";
import { CafeteriaApiClient } from "../packages/api-contracts/generated/typescript/cafeteria-client";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

export type SchoolSessionCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode?: string;
};

export type SchoolContextSelection = {
  tenantId: string;
  institutionId: string;
  campusId: string;
  academicSessionId: string;
};

export type SchoolSession = {
  baseUrl: string;
  accessToken: string;
  expiresAt: string;
  abilities: string[];
  tenantId: string;
  institutionId: string;
  campusId: string;
  academicSessionId: string;
  clients: {
    rewards: RewardsApiClient;
    sis: SisApiClient;
    academic: AcademicOperationsApiClient;
    admissionsFinance: AdmissionsFinanceApiClient;
    learning: LmsCommunicationsApiClient;
    operations: OperationsApiClient;
    studentCare: StudentCareApiClient;
    intelligence: AnalyticsAiApiClient;
    cafeteria: CafeteriaApiClient;
  };
};

type SchoolSessionContextValue = {
  session: SchoolSession | null;
  discover: (credentials: SchoolSessionCredentials) => Promise<SchoolTenantContextOption[]>;
  connect: (credentials: SchoolSessionCredentials, selection: SchoolContextSelection) => Promise<SchoolSession>;
  disconnect: () => Promise<void>;
};

const SchoolSessionContext = createContext<SchoolSessionContextValue | null>(null);

export function SchoolSessionProvider({ children }: { children: React.ReactNode }) {
  const [session, setSession] = useState<SchoolSession | null>(null);

  const value = useMemo<SchoolSessionContextValue>(() => ({
    session,
    discover: async (credentials) => {
      const baseUrl = normalizeRuntimeBaseUrl(credentials.baseUrl);
      if (!credentials.email.trim() || !credentials.password) {
        throw new Error("Enter your school email and password.");
      }

      return new AuthenticationClient(baseUrl).discoverSchoolContexts({
        email: credentials.email.trim().toLowerCase(),
        password: credentials.password,
      });
    },
    connect: async (credentials, selection) => {
      const baseUrl = normalizeRuntimeBaseUrl(credentials.baseUrl);
      for (const [label, raw] of [
        ["tenant", selection.tenantId],
        ["institution", selection.institutionId],
        ["campus", selection.campusId],
        ["academic session", selection.academicSessionId],
      ]) {
        if (!isUuid(raw.trim())) throw new Error(`Select a valid ${label}.`);
      }

      const authentication = new AuthenticationClient(baseUrl);
      let issued;
      try {
        issued = await authentication.issueToken({
          email: credentials.email.trim().toLowerCase(),
          password: credentials.password,
          device_name: "school-erp-web-shared-session",
          tenant_id: selection.tenantId.trim(),
          ...(credentials.mfaCode?.trim() ? { mfa_code: credentials.mfaCode.trim() } : {}),
        });
      } catch (error) {
        if (error instanceof Error && /Authentication failed with (401|422)/.test(error.message)) {
          throw new Error("School sign-in was not verified. Check your password, school access and current authenticator code (required for owners/admins).");
        }
        throw error;
      }
      if (issued.tenant_id !== selection.tenantId.trim()) {
        throw new Error("The issued token does not match the selected school.");
      }
      if (!issued.abilities.includes("tenant:access")) {
        try {
          await authentication.revokeCurrent(issued.token);
        } catch {
          // The restricted token will expire quickly even if explicit revocation is unavailable.
        }
        throw new Error("Complete the required MFA setup before opening the school workspace.");
      }

      const common = {
        accessToken: issued.token,
        tenantId: selection.tenantId.trim(),
        institutionId: selection.institutionId.trim(),
        campusId: selection.campusId.trim(),
      };
      const academicContext = { ...common, academicSessionId: selection.academicSessionId.trim() };

      const connected: SchoolSession = {
        baseUrl,
        accessToken: issued.token,
        expiresAt: issued.expires_at,
        abilities: [...issued.abilities],
        tenantId: common.tenantId,
        institutionId: common.institutionId,
        campusId: common.campusId,
        academicSessionId: selection.academicSessionId.trim(),
        clients: {
          rewards: new RewardsApiClient(baseUrl, academicContext),
          sis: new SisApiClient(baseUrl, academicContext),
          academic: new AcademicOperationsApiClient(baseUrl, academicContext),
          admissionsFinance: new AdmissionsFinanceApiClient(baseUrl, academicContext),
          learning: new LmsCommunicationsApiClient(baseUrl, academicContext),
          operations: new OperationsApiClient(baseUrl, common),
          studentCare: new StudentCareApiClient(baseUrl, common),
          intelligence: new AnalyticsAiApiClient(baseUrl, common),
          cafeteria: new CafeteriaApiClient(baseUrl, academicContext),
        },
      };
      setSession(connected);
      return connected;
    },
    disconnect: async () => {
      const current = session;
      setSession(null);
      if (!current) return;
      try {
        await new AuthenticationClient(current.baseUrl).revokeCurrent(current.accessToken);
      } catch {
        // The in-memory session is already invalidated locally; callers may reconnect explicitly.
      }
    },
  }), [session]);

  return <SchoolSessionContext.Provider value={value}>{children}</SchoolSessionContext.Provider>;
}

export function useSchoolSession(): SchoolSessionContextValue {
  const value = useContext(SchoolSessionContext);
  if (!value) throw new Error("useSchoolSession must be used inside SchoolSessionProvider.");
  return value;
}

export function initialSchoolCredentials(): SchoolSessionCredentials {
  return {
    baseUrl: defaultRuntimeBaseUrl(),
    email: "",
    password: "",
    mfaCode: "",
  };
}

export function autoSelectSchoolContext(contexts: SchoolTenantContextOption[]): SchoolContextSelection | null {
  const ready = contexts.filter((context) => context.membership.access_state === "ready");
  if (ready.length !== 1) return null;

  const context = ready[0];
  if (context.institutions.length !== 1) return null;
  const institution = context.institutions[0];
  if (institution.campuses.length !== 1) return null;
  const campus = institution.campuses[0];
  const currentSessions = campus.academic_sessions.filter((session) => session.is_current);
  const academicSession = currentSessions.length === 1
    ? currentSessions[0]
    : campus.academic_sessions.length === 1
      ? campus.academic_sessions[0]
      : null;
  if (!academicSession) return null;

  return {
    tenantId: context.tenant.id,
    institutionId: institution.id,
    campusId: campus.id,
    academicSessionId: academicSession.id,
  };
}

export function selectionExists(
  contexts: SchoolTenantContextOption[],
  selection: SchoolContextSelection,
): boolean {
  const context = contexts.find((item) => item.tenant.id === selection.tenantId && item.membership.access_state === "ready");
  const institution = context?.institutions.find((item) => item.id === selection.institutionId);
  const campus = institution?.campuses.find((item) => item.id === selection.campusId);
  return Boolean(campus?.academic_sessions.some((item) => item.id === selection.academicSessionId));
}

function normalizeRuntimeBaseUrl(value: string): string {
  const baseUrl = value.trim().replace(/\/+$/, "");
  if (!/^https:\/\//i.test(baseUrl) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(baseUrl)) {
    throw new Error("Use HTTPS for a deployed School API, or localhost for development.");
  }
  return baseUrl;
}

function isUuid(value: string): boolean {
  return /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(value);
}
