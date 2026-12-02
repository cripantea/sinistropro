// Stessi limiti del server (App\Support\AllegatiEmail).
export const MAX_NUMERO = 10
const MAX_FILE = 10 * 1024 * 1024
const MAX_TOTALE = 18 * 1024 * 1024

/** Formati che tutti i programmi di posta mostrano dentro il testo. */
export const eFoto = (mime: string | null | undefined) => ['image/jpeg', 'image/png', 'image/gif'].includes((mime ?? '').toLowerCase())

export function problemaFile(f: { name: string; size: number }, gia: { size: number }[]): string | null {
  if (gia.length >= MAX_NUMERO) return `Si possono allegare al massimo ${MAX_NUMERO} file.`
  if (f.size > MAX_FILE) return `«${f.name}» pesa più di 10 MB.`
  if (gia.reduce((t, x) => t + x.size, 0) + f.size > MAX_TOTALE) return 'Gli allegati insieme superano 18 MB.'
  return null
}

/** Aggiunge i file al modulo da inviare. */
export function accodaFile(fd: FormData, files: File[], fotoNelTesto: boolean) {
  files.forEach((f) => fd.append('attachments[]', f))
  if (fotoNelTesto) fd.append('foto_nel_testo', '1')
}
