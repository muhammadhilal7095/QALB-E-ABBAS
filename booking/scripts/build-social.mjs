// Writes the social profile links from assets/js/site-config.js (social: { … }) straight into
// every page's <a data-social="…"> buttons, so the HTML has the real links even before JavaScript
// runs (search engines and link checkers no longer see href="#"). Buttons whose profile is empty
// are marked hidden and get no href (never a dead "#" link). site.js still does the same at runtime, so changing site-config.js alone works;
// re-run this (part of `npm run site:build`) to update the HTML as well.
import { readFileSync, writeFileSync, readdirSync } from "node:fs";
import { join, dirname } from "node:path";
import { fileURLToPath } from "node:url";

const SITE = join(dirname(fileURLToPath(import.meta.url)), "..", "..");
const cfg = readFileSync(join(SITE, "assets/js/site-config.js"), "utf8");
const block = (cfg.match(/social:\s*\{([\s\S]*?)\}/) || [, ""])[1];
const social = {};
for (const m of block.matchAll(/(\w+):\s*"([^"]*)"/g)) social[m[1]] = /^https?:\/\//.test(m[2]) ? m[2] : "";

const esc = (s) => s.replace(/&/g, "&amp;").replace(/"/g, "&quot;");
let pages = 0, links = 0;
for (const f of readdirSync(SITE).filter((n) => n.endsWith(".html"))) {
  const p = join(SITE, f);
  const html = readFileSync(p, "utf8");
  const out = html.replace(/<a\b[^>]*\bdata-social="(\w+)"[^>]*>/g, (tag, key) => {
    if (!(key in social)) return tag;
    links++;
    let t = tag.replace(/\s(?:href|target|rel)="[^"]*"/g, "").replace(/\shidden(?=[\s>])/g, "");
    const url = social[key];
    const add = url ? ` href="${esc(url)}" target="_blank" rel="noopener noreferrer"` : ` hidden`;
    return t.replace(/>$/, add + ">");
  });
  if (out !== html) { writeFileSync(p, out); pages++; }
}
console.log(`Social links written: ${links} buttons on ${pages} changed pages.`);
