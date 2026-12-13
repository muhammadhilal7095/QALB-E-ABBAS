// Extra guide content for the category hub pages built by build-categories.mjs.
// Each entry is placed after the service cards, inside <section class="section hub-guide">.
// Facts and prices here must match the service pages (and the official sources linked). Edit, then run
// `npm run categories:build` (part of `npm run site:build`).
const ext = (href, text) => `<a href="${href}" target="_blank" rel="noopener noreferrer">${text}</a>`;
const table = (caption, head, rows) =>
  `<div class="table-wrap"><table class="data-table"><caption>${caption}</caption><thead><tr>${head.map((h) => `<th scope="col">${h}</th>`).join("")}</tr></thead><tbody>` +
  rows.map((r) => `<tr><th scope="row">${r[0]}</th>${r.slice(1).map((c) => `<td>${c}</td>`).join("")}</tr>`).join("") +
  `</tbody></table></div>`;
const services = (list) =>
  `<div class="hub-svcs">` + list.map(([href, name, text, use]) =>
    `<article class="hub-svc"><h3><a href="${href}">${name}</a></h3><p>${text}</p><p class="hub-svc__use"><strong>Example use:</strong> ${use}</p></article>`).join("") + `</div>`;

export const HUB_CONTENT = {
  formation: {
    title: "Which country should you register your company in?",
    html: `
<p>The right country depends on where you sell, where you live and which banks and marketplaces you need. Many of our clients are non-residents: sellers in Pakistan, the UAE or Europe who want a UK or US company for Amazon, Walmart or Shopify. The table compares the five countries we work in. Prices are our service fees as shown on each page; times are typical once your documents and identity checks are ready.</p>
${table("Company formation by country", ["Country", "Our price", "Typical registration time", "Headline company tax", "Best for"], [
  [`<a href="/uk-ltd-formation">UK LTD</a>`, `<strong>£350</strong> Basic, £500 Advanced`, "Usually a few working days at Companies House", `Corporation Tax 19% (profits up to £50,000) to 25% (over £250,000), with marginal relief in between (${ext("https://www.gov.uk/corporation-tax-rates", "GOV.UK")})`, "Amazon UK and EU sellers, UK customers, UK payment providers"],
  [`<a href="/us-llc-formation">US LLC</a>`, `From <strong>$585</strong> total, state fee included`, "A few days to a couple of weeks, depending on the state; the EIN follows", `A foreign-owned single-member LLC with no US trade or business usually owes no US federal income tax, but must file Form 5472 every year (${ext("https://www.irs.gov/forms-pubs/about-form-5472", "IRS")})`, "Amazon US, Walmart, Shopify and US payment providers"],
  [`<a href="/uae-company-formation">UAE</a>`, "Quoted after a $50 consultation", "Free zone often days to a couple of weeks; mainland can take longer", `9% corporate tax on taxable profits above AED 375,000; qualifying free zone income can be 0% (${ext("https://tax.gov.ae/en/", "UAE Federal Tax Authority")})`, "Trading in the Gulf, a residence visa, 100% foreign ownership"],
  [`<a href="/malta-company-formation">Malta</a>`, "Quoted after a $50 consultation", "Quick once due diligence and share capital are done; the bank account takes longer", `35% headline rate; Malta's refund system can reduce tax for shareholders on distributed profits (${ext("https://cfr.gov.mt/", "Commissioner for Revenue")})`, "An EU base in an English-speaking country"],
  [`<a href="/pakistan-company-formation">Pakistan</a>`, "Quoted after a $50 consultation", "SECP incorporation often within a few working days once the name is approved", `Companies are taxed by FBR; the standard corporate rate is 29% for most companies (${ext("https://www.fbr.gov.pk/", "FBR")})`, "Local operations, exporting from Pakistan, hiring a team in Pakistan"],
])}
<h3>How to choose</h3>
<p>If you sell mainly on Amazon UK or Europe, a UK LTD is usually the simplest start, and it lets you register for UK VAT when you need to. If your main market is the United States, a US LLC gives you an EIN, a US address and access to US banks and marketplaces. The UAE suits founders who want to live and trade in the Gulf, Malta suits businesses that need an EU company, and a Pakistan company suits teams and exporters based in Pakistan.</p>
<p>Tax depends on your own residence and where the work is done, not only on where the company is registered, so the rates above are a starting point. Rates and fees can change: we confirm the current figures before you commit. Not sure? <a href="/book-consultation?topic=business-registration">Book a consultation</a> and we will recommend one country for your plan.</p>`,
  },

  ecommerce: {
    title: "Which marketplace should you sell on?",
    html: `
