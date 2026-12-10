/* Tracciamento di sinistropro.it (il file si chiama ancora pixel.js: lo caricano tutte le pagine).
   Configurazione in assets/tracking-config.js (window.SP_TRACKING); ID vuoto = strumento spento.
   - Umami: senza cookie, sempre. Nell'URL restano solo i parametri utm_*.
   - Google Analytics 4 (Consent Mode v2) e pixel Meta: solo dopo il consenso (banner in basso).
   - Provenienza: alla prima visita si salvano utm, fbclid/gclid, sito di provenienza e prima pagina; i link
     verso login.sinistropro.it/registrati se li portano dietro anche se la pagina corrente non ha più parametri.
   Eventi con gli stessi nomi di FusionWA e Fusion CRM: demo_booked, tool_used, ... (window.spEvent). */
(function () {
  var C = window.SP_TRACKING || {};
  var PIXEL_ID = C.PIXEL_ID || '', GA4_ID = C.GA4_ID || '', GA4_ADVANCED = C.GA4_ADVANCED_CONSENT_MODE === true;
  var UMAMI_SRC = C.UMAMI_SRC || '', UMAMI_WEBSITE_ID = C.UMAMI_WEBSITE_ID || '', UMAMI_DOMAINS = C.UMAMI_DOMAINS || '';
  var REGISTRATI = 'https://login.sinistropro.it/registrati';

  // ── Consenso ─────────────────────────────────────────────────────────
  var KEY = 'sp-consenso-marketing';
  // Il consenso vale anche su login.sinistropro.it (registrazione): cookie sul dominio principale.
  function saveCookie(v) { document.cookie = 'sp-consenso=' + v + '; path=/; max-age=31536000; SameSite=Lax; Secure; domain=.sinistropro.it'; }
  function readCookie() { var m = document.cookie.match(/(?:^|; )sp-consenso=(si|no)/); return m ? m[1] : null; }
  var saved = null;
  try { saved = localStorage.getItem(KEY); } catch (e) {}
  if (saved !== 'si' && saved !== 'no') saved = null;
  if (!saved) saved = readCookie();
  if (saved && !readCookie()) saveCookie(saved);

  // ── Fonte LLM ────────────────────────────────────────────────────────
  // Stesse regole del server (App\Support\Provenienza::llmSource): host anche con sottodomini, oppure il nome nudo in utm_source.
  var LLM = {
    chatgpt: { host: ['chatgpt.com', 'chat.openai.com', 'openai.com'], nomi: ['chatgpt', 'openai'] },
    perplexity: { host: ['perplexity.ai'], nomi: ['perplexity'] },
    gemini: { host: ['gemini.google.com', 'bard.google.com'], nomi: ['gemini'] },
    copilot: { host: ['copilot.microsoft.com'], nomi: ['copilot'] },
    claude: { host: ['claude.ai'], nomi: ['claude'] }
  };
  function hostOf(value) {
    try {
      var h = new URL(value.indexOf('://') === -1 ? 'https://' + value : value).hostname.replace(/^www\./, '');
      return h.indexOf('.') === -1 ? null : h;
    } catch (e) { return null; }
  }
  function llmSource(utmSource, referrer) {
    var values = [utmSource, referrer];
    for (var i = 0; i < values.length; i++) {
      var v = String(values[i] || '').trim().toLowerCase();
      if (!v) continue;
      var host = hostOf(v);
      for (var name in LLM) {
        var hosts = LLM[name].host;
        for (var j = 0; j < hosts.length; j++) {
          if (host && (host === hosts[j] || host.slice(-hosts[j].length - 1) === '.' + hosts[j])) return name;
        }
        if (i === 0 && LLM[name].nomi.indexOf(v) !== -1) return name;
      }
    }
    return null;
  }
  window.spLlmSource = llmSource;

  // ── Provenienza (prima visita) ───────────────────────────────────────
  // sessionStorage: vale per la visita, come in FusionWA. Chi ha accettato i cookie la conserva anche 30 giorni
  // (localStorage): un'agenzia spesso guarda il sito oggi e si registra giorni dopo arrivando diretta.
  var ATTR_KEY = 'sp-attribuzione', ATTR_DAYS = 30;
  var PARAMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid'];
  var memory = null, firstVisit = false;

  function readStore(store) {
    try {
      var a = JSON.parse(store.getItem(ATTR_KEY) || 'null');
      return a && typeof a === 'object' ? a : null;
    } catch (e) { return null; }
  }
  function fromPage() {
    var q = new URLSearchParams(location.search), a = { landing_path: location.pathname, at: Date.now() };
    PARAMS.forEach(function (k) { var v = q.get(k); if (v) a[k] = v.slice(0, 250); });
    // Solo siti esterni: girare tra le pagine del sito (o tornare dalla registrazione) non è una provenienza.
    if (document.referrer) {
      try {
        var r = new URL(document.referrer);
        if (r.hostname !== location.hostname && !/(^|\.)sinistropro\.it$/.test(r.hostname)) a.first_referrer = (r.origin + r.pathname).slice(0, 250);
      } catch (e) {}
    }
    return a;
  }
  function hasCampaign(a) { return !!(a.utm_source || a.fbclid || a.gclid || a.first_referrer); }
  function attribution() {
    if (memory) return memory;
    var a = null;
    try { a = readStore(sessionStorage); } catch (e) {}
    if (!a) {
      firstVisit = true;
      var now = fromPage(), kept = null;
      if (saved === 'si') { try { kept = readStore(localStorage); } catch (e) {} }
      if (kept && (!kept.at || Date.now() - kept.at > ATTR_DAYS * 86400000)) kept = null;
      // Nuova visita con una campagna o un sito di provenienza: vale quella. Altrimenti resta la prima conservata.
      a = kept && !hasCampaign(now) ? kept : now;
      try { sessionStorage.setItem(ATTR_KEY, JSON.stringify(a)); } catch (e) {}
    }
    memory = a;
    persist();
    return a;
  }
  function persist() {
    if (saved !== 'si' || !memory) return;
    try { if (!readStore(localStorage) || firstVisit) localStorage.setItem(ATTR_KEY, JSON.stringify(memory)); } catch (e) {}
  }
  window.spAttribution = function () { var a = attribution(), out = {}; for (var k in a) out[k] = a[k]; out.llm_source = llmSource(a.utm_source, a.first_referrer); return out; };

  // I link alla registrazione si portano dietro la provenienza: utm_*, fbclid/gclid, sp_ref (sito di
  // provenienza) e sp_lp (prima pagina vista). Li legge login.sinistropro.it/registrati.
  function decorate(a) {
    try {
      var href = a.getAttribute('href') || '';
      if (href.indexOf(REGISTRATI) !== 0) return;
      var attr = attribution(), url = new URL(href);
      PARAMS.forEach(function (k) { if (attr[k]) url.searchParams.set(k, attr[k]); });
      if (attr.first_referrer) url.searchParams.set('sp_ref', attr.first_referrer);
      if (attr.landing_path) url.searchParams.set('sp_lp', attr.landing_path);
      a.setAttribute('href', url.toString());
    } catch (e) {}
  }
  function decorateAll() { document.querySelectorAll('a[href^="' + REGISTRATI + '"]').forEach(decorate); }
  // Anche i link aggiunti dopo il caricamento: si sistemano appena prima del clic (anche tasto centrale, menu, tocco).
  ['mousedown', 'touchstart', 'click', 'auxclick', 'contextmenu', 'keydown'].forEach(function (type) {
    document.addEventListener(type, function (ev) {
      var a = ev.target && ev.target.closest && ev.target.closest('a[href]');
      if (a) decorate(a);
    }, true);
  });

  // ── URL pulito: solo i parametri utm_* ───────────────────────────────
  function cleanUrl(href) {
    try {
      var url = new URL(href || location.href, location.origin), utm = new URLSearchParams();
      url.searchParams.forEach(function (v, k) { if (k.indexOf('utm_') === 0) utm.set(k, v); });
      var q = utm.toString();
      return url.origin + url.pathname + (q ? '?' + q : '');
    } catch (e) { return location.origin + location.pathname; }
  }
  function allowedDomain() {
    if (!UMAMI_DOMAINS) return true;
    return UMAMI_DOMAINS.split(',').map(function (d) { return d.trim(); }).indexOf(location.hostname) !== -1;
  }

  // ── Umami (senza cookie, sempre) ─────────────────────────────────────
  var umamiQueue = [];
  window.spUmamiBeforeSend = function (type, payload) {
    if (!payload || typeof payload.url !== 'string') return payload;
    payload.url = cleanUrl(payload.url);
    if (typeof payload.referrer === 'string' && payload.referrer) {
      try { var r = new URL(payload.referrer); payload.referrer = r.origin + r.pathname; } catch (e) { payload.referrer = ''; }
    }
    return payload;
  };
  function umamiTrack(name, data) {
    if (!UMAMI_SRC || !UMAMI_WEBSITE_ID) return;
    if (window.umami) { try { window.umami.track(name, data); } catch (e) {} } else umamiQueue.push([name, data]);
  }
  if (UMAMI_SRC && UMAMI_WEBSITE_ID) {
    var u = document.createElement('script');
    u.defer = true;
    u.src = UMAMI_SRC;
    u.setAttribute('data-website-id', UMAMI_WEBSITE_ID);
    u.setAttribute('data-before-send', 'spUmamiBeforeSend');
    if (UMAMI_DOMAINS) u.setAttribute('data-domains', UMAMI_DOMAINS);
    u.onload = function () { var q = umamiQueue; umamiQueue = []; q.forEach(function (e) { umamiTrack(e[0], e[1]); }); };
    document.head.appendChild(u);
  }

  // ── Google Analytics 4 (Consent Mode v2) ─────────────────────────────
  function consentState(granted) {
    var v = granted ? 'granted' : 'denied';
    return { ad_storage: v, ad_user_data: v, ad_personalization: v, analytics_storage: v };
  }
  function loadGa4() {
    if (!GA4_ID || !allowedDomain()) return false;
    // Di norma gtag.js parte solo dopo il consenso; in modalità avanzata parte subito con consenso negato.
    if (!GA4_ADVANCED && saved !== 'si') return false;
    if (window.gtag) return true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('consent', 'default', Object.assign(consentState(false), { wait_for_update: 500 }));
    if (saved === 'si') window.gtag('consent', 'update', consentState(true));
    window.gtag('js', new Date());
    window.gtag('config', GA4_ID, { send_page_view: false });
    var g = document.createElement('script');
    g.async = true;
    g.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA4_ID);
    document.head.appendChild(g);
    window.gtag('event', 'page_view', { page_location: cleanUrl(), page_title: document.title });
    return true;
  }

  // ── Pixel Meta (solo con il consenso) ────────────────────────────────
  function loadPixel() {
    if (!PIXEL_ID || saved !== 'si') return false;
    if (window.fbq) return true;
    !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', PIXEL_ID);
    fbq('track', 'PageView');
    if (location.pathname.indexOf('/demo') === 0) fbq('track', 'ViewContent', { content_name: 'Prenota demo' });
    if (location.pathname.indexOf('/prova') === 0) fbq('track', 'ViewContent', { content_name: 'Prova 30 giorni' });
    return true;
  }

  // ── Eventi ───────────────────────────────────────────────────────────
  function eventId() {
    try { return crypto.randomUUID(); } catch (e) { return Date.now() + '-' + Math.random().toString(36).slice(2); }
  }
  // Solo valori semplici e corti: negli eventi non finiscono mai email, nomi o telefoni.
  function safe(data) {
    var out = {};
    for (var k in data || {}) {
      var v = data[k];
      if (typeof v === 'number' || typeof v === 'boolean') out[k] = v;
      else if (typeof v === 'string' && v.indexOf('@') === -1) out[k] = v.slice(0, 100);
    }
    return out;
  }
  var GA4_NAMES = { signup: 'sign_up', card_added: 'add_payment_info', payment_completed: 'purchase' };

  /* Evento canonico: parte su Umami e GA4 con lo stesso nome (GA4 usa i nomi consigliati dove esistono) e, se
     indicato, sul pixel Meta con un eventID. Es.: spEvent('demo_booked', { source: 'home' }, 'Schedule')
                                                    spEvent('tool_used', { tool: 'calcolatore_scadenze' }) */
  window.spEvent = function (name, data, pixelEvent, pixelData, custom) {
    try {
      var id = eventId(), d = safe(data);
      umamiTrack(name, d);
      if (loadGa4()) window.gtag('event', GA4_NAMES[name] || name, Object.assign({}, d, { event_id: id, page_location: cleanUrl() }));
      if (pixelEvent && loadPixel()) window.fbq(custom ? 'trackCustom' : 'track', pixelEvent, pixelData || d, { eventID: id });
    } catch (e) { /* un tracker che fallisce non blocca mai la pagina */ }
  };
  // Compatibilità: solo pixel (usato dalle versioni precedenti di booking.js).
  window.spTrack = function (event, data) { if (window.fbq) window.fbq('track', event, data || {}, { eventID: eventId() }); };

  // Clic sui pulsanti: quanti partono verso la prova o verso la demo (sul pixel restano ClicProva / ClicDemo).
  document.addEventListener('click', function (ev) {
    var a = ev.target && ev.target.closest && ev.target.closest('a[href]');
    if (!a) return;
    var href = a.getAttribute('href'), dove = { pagina: location.pathname, pulsante: (a.textContent || '').trim().slice(0, 60), annuncio: attribution().utm_content || '' };
    if (href.indexOf(REGISTRATI) === 0) window.spEvent('cta_trial_click', dove, 'ClicProva', dove, true);
    else if (href === '#demo' || href.indexOf('/demo') === 0) window.spEvent('cta_demo_click', dove, 'ClicDemo', dove, true);
  });

  // ── Avvio ────────────────────────────────────────────────────────────
  var attr = attribution();
  if (firstVisit) {
    var llm = llmSource(attr.utm_source, attr.first_referrer);
    // Visita arrivata da un assistente AI (ChatGPT, Perplexity, Gemini, Copilot, Claude): una volta per visita.
    if (llm) window.spEvent('llm_visit', { source: llm });
  }
  loadGa4();
  loadPixel();

  function ready(fn) { document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', fn) : fn(); }
  ready(decorateAll);

  if (saved || (!PIXEL_ID && !GA4_ID)) return;

  ready(function () {
    var bar = document.createElement('div');
    bar.className = 'cookie-bar';
    bar.innerHTML = '<p>Usiamo cookie di Google Analytics e di Meta per misurare le visite e le nostre pubblicità. Puoi accettarli o rifiutarli: il sito funziona comunque. <a href="/privacy/">Informativa</a></p><div><button type="button" data-c="no">Rifiuta</button><button type="button" data-c="si" class="si">Accetta</button></div>';
    bar.addEventListener('click', function (ev) {
      var c = ev.target.getAttribute && ev.target.getAttribute('data-c');
      if (!c) return;
      saved = c;
      try { localStorage.setItem(KEY, c); } catch (e) {}
      saveCookie(c);
      bar.remove();
      if (window.gtag) window.gtag('consent', 'update', consentState(c === 'si'));
      if (c === 'si') { loadGa4(); loadPixel(); persist(); }
    });
    document.body.appendChild(bar);
  });
})();
