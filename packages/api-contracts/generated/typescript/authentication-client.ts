export type UUID = string;

export type IssueAccessTokenRequest = {
  email: string;
  password: string;
  device_name: string;
  tenant_id?: UUID | null;
  mfa_code?: string | null;
};

export type IssuedAccessToken = {
  token: string;
  token_type: "Bearer";
  expires_at: string;
  tenant_id: UUID | null;
  abilities: string[];
};

export type DiscoverSchoolContextsRequest = {
  email: string;
  password: string;
};

export type SchoolAcademicSessionOption = {
  id: UUID;
  code: string;
  name: string;
  starts_on: string | null;
  ends_on: string | null;
  is_current: boolean;
};

export type SchoolCampusOption = {
  id: UUID;
  name: string;
  code: string;
  timezone: string;
  academic_sessions: SchoolAcademicSessionOption[];
};

export type SchoolInstitutionOption = {
  id: UUID;
  name: string;
  timezone: string;
  locale: string;
  campuses: SchoolCampusOption[];
};

export type SchoolTenantContextOption = {
  tenant: {
    id: UUID;
    name: string;
    slug: string;
    timezone: string;
    locale: string;
    currency: string;
  };
  membership: {
    id: UUID;
    role_key: string;
    status: string;
    access_state: "ready" | "mfa_enrollment_required" | "mfa_verification_required";
  };
  institutions: SchoolInstitutionOption[];
};

export class AuthenticationClient {
  constructor(private readonly baseUrl: string) {}

  async discoverSchoolContexts(input: DiscoverSchoolContextsRequest): Promise<SchoolTenantContextOption[]> {
    const response = await fetch(`${this.baseUrl}/api/v1/auth/school-contexts`, {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify(input),
    });

    if (!response.ok) {
      throw new Error(`School context discovery failed with ${response.status}`);
    }

    const document = (await response.json()) as {
      data: { attributes: { contexts: SchoolTenantContextOption[] } };
    };

    return document.data.attributes.contexts;
  }

  async issueToken(input: IssueAccessTokenRequest): Promise<IssuedAccessToken> {
    const response = await fetch(`${this.baseUrl}/api/v1/auth/tokens`, {
      method: "POST",
      headers: { "content-type": "application/json" },
      body: JSON.stringify(input),
    });

    if (!response.ok) {
      throw new Error(`Authentication failed with ${response.status}`);
    }

    const document = (await response.json()) as {
      data: { attributes: IssuedAccessToken };
    };

    return document.data.attributes;
  }

  async me(accessToken: string): Promise<unknown> {
    const response = await this.authenticatedRequest("GET", "/api/v1/auth/me", accessToken);

    return response.json();
  }

  async revokeCurrent(accessToken: string): Promise<void> {
    await this.authenticatedRequest("DELETE", "/api/v1/auth/token", accessToken);
  }

  async revokeAll(accessToken: string): Promise<void> {
    await this.authenticatedRequest("DELETE", "/api/v1/auth/tokens", accessToken);
  }

  private async authenticatedRequest(method: "GET" | "DELETE", path: string, accessToken: string) {
    const response = await fetch(`${this.baseUrl}${path}`, {
      method,
      headers: { authorization: `Bearer ${accessToken}` },
    });

    if (!response.ok) {
      throw new Error(`Authenticated request failed with ${response.status}`);
    }

    return response;
  }
}
