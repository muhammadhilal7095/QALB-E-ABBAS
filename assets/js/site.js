/* ==========================================================================
   Shared site behaviour: icons, header (desktop nav + mega menu + mobile
   drawer), footer, link resolution, placeholder links and simple forms.
   Depends on site-config.js being loaded first.
   ========================================================================== */
(function () {
  "use strict";
  var LOGO_V = "251c02c7"; // logo version, set by `npm run assets:build`
  var ASSIST_V = "09b5e2a3"; // website assistant version, set by `npm run assets:build`

  var CFG = window.SITE_CONFIG;
  var DESKTOP_MQ = window.matchMedia("(min-width: 1200px)");
  var REDUCED_MQ = window.matchMedia("(prefers-reduced-motion: reduce)");

  /* ---------- Icons (inline SVG sprite) ---------------------------------- */
  var STROKE_ICONS = {
    "chevron-down": '<path d="m6 9 6 6 6-6"/>',
    "chevron-left": '<path d="m15 6-6 6 6 6"/>',
    "chevron-right": '<path d="m9 6 6 6-6 6"/>',
    "arrow-right": '<path d="M5 12h14M13 6l6 6-6 6"/>',
    "close": '<path d="M6 6l12 12M18 6 6 18"/>',
    "cart": '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2.5 3h2.6l2.4 11.2a1.5 1.5 0 0 0 1.5 1.2h8.7a1.5 1.5 0 0 0 1.5-1.1L21 7H6"/>',
    "bot": '<rect x="4" y="8" width="16" height="12" rx="3"/><path d="M12 4.5V8M9 13v1.5M15 13v1.5M2 13v3M22 13v3"/><circle cx="12" cy="3.5" r="1"/>',
    "code": '<path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16"/>',
    "megaphone": '<path d="M3 10v4a1 1 0 0 0 1 1h3l6 4V5L7 9H4a1 1 0 0 0-1 1Z"/><path d="M17 8.5a5 5 0 0 1 0 7M19.5 6a8.5 8.5 0 0 1 0 12"/>',
    "building": '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M9 21v-4h6v4M8.5 7h1M14.5 7h1M8.5 11h1M14.5 11h1"/>',
    "graduation": '<path d="M2 9.5 12 5l10 4.5-10 4.5L2 9.5Z"/><path d="M6 11.5V16c0 1.4 2.7 3 6 3s6-1.6 6-3v-4.5M22 9.5V15"/>',
    "check": '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
    "check-circle": '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16.5 9.5"/>',
    "clock": '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>',
    "calendar": '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
    "layers": '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="m3 13 9 5 9-5"/>',
    "video": '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10.5 5-3v9l-5-3"/>',
    "target": '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.2"/>',
    "search": '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
    "file-check": '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8l-5-5Z"/><path d="M14 3v5h5M9 14.5l2 2 4-4"/>',
    "shield": '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z"/><path d="m9 12 2 2 4-4"/>',
    "rocket": '<path d="M12 2.5c3 2 4.5 5.2 4.5 9l-2 4.5h-5l-2-4.5c0-3.8 1.5-7 4.5-9Z"/><circle cx="12" cy="9.5" r="1.8"/><path d="M9.5 16 7 19l1-4.5M14.5 16l2.5 3-1-4.5M12 18v3.5"/>',
    "trending-up": '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
    "book-open": '<path d="M12 6.5C10 5 7 4.5 3 4.5v14c4 0 7 .5 9 2 2-1.5 5-2 9-2v-14c-4 0-7 .5-9 2Z"/><path d="M12 6.5v14"/>',
    "users": '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-3.6 3.2-5.5 6.5-5.5s6 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.8c2 .7 3.2 2.5 3.5 5.2"/>',
    "headset": '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="6" rx="1.5"/><rect x="17" y="13" width="4" height="6" rx="1.5"/><path d="M19 19c0 1.5-1.5 2.5-4 2.5h-2"/>',
    "compass": '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5 5-2Z"/>',
    "lightbulb": '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3Z"/>',
    "play": '<path d="M8 5.5v13l10.5-6.5L8 5.5Z"/>',
    "pause": '<path d="M8 5v14M16 5v14"/>',
    "map-pin": '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>',
    "phone": '<path d="M5 3.5h3.2l1.6 4.2-2.2 1.5a11 11 0 0 0 7.2 7.2l1.5-2.2 4.2 1.6V19a2 2 0 0 1-2.2 2A17 17 0 0 1 3 5.7 2 2 0 0 1 5 3.5Z"/>',
    "mail": '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/>',
    "monitor": '<rect x="2.5" y="4" width="19" height="12.5" rx="2"/><path d="M8 20.5h8M12 16.5v4"/>',
    "smartphone": '<rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
    "box": '<path d="m12 2.8 8.5 4.6v9.2L12 21.2l-8.5-4.6V7.4L12 2.8Z"/><path d="m3.8 7.6 8.2 4.5 8.2-4.5M12 12.1v9"/>',
    "chart": '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
    "message": '<path d="M4 5h16v11H9l-5 4V5Z"/><path d="M8 9.5h8M8 12.5h5"/>',
    "globe": '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3Z"/>',
    "receipt": '<path d="M6 2.8h12v18.4l-3-1.7-3 1.7-3-1.7-3 1.7V2.8Z"/><path d="M9 8h6M9 11.5h6M9 15h3.5"/>',
    "store": '<path d="M4 9.5V20h16V9.5"/><path d="M3 4h18l-1 5.5a2.7 2.7 0 0 1-5 0 2.7 2.7 0 0 1-5 0 2.7 2.7 0 0 1-5 0L3 4Z"/><path d="M10 20v-5h4v5"/>',
    "heart": '<path d="M12 20s-7.5-4.6-7.5-10A4.5 4.5 0 0 1 12 7.2 4.5 4.5 0 0 1 19.5 10c0 5.4-7.5 10-7.5 10Z"/>',
    "list": '<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
    "info": '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    "step": '<circle cx="12" cy="12" r="9.5"/><path d="m8.5 8.5 3.5 3.5-3.5 3.5M13 8.5l3.5 3.5-3.5 3.5"/>',
    "training": '<rect x="2.5" y="3.5" width="19" height="13" rx="2"/><path d="M8 20.5h8M12 16.5v4"/><circle cx="12" cy="8.3" r="2"/><path d="M8.5 14c.6-1.8 1.9-2.8 3.5-2.8s2.9 1 3.5 2.8"/>',
    "signal": '<path d="M5 20v-3M10 20v-7M15 20V9M20 20V4"/>'
  };
  var FILL_ICONS = {
    "star": '<path d="m12 2.8 2.8 5.7 6.3.9-4.55 4.45 1.07 6.25L12 17.1l-5.62 3 1.07-6.25L2.9 9.4l6.3-.9L12 2.8Z"/>',
    "quote": '<path d="M9.5 6C6.5 7 4.5 9.6 4.5 13v5h6v-6h-3c0-2 1-3.5 3-4.3L9.5 6Zm9 0c-3 1-5 3.6-5 7v5h6v-6h-3c0-2 1-3.5 3-4.3L18.5 6Z"/>',
    /* Official platform marks — Simple Icons (CC0). */
    "facebook": '<path d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/>',
    "instagram": '<path d="M7.0301.084c-1.2768.0602-2.1487.264-2.911.5634-.7888.3075-1.4575.72-2.1228 1.3877-.6652.6677-1.075 1.3368-1.3802 2.127-.2954.7638-.4956 1.6365-.552 2.914-.0564 1.2775-.0689 1.6882-.0626 4.947.0062 3.2586.0206 3.6671.0825 4.9473.061 1.2765.264 2.1482.5635 2.9107.308.7889.72 1.4573 1.388 2.1228.6679.6655 1.3365 1.0743 2.1285 1.38.7632.295 1.6361.4961 2.9134.552 1.2773.056 1.6884.069 4.9462.0627 3.2578-.0062 3.668-.0207 4.9478-.0814 1.28-.0607 2.147-.2652 2.9098-.5633.7889-.3086 1.4578-.72 2.1228-1.3881.665-.6682 1.0745-1.3378 1.3795-2.1284.2957-.7632.4966-1.636.552-2.9124.056-1.2809.0692-1.6898.063-4.948-.0063-3.2583-.021-3.6668-.0817-4.9465-.0607-1.2797-.264-2.1487-.5633-2.9117-.3084-.7889-.72-1.4568-1.3876-2.1228C21.2982 1.33 20.628.9208 19.8378.6165 19.074.321 18.2017.1197 16.9244.0645 15.6471.0093 15.236-.005 11.977.0014 8.718.0076 8.31.0215 7.0301.0839m.1402 21.6932c-1.17-.0509-1.8053-.2453-2.2287-.408-.5606-.216-.96-.4771-1.3819-.895-.422-.4178-.6811-.8186-.9-1.378-.1644-.4234-.3624-1.058-.4171-2.228-.0595-1.2645-.072-1.6442-.079-4.848-.007-3.2037.0053-3.583.0607-4.848.05-1.169.2456-1.805.408-2.2282.216-.5613.4762-.96.895-1.3816.4188-.4217.8184-.6814 1.3783-.9003.423-.1651 1.0575-.3614 2.227-.4171 1.2655-.06 1.6447-.072 4.848-.079 3.2033-.007 3.5835.005 4.8495.0608 1.169.0508 1.8053.2445 2.228.408.5608.216.96.4754 1.3816.895.4217.4194.6816.8176.9005 1.3787.1653.4217.3617 1.056.4169 2.2263.0602 1.2655.0739 1.645.0796 4.848.0058 3.203-.0055 3.5834-.061 4.848-.051 1.17-.245 1.8055-.408 2.2294-.216.5604-.4763.96-.8954 1.3814-.419.4215-.8181.6811-1.3783.9-.4224.1649-1.0577.3617-2.2262.4174-1.2656.0595-1.6448.072-4.8493.079-3.2045.007-3.5825-.006-4.848-.0608M16.953 5.5864A1.44 1.44 0 1 0 18.39 4.144a1.44 1.44 0 0 0-1.437 1.4424M5.8385 12.012c.0067 3.4032 2.7706 6.1557 6.173 6.1493 3.4026-.0065 6.157-2.7701 6.1506-6.1733-.0065-3.4032-2.771-6.1565-6.174-6.1498-3.403.0067-6.156 2.771-6.1496 6.1738M8 12.0077a4 4 0 1 1 4.008 3.9921A3.9996 3.9996 0 0 1 8 12.0077"/>',
    "tiktok": '<path d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/>',
    "youtube": '<path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>',
    "linkedin": '<path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/>',
    "x": '<path d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/>',
    "reddit": '<path d="M12 0C5.373 0 0 5.373 0 12c0 3.314 1.343 6.314 3.515 8.485l-2.286 2.286C.775 23.225 1.097 24 1.738 24H12c6.627 0 12-5.373 12-12S18.627 0 12 0Zm4.388 3.199c1.104 0 1.999.895 1.999 1.999 0 1.105-.895 2-1.999 2-.946 0-1.739-.657-1.947-1.539v.002c-1.147.162-2.032 1.15-2.032 2.341v.007c1.776.067 3.4.567 4.686 1.363.473-.363 1.064-.58 1.707-.58 1.547 0 2.802 1.254 2.802 2.802 0 1.117-.655 2.081-1.601 2.531-.088 3.256-3.637 5.876-7.997 5.876-4.361 0-7.905-2.617-7.998-5.87-.954-.447-1.614-1.415-1.614-2.538 0-1.548 1.255-2.802 2.803-2.802.645 0 1.239.218 1.712.585 1.275-.79 2.881-1.291 4.64-1.365v-.01c0-1.663 1.263-3.034 2.88-3.207.188-.911.993-1.595 1.959-1.595Zm-8.085 8.376c-.784 0-1.459.78-1.506 1.797-.047 1.016.64 1.429 1.426 1.429.786 0 1.371-.369 1.418-1.385.047-1.017-.553-1.841-1.338-1.841Zm7.406 0c-.786 0-1.385.824-1.338 1.841.047 1.017.634 1.385 1.418 1.385.785 0 1.473-.413 1.426-1.429-.046-1.017-.721-1.797-1.506-1.797Zm-3.703 4.013c-.974 0-1.907.048-2.77.135-.147.015-.241.168-.183.305.483 1.154 1.622 1.964 2.953 1.964 1.33 0 2.47-.81 2.953-1.964.057-.137-.037-.29-.184-.305-.863-.087-1.795-.135-2.769-.135Z"/>',
    "whatsapp": '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>'
  };

  function injectSprite() {
    var out = '<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" style="position:absolute;width:0;height:0;overflow:hidden">';
    Object.keys(STROKE_ICONS).forEach(function (k) {
      out += '<symbol id="i-' + k + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' + STROKE_ICONS[k] + "</symbol>";
    });
    Object.keys(FILL_ICONS).forEach(function (k) {
      out += '<symbol id="i-' + k + '" viewBox="0 0 24 24" fill="currentColor">' + FILL_ICONS[k] + "</symbol>";
    });
    out += "</svg>";
    document.body.insertAdjacentHTML("afterbegin", out);
  }

  function icon(name, cls) {
    return '<svg class="icon' + (cls ? " " + cls : "") + '" aria-hidden="true" focusable="false"><use href="#i-' + name + '"></use></svg>';
  }

  /* ---------- Helpers ---------------------------------------------------- */
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  }

  // A link key ("about") resolves through CFG.links; anything that looks like
  // a URL or path is returned unchanged.
  function resolveLink(key) {
    if (key == null) return "";
    if (Object.prototype.hasOwnProperty.call(CFG.links, key)) return CFG.links[key];
    return key;
  }

  // Current page as a clean path: "/", "/services", "/amazon-fba" (works with or without .html).
  function currentFile() {
    var f = location.pathname.split("/").pop().replace(/\.html$/, "");
    return !f || f === "index" ? "/" : "/" + f;
  }

  function applyBrandColors() {
    var c = CFG.brand.colors, s = document.documentElement.style;
    s.setProperty("--brand", c.primary);
    s.setProperty("--accent", c.accent);
    s.setProperty("--accent-ink", c.accentInk);
    s.setProperty("--navy", c.navy);
  }

  /* ---------- Header ----------------------------------------------------- */
  function featIcon(h) {
    return h.logo ? '<img src="' + esc(h.logo) + '" alt="" width="56" height="56" decoding="async">' : icon(h.icon);
  }
  function navLinkHTML(item, file, extraClass) {
    var active = item.match.indexOf(file) !== -1;
    var attrs = '" href="' + esc(resolveLink(item.link)) + '"' + (active ? ' aria-current="page"' : "");
    var h = item.highlight;
    if (h && extraClass === "nav__link") {
      // Featured link (Qalb-E-Abbas University): pill with icon + tag.
      return '<a class="nav__link nav__link--feature' + (active ? " is-active" : "") + attrs + ' aria-label="' + esc(item.label) + '" title="' + esc(item.label) + '">' +
        '<span class="nav__feat-icon' + (h.logo ? " has-logo" : "") + '">' + featIcon(h) + "</span>" +
        "<span>" + esc(item.short || item.label) + "</span>" +
        (h.tag ? '<span class="nav__tag">' + esc(h.tag) + "</span>" : "") + "</a>";
    }
    if (h && extraClass === "drawer__link") {
      return '<a class="drawer__link drawer__link--feature' + (active ? " is-active" : "") + attrs + ">" +
        '<span class="drawer__feat-icon' + (h.logo ? " has-logo" : "") + '">' + featIcon(h) + "</span>" +
        '<span class="drawer__feat-text"><b>' + esc(item.label) + "</b>" + (h.sub ? "<small>" + esc(h.sub) + "</small>" : "") + "</span>" +
        icon("arrow-right", "drawer__feat-go") + "</a>";
    }
    // soft: lightly highlighted link (Free Tools)
    return '<a class="' + extraClass + (item.soft ? " " + extraClass + "--soft" : "") + (active ? " is-active" : "") + attrs + ">" + esc(item.label) + "</a>";
  }

  // "Free assessment" opens the assessment for the page you're on (eBay page → eBay questions);
  // elsewhere it opens the assessment chooser.
  function assessmentLink() {
    var MAP = {
      "/amazon-fba": "amazon", "/ebay": "ebay", "/walmart": "walmart", "/tiktok-shop": "tiktok", "/etsy": "etsy",
      "/shopify-development": "shopify", "/uk-ltd-formation": "company", "/us-llc-formation": "company",
      "/uae-company-formation": "company", "/malta-company-formation": "company", "/pakistan-company-formation": "company", "/pakistan-tax-filing": "tax", "/trademark-registration": "company",
      "/taxation": "tax", "/digital-marketing": "marketing", "/seo": "marketing", "/social-media-marketing": "marketing",
      "/email-marketing": "marketing", "/influencer-marketing": "marketing", "/affiliate-marketing": "marketing",
      "/education-consultancy": "malta", "/real-estate": "realestate"
    };
    var t = MAP[currentFile()];
    return CFG.links.assessment + (t ? "?type=" + t : "");
  }

  // Thin info strip above the main bar (desktop): contact details + University promo.
  function topbarHTML() {
    var c = CFG.contact || {};
    var uni = CFG.nav.filter(function (n) { return n.highlight; })[0];
    return '<div class="topbar"><div class="container topbar__row">' +
      '<ul class="topbar__info">' +
        (c.location ? '<li>' + icon("map-pin") + '<a href="' + esc(c.mapUrl || "#") + '" target="_blank" rel="noopener">' + esc(c.location) + "</a></li>" : "") +
        (c.email ? '<li>' + icon("mail") + '<a href="mailto:' + esc(c.email) + '">' + esc(c.email) + "</a></li>" : "") +
        '<li>' + icon("clock") + "<span>Consultations Mon–Fri</span></li>" +
      "</ul>" +
      '<div class="topbar__links">' +
        (uni ? '<a class="topbar__uni" href="' + esc(resolveLink(uni.link)) + '">' + (uni.highlight.logo ? '<span class="topbar__uni-logo">' + featIcon(uni.highlight) + "</span>" : icon("graduation")) + "<span><b>" + esc(uni.label) + "</b>: " + esc(uni.highlight.promo || uni.highlight.sub) + "</span>" + icon("arrow-right", "topbar__go") + "</a>" : "") +
        '<a class="topbar__link" href="/free-tools">' + icon("lightbulb") + "Free tools</a>" +
        '<a class="topbar__link" href="' + esc(assessmentLink()) + '">' + icon("check-circle") + "Free assessment</a>" +
      "</div>" +
    "</div></div>";
  }

  function megaHTML() {
    function mark(m, label) {
      if (!m) return '<span class="mega__mark">' + icon("arrow-right") + "</span>";
      if (m.indexOf("icon:") === 0) return '<span class="mega__mark">' + icon(m.slice(5)) + "</span>";
      var flag = m.indexOf("flag-") === 0;
      return '<span class="mega__mark' + (flag ? " mega__mark--flag" : "") + '"><img src="assets/img/platforms/' + esc(m) + '.svg?v=' + LOGO_V + '" alt="' + esc(label) + ' logo" title="' + esc(label) + '" width="18" height="18" loading="lazy"></span>';
    }
    function col(cat) {
      var links = cat.items.map(function (it) {
        return '<li><a class="mega__link" href="' + esc(it[2] || "/services#" + it[1]) + '">' + mark(it[3], it[0]) +
          '<span class="mega__label">' + esc(it[0]) + "</span>" + icon("arrow-right", "mega__go") + "</a></li>";
      }).join("");
      return '<div class="mega__col">' +
        '<a class="mega__heading" href="' + esc(cat.page || "/services#" + cat.id) + '"><span class="mega__icon">' + icon(cat.icon) + "</span>" +
        '<span class="mega__titles"><span class="mega__title">' + esc(cat.title) + "</span>" +
        (cat.desc ? '<span class="mega__desc">' + esc(cat.desc) + "</span>" : "") + "</span></a>" +
        '<ul class="mega__list">' + links + "</ul></div>";
    }
    // Every service area is shown the same way: heading, short description and its links.
    var cols = CFG.services.map(col).join("");
    var aside = "";
    return '<div class="mega" id="mega-menu" role="region" aria-label="Services">' +
      '<div class="mega__panel"><div class="mega__body"><div class="mega__grid">' + cols + "</div>" + aside + "</div>" +
      '<div class="mega__foot"><div class="mega__foot-text"><span class="mega__foot-icon">' + icon("headset") + "</span>" +
      '<p><strong>Not sure which service fits?</strong><span>Book a 1:1 online consultation with an expert for $50.</span></p></div>' +
      '<div class="mega__foot-actions"><a class="btn btn--outline btn--sm" href="' + esc(CFG.links.services) + '">View all services</a>' +
      '<a class="btn btn--primary btn--sm" href="' + esc(CFG.links.book) + '">Book Consultation' + icon("arrow-right", "btn__arrow") + "</a></div></div>" +
      "</div></div>";
  }

  function drawerServicesHTML() {
    return CFG.services.map(function (cat) {
      var pid = "acc-" + cat.id;
      var links = '<li><a class="acc__link acc__link--all" href="' + esc(cat.page || "/services#" + cat.id) + '">All ' + esc(cat.title) + "</a></li>" +
        cat.items.map(function (it) {
          return '<li><a class="acc__link" href="' + esc(it[2] || "/services#" + it[1]) + '">' + esc(it[0]) + "</a></li>";
        }).join("");
      return '<li class="acc">' +
        '<button type="button" class="acc__toggle" aria-expanded="false" aria-controls="' + pid + '">' +
        '<span class="acc__icon">' + icon(cat.icon) + "</span><span>" + esc(cat.title) + "</span>" + icon("chevron-down", "acc__chev") + "</button>" +
        '<div class="acc__panel" id="' + pid + '"><div class="acc__inner"><ul>' + links + "</ul></div></div></li>";
    }).join("");
  }

  function logoHTML(cls) {
    return '<a class="' + cls + '" href="' + esc(CFG.links.home) + '">' +
      '<img src="' + esc(CFG.brand.logo) + '" alt="' + esc(CFG.brand.logoAlt) + '" title="Qalb-E-Abbas" width="720" height="147" decoding="async"></a>';
  }

  // University crest next to the main logo (links to the University page).
  function uniLogoHTML() {
    var uni = CFG.nav.filter(function (n) { return n.highlight && n.highlight.logo; })[0];
    if (!uni) return "";
    return '<a class="header__uni" href="' + esc(resolveLink(uni.link)) + '" aria-label="' + esc(uni.label) + '" title="' + esc(uni.label) + '">' +
      '<img src="' + esc(uni.highlight.logo) + '" alt="" width="56" height="56" decoding="async"></a>';
  }

  function renderHeader(mount) {
    var file = currentFile();
    var items = CFG.nav.filter(function (item) { return !item.drawer; }).map(function (item) {
      if (item.mega) {
        var active = item.match.indexOf(file) !== -1;
        return '<li class="nav__item nav__item--mega">' +
          '<button type="button" class="nav__link nav__trigger' + (active ? " is-active" : "") + '" aria-expanded="false" aria-controls="mega-menu">' +
          esc(item.label) + icon("chevron-down", "nav__chev") + "</button>" + megaHTML() + "</li>";
      }
      return '<li class="nav__item">' + navLinkHTML(item, file, "nav__link") + "</li>";
    }).join("");

    var drawerItems = CFG.nav.map(function (item) {
      if (item.mega) {
        return '<li class="drawer__item">' +
          '<button type="button" class="drawer__link drawer__services-toggle" aria-expanded="false" aria-controls="drawer-services">' +
          esc(item.label) + icon("chevron-down", "drawer__chev") + "</button>" +
          '<div class="acc__panel" id="drawer-services"><div class="acc__inner"><ul class="drawer__services">' + drawerServicesHTML() + "</ul></div></div></li>";
      }
      return '<li class="drawer__item">' + navLinkHTML(item, file, "drawer__link") + "</li>";
    }).join("");

    mount.outerHTML =
      topbarHTML() + '<header class="site-header" id="site-header">' +
      '<div class="container header__bar">' +
      '<div class="header__brand">' + uniLogoHTML() + logoHTML("header__logo") + "</div>" +
      '<nav class="header__nav" aria-label="Main"><ul class="nav__list">' + items + "</ul></nav>" +
      '<div class="header__actions">' +
      '<a class="header__cart" href="/cart" aria-label="Your cart" data-cart-link>' + icon("cart") + '<span class="header__cart-count" data-cart-count hidden></span></a>' +
      '<a class="btn btn--accent header__cta" href="' + esc(CFG.links.book) + '">Book Consultation' + icon("arrow-right", "btn__arrow") + "</a>" +
      "</div>" +
      '<button type="button" class="hamburger" aria-expanded="false" aria-controls="mobile-drawer" aria-label="Open menu">' +
      '<span class="hamburger__box" aria-hidden="true"><span class="hamburger__line"></span></span></button>' +
      "</div></header>";

    // Drawer + overlay live outside the header so `position: fixed` is never
    // trapped by the header's stacking/containing context.
    document.body.insertAdjacentHTML("beforeend",
      '<div class="drawer-overlay" data-drawer-close hidden></div>' +
      '<div class="drawer" id="mobile-drawer" role="dialog" aria-modal="true" aria-label="Site menu" hidden>' +
      '<div class="drawer__head">' + logoHTML("drawer__logo") +
      '<button type="button" class="drawer__close" data-drawer-close aria-label="Close menu">' + icon("close") + "</button></div>" +
      '<nav class="drawer__body" aria-label="Mobile"><ul class="drawer__list">' + drawerItems + "</ul></nav>" +
      '<div class="drawer__foot"><a class="btn btn--accent btn--block" href="' + esc(CFG.links.book) + '">Book Consultation' + icon("arrow-right", "btn__arrow") + "</a></div>" +
      "</div>");
  }

  /* ---------- Mega menu -------------------------------------------------- */
  function initMega() {
    var item = document.querySelector(".nav__item--mega");
    if (!item) return;
    var trigger = item.querySelector(".nav__trigger");
    var openT, closeT;

    function setOpen(open) {
      clearTimeout(openT); clearTimeout(closeT);
      item.classList.toggle("is-open", open);
      trigger.setAttribute("aria-expanded", String(open));
    }
    function isOpen() { return item.classList.contains("is-open"); }

    // Hover intent (mouse only — touch devices use tap).
    item.addEventListener("pointerenter", function (e) {
      if (e.pointerType !== "mouse") return;
      clearTimeout(closeT);
      openT = setTimeout(function () { setOpen(true); }, 90);
    });
    item.addEventListener("pointerleave", function (e) {
      if (e.pointerType !== "mouse") return;
      clearTimeout(openT);
      closeT = setTimeout(function () { setOpen(false); }, 220);
    });

    trigger.addEventListener("click", function () { setOpen(!isOpen()); });

    trigger.addEventListener("keydown", function (e) {
      if (e.key === "ArrowDown") {
        e.preventDefault();
        setOpen(true);
        var first = item.querySelector(".mega a");
        if (first) first.focus();
      }
    });

    // Arrow-key movement between links inside the panel.
    item.querySelector(".mega").addEventListener("keydown", function (e) {
      if (e.key !== "ArrowDown" && e.key !== "ArrowUp") return;
      var links = Array.prototype.slice.call(item.querySelectorAll(".mega a"));
      var i = links.indexOf(document.activeElement);
      if (i === -1) return;
      e.preventDefault();
      var next = e.key === "ArrowDown" ? Math.min(i + 1, links.length - 1) : i - 1;
      if (next < 0) trigger.focus(); else links[next].focus();
    });

    item.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && isOpen()) {
        setOpen(false);
        trigger.focus();
      }
    });

    // Close when focus or a click leaves the menu.
    item.addEventListener("focusout", function (e) {
      if (!item.contains(e.relatedTarget)) setOpen(false);
    });
    document.addEventListener("click", function (e) {
      if (isOpen() && !item.contains(e.target)) setOpen(false);
    });
    // Close after choosing a link (also handles same-page #hash links).
    item.querySelector(".mega").addEventListener("click", function (e) {
      if (e.target.closest("a")) setOpen(false);
    });
    DESKTOP_MQ.addEventListener("change", function () { setOpen(false); });
  }

  /* ---------- Scroll lock ------------------------------------------------ */
  var lockedY = 0;
  function lockScroll() {
    lockedY = window.scrollY;
    var sbw = window.innerWidth - document.documentElement.clientWidth;
    document.body.style.paddingRight = sbw > 0 ? sbw + "px" : "";
    document.body.style.top = -lockedY + "px";
    document.body.classList.add("is-scroll-locked");
  }
  function unlockScroll() {
    document.body.classList.remove("is-scroll-locked");
    document.body.style.top = "";
    document.body.style.paddingRight = "";
    // Restore the position instantly, not with smooth scrolling.
    var html = document.documentElement, prev = html.style.scrollBehavior;
    html.style.scrollBehavior = "auto";
    window.scrollTo(0, lockedY);
    html.style.scrollBehavior = prev;
  }

  /* ---------- Mobile drawer ---------------------------------------------- */
  function initDrawer() {
    var drawer = document.getElementById("mobile-drawer");
    var overlay = document.querySelector(".drawer-overlay");
    var burger = document.querySelector(".hamburger");
    if (!drawer || !burger) return;
    var body = drawer.querySelector(".drawer__body");
    var open = false, hideT;
    var DURATION = 300;

    function backgroundEls() {
      return Array.prototype.filter.call(document.body.children, function (el) {
        return el !== drawer && el !== overlay && el.tagName !== "SCRIPT";
      });
    }

    function openDrawer() {
      if (open) return;
      open = true;
      clearTimeout(hideT);
      drawer.hidden = false;
      overlay.hidden = false;
      // Force a reflow so the slide-in transition runs from the off-canvas state.
      void drawer.offsetWidth;
      document.documentElement.classList.add("drawer-open");
      burger.setAttribute("aria-expanded", "true");
      burger.setAttribute("aria-label", "Close menu");
      lockScroll();
      backgroundEls().forEach(function (el) { el.inert = true; });
      drawer.querySelector(".drawer__close").focus({ preventScroll: true });
    }

    function closeDrawer(returnFocus) {
      if (!open) return;
      open = false;
      document.documentElement.classList.remove("drawer-open");
      burger.setAttribute("aria-expanded", "false");
      burger.setAttribute("aria-label", "Open menu");
      backgroundEls().forEach(function (el) { el.inert = false; });
      unlockScroll();
      if (returnFocus !== false) burger.focus({ preventScroll: true });
      hideT = setTimeout(function () {
        drawer.hidden = true;
        overlay.hidden = true;
      }, REDUCED_MQ.matches ? 0 : DURATION);
    }

    burger.addEventListener("click", function () { open ? closeDrawer() : openDrawer(); });

    document.addEventListener("click", function (e) {
      if (e.target.closest("[data-drawer-close]")) closeDrawer();
    });

    // Selecting a navigation link closes the drawer.
    drawer.addEventListener("click", function (e) {
      var a = e.target.closest("a");
      if (a && !a.hasAttribute("data-placeholder")) closeDrawer(false);
    });

    // Escape closes; Tab is kept inside the drawer.
    drawer.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { closeDrawer(); return; }
      if (e.key !== "Tab") return;
      var focusables = Array.prototype.filter.call(
        drawer.querySelectorAll("a[href], button:not([disabled])"),
        function (el) { return el.offsetParent !== null && !el.closest("[inert]"); }
      );
      if (!focusables.length) return;
      var first = focusables[0], last = focusables[focusables.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    // Accordions (Services + each category) — independent toggles.
    drawer.addEventListener("click", function (e) {
      var btn = e.target.closest(".drawer__services-toggle, .acc__toggle");
      if (!btn) return;
      var panel = document.getElementById(btn.getAttribute("aria-controls"));
      var expanded = btn.getAttribute("aria-expanded") === "true";
      var keepTop = body.scrollTop;
      btn.setAttribute("aria-expanded", String(!expanded));
      panel.classList.toggle("is-open", !expanded);
      panel.inert = expanded;
      // Keep the user's scroll position stable while content expands/collapses.
      body.scrollTop = keepTop;
    });
    // Collapsed panels are not reachable by keyboard.
    drawer.querySelectorAll(".acc__panel").forEach(function (p) { p.inert = true; });

    DESKTOP_MQ.addEventListener("change", function (mq) { if (mq.matches) closeDrawer(false); });
  }

  /* ---------- Sticky header state ---------------------------------------- */
  function initStickyHeader() {
    var header = document.getElementById("site-header");
    if (!header) return;
    var ticking = false;
    function update() {
      header.classList.toggle("is-scrolled", window.scrollY > 8);
      ticking = false;
    }
    window.addEventListener("scroll", function () {
      if (!ticking) { ticking = true; requestAnimationFrame(update); }
    }, { passive: true });
    update();
  }

  /* ---------- Header fit -------------------------------------------------
     On desktop widths the full menu is shown only if it really fits on one
     line (screen width, browser zoom and font size all matter). If it would
     collide with the logo or the buttons, the header switches to the ☰ menu. */
  function initHeaderFit() {
    var header = document.getElementById("site-header");
    if (!header) return;
    var nav = header.querySelector(".header__nav"), bar = header.querySelector(".header__bar");
    if (!nav || !bar) return;
    var queued = false;
    function check() {
      queued = false;
      if (!DESKTOP_MQ.matches) { header.classList.remove("is-compact"); return; }
      header.classList.remove("is-compact");
      // Compare where things actually are: the menu items must sit between the logo and the buttons.
      var items = nav.querySelectorAll(".nav__list > li"), logo = header.querySelector(".header__logo"), actions = header.querySelector(".header__actions");
      if (!items.length || !logo || !actions) return;
      var first = items[0].getBoundingClientRect(), last = items[items.length - 1].getBoundingClientRect();
      var over = first.left < logo.getBoundingClientRect().right + 8 || last.right > actions.getBoundingClientRect().left - 8 || last.top >= first.bottom - 2; // last item wrapped onto a second line
      header.classList.toggle("is-compact", over);
    }
    function queue() { if (!queued) { queued = true; requestAnimationFrame(check); } }
    window.addEventListener("resize", queue);
    window.addEventListener("load", queue);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(queue);
    check();
  }

  /* ---------- Footer ----------------------------------------------------- */
  var SOCIAL_LABELS = {
    facebook: "Facebook", instagram: "Instagram", tiktok: "TikTok", youtube: "YouTube",
    linkedin: "LinkedIn", x: "X", reddit: "Reddit", whatsapp: "WhatsApp"
  };

  function renderFooter(mount) {
    var f = CFG.footer, c = CFG.contact;
    function linkList(list) {
      return list.map(function (l) {
        return '<li><a href="' + esc(resolveLink(l[1])) + '">' + esc(l[0]) + "</a></li>";
      }).join("");
    }
    var socials = Object.keys(SOCIAL_LABELS).filter(function (k) { return !!CFG.social[k]; }).map(function (k) {
      return '<li><a class="social social--' + k + '" data-social="' + k + '" href="#">' + icon(k) +
        '<span class="sr-only">' + SOCIAL_LABELS[k] + "</span></a></li>";
    }).join("");
    var year = new Date().getFullYear();

    var nav = [["Services", CFG.links.services], ["University", resolveLink("university")], ["Team", resolveLink("team")],
      ["About", resolveLink("about")], ["Blog", resolveLink("blog")], ["Contact", resolveLink("contact")]];
    mount.outerHTML =
      '<footer class="site-footer site-footer--min">' +
      '<div class="container fm">' +
      '<a class="footer__logo fm-logo" href="' + esc(CFG.links.home) + '"><img src="' + esc(CFG.brand.logoOnDark || CFG.brand.logo) + '" alt="' + esc(CFG.brand.logoAlt) + '" title="Qalb-E-Abbas" width="720" height="147" loading="lazy"></a>' +
      '<p class="fm-tag">E-commerce, business and learning, done properly.</p>' +
      '<nav aria-label="Footer"><ul class="fm-nav">' + nav.map(function (l) { return '<li><a href="' + esc(l[1]) + '">' + esc(l[0]) + "</a></li>"; }).join("") + "</ul></nav>" +
      '<p class="fm-contact"><a href="mailto:' + esc(c.email) + '">' + esc(c.email) + "</a>" +
        (c.phoneDisplay && c.phoneHref ? '<span aria-hidden="true">·</span><a href="' + esc(c.phoneHref) + '">' + esc(c.phoneDisplay) + "</a>" : "") +
        '<span aria-hidden="true">·</span><span>' + esc(c.tradingAddress || c.location) + "</span>" +
        (c.hours ? '<span aria-hidden="true">·</span><span>' + esc(c.hours) + "</span>" : "") + "</p>" +
      (c.legalName || c.companyNumber || c.registeredOffice ? '<p class="fm-company">' +
        [c.legalName ? esc(c.legalName) : "", c.companyNumber ? (c.registeredIn ? "Registered in " + esc(c.registeredIn) + ", company no. " : "Company no. ") + esc(c.companyNumber) : "",
         c.registeredOffice ? "Registered office: " + esc(c.registeredOffice) : ""].filter(Boolean).join(" · ") + "</p>" : "") +
      '<div class="fm-social" data-social-group><ul class="social-list">' + socials + "</ul></div>" +
      '<div class="fm-bottom"><p>&copy; <span>' + year + "</span> " + esc(CFG.brand.name) + "</p>" +
      '<ul class="fm-legal">' + linkList(f.legal) +
      (CFG.analytics && CFG.analytics.ga4Id ? '<li><button type="button" class="footer__cookie" data-cookie-settings>Cookies</button></li>' : "") + "</ul></div>" +
      "</div></footer>";

    // Footer link groups are accordions on phones and always open on wider screens.
    var accs = document.querySelectorAll("[data-footer-acc]");
    var wide = window.matchMedia("(min-width: 768px)");
    function syncFooter() {
      accs.forEach(function (d) { d.open = wide.matches; });
    }
    accs.forEach(function (d) {
      d.querySelector("summary").addEventListener("click", function (e) {
        if (wide.matches) e.preventDefault();
      });
    });
    wide.addEventListener("change", syncFooter);
    syncFooter();
  }

  /* ---------- Scrolling pill rows: the second (decorative) copy is added here, so the HTML has each link once */
  function initPillMarquee() {
    document.querySelectorAll(".pill-marquee__track").forEach(function (t) {
      var list = t.querySelector("ul"); if (!list || t.querySelectorAll("ul").length > 1) return;
      var copy = list.cloneNode(true);
      copy.setAttribute("aria-hidden", "true"); copy.removeAttribute("aria-label");
      copy.querySelectorAll("a").forEach(function (a) { a.tabIndex = -1; });
      t.appendChild(copy);
    });
    // Moving risk-warning bar: the second copy (for a seamless loop) is added here, not in the HTML.
    document.querySelectorAll(".se-warn__text").forEach(function (p) {
      var first = p.querySelector("span"); if (!first || p.children.length > 1) return;
      var copy = first.cloneNode(true); copy.setAttribute("aria-hidden", "true"); p.appendChild(copy);
    });
  }

  /* ---------- Floating WhatsApp button (only when social.whatsapp is set) --- */
  function initWhatsApp() {
    var url = CFG.social && CFG.social.whatsapp;
    if (!url || !/^https:\/\/(wa\.me|api\.whatsapp\.com)\//.test(url) || document.querySelector(".wa-float")) return;
    var a = document.createElement("a");
    a.className = "wa-float"; a.href = url; a.target = "_blank"; a.rel = "noopener noreferrer";
    a.setAttribute("aria-label", "Chat on WhatsApp");
    a.innerHTML = icon("whatsapp");
    document.body.appendChild(a);
  }

  /* ---------- /contact: phone, WhatsApp and address once set in site-config -- */
  function initContactDetails() {
    var ul = document.querySelector("[data-contact-details]"); if (!ul) return;
    var c = CFG.contact || {}, wa = CFG.social && CFG.social.whatsapp, rows = [];
    if (c.phoneDisplay && c.phoneHref) rows.push(["phone", '<a href="' + esc(c.phoneHref) + '">' + esc(c.phoneDisplay) + "</a>"]);
    if (wa) rows.push(["whatsapp", '<a href="' + esc(wa) + '" target="_blank" rel="noopener noreferrer">Chat on WhatsApp</a>']);
    if (c.tradingAddress || c.registeredOffice) rows.push(["map-pin", "<span>" + esc(c.tradingAddress || c.registeredOffice) + "</span>"]);
    if (c.registeredOffice && c.tradingAddress) rows.push(["building", "<span>Registered office: " + esc(c.registeredOffice) + "</span>"]);
    if (c.legalName || c.companyNumber) rows.push(["file-check", "<span>" + esc([c.legalName, c.companyNumber ? (c.registeredIn ? "Registered in " + c.registeredIn + ", company no. " : "Company no. ") + c.companyNumber : ""].filter(Boolean).join(" · ")) + "</span>"]);
    if (c.tradingAddress || c.registeredOffice) { var loc = ul.querySelector("li:nth-child(2)"); if (loc) loc.remove(); }
    ul.insertAdjacentHTML("beforeend", rows.map(function (r) { return "<li>" + icon(r[0]) + r[1] + "</li>"; }).join(""));
  }

  /* ---------- Links: data-link / data-social / placeholders --------------- */
  function hydrateLinks(root) {
    (root || document).querySelectorAll("[data-link]").forEach(function (a) {
      a.setAttribute("href", resolveLink(a.getAttribute("data-link")));
    });
    (root || document).querySelectorAll("[data-social]").forEach(function (a) {
      var key = a.getAttribute("data-social");
      var url = CFG.social[key];
      var name = SOCIAL_LABELS[key] || key;
      if (url) {
        a.href = url;
        a.target = "_blank";
        a.rel = "noopener noreferrer";
        a.removeAttribute("data-placeholder");
        if (!a.querySelector(".sr-only")) a.insertAdjacentHTML("beforeend", '<span class="sr-only"> (opens in a new tab)</span>');
        else a.querySelector(".sr-only").textContent = name + " (opens in a new tab)";
      } else {
        // No link configured yet (assets/js/site-config.js → social): hide the button rather than show a dead link.
        a.removeAttribute("href");
        var hideEl = a.parentElement && a.parentElement.tagName === "LI" ? a.parentElement : a;
        hideEl.hidden = true;
        hideEl.style.display = "none";
      }
    });
    // Hide a social block (e.g. "Follow Us") when none of its links are configured.
    (root || document).querySelectorAll("[data-social-group]").forEach(function (g) {
      var any = Array.prototype.some.call(g.querySelectorAll("[data-social]"), function (a) { return !!CFG.social[a.getAttribute("data-social")]; });
      g.hidden = !any; g.style.display = any ? "" : "none";
    });
  }

  var toastEl, toastT;
  function toast(msg) {
    if (!toastEl) {
      toastEl = document.createElement("div");
      toastEl.className = "toast";
      toastEl.setAttribute("role", "status");
      document.body.appendChild(toastEl);
    }
    toastEl.textContent = msg;
    toastEl.classList.add("is-visible");
    clearTimeout(toastT);
    toastT = setTimeout(function () { toastEl.classList.remove("is-visible"); }, 3200);
  }

  document.addEventListener("click", function (e) {
    var a = e.target.closest("a[data-placeholder]");
    if (!a) return;
    e.preventDefault();
    toast(a.getAttribute("data-placeholder"));
  });

  /* ---------- Forms without a backend: compose an email ------------------- */
  // Forms marked data-mailto-form are validated, then open the visitor's
  // email app with the details pre-filled. Swap for a real endpoint (or a
  // booking tool) by giving the form an `action` and removing the attribute.
  function initMailtoForms() {
    document.querySelectorAll("form[data-mailto-form]").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (!form.reportValidity()) return;
        var subject = form.getAttribute("data-subject") || "Website enquiry";
        var lines = [];
        Array.prototype.forEach.call(form.elements, function (el) {
          if (!el.name || el.type === "submit") return;
          if ((el.type === "checkbox" || el.type === "radio") && !el.checked) return;
          var label = form.querySelector('label[for="' + el.id + '"]');
          lines.push((label ? label.textContent.replace(/\s*\*$/, "").trim() : el.name) + ": " + el.value);
        });
        var href = "mailto:" + CFG.contact.email + "?subject=" + encodeURIComponent(subject) +
          "&body=" + encodeURIComponent(lines.join("\n"));
        window.location.href = href;
        var note = form.querySelector(".form__status");
        if (note) note.textContent = "Your email app should now open with your details filled in. If it doesn't, email us at " + CFG.contact.email + ".";
      });
    });
  }

  /* ---------- Bot protection for forms sent to the PHP API -----------------
     When a visitor starts filling in a form, ask the server for a signed,
     time-stamped token and add it as a hidden "_ft" field. Bots that post
     straight to the API have no token and are refused. */
  function initFormGuard() {
    if (!window.fetch) return;
    var token = null, loading = false;
    var isApiForm = function (f) { return f && f.tagName === "FORM" && /\/api\/[a-z-]+\.php/.test(f.getAttribute("action") || ""); };
    var put = function (f) {
      if (!token || !isApiForm(f)) return;
      var el = f.querySelector('input[name="_ft"]');
      if (!el) { el = document.createElement("input"); el.type = "hidden"; el.name = "_ft"; f.appendChild(el); }
      el.value = token; el.defaultValue = token;
    };
    var load = function (f) {
      if (token) { put(f); return; }
      if (loading) return;
      loading = true;
      var api = String((CFG.links && CFG.links.api) || "/api").replace(/\/$/, "");
      fetch(api + "/form-token.php", { headers: { Accept: "application/json" }, cache: "no-store" })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (j) {
          loading = false;
          if (!j || !j.t) return;
          token = j.t;
          document.querySelectorAll("form").forEach(put);
        })
        .catch(function () { loading = false; });
    };
    var onUse = function (e) { var f = e.target && e.target.closest && e.target.closest("form"); if (isApiForm(f)) load(f); };
    document.addEventListener("focusin", onUse, true);
    document.addEventListener("pointerdown", onUse, true);
    document.addEventListener("submit", function (e) { if (isApiForm(e.target)) { if (token) put(e.target); else load(e.target); } }, true);
  }

  /* ---------- Forms sent to the PHP API (contact form) --------------------
     <form action="/api/enquiry.php" data-api-form> posts in the background and
     shows the result. If the API can't be reached it falls back to email. */
  function initApiForms() {
    document.querySelectorAll("form[data-api-form]").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        e.preventDefault();
        if (!form.reportValidity()) return;
        var note = form.querySelector(".form__status");
        var btn = form.querySelector('[type="submit"]');
        var label = btn ? btn.innerHTML : "";
        function done(ok, text) {
          if (btn) { btn.disabled = false; btn.innerHTML = label; }
          if (note) { note.textContent = text; note.className = "form__status " + (ok ? "is-ok" : "is-err"); }
        }
        if (btn) { btn.disabled = true; btn.textContent = "Sending…"; }
        fetch(form.getAttribute("action"), { method: "POST", body: new FormData(form), headers: { Accept: "application/json" } })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (res.ok && res.j.ok) {
              form.reset();
              done(true, "Thank you: your message has been sent" + (res.j.ref ? " (reference " + res.j.ref + ")" : "") + ". We'll reply within one working day.");
            } else done(false, (res.j && res.j.error) || "Something went wrong. Please try again.");
          })
          .catch(function () {
            // API not reachable (e.g. local preview): open the visitor's email app instead.
            var lines = [];
            Array.prototype.forEach.call(form.elements, function (el) {
              if (!el.name || el.name === "website" || el.type === "submit") return;
              var lab = form.querySelector('label[for="' + el.id + '"]');
              lines.push((lab ? lab.textContent.replace(/\s*\*$/, "").trim() : el.name) + ": " + el.value);
            });
            window.location.href = "mailto:" + CFG.contact.email + "?subject=" + encodeURIComponent(form.getAttribute("data-subject") || "Website enquiry") + "&body=" + encodeURIComponent(lines.join("\n"));
            done(true, "Your email app should now open with your message. If it doesn't, email us at " + CFG.contact.email + ".");
          });
      });
    });
  }

  /* ---------- Live prices (Admin → Prices) ---------------------------------
     Pages are built with the standard prices; if a price is changed in the
     admin dashboard, /api/prices.php returns it and the page updates. */
  function initLivePrices() {
    var hasPrices = document.querySelector("[data-add-to-cart][data-sku], #bk-type, [data-llc-states], #cart-app");
    if (!hasPrices || !window.fetch) return;
    var api = String((CFG.links && CFG.links.api) || "/api").replace(/\/$/, "");
    fetch(api + "/prices.php", { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (p) {
        if (!p || !p.ok) return;
        var fmt = function (n) { return Number(n).toLocaleString("en-US", { maximumFractionDigits: 2 }); };
        document.querySelectorAll("[data-add-to-cart][data-sku]").forEach(function (btn) {
          var price = p.items[btn.dataset.sku];
          if (price == null || Number(btn.dataset.price) === Number(price)) return;
          btn.dataset.price = String(price);
          var card = btn.closest(".pr-item, .plan, article");
          var el = card && card.querySelector(".pr-item__price");
          if (el) el.innerHTML = el.innerHTML.replace(/\d[\d,]*(\.\d+)?/, fmt(price));
        });
        var sel = document.getElementById("bk-type");
        if (sel) {
          var changed = false;
          Array.prototype.forEach.call(sel.options, function (o) {
            var price = p.consultations[o.value];
            if (price != null && Number(o.dataset.price) !== Number(price)) { o.dataset.price = String(price); changed = true; }
          });
          if (changed) sel.dispatchEvent(new Event("change"));
        }
        document.dispatchEvent(new CustomEvent("qa:prices", { detail: p }));
      })
      .catch(function () { /* keep the built-in prices */ });
  }

  /* ---------- Website assistant (chat box) ---------------------------------
     A small "Ask us" button on every page. The assistant itself
     (assistant.js + assistant-data.js) loads only when it's first opened.
     On/off, name, welcome text and extra answers: Admin → Assistant. */
  function initAssistant() {
    if (CFG.assistant === false || /^\/admin/.test(location.pathname)) return;
    var api = String((CFG.links && CFG.links.api) || "/api").replace(/\/$/, "");
    var KEY = "qa-assistant-cfg", remote = null, loading = null;
    var btn = document.createElement("button");
    btn.type = "button";
    btn.className = "qai-launch";
    btn.setAttribute("aria-controls", "qa-assistant");
    btn.setAttribute("aria-expanded", "false");
    btn.setAttribute("aria-label", "Chat with us: instant answers");
    btn.innerHTML = '<span class="qai-launch__ic">' + icon("message") + '<i class="qai-launch__dot" aria-hidden="true"></i></span><span>Chat with us</span>';
    btn.hidden = true;
    document.body.appendChild(btn);

    var me = document.querySelector('script[src*="assets/js/site."]');
    function base() { return me && me.src ? me.src.replace(/site(\.min)?\.js.*$/, "") : "/assets/js/"; }
    function loadScript(src) {
      return new Promise(function (resolve, reject) {
        var sc = document.createElement("script"); sc.src = src; sc.onload = resolve; sc.onerror = reject; document.head.appendChild(sc);
      });
    }
    function load() {
      if (window.qaAssistant) return Promise.resolve();
      if (!loading) {
        var b = base(), min = me && /\.min\.js/.test(me.src) ? ".min" : "";
        var v = ASSIST_V ? "?v=" + ASSIST_V : "";
        loading = loadScript(b + "assistant-data" + min + ".js" + v).then(function () { return loadScript(b + "assistant" + min + ".js" + v); });
      }
      return loading;
    }
    var teaser = null;
    function hideTeaser() { if (teaser) { teaser.remove(); teaser = null; } try { sessionStorage.setItem("qa-assistant-teased", "1"); } catch (e) { /* private mode */ } }
    function showTeaser() {
      var seen = null;
      try { seen = sessionStorage.getItem("qa-assistant-teased") || sessionStorage.getItem("qa-assistant"); } catch (e) { /* private mode */ }
      if (seen || btn.hidden || !window.matchMedia("(min-width: 640px)").matches || document.documentElement.classList.contains("qai-open")) return;
      teaser = document.createElement("div");
      teaser.className = "qai-teaser";
      teaser.setAttribute("role", "status");
      teaser.innerHTML = '<div><b>Hi there \u{1F44B}</b><span>Questions about our services, prices or the process? Ask here: instant answers.</span></div><button type="button" aria-label="Dismiss">' + icon("close") + "</button>";
      teaser.addEventListener("click", function (e) { var x = e.target.closest("button"); hideTeaser(); if (!x) openIt(); });
      document.body.appendChild(teaser);
    }
    function openIt() {
      hideTeaser();
      btn.classList.add("is-loading");
      load().then(function () {
        btn.classList.remove("is-loading");
        window.qaAssistant.configure(remote);
        window.qaAssistant.toggle();
      }).catch(function () { btn.classList.remove("is-loading"); window.location.href = CFG.links.contact || "/contact"; });
    }
    btn.addEventListener("click", openIt);

    function ready(cfg) {
      remote = cfg || {};
      if (remote.enabled === false) return;
      btn.hidden = false;
      setTimeout(showTeaser, 6000);
      var was = null;
      try { was = JSON.parse(sessionStorage.getItem("qa-assistant") || "null"); } catch (e) { /* private mode */ }
      if (was && was.open) openIt();
    }
    var cached = null;
    try { cached = JSON.parse(sessionStorage.getItem(KEY) || "null"); } catch (e) { /* private mode */ }
    if (cached && cached.t > Date.now() - 5 * 60 * 1000) return ready(cached.d);
    fetch(api + "/assistant.php", { headers: { Accept: "application/json" } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        d = d && d.ok ? d : {};
        try { sessionStorage.setItem(KEY, JSON.stringify({ t: Date.now(), d: d })); } catch (e) { /* private mode */ }
        ready(d);
      })
      .catch(function () { ready({}); });
  }

  /* ---------- Analytics with consent (GA4) --------------------------------
     Loads Google Analytics 4 only after the visitor accepts analytics cookies.
     The choice is remembered; "Cookie settings" in the footer reopens the banner. */
  function initAnalytics() {
    // IDs: site-config.js, or the ones saved in Admin → SEO → General (window.QA_SEO, added by the server).
    var ADM = window.QA_SEO || {};
    var id = (CFG.analytics && CFG.analytics.ga4Id) || ADM.ga4 || "";
    var gtm = (CFG.analytics && CFG.analytics.gtmId) || ADM.gtm || "";
    if (!/^G-[A-Z0-9]+$/i.test(id)) id = "";
    if (!/^GTM-[A-Z0-9]+$/i.test(gtm)) gtm = "";
    if (!id && !gtm) return;
    var KEY = "qa-consent";
    function get() { try { return localStorage.getItem(KEY); } catch (e) { return null; } }
    function set(v) { try { localStorage.setItem(KEY, v); } catch (e) { /* private mode */ } }
    function load() {
      if (window.__gaLoaded) return; window.__gaLoaded = true;
      window.dataLayer = window.dataLayer || [];
      if (id) {
        var s = document.createElement("script"); s.async = true;
        s.src = "https://www.googletagmanager.com/gtag/js?id=" + encodeURIComponent(id);
        document.head.appendChild(s);
        window.gtag = function () { window.dataLayer.push(arguments); };
        window.gtag("js", new Date());
        window.gtag("config", id, { anonymize_ip: true });
      }
      if (gtm && !window.__qaGtm) {   // Google Tag Manager (pages already load it in <head> with Consent Mode)
        if (!window.gtag) { window.gtag = function () { window.dataLayer.push(arguments); }; window.gtag("js", new Date()); }
        window.dataLayer.push({ "gtm.start": new Date().getTime(), event: "gtm.js" });
        var g = document.createElement("script"); g.async = true;
        g.src = "https://www.googletagmanager.com/gtm.js?id=" + encodeURIComponent(gtm);
        document.head.appendChild(g);
      }
    }
    function banner() {
      if (document.querySelector(".cookie-banner")) return;
      var el = document.createElement("div");
      el.className = "cookie-banner"; el.setAttribute("role", "dialog"); el.setAttribute("aria-label", "Cookie preferences");
      el.innerHTML = '<p><strong>We value your privacy.</strong> We use analytics cookies to understand how visitors use our website so we can improve it. ' +
        '<a href="' + esc(resolveLink("privacy")) + '">Privacy policy</a></p>' +
        '<div class="cookie-banner__actions"><button type="button" class="btn btn--outline btn--sm" data-c="no">Decline</button>' +
        '<button type="button" class="btn btn--primary btn--sm" data-c="yes">Accept analytics</button></div>';
      el.addEventListener("click", function (e) {
        var b = e.target.closest("[data-c]"); if (!b) return;
        var v = b.getAttribute("data-c") === "yes" ? "granted" : "denied";
        set(v);
        if (window.__qaGtm && window.gtag) window.gtag("consent", "update", { analytics_storage: v });
        if (v === "granted") load();
        el.remove();
      });
      document.body.appendChild(el);
    }
    var c = get();
    if (c === "granted") load(); else if (c !== "denied") banner();
    document.addEventListener("click", function (e) { if (e.target.closest("[data-cookie-settings]")) banner(); });
  }

  /* ---------- Tabs (e.g. University course catalogue) --------------------- */
  function initTabs() {
    document.querySelectorAll("[data-tabs]").forEach(function (root) {
      var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
      function select(tab, focus) {
        tabs.forEach(function (t) {
          var on = t === tab;
          t.setAttribute("aria-selected", on ? "true" : "false");
          t.tabIndex = on ? 0 : -1;
          var panel = document.getElementById(t.getAttribute("aria-controls"));
          if (panel) panel.hidden = !on;
        });
        if (focus) tab.focus();
      }
      tabs.forEach(function (t, i) {
        t.addEventListener("click", function () { select(t); });
        t.addEventListener("keydown", function (e) {
          var k = e.key, j = -1;
          if (k === "ArrowDown" || k === "ArrowRight") j = (i + 1) % tabs.length;
          else if (k === "ArrowUp" || k === "ArrowLeft") j = (i - 1 + tabs.length) % tabs.length;
          else if (k === "Home") j = 0; else if (k === "End") j = tabs.length - 1;
          if (j >= 0) { e.preventDefault(); select(tabs[j], true); }
        });
      });
      root.querySelectorAll("[data-tab-go]").forEach(function (b) {
        b.addEventListener("click", function () {
          var t = document.getElementById(b.getAttribute("data-tab-go"));
          if (t) { select(t); t.scrollIntoView({ block: "nearest", inline: "center", behavior: "smooth" }); }
        });
      });
      var start = tabs.filter(function (t) { return t.getAttribute("aria-selected") === "true"; })[0] || tabs[0];
      if (start) select(start);
      root.classList.add("is-ready");
    });
  }

  /* ---------- Tools for AI agents in the browser (WebMCP) ------------------
     Browsers with WebMCP (navigator.modelContext) let an AI assistant use these
     tools on this site instead of guessing from the page: read the business
     details, find a service, read prices, open the booking page. All read-only
     except open_booking, which only opens the page (the visitor books and pays
     themselves). Browsers without WebMCP skip this. */
  function initAgentTools() {
    var mc = navigator.modelContext;
    if (!mc || (typeof mc.registerTool !== "function" && typeof mc.provideContext !== "function")) return;
    var origin = location.origin;
    var abs = function (u) { return /^https?:/.test(u) ? u : origin + (u.charAt(0) === "/" ? "" : "/") + u; };
    var text = function (t) { return { content: [{ type: "text", text: typeof t === "string" ? t : JSON.stringify(t, null, 1) }] }; };
    var allServices = function () {
      var out = [];
      (CFG.services || []).forEach(function (g) {
        out.push({ name: g.title, about: g.desc || "", url: abs(g.page) });
        (g.items || []).forEach(function (it) { if (it[2] && it[2] !== g.page) out.push({ name: it[0] + " (" + g.title + ")", url: abs(it[2]) }); });
      });
      return out;
    };
    // Offers (prices) from a page's JSON-LD: the same prices as the page's Pricing section.
    var offersIn = function (html) {
      var found = [];
      String(html).replace(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g, function (all, json) {
        try {
          (function walk(o) {
            if (!o || typeof o !== "object") return;
            if (o["@type"] === "Offer" && o.price) found.push({ name: o.name, price: o.price, currency: o.priceCurrency, details: o.description || "", url: o.url });
            for (var k in o) walk(o[k]);
          })(JSON.parse(json));
        } catch (e) { /* skip a broken block */ }
        return all;
      });
      return found;
    };
    var C = CFG.contact || {}, S = CFG.social || {};
    var tools = [
      {
        name: "get_business_info",
        description: "Who Qalb-E-Abbas is: what the business does, email, location, opening hours, social profiles and the main page links (booking, contact, about, privacy, terms).",
        inputSchema: { type: "object", properties: {} },
        annotations: { readOnlyHint: true },
        execute: function () {
          var social = {}; for (var k in S) if (S[k]) social[k] = S[k];
          return Promise.resolve(text({
            name: CFG.brand && CFG.brand.name, website: origin + "/",
            about: "E-commerce growth services (Amazon FBA, eBay, TikTok Shop, Walmart, Etsy, Shopify), company formation for non-residents (UK LTD, US LLC, UAE, Malta, Pakistan), tax filing, product sourcing, digital marketing, automation, web development and online courses (Qalb-E-Abbas University).",
            email: C.email, location: C.location, hours: C.hours, social: social,
            pages: { book: abs(CFG.links.book), contact: abs(CFG.links.contact), about: abs(CFG.links.about), services: abs(CFG.links.services), privacy: abs(CFG.links.privacy), terms: abs(CFG.links.terms), summaryForAI: abs("/llms.txt") }
          }));
        }
      },
      {
        name: "list_services",
        description: "List the services Qalb-E-Abbas offers, each with its page link. Optionally filter by a word, e.g. \"amazon\", \"llc\", \"tax\" or \"marketing\".",
        inputSchema: { type: "object", properties: { query: { type: "string", description: "Optional word to filter the services by." } } },
        annotations: { readOnlyHint: true },
        execute: function (args) {
          var q = String((args && args.query) || "").toLowerCase().trim(), list = allServices();
          if (q) list = list.filter(function (s) { return (s.name + " " + s.about + " " + s.url).toLowerCase().indexOf(q) !== -1; });
          return Promise.resolve(text(list.length ? list : "No service matches \"" + q + "\". Call list_services without a query to see all services."));
        }
      },
      {
        name: "get_prices",
        description: "Read the fixed prices shown on a Qalb-E-Abbas page (the same prices the site charges). Give a page path such as \"/amazon-fba\", \"/uk-ltd-formation\" or \"/university\"; without one, the current page is used (the homepage lists the paid consultations).",
        inputSchema: { type: "object", properties: { page: { type: "string", description: "Page path on this site, e.g. /amazon-fba. Optional." } } },
        annotations: { readOnlyHint: true },
        execute: function (args) {
          var path = String((args && args.page) || "").trim();
          var done = function (list, where) { return text(list.length ? { page: where, prices: list } : "No fixed prices are listed on " + where + ". Try a service page (see list_services) or book a consultation: " + abs(CFG.links.book)); };
          if (!path) return Promise.resolve(done(offersIn(document.documentElement.innerHTML), location.href));
          if (!/^\/[a-z0-9\-\/]*$/i.test(path)) return Promise.resolve(text("Please give a path on this site, e.g. /amazon-fba."));
          return fetch(path, { credentials: "omit" }).then(function (r) { return r.ok ? r.text() : ""; })
            .then(function (h) { return done(offersIn(h), abs(path)); })
            .catch(function () { return text("Couldn't open " + path + " right now."); });
        }
      },
      {
        name: "open_booking",
        description: "Open the page where the visitor can book a paid consultation with Qalb-E-Abbas (they choose a time and pay there themselves). Optional topic, e.g. \"amazon\", \"uk-company-formation\" or \"taxation\".",
        inputSchema: { type: "object", properties: { topic: { type: "string", description: "Optional topic to preselect." } } },
        execute: function (args) {
          var t = String((args && args.topic) || "").toLowerCase().replace(/[^a-z0-9\-]/g, "");
          var url = abs(CFG.links.book) + (t ? "?topic=" + t : "");
          setTimeout(function () { location.href = url; }, 50);
          return Promise.resolve(text("Opening " + url));
        }
      }
    ];
    try {
      if (typeof mc.registerTool === "function") tools.forEach(function (t) { try { mc.registerTool(t); } catch (e) { /* already registered */ } });
      else mc.provideContext({ tools: tools });
    } catch (e) { /* WebMCP not usable here */ }
  }

  /* ---------- Boot ------------------------------------------------------- */
  applyBrandColors();
  injectSprite();
  var hm = document.getElementById("header-mount");
  if (hm) renderHeader(hm);
  var fm = document.getElementById("footer-mount");
  if (fm) renderFooter(fm);
  hydrateLinks();
  initPillMarquee();
  initWhatsApp();
  initContactDetails();
  initMega();
  initDrawer();
  initStickyHeader();
  initHeaderFit();
  initMailtoForms();
  initFormGuard();
  initApiForms();
  initLivePrices();
  initAssistant();
  initTabs();
  initAnalytics();
  initAgentTools();

  // Expose small helpers for page scripts.
  window.Site = { icon: icon, esc: esc, resolveLink: resolveLink, hydrateLinks: hydrateLinks, toast: toast, reducedMotion: REDUCED_MQ };
})();
