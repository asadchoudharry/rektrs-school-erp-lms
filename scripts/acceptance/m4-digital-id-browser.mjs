import { mkdtemp, rm } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { spawnSync } from "node:child_process";
import { build } from "vite";

// Build the real TSX workspace with the project's installed React/Vite;
// keep the fixture outside production routes and all generated output temporary.
const root = fileURLToPath(new URL("./m4-digital-id-browser/", import.meta.url));
const output = await mkdtemp(join(tmpdir(), "m4-digital-id-browser-"));
try {
  await build({
    configFile: false,
    root,
    build: { outDir: output, emptyOutDir: true, sourcemap: false },
  });
  if (process.argv.includes("--build-only")) {
    console.log("PASS: mounted-browser fixture bundle (browser NOT RUN)");
  } else {
    const run = spawnSync(process.env.M4_PYTHON || "python3", [join(root, "journey.py"), output], { stdio: "inherit" });
    if (run.error) throw run.error;
    process.exitCode = run.status ?? 1;
  }
} finally {
  await rm(output, { recursive: true, force: true });
}
