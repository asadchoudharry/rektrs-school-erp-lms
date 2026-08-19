"use client";

import { createContext, useContext, useMemo, useState } from "react";
import { AuthenticationClient } from "../packages/api-contracts/generated/typescript/authentication-client";
import { SisApiClient } from "../packages/api-contracts/generated/typescript/sis-client";
import { AcademicOperationsApiClient } from "../packages/api-contracts/generated/typescript/academic-operations-client";
import { AdmissionsFinanceApiClient } from "../packages/api-contracts/generated/typescript/admissions-finance-client";
import { LmsCommunicationsApiClient } from "../packages/api-contracts/generated/typescript/lms-communications-client";
import { OperationsApiClient } from "../packages/api-contracts/generated/typescript/operations-client";
import { StudentCareApiClient } from "../packages/api-contracts/generated/typescript/student-care-client";
import { AnalyticsAiApiClient } from "../packages/api-contracts/generated/typescript/analytics-ai-client";
import { defaultRuntimeBaseUrl } from "./runtime-origin";

export type SchoolSessionCredentials = {
  baseUrl: string;
  email: string;
  password: string;
  mfaCode?: string;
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
    sis: SisApiClient;
    academic: AcademicOperationsApiClient;
    admissionsFinance: AdmissionsFinanceApiClient;
    learning: LmsCommunicationsApiClient;
    operations: OperationsApiClient;
    studentCare: StudentCareApiClient;
    intelligence: AnalyticsAiApiClient;
  };
};

type SchoolSessionContextValue = {
  session: SchoolSession | null;
  connect: (credentials: SchoolSessionCredentials) => Promise<SchoolSession>;
  disconnect: () => Promise<void>;
};

const SchoolSessionContext = createContext<SchoolSessionContextValue | null>(null);

export function SchoolSessionProvider({ children }: { children: React.ReactNode }) {
  const [session, setSession] = useState<SchoolSession | null>(null);

  const value = useMemo<SchoolSessionContextValue>(() => ({
    session,
    connect: async (credentials) => {
      const baseUrl = credentials.baseUrl.trim().replace(/\/+$/, "");
      if (!/^https:\/\//i.test(baseUrl) && !/^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/i.test(baseUrl)) {
        throw new Error("Use HTTPS for a deployed School API, or localhost for development.");
      }
      for (const [label, raw] of [
        ["tenant", credentials.tenantId],
        ["institution", credentials.institutionId],
        ["campus", credentials.campusId],
        ["academic session", credentials.academicSessionId],
      ]) {
        if (!isUuid(raw.trim())) throw new Error(`Enter a valid ${label} UUID.`);
      }

      const authentication = new AuthenticationClient(baseUrl);
      const issued = await authentication.issueToken({
        email: credentials.email.trim().toLowerCase(),
        password: credentials.password,
        device_name: "school-erp-web-shared-session",
        tenant_id: credentials.tenantId.trim(),
        ...(credentials.mfaCode?.trim() ? { mfa_code: credentials.mfaCode.trim() } : {}),
      });
      if (issued.tenant_id !== credentials.tenantId.trim()) {
        throw new Error("The issued token does not match the selected tenant.");
      }

      const common = {
        accessToken: issued.token,
        tenantId: credentials.tenantId.trim(),
        institutionId: credentials.institutionId.trim(),
        campusId: credentials.campusId.trim(),
      };
      const academicContext = { ...common, academicSessionId: credentials.academicSessionId.trim() };

      const connected: SchoolSession = {
        baseUrl,
        accessToken: issued.token,
        expiresAt: issued.expires_at,
        abilities: [...issued.abilities],
        tenantId: common.tenantId,
        institutionId: common.institutionId,
        campusId: common.campusId,
        academicSessionId: credentials.academicSessionId.trim(),
        clients: {
          sis: new SisApiClient(baseUrl, academicContext),
          academic: new AcademicOperationsApiClient(baseUrl, academicContext),
          admissionsFinance: new AdmissionsFinanceApiClient(baseUrl, academicContext),
          learning: new LmsCommunicationsApiClient(baseUrl, academicContext),
          operations: new OperationsApiClient(baseUrl, common),
          studentCare: new StudentCareApiClient(baseUrl, common),
          intelligence: new AnalyticsAiApiClient(baseUrl, common),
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
    tenantId: "",
    institutionId: "",
    campusId: "",
    academicSessionId: "",
  };
}

function isUuid(value: string): boolean {
  return /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(value);
}
