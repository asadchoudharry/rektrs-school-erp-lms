import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync } from 'node:fs';
import { relative, resolve } from 'node:path';

const hash = bytes => createHash('sha256').update(bytes).digest('hex');
export function scopeFailures({ root, manifest, failures, kind }) {
  assert.equal(manifest.profile, 'empty-tenant-recovery');
  return failures.map(failure => {
    const file = relative(root, resolve(root, failure.file));
    const entry = manifest[kind].find(e => e.file === file &&
      (kind === 'source' ? e.name === failure.name : e.diagnostics.some(d =>
        d.ruleId === failure.ruleId && d.line === failure.line && d.column === failure.column)));
    assert.ok(entry, `Unscoped ${kind} failure: ${file}: ${failure.name ?? failure.ruleId}`);
    assert.equal(hash(readFileSync(resolve(root, file))), entry.sha256, `Excluded ${file} changed`);
    for (const [path, sha] of Object.entries(entry.guards ?? {})) {
      assert.equal(hash(readFileSync(resolve(root, path))), sha, `Excluded assertion owner ${path} changed`);
    }
    return { ...failure, file, reason: entry.reason };
  });
}

export function runScopedQuality(root) {
  const manifestPath = resolve(root, 'scripts/acceptance/empty-recovery-exclusions.json');
  const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
  const files = readdirSync(resolve(root, 'tests')).filter(f => f.endsWith('.test.mjs'))
    .sort().map(f => 'tests/' + f).concat('scripts/acceptance/pilot-execution.test.mjs');
  const source = spawnSync(process.execPath, ['--test', '--test-reporter=./scripts/acceptance/source-reporter.mjs', ...files],
    { cwd: root, encoding: 'utf8', timeout: 180000, maxBuffer: 32 * 1024 * 1024 });
  assert.ok(!source.error && [0, 1].includes(source.status), 'Source runner failed');
  const report = JSON.parse(source.stdout);
  assert.ok(report.counts.tests >= 618 && report.counts.cancelled === 0 && report.counts.skipped === 0,
    'Incomplete source test coverage');
  assert.equal(report.counts.failed, report.failures.length, 'Unreported source failures');
  const excludedSource = scopeFailures({ root, manifest, failures: report.failures, kind: 'source' });
  const lint = spawnSync(resolve(root, 'node_modules/.bin/eslint'), ['.',
    ...['dist', '.next', 'apps/platform/vendor', 'apps/platform/node_modules',
      'apps/platform/public/build', 'apps/platform/storage'].flatMap(p => ['--ignore-pattern', p]), '--format', 'json'],
  { cwd: root, encoding: 'utf8', timeout: 180000, maxBuffer: 32 * 1024 * 1024 });
  assert.ok(!lint.error && [0, 1].includes(lint.status), 'Lint runner failed');
  const lintResults = JSON.parse(lint.stdout);
  const errors = lintResults.flatMap(row => row.messages.filter(m => m.severity === 2)
    .map(m => ({ file: row.filePath, ruleId: m.ruleId, line: m.line, column: m.column })));
  const excludedLint = scopeFailures({ root, manifest, failures: errors, kind: 'lint' });
  return { status: 'PASS', profile: manifest.profile, manifest_sha256: hash(readFileSync(manifestPath)),
    source: { counts: report.counts, files: files.length, entrypoints: files, excluded: excludedSource },
    lint: { errors: errors.length, excluded: excludedLint } };
}
