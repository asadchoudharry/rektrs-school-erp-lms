import assert from 'node:assert/strict';
import test from 'node:test';
import { dockerCapability } from '../scripts/acceptance/docker-capability.mjs';

test('missing Docker is a precise blockage, not successful runtime evidence', () => {
  let calls = 0;
  const result = dockerCapability({ env: {}, run: () => { calls++; return { error: { code: 'ENOENT' } }; } });
  assert.equal(result.status, 'BLOCKED');
  assert.match(result.reason, /ENOENT/);
  assert.equal(result.production_accepted, false);
  assert.equal(calls, 1);
});

test('capability probe never contacts explicit or remote Docker endpoints', () => {
  for (const env of [{ DOCKER_HOST: 'tcp://example.com:2376' }, { DOCKER_CONTEXT: 'live' }]) {
    const calls = [];
    const result = dockerCapability({ env, run: (_, args) => { calls.push(args); return { status: 0 }; } });
    assert.equal(result.status, 'BLOCKED');
    assert.deepEqual(calls, [['--version']]);
  }
  const calls = [];
  const result = dockerCapability({ env: {}, run: (_, args) => {
    calls.push(args);
    return { status: 0, stdout: JSON.stringify('ssh://example.com') };
  } });
  assert.equal(result.status, 'BLOCKED');
  assert.equal(calls.length, 2);
});

test('local CLI presence alone cannot certify a running daemon', () => {
  const run = (_, args) => args[0] === 'context'
    ? { status: 0, stdout: JSON.stringify('unix:///var/run/docker.sock') }
    : { status: args[0] === 'version' ? 1 : 0, stdout: '' };
  assert.equal(dockerCapability({ env: {}, run }).status, 'BLOCKED');
  assert.equal(dockerCapability({ env: {}, run: (_, args) => args[0] === 'version'
    ? { status: 0, stdout: '27.5.1\n' } : run(_, args) }).status, 'AVAILABLE');
});
