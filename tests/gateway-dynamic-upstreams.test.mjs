import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);

test("gateway resolves app and frontend through dynamic Docker DNS", async () => {
  const caddyfile = await readFile(new URL("docker/gateway/Caddyfile", root), "utf8");

  assert.match(caddyfile, /dynamic\s+a\s+app\s+8000\s*\{/);
  assert.match(caddyfile, /dynamic\s+a\s+frontend\s+3000\s*\{/);
  assert.match(caddyfile, /refresh\s+5s/);
  assert.match(caddyfile, /versions\s+ipv4/);
  assert.match(caddyfile, /lb_try_duration\s+10s/);
  assert.match(caddyfile, /lb_try_interval\s+500ms/);
  assert.doesNotMatch(caddyfile, /reverse_proxy\s+app:8000/);
  assert.doesNotMatch(caddyfile, /reverse_proxy\s+frontend:3000/);
});
