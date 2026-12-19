/* ==========================================================================
   SITE CONFIGURATION — edit this file to change branding, links and menus.
   Every page reads from here, so a change applies site-wide.

   Placeholder links: any URL left as an empty string ("") is rendered as a
   clearly marked placeholder (it shows a "link not configured yet" notice
   instead of navigating). Fill in the real URL when it is available.
   ========================================================================== */
window.SITE_CONFIG = {
  brand: {
    name: "Qalb-E-Abbas",
    // Logo: replace assets/img/logo.svg with your own file (SVG or PNG/WebP),
    // or point this path at a different file. The aspect ratio is preserved.
    logo: "assets/img/logo-wordmark.png",
    logoOnDark: "assets/img/logo-wordmark-light.png", // version used on the navy footer
    logoAlt: "Qalb-E-Abbas: home",
    // Brand colours (applied as CSS custom properties at runtime).
    colors: {
      primary: "#1F55E0",   // links, active states, accents
      accent: "#1F55E0",    // Book Consultation button
      accentInk: "#FFFFFF", // text on the accent colour
      navy: "#0B1B36"       // headings, footer background
    }
  },

  /* Internal page destinations. */
  links: {
    home: "/",
    services: "/services",
    team: "/team",
    about: "/about",
    contact: "/contact",
    blog: "/blog",
    // Booking, checkout, contact, assessment & review API (PHP in /api on Hostinger).
    // Managed from the admin dashboard at /admin.
    api: "/api",
    // Header / menu "Book Consultation" button. book-consultation.html forwards
    // each ?topic= to the matching meeting type in the booking app.
    book: "/book-consultation",
    university: "/university",
    level1: "/#level-1",
    mentorship: "/#level-1",
    assessment: "/assessment",
    beginnersGuide: "/beginners-guide",
    support: "/contact#support",
    finance: "/finance",
    privacy: "/privacy",
    terms: "/terms",
    disclaimer: "/disclaimer",

    // "Apply Now" destinations for the University course cards.
    // Replace with each course's real application form URL when available.
    applyDigitalBusinessLaunch: "/book-consultation?topic=digital-business-launch",
    applyLocalAgentsFlagship: "/book-consultation?topic=local-agents-flagship",
    applyAiVideoCreatorPro: "/book-consultation?topic=ai-video-creator-pro"
  },

  /* Official social profiles — empty ones are hidden on the site. */
  social: {
    facebook: "https://www.facebook.com/CHAUDHARYQALBEABBAS",
    instagram: "https://www.instagram.com/chqalb_e_abbas/",
    tiktok: "",
    youtube: "",   // Qalb-E-Abbas University YouTube channel
    linkedin: "https://www.linkedin.com/in/ch-qalb-e-abbas-business-consultant-821784356/",
    x: "https://x.com/CAbbas84704",
    reddit: "",
    whatsapp: ""   // TODO (owner): e.g. https://wa.me/447700900000 (international format, digits only). Also turns on the floating WhatsApp button.
  },

  /* Analytics. Google Analytics 4 Measurement ID (e.g. "G-ABC123XYZ") and/or Google Tag Manager
     container ID (e.g. "GTM-ABC1234"). Visitors are asked for consent first (UK GDPR / PECR);
     nothing from Google loads until they accept. IDs saved in Admin → SEO → General also work. */
  analytics: {
    ga4Id: "",
    gtmId: "GTM-TQ34RNWS"
  },

  contact: {
    location: "Manchester, United Kingdom",
    mapUrl: "https://www.google.com/maps/search/?api=1&query=Manchester%2C%20United%20Kingdom",
    // Phone numbers are not shown on the website (visitors book a consultation instead).
    // Fill these only if you want a phone number in the footer again.
    phoneDisplay: "",
    phoneHref: "",
    phoneUSDisplay: "",
    phoneUSHref: "",       // e.g. "tel:+1XXXXXXXXXX"
    email: "contact@qalbeabbas.com",
    // Shown in the footer and on /contact. Real booking hours (api/_catalog.json → availability).
    hours: "Mon–Fri, 10:00–18:00 UK time",
    // TODO (owner): fill these in. Empty values are simply not shown — never put placeholder text here.
    legalName: "",         // e.g. "Qalb-E-Abbas Ltd"
    companyNumber: "",     // Companies House number
    registeredIn: "England & Wales", // shown only with a company number; check it matches the Companies House certificate
    registeredOffice: "",  // full registered office address
    tradingAddress: ""     // only if different from the registered office
  },

  /* Main navigation (same data drives desktop nav and the mobile drawer). */
  nav: [
    { label: "Home", link: "home", match: ["/", ""] },
    { label: "Services", link: "services", match: ["/services"], mega: true },
    { label: "Qalb-E-Abbas University", link: "university", match: ["/university"], highlight: { icon: "graduation", logo: "/assets/img/university/qe-university-crest.png", promo: "Learn Amazon & e-commerce", sub: "Amazon & e-commerce courses with live mentorship" } },
    { label: "Team", link: "team", match: ["/team"] },
    { label: "About Us", link: "about", match: ["/about"] },
    { label: "Contact Us", link: "contact", match: ["/contact"] },
    { label: "Blog", link: "blog", match: ["/blog", "/beginners-guide"] },
    { label: "Free Tools", link: "/free-tools", match: ["/free-tools"], soft: true }
  ],

  /* Services mega menu / mobile accordion. href values point at sections of
     services.html until dedicated service pages exist. */
  services: [
    {
      id: "ecommerce", page: "/ecommerce-services", title: "E-commerce Services", icon: "cart", desc: "Launch and scale on the world's top marketplaces.",
      items: [
        ["Amazon", "amazon", "/amazon-fba", "amazon"], ["AliExpress", "aliexpo", "/aliexpress", "aliexpo"], ["TikTok Shop", "tiktok-shop", "/tiktok-shop", "tiktok"], ["eBay", "ebay", "/ebay", "ebay"],
        ["Walmart", "walmart", "/walmart", "walmart"], ["Etsy", "etsy", "/etsy", "etsy"], ["Shopify", "shopify", "/shopify-development", "shopify"]
      ]
    },
    {
      id: "formation", page: "/company-formation", title: "Company Formation", icon: "building", desc: "Register your company and stay compliant.",
      items: [
        ["UK", "uk-company-formation", "/uk-ltd-formation", "flag-uk"], ["USA", "usa-company-formation", "/us-llc-formation", "flag-us"],
        ["UAE", "uae-company-formation", "/uae-company-formation", "flag-ae"], ["Malta", "malta-company-formation", "/malta-company-formation", "flag-mt"],
        ["Pakistan", "pakistan-company-formation", "/pakistan-company-formation", "flag-pk"]
      ]
    },
    {
      id: "tax", page: "/tax-filing", title: "Tax Filing", icon: "receipt", desc: "Tax returns and compliance in the UK, USA and Pakistan.",
      items: [
        ["UK", "uk-tax-filing", "/taxation", "flag-uk"], ["USA", "usa-tax-filing", "/taxation", "flag-us"],
        ["Pakistan", "pakistan-tax-filing", "/pakistan-tax-filing", "flag-pk"]
      ]
    },
    {
      id: "education", page: "/education-consultancy", title: "Education Consultancy", icon: "graduation", desc: "Study in Malta: admissions, visas and pre-departure support.",
      items: [["Study in Malta", "education-consultancy", "/education-consultancy", "flag-mt"]]
    },
    {
      id: "sourcing", page: "/product-sourcing", title: "Product Sourcing", icon: "box", desc: "Source products from Pakistan, Turkey and China: suppliers, quality checks and shipping.",
      items: [["Pakistan", "pakistan-sourcing", "/pakistan-sourcing", "flag-pk"], ["Turkey", "turkey-sourcing", "/turkey-sourcing", "flag-tr"], ["China", "china-sourcing", "/china-sourcing", "flag-cn"]]
    },
    {
      id: "stock-exchange", page: "/stock-exchange", title: "Stock Exchange & Investing", icon: "trending-up", desc: "Learn, open an account and invest in US & UK markets.",
      items: [["US Stocks", "stock-exchange", "/stock-exchange", "flag-us"], ["UK Stocks", "stock-exchange", "/stock-exchange", "flag-uk"]]
    },
    {
      id: "real-estate", page: "/real-estate", title: "Real Estate", icon: "building", desc: "Buy, sell, rent and invest in property in Pakistan.",
      items: [["Pakistan Property", "real-estate", "/real-estate", "flag-pk"]]
    },
    {
      id: "marketing", page: "/marketing-services", title: "Marketing & Business Growth", icon: "megaphone", desc: "Paid ads, SEO and campaigns that drive sales.",
      items: [
        ["Influencers", "influencer-marketing", "/influencer-marketing", "instagram"], ["Social Media", "social-media-marketing", "/social-media-marketing", "meta"],
        ["Paid Ads", "digital-marketing", "/digital-marketing", "googleads"], ["Email", "email-marketing", "/email-marketing", "mailchimp"],
        ["SEO", "seo", "/seo", "google"], ["Affiliates", "affiliate-marketing", "/affiliate-marketing", "affiliate"]
      ]
    },
    {
      id: "automation", page: "/ai-automation", title: "AI & Business Automation", icon: "bot", desc: "Chatbots and workflows that save hours every week.",
      items: [
        ["Facebook", "facebook-automation", "/facebook-automation", "facebook"], ["TikTok", "tiktok-automation", "/tiktok-automation", "tiktok"],
        ["WhatsApp", "whatsapp-automation", "/whatsapp-automation", "whatsapp"], ["Instagram", "instagram-automation", "/instagram-automation", "instagram"]
      ]
    },
    {
      id: "development", page: "/web-development", title: "Web & Software Development", icon: "code", desc: "Websites, stores, apps and CRMs built to convert.",
      items: [
        ["Shopify Stores", "shopify-development", "/shopify-development", "shopify"], ["Websites", "website-development", "/website-development", "wordpress"],
        ["CRM Systems", "crm-development", "/crm-development", "hubspot"], ["Mobile Apps", "app-development", "/app-development", "mobile-apps"]
      ]
    }
  ],

  footer: {
    description: "Empowering entrepreneurs through e-commerce education, mentorship, business consultancy, and digital growth solutions.",
    commitment: "Practical learning first, so you can make informed decisions and grow your business with confidence.",
    // "Services" column
    serviceLinks: [
      ["E-commerce Services", "/ecommerce-services"],
      ["AliExpress", "/aliexpress"],
      ["Product Sourcing (China)", "/china-sourcing"],
      ["Product Sourcing (Pakistan)", "/pakistan-sourcing"],
      ["Product Sourcing (Turkey)", "/turkey-sourcing"],
      ["Company Formation", "/company-formation"],
      ["Company Formation (Pakistan)", "/pakistan-company-formation"],
      ["Taxation Services (UK & USA)", "/taxation"],
      ["Tax Filing (Pakistan)", "/pakistan-tax-filing"],
      ["Education Consultancy", "/education-consultancy"],
      ["Real Estate (Pakistan)", "/real-estate"],
      ["Stock Exchange & Investing", "/stock-exchange"],
      ["Digital Marketing", "/digital-marketing"],
      ["AI & Business Automation", "/ai-automation"],
      ["Web & Software Development", "/web-development"]
    ],
    // "Company" column
    quickLinks: [
      ["About Us", "about"], ["Our Team", "team"], ["Qalb-E-Abbas University", "university"],
      ["Blog", "blog"], ["Free Tools", "/free-tools"], ["Contact Us", "contact"], ["Leave a Review", "/leave-review"], ["Support", "support"], ["Finance", "finance"]
    ],
    legal: [["Privacy Policy", "privacy"], ["Terms and Conditions", "terms"], ["Disclaimer", "disclaimer"], ["Sitemap", "sitemap"]]
  }
};
