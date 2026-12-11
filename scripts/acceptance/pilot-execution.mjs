import { createHash, createPublicKey, verify } from 'node:crypto';
import { lstatSync, readFileSync, realpathSync } from 'node:fs';
import { isAbsolute, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const IDS = Array.from({ length: 17 }, (_, index) => 'P' + String(index + 1).padStart(2, '0'));
const PREREQUISITES = [
  'merged_source_confirmed', 'dokploy_deployment_confirmed', 'release_identity_confirmed',
  'canonical_gate_green', 'owner_live_bootstrap_authorized', 'authorized_test_identities_available',
  'original_journey_mapping_confirmed', 'synthetic_manifest_approved',
  'tenant_scoped_sql_access_available', 'second_tenant_approved',
];
const sha256 = bytes => createHash('sha256').update(bytes).digest('hex');
const object = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const uuid = value => typeof value === 'string' &&
  /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
const hash = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
const isoUtc = value => typeof value === 'string' &&
  /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,3})?Z$/.test(value) &&
  Number.isFinite(Date.parse(value));
const assert = (condition, message) => {
  if (!condition) throw new Error(message);
};

function readArtifact(root, item) {
  assert(object(item) && typeof item.path === 'string' &&
    /^[A-Za-z0-9][A-Za-z0-9._/-]*$/.test(item.path) &&
    !item.path.split('/').some(part => part === '.' || part === '..' || !part),
  'Unsafe evidence artifact path');
  assert(hash(item.sha256) && item.sanitized === true, 'Artifact must be checksummed and explicitly sanitized');
  const base = realpathSync(root);
  const file = resolve(base, item.path);
  const resolved = realpathSync(file);
  const rel = relative(base, resolved);
  assert(rel && !rel.startsWith('..') && !isAbsolute(rel), 'Artifact escaped evidence root');
  const info = lstatSync(file);
  assert(info.isFile() && !info.isSymbolicLink(), 'Evidence artifact must be a regular file');
  const bytes = readFileSync(file);
  assert(sha256(bytes) === item.sha256, 'Evidence artifact checksum mismatch: ' + item.path);
  return bytes;
}

function validateJourney(row, root) {
  assert(object(row) && IDS.includes(row.id), 'Unknown journey identity');
  assert(['PASS', 'PASS_REDUCED', 'KNOWN_FAIL', 'FAIL', 'BLOCKED', 'NOT_RUN'].includes(row.status),
    'Invalid journey status: ' + row.id);
  assert(typeof row.source_journey_ref === 'string' && row.source_journey_ref.trim(),
    'Original journey mapping missing: ' + row.id);
  assert(typeof row.actor_role === 'string' && row.actor_role.trim(),
    'Actor role missing: ' + row.id);
  assert(typeof row.fixture_ref === 'string' && row.fixture_ref.trim(),
    'Fixture reference missing: ' + row.id);
  assert(typeof row.expected === 'string' && row.expected.trim() &&
    typeof row.actual === 'string' && row.actual.trim(),
  'Expected/actual result missing: ' + row.id);
  assert(typeof row.reviewer === 'string' && row.reviewer.trim(),
    'Independent reviewer missing: ' + row.id);
  assert(Array.isArray(row.operations) && Array.isArray(row.artifacts),
    'Operation and artifact evidence arrays required: ' + row.id);

  if (row.status === 'NOT_RUN') {
    assert(row.operations.length === 0 && row.artifacts.length === 0,
      'NOT_RUN journey cannot claim execution evidence: ' + row.id);
    return;
  }
  assert(row.operations.length > 0 && row.artifacts.length > 0,
    'Executed journey requires operation and artifact evidence: ' + row.id);
  for (const operation of row.operations) {
    assert(object(operation) && ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].includes(operation.method) &&
      typeof operation.path === 'string' && operation.path.startsWith('/api/v1/') &&
      !operation.path.includes('://') && Number.isInteger(operation.http_status) &&
      operation.http_status >= 100 && operation.http_status <= 599 &&
      Number.isInteger(operation.expected_http_status) &&
      operation.expected_http_status >= 100 && operation.expected_http_status <= 599 &&
      typeof operation.correlation_id === 'string' && operation.correlation_id.trim(),
    'Invalid sanitized API operation evidence: ' + row.id);
    assert(!Object.keys(operation).some(key => /token|password|secret|authorization|cookie/i.test(key)),
      'Credential-bearing operation metadata prohibited: ' + row.id);
  }
  for (const artifact of row.artifacts) readArtifact(root, artifact);
  assert(object(row.persisted) && hash(row.persisted.before_sha256) &&
    hash(row.persisted.after_sha256) && typeof row.persisted.no_partial_writes === 'boolean' &&
    typeof row.persisted.scope_verified === 'boolean',
  'Persisted-state and scope reconciliation evidence required: ' + row.id);
  assert(row.persisted.no_partial_writes === true && row.persisted.scope_verified === true,
    'Executed journey lacks atomicity or tenant-scope proof: ' + row.id);

  if (row.status === 'PASS' || row.status === 'PASS_REDUCED') {
    assert(row.operations.every(operation =>
      operation.http_status === operation.expected_http_status &&
      (operation.http_status >= 200 && operation.http_status < 300 ||
        [403, 404, 409, 422].includes(operation.http_status))),
    'Successful journey contains an unexpected HTTP result: ' + row.id);
  }
  if (row.id === 'P15') assert(row.same_actor_denied === true,
    'P15 must prove same-actor publication denial');
  if (row.id === 'P17') assert(row.persisted.no_partial_writes === true,
    'P17 must prove no partial exam/assessment writes');
  if (row.status === 'PASS_REDUCED') assert(row.id === 'P11', 'Only P11 may be PASS_REDUCED');
  if (row.id === 'P11' && row.status !== 'PASS_REDUCED') {
    assert(row.status === 'FAIL' || row.status === 'BLOCKED' || row.status === 'NOT_RUN',
      'P11 must retain reduced-scope classification');
  }
  if (row.status === 'KNOWN_FAIL') {
    assert(['P13', 'P14', 'P15', 'P16', 'P17'].includes(row.id) &&
      typeof row.known_blocker === 'string' && row.known_blocker.trim(),
    'KNOWN_FAIL is restricted to the five documented journeys with a blocker');
    assert(row.operations.some(operation => operation.http_status !== operation.expected_http_status) ||
      row.known_blocker.trim().length > 0,
    'KNOWN_FAIL requires a reproduced mismatch or documented blocker');
  }
}

