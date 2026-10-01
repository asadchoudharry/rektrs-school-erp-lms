import { readFile, writeFile } from "node:fs/promises";

const source = new URL("../../../packages/design-tokens/tokens.json", import.meta.url);
const target = new URL("../resources/css/generated-tokens.css", import.meta.url);

const tokens = JSON.parse(await readFile(source, "utf8"));

function collect(node, path = [], output = []) {
  if (node && typeof node === "object" && "$value" in node) {
    output.push([`--rektrs-${path.join("-")}`, String(node.$value)]);
    return output;
  }

  if (!node || typeof node !== "object" || Array.isArray(node)) {
    return output;
  }

  for (const [key, value] of Object.entries(node)) {
    if (key.startsWith("$") || key === "meta") continue;
    collect(value, [...path, key], output);
  }

  return output;
}

const variables = collect(tokens)
  .sort(([left], [right]) => left.localeCompare(right))
  .map(([name, value]) => `  ${name}: ${value};`)
  .join("\n");

await writeFile(
  target,
  `/* Generated from packages/design-tokens/tokens.json. Do not edit by hand. */\n:root {\n${variables}\n}\n`,
  "utf8",
);
