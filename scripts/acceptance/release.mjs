import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { computeSourceDigest } from '../release-source-digest.mjs';
import { requireProof } from './evidence.mjs';

export async function expectedRelease(root) {
  const memory = JSON.parse(readFileSync(join(root, 'docs/project-memory.json'), 'utf8'));
  const checkpoint = memory.project.latest_verified_checkpoint;
  const bundle = memory.staging_bundle;
  requireProof(Number.isSafeInteger(checkpoint) && checkpoint > 0 &&
    bundle.source_checkpoint === checkpoint && bundle.deployment_branch === 'staging' &&
    memory.project.live_url === 'https://staging.rektrs.com', 'Invalid staging release configuration');
  return { expectedOrigin: memory.project.live_url, expectedMarker: {
    schema_version: 2, project: memory.project.name, checkpoint, source_checkpoint: checkpoint,
    deployment_branch: 'staging', source_digest_algorithm: 'sha256/rektrs-source-roots-v1',
    source_digest: await computeSourceDigest(root), generated_from: 'docs/project-memory.json',
  } };
}
