/* Configurazione del tracciamento di sinistropro.it: l'unico file da toccare per attivare gli strumenti.
   Valore vuoto = lo strumento non si carica. Dopo una modifica: ./deploy.sh */
window.SP_TRACKING = {
  // Google Analytics 4: ID di misurazione dello stream web (es. 'G-XXXXXXXXXX'). Stesso stream di login.sinistropro.it.
  GA4_ID: 'G-4N6321XTSS',
  // false = gtag.js si carica solo dopo il consenso (consigliato). true = Consent Mode v2 avanzato:
  // gtag.js parte subito con consenso negato e manda ping senza cookie.
  GA4_ADVANCED_CONSENT_MODE: false,
  // Umami (statistiche senza cookie): indirizzo dello script (es. '/stats.js' se Apache lo inoltra a Umami,
  // oppure 'https://fusionwa.com/stats.js') e ID del sito creato in Umami.
  UMAMI_SRC: 'https://fusionwa.com/stats.js',
  UMAMI_WEBSITE_ID: 'da9693a6-89fc-43e1-9df3-5174dbc17936',
  // Host su cui tracciare, separati da virgola (così le prove in locale non contano). Vuoto = tutti.
  UMAMI_DOMAINS: 'sinistropro.it,www.sinistropro.it',
  // Pixel Meta (Gestione eventi). Si carica solo dopo il consenso.
  PIXEL_ID: '1582993779974880'
};
