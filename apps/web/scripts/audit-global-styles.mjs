#!/usr/bin/env node
/* eslint-disable no-console */
/**
 * Static audit: "global stylesheet used outside the chunk that loads it".
 *
 * Why: the SPA is code-split per route. A non-scoped <style> block (or an imported .scss/.css file) lands in the CSS
 * chunk of the route that imports it. If another route's templates use classes defined only in such a stylesheet and
 * never import it themselves, those classes are styled ONLY after the user happened to visit the other route first.
 * A direct load / refresh / deep link (e.g. /event/tasks) then renders unstyled. (This broke /event/tasks in production.)
 *
 * What it does: builds the import graph from src/main.ts and every dynamic import(), and for every lazy root checks that
 * each class used in a template of the root's closure that is defined by some GLOBAL style is also defined by a style
 * that is loaded together with that root (entry bundle + the root's own closure + the parent route component).
 * Exit code 1 when a violation is found.   Usage: node scripts/audit-global-styles.mjs [--json]
 */
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const SRC = path.join(ROOT, "src");
const DESIGN = path.resolve(ROOT, "../../packages/design/src");
const EXTS = ["", ".ts", ".js", ".vue", ".scss", ".css", "/index.ts", "/index.js", "/index.vue"];

const read = (f) => fs.readFileSync(f, "utf8");
const stripComments = (s) => s.replace(/\/\*[\s\S]*?\*\//g, "").replace(/(^|[^:])\/\/.*$/gm, "$1");

function resolveSpec(spec, from) {
  let base;
  if (spec.startsWith("@/")) base = path.join(SRC, spec.slice(2));
  else if (spec.startsWith("@snapshare/design/")) base = path.join(DESIGN, spec.slice("@snapshare/design/".length));
  else if (spec.startsWith(".")) base = path.resolve(path.dirname(from), spec);
  else return null;
  const dir = path.dirname(base), name = path.basename(base);
  const cands = [];
  for (const e of EXTS) cands.push(base + e);
  for (const e of [".scss", ".css"]) cands.push(path.join(dir, "_" + name + e));
  for (const c of cands) if (fs.existsSync(c) && fs.statSync(c).isFile()) return c;
  return null;
}

function walk(dir, out = []) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) walk(p, out);
    else if (/\.(vue|ts|js)$/.test(e.name) && !e.name.endsWith(".d.ts")) out.push(p);
  }
  return out;
}

// ---- class extraction -------------------------------------------------------------------------------------------
// class -> Set(gate). gate "" = the class is the first class of a top-level selector (applies on its own);
// gate "x" = the class only matches inside an element that has the top-level class x (e.g. ".gs-ui .gs-btn").
function gatesIn(css) {
  const out = new Map();
  const t = stripComments(css).replace(/url\([^)]*\)/g, "").replace(/"[^"]*"|'[^']*'/g, '""');
  const stack = []; // frames: {at:boolean, gates:string[]}
  let buf = "";
  const add = (c, g) => { if (!out.has(c)) out.set(c, new Set()); out.get(c).add(g); };
  for (const ch of t) {
    if (ch === "{") {
      const sel = buf.trim(); buf = "";
      if (sel.startsWith("@")) { stack.push({ at: true, gates: null }); continue; }
      const parent = [...stack].reverse().find((f) => !f.at);
      const gates = [];
      for (const part of sel.split(",")) {
        const cls = [...part.matchAll(/\.(-?[A-Za-z_][\w-]*)/g)].map((m) => m[1]);
        if (!parent) {
          const first = cls[0];
          for (const c of cls) add(c, c === first ? "" : first);
          if (first) gates.push(first);
        } else {
          for (const c of cls) for (const g of parent.gates) add(c, g);
          gates.push(...parent.gates);
        }
      }
      stack.push({ at: false, gates: [...new Set(gates)] });
    } else if (ch === "}") { stack.pop(); buf = ""; }
    else if (ch === ";") buf = "";
    else buf += ch;
  }
  return out;
}
const styleDeps = (css, from) => {
  const out = [];
  for (const m of css.matchAll(/@(?:import|use|forward)\s+["']([^"']+)["']/g)) { const r = resolveSpec(m[1], from); if (r) out.push(r); }
  return out;
};
const styleFileCache = new Map();
function gatesOfStyleFile(f, seen = new Set()) {
  if (seen.has(f)) return new Map();
  seen.add(f);
  if (styleFileCache.has(f)) return styleFileCache.get(f);
  const css = read(f);
  const out = gatesIn(css);
  for (const d of styleDeps(css, f)) for (const [c, gs] of gatesOfStyleFile(d, seen)) { if (!out.has(c)) out.set(c, new Set()); gs.forEach((g) => out.get(c).add(g)); }
  styleFileCache.set(f, out);
  return out;
}
const classesOfStyleFile = (f) => new Set(gatesOfStyleFile(f).keys());

