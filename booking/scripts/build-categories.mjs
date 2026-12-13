// Builds one page per service category (e.g. /ecommerce-services) from the matching section of services.html,
// so a visitor who picks "E-commerce Services" in the menu sees only those services.
//
//   npm run categories:build   (from the booking folder; then run `npm run seo:build` and `npm run schema:build`)
//
// The service cards are copied from services.html every time, so edit the cards there and rebuild.
// Categories that already have their own page (education, real estate, stock exchange) are linked, not built.
import { existsSync, readFileSync, writeFileSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { HUB_CONTENT } from "./hub-content.mjs";

const HERE = dirname(fileURLToPath(import.meta.url));
const SITE = join(HERE, "..", "..");
const src = readFileSync(join(SITE, "services.html"), "utf8");

// Section id in services.html → page name, short menu label, headline under the title.
export const CATEGORIES = [
  { id: "ecommerce", page: "ecommerce-services", label: "E-commerce", hl: "Sell on Amazon, TikTok Shop, eBay, Walmart, Etsy and Shopify" },
  { id: "sourcing", page: "product-sourcing", label: "Sourcing", hl: "Find suppliers in China, Pakistan and Turkey" },
  { id: "formation", page: "company-formation", label: "Company formation", hl: "Register your company in the UK, USA, UAE, Malta or Pakistan" },
  { id: "taxation", page: "tax-filing", label: "Tax filing", hl: "Tax returns and compliance in the UK, USA, Malta and Pakistan" },
  { id: "education", page: "education-consultancy", label: "Education", own: true },
  { id: "real-estate", page: "real-estate", label: "Real estate", own: true },
  { id: "stock-exchange", page: "stock-exchange", label: "Stock exchange", own: true },
  { id: "marketing", page: "marketing-services", label: "Marketing", hl: "Paid ads, SEO, social media, email and influencer campaigns" },
  { id: "automation", page: "ai-automation", label: "AI automation", hl: "Chatbots and workflows for Facebook, TikTok, WhatsApp and Instagram" },
  { id: "development", page: "web-development", label: "Development", hl: "Websites, Shopify stores, CRMs and mobile apps built to convert" }
];

const pick = (re, what) => { const m = src.match(re); if (!m) throw new Error(`services.html: could not find ${what}`); return m; };
const head = pick(/^[\s\S]*?<\/head>/, "the <head>")[0];
const howAndCta = pick(/\s*<section class="section" id="how-it-works"[\s\S]*?<\/section>/, "the how-it-works section")[0];
const iconOf = (id) => {
  const a = pick(new RegExp(`<a href="#${id}"><svg class="icon" aria-hidden="true"><use href="#i-([a-z-]+)">`), `the ${id} menu icon`);
  return a[1];
};

const bar = (current) =>
  '    <nav class="svnav" aria-label="Service categories">\n      <div class="container"><ul class="svnav__list">' +
  '<li><a href="/services"><svg class="icon" aria-hidden="true"><use href="#i-grid"></use></svg>All services</a></li>' +
  CATEGORIES.map((c) => `<li><a href="/${c.page}"${c.page === current ? ' aria-current="page"' : ""}><svg class="icon" aria-hidden="true"><use href="#i-${iconOf(c.id)}"></use></svg>${c.label}</a></li>`).join("") +
  "</ul></div>\n    </nav>\n";

// Extra guide content (comparison table / service notes) from hub-content.mjs, after the cards.
const guide = (id) => {
  const g = HUB_CONTENT[id]; if (!g) return "";
  return `\n    <section class="section hub-guide" aria-labelledby="${id}-guide-h">\n      <div class="container">\n        <h2 id="${id}-guide-h" class="section-title">${g.title}</h2>${g.html}\n      </div>\n    </section>`;
};

let built = 0;
for (const c of CATEGORIES.filter((x) => !x.own)) {
  const sec = pick(new RegExp(`<section class="svc-sec[^"]*" id="${c.id}"[\\s\\S]*?<\\/section>`), `section #${c.id}`)[0];
  const title = pick(new RegExp(`<h2 id="${c.id}-h" class="svc-sec__title">([\\s\\S]*?)<\\/h2>`), `the ${c.id} title`)[1];
  const intro = (sec.match(/<p class="svc-sec__intro">([\s\S]*?)<\/p>/) || [, ""])[1];
  const count = (sec.match(/<article\b/g) || []).length;
  const img = pick(new RegExp(`<section class="svc-sec[^"]*" id="${c.id}"[\\s\\S]*?<img class="svc2__img" src="([^"]+)-800\\.webp" alt="([^"]*)"`), `the ${c.id} image`);
  const base = img[1], alt = img[2];
  const set = `${base}-800.webp 800w, ${base}.webp 1280w` + (existsSync(join(SITE, `${base}-1920.webp`)) ? `, ${base}-1920.webp 1920w` : "");

    // Only the cards: the side heading block is replaced by a heading for screen readers.
  const body = sec
    .replace(/ class="svc-sec[^"]*"/, ' class="svc-sec svc-sec--only"')
    .replace(/<header class="svc-sec__head">[\s\S]*?<\/header>/, `<h2 id="${c.id}-h" class="sr-only">${title}</h2>`);

  const html = head.replace(/<link rel="preload" as="image"[^>]*>/, "") + `
<body>
  <a class="skip-link" href="#main">Skip to main content</a>
  <div id="header-mount" class="header-placeholder"></div>

  <main id="main">
    <section class="uni-hero svh" aria-labelledby="svh-h1">
      <img class="svh__bg" src="${base}.webp" srcset="${set}" sizes="100vw" alt="${alt}" title="${alt}" width="1280" height="853" fetchpriority="high" decoding="async">
      <div class="container uni-hero__grid">
        <div class="uni-hero__text">
          <ol class="breadcrumb breadcrumb--light" aria-label="Breadcrumb"><li><a href="/">Home</a></li><li><a href="/services">Services</a></li><li aria-current="page">${title}</li></ol>
          <h1 id="svh-h1" class="uni-hero__title">${title}</h1>
          <p class="uni-hero__hl svh__sub">${c.hl}</p>
          <p class="uni-hero__lead">${intro}</p>
          <div class="uni-hero__actions">
            <a class="btn btn--accent" href="/book-consultation">Book Consultation<svg class="icon btn__arrow" aria-hidden="true"><use href="#i-arrow-right"></use></svg></a><a class="btn btn--glass" href="#${c.id}">See the services</a>
          </div>
          <ul class="uni-hero__stats">
            <li><strong>${count}</strong><span>${count === 1 ? "Service" : "Services"}</span></li>
            <li><strong>1:1</strong><span>Consultation</span></li>
            <li><strong>UK · US</strong><span>Specialists</span></li>
            <li><strong>4 steps</strong><span>Clear process</span></li>
          </ul>
        </div>
      </div>
    </section>

${bar(c.page)}
    ${body}${guide(c.id)}${howAndCta}
  </main>

  <div id="footer-mount"></div>
</body>
</html>
`;
  writeFileSync(join(SITE, `${c.page}.html`), html);
  built++;
}
console.log(`Built ${built} category pages.`);
