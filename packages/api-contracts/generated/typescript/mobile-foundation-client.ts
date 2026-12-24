export type UUID = string;

export type MobileApiContext = {
  accessToken: string;
  tenantId: UUID;
  institutionId: UUID;
  campusId: UUID;
};

export type MobileDocument<T> = { data: { type: string; id: string; attributes: T } };

export type MobileOverviewDocument = MobileDocument<{
  role_scope: "student" | "guardian" | "teacher" | "institution";
  installations: { active: number; trusted: number; limited: number; revoked: number };
  sync: { queued_commands: number; conflicted_commands: number; latest_server_sequence: number };
  delivery: { active_push_subscriptions: number; pending_handoffs: number; quarantined_media: number; queued_background_jobs: number };
  journeys: { accepted: number; runtime_verified: number };
  capabilities: Record<string, boolean>;
  privacy_boundary: Record<string, false>;
}>;

export type MobileInstallationView = {
  id: UUID;
  platform: "android" | "ios";
  app_version: string;
  os_version: string;
  attestation_status: "passed" | "pending" | "failed" | "unsupported";
  trust_state: "trusted" | "limited" | "revoked";
  last_seen_at: string;
  revoked_at: string | null;
  created_at: string;
};

export type MobileInstallationsDocument = MobileDocument<{
  role_scope: string;
  installations: MobileInstallationView[];
  device_boundary: Record<string, false>;
  capabilities: Record<string, boolean>;
}>;

export type MobileSyncStateDocument = MobileDocument<{
  role_scope: string;
  checkpoint: null | { id: UUID; from_server_sequence: number; to_server_sequence: number; collections: string[]; change_count: number; pulled_at: string; acknowledged_at: string | null };
  commands: Array<{ id: UUID; command_type: string; expected_version: number | null; status: string; server_sequence: number | null; rejection_code: string | null; occurred_at: string; applied_at: string | null }>;
  offline_bundles: Array<{ id: UUID; role_scope: string; collections: string[]; from_server_sequence: number; to_server_sequence: number; byte_size: number; status: string; generated_at: string; expires_at: string; downloaded_at: string | null }>;
  sync_boundary: Record<string, false>;
}>;

export type MobilePushStateDocument = MobileDocument<{
  role_scope: string;
  subscriptions: Array<{ id: UUID; provider: "fcm" | "apns"; consent_basis: string; locale: "en" | "ur" | "ar"; quiet_hours_start: string | null; quiet_hours_end: string | null; status: string; verified_at: string; revoked_at: string | null; created_at: string }>;
  push_boundary: Record<string, false>;
}>;

export type MobileHandoffsMediaDocument = MobileDocument<{
  role_scope: string;
  handoffs: Array<{ id: UUID; route_name: string; truth_source: string; status: string; expires_at: string; consumed_at: string | null; created_at: string }>;
  media_uploads: Array<{ id: UUID; purpose: string; mime_type: string; byte_size: number; scan_status: string; status: string; expires_at: string; released_at: string | null; created_at: string }>;
  background_jobs: Array<{ id: UUID; task_type: string; network_constraint: string; attempt_count: number; status: string; scheduled_at: string; expires_at: string; completed_at: string | null }>;
  content_boundary: Record<string, false>;
}>;

export type MobileJourneysDocument = MobileDocument<{
  role_scope: string;
  journeys: Array<{ id: UUID; journey_group: string; role_scope: string; legacy_screen_count: number; api_operation_count: number; offline_policy: string; locales: string[]; accessibility_status: string; status: string; updated_at: string }>;
  evidence_boundary: Record<string, false>;
}>;

export type MobileReleaseReadinessDocument = MobileDocument<{
  role_scope: string;
  artifacts: Array<{ id: UUID; platform: "android" | "ios"; build_version: string; status: string; approved_at: string | null; created_at: string; updated_at: string }>;
  runtime_gate: Record<string, "pending_external">;
  evidence_boundary: Record<string, false>;
  capabilities: { prepare_release: boolean; approve_release: boolean };
}>;

export type RegisterMobileInstallationRequest = {
  installation_key: string;
  device_reference_hash: string;
  device_public_key_hash: string;
  platform: "android" | "ios";
  app_version: string;
  os_version: string;
  attestation_status: "passed" | "pending" | "failed" | "unsupported";
  attestation_evidence_checksum: string;
};

export type MobileSyncCommand = {
  command_key: string;
  idempotency_key: string;
  command_type:
    | "attendance.register.submit"
    | "learning.submission.create"
    | "learning.submission.grade"
    | "communication.acknowledge"
    | "payment.intent.create";
  aggregate_reference_hash: string;
  expected_version?: number | null;
  payload_checksum: string;
  occurred_at: string;
};