// ---- per-file parse ---------------------------------------------------------------------------------------------
const files = walk(SRC);
const info = new Map(); // file -> {sync:Set, dyn:Set, global:Set, any:Set, used:Set}
const addG = (m, c, gs) => { if (!m.has(c)) m.set(c, new Set()); gs.forEach((g) => m.get(c).add(g)); };
function parse(f) {
  if (info.has(f)) return info.get(f);
  const rec = { sync: new Set(), dyn: new Set(), global: new Map(), any: new Set(), used: new Set() };
  info.set(f, rec);
  const text = read(f);
  let script = text, blocks = [];
  if (f.endsWith(".vue")) {
    const stRe = /<style([^>]*)>([\s\S]*?)<\/style>/g;
    for (const m of text.matchAll(stRe)) blocks.push({ attrs: m[1], body: m[2] });
    script = [...text.matchAll(/<script[^>]*>([\s\S]*?)<\/script>/g)].map((m) => m[1]).join("\n");
    const tpl = text.match(/<template[^>]*>([\s\S]*)<\/template>/);
    if (tpl) {
      const t = tpl[1];
      for (const m of t.matchAll(/(?<![:@\w-])class\s*=\s*"([^"]*)"/g)) m[1].split(/\s+/).forEach((c) => c && !c.includes("{{") && rec.used.add(c));
      for (const m of t.matchAll(/(?:v-bind)?:class\s*=\s*"([^"]*)"|:class\s*=\s*'([^']*)'/g)) {
        const b = m[1] ?? m[2] ?? "";
        for (const s of b.matchAll(/'([^']*)'|`([^`]*)`/g)) (s[1] ?? s[2] ?? "").split(/[\s${}]+/).forEach((c) => /^-?[A-Za-z_][\w-]*$/.test(c) && rec.used.add(c));
        for (const k of b.matchAll(/[{,]\s*['"]?(-?[A-Za-z_][\w-]*)['"]?\s*:/g)) rec.used.add(k[1]);
      }
    }
  }
  const code = stripComments(script);
  for (const m of code.matchAll(/import\s*\(\s*["']([^"']+)["']\s*\)/g)) { const r = resolveSpec(m[1], f); if (r) rec.dyn.add(r); }
  for (const m of code.matchAll(/(?:^|\n)\s*import\s+(?:[^"';]*?\sfrom\s+)?["']([^"']+)["']/g)) {
    const r = resolveSpec(m[1], f);
    if (!r) continue;
    if (/\.(scss|css)$/.test(r)) { for (const [c, gs] of gatesOfStyleFile(r)) { addG(rec.global, c, gs); rec.any.add(c); } }
    else rec.sync.add(r);
  }
  for (const b of blocks) {
    const scoped = /\bscoped\b/.test(b.attrs) || /\bmodule\b/.test(b.attrs);
    const cls = gatesIn(b.body);
    for (const d of styleDeps(b.body, f)) for (const [c, gs] of gatesOfStyleFile(d)) { if (!cls.has(c)) cls.set(c, new Set()); gs.forEach((g) => cls.get(c).add(g)); }
    for (const [c, gs] of cls) { rec.any.add(c); if (!scoped) addG(rec.global, c, gs); }
  }
  return rec;
}
files.forEach(parse);
for (const css of fs.readdirSync(DESIGN).filter((n) => n.endsWith(".css"))) classesOfStyleFile(path.join(DESIGN, css));

function closure(root) {
  const seen = new Set(), stack = [root];
  while (stack.length) {
    const f = stack.pop();
    if (seen.has(f)) continue;
    seen.add(f);
    const r = f.endsWith(".scss") || f.endsWith(".css") ? null : parse(f);
    if (r) r.sync.forEach((d) => stack.push(d));
  }
  return seen;
}
const unionAny = (set) => { const out = new Set(); for (const f of set) { const r = info.get(f); if (r) r.any.forEach((c) => out.add(c)); } return out; };

// ---- roots ------------------------------------------------------------------------------------------------------
const mainTs = path.join(SRC, "main.ts");
const entryFiles = closure(mainTs);
const entryAny = unionAny(entryFiles);
for (const css of fs.readdirSync(DESIGN).filter((n) => n.endsWith(".css")).filter((n) => /^(tokens|mock)\.css$/.test(n)))
  classesOfStyleFile(path.join(DESIGN, css)).forEach((c) => entryAny.add(c));

const globalDefs = new Map(); // class -> [files defining it globally]
const globalGates = new Map(); // class -> Set(gates)
for (const [f, r] of info) for (const [c, gs] of r.global) { if (!globalDefs.has(c)) globalDefs.set(c, []); globalDefs.get(c).push(f); addG(globalGates, c, gs); }

// every dynamic import target = lazy root; parents = files whose closure contains the importer
const roots = new Map(); // root -> Set(importers)
for (const [f, r] of info) for (const d of r.dyn) { if (!roots.has(d)) roots.set(d, new Set()); roots.get(d).add(f); }
const routerFile = path.join(SRC, "router/index.ts");
const routerText = read(routerFile);
const childRoutes = new Set();
const childStart = routerText.indexOf("children: [");
if (childStart > 0) for (const m of routerText.slice(childStart).matchAll(/import\(\s*["']([^"']+)["']\s*\)/g)) { const r = resolveSpec(m[1], routerFile); if (r) childRoutes.add(r); }
const eventIndex = resolveSpec("@/views/EventIndexView.vue", routerFile);

const closureCache = new Map();
const cl = (r) => { if (!closureCache.has(r)) closureCache.set(r, closure(r)); return closureCache.get(r); };
const rel = (f) => path.relative(ROOT, f).replace(/\\/g, "/");

const violations = [];
for (const [root, importers] of roots) {
  const own = cl(root);
  const contexts = [];
  if (childRoutes.has(root) && eventIndex) contexts.push(new Set([...entryFiles, ...own, ...cl(eventIndex)]));
  else if (importers.size === 1 && [...importers][0] === routerFile) contexts.push(new Set([...entryFiles, ...own]));
  else {
    // lazy component: loaded by something that is itself loaded; contexts = every root whose closure contains an importer
    for (const [pr] of roots) { const pc = cl(pr); if ([...importers].some((i) => pc.has(i))) contexts.push(new Set([...entryFiles, ...own, ...pc, ...(childRoutes.has(pr) && eventIndex ? cl(eventIndex) : [])])); }
    if ([...importers].some((i) => entryFiles.has(i))) contexts.push(new Set([...entryFiles, ...own]));
    if (!contexts.length) contexts.push(new Set([...entryFiles, ...own]));
  }
  const missingPerCtx = contexts.map((ctx) => {
    const avail = unionAny(ctx); entryAny.forEach((c) => avail.add(c));
    const usedInCtx = new Set(); for (const f of ctx) info.get(f)?.used.forEach((c) => usedInCtx.add(c));
    const miss = new Map();
    for (const f of own) {
      const r = info.get(f); if (!r) continue;
      for (const c of r.used) if (globalDefs.has(c) && !avail.has(c) && [...globalGates.get(c)].some((g) => g === "" || usedInCtx.has(g))) { if (!miss.has(c)) miss.set(c, new Set()); miss.get(c).add(f); }
    }
    return miss;
  });
  // definite = missing in every context
  const first = missingPerCtx[0];
  for (const [c, fs_] of first) if (missingPerCtx.every((m) => m.has(c)))
    violations.push({ root: rel(root), class: c, usedIn: [...fs_].map(rel), definedGloballyIn: globalDefs.get(c).map(rel) });
}

const byRoot = {};
for (const v of violations) (byRoot[v.root] ||= []).push(v);
if (process.argv.includes("--json")) console.log(JSON.stringify(violations, null, 2));
else {
  console.log("roots audited: " + roots.size + ", entry files: " + entryFiles.size);
  for (const [root, vs] of Object.entries(byRoot)) {
    console.log("\nFAIL " + root);
    const byDef = {};
    for (const v of vs) (byDef[v.definedGloballyIn.join(", ")] ||= []).push(v);
    for (const [def, list] of Object.entries(byDef)) console.log("  classes only styled by [" + def + "]: " + list.map((v) => v.class).slice(0, 14).join(" ") + (list.length > 14 ? " …(+" + (list.length - 14) + ")" : "") + "\n    used in: " + [...new Set(list.flatMap((v) => v.usedIn))].slice(0, 4).join(", "));
  }
  console.log(violations.length ? "\n" + Object.keys(byRoot).length + " lazy root(s) rely on a global stylesheet they do not load." : "\nOK: every lazy root loads the global styles its templates use.");
}
process.exit(violations.length ? 1 : 0);
