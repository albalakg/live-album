// Runs src/helpers/cache/cache.spec.ts in Node: node apps/web/scripts/run-cache-checks.mjs
import { build } from "esbuild";
import path from "node:path";
import { fileURLToPath, pathToFileURL } from "node:url";
import fs from "node:fs";
import os from "node:os";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const out = path.join(fs.mkdtempSync(path.join(os.tmpdir(), "cache-checks-")), "cache.spec.mjs");
await build({
  entryPoints: [path.join(root, "src/helpers/cache/cache.spec.ts")],
  outfile: out,
  bundle: true,
  platform: "node",
  format: "esm",
  alias: { "@": path.join(root, "src") },
  logLevel: "error",
});
const { runCacheChecks } = await import(pathToFileURL(out).href);
const res = await runCacheChecks();
if (!res.ok) {
  console.error(res.errors.join("\n"));
  process.exit(1);
}
console.log(`cache checks passed: ${res.passed}`);
