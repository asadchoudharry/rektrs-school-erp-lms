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

export class AuthenticationClient {
  constructor(private readonly baseUrl: string) {}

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