export type MobileDeepLinkHandoffRequest = {
  handoff_key: string;
  route_name: "payment.intent" | "live.session" | "document.view";
  subject_reference_hash: string;
  request_checksum: string;
  expires_at: string;
};

export type MobileMediaUploadRequest = {
  upload_key: string;
  owner_reference_hash: string;
  purpose: "assignment" | "profile_document" | "medical_note" | "service_desk";
  mime_type: "application/pdf" | "image/jpeg" | "image/png" | "image/webp";
  byte_size: number;
  content_checksum: string;
  storage_reference: string;
  expires_at: string;
};

export type MobileBackgroundJobRequest = {
  job_key: string;
  idempotency_key: string;
  task_type: "mobile.sync" | "media.finalize" | "push.receipts.pull";
  payload_checksum: string;
  network_constraint: "connected" | "unmetered";
  scheduled_at: string;
  expires_at: string;
};

export type MobileReleaseArtifactRequest = {
  artifact_key: string;
  platform: "android" | "ios";
  build_version: string;
  source_checksum: string;
  signing_identity_hash?: string | null;
  privacy_manifest_checksum: string;
  sbom_checksum: string;
  accessibility_report_checksum: string;
};

export class MobileFoundationClient {
  constructor(
    private readonly baseUrl: string,
    private readonly context: MobileApiContext,
    private readonly transport: typeof fetch = (input, init) => globalThis.fetch(input, init),
  ) {}

  getOverview(): Promise<MobileOverviewDocument> {
    return this.request("GET", "/api/v1/mobile/overview", undefined);
  }

  listInstallations(): Promise<MobileInstallationsDocument> {
    return this.request("GET", "/api/v1/mobile/installations", undefined);
  }

  getSyncState(installationId: UUID): Promise<MobileSyncStateDocument> {
    return this.request("GET", `/api/v1/mobile/installations/${installationId}/sync-state`, undefined);
  }

  getPushState(installationId: UUID): Promise<MobilePushStateDocument> {
    return this.request("GET", `/api/v1/mobile/installations/${installationId}/push-state`, undefined);
  }

  getHandoffsMedia(installationId: UUID): Promise<MobileHandoffsMediaDocument> {
    return this.request("GET", `/api/v1/mobile/installations/${installationId}/handoffs-media`, undefined);
  }

  listJourneys(): Promise<MobileJourneysDocument> {
    return this.request("GET", "/api/v1/mobile/journeys", undefined);
  }

  getReleaseReadiness(): Promise<MobileReleaseReadinessDocument> {
    return this.request("GET", "/api/v1/mobile/release-readiness", undefined);
  }

  registerInstallation(body: RegisterMobileInstallationRequest): Promise<unknown> {
    this.assertKey(body.installation_key, "Installation");
    this.assertHash(body.device_reference_hash, "Device reference");
    this.assertHash(body.device_public_key_hash, "Device public key");
    this.assertHash(body.attestation_evidence_checksum, "Attestation evidence");
    return this.request("POST", "/api/v1/mobile/installations", body);
  }

