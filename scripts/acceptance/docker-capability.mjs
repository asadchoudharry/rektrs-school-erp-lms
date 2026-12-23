#!/usr/bin/env node
// Read-only capability evidence: never install/start Docker or change context.
import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export function dockerCapability({ run = spawnSync, env = process.env } = {}) {
  const command = args => run('docker', args, { env, encoding: 'utf8', timeout: 10000 });
  const cli = command(['--version']);
  const blocked = reason => ({ status: 'BLOCKED', reason, production_accepted: false });
  if (cli.error?.code === 'ENOENT') return blocked('docker executable absent (ENOENT)');
  if (cli.error || cli.status !== 0) return blocked('docker CLI probe failed');
  // An inherited endpoint might be a live VPS. Do not contact it, even to probe.
  if (env.DOCKER_HOST || env.DOCKER_CONTEXT) return blocked('explicit Docker endpoint/context configured; no daemon contacted');
  const context = command(['context', 'inspect', '--format', '{{json .Endpoints.docker.Host}}']);
  if (context.error || context.status !== 0) return blocked('current Docker endpoint cannot be verified locally');
  let endpoint;
  try { endpoint = JSON.parse(context.stdout); } catch { return blocked('invalid Docker context metadata'); }
  if (typeof endpoint !== 'string' || !endpoint.startsWith('unix:///')) {
    return blocked('non-local Docker endpoint; no daemon contacted');
  }
  const server = command(['version', '--format', '{{.Server.Version}}']);
  if (server.error || server.status !== 0 || !/^\d+\.\d+/.test(String(server.stdout).trim())) {
    return blocked('local Docker daemon unavailable');
  }
  return { status: 'AVAILABLE', transport: 'local_unix',
    server_version: server.stdout.trim(), production_accepted: false };
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  const result = dockerCapability();
  let processSecurity = {};
  try {
    const status = readFileSync('/proc/self/status', 'utf8');
    processSecurity = Object.fromEntries(['CapEff', 'Seccomp'].map(key =>
      [key, status.match(new RegExp('^' + key + ':\\s*(\\S+)', 'm'))?.[1] ?? 'unknown']));
  } catch { /* Non-Linux hosts still get the actual CLI/daemon result. */ }
  process.stdout.write(JSON.stringify({ schema_version: 1, ...result,
    uid: process.getuid?.() ?? null,
    default_socket_exists: existsSync('/var/run/docker.sock'), process_security: processSecurity,
  }, null, 2) + '\n');
  process.exitCode = result.status === 'AVAILABLE' ? 0 : 2;
}
