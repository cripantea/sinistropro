// Tracciamento delle pagine pubbliche (login, registrazione, pagamento da link). Dentro il gestionale non si
// traccia niente: né pagine né dati dei clienti.
//  - Umami: senza cookie, sempre. Nell'URL restano solo i parametri utm_*.
//  - Google Analytics 4 (Consent Mode v2) e pixel Meta: solo con il consenso ai cookie. Il consenso sta nel
//    cookie "sp-consenso" su .sinistropro.it, quindi chi ha già scelto sul sito non rivede il banner.
//  - Gli eventi importanti partono anche dal server (Conversions API di Meta) con lo stesso eventID: Meta li conta una volta.
// Nomi degli eventi uguali in tutti i prodotti Fusion: signup, trial_started, card_added, payment_completed,
// demo_booked, tool_used. Vedi docs/tracciamento.md.

import { router } from '@inertiajs/vue3'

type Fbq = ((...args: unknown[]) => void) & { callMethod?: (...a: unknown[]) => void; queue: unknown[]; loaded: boolean; version: string; push: unknown; disablePushState?: boolean }
type Params = Record<string, unknown>

declare global {
  interface Window {
    fbq?: Fbq
    _fbq?: Fbq
    dataLayer?: unknown[]
    gtag?: (...args: unknown[]) => void
    umami?: { track: (name: string, data?: Params) => void }
    spUmamiBeforeSend?: (type: string, payload: Params) => Params | null
    [gaDisable: `ga-disable-${string}`]: boolean | undefined
  }
}

export interface TrackEvent {
  /** Nome dell'evento per il pixel Meta (es. CompleteRegistration). */
  event?: string
  params?: Params
  eventID?: string
  /** Nome canonico per Umami e GA4 (es. signup). */
  canonico?: string
  /** Altri eventi nati dallo stesso passo (es. carta inserita insieme alla prova). */
  anche?: TrackEvent[]
}

const meta = (name: string) => document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)?.content || ''

const COOKIE = 'sp-consenso'
export const pixelId = meta('meta-pixel')
export const ga4Id = meta('ga4-id')
const ga4Advanced = meta('ga4-advanced-consent') === '1'
const umamiSrc = meta('umami-src')
const umamiWebsiteId = meta('umami-website-id')
const umamiDomains = meta('umami-domains')

/** Serve il banner: c'è almeno uno strumento che chiede il consenso. */
export const needsConsent = !!pixelId || !!ga4Id

// Evento canonico → nome consigliato da GA4 (gli altri passano con lo stesso nome).
const GA4_NAMES: Record<string, string> = { signup: 'sign_up', card_added: 'add_payment_info', payment_completed: 'purchase' }

// Le sole pagine tracciate. Il percorso viene normalizzato: i link di pagamento contengono id e firma.
const TRACKED: [RegExp, string][] = [
  [/^\/login\/?$/, '/login'],
  [/^\/registrati(\/(carta|tecnico|demo))?\/?$/, ''],
  [/^\/forgot-password\/?$/, '/forgot-password'],
  [/^\/paga\/[^/]+\/grazie\/?$/, '/paga/grazie'],
  [/^\/paga\/[^/]+\/?$/, '/paga'],
]

export function trackedPath(pathname: string): string | null {
  for (const [pattern, name] of TRACKED) {
    if (pattern.test(pathname)) return name || pathname.replace(/\/$/, '')
  }
  return null
}

/** URL da mandare agli strumenti: percorso normalizzato e solo i parametri utm_*. Null = pagina non tracciata. */
export function cleanUrl(href: string = location.href): string | null {
  try {
    const url = new URL(href, location.origin)
    const path = trackedPath(url.pathname)
    if (!path) return null
    const utm = new URLSearchParams()
    url.searchParams.forEach((value, key) => { if (key.startsWith('utm_')) utm.set(key, value) })
    const query = utm.toString()
    return `${url.origin}${path}${query ? `?${query}` : ''}`
  } catch {
    return null
  }
}

function allowedDomain(): boolean {
  if (!umamiDomains) return true
  return umamiDomains.split(',').map((d) => d.trim()).includes(location.hostname)
}

export function consent(): 'si' | 'no' | null {
  const c = document.cookie.split('; ').find((x) => x.startsWith(`${COOKIE}=`))?.split('=')[1]
  return c === 'si' || c === 'no' ? c : null
}

export function setConsent(value: 'si' | 'no') {
  const domain = location.hostname.endsWith('sinistropro.it') ? '; domain=.sinistropro.it' : ''
  document.cookie = `${COOKIE}=${value}; path=/; max-age=31536000; SameSite=Lax${domain}${location.protocol === 'https:' ? '; Secure' : ''}`
  if (window.gtag) window.gtag('consent', 'update', consentState(value === 'si'))
  if (value === 'si') pageView()
}

// ── Umami ───────────────────────────────────────────────────────────────

let umamiReady: Promise<void> | null = null

