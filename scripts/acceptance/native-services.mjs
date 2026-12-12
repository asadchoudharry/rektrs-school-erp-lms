import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { createHash, randomBytes, randomInt } from 'node:crypto';
import { closeSync, existsSync, openSync, readFileSync, readlinkSync } from 'node:fs';
import { join } from 'node:path';

const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const pause = ms => Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, ms);
function alive(pid) {
  try { return !/\) [ZX] /.test(readFileSync(`/proc/${pid}/stat`, 'utf8')); } catch { return false; }
}
function executable(pid) {
  const path = readlinkSync(`/proc/${pid}/exe`);
  return { path, sha256: hash(readFileSync(path)) };
}

export function verifyNativeServices({ run, env, php, platform, dir, db }) {
  const valkey = process.env.VALKEY_SERVER || 'valkey-server';
  const cli = process.env.VALKEY_CLI || 'valkey-cli';
  const version = spawnSync(valkey, ['--version'], { encoding: 'utf8' });
  assert.ok(version.status === 0 && /Valkey server v=/.test(version.stdout), 'Local Valkey executable required');
  const port = String(randomInt(20000, 60000)), appPort = String(randomInt(20000, 60000));
  const secret = randomBytes(32).toString('hex');
  const overrides = { CACHE_STORE: 'redis', QUEUE_CONNECTION: 'redis', REDIS_URL: '',
    REDIS_HOST: '127.0.0.1', REDIS_PORT: port, REDIS_PASSWORD: secret,
    REDIS_PREFIX: 'synthetic-native-', PHP_CLI_SERVER_WORKERS: '1' };
  const serviceEnv = { ...env, ...overrides };
  const processes = [];
  function start(name, bin, args) {
    const fd = openSync(join(dir, name + '.log'), 'w', 0o600);
    const child = spawn(bin, args, { cwd: platform, env: serviceEnv,
      detached: true, stdio: ['ignore', fd, fd] });
    closeSync(fd);
    assert.ok(child.pid, `${name} failed to spawn`);
    processes.push({ name, pid: child.pid });
    return child.pid;
  }
  const artisan = args => run(php, ['artisan', ...args], { db, envOverrides: overrides });
  let result;
  try {
    start('valkey', valkey, ['--bind', '127.0.0.1', '--port', port, '--save', '',
      '--appendonly', 'no', '--requirepass', secret, '--dir', dir]);
    let pong = false;
    for (let attempt = 0; attempt < 40; attempt++) {
      const r = spawnSync(cli, ['-h', '127.0.0.1', '-p', port, '-a', secret, '--no-auth-warning', 'PING'],
        { encoding: 'utf8', timeout: 1000 });
      if (r.status === 0 && r.stdout.trim() === 'PONG') { pong = true; break; }
      pause(100);
    }
    assert.ok(pong, 'Native Valkey did not answer authenticated PING');
    // The disposable test DB owns this rollback/reapply, not either recovered tenant.
    artisan(['migrate:rollback', '--step=1', '--force', '--no-interaction']);
    artisan(['migrate', '--force', '--no-interaction']);
    const migrations = artisan(['migrate:status', '--no-ansi']);
    assert.ok(!/Pending/.test(migrations) && /Ran/.test(migrations), 'Migrations are incomplete');
    start('worker', php, ['artisan', 'queue:work', '--queue=runtime', '--sleep=1', '--tries=1', '--timeout=20']);
    start('scheduler', php, ['artisan', 'schedule:work', '--no-interaction']);
    start('app', php, ['artisan', 'serve', '--host=127.0.0.1', '--port=' + appPort, '--no-reload']);
    let health;
    for (let attempt = 0; attempt < 40; attempt++) {
      const r = spawnSync('curl', ['--fail', '--silent', '--noproxy', '*', '--max-time', '1',
        '-w', '\n%{http_code}', `http://127.0.0.1:${appPort}/up`], { encoding: 'utf8' });
      if (r.status === 0 && r.stdout.endsWith('\n200')) { health = r.stdout; break; }
      pause(100);
    }
    assert.ok(health, 'Native Laravel HTTP health failed');
    const key = 'synthetic-native-worker-' + randomBytes(8).toString('hex');
    const tenant = '00000000-0000-7000-8000-000000000041';
    artisan(['runtime:worker-probe', tenant, key, '--dispatch']);
    const receipt = artisan(['runtime:worker-probe', tenant, key, '--wait=15']).trim();
    assert.equal(receipt, 'worker-probe|processed|' + hash(key), 'Persistent worker receipt missing');
    const scheduler = artisan(['schedule:list', '--no-ansi']);
    assert.match(scheduler, /model:prune/);
    artisan(['schedule:run', '--no-interaction']);
    const services = processes.map(p => {
      assert.ok(alive(p.pid), `${p.name} did not persist`);
      return { name: p.name, state: 'running', executable: executable(p.pid) };
    });
    const pgPid = Number(readFileSync(join(dir, 'cluster/postmaster.pid'), 'utf8').split('\n')[0]);
    assert.ok(alive(pgPid), 'Native PostgreSQL is not running');
    services.push({ name: 'postgres', state: 'running', executable: executable(pgPid) });
    result = { status: 'PASS', valkey: 'PONG', valkey_version: version.stdout.trim(),
      http_status: 200, http_body_sha256: hash(health), worker_receipt: receipt,
      scheduler_inventory: scheduler, scheduler_executed: true, rollback_reapplied: true,
      migrations_sha256: hash(migrations), services };
  } finally {
    for (const p of processes.reverse()) {
      try { process.kill(-p.pid, 'SIGTERM'); } catch (error) { if (error.code !== 'ESRCH') throw error; }
    }
    for (let attempt = 0; attempt < 30 && processes.some(p => alive(p.pid)); attempt++) pause(100);
    for (const p of processes) {
      if (alive(p.pid)) { try { process.kill(-p.pid, 'SIGKILL'); } catch { /* verified below */ } }
    }
    pause(100);
    assert.ok(processes.every(p => !alive(p.pid)), 'Native service cleanup failed');
  }
  assert.ok(result && existsSync(dir), 'Native runtime was not verified');
  return { ...result, processes_stopped: true };
}