<p>Each marketplace has its own customers, rules and costs. Most new sellers do best by starting on one channel, getting it right and then adding a second. The table compares the channels we manage. Marketplace fees change often, so always check the marketplace's own fee page before you list.</p>
${table("Marketplaces compared", ["Marketplace", "Main costs", "Best for", "Getting set up"], [
  [`<a href="/amazon-fba">Amazon</a>`, `Selling plan, a referral fee on each sale (a percentage that depends on the category) and, with FBA, fulfilment and storage fees (${ext("https://sell.amazon.co.uk/pricing", "Amazon UK pricing")})`, "Private label brands and products with steady search demand", "Seller account and identity verification; Brand Registry needs a trademark"],
  [`<a href="/tiktok-shop">TikTok Shop</a>`, "A commission on each order, set by category and country, plus any creator affiliate commission you offer", "Products that sell well on video, LIVE selling and creator campaigns", "Shop application and verification for the UK or US"],
  [`<a href="/ebay">eBay</a>`, "Listing (insertion) fees beyond the free allowance and a final value fee on each sale; Promoted Listings are optional", "Used, refurbished and collectable items, and fast-moving stock", "Quick to open; new accounts start with selling limits that rise over time"],
  [`<a href="/walmart">Walmart</a>`, "No monthly fee; a referral fee on each sale by category, plus WFS fees if Walmart fulfils your orders", "Established brands selling to US customers", "Application and approval needed; Walmart checks your business and product data"],
  [`<a href="/etsy">Etsy</a>`, `A listing fee, a transaction fee on each sale and payment processing fees (${ext("https://www.etsy.com/legal/fees/", "Etsy fees")})`, "Handmade, vintage and print-on-demand products", "Quick to open a shop; identity and payout details are checked"],
  [`<a href="/shopify-development">Shopify</a>`, `A monthly plan and payment processing fees; no marketplace commission (${ext("https://www.shopify.com/pricing", "Shopify pricing")})`, "Your own brand and customer list", "You own the store; build time depends on the design and number of products"],
  [`<a href="/aliexpress">AliExpress dropshipping</a>`, "Product cost from the supplier plus your own store and advertising costs", "Testing products without holding stock", "Store and supplier setup; quality and delivery times need checking first"],
])}
<h3>Where to start</h3>
<p>If you want to build a brand with long-term value, Amazon or your own Shopify store are usually the strongest foundations. TikTok Shop is the fastest way to test demand with video, while eBay suits sellers who already have stock to move. Walmart is best added once you have sales history and a registered US business. Whatever you choose, the order matters: learn, set up the business properly, check the product and only then buy stock. Our <a href="/assessment">free assessment</a> or a <a href="/book-consultation?topic=ecommerce">consultation</a> can help you decide.</p>`,
  },

  sourcing: {
    title: "China, Pakistan or Turkey: where should you source?",
    html: `
<p>The best sourcing country depends on the product, how many units you need and how fast you need them. We find and check suppliers in all three countries, inspect goods before the balance is paid and arrange shipping to the UK, US, UAE, Europe or an Amazon warehouse.</p>
${table("Sourcing countries compared", ["Country", "Strong product categories", "Minimum order (MOQ)", "Shipping time"], [
  [`<a href="/china-sourcing">China</a>`, "The widest range: home and kitchen, electronics accessories, tools, toys, packaging and most private label products, from Alibaba, 1688 and direct factories", "Depends on the factory; many start at a few hundred units, and simple or stock items can be lower", "About a week by air, or 4 to 6 weeks by sea, depending on the destination"],
  [`<a href="/pakistan-sourcing">Pakistan</a>`, "Textiles and clothing, leather goods and sports goods, from manufacturing centres such as Sialkot, Faisalabad and Karachi", "Many manufacturers accept smaller first orders for textiles, leather and sports goods", "Mostly sea freight from Karachi, or air and express courier for small or urgent orders; we confirm the time for your route"],
  [`<a href="/turkey-sourcing">Turkey</a>`, "Clothing and denim, towels and home textiles, carpets, ceramics, furniture, jewellery and cosmetics", "Often smaller first orders, especially for clothing and textiles", "Usually 1 to 3 weeks by road or sea to the UK and Europe, faster by air"],
])}
<h3>How to decide</h3>
<p>China usually gives the lowest unit price and the most choice, but lead times are longer and minimum orders can be higher. Pakistan is a strong choice for textiles, leather and sports goods, often with smaller first orders. Turkey is close to Europe, so delivery to the UK and EU is faster, and its trade agreements with the UK and EU can reduce import duty on qualifying goods when the right origin paperwork is provided.</p>
<p>Always compare the total landed cost, not just the unit price: product, shipping, import duty, VAT and inspection. Import duty and VAT or sales tax are paid in your country, usually by you as the importer. Start with a <a href="/book-consultation?topic=china-sourcing">sourcing consultation</a> and we will plan your first order.</p>`,
  },

  marketing: {
    title: "What each marketing service does",
    html: `