function loadUmami(): Promise<void> | null {
  if (!umamiSrc || !umamiWebsiteId || !allowedDomain()) return null
  if (umamiReady) return umamiReady

  // Umami la chiama prima di ogni invio: le pagine del gestionale non partono mai, gli eventi di conversione
  // nati lì partono senza l'indirizzo della pagina.
  window.spUmamiBeforeSend = (_type, payload) => {
    if (typeof payload.url !== 'string') return payload
    // Il referrer interno (pagina precedente del gestionale) non parte mai; quello esterno sì, senza parametri.
    let referrer = ''
    try {
      const r = new URL(String(payload.referrer || ''))
      referrer = r.origin === location.origin ? '' : `${r.origin}${r.pathname}`
    } catch { /* nessun referrer */ }
    const url = cleanUrl(payload.url)
    if (url) return { ...payload, url, referrer }
    return payload.name ? { ...payload, url: `${location.origin}/app`, referrer: '' } : null
  }

  umamiReady = new Promise((resolve) => {
    const script = document.createElement('script')
    script.defer = true
    script.src = umamiSrc
    script.dataset.websiteId = umamiWebsiteId
    script.dataset.beforeSend = 'spUmamiBeforeSend'
    if (umamiDomains) script.dataset.domains = umamiDomains
    script.onload = () => resolve()
    script.onerror = () => resolve()
    document.head.appendChild(script)
  })
  return umamiReady
}

// ── Google Analytics 4 (Consent Mode v2) ────────────────────────────────

function consentState(granted: boolean) {
  const v = granted ? 'granted' : 'denied'
  return { ad_storage: v, ad_user_data: v, ad_personalization: v, analytics_storage: v }
}

/** GA4 fermo sulle pagine non tracciate: gtag manderebbe da solo anche i cambi di pagina del gestionale. */
function guardGa4() {
  if (ga4Id) window[`ga-disable-${ga4Id}`] = trackedPath(location.pathname) === null
}

function loadGa4(): boolean {
  if (!ga4Id || !allowedDomain()) return false
  // Di norma gtag.js parte solo dopo il consenso; in modalità avanzata parte subito con consenso negato.
  if (!ga4Advanced && consent() !== 'si') return false
  guardGa4()
  if (window.gtag) return true

  window.dataLayer = window.dataLayer || []
  // gtag vuole proprio l'oggetto "arguments", non un array.
  window.gtag = function () { window.dataLayer!.push(arguments) } // eslint-disable-line prefer-rest-params
  window.gtag('consent', 'default', { ...consentState(false), wait_for_update: 500 })
  if (consent() === 'si') window.gtag('consent', 'update', consentState(true))
  window.gtag('js', new Date())
  window.gtag('config', ga4Id, { send_page_view: false })

  const script = document.createElement('script')
  script.async = true
  script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(ga4Id)}`
  document.head.appendChild(script)
  return true
}

// ── Pixel Meta ──────────────────────────────────────────────────────────

function loadPixel(): boolean {
  if (!pixelId || consent() !== 'si') return false
  if (window.fbq) return true

  const fbq = function (...args: unknown[]) {
    fbq.callMethod ? fbq.callMethod(...args) : fbq.queue.push(args)
  } as Fbq
  fbq.queue = []
  fbq.loaded = true
  fbq.version = '2.0'
  fbq.push = fbq
  // I PageView li mandiamo noi (pageView): il pixel da solo seguirebbe anche le pagine del gestionale.
  fbq.disablePushState = true
  window.fbq = window._fbq = fbq

  const script = document.createElement('script')
  script.async = true
  script.src = 'https://connect.facebook.net/it_IT/fbevents.js'
  document.head.appendChild(script)
  fbq('init', pixelId)
  return true
}

// ── API usata dalle pagine ──────────────────────────────────────────────

let guarded = false

/** Da chiamare al mount (e a ogni cambio di passo) delle pagine pubbliche. */
export function pageView() {
  try {
    if (!guarded) {
      guarded = true
      router.on('navigate', guardGa4)
    }
    const url = cleanUrl()
    if (!url) return
    loadUmami() // la visita la manda lo script di Umami, anche ai cambi di pagina
    if (loadGa4()) window.gtag!('event', 'page_view', { page_location: url, page_title: document.title })
    if (loadPixel()) window.fbq!('track', 'PageView')
  } catch { /* un tracker che fallisce non blocca mai la pagina */ }
}

function randomId(): string {
  try { return crypto.randomUUID() } catch { return `${Date.now()}-${Math.random().toString(36).slice(2)}` }
}

/** Solo valori semplici e corti: negli eventi non finiscono mai email, nomi o telefoni. */
function safeParams(params: Params = {}): Record<string, string | number | boolean> {
  const out: Record<string, string | number | boolean> = {}
  for (const [key, value] of Object.entries(params)) {
    if (typeof value === 'number' || typeof value === 'boolean') out[key] = value
    else if (typeof value === 'string' && !value.includes('@')) out[key] = value.slice(0, 100)
  }
  return out
}

export function track({ event, params, eventID, canonico, anche }: TrackEvent) {
  try {
    const id = eventID || randomId()
    // Un evento si conta una volta sola anche se la pagina viene ricaricata.
    if (eventID) {
      try {
        const key = `tracciato-${eventID}`
        if (localStorage.getItem(key)) return
        localStorage.setItem(key, '1')
      } catch { /* senza localStorage si manda comunque: il server ha lo stesso eventID */ }
    }

    if (canonico) {
      const data = safeParams(params)
      loadUmami()?.then(() => { try { window.umami?.track(canonico, data) } catch { /* niente */ } })
      // GA4 solo dalle pagine tracciate (altrove è fermo, vedi guardGa4).
      const url = cleanUrl()
      if (url && loadGa4()) window.gtag!('event', GA4_NAMES[canonico] ?? canonico, { ...data, event_id: id, page_location: url })
    }
    if (event && loadPixel()) window.fbq!('track', event, params ?? {}, { eventID: id })
  } catch { /* un tracker che fallisce non blocca mai il flusso */ } finally {
    anche?.forEach(track)
  }
}
