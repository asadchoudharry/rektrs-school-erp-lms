#!/usr/bin/env node
// Focused local regression, not the canonical runtime or production restore gate.
import { spawnSync } from 'node:child_process';
import { createHash, randomBytes, randomInt } from 'node:crypto';
import { chmodSync, existsSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { isDeepStrictEqual } from 'node:util';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const digest = value => createHash('sha256').update(value).digest('hex');
const assert = (ok, message) => { if (!ok) throw new Error(message); };

export function verifyRecovery(source, restored) {
  assert(source?.synthetic_only === true && restored?.synthetic_only === true,
    'Only synthetic recovery evidence is accepted');
  assert(source.role?.name === 'school_app' && source.role.super === false && source.role.bypass === false,
    'Recovery requires the unprivileged school_app role');
  assert(Array.isArray(source.tenants) && source.tenants.length === 2,
    'Two independently provisioned empty tenants are required');
  assert(new Set(source.tenants.map(t => t.id)).size === 2, 'Tenant identities must differ');
  assert(source.tenants.some(t => t.status === 'active') && source.tenants.some(t => t.status === 'onboarding'),
    'Completed and pending native onboarding must both survive recovery');
  for (const t of source.tenants) {
    assert(t.mode === 'fresh_start' &&
      ((t.status === 'onboarding' && t.steps === 4) || (t.status === 'active' && t.steps === 7)) &&
      t.isolation === true && t.replay === true && t.scope_rejection === true &&
      t.legacy_rejection === true && t.activation_blocked === true,
    'Fresh onboarding controls were not independently verified');
    const keys = ['households','guardians','students','student_guardians','enrollments',
      'legacy_record_links','tenant_import_plans','tenant_import_batches'];
    assert(t.empty && Object.keys(t.empty).length === keys.length &&
      keys.every(k => t.empty[k] === 0), 'A new tenant contains learner/family/import data');
  }
  assert(source.rls?.tables > 0 && source.rls.missing === 0 &&
    source.rls.tables === source.tenant_tables?.length, 'Exact forced-RLS inventory required');
  assert(isDeepStrictEqual(source, restored), 'Source and restored application truth differ');
}

export function runRecovery({ output, limitMs = 120000, runtimeChecks } = {}) {
  assert(process.env.REKTRS_SYNTHETIC_RECOVERY === 'yes', 'Set REKTRS_SYNTHETIC_RECOVERY=yes');
  assert(Number.isSafeInteger(limitMs) && limitMs > 0, 'Invalid recovery time limit');
  assert(output && !existsSync(output) && !existsSync(output + '.sha256'), 'Provide a new evidence output path');
  const platform = join(root, 'apps/platform');
  assert(existsSync(join(platform, 'vendor/autoload.php')), 'Install Laravel development dependencies first');
  const php = process.env.PHP_BINARY || 'php';
  const pg = name => process.env.PG_BIN ? join(process.env.PG_BIN, name) : name;
  const dir = mkdtempSync(join(tmpdir(), 'rektrs-empty-recovery-'));
  chmodSync(dir, 0o700);
  const cluster = join(dir, 'cluster');
  const port = String(randomInt(20000, 60000));
  const password = randomBytes(32).toString('hex');
  const passwordFile = join(dir, 'password');
  writeFileSync(passwordFile, password + '\n', { mode: 0o600 });
  const suffix = randomBytes(6).toString('hex');
  const sourceDb = `rektrs_empty_${suffix}_source`, restoredDb = `rektrs_empty_${suffix}_restored`;
  const testsDb = `rektrs_empty_${suffix}_tests`;
  const testEnvPath = join(platform, '.env.testing');
  let createdTestEnv = false;
  // Ignore all inherited database/service/connection options. This process
  // creates its own cluster and never accepts an external database or dump.
  const env = Object.fromEntries(Object.entries(process.env)
    .filter(([k]) => !/^(PG|DB_|DATABASE_URL|APP_|MAIL_|QUEUE_|CACHE_|SESSION_|REDIS_)/.test(k)));
  Object.assign(env, {
    APP_ENV: 'testing', APP_KEY: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
    APP_CONFIG_CACHE: join(dir, 'no-config-cache.php'),
    REKTRS_SYNTHETIC_RECOVERY: 'yes',
    REKTRS_RECOVERY_ROOT: dir,
    DB_CONNECTION: 'pgsql', DB_URL: '', DATABASE_URL: '', DB_HOST: '127.0.0.1', DB_PORT: port,
    DB_USERNAME: 'school_app', DB_PASSWORD: password, DB_SSLMODE: 'disable',
    PGPASSWORD: password,
    CACHE_STORE: 'array', QUEUE_CONNECTION: 'sync', SESSION_DRIVER: 'array', MAIL_MAILER: 'array',
    BCRYPT_ROUNDS: '4', ONBOARDING_SELF_SERVICE: 'false',
  });
  function run(bin, args, { input, binary = false, timeout = 120000, db = sourceDb, envOverrides = {} } = {}) {
    const r = spawnSync(bin, args, { cwd: platform, env: { ...env, DB_DATABASE: db, ...envOverrides },
      input, encoding: binary ? undefined : 'utf8', timeout, maxBuffer: 64 * 1024 * 1024 });
    if (r.error || r.status !== 0) {
      const startupLog = args.at(-1) === 'start' && existsSync(join(dir, 'postgres.log'))
        ? readFileSync(join(dir, 'postgres.log'), 'utf8').slice(-2000) : '';
      const details = (String(r.stderr) + (binary ? '' : String(r.stdout))).replaceAll(password, '[redacted]').slice(-5000);
      // No subprocess environment or dump bytes are included in failure output.
      throw new Error(`Recovery command failed: ${bin} ${args[0] ?? ''}: ${r.error?.message ?? details}${startupLog}`);
    }
    return r.stdout;
  }
  let started = false;
  let evidence;
  try {
    if (!existsSync(testEnvPath)) {
      writeFileSync(testEnvPath, '# Temporary isolated recovery test environment\n', { flag: 'wx', mode: 0o600 });
      createdTestEnv = true;
    }
    run(pg('initdb'), ['-D', cluster, '-U', 'recovery_admin', '--auth-local=reject',
      '--auth-host=scram-sha-256', '--pwfile', passwordFile, '--no-locale', '-E', 'UTF8']);
    run(pg('pg_ctl'), ['-D', cluster, '-l', join(dir, 'postgres.log'), '-o',
      `-p ${port} -c listen_addresses=127.0.0.1 -c unix_socket_directories='' -c max_connections=20 -c timezone=Asia/Karachi`, '-w', 'start']);
    started = true;
    const connection = ['-h', '127.0.0.1', '-p', port];
    run(pg('psql'), [...connection, '-X', '-v', 'ON_ERROR_STOP=1', '-U', 'recovery_admin', '-d', 'postgres'], {
      input: `CREATE ROLE school_app LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD '${password}';\nCREATE DATABASE ${sourceDb} OWNER school_app;\nCREATE DATABASE ${restoredDb} OWNER school_app;\nCREATE DATABASE ${testsDb} OWNER school_app;\n`,
    });
    const serverTimezone = run(pg('psql'), [...connection, '-X', '-qAt', '-v', 'ON_ERROR_STOP=1',
      '-U', 'recovery_admin', '-d', 'postgres'], { input: 'SHOW TimeZone;\n' }).trim();
    assert(serverTimezone === 'Asia/Karachi', 'Regional restore-server timezone regression was not exercised');
    const testFiles = ['FreshSchoolEmptyScopeTest', 'FreshTenantProvisioningReplayTest',
      'FreshSchoolOnboardingTest', 'FreshSchoolDayOneAcceptanceTest', 'RestoredDatabaseTimezoneTest']
      .map(name => `tests/Feature/${name}.php`);
    const onboardingTests = run(php, ['artisan', 'test', '--compact', ...testFiles], { db: testsDb });
    const runtime = runtimeChecks?.({ run, env: { ...env, DB_DATABASE: testsDb }, php, pg, platform, dir, db: testsDb });
    run(php, ['artisan', 'migrate', '--force', '--no-interaction']);
    const fixture = join(platform, 'tests/Support/empty-tenant-recovery.php');
    const source = JSON.parse(run(php, [fixture, 'provision']));
    const expectedTables = run(process.execPath, [join(root, 'scripts/expected-tenant-tables.mjs')])
      .trim().split('\n');
    assert(isDeepStrictEqual(source.tenant_tables, expectedTables),
      'Migration/RLS inventory drift: missing=' + expectedTables.filter(t => !source.tenant_tables.includes(t)).join(',') +
      '; unexpected=' + source.tenant_tables.filter(t => !expectedTables.includes(t)).join(','));
    // Only the throwaway cluster's backup operator can dump all forced-RLS
    // tenants. Application reads and restored verification stay school_app.
    const backup = run(pg('pg_dump'), [...connection, '-U', 'recovery_admin', '-d', sourceDb, '-Fc'], { binary: true });
    assert(backup.subarray(0, 5).toString() === 'PGDMP', 'Invalid PostgreSQL custom archive');
    const backupHash = digest(backup);
    const recoveryStarted = Date.now();
    run(pg('pg_restore'), [...connection, '-U', 'school_app', '-d', restoredDb, '--exit-on-error'], { input: backup });
    const restored = JSON.parse(run(php, [fixture, 'verify'], { db: restoredDb }));
    verifyRecovery(source, restored);
    const restoreMs = Date.now() - recoveryStarted;
    assert(restoreMs <= limitMs, 'Synthetic recovery exceeded its time objective');
    // The source must remain unchanged after backup and isolated verification.
    verifyRecovery(source, JSON.parse(run(php, [fixture, 'verify'])));
    const sourceManifest = Object.fromEntries([
      'apps/platform/app/Domain/Onboarding/Support/FreshSchoolDatabase.php',
      'apps/platform/tests/Support/empty-tenant-recovery.php',
      'apps/platform/tests/Feature/FreshSchoolEmptyScopeTest.php',
      'apps/platform/config/database.php',
      'apps/platform/tests/Feature/RestoredDatabaseTimezoneTest.php',
      'scripts/acceptance/empty-tenant-recovery.mjs', 'scripts/expected-tenant-tables.mjs',
      'scripts/tenant-table-inventory.mjs',
    ].map(path => [path, digest(readFileSync(join(root, path)))]));
    evidence = { schema_version: 1, status: 'PASS', synthetic_only: true,
      scope: 'local_empty_tenant_database_recovery', production_accepted: false,
      base_commit: run('git', ['rev-parse', 'HEAD']).trim(),
      server_timezone: serverTimezone, application_timezone: 'UTC',
      archive_sha256: backupHash, source_manifest: sourceManifest,
      restore_ms: restoreMs, limit_ms: limitMs,
      onboarding_tests: { status: 'PASS', files: testFiles, output: onboardingTests }, observed: restored };
    if (runtime) evidence.native_services = runtime;
  } finally {
    if (started || existsSync(join(cluster, 'postmaster.pid'))) {
      // A failed stop preserves the directory for diagnosis; never leave an
      // untracked server while reporting successful cleanup.
      run(pg('pg_ctl'), ['-D', cluster, '-m', 'immediate', '-w', 'stop']);
    }
    rmSync(dir, { recursive: true, force: true });
    if (createdTestEnv) rmSync(testEnvPath);
  }
  evidence.cluster_removed = !existsSync(dir);
  writeFileSync(output, JSON.stringify(evidence, null, 2) + '\n', { flag: 'wx', mode: 0o600 });
  writeFileSync(output + '.sha256', digest(readFileSync(output)) + '\n', { flag: 'wx', mode: 0o600 });
  return evidence;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  try {
    assert(process.argv.length === 3, 'Usage: node scripts/acceptance/empty-tenant-recovery.mjs <new-report.json>');
    const result = runRecovery({ output: resolve(process.argv[2]) });
    process.stdout.write(`PASS: 2 empty tenants restored with exact application/RLS truth (${result.restore_ms} ms)\n`);
  } catch (error) {
    process.stderr.write(String(error.message) + '\n');
    process.exitCode = 1;
  }
}
