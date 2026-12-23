#!/usr/bin/env node
// Versione Markdown di ogni pagina pubblica, per gli agenti AI (e per chi chiede Accept: text/markdown).
//   node site/_stato/genera-agenti.mjs
// Da lanciare DOPO genera-calcolatori.mjs (che riscrive le pagine generate).
//
// - scrive <pagina>/index.md accanto a index.html con lo stesso testo (niente di nuovo: è l'HTML convertito);
// - nell'HTML aggiunge <link rel="alternate" type="text/markdown" href="index.md"> (una volta sola);
// - salta le pagine noindex e i file di verifica;
// - controlla che ogni domanda FAQPage del JSON-LD sia scritta, parola per parola, nella pagina.
// Esce con codice 1 se qualcosa non va (il workflow del sito lo usa come controllo).

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const SITE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const BASE = 'https://sinistropro.it';
const soloControllo = process.argv.includes('--controlla');
const errori = [];

const pagine = [];
(function giro(dir) {
  for (const n of fs.readdirSync(dir)) {
    if (n.startsWith('_') || n.startsWith('.') || n === 'assets') continue;
    const p = path.join(dir, n);
    if (fs.statSync(p).isDirectory()) giro(p);
    else if (n === 'index.html') pagine.push(p);
  }
})(SITE);

