import { spawnSync } from 'node:child_process';
import { readFileSync, mkdtempSync, mkdirSync, writeFileSync, existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { executeAdapter } from './adapters.mjs';
import { Blocked, sha256 } from './evidence.mjs';

const root = fileURLToPath(new URL('../../', import.meta.url));
const profile = JSON.parse(readFileSync(new URL('../../apps/platform/tests/Fixtures/acceptance-pilot.json', import.meta.url), 'utf8'));
const args = process.argv.slice(2);
let preflight = false;
let gate = null;
for (let i = 0; i < args.length; i++) {
  if (args[i] === '--profile' && args[i + 1] === 'pilot') i++;
  else if (args[i] === '--preflight' && !preflight) preflight = true;
  else if (args[i] === '--gate' && gate === null && profile.gates.some(g => g.id === args[i + 1])) gate = args[++i];
  else { console.error('Invalid arguments; use --profile pilot [--preflight] [--gate G01..G07]'); process.exit(3); }
}
function command(cmd, argv, options = {}) {
  return spawnSync(cmd, argv, { cwd: root, encoding: 'utf8', ...options });
}
const head = command('git', ['rev-parse', 'HEAD']);
const commit = head.stdout?.trim();
const dirty = command('git', ['status', '--porcelain', '--untracked-files=normal']);
if (head.status !== 0 || !/^[a-f0-9]{40}$/.test(commit ?? '') || dirty.status !== 0 || dirty.stdout.trim()) {
  console.error('A clean Git checkout is required for commit-bound evidence.');
  process.exit(3);
}
const dir = mkdtempSync(join(tmpdir(), 'rektrs-a1-'));
const runtime = join(dir, 'runtime');
mkdirSync(runtime);
const report = {
  schema_version: 2, task: 'A1', profile: 'pilot', commit_sha: commit,
  run_id: dir.split('/').pop(), mode: preflight ? 'preflight' : 'execute',
  selected_gate: gate, production_posture: 'NO_GO', tenant_id: process.env.A1_TENANT_ID ?? null,
  gates: profile.gates.map(g => ({ ...g, status: g.required ? 'NOT_RUN' : 'NOT_APPLICABLE', reason: g.required ? 'Not executed' : 'Web-only pilot' })),
  journeys: profile.journeys.map(j => ({ ...j, status: 'NOT_RUN' })),
};
const selected = report.gates.filter(g => g.required && (!gate || g.id === gate));
for (const g of selected) {
  if (preflight) continue;
  if (g.id !== 'G01') {
    try {
      const evidence = await executeAdapter({gate:g.id,profile,commit,dir});
      g.status='PASS';
      g.reason='Signed external evidence and applicable independent checks verified';
      g.evidence=evidence;
    } catch(error) {
      g.status=error instanceof Blocked?'BLOCKED':'FAIL';
      g.reason=error instanceof Blocked?error.message:'Adapter rejected evidence or execution failed';
    }
    continue;
  }
  // Canonical runtime destroys its own Compose volumes. Never run against a remote daemon.
  const context = command('docker', ['context', 'show']);
  const endpoint = command('docker', ['context', 'inspect', '--format', '{{.Endpoints.docker.Host}}']);
  const docker = command('docker', ['info', '--format', '{{.ServerVersion}}']);
  const compose = command('docker', ['compose', 'version']);
  if (process.env.DOCKER_HOST || process.env.DOCKER_CONTEXT || context.status !== 0 ||
      endpoint.status !== 0 || !/^unix:\/\//.test(endpoint.stdout.trim()) ||
      docker.status !== 0 || compose.status !== 0 ||
      !existsSync(join(root, 'compose.runtime.yaml'))) {
    g.status = 'BLOCKED';
    g.reason = 'Local Docker/Compose runtime unavailable or remote override present';
    continue;
  }
  // A unique numeric run ID avoids colliding with canonical local Compose runs.
  const run = String(Date.now()) + String(process.pid);
  const env = { ...process.env, GITHUB_SHA: commit, GITHUB_RUN_ID: run, RUNTIME_EVIDENCE_DIR: runtime };
  const result = command('bash', ['scripts/runtime-acceptance.sh'], { env, stdio: 'inherit' });
  g.runtime_exit_code = result.status;
  if (result.status !== 0) {
    g.status = 'FAIL'; g.reason = 'Canonical runtime did not complete successfully'; continue;
  }
  const verify = command('bash', ['scripts/verify-runtime-evidence.sh', runtime, commit, run], { env, stdio: 'inherit' });
  g.evidence_exit_code = verify.status;
  g.status = verify.status === 0 ? 'PASS' : 'FAIL';
  g.reason = verify.status === 0 ? 'Canonical runtime and evidence verifier completed locally; not CI or UAT evidence' : 'Canonical evidence rejected';
  g.evidence = {runtime_run_id:run,result_sha256:sha256(readFileSync(join(runtime,'result.env')))};
}
for(const j of report.journeys){
  const mapped=j.gates.map(id=>report.gates.find(g=>g.id===id));
  j.status=mapped.some(g=>g.status==='FAIL')?'FAIL':
    mapped.every(g=>g.status==='PASS'&&g.evidence?.journeys?.includes(j.id))?'PASS':
    mapped.some(g=>g.status==='BLOCKED')?'BLOCKED':'NOT_RUN';
}
const statuses = selected.map(g => g.status);
report.automated_status = statuses.includes('FAIL') ? 'FAIL' :
  statuses.length === 0 ? 'NOT_APPLICABLE' :
  statuses.every(s => s === 'PASS') ? 'PASS' : preflight ? 'NOT_RUN' : 'BLOCKED';
report.pilot_accepted = false; // Supervisor must verify the aggregate and approve separately.
writeFileSync(join(dir, 'report.json'), JSON.stringify(report, null, 2) + '\n', { mode: 0o600, flag: 'wx' });
console.log(JSON.stringify({ report: join(dir, 'report.json'), status: report.automated_status }));
process.exit(report.automated_status === 'FAIL' ? 1 : report.automated_status === 'BLOCKED' ? 2 : 0);