export function verifyPilotExecutionPacket({ manifestBytes, signature, publicKeyPem, artifactRoot, expectedCommit, expectedOrigin }) {
  assert(Buffer.isBuffer(manifestBytes) && Buffer.isBuffer(signature), 'Exact manifest bytes and detached signature required');
  assert(/^[a-f0-9]{40}$/.test(expectedCommit), 'Expected deployed commit must be a full SHA');
  const publicKey = createPublicKey(publicKeyPem);
  assert(publicKey.asymmetricKeyType === 'ed25519' &&
    verify(null, manifestBytes, publicKey, signature), 'Invalid supervisor execution signature');
  const packet = JSON.parse(manifestBytes.toString('utf8'));
  assert(object(packet) && packet.schema_version === 1 && packet.task === 'A1-S1',
    'Unsupported pilot execution packet');
  assert(object(packet.run) && /^[A-Za-z0-9][A-Za-z0-9_-]{7,63}$/.test(packet.run.id) &&
    packet.run.deployed_sha === expectedCommit && packet.run.origin === expectedOrigin &&
    isoUtc(packet.run.executed_at), 'Run identity/deployment binding mismatch');
  assert(object(packet.authorization) && typeof packet.authorization.supervisor_ref === 'string' &&
    packet.authorization.supervisor_ref.trim() && isoUtc(packet.authorization.authorized_at) &&
    packet.authorization.scope === 'synthetic-staging-only', 'Supervisor live-execution authority missing');
  assert(object(packet.tenant_scope) && uuid(packet.tenant_scope.tenant_a) &&
    uuid(packet.tenant_scope.tenant_b) && packet.tenant_scope.tenant_a !== packet.tenant_scope.tenant_b,
  'Two separately approved tenant scopes required');
  assert(hash(packet.original_journey_report_sha256) && hash(packet.synthetic_manifest_sha256),
    'Original journey report and approved synthetic manifest must be bound by hash');
  assert(object(packet.prerequisites) && PREREQUISITES.every(key => packet.prerequisites[key] === true),
    'Pilot execution HOLD: one or more mandatory prerequisites are not satisfied');
  assert(Array.isArray(packet.journeys) && packet.journeys.length === IDS.length &&
    new Set(packet.journeys.map(row => row?.id)).size === IDS.length &&
    IDS.every(id => packet.journeys.some(row => row?.id === id)),
  'Pilot packet must contain exactly P01–P17 once');
  for (const row of packet.journeys) validateJourney(row, artifactRoot);
  const counts = Object.fromEntries(['PASS', 'PASS_REDUCED', 'KNOWN_FAIL', 'FAIL', 'BLOCKED', 'NOT_RUN']
    .map(status => [status, packet.journeys.filter(row => row.status === status).length]));
  const ready = counts.FAIL === 0 && counts.BLOCKED === 0 && counts.NOT_RUN === 0 &&
    counts.PASS + counts.PASS_REDUCED + counts.KNOWN_FAIL === IDS.length;
  return {
    run_id: packet.run.id, deployed_sha: packet.run.deployed_sha, tenant_scope: packet.tenant_scope,
    manifest_sha256: sha256(manifestBytes), journey_counts: counts,
    ready_for_supervisor_review: ready, production_posture: 'NO_GO',
  };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    const [manifestPath, signaturePath, publicKeyPath, artifactRoot] = process.argv.slice(2);
    assert(manifestPath && signaturePath && publicKeyPath && artifactRoot,
      'Usage: node scripts/acceptance/pilot-execution.mjs MANIFEST SIG PUBLIC_KEY ARTIFACT_ROOT');
    assert(process.env.A1_EXPECTED_DEPLOYED_SHA && process.env.A1_EXPECTED_ORIGIN,
      'A1_EXPECTED_DEPLOYED_SHA and A1_EXPECTED_ORIGIN are required');
    const result = verifyPilotExecutionPacket({
      manifestBytes: readFileSync(manifestPath), signature: readFileSync(signaturePath),
      publicKeyPem: readFileSync(publicKeyPath), artifactRoot,
      expectedCommit: process.env.A1_EXPECTED_DEPLOYED_SHA, expectedOrigin: process.env.A1_EXPECTED_ORIGIN,
    });
    process.stdout.write(JSON.stringify(result, null, 2) + '\n');
    process.exitCode = result.ready_for_supervisor_review ? 0 : 2;
  } catch (error) {
    process.stderr.write((error instanceof Error ? error.message : 'Pilot evidence rejected') + '\n');
    process.exitCode = 2;
  }
}
