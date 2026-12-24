#!/usr/bin/env node

import { mkdir, readFile, writeFile } from "node:fs/promises";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { computeSourceDigest } from "./release-source-digest.mjs";

const root = resolve(dirname(fileURLToPath(import.meta.url)), "..");
const memoryPath = resolve(root, "docs/project-memory.json");
const outputPath = resolve(root, "public/.well-known/rektrs-release.json");
const memory = JSON.parse(await readFile(memoryPath, "utf8"));

const checkpoint = Number(memory?.project?.latest_verified_checkpoint);
const sourceCheckpoint = Number(memory?.staging_bundle?.source_checkpoint);
const deploymentBranch = String(memory?.staging_bundle?.deployment_branch ?? "");

if (!Number.isInteger(checkpoint) || checkpoint <= 0) {
  throw new Error("project.latest_verified_checkpoint must be a positive integer");
}
if (sourceCheckpoint !== checkpoint) {
  throw new Error("staging_bundle.source_checkpoint must match project.latest_verified_checkpoint");
}
if (deploymentBranch !== "staging") {
  throw new Error("staging_bundle.deployment_branch must remain staging");
}

// A checkpoint label alone is not a deployment identity. Bind the smoke-test
// marker to source roots present in both CI and the Docker build context.
const sourceDigest = await computeSourceDigest(root);
const payload = {
  schema_version: 2,
  project: String(memory?.project?.name ?? "School ERP + LMS"),
  checkpoint,
  source_checkpoint: sourceCheckpoint,
  deployment_branch: deploymentBranch,
  source_digest_algorithm: "sha256/rektrs-source-roots-v1",
  source_digest: sourceDigest,
  generated_from: "docs/project-memory.json",
};

await mkdir(dirname(outputPath), { recursive: true });
await writeFile(outputPath, JSON.stringify(payload, null, 2) + "\n", "utf8");
process.stdout.write("Wrote source-bound release marker for checkpoint " + checkpoint + ".\n");