<p>Marketing works best when each channel has a clear job. Below is what each service covers and one example of when it helps. We agree targets, budget and reporting with you before any campaign starts.</p>
${services([
  ["/digital-marketing", "Paid ads (Meta, TikTok & Google)", "We set up and manage paid campaigns on Facebook, Instagram, TikTok and Google, including creatives, conversion tracking and monthly reports. Ad spend is paid to the platform and is separate from our fee.", "A new Shopify store needs its first sales, so we run a tested Meta campaign to a best-selling product page."],
  ["/social-media-marketing", "Social media management", "Content, reels and community management for Facebook, Instagram, TikTok, YouTube and LinkedIn, planned around your brand and posted on a schedule.", "A local business posts irregularly; we create a monthly content calendar and reply to comments and messages."],
  ["/seo", "SEO", "Technical, on-page and off-page SEO, local SEO and keyword research, so your website ranks for the searches your customers make.", "A service business is missing from Google for its own city; we fix the site's technical issues and build local pages."],
  ["/influencer-marketing", "Influencer marketing", "We find suitable TikTok, Instagram and YouTube creators, handle outreach and product seeding and report on the results.", "A beauty brand sends products to small creators to get honest video reviews it can reuse in ads."],
  ["/email-marketing", "Email marketing", "Campaigns and automated flows in Klaviyo or Mailchimp, such as welcome emails and abandoned-cart reminders, with newsletter design.", "An online store sets up an abandoned-cart flow to remind shoppers who left items in their basket."],
  ["/affiliate-marketing", "Affiliate marketing", "We launch an affiliate programme that pays partners only when they bring a sale, with tracking, commission plans and partner recruitment.", "A course creator rewards bloggers and YouTubers with a commission for each student they refer."],
])}`,
  },

  automation: {
    title: "What each automation service does",
    html: `
<p>Automation answers common questions instantly, captures leads around the clock and passes real conversations to your team. We build on each platform's official tools, so your accounts stay safe. Here is what each service covers, with one example of how it is used.</p>
${services([
  ["/facebook-automation", "Facebook Messenger automation", "A Messenger chatbot for your Facebook page that gives instant replies, sends a message when someone comments a keyword and collects leads, using Meta's official tools.", "A clothing brand replies to every \"price?\" comment with a private message that links to the product."],
  ["/instagram-automation", "Instagram DM automation", "Automatic replies to DMs, comment-to-DM keyword triggers and story reply responses, so followers get answers straight away.", "A coach asks followers to comment a keyword under a reel and automatically sends them a free guide by DM."],
  ["/whatsapp-automation", "WhatsApp Business automation", "Chatbots and instant replies on the official WhatsApp platform, with appointment booking, order updates and CRM integration.", "A clinic lets patients book and confirm appointments on WhatsApp without waiting for a receptionist."],
  ["/tiktok-automation", "TikTok automation", "Auto-replies, comment management, content scheduling and lead capture using TikTok's official tools, safe for your account.", "A TikTok Shop seller schedules videos in advance and auto-replies to common questions about delivery."],
])}
<h3>Where to start</h3>
<p>A good automation starts with the questions customers already ask every day: prices, delivery times, opening hours, booking and order status. Write the best answer once, choose the keywords that trigger it and decide when a real person should take over. Keep messages short, make it easy to reach a human, and review the conversations each month to improve the answers.</p>
<p>Automation does not replace people: the best setups hand over to your team when a customer needs help that a bot cannot give. <a href="/book-consultation?topic=ai-automation">Book a consultation</a> to map out which conversations to automate first.</p>`,
  },
};
