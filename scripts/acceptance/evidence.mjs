import { createHash, createPublicKey, verify } from 'node:crypto';
import { readFileSync, lstatSync, realpathSync } from 'node:fs';
import { resolve, relative, isAbsolute } from 'node:path';

export const sha256 = bytes => createHash('sha256').update(bytes).digest('hex');
export const uuid = value => typeof value === 'string' &&
  /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(value);
export class Blocked extends Error {}
export function requireProof(condition, message) {
  if (!condition) throw new Error(message);
}
export function artifact(root, name) {
  requireProof(typeof name === 'string' && /^[A-Za-z0-9][A-Za-z0-9._/-]*$/.test(name) &&
    !name.split('/').some(p => p === '..' || p === '.' || !p), 'Unsafe artifact name');
  const base = realpathSync(root);
  const file = resolve(base, name);
  const rel = relative(base, realpathSync(file));
  requireProof(rel && !rel.startsWith('..') && !isAbsolute(rel) &&
    lstatSync(file).isFile() && !lstatSync(file).isSymbolicLink(), 'Unsafe artifact');
  return readFileSync(file);
}
export function loadProof({ root, key, commit, gate, profile, tenant }) {
  if (!root || !key || !tenant) throw new Blocked('External evidence directory, trusted public key and pilot tenant required');
  requireProof(uuid(tenant), 'Invalid pilot tenant');
  let bytes, signature;
  try {
    bytes = artifact(root, gate + '.json');
    signature = artifact(root, gate + '.sig');
  } catch (error) {
    if (error.code === 'ENOENT') throw new Blocked('Signed gate evidence missing');
    throw error;
  }
  const publicKey = createPublicKey(readFileSync(key));
  requireProof(publicKey.asymmetricKeyType === 'ed25519' &&
    verify(null, bytes, publicKey, signature), 'Invalid external evidence signature');
  const proof = JSON.parse(bytes);
  requireProof(proof.schema_version === 2 && proof.commit_sha === commit &&
    proof.gate_id === gate && proof.tenant_id === tenant, 'Evidence identity mismatch');
  const expected = profile.gates.find(g => g.id === gate).checks;
  requireProof(Array.isArray(proof.checks) && proof.checks.length === expected.length &&
    new Set(proof.checks.map(c => c.id)).size === expected.length, 'Invalid check coverage');
  const journeys = profile.journeys.filter(j => j.gates.includes(gate));
  requireProof(Array.isArray(proof.journeys) && proof.journeys.length === journeys.length &&
    new Set(proof.journeys.map(j => j.id)).size === journeys.length, 'Invalid journey coverage');
  const used = new Set();
  function checkArtifact(row) {
    requireProof(row && row.status === 'PASS' && Array.isArray(row.artifacts) &&
      row.artifacts.length > 0, 'Missing successful evidence');
    for (const item of row.artifacts) {
      requireProof(item && /^[a-f0-9]{64}$/.test(item.sha256) &&
        sha256(artifact(root, item.path)) === item.sha256, 'Artifact checksum mismatch');
      used.add(item.path);
    }
  }
  for (const id of expected) checkArtifact(proof.checks.find(c => c.id === id));
  for (const j of journeys) {
    const row = proof.journeys.find(x => x.id === j.id);
    requireProof(row?.actor === j.actor && Array.isArray(row.actor_hashes) &&
      row.actor_hashes.length >= (j.actor.includes(' and ') ? 2 : 1) &&
      row.actor_hashes.every(h => /^[a-f0-9]{64}$/.test(h)) &&
      new Set(row.actor_hashes).size === row.actor_hashes.length, 'Actor evidence mismatch');
    checkArtifact(row);
  }
  return { proof, digest: sha256(bytes), artifacts: [...used].sort() };
}
