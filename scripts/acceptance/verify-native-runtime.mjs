#!/usr/bin/env node
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { nativeSourceManifest, sha256, verifyNativeFacts } from './native-contract.mjs';
import { scopeFailures } from './scoped-quality.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
try {
  const [dir, commit, run] = process.argv.slice(2);
  assert.ok(dir && !existsSync(join(dir, 'result.env')), 'Mixed native/container evidence rejected');
  const sums = JSON.parse(readFileSync(join(dir, 'NATIVE-SHA256SUMS.json'), 'utf8'));
  assert.deepEqual(Object.keys(sums).sort(), ['native-result.json', 'recovery.json', 'runtime-acceptance.log']);
  for (const [name, sha] of Object.entries(sums)) assert.equal(sha256(readFileSync(join(dir, name))), sha, name);
  const result = JSON.parse(readFileSync(join(dir, 'native-result.json'), 'utf8'));
  const recovery = JSON.parse(readFileSync(join(dir, 'recovery.json'), 'utf8'));
  verifyNativeFacts(result, recovery, commit, run);
  const tenantTables = execFileSync(process.execPath, [join(root, 'scripts/expected-tenant-tables.mjs')],
    { encoding: 'utf8' }).trim().split('\n');
  assert.deepEqual(recovery.observed.tenant_tables, tenantTables, 'Tenant RLS inventory differs from source');
  assert.deepEqual(result.source_manifest, nativeSourceManifest(root), 'Tested native source changed');
  const entrypoints = readdirSync(join(root, 'tests')).filter(f => f.endsWith('.test.mjs')).sort()
    .map(f => 'tests/' + f).concat('scripts/acceptance/pilot-execution.test.mjs');
  assert.deepEqual(result.quality.source.entrypoints, entrypoints, 'Source tests were omitted');
  const manifestBytes = readFileSync(join(root, 'scripts/acceptance/empty-recovery-exclusions.json'));
  assert.equal(result.quality.manifest_sha256, sha256(manifestBytes));
  const manifest = JSON.parse(manifestBytes);
  scopeFailures({ root, manifest, failures: result.quality.source.excluded, kind: 'source' });
  scopeFailures({ root, manifest, failures: result.quality.lint.excluded, kind: 'lint' });
  for (const service of recovery.native_services.services) {
    assert.equal(sha256(readFileSync(service.executable.path)), service.executable.sha256, 'Native executable changed');
  }
  process.stdout.write(`Native runtime evidence verified for ${commit} (${run}); empty-tenant profile, local synthetic acceptance.\n`);
} catch (error) {
  process.stderr.write('Native runtime evidence rejected: ' + error.message + '\n');
  process.exitCode = 1;
}
