#!/usr/bin/env node

import { readFile } from "node:fs/promises";

const registryUrl = new URL("../docs/project-memory.json", import.meta.url);
const registry = JSON.parse(await readFile(registryUrl, "utf8"));
const moduleFlag = process.argv.indexOf("--module");
const moduleId = moduleFlag >= 0 ? process.argv[moduleFlag + 1] : null;

if (moduleFlag >= 0 && !moduleId) {
  process.stderr.write("Usage: node scripts/project-context.mjs [--module <module-id>]\n");
  process.exitCode = 2;
} else if (moduleId) {
  const selected = registry.modules.find((module) => module.id === moduleId);
  if (!selected) {
    process.stderr.write(`Unknown module '${moduleId}'. Available: ${registry.modules.map((module) => module.id).join(", ")}\n`);
    process.exitCode = 2;
  } else {
    process.stdout.write(`${JSON.stringify({
      project: registry.project,
      completion_rule: registry.truth_model.rule,
      module: selected,
      external_gates: registry.external_gates,
      decisions: registry.non_negotiable_decisions,
    }, null, 2)}\n`);
  }
} else {
  const active = registry.modules.find((module) => module.active) ?? registry.modules
    .filter((module) => !Object.values(module.layers).every((state) => state === "accepted"))
    .sort((left, right) => left.priority - right.priority)[0];
  process.stdout.write(`${JSON.stringify({
    project: registry.project,
    accepted_modules: registry.truth_model.operational_modules_accepted,
    completion_rule: registry.truth_model.rule,
    active: active ? { id: active.id, title: active.title, next: active.next, layers: active.layers } : null,
    external_gates: registry.external_gates,
  }, null, 2)}\n`);
}

