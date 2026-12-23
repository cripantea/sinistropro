/**
 * Immagini esterne nelle email ricevute: bloccate finché non si clicca "Mostra immagini",
 * così chi scrive non sa se e quando l'email è stata aperta (pixel di tracciamento).
 * Restano visibili le immagini interne all'email, già riscritte verso SinistroPro (stesso dominio).
 */
const ESTERNA = /(<img\b[^>]*?\s)src=(["'])(https?:\/\/[^"']+)\2/gi

function interna(url: string): boolean {
  try {
    return new URL(url).origin === window.location.origin
  } catch {
    return false
  }
}

export function immaginiEsterne(html: string | null | undefined): number {
  if (!html) return 0
  return [...html.matchAll(ESTERNA)].filter((m) => !interna(m[3])).length
}

export function htmlEmail(html: string | null | undefined, mostra: boolean): string {
  if (!html || mostra) return html ?? ''
  return html.replace(ESTERNA, (tutto, inizio, q, url) => (interna(url) ? tutto : `${inizio}data-src-bloccata=${q}${url}${q}`))
}
