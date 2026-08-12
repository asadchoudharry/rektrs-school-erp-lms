import assert from "node:assert/strict";
import { readdir, readFile } from "node:fs/promises";
import { join } from "node:path";
import test from "node:test";

const projectRoot = new URL("../", import.meta.url);

async function text(relativePath) {
  return readFile(new URL(relativePath, projectRoot), "utf8");
}

async function walk(relativePath) {
  const rootPath = new URL(relativePath, projectRoot);
  const entries = await readdir(rootPath, { recursive: true, withFileTypes: true });
  return entries
    .filter((entry) => entry.isFile())
    .map((entry) => join(entry.parentPath, entry.name));
}

test("audit evidence records cleared sources and remaining production gates", async () => {
  const gaps = await text("docs/audit/source-gaps.md");
  assert.match(gaps, /Smart School 7\.2 core application source: \*\*supplied and audited\*\*/i);
  assert.match(gaps, /Sanitized production database dump/i);
  assert.match(gaps, /PHP 8\.3\+, Composer, PostgreSQL, Redis/i);
});

test("legacy route inventory contains the audited action surface", async () => {
  const rows = (await text("docs/audit/legacy-route-map.csv"))
    .trim()
    .split(/\r?\n/);
  assert.ok(rows.length >= 2_849, `expected at least 2,848 routes, found ${rows.length - 1}`);
});

test("all supplied archives have immutable audit hashes", async () => {
  const hashes = (await text("docs/audit/archive-hashes.sha256"))
    .trim()
    .split(/\r?\n/);
  assert.equal(hashes.length, 5);
  assert.ok(hashes.some((line) => line.endsWith("codecanyon-MeL9NlWm-smart-school-school-management-system(1).zip")));
  assert.ok(hashes.some((line) => line.endsWith("wave-main(1).zip")));
  for (const line of hashes) {
    assert.match(line, /^[a-f0-9]{64}\s{2}\S+$/);
  }
});

test("shared design tokens have web and Flutter projections", async () => {
  const tokens = JSON.parse(await text("packages/design-tokens/tokens.json"));
  assert.ok(tokens.color);
  assert.match(await text("packages/design-tokens/web.css"), /--/);
  assert.match(await text("packages/design-tokens/school_tokens.dart"), /class SchoolTokens/);
});

test("secret-bearing legacy configuration is not copied into the project", async () => {
  const files = (
    await Promise.all(
      ["app", "apps", "docs", "packages", "public", "tests", "tools", "worker"].map(walk),
    )
  ).flat();
  const prohibited = files.filter((file) =>
    /(?:google-services\.json|GoogleService-Info\.plist|firebase_config\.dart)$/i.test(file),
  );
  assert.deepEqual(prohibited, []);
});
