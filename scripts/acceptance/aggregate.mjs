import { requireProof, Blocked, uuid, sha256, artifact } from './evidence.mjs';

const digest = value => typeof value === 'string' && /^[a-f0-9]{64}$/.test(value);
const record = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const exact = (a, b) => JSON.stringify(a) === JSON.stringify(b);
const coverage = (rows, specs) => Array.isArray(rows) && rows.length === specs.length &&
  rows.every(record) && new Set(rows.map(row => row.id)).size === specs.length &&
  specs.every(spec => rows.some(row => row.id === spec.id));

export function verifyReportEnvelope(report, profile, commit, tenant) {
  requireProof(record(report) && /^[a-f0-9]{40}$/.test(commit) && uuid(tenant) &&
    report.schema_version === 2 && report.task === 'A1' && report.profile === 'pilot' &&
    report.commit_sha === commit && report.tenant_id === tenant &&
    report.mode === 'execute' && report.selected_gate === null &&
    report.production_posture === 'NO_GO' && report.pilot_accepted === false,
  'Report identity or release posture mismatch');
  requireProof(coverage(report.gates, profile.gates) && coverage(report.journeys, profile.journeys),
    'Invalid gate or journey coverage');
  for (const spec of profile.gates) {
    const gate = report.gates.find(row => row.id === spec.id);
    requireProof(gate.required === spec.required && gate.title === spec.title &&
      exact(gate.checks, spec.checks), 'Gate contract mismatch: ' + spec.id);
    if (!spec.required) {
      requireProof(gate.status === 'NOT_APPLICABLE' && gate.evidence === undefined,
        'Excluded gate must not supply acceptance evidence');
      continue;
    }
    if (['BLOCKED', 'NOT_RUN'].includes(gate.status)) throw new Blocked('Required gate incomplete: ' + spec.id);
    requireProof(gate.status === 'PASS' && record(gate.evidence), 'Required gate failed: ' + spec.id);
    if (spec.id === 'G01') {
      requireProof(gate.runtime_exit_code === 0 && gate.evidence_exit_code === 0 &&
        typeof gate.evidence.runtime_run_id === 'string' && /^[0-9]+$/.test(gate.evidence.runtime_run_id) &&
        digest(gate.evidence.result_sha256), 'Invalid runtime evidence identity');
    } else {
      requireProof(gate.evidence.name === spec.id + '.observed.json' && digest(gate.evidence.sha256),
        'Invalid observed evidence identity');
    }
  }
  for (const spec of profile.journeys) {
    const journey = report.journeys.find(row => row.id === spec.id);
    requireProof(journey.title === spec.title && journey.actor === spec.actor &&
      exact(journey.gates, spec.gates) && journey.status === 'PASS',
    'Journey contract or verdict mismatch: ' + spec.id);
  }
  requireProof(report.automated_status === 'PASS', 'Aggregate verdict mismatch');
}

export function verifyObservedEnvelope({ observed, gate, proof, proofDigest, commit, tenant, profile }) {
  requireProof(record(observed) && observed.gate_id === gate.id && observed.commit_sha === commit &&
    observed.tenant_id === tenant && observed.proof_sha256 === proofDigest && record(observed.observed),
  'Observed evidence identity mismatch');
  const ids = profile.journeys.filter(j => j.gates.includes(gate.id)).map(j => j.id).sort();
  for (const list of [observed.journeys, gate.evidence.journeys, proof.journeys.map(j => j.id)]) {
    requireProof(Array.isArray(list) && exact([...list].sort(), ids), 'Journey evidence mismatch');
  }
  return observed.observed;
}

export function verifyReleaseEvidence({ proof, evidenceRoot, expectedMarker, expectedOrigin }) {
  const release = proof.release;
  if (!release) throw new Blocked('Signed release identity evidence missing');
  requireProof(proof.owner_approval === true && record(release) &&
    release.origin === expectedOrigin && release.frontend_status === 200 && release.backend_status === 200 &&
    record(release.marker) && digest(release.marker.sha256), 'Release origin, health or approval mismatch');
  const references = proof.checks.find(check => check.id === 'release-identity')?.artifacts;
  requireProof(Array.isArray(references) && references.some(item =>
    item.path === release.marker.path && item.sha256 === release.marker.sha256), 'Release marker not bound to signed check');
  const bytes = artifact(evidenceRoot, release.marker.path);
  requireProof(sha256(bytes) === release.marker.sha256, 'Release marker checksum mismatch');
  const marker = JSON.parse(bytes);
  requireProof(record(marker) && digest(expectedMarker.source_digest) &&
    Object.entries(expectedMarker).every(([key, value]) => marker[key] === value),
  'Deployed source marker mismatch');
  return { owner_approval_attested: true, origin: release.origin, source_digest: marker.source_digest,
    frontend_status: release.frontend_status, backend_status: release.backend_status };
}
