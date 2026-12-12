import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { lstatSync, readFileSync, readdirSync } from 'node:fs';
import { join } from 'node:path';
import { verifyRecovery } from './empty-tenant-recovery.mjs';

export const sha256 = bytes => createHash('sha256').update(bytes).digest('hex');
export function nativeSourceManifest(root) {
  const paths = ['package.json', 'package-lock.json', 'apps/platform/composer.json',
    'apps/platform/composer.lock', 'scripts/acceptance/empty-recovery-exclusions.json'];
  function walk(dir) {
    for (const name of readdirSync(join(root, dir)).sort()) {
      const path = join(dir, name), stat = lstatSync(join(root, path));
      if (stat.isDirectory()) walk(path);
      else if (stat.isFile() && /\.(php|mjs|sh|tsx?|ya?ml)$/.test(name)) paths.push(path);
    }
  }
  for (const dir of ['scripts', 'tests', 'app', 'apps/platform/app', 'apps/platform/config',
    'apps/platform/database/migrations', 'apps/platform/tests']) walk(dir);
  return Object.fromEntries([...new Set(paths)].sort().map(p => [p, sha256(readFileSync(join(root, p)))]));
}

export function verifyNativeFacts(result, recovery, expectedCommit, expectedRun) {
  assert.match(expectedCommit, /^[a-f0-9]{40}$/);
  assert.ok(expectedRun === 'local' || /^\d+$/.test(expectedRun), 'Invalid native run ID');
  assert.equal(result.schema_version, 1);
  assert.equal(recovery.schema_version, 1);
  assert.equal(result.evidence_contract, 'native-empty-recovery-v1');
  assert.equal(result.backend, 'native');
  assert.equal(result.profile, 'empty-tenant-recovery');
  assert.equal(result.status, 'PASS');
  assert.equal(result.commit_sha, expectedCommit);
  assert.equal(result.run_id, expectedRun);
  assert.equal(result.production_accepted, false, 'Synthetic local evidence cannot promote production');
  assert.equal(recovery.status, 'PASS');
  assert.equal(recovery.cluster_removed, true);
  assert.equal(recovery.base_commit, expectedCommit);
  assert.equal(recovery.production_accepted, false);
  assert.equal(recovery.onboarding_tests.status, 'PASS');
  for (const name of ['FreshSchoolEmptyScopeTest', 'FreshTenantProvisioningReplayTest',
    'FreshSchoolOnboardingTest', 'FreshSchoolDayOneAcceptanceTest', 'RestoredDatabaseTimezoneTest']) {
    assert.ok(recovery.onboarding_tests.files.includes(`tests/Feature/${name}.php`), 'Onboarding test coverage missing');
  }
  verifyRecovery(recovery.observed, recovery.observed);
  assert.ok(recovery.restore_ms >= 0 && recovery.restore_ms <= recovery.limit_ms);
  const native = recovery.native_services;
  assert.equal(native.status, 'PASS');
  assert.equal(native.valkey, 'PONG');
  assert.equal(native.http_status, 200);
  assert.match(native.worker_receipt, /^worker-probe\|processed\|[a-f0-9]{64}$/);
  assert.match(native.scheduler_inventory, /model:prune/);
  for (const key of ['scheduler_executed', 'rollback_reapplied', 'processes_stopped']) assert.equal(native[key], true);
  assert.deepEqual(native.services.map(s => s.name).sort(), ['app','postgres','scheduler','valkey','worker']);
  for (const service of native.services) {
    assert.equal(service.state, 'running');
    assert.match(service.executable.sha256, /^[a-f0-9]{64}$/);
  }
  assert.equal(result.quality.status, 'PASS');
  assert.equal(result.quality.profile, 'empty-tenant-recovery');
  assert.ok(result.quality.source.counts.tests >= 618);
  assert.equal(result.quality.source.counts.cancelled, 0);
  assert.equal(result.quality.source.counts.skipped, 0);
  assert.equal(result.quality.source.counts.failed, result.quality.source.excluded.length);
  assert.equal(result.quality.lint.errors, result.quality.lint.excluded.length);
}
