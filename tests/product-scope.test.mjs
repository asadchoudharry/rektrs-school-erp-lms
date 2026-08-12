import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const source = await readFile(new URL("../app/product-data.ts", import.meta.url), "utf8");

test("interactive product map covers every specified bounded context", () => {
  const moduleIds = [...source.matchAll(/^\s{4}id: "([^"]+)",$/gm)].map((match) => match[1]);
  assert.equal(moduleIds.length, 27);
  for (const required of [
    "platform",
    "admissions",
    "students",
    "academics",
    "attendance",
    "examinations",
    "finance",
    "lms",
    "hr",
    "transport",
    "hostel",
    "library",
    "inventory",
    "care",
    "family-engagement",
    "campus-safety",
    "documents",
    "reports",
    "ai",
    "mobile-apps",
    "release",
    "localization",
    "specialist",
  ]) {
    assert.ok(moduleIds.includes(required), `missing module ${required}`);
  }
});

test("product map includes deep capability coverage and all three evidence sources", () => {
  const featureBlocks = [...source.matchAll(/features: \[(.*?)\],\n\s+metrics:/gs)];
  const capabilities = featureBlocks.flatMap((match) => [...match[1].matchAll(/"([^"]+)"/g)]);
  assert.ok(capabilities.length >= 250, `expected at least 250 capabilities, found ${capabilities.length}`);
  assert.match(source, /Smart School core/);
  assert.match(source, /Authorized add-on/);
  assert.match(source, /Expanded scope/);
});

test("all authorized add-ons and role templates remain represented", () => {
  const addOnBlock = source.match(/export const addOns = \[(.*?)\];/s)?.[1] ?? "";
  const roleBlock = source.match(/export const roleTemplates = \[(.*?)\];/s)?.[1] ?? "";
  assert.equal([...addOnBlock.matchAll(/\{ name:/g)].length, 11);
  assert.equal([...roleBlock.matchAll(/^\s+"[^"]+",?$/gm)].length, 28);
});
