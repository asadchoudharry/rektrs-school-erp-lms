#!/usr/bin/env node
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runRecovery } from './empty-tenant-recovery.mjs';
import { verifyNativeServices } from './native-services.mjs';
import { nativeSourceManifest, sha256 } from './native-contract.mjs';
import { runScopedQuality } from './scoped-quality.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const dir = resolve(root, process.env.RUNTIME_EVIDENCE_DIR || 'artifacts/runtime-acceptance-native');
function command(bin, args, cwd = root) {
  const r = spawnSync(bin, args, { cwd, encoding: 'utf8', timeout: 180000, maxBuffer: 32 * 1024 * 1024 });
  assert.ok(!r.error && r.status === 0, `${bin} ${args[0]} failed: ${(r.stderr || r.stdout || '').slice(-1500)}`);
  return r.stdout;
}
try {
  mkdirSync(dir, { recursive: true, mode: 0o700 });
  assert.ok(!existsSync(join(dir, 'native-result.json')) && !existsSync(join(dir, 'result.env')), 'Use a fresh evidence directory');
  const commit = process.env.GITHUB_SHA || command('git', ['rev-parse', 'HEAD']).trim();
  const run = process.env.GITHUB_RUN_ID || 'local';
  const log = [];
  function checked(label, fn) { const r = fn(); log.push(label + '|PASS'); process.stdout.write(label + ': PASS\n'); return r; }
  checked('root-build', () => command('npm', ['run', 'build']));
  checked('root-artifact', () => command('npm', ['run', 'validate:artifact']));
  checked('laravel-build', () => command('npm', ['run', 'build'], join(root, 'apps/platform')));
  checked('laravel-types', () => command('npm', ['run', 'types:check'], join(root, 'apps/platform')));
  checked('pint', () => command(process.env.PHP_BINARY || 'php', ['vendor/bin/pint', '--test',
    'config/database.php', 'tests/Feature/RestoredDatabaseTimezoneTest.php'], join(root, 'apps/platform')));
  checked('larastan', () => command(process.env.PHP_BINARY || 'php',
    ['vendor/bin/phpstan', 'analyse', '--no-progress', '--memory-limit=1G'], join(root, 'apps/platform')));
  const quality = checked('scoped-source-lint', () => runScopedQuality(root));
  process.env.REKTRS_SYNTHETIC_RECOVERY = 'yes';
  const recovery = checked('native-postgresql-valkey-worker-scheduler-restore', () => runRecovery({
    output: join(dir, 'recovery.json'), runtimeChecks: verifyNativeServices,
  }));
  const result = { schema_version: 1, evidence_contract: 'native-empty-recovery-v1', backend: 'native',
    profile: 'empty-tenant-recovery', status: 'PASS', commit_sha: commit, run_id: run,
    production_accepted: false, quality, source_manifest: nativeSourceManifest(root),
    recovery_ms: recovery.restore_ms };
  writeFileSync(join(dir, 'native-result.json'), JSON.stringify(result, null, 2) + '\n', { flag: 'wx', mode: 0o600 });
  writeFileSync(join(dir, 'runtime-acceptance.log'), log.join('\n') + '\n', { flag: 'wx', mode: 0o600 });
  writeFileSync(join(dir, 'NATIVE-SHA256SUMS.json'), JSON.stringify(Object.fromEntries(
    ['native-result.json', 'recovery.json', 'runtime-acceptance.log'].map(name =>
      [name, sha256(readFileSync(join(dir, name)))])), null, 2) + '\n', { flag: 'wx', mode: 0o600 });
  process.stdout.write(command('bash', ['scripts/verify-runtime-evidence.sh', dir, commit, run]));
} catch (error) {
  process.stderr.write('Native canonical gate failed: ' + error.message + '\n');
  process.exitCode = 1;
}
