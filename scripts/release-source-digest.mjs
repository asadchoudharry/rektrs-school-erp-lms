import { createHash } from "node:crypto";
import { lstat, readFile, readdir } from "node:fs/promises";
import { join } from "node:path";

// All roots below are present in the Docker build context and the CI checkout.
// No Git metadata or deployment-specific environment variable is required.
export const SOURCE_PATHS = Object.freeze([
  "app", "apps", "docker", "deploy", "packages", "scripts", "tests",
  "docs", "public", "package.json", "package-lock.json",
  "compose.dokploy.yaml", "INSTALL-DOKPLOY.md",
]);

const EXCLUDED_DIRECTORIES = new Set([
  ".git", ".next", ".sites-runtime", ".wrangler", ".well-known",
  "artifacts", "dist", "node_modules", "outputs", "vendor", "work",
  "storage", ".cache", "coverage", "__pycache__",
]);

function excluded(name, isDirectory) {
  if (name.startsWith(".env") || name === ".DS_Store" || name.endsWith(".tsbuildinfo")) return true;
  if (isDirectory) return EXCLUDED_DIRECTORIES.has(name);
  return name.endsWith(".zip") || name.endsWith(".log");
}

export async function computeSourceDigest(root, sourcePaths = SOURCE_PATHS) {
  const digest = createHash("sha256");
  let files = 0;

  async function visit(relative) {
    const absolute = join(root, relative);
    const info = await lstat(absolute);
    const name = relative.split("/").at(-1);
    if (excluded(name, info.isDirectory()) || info.isSymbolicLink()) return;
    if (info.isDirectory()) {
      const entries = (await readdir(absolute)).sort();
      for (const entry of entries) {
        await visit(relative + "/" + entry);
      }
    } else if (info.isFile()) {
      digest.update(relative, "utf8");
      digest.update("\0");
      digest.update(await readFile(absolute));
      digest.update("\0");
      files += 1;
    }
  }

  for (const path of [...sourcePaths].sort()) {
    await visit(path);
  }
  if (files === 0) throw new Error("Release digest has no source files");
  return digest.digest("hex");
}
