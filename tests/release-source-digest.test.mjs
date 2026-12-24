import assert from "node:assert/strict";
import { createHash } from "node:crypto";
import { mkdtemp, mkdir, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";
import test from "node:test";
import { computeSourceDigest } from "../scripts/release-source-digest.mjs";

test("release source digest changes with code while ignoring generated output", async () => {
  const root = await mkdtemp(join(tmpdir(), "rektrs-source-digest-"));
  try {
    await mkdir(join(root, "app"), { recursive: true });
    await writeFile(join(root, "app", "page.tsx"), "export const label = 'v1';\n");
    const first = await computeSourceDigest(root, ["app"]);
    assert.match(first, /^[a-f0-9]{64}$/);
    assert.equal(first.length, createHash("sha256").digest("hex").length);

    await mkdir(join(root, "app", "dist"), { recursive: true });
    await writeFile(join(root, "app", "dist", "chunk.js"), "generated");
    await mkdir(join(root, "app", "node_modules"), { recursive: true });
    await writeFile(join(root, "app", "node_modules", "package.js"), "dependency");
    assert.equal(await computeSourceDigest(root, ["app"]), first);

    await writeFile(join(root, "app", "page.tsx"), "export const label = 'v2';\n");
    assert.notEqual(await computeSourceDigest(root, ["app"]), first);
  } finally {
    await rm(root, { recursive: true, force: true });
  }
});

test("source digest is stable regardless of root ordering and fails for missing input", async () => {
  const root = await mkdtemp(join(tmpdir(), "rektrs-source-digest-order-"));
  try {
    await mkdir(join(root, "app"), { recursive: true });
    await mkdir(join(root, "scripts"), { recursive: true });
    await writeFile(join(root, "app", "b.txt"), "b");
    await writeFile(join(root, "app", "a.txt"), "a");
    await writeFile(join(root, "scripts", "build.sh"), "echo built");
    assert.equal(
      await computeSourceDigest(root, ["scripts", "app"]),
      await computeSourceDigest(root, ["app", "scripts"]),
    );
    await assert.rejects(computeSourceDigest(root, ["missing"]), /ENOENT/);
  } finally {
    await rm(root, { recursive: true, force: true });
  }
});