  bootstrap(installationId: UUID, role: "student" | "guardian" | "teacher"): Promise<unknown> {
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/bootstrap`, { role });
  }

  pullSync(
    installationId: UUID,
    body: {
      checkpoint_key: string;
      from_server_sequence: number;
      to_server_sequence: number;
      collections: string[];
      change_count: number;
      response_checksum: string;
    },
  ): Promise<unknown> {
    this.assertKey(body.checkpoint_key, "Checkpoint");
    this.assertSequence(body.from_server_sequence, "From sequence");
    this.assertSequence(body.to_server_sequence, "To sequence");
    if (body.to_server_sequence < body.from_server_sequence) throw new Error("Mobile sync sequence cannot move backwards.");
    if (body.change_count < 0 || body.change_count > 500) throw new Error("Mobile pull is limited to 500 changes.");
    this.assertHash(body.response_checksum, "Sync response");
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/sync/pull`, body);
  }

  queueCommands(installationId: UUID, commands: MobileSyncCommand[]): Promise<unknown> {
    if (commands.length < 1 || commands.length > 100) throw new Error("Mobile command batches require 1–100 commands.");
    commands.forEach((command) => {
      this.assertKey(command.command_key, "Command");
      this.assertKey(command.idempotency_key, "Command idempotency");
      this.assertHash(command.aggregate_reference_hash, "Aggregate reference");
      this.assertHash(command.payload_checksum, "Command payload");
      if (command.expected_version != null) this.assertSequence(command.expected_version, "Expected version");
    });
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/sync/commands`, { commands });
  }

  registerPushSubscription(
    installationId: UUID,
    body: {
      subscription_key: string;
      provider: "fcm" | "apns";
      token_reference_hash: string;
      token_secret_reference: string;
      consent_basis: "user_opt_in" | "guardian_opt_in" | "institution_notice";
      locale: "en" | "ur" | "ar";
      quiet_hours_start?: string | null;
      quiet_hours_end?: string | null;
    },
  ): Promise<unknown> {
    this.assertKey(body.subscription_key, "Push subscription");
    this.assertHash(body.token_reference_hash, "Push token reference");
    if (body.token_secret_reference.length < 12) throw new Error("Push tokens must be stored behind a secret reference.");
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/push-subscriptions`, body);
  }

  createDeepLinkHandoff(installationId: UUID, body: MobileDeepLinkHandoffRequest): Promise<unknown> {
    this.assertKey(body.handoff_key, "Deep-link handoff");
    this.assertHash(body.subject_reference_hash, "Deep-link subject");
    this.assertHash(body.request_checksum, "Deep-link request");
    this.assertFutureDate(body.expires_at, "Deep-link expiry");
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/deep-link-handoffs`, body);
  }

  registerMediaUpload(installationId: UUID, body: MobileMediaUploadRequest): Promise<unknown> {
    this.assertKey(body.upload_key, "Media upload");
    this.assertHash(body.owner_reference_hash, "Media owner");
    this.assertHash(body.content_checksum, "Media content");
    if (!Number.isSafeInteger(body.byte_size) || body.byte_size < 1 || body.byte_size > 26_214_400) {
      throw new Error("Mobile media is limited to 25 MiB.");
    }
    if (!/^(r2|s3):\/\/[a-z0-9._/-]+$/.test(body.storage_reference)) {
      throw new Error("Mobile media requires a tenant-isolated object-storage reference.");
    }
    this.assertFutureDate(body.expires_at, "Media quarantine expiry");
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/media-uploads`, body);
  }

  queueBackgroundJob(installationId: UUID, body: MobileBackgroundJobRequest): Promise<unknown> {
    this.assertKey(body.job_key, "Background job");
    this.assertKey(body.idempotency_key, "Background job idempotency");
    this.assertHash(body.payload_checksum, "Background job payload");
    this.assertFutureDate(body.expires_at, "Background job expiry");
    return this.request("POST", `/api/v1/mobile/installations/${installationId}/background-jobs`, body);
  }

  recordReleaseArtifact(body: MobileReleaseArtifactRequest): Promise<unknown> {
    this.assertKey(body.artifact_key, "Release artifact");
    this.assertHash(body.source_checksum, "Release source");
    if (body.signing_identity_hash != null) this.assertHash(body.signing_identity_hash, "Signing identity");
    this.assertHash(body.privacy_manifest_checksum, "Privacy manifest");
    this.assertHash(body.sbom_checksum, "SBOM");
    this.assertHash(body.accessibility_report_checksum, "Accessibility report");
    return this.request("POST", "/api/v1/mobile/release-artifacts", body);
  }

  revokeInstallation(installationId: UUID): Promise<unknown> {
    return this.request("DELETE", `/api/v1/mobile/installations/${installationId}`, undefined);
  }

  private request<T = unknown>(method: string, path: string, body: unknown): Promise<T> {
    return this.transport(`${this.baseUrl}${path}`, {
      method,
      headers: {
        Accept: "application/vnd.api+json",
        "Content-Type": "application/json",
        Authorization: `Bearer ${this.context.accessToken}`,
        "X-Tenant-ID": this.context.tenantId,
        "X-Institution-ID": this.context.institutionId,
        "X-Campus-ID": this.context.campusId,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
    }).then(async (response) => {
      const payload = await response.json().catch(() => null);
      if (!response.ok) throw new Error(`Mobile API request failed (${response.status}).`);
      return payload as T;
    });
  }

  private assertKey(value: string, label: string): void {
    if (value.length < 16 || value.length > 180) throw new Error(`${label} identity is invalid.`);
  }

  private assertHash(value: string, label: string): void {
    if (!/^[a-f0-9]{64}$/.test(value)) throw new Error(`${label} checksum is invalid.`);
  }

  private assertSequence(value: number, label: string): void {
    if (!Number.isSafeInteger(value) || value < 0) throw new Error(`${label} must be a non-negative safe integer.`);
  }

  private assertFutureDate(value: string, label: string): void {
    if (!Number.isFinite(Date.parse(value))) throw new Error(`${label} is invalid.`);
  }
}
