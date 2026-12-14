# Tracciamento e provenienza delle registrazioni

Stesso impianto di FusionWA e Fusion CRM. Si tracciano **solo le pagine pubbliche**
(`/login`, `/registrati` e i suoi passi, `/forgot-password`, `/paga/…`): dentro il gestionale
non parte niente, né pagine né dati dei clienti.

## Strumenti e variabili (`.env`)

| Variabile | Cosa fa | Vuota |
|---|---|---|
| `UMAMI_SCRIPT_URL`, `UMAMI_WEBSITE_ID`, `UMAMI_DOMAINS` | Umami, senza cookie, sempre. Nell'URL restano solo i parametri `utm_*` | Umami spento |
| `GA4_MEASUREMENT_ID` | Google Analytics 4 con Consent Mode v2, solo dopo il consenso | GA4 spento |
| `GA4_ADVANCED_CONSENT_MODE` | `1` = gtag.js subito con consenso negato (ping senza cookie) | solo dopo il consenso |
| `META_PIXEL_ID`, `META_CAPI_TOKEN` | Pixel Meta nel browser e Conversions API dal server, solo con il consenso | vale l'ID in `config/services.php`; senza token niente Conversions API |
| `GROWTH_STATS_TOKEN` | Token di `GET /api/growth/stats` | endpoint spento (503) |

Il consenso è il cookie `sp-consenso` (`si`/`no`) su `.sinistropro.it`, lo stesso del sito: chi ha già
scelto su sinistropro.it non rivede il banner. Codice: `resources/js/tracking.ts`, `Components/CookieBanner.vue`.

## Eventi

| Evento (Umami e GA4) | Nome GA4 | Pixel Meta | Dove parte |
|---|---|---|---|
| `signup` | `sign_up` | `CompleteRegistration` (+ Conversions API) | dopo `POST /registrati` |
| `trial_started` | `trial_started` | `StartTrial` (+ Conversions API) | ritorno da Stripe con la prova attiva |
| `card_added` | `add_payment_info` | `AddPaymentInfo` | insieme a `trial_started` (la prova parte con la carta) |
| `payment_completed` | `purchase` | `Purchase` | pagina Grazie del link di pagamento, se si paga subito |
| `demo_booked` | `demo_booked` | `Schedule` | demo prenotata da `/registrati/demo` |
| `onboarding_booked` | `onboarding_booked` | `Schedule` | call col tecnico prenotata |

Ogni evento ha un `eventID` (quello del server quando esiste): il pixel lo usa per non contare due volte,
GA4 lo riceve come `event_id`. Negli eventi non finiscono mai email, nomi o telefoni.
Il passaggio da prova a pagante avviene 30 giorni dopo, senza browser: si legge da `/api/growth/stats`.

## Provenienza

Il sito salva la fonte alla prima visita e la passa ai link verso `/registrati`: `utm_*`, `fbclid`/`gclid`,
`sp_ref` (sito di provenienza) e `sp_lp` (prima pagina vista). `App\Support\Provenienza` la tiene in sessione
fino all'invio del form e la salva in `signup_events` (una riga per tentativo: riuscito, non valido, email
già usata, bot), con `llm_source` = chatgpt, perplexity, gemini, copilot o claude. Niente email o IP.

- Pagina: `/superadmin/provenienza`.
- Agenti: `GET /api/growth/stats?days=30` con `Authorization: Bearer <GROWTH_STATS_TOKEN>`: registrazioni per
  fonte e campagna, fonti LLM, imbuto, paganti. Solo numeri.
