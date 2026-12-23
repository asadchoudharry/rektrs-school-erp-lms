import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { verifyNativeFacts } from '../scripts/acceptance/native-contract.mjs';
import { scopeFailures } from '../scripts/acceptance/scoped-quality.mjs';

function fixture() {
  const empty = Object.fromEntries(['households','guardians','students','student_guardians',
    'enrollments','legacy_record_links','tenant_import_plans','tenant_import_batches'].map(k => [k, 0]));
  const observed = { synthetic_only: true, role: { name: 'school_app', super: false, bypass: false },
    rls: { tables: 1, missing: 0 }, tenant_tables: ['tenant_onboarding_runs'],
    tenants: ['a','b'].map((id, i) => ({ id, mode: 'fresh_start', status: i ? 'onboarding' : 'active',
      steps: i ? 4 : 7, isolation: true, replay: true, scope_rejection: true, legacy_rejection: true,
      activation_blocked: true, empty: { ...empty } })) };
  const commit = 'a'.repeat(40);
  const result = { schema_version: 1, evidence_contract: 'native-empty-recovery-v1', backend: 'native',
    profile: 'empty-tenant-recovery', status: 'PASS', commit_sha: commit, run_id: 'local',
    production_accepted: false, quality: { status: 'PASS', profile: 'empty-tenant-recovery',
      source: { counts: { tests: 618, failed: 0, cancelled: 0, skipped: 0 }, excluded: [] }, lint: { errors: 0, excluded: [] } } };
  const recovery = { schema_version: 1, status: 'PASS', cluster_removed: true, base_commit: commit, production_accepted: false,
    observed, restore_ms: 10, limit_ms: 100,
    onboarding_tests: { status: 'PASS', files: ['FreshSchoolEmptyScopeTest', 'FreshTenantProvisioningReplayTest',
      'FreshSchoolOnboardingTest', 'FreshSchoolDayOneAcceptanceTest', 'RestoredDatabaseTimezoneTest']
      .map(n => `tests/Feature/${n}.php`) },
    native_services: { status: 'PASS', valkey: 'PONG', http_status: 200,
      worker_receipt: 'worker-probe|processed|' + 'b'.repeat(64), scheduler_inventory: 'model:prune',
      scheduler_executed: true, rollback_reapplied: true, processes_stopped: true,
      services: ['app','postgres','scheduler','valkey','worker'].map(name => ({ name, state: 'running',
        executable: { sha256: 'c'.repeat(64) } })) } };
  return { result, recovery, commit };
}

test('native evidence requires actual service, role, restore, test and cleanup facts', () => {
  const f = fixture();
  verifyNativeFacts(f.result, f.recovery, f.commit, 'local');
  for (const mutate of [
    x => { x.recovery.native_services.valkey = 'FAIL'; },
    x => { x.recovery.native_services.http_status = 500; },
    x => { x.recovery.native_services.worker_receipt = 'dispatched'; },
    x => { x.recovery.native_services.services.pop(); },
    x => { x.recovery.native_services.scheduler_executed = false; },
    x => { x.recovery.native_services.processes_stopped = false; },
    x => { x.recovery.cluster_removed = false; },
    x => { x.recovery.observed.role.bypass = true; },
    x => { x.recovery.observed.tenants[0].empty.students = 1; },
    x => { x.recovery.onboarding_tests.files.pop(); },
    x => { x.recovery.restore_ms = 101; },
    x => { x.result.production_accepted = true; },
    x => { x.result.backend = 'docker'; },
    x => { x.result.commit_sha = 'd'.repeat(40); },
    x => { x.result.quality.source.counts.skipped = 1; },
  ]) {
    const bad = structuredClone(f); mutate(bad);
    assert.throws(() => verifyNativeFacts(bad.result, bad.recovery, f.commit, 'local'));
  }
  assert.throws(() => verifyNativeFacts(f.result, f.recovery, f.commit, '999'));
});

test('scope exclusions reject new failures and changed tests or assertion owners', () => {
  const dir = mkdtempSync(join(tmpdir(), 'native-scope-'));
  const hash = text => createHash('sha256').update(text).digest('hex');
  try {
    writeFileSync(join(dir, 'test.mjs'), 'baseline'); writeFileSync(join(dir, 'owner.php'), 'owner');
    const manifest = { profile: 'empty-tenant-recovery', source: [{ file: 'test.mjs', name: 'known',
      sha256: hash('baseline'), guards: { 'owner.php': hash('owner') } }], lint: [{ file: 'owner.php',
      sha256: hash('owner'), diagnostics: [{ ruleId: 'known-rule', line: 1, column: 1 }] }] };
    const source = [{ file: join(dir, 'test.mjs'), name: 'known' }];
    assert.equal(scopeFailures({ root: dir, manifest, failures: source, kind: 'source' }).length, 1);
    assert.throws(() => scopeFailures({ root: dir, manifest, failures: [{ ...source[0], name: 'new' }], kind: 'source' }));
    assert.throws(() => scopeFailures({ root: dir, manifest, failures: [{ file: 'owner.php', ruleId: 'new-rule', line: 1, column: 1 }], kind: 'lint' }));
    writeFileSync(join(dir, 'owner.php'), 'regression');
    assert.throws(() => scopeFailures({ root: dir, manifest, failures: source, kind: 'source' }));
    writeFileSync(join(dir, 'owner.php'), 'owner'); writeFileSync(join(dir, 'test.mjs'), 'changed');
    assert.throws(() => scopeFailures({ root: dir, manifest, failures: source, kind: 'source' }));
  } finally { rmSync(dir, { recursive: true, force: true }); }
});