const ENT = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' ', euro: '€', rsquo: '’', lsquo: '‘', ldquo: '“', rdquo: '”', ndash: '–', mdash: '—', hellip: '…', laquo: '«', raquo: '»', middot: '·', egrave: 'è', eacute: 'é', agrave: 'à', ograve: 'ò', ugrave: 'ù', igrave: 'ì', times: '×', minus: '−' };
const decodifica = (s) => s.replace(/&(#x[0-9a-f]+|#\d+|[a-z]+);/gi, (m, e) =>
  e[0] === '#' ? String.fromCodePoint(e[1] === 'x' || e[1] === 'X' ? parseInt(e.slice(2), 16) : +e.slice(1)) : (ENT[e.toLowerCase()] ?? m));

let pagina = BASE + '/';
/** HTML → Markdown per i tag usati dal sito (titoli, paragrafi, elenchi, tabelle, link, details). */
function markdown(html, base) {
  pagina = base;
  let h = html
    .replace(/<!--[\s\S]*?-->/g, '')
    .replace(/<(script|style|svg|noscript|form|template|iframe|video|audio|canvas|select|button|dialog)\b[\s\S]*?<\/\1>/gi, '')
    .replace(/<(input|img|source|meta|link)\b[^>]*>/gi, '');

  // Tabelle: righe e celle in Markdown.
  h = h.replace(/<table\b[\s\S]*?<\/table>/gi, (t) => {
    const cap = (t.match(/<caption[^>]*>([\s\S]*?)<\/caption>/i) || [])[1];
    const righe = [...t.matchAll(/<tr[^>]*>([\s\S]*?)<\/tr>/gi)].map((r) =>
      [...r[1].matchAll(/<t[hd][^>]*>([\s\S]*?)<\/t[hd]>/gi)].map((c) => inline(c[1]).replace(/\|/g, '\\|').trim()));
    if (!righe.length) return '';
    const n = Math.max(...righe.map((r) => r.length));
    const riga = (r) => '| ' + Array.from({ length: n }, (_, i) => r[i] ?? '').join(' | ') + ' |';
    return `\n\n${cap ? `*${inline(cap).trim()}*\n\n` : ''}${riga(righe[0])}\n| ${Array(n).fill('---').join(' | ')} |\n${righe.slice(1).map(riga).join('\n')}\n\n`;
  });

  h = h
    .replace(/<summary[^>]*>([\s\S]*?)<\/summary>/gi, (m, s) => `\n\n**${inline(s).trim()}**\n\n`)
    .replace(/<h([1-6])[^>]*>([\s\S]*?)<\/h\1>/gi, (m, l, s) => `\n\n${'#'.repeat(+l)} ${inline(s).trim()}\n\n`)
    .replace(/<li[^>]*>([\s\S]*?)<\/li>/gi, (m, s) => `\n- ${inline(s.replace(/<\/?(p|div)[^>]*>/gi, ' ')).trim()}`)
    .replace(/<\/?(ul|ol)[^>]*>/gi, '\n\n')
    .replace(/<blockquote[^>]*>([\s\S]*?)<\/blockquote>/gi, (m, s) => `\n\n> ${inline(s).trim()}\n\n`)
    .replace(/<br\s*\/?>/gi, '  \n')
    .replace(/<\/?(p|div|section|article|header|aside|details|figure|figcaption|main|nav|dl|dt|dd|table)\b[^>]*>/gi, '\n\n');

  return inline(h)
    .split('\n').map((r) => r.replace(/[ \t]+$/g, (x) => (x.length >= 2 && x === '  ' ? x : '')).replace(/^[ \t]+(?=[^-|#>\s])/, ''))
    .join('\n').replace(/\)\[/g, ') · [').replace(/\n{3,}/g, '\n\n').trim() + '\n';
}

function inline(s) {
  return decodifica(s
    .replace(/<a\b[^>]*href="([^"]*)"[^>]*>([\s\S]*?)<\/a>/gi, (m, href, t) => {
      const testo = t.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
      if (!testo) return '';
      if (href.startsWith('#')) return testo;
      let url = href;
      try { url = new URL(href, pagina).href; } catch {}
      return `[${testo}](${url})`;
    })
    .replace(/<(b|strong)\b[^>]*>([\s\S]*?)<\/\1>/gi, (m, t, x) => (x.trim() ? `**${x.trim()}**` : ''))
    .replace(/<(i|em)\b[^>]*>([\s\S]*?)<\/\1>/gi, (m, t, x) => (x.trim() ? `*${x.trim()}*` : ''))
    .replace(/<code\b[^>]*>([\s\S]*?)<\/code>/gi, '`$1`')
    .replace(/<\/(span|time|small|label)>/gi, ' ')
    .replace(/<[^>]+>/g, ''))
    .replace(/[ \t ]+/g, ' ');
}

const testoPiano = (s) => decodifica(s.replace(/<script[\s\S]*?<\/script>/gi, '').replace(/<[^>]+>/g, ' '))
  .replace(/\s+/g, ' ').replace(/\s+([.,;:!?)])/g, '$1').replace(/\(\s+/g, '(').replace(/’/g, "'").trim();

let scritte = 0;
for (const file of pagine.sort()) {
  const rel = path.relative(SITE, path.dirname(file)).split(path.sep).join('/');
  const url = `${BASE}/${rel ? rel + '/' : ''}`;
  let html = fs.readFileSync(file, 'utf8');
  if (/<meta name="robots" content="[^"]*noindex/i.test(html)) continue;

  // FAQ: ogni domanda e risposta del JSON-LD deve essere visibile nella pagina.
  const visibile = testoPiano(html);
  for (const b of html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)) {
    const d = JSON.parse(b[1]);
    for (const nodo of (d['@graph'] ?? [d])) {
      if (nodo['@type'] !== 'FAQPage') continue;
      for (const q of nodo.mainEntity) {
        if (!visibile.includes(testoPiano(q.name))) errori.push(`${url}: domanda FAQ non visibile nella pagina: «${q.name}»`);
        else if (!visibile.includes(testoPiano(q.acceptedAnswer.text))) errori.push(`${url}: risposta FAQ diversa dalla pagina: «${q.name}»`);
      }
    }
  }
  if (soloControllo) continue;

  const titolo = decodifica((html.match(/<title>([\s\S]*?)<\/title>/) || [])[1] || '').trim();
  const descr = decodifica((html.match(/<meta name="description" content="([^"]*)"/) || [])[1] || '').trim();
  const corpo = (html.match(/<body[^>]*>([\s\S]*)<\/body>/) || [])[1] || html;
  const senzaCornice = corpo
    .replace(/<header class="fs-header"[\s\S]*?<\/header>/, '')
    .replace(/<footer\b[\s\S]*?<\/footer>\s*$/, '')
    .replace(/<footer\b[\s\S]*?<\/footer>/, '');
  const md = `---\ntitle: ${JSON.stringify(titolo)}\ndescription: ${JSON.stringify(descr)}\ncanonical: ${url}\nsource: ${BASE}\n---\n\n${markdown(senzaCornice, url)}`;
  const dest = path.join(path.dirname(file), 'index.md');
  if (!fs.existsSync(dest) || fs.readFileSync(dest, 'utf8') !== md) { fs.writeFileSync(dest, md); scritte++; }

  if (!html.includes('type="text/markdown"')) {
    const dopo = html.match(/<link rel="canonical"[^>]*>/)?.[0] ?? html.match(/<meta name="description"[^>]*>/)?.[0];
    if (dopo) { html = html.replace(dopo, `${dopo}\n<link rel="alternate" type="text/markdown" href="index.md">`); fs.writeFileSync(file, html); }
  }
}

if (errori.length) { console.error(errori.join('\n')); console.error(`\n${errori.length} problemi.`); process.exit(1); }
console.log(soloControllo ? 'FAQ: tutte visibili nella pagina.' : `Markdown aggiornati: ${scritte}. FAQ: tutte visibili nella pagina.`);
