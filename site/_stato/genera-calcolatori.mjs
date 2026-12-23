#!/usr/bin/env node
/* SinistroPro · Generatore dei contenuti statici dei calcolatori (per motori di ricerca e assistenti AI).
   Uso (dalla radice del repo):  node site/_stato/genera-calcolatori.mjs
   Legge i calc.js di ogni strumento e riscrive, senza toccare il resto:
   - nelle pagine site/strumenti/<strumento>/index.html i blocchi tra <!-- gen:jsonld -->, <!-- gen:risposta --> e <!-- gen:corpo -->
     (JSON-LD, risposta rapida, come si calcola, esempi, tabelle, domande, dati) e la data «Controllato il …» delle fonti;
   - site/strumenti/<strumento>/dati.json;
   - le pagine statiche site/strumenti/calcolo-danno-biologico-micropermanenti/<N>-punti-<E>-anni/;
   - il blocco generato di site/sitemap.xml, di site/llms.txt e tutto site/llms-full.txt.
   Ogni numero arriva da calc.js: qui non c'è nessun importo scritto a mano.
   Istruzioni complete: site/_stato/AGGIORNA-CALCOLATORI.md */
import fs from 'node:fs';
import path from 'node:path';
import vm from 'node:vm';
import { fileURLToPath } from 'node:url';

// Data dell'ultimo controllo delle fonti ufficiali (AAAA-MM-GG). Si cambia quando si verifica o si aggiorna un valore.
const AGGIORNATO = '2026-12-22';

const SITE = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const BASE = 'https://sinistropro.it';
const STR = path.join(SITE, 'strumenti');
const avvisi = [];

// ---------- formati ----------
const MESI = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
const GIORNI = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
function fmt(x, d) {
  const neg = x < 0, s = Math.abs(Number(x) || 0).toFixed(d), p = s.split('.');
  p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  return (neg ? '−' : '') + p[0] + (d ? ',' + p[1] : '');
}
const eur = (x, d = 2) => fmt(x, d) + ' €';
const num = (x, d = 0) => fmt(x, d);
const dec = x => String(x).replace('.', ',');
const pct = x => dec(x) + '%';
// Articolo davanti a una percentuale: «l'1,6%», «il 2%», «lo 0,5%».
const art = x => { const d = dec(x); return (/^(1|8|11)(,|$)/.test(d) ? "l'" : /^0/.test(d) ? 'lo ' : 'il ') + d + '%'; };
const alT = x => art(x).replace(/^l'/, "all'").replace(/^lo /, 'allo ').replace(/^il /, 'al ');
const dataIt = iso => iso.slice(8, 10) + '/' + iso.slice(5, 7) + '/' + iso.slice(0, 4);
const dataLunga = iso => (+iso.slice(8, 10)) + ' ' + MESI[+iso.slice(5, 7) - 1] + ' ' + iso.slice(0, 4);
const giornoSett = iso => GIORNI[new Date(iso + 'T00:00:00Z').getUTCDay()];
const meseIt = ym => MESI[+ym.slice(5, 7) - 1] + ' ' + ym.slice(0, 4);
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const testo = h => String(h).replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/\s+/g, ' ').trim();
const url = slug => `${BASE}/strumenti/${slug}/`;
const qs = p => '?' + Object.entries(p).map(([k, v]) => k + '=' + encodeURIComponent(v).replace(/%2C/g, ',')).join('&');
function verifica(cond, msg) { if (!cond) throw new Error('Controllo fallito: ' + msg); }

// ---------- calc.js ----------
function carica(slug) {
  const ctx = { module: { exports: {} } };
  vm.runInNewContext(fs.readFileSync(path.join(STR, slug, 'calc.js'), 'utf8'), ctx);
  return ctx.module.exports;
}
const Micro = carica('calcolo-danno-biologico-micropermanenti');
const Tun = carica('calcolo-danno-biologico-tun');
const Int = carica('calcolo-interessi-legali-rivalutazione');
const Pre = carica('calcolo-prescrizione-sinistro');
const Cl = carica('calcolo-classe-di-merito');
const Ter = carica('calcolatore-termini-sinistro');
const plain = x => JSON.parse(JSON.stringify(x));

// ---------- pezzi HTML ----------
function tabella(t) {
  const head = '<thead><tr>' + t.head.map(h => `<th scope="col">${h}</th>`).join('') + '</tr></thead>';
  const body = '<tbody>' + t.rows.map(r => '<tr>' + r.map(c => `<td>${c}</td>`).join('') + '</tr>').join('') + '</tbody>';
  return `      <h3 id="${t.id}">${t.titolo}</h3>\n${t.prima ? '      ' + t.prima + '\n' : ''}      <div class="fs-table-wrap"><table class="sp-num${t.head.length > 6 ? ' sp-larga' : ''}"><caption>${t.caption}</caption>${head}${body}</table></div>\n${t.dopo ? '      ' + t.dopo + '\n' : ''}`;
}
function tabellaMd(t) {
  const c = x => testo(x).replace(/\|/g, '/');
  return `### ${testo(t.titolo)}\n\n${c(t.caption)}\n\n| ${t.head.map(c).join(' | ')} |\n|${t.head.map(() => '---').join('|')}|\n` + t.rows.map(r => `| ${r.map(c).join(' | ')} |`).join('\n') + '\n';
}
const PUB = { '@type': 'Organization', name: 'SinistroPro', url: BASE + '/' };
function faqHtml(faq) {
  return '      <div class="fs-faq">\n' + faq.map((f, i) => `        <details${i ? '' : ' open'}><summary>${esc(f.q)}</summary><p>${f.a}</p></details>`).join('\n') + '\n      </div>\n';
}

// ---------- definizioni degli strumenti ----------
const T = [];

// 1. Micropermanenti
{
  const V = Micro.VALORI, C = Micro.COEFF;
  const ETA = [20, 30, 40, 50, 60, 70, 80];
  const slugPag = (p, e) => `${p}-punt${p === 1 ? 'o' : 'i'}-${e}-anni`;
  const r2_40 = Micro.calcola({ punti: 2, eta: 40 });
  const r3_40 = Micro.calcola({ punti: 3, eta: 40 });
  const par = { g75: Micro.calcola({ g75: 1 }).dettaglioTemporanea.g75, g50: Micro.calcola({ g50: 1 }).dettaglioTemporanea.g50, g25: Micro.calcola({ g25: 1 }).dettaglioTemporanea.g25 };
  const fr = Micro.calcola({ eta: 35, punti: 0, g50: 20 });
  const es = [
    { titolo: 'Colpo di frusta senza danno permanente', in: { punti: 0, eta: 35, g100: 5, g50: 15, g25: 15 },
      t: r => `35 anni, nessun punto di permanente (manca l'accertamento strumentale), 5 giorni al 100%, 15 al 50% e 15 al 25%: ${num(r.giorniEquivalenti, 2)} giorni equivalenti × ${eur(V.giorno)}.`, ris: r => `Totale ${eur(r.totale)} (solo temporanea)` },
    { titolo: 'Colpo di frusta con 2 punti a 40 anni', in: { punti: 2, eta: 40, g100: 10, g75: 10, g50: 20 },
      t: r => `Permanente: ${eur(V.punto)} × ${dec(r.coefficiente)} × (1 − ${dec(+(r.riduzioneEta * 100).toFixed(1))}%) = ${eur(r.valorePunto)} a punto, × 2 punti = ${eur(r.permanente)}. Temporanea: 10 giorni al 100%, 10 al 75% e 20 al 50% = ${eur(r.temporanea)}.`, ris: r => `Totale ${eur(r.totale)}` },
    { titolo: '3 punti a 40 anni', in: { punti: 3, eta: 40, g100: 10, g50: 20, g25: 15 },
      t: r => `Permanente ${eur(r.permanente)} (${eur(r.valorePunto)} a punto). Temporanea: 10 giorni al 100%, 20 al 50% e 15 al 25% = ${eur(r.temporanea)}.`, ris: r => `Totale ${eur(r.totale)}` }
  ];
  const P = { punti: 'punti', eta: 'eta', g100: 'giorni_100', g75: 'giorni_75', g50: 'giorni_50', g25: 'giorni_25', personalizzazione: 'personalizzazione', spese: 'spese' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], v]));
  const tabPunti = { id: 'tabella', titolo: `Danno permanente per punti ed età (valori ${V.decorrenza.slice(-4)})`,
    caption: `Danno biologico permanente per lesioni lievi, art. 139 D.Lgs. 209/2005, con i valori del ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}. Aggiornato al ${dataIt(AGGIORNATO)}. Fonte del calcolo: SinistroPro.it.`,
    head: ['Punti', 'Coeff.', ...ETA.map(e => e + ' anni')],
    rows: [1, 2, 3, 4, 5, 6, 7, 8, 9].map(p => [p + (p === 1 ? ' punto' : ' punti'), dec(C[p]), ...ETA.map(e => `<a href="${slugPag(p, e)}/">${eur(Micro.calcola({ punti: p, eta: e }).permanente)}</a>`)]),
    dopo: '<p class="sp-nota-tab">Ogni importo apre la pagina con il calcolo passo per passo.</p>' };
  const tabGiorno = { id: 'temporanea', titolo: 'Quanto vale un giorno di invalidità temporanea',
    caption: `Danno biologico temporaneo per giorno, art. 139 c. 1 lett. b D.Lgs. 209/2005, ${V.decreto}, da ${V.decorrenza}. Aggiornato al ${dataIt(AGGIORNATO)}.`,
    head: ['Inabilità', 'Al giorno'], rows: [['totale (100%)', eur(V.giorno)], ['parziale al 75%', eur(par.g75)], ['parziale al 50%', eur(par.g50)], ['parziale al 25%', eur(par.g25)]] };
  const GG = [10, 15, 20, 30, 40, 60, 90];
  const tabFrusta = { id: 'colpo-di-frusta', titolo: 'Colpo di frusta: quanto valgono i giorni di invalidità temporanea',
    prima: '<p>Nel colpo di frusta spesso si risarcisce solo l\'invalidità temporanea, perché il danno permanente va accertato con un esame strumentale (art. 139, comma 2). Ecco quanto valgono i giorni, secondo la percentuale indicata dal medico legale:</p>',
    caption: `Danno biologico temporaneo per numero di giorni e percentuale di inabilità, ${V.giorno.toFixed(2).replace('.', ',')} € al giorno (${V.decreto}). Aggiornato al ${dataIt(AGGIORNATO)}.`,
    head: ['Giorni', 'al 100%', 'al 75%', 'al 50%', 'al 25%'],
    rows: GG.map(g => [g + ' giorni', ...['g100', 'g75', 'g50', 'g25'].map(k => eur(Micro.calcola({ [k]: g }).temporanea))]) };
  verifica(r3_40.permanente === 3024.66, 'esempio 3 punti 40 anni');
  T.push({
    slug: 'calcolo-danno-biologico-micropermanenti', nome: 'Danno biologico micropermanenti', modulo: Micro,
    app: 'Calcolo del danno biologico per micropermanenti e colpo di frusta',
    descrizione: `Calcolo gratuito del danno biologico per micropermanenti (1-9 punti) e colpo di frusta con i valori del ${V.decreto}: ${eur(V.punto)} il primo punto, ${eur(V.giorno)} al giorno. Permanente, temporanea e totale.`,
    agg: V.decreto.replace('MIMIT ', ''), fonteBreve: `${V.decreto}, ${V.gu}`,
    controlli: [eur(V.punto), eur(V.giorno)],
    risposta: `Nel ${V.decorrenza.slice(-4)} il primo punto di invalidità per lesioni lievi da incidente stradale vale <b>${eur(V.punto)}</b> e un giorno di invalidità temporanea totale <b>${eur(V.giorno)}</b> (${V.decreto}, ${V.gu}, in vigore da ${V.decorrenza}). Un colpo di frusta con 2 punti a 40 anni vale <b>${eur(r2_40.permanente)}</b> di danno permanente, a cui si aggiunge la temporanea.`,
    titoloCome: 'Come si calcola il danno da micropermanenti',
    introCome: `<p>Le lesioni di lieve entità da incidente stradale (fino a 9 punti di invalidità permanente) si risarciscono con i criteri fissi dell'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art139" rel="noopener">art. 139 del Codice delle assicurazioni private</a>. Gli importi si aggiornano ogni anno con l'indice ISTAT dei prezzi: dal mese di ${V.decorrenza} valgono quelli del <a href="https://www.mimit.gov.it/it/normativa/decreti-ministeriali/decreto-ministeriale-20-luglio-2026-danno-biologico-di-lieve-entita-aggiornamento-importi" rel="noopener">decreto del Ministro delle imprese e del made in Italy del 20 luglio 2026</a> (${V.gu}).</p>`,
    passi: [
      { nome: 'Valore del punto', testo: `${eur(V.punto)} (primo punto) × il coefficiente per il numero di punti fissato dal comma 6: ${[1, 2, 3, 4, 5, 6, 7, 8, 9].map(p => p + (p === 1 ? ' punto ' : ' punti ') + dec(C[p])).join('; ')}.` },
      { nome: 'Riduzione per età', testo: `il valore del punto scende dello 0,5% per ogni anno di età dopo i 10 anni (comma 1, lettera a): a 40 anni −${num(Micro.riduzioneEta(40) * 100)}%, a 60 anni −${num(Micro.riduzioneEta(60) * 100)}%.` },
      { nome: 'Danno permanente', testo: 'valore del punto ridotto per l\'età × numero di punti.' },
      { nome: 'Danno temporaneo', testo: `${eur(V.giorno)} per ogni giorno di inabilità totale; per i giorni di inabilità parziale si paga la percentuale riconosciuta (al 75% ${eur(par.g75)}, al 50% ${eur(par.g50)}, al 25% ${eur(par.g25)} al giorno).` },
      { nome: 'Personalizzazione', testo: 'fino al 20% in più su permanente e temporanea, se ricorrono le condizioni del comma 3. Le spese mediche documentate si sommano a parte.' }
    ],
    esempi: es.map(e => { const r = Micro.calcola(e.in); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [tabPunti, tabGiorno, tabFrusta],
    faq: [
      { q: `Quanto vale un punto di invalidità nel ${V.decorrenza.slice(-4)}?`, a: `Per le lesioni lievi da incidente stradale il primo punto vale ${eur(V.punto)} (${V.decreto}, in vigore da ${V.decorrenza}). Il valore cresce con i punti (coefficiente da 1 a ${dec(C[9])}) e si riduce dello 0,5% per ogni anno di età dopo i 10 anni. A 40 anni, per esempio, 3 punti valgono ${eur(r3_40.permanente)}.` },
      { q: 'Quanto vale un giorno di invalidità temporanea?', a: `${eur(V.giorno)} al giorno di inabilità totale (100%). Per i giorni di inabilità parziale si paga la percentuale: ${eur(par.g75)} al 75%, ${eur(par.g50)} al 50%, ${eur(par.g25)} al 25%.` },
      { q: 'Quanto si prende per un colpo di frusta?', a: `Dipende da cosa accerta il medico legale. Se il danno permanente non è provato da un esame strumentale (per esempio una risonanza), la legge riconosce solo l'invalidità temporanea (art. 139, comma 2). Esempio: 20 giorni al 50% valgono ${eur(fr.temporanea)}. Se c'è anche 1 punto di permanente, si aggiunge il valore del punto ridotto per l'età.` },
      { q: 'I giorni di prognosi del pronto soccorso sono i giorni di invalidità?', a: 'No. La prognosi del pronto soccorso è una previsione. I giorni di invalidità temporanea, e la loro percentuale, li stabilisce il medico legale dopo la guarigione: spesso sono in parte al 75%, al 50% o al 25%.' },
      { q: 'Quale età devo inserire?', a: 'L\'età del danneggiato alla data del sinistro, come fa la prassi di liquidazione. La riduzione per età è prevista dall\'art. 139, comma 1, lettera a): 0,5% per ogni anno a partire dall\'undicesimo.' },
      { q: 'Che cos\'è la personalizzazione fino al 20%?', a: 'Se la lesione incide in modo rilevante su aspetti specifici della vita del danneggiato, documentati, o causa una sofferenza di particolare intensità, il giudice può aumentare l\'importo fino al 20% (art. 139, comma 3). Il calcolatore lo applica a permanente e temporanea.' },
      { q: 'Il calcolatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e nessun dato viene inviato.' },
      { q: 'Posso mettere questo calcolatore sul sito della mia infortunistica?', a: 'Sì, gratis: copia il codice nella sezione «Mettilo sul tuo sito». Il calcolatore resta aggiornato ai nuovi decreti senza che tu debba fare nulla.' }
    ],
    parametri: [['punti', 'punti di invalidità permanente, da 0 a 9'], ['eta', 'età alla data del sinistro'], ['giorni_100', 'giorni di inabilità totale'], ['giorni_75', 'giorni al 75%'], ['giorni_50', 'giorni al 50%'], ['giorni_25', 'giorni al 25%'], ['personalizzazione', '0, 5, 10, 15 o 20 (%)'], ['spese', 'spese mediche in euro']],
    esempioUrl: { punti: 2, eta: 40, giorni_100: 10, giorni_50: 20 },
    fonti: [{ nome: 'art. 139 D.Lgs. 7 settembre 2005, n. 209 (Codice delle assicurazioni private)', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art139' },
      { nome: `${V.decreto}, ${V.gu}`, url: 'https://www.mimit.gov.it/images/stories/normativa/DM_microlesioni_2026_def_signed-nf.pdf' }],
    dati: {
      valori: { primo_punto_eur: V.punto, giorno_inabilita_totale_eur: V.giorno, decreto: V.decreto, gazzetta_ufficiale: V.gu, in_vigore_da: V.decorrenza },
      coefficienti_per_punti: Object.fromEntries([1, 2, 3, 4, 5, 6, 7, 8, 9].map(p => [p, C[p]])),
      riduzione_per_eta: '0,5% per ogni anno di età oltre i 10 (art. 139 c. 1 lett. a)',
      formula: 'permanente = primo_punto × coefficiente(punti) × (1 − 0,005 × max(0, età − 10)) × punti, arrotondato al centesimo; temporanea = giorno × (giorni_100 + 0,75 × giorni_75 + 0,5 × giorni_50 + 0,25 × giorni_25); personalizzazione fino al 20% (art. 139 c. 3)',
      temporanea_al_giorno_eur: { '100': V.giorno, '75': par.g75, '50': par.g50, '25': par.g25 },
      danno_permanente_eur: Object.fromEntries([1, 2, 3, 4, 5, 6, 7, 8, 9].map(p => [p, Object.fromEntries([...new Set([...ETA, 18, 25, 35, 45, 55, 65, 75])].sort((a, b) => a - b).map(e => [e, Micro.calcola({ punti: p, eta: e }).permanente]))]))
    },
    llms: `lesioni lievi da 0 a 9 punti e colpo di frusta (art. 139 CdA), ${V.decreto}: primo punto ${eur(V.punto)}, ${eur(V.giorno)} al giorno; 2 punti a 40 anni = ${eur(r2_40.permanente)} di permanente; anche da incorporare su altri siti`,
    pagine: { ETA, slugPag }
  });
}

// 2. TUN
// Griglia delle pagine statiche TUN = stessa griglia della tabella pubblicata nel calcolatore.
const PUNTI_TUN = [10, 15, 20, 25, 30, 40, 50, 60, 70, 80, 90, 100], ETA_TUN = [20, 30, 40, 50, 60, 70];
const slugTun = (p, e) => `${p}-punti-${e}-anni`;
{
  const V = Tun.VALORI;
  const PUNTI = PUNTI_TUN, ETA = ETA_TUN;
  const r10 = Tun.calcola({ punti: 10, eta: 40 }), r20 = Tun.calcola({ punti: 20, eta: 40 }), r25 = Tun.calcola({ punti: 25, eta: 40 });
  const P = { punti: 'punti', eta: 'eta', dataSinistro: 'data', g100: 'giorni_100', g75: 'giorni_75', g50: 'giorni_50', g25: 'giorni_25', morale: 'morale', personalizzazione: 'personalizzazione' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], v]));
  const es = [
    { titolo: '10 punti a 40 anni, solo danno biologico', in: { punti: 10, eta: 40, dataSinistro: '2026-01-15', morale: 'no' },
      t: r => `Tabella 1: ${eur(r.valorePunto)} × 10 punti × ${dec(r.demoltiplicatore)} (demoltiplicatore a 40 anni) = ${eur(r.biologico, 0)}, arrotondato all'euro come nelle tabelle ufficiali.`, ris: r => `Danno biologico permanente ${eur(r.biologico, 0)}` },
    { titolo: '20 punti a 40 anni, morale medio e 90 giorni di temporanea', in: { punti: 20, eta: 40, dataSinistro: '2026-01-15', g100: 30, g75: 30, g50: 30, morale: 'med' },
      t: r => `Biologico ${eur(r.biologico, 0)} + danno morale medio ${eur(r.morale.med, 0)} (tabella 2.B, +${pct(r.percentualeMorale.med)}). Temporanea: 30 giorni al 100%, 30 al 75% e 30 al 50% = ${eur(r.temporanea)}, più il 45% di danno morale (${eur(r.moraleTemporanea)}).`, ris: r => `Totale ${eur(r.totale)}` },
    { titolo: '50 punti a 60 anni, morale massimo', in: { punti: 50, eta: 60, dataSinistro: '2026-01-15', morale: 'max' },
      t: r => `Biologico ${eur(r.biologico, 0)} (demoltiplicatore ${dec(r.demoltiplicatore)}) + danno morale massimo ${eur(r.morale.max, 0)} (tabella 2.C, +${pct(r.percentualeMorale.max)}).`, ris: r => `Totale ${eur(r.totale)}` }
  ];
  T.push({
    slug: 'calcolo-danno-biologico-tun', nome: 'Danno biologico con la TUN', modulo: Tun,
    app: 'Calcolo del danno biologico con la Tabella Unica Nazionale (TUN)',
    descrizione: `Calcolo gratuito del danno biologico e morale per lesioni da 10 a 100 punti con la Tabella Unica Nazionale (DPR 12/2025) e gli importi del ${V.decreto}, in vigore da ${V.decorrenza}.`,
    agg: V.decreto.replace('MIMIT ', ''), fonteBreve: `${V.dpr}; ${V.decreto}, ${V.gu}`,
    controlli: [],
    risposta: `Per le lesioni da 10 a 100 punti si usa la Tabella Unica Nazionale (${V.dpr}) con gli importi del ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}. Esempio: 10 punti a 40 anni valgono <b>${eur(r10.biologico, 0)}</b> di solo danno biologico e <b>${eur(r10.tabella.med, 0)}</b> con danno morale medio; 20 punti a 40 anni <b>${eur(r20.biologico, 0)}</b> e <b>${eur(r20.tabella.med, 0)}</b>.`,
    titoloCome: 'Come si calcola il danno con la Tabella Unica Nazionale',
    introCome: `<p>Per le lesioni di non lieve entità (da 10 a 100 punti) l'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art138" rel="noopener">art. 138 del Codice delle assicurazioni private</a> prevede una tabella unica per tutta Italia. È arrivata con il <a href="https://www.gazzettaufficiale.it/eli/id/2025/02/18/25G00019/sg" rel="noopener">${V.dpr}</a> (GU n. 40 del 18/02/2025, S.O. n. 4), in vigore dal ${dataLunga(V.inVigoreDal)}, e vale per i sinistri successivi. Gli importi sono stati aggiornati dal <a href="https://www.mimit.gov.it/it/normativa/decreti-ministeriali/decreto-ministeriale-28-settembre-2026-danno-non-patrimoniale-per-lesioni-di-non-lieve-entita-aggiornamento-importi" rel="noopener">${V.decreto}</a> (${V.gu}), con decorrenza da ${V.decorrenza}. Il calcolatore riporta gli importi ufficiali delle tabelle dell'Allegato II così come pubblicate dal MIMIT: prima della pubblicazione li abbiamo confrontati con tutte le 36.400 caselle del PDF.</p>`,
    passi: [
      { nome: 'Valore del punto', testo: `cresce con i punti (tavola 1.A del DPR, a partire dal primo punto di ${eur(Micro.VALORI.punto)}): a 10 punti vale ${eur(Tun.A[0])}, a 50 punti ${eur(Tun.A[40])}, a 100 punti ${eur(Tun.A[90])}.` },
      { nome: 'Età', testo: `si moltiplica valore del punto × punti × un demoltiplicatore che scende con l'età (tavola 1.B: ${dec(Tun.D[0])} a un anno, ${dec(Tun.D[39])} a 40 anni, ${dec(Tun.D[99])} a 100 anni), calcolato sulle tavole di mortalità ISTAT 2024 e sul tasso legale dell'1,6%. Il risultato si arrotonda all'euro: è il valore della tabella 1 (solo danno biologico).` },
      { nome: 'Danno morale', testo: `le tabelle 2.A, 2.B e 2.C aggiungono una quota per il danno morale, minima, media o massima, che cresce con i punti (a 10 punti dal ${pct(Tun.calcola({ punti: 10, eta: 40 }).percentualeMorale.min)} al ${pct(Tun.calcola({ punti: 10, eta: 40 }).percentualeMorale.max)}; a 100 punti dal ${pct(Tun.calcola({ punti: 100, eta: 40 }).percentualeMorale.min)} al ${pct(Tun.calcola({ punti: 100, eta: 40 }).percentualeMorale.max)}).` },
      { nome: 'Danno temporaneo', testo: `${eur(V.giorno)} per ogni giorno di inabilità totale e la percentuale per i giorni di inabilità parziale (art. 3 del DPR), più un danno morale tra il 30% e il 60%.` },
      { nome: 'Personalizzazione', testo: 'fino al 30% in più se la menomazione incide in modo rilevante su aspetti specifici della vita del danneggiato (art. 138, comma 3).' }
    ],
    esempi: es.map(e => { const r = Tun.calcola(e.in); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [
      { id: 'tabella', titolo: 'TUN 2026: solo danno biologico per punti ed età',
        caption: `Tabella Unica Nazionale, Allegato II tabella 1 (solo danno biologico), importi del ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}. Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Punti', ...ETA.map(e => e + ' anni')], rows: PUNTI.map(p => [p + ' punti', ...ETA.map(e => `<a href="${slugTun(p, e)}/">${eur(Tun.biologico(p, e), 0)}</a>`)]) },
      { id: 'tabella-morale', titolo: 'TUN 2026 a 40 anni: con il danno morale minimo, medio e massimo',
        caption: `Tabella Unica Nazionale, Allegato II tabelle 1, 2.A, 2.B e 2.C, età 40 anni, ${V.decreto}. Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Punti', 'Solo biologico', 'Morale minimo', 'Morale medio', 'Morale massimo'],
        rows: PUNTI.map(p => { const r = Tun.calcola({ punti: p, eta: 40 }); return [`<a href="${slugTun(p, 40)}/">${p} punti</a>`, eur(r.tabella.bio, 0), eur(r.tabella.min, 0), eur(r.tabella.med, 0), eur(r.tabella.max, 0)]; }) }
    ],
    faq: [
      { q: 'Che cos\'è la Tabella Unica Nazionale (TUN)?', a: `È la tabella di legge per risarcire le lesioni gravi (da 10 a 100 punti di invalidità) da incidente stradale e da responsabilità sanitaria. È stata adottata con il ${V.dpr} (art. 138 del Codice delle assicurazioni) e i suoi importi si aggiornano ogni anno: quelli in vigore da ${V.decorrenza} sono del ${V.decreto}.` },
      { q: 'A quali sinistri si applica?', a: `Ai sinistri avvenuti dopo l'entrata in vigore del DPR 12/2025, cioè dopo il ${dataLunga(V.inVigoreDal)} (art. 5). Per i sinistri precedenti la liquidazione segue le tabelle usate dai tribunali, di regola quelle di Milano: questo calcolatore non le usa.` },
      { q: 'Quanto vale un punto di invalidità sopra i 9 punti?', a: `Dipende da punti ed età. Con la TUN ${V.decorrenza.slice(-4)}, 25 punti a 40 anni valgono ${eur(r25.biologico, 0)} di solo danno biologico; con l'aumento medio per danno morale si arriva a ${eur(r25.tabella.med, 0)}.` },
      { q: 'Come si sceglie tra danno morale minimo, medio e massimo?', a: 'La TUN riporta tre tabelle con il danno morale (aumento minimo, medio e massimo). La scelta dipende dalla sofferenza accertata nel caso concreto, valutata dal liquidatore o dal giudice. Il calcolatore mostra tutte e tre.' },
      { q: 'Come si calcola l\'invalidità temporanea nelle lesioni gravi?', a: `Come per le lesioni lievi: ${eur(V.giorno)} per ogni giorno di inabilità totale e la percentuale per i giorni di inabilità parziale (art. 3 del DPR 12/2025). Il danno morale sulla temporanea è tra il 30% e il 60%.` },
      { q: 'Che cos\'è la personalizzazione fino al 30%?', a: 'Se la menomazione incide in modo rilevante su aspetti specifici della vita del danneggiato, documentati e accertati, il giudice può aumentare l\'importo della tabella fino al 30% (art. 138, comma 3).' },
      { q: 'Il calcolatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e nessun dato viene inviato.' }
    ],
    parametri: [['punti', 'punti di invalidità, da 10 a 100'], ['eta', 'età, da 1 a 100'], ['data', 'data del sinistro AAAA-MM-GG (la TUN vale dopo il 05/03/2025)'], ['giorni_100', 'giorni di inabilità totale'], ['giorni_75', 'giorni al 75%'], ['giorni_50', 'giorni al 50%'], ['giorni_25', 'giorni al 25%'], ['morale', 'no, min, med o max'], ['personalizzazione', '0-30 (%) a passi di 5']],
    esempioUrl: { punti: 20, eta: 40, morale: 'med' },
    fonti: [{ nome: 'art. 138 D.Lgs. 7 settembre 2005, n. 209', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art138' },
      { nome: `${V.dpr} (GU n. 40 del 18/02/2025, S.O. n. 4)`, url: 'https://www.gazzettaufficiale.it/eli/id/2025/02/18/25G00019/sg' },
      { nome: `${V.decreto}, ${V.gu}`, url: 'https://www.mimit.gov.it/images/stories/normativa/DM_macrolesioni_2026_def_signed-nf.pdf' }],
    dati: {
      valori: { decreto: V.decreto, gazzetta_ufficiale: V.gu, in_vigore_da: V.decorrenza, dpr: V.dpr, si_applica_ai_sinistri_dopo_il: V.inVigoreDal, giorno_inabilita_totale_eur: V.giorno },
      formula: 'biologico = round(valore_punto[punti] × punti × demoltiplicatore[età]) (tabella 1); con danno morale = biologico + round(incremento_morale[livello][punti] × punti × demoltiplicatore[età]) (tabelle 2.A, 2.B, 2.C). In 6 celle la tabella ufficiale è più bassa di 1 € (eccezioni_arrotondamento).',
      valore_punto_eur: Object.fromEntries(Tun.A.map((a, i) => [i + 10, a])),
      demoltiplicatore_per_eta: Object.fromEntries(Tun.D.map((d, i) => [i + 1, d])),
      incremento_morale_punto_eur: { minimo: Object.fromEntries(Tun.B.min.map((b, i) => [i + 10, b])), medio: Object.fromEntries(Tun.B.med.map((b, i) => [i + 10, b])), massimo: Object.fromEntries(Tun.B.max.map((b, i) => [i + 10, b])) },
      eccezioni_arrotondamento: { tabella_1: { '50 punti, 1 anno': -1, '44 punti, 63 anni': -1, '44 punti, 90 anni': -1 }, tabella_2C: { '25 punti, 1 anno': -1, '85 punti, 1 anno': -1, '90 punti, 1 anno': -1 } },
      tabella_compatta_eur: Object.fromEntries(PUNTI.map(p => [p, Object.fromEntries(ETA.map(e => { const r = Tun.calcola({ punti: p, eta: e }); return [e, r.tabella]; }))]))
    },
    pagine: { PUNTI, ETA },
    llms: `lesioni da 10 a 100 punti con la Tabella Unica Nazionale (DPR 12/2025), importi ufficiali del ${V.decreto} in vigore da ${V.decorrenza}, danno morale minimo, medio e massimo; 10 punti a 40 anni = ${eur(r10.biologico, 0)} (solo biologico)`
  });
}

// 3. Interessi legali e rivalutazione
{
  const TS = Int.TASSI, ultimo = TS[TS.length - 1], penultimo = TS[TS.length - 2];
  const annoMax = +Int.ULTIMO.slice(0, 4), annoAgg = +AGGIORNATO.slice(0, 4);
  const foiUltimo = Int.indice(Int.ultimoIndice);
  const prossimo = annoMax + 1;
  const P = { capitale: 'importo', dal: 'dal', al: 'al', modo: 'modo' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], v]));
  const fineIdx = Int.ultimoIndice + '-' + String(new Date(Date.UTC(+Int.ultimoIndice.slice(0, 4), +Int.ultimoIndice.slice(5, 7), 0)).getUTCDate());
  const es = [
    { titolo: 'Risarcimento di 10.000 € con rivalutazione e interessi', in: { capitale: 10000, dal: '2023-06-15', al: fineIdx, modo: 'entrambi' },
      t: r => `Dal ${dataIt('2023-06-15')} al ${dataIt(fineIdx)}: rivalutazione ISTAT con coefficiente ${num(r.coefficiente, 3)} = ${eur(r.rivalutazione)}; interessi legali anno per anno sul capitale rivalutato (${r.righe.map(x => x.anno + ' ' + alT(x.tasso)).join(', ')}) = ${eur(r.interessi)}.`, ris: r => `Totale ${eur(r.totale)}` },
    { titolo: `Interessi legali su 5.000 € per tutto il ${annoMax - 1}`, in: { capitale: 5000, dal: `${annoMax - 2}-12-31`, al: `${annoMax - 1}-12-31`, modo: 'interessi' },
      t: r => `${r.righe[0].giorni} giorni ${alT(r.righe[0].tasso)} (${r.righe[0].decreto}): 5.000 € × ${pct(r.righe[0].tasso)} × ${r.righe[0].giorni} / 365.`, ris: r => `Interessi ${eur(r.interessi)}` },
    { titolo: 'Solo rivalutazione di 20.000 € da gennaio 2015', in: { capitale: 20000, dal: '2015-01-15', al: fineIdx, modo: 'rivalutazione' },
      t: r => `Coefficiente ISTAT FOI da ${meseIt(r.meseIniziale)} a ${meseIt(r.meseFinale)}: ${num(r.coefficiente, 3)} (con i raccordi tra le basi 2010, 2015 e 2025).`, ris: r => `Capitale rivalutato ${eur(r.capitaleRivalutato)}` }
  ];
  const anni = []; for (let y = annoMax; y >= +Int.PRIMO.slice(0, 4); y--) anni.push(y);
  verifica(ultimo.dal === annoMax, 'ultimo tasso = anno finale');
  T.push({
    slug: 'calcolo-interessi-legali-rivalutazione', nome: 'Interessi legali e rivalutazione', modulo: Int,
    app: 'Calcolo interessi legali e rivalutazione monetaria ISTAT',
    descrizione: `Calcolo gratuito degli interessi legali (tasso ${annoMax}: ${pct(ultimo.tasso)}) e della rivalutazione monetaria con l'indice ISTAT FOI senza tabacchi, anno per anno, su un risarcimento o qualsiasi somma.`,
    agg: `Tasso ${annoMax}: ${pct(ultimo.tasso)} · Indice ISTAT di ${meseIt(Int.ultimoIndice)}`, fonteBreve: `${ultimo.dm} (${ultimo.gu}); indice ISTAT FOI di ${meseIt(Int.ultimoIndice)}`,
    controlli: [pct(ultimo.tasso), meseIt(Int.ultimoIndice)],
    risposta: `Il tasso degli interessi legali nel ${annoMax} è <b>${pct(ultimo.tasso)}</b> annuo (${ultimo.dm}, ${ultimo.gu}); nel ${penultimo.dal} era ${art(penultimo.tasso)}. ${annoAgg >= annoMax && !TS.some(t => t.dal === prossimo) ? `Il tasso ${prossimo} lo fissa il decreto del Ministero dell'economia entro il 15 dicembre ${annoMax}. ` : ''}L'ultimo indice ISTAT FOI senza tabacchi pubblicato è di ${meseIt(Int.ultimoIndice)}: <b>${dec(foiUltimo.valore)}</b> (base ${foiUltimo.base.slice(1)}=100).`,
    titoloCome: 'Come si calcolano interessi legali e rivalutazione',
    introCome: `<p>Il tasso legale è fissato dall'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art1284" rel="noopener">art. 1284 del codice civile</a> e aggiornato ogni anno con decreto del Ministero dell'economia, pubblicato in Gazzetta Ufficiale entro il 15 dicembre dell'anno prima. Se il decreto non arriva, il tasso resta uguale. La rivalutazione usa l'indice ISTAT dei prezzi al consumo per le famiglie di operai e impiegati al netto dei tabacchi (FOI), come indica la <a href="https://www.istat.it/wp-content/uploads/2026/01/NM_variazioni_coefficienti_2026.pdf" rel="noopener">nota ISTAT sulle rivalutazioni monetarie</a>. Esempio ISTAT: da gennaio 2009 (${dec(Int.indice('2009-01').valore)}) a gennaio 2026 (${dec(Int.indice('2026-01').valore)}) il coefficiente è ${num(Int.coefficiente('2009-01', '2026-01'), 3)}.</p>`,
    passi: [
      { nome: 'Dividi il periodo per anno solare', testo: 'il tasso cambia il 1° gennaio. Si contano i giorni di calendario: il giorno iniziale no, quello finale sì.' },
      { nome: 'Interessi di ogni anno', testo: 'capitale × tasso legale di quell\'anno × giorni / 365.' },
      { nome: 'Coefficiente di rivalutazione', testo: `indice FOI del mese finale / indice del mese iniziale; se in mezzo c'è un cambio di base si moltiplica per i coefficienti di raccordo (${dec(Int.RACCORDO.b1995)} dalla base 1995 alla 2010, ${dec(Int.RACCORDO.b2010)} dalla 2010 alla 2015, ${dec(Int.RACCORDO.b2015)} dalla 2015 alla 2025) e si arrotonda a 3 decimali. Capitale rivalutato = capitale × coefficiente.` },
      { nome: 'Su un risarcimento del danno', testo: 'gli interessi non si calcolano sulla somma rivalutata alla fine, ma sul capitale rivalutato anno per anno (Cassazione, Sezioni Unite, n. 1712/1995): per ogni anno il capitale è rivalutato fino al mese di fine periodo.' },
      { nome: 'Totale', testo: `capitale rivalutato + somma degli interessi. Se il mese finale non ha ancora l'indice, si usa l'ultimo pubblicato (${meseIt(Int.ultimoIndice)}).` }
    ],
    esempi: es.map(e => { const r = Int.calcola(e.in); verifica(!r.errore, 'esempio interessi ' + e.titolo); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [
      { id: 'tassi', titolo: `Tasso degli interessi legali anno per anno (${anni[anni.length - 1]}-${annoMax})`,
        caption: `Tasso legale annuo, art. 1284 c.c., decreti del Ministero dell'economia e delle finanze pubblicati in Gazzetta Ufficiale (elenco nelle note all'art. 1284 su Normattiva). Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Anno', 'Tasso', 'Decreto'], rows: anni.map(y => { const t = Int.tasso(y); return [String(y), pct(t.tasso), `${t.dm}, ${t.gu}`]; }) },
      { id: 'rivalutazione', titolo: `Coefficienti di rivalutazione ISTAT fino a ${meseIt(Int.ultimoIndice)}`,
        caption: `Coefficiente per rivalutare una somma da gennaio dell'anno indicato a ${meseIt(Int.ultimoIndice)}: indice ISTAT FOI senza tabacchi, basi 1995, 2010, 2015 e 2025 con i coefficienti di raccordo ISTAT, 3 decimali. Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Da', 'Indice (base)', 'Coefficiente', '1.000 € diventano'],
        rows: anni.filter(y => y <= +Int.ultimoIndice.slice(0, 4)).map(y => { const m = y + '-01', i = Int.indice(m), c = Int.coefficiente(m, Int.ultimoIndice); return [meseIt(m), `${dec(i.valore)} (${i.base.slice(1)})`, num(c, 3), eur(1000 * c)]; }) }
    ],
    faq: [
      { q: `Qual è il tasso degli interessi legali nel ${annoMax}?`, a: `${art(ultimo.tasso).replace(/^./, c => c.toUpperCase())} annuo, dal 1° gennaio ${annoMax} (${ultimo.dm}, ${ultimo.gu}). ${[1, 2, 3].map(k => (k === 1 ? `Nel ${annoMax - k} era ` : `nel ${annoMax - k} `) + art(Int.tasso(annoMax - k).tasso)).join(', ')}.` },
      ...(TS.some(t => t.dal === prossimo) ? [] : [{ q: `E il tasso del ${prossimo}?`, a: `Il decreto esce entro il 15 dicembre ${annoMax} (art. 1284 c.c.). Appena è in Gazzetta Ufficiale lo inseriamo nel calcolatore; fino ad allora il calcolo si ferma al ${dataIt(Int.ULTIMO)}.` }]),
      { q: 'Come si calcolano interessi e rivalutazione su un risarcimento del danno?', a: 'Il risarcimento è un debito di valore: si rivaluta con l\'indice ISTAT dei prezzi (FOI senza tabacchi) dalla data del danno, e gli interessi legali si calcolano non sulla somma già rivalutata alla fine, ma sul capitale rivalutato via via, anno per anno (Cassazione, Sezioni Unite, sentenza n. 1712 del 1995). Il calcolatore, per ogni anno solare, rivaluta il capitale fino alla fine di quell\'anno e calcola gli interessi su quell\'importo.' },
      { q: 'Quale indice ISTAT si usa per la rivalutazione?', a: `L'indice dei prezzi al consumo per le famiglie di operai e impiegati (FOI) al netto dei tabacchi, quello usato per le rivalutazioni monetarie. Dal gennaio 2026 ha base 2025=100; tra basi diverse si usano i coefficienti di raccordo ISTAT (${dec(Int.RACCORDO.b1995)}, ${dec(Int.RACCORDO.b2010)} e ${dec(Int.RACCORDO.b2015)}). L'ultimo indice pubblicato è quello di ${meseIt(Int.ultimoIndice)}: ${dec(foiUltimo.valore)}.` },
      { q: 'Come si contano i giorni?', a: 'Giorni di calendario: non si conta il giorno iniziale e si conta quello finale. Gli interessi di ogni anno sono capitale × tasso × giorni / 365.' },
      { q: 'Il calcolatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e nessun dato viene inviato.' }
    ],
    parametri: [['importo', 'somma in euro'], ['dal', 'data iniziale AAAA-MM-GG (dal 1999-01-01)'], ['al', `data finale AAAA-MM-GG (fino al ${Int.ULTIMO})`], ['modo', 'entrambi, interessi o rivalutazione']],
    esempioUrl: { importo: 10000, dal: '2023-06-15', al: fineIdx, modo: 'entrambi' },
    fonti: [{ nome: 'art. 1284 c.c. e decreti del Ministero dell\'economia (note su Normattiva)', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art1284' },
      { nome: 'ISTAT, indice FOI senza tabacchi (banca dati esploradati.istat.it)', url: 'https://esploradati.istat.it/' },
      { nome: 'ISTAT, indice dei prezzi per le rivalutazioni monetarie (coefficienti di raccordo)', url: 'https://www.istat.it/notizia/indice-dei-prezzi-per-le-rivalutazioni-monetarie/' }],
    dati: {
      tassi_legali: TS.map(t => ({ dal_anno: t.dal, tasso_percento: t.tasso, decreto: t.dm, gazzetta_ufficiale: t.gu })),
      tasso_per_anno: Object.fromEntries(anni.slice().reverse().map(y => [y, Int.tasso(y).tasso])),
      calcolo_fino_al: Int.ULTIMO,
      indice_foi_senza_tabacchi: { ultimo_mese: Int.ultimoIndice, ultimo_valore: foiUltimo.valore, coefficienti_di_raccordo: { 'base 1995 → 2010': Int.RACCORDO.b1995, 'base 2010 → 2015': Int.RACCORDO.b2010, 'base 2015 → 2025': Int.RACCORDO.b2015 },
        serie: Object.fromEntries(Object.entries(plain(Int.FOI)).map(([b, s]) => [b.replace('b', 'base_'), { primo_mese: s.dal, valori_mensili: s.v }])) },
      coefficienti_da_gennaio: Object.fromEntries(anni.slice().reverse().map(y => [y + '-01', Int.coefficiente(y + '-01', Int.ultimoIndice)])),
      metodo: 'Interessi = capitale × tasso × giorni / 365 per ogni anno solare (giorno iniziale escluso, finale incluso). Rivalutazione = capitale × coefficiente FOI a 3 decimali. Su un risarcimento: interessi sul capitale rivalutato anno per anno (Cass. SU 1712/1995).'
    },
    llms: `tassi legali dei decreti MEF dal 1999 (${pct(ultimo.tasso)} nel ${annoMax}), rivalutazione con indice ISTAT FOI senza tabacchi (ultimo indice: ${meseIt(Int.ultimoIndice)}, ${dec(foiUltimo.valore)}), interessi sul capitale rivalutato anno per anno, CSV`
  });
}

// 4. Prescrizione
{
  const TI = Pre.TIPI, RE = Pre.REATI;
  const FATTO = '2026-06-15';
  const P = { tipo: 'tipo', dataFatto: 'data', reato: 'reato', interruzioni: 'interruzioni' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], Array.isArray(v) ? v.join(',') : v]));
  const lung = iso => `${giornoSett(iso)} ${dataLunga(iso)}`;
  const es = [
    { titolo: 'Incidente stradale: la scadenza cade in un giorno festivo', in: { tipo: 'rc-auto', dataFatto: '2025-01-06', reato: 'nessuno' },
      t: r => `Sinistro del ${dataIt('2025-01-06')}: 2 anni portano al ${dataIt(r.passi[0].scadenza.slice(0, 4) + '-01-06')}, ${r.proroghe.map(x => x.slice(11)).join(', ')}, quindi il termine slitta al primo giorno non festivo (art. 2963 c.c.).`, ris: r => `Si prescrive ${lung(r.scadenza)}` },
    { titolo: 'Incidente stradale con una richiesta scritta di risarcimento', in: { tipo: 'rc-auto', dataFatto: '2026-03-10', reato: 'nessuno', interruzioni: ['2027-02-01'] },
      t: r => `Sinistro del ${dataIt('2026-03-10')} (scadenza iniziale ${dataIt(r.passi[0].scadenza)}). La raccomandata ricevuta dalla compagnia il ${dataIt('2027-02-01')} interrompe la prescrizione: da quel giorno ricominciano 2 anni interi (artt. 2943 e 2945 c.c.).`, ris: r => `Si prescrive ${lung(r.scadenza)}` },
    { titolo: 'Incidente con lesioni personali colpose', in: { tipo: 'rc-auto', dataFatto: FATTO, reato: 'lesioni' },
      t: r => `Il fatto è anche reato (art. 590 c.p.): vale il termine del reato, ${r.anni} anni, perché più lungo dei 2 anni civili (art. 2947, comma 3, c.c.).`, ris: r => `Si prescrive ${lung(r.scadenza)}` }
  ];
  const casi = [
    ['Risarcimento per un incidente stradale (RC auto)', 'rc-auto', 'nessuno', 'dal sinistro'],
    ['Incidente stradale con lesioni personali colpose (art. 590 c.p.)', 'rc-auto', 'lesioni', 'dal sinistro'],
    ['Incidente con lesioni stradali gravi o gravissime (art. 590-bis c.p.)', 'rc-auto', 'lesioni-stradali', 'dal sinistro'],
    ['Omicidio stradale (art. 589-bis c.p.)', 'rc-auto', 'omicidio-stradale', 'dal sinistro'],
    ['Risarcimento per altri fatti illeciti (RC generale, buca stradale, danni da terzi)', 'illecito', 'nessuno', 'dal fatto'],
    ['Indennizzo dalla propria polizza danni (furto, incendio, casa, infortuni, kasko)', 'polizza', 'nessuno', 'dal fatto'],
    ['Polizza vita', 'vita', 'nessuno', 'dal fatto']
  ];
  const rows = casi.map(([nome, tipo, reato, da]) => {
    const r = Pre.calcola({ tipo, dataFatto: FATTO, reato });
    const norma = reato === 'nessuno' ? TI[tipo].norma : 'art. 2947, comma 3, c.c.; ' + RE[reato].norma;
    return [nome, r.anni + ' anni', da, norma, dataIt(r.scadenza) + (r.proroghe.length ? ' (proroga: ' + r.proroghe.map(x => x.slice(11)).join(', ') + ')' : '')];
  });
  rows.push(['Assicurato verso la propria compagnia RC', '2 anni', 'dalla richiesta del terzo', 'art. 2952, comma 3, c.c.', '—']);
  const ex0 = Pre.calcola(es[0].in);
  verifica(ex0.proroghe.length > 0, 'esempio prescrizione con proroga');
  T.push({
    slug: 'calcolo-prescrizione-sinistro', nome: 'Prescrizione del sinistro', modulo: Pre,
    app: 'Calcolo della prescrizione del sinistro',
    descrizione: `Calcolo gratuito della prescrizione del diritto al risarcimento: ${TI['rc-auto'].anni} anni per l'incidente stradale, ${TI.illecito.anni} per gli altri illeciti, termine del reato se più lungo, interruzioni e proroghe per i giorni festivi.`,
    agg: 'Codice civile vigente · festività ' + AGGIORNATO.slice(0, 4), fonteBreve: 'codice civile, artt. 2943-2963, testo vigente su Normattiva',
    controlli: [],
    risposta: `Il diritto al risarcimento per un incidente stradale si prescrive in <b>${TI['rc-auto'].anni} anni</b> dal giorno del sinistro (${TI['rc-auto'].norma}); per gli altri fatti illeciti in <b>${TI.illecito.anni} anni</b> (${TI.illecito.norma}). Se il fatto è anche reato vale il termine del reato, se più lungo: ${RE.lesioni.anni} anni per le lesioni colpose. Ogni richiesta scritta ricevuta dal debitore fa ripartire il termine da capo, e se l'ultimo giorno è festivo slitta al primo giorno non festivo (art. 2963 c.c.).`,
    titoloCome: 'Come si calcola la prescrizione di un sinistro',
    introCome: `<p>La prescrizione si interrompe con ogni atto che costituisce in mora il debitore (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2943" rel="noopener">art. 2943 c.c.</a>) e con il riconoscimento del diritto (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2944" rel="noopener">art. 2944</a>); da quel momento inizia un nuovo periodo (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2945" rel="noopener">art. 2945</a>). I termini si contano secondo il calendario comune, senza il giorno iniziale, e se l'ultimo giorno è festivo slittano al giorno seguente non festivo (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2963" rel="noopener">art. 2963</a>).</p>`,
    passi: [
      { nome: 'Scegli il termine', testo: `${TI['rc-auto'].anni} anni per i danni da circolazione dei veicoli (${TI['rc-auto'].norma}), ${TI.illecito.anni} anni per gli altri fatti illeciti (${TI.illecito.norma}), ${TI.polizza.anni} anni per l'indennizzo dalla propria polizza e ${TI.vita.anni} per la polizza vita (${TI.vita.norma}).` },
      { nome: 'Se il fatto è reato', testo: `per RC auto e altri illeciti vale il termine del reato se è più lungo (art. 2947, comma 3, c.c.): ${RE.lesioni.anni} anni per le lesioni colpose e per le lesioni stradali gravi o gravissime, ${RE['omicidio-stradale'].anni} per l'omicidio stradale (art. 157 c.p., forma base).` },
      { nome: 'Conta gli anni dal fatto', testo: 'la scadenza è lo stesso giorno e mese dell\'anno finale; il giorno del fatto non si conta. Se quel giorno non esiste (29 febbraio) si usa l\'ultimo giorno del mese.' },
      { nome: 'Proroga per i festivi', testo: 'se la scadenza cade di domenica o in una festività nazionale (compreso il 4 ottobre dal 2026) slitta al primo giorno non festivo (art. 2963 c.c.).' },
      { nome: 'Interruzioni', testo: 'ogni richiesta scritta ricevuta dal debitore (raccomandata, PEC) o riconoscimento del diritto fa ripartire un nuovo periodo intero da quella data (artt. 2943-2945 c.c.). Un atto arrivato dopo la scadenza non interrompe nulla.' }
    ],
    esempi: es.map(e => { const r = Pre.calcola(e.in); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [{ id: 'termini', titolo: 'I termini di prescrizione dei sinistri',
      caption: `Termini di prescrizione del diritto al risarcimento o all'indennizzo, codice civile artt. 2947, 2952 e 2963, codice penale art. 157 (forma base del reato, senza aggravanti né atti del processo penale). Esempio calcolato per un fatto del ${dataIt(FATTO)}. Aggiornato al ${dataIt(AGGIORNATO)}.`,
      head: ['Caso', 'Termine', 'Da quando', 'Norma', `Fatto del ${dataIt(FATTO)}: scade il`], rows }],
    faq: [
      { q: 'In quanto tempo si prescrive un sinistro stradale?', a: `In ${TI['rc-auto'].anni} anni dal giorno del sinistro per i danni da circolazione dei veicoli (${TI['rc-auto'].norma}). Se il fatto è anche reato, per esempio con lesioni personali, vale il termine più lungo del reato (comma 3).` },
      { q: 'E per gli altri danni, come una caduta per una buca?', a: `In ${TI.illecito.anni} anni dal giorno del fatto (${TI.illecito.norma}), sempre che il fatto non sia anche un reato con prescrizione più lunga.` },
      { q: 'Entro quando chiedo l\'indennizzo alla mia assicurazione (furto, incendio, casa, infortuni)?', a: `In ${TI.polizza.anni} anni dal fatto su cui si fonda il diritto (${TI.polizza.norma}); per le polizze vita in ${TI.vita.anni} anni. Nell'assicurazione di responsabilità civile i 2 anni dell'assicurato verso la propria compagnia partono da quando il terzo gli ha chiesto il risarcimento (comma 3).` },
      { q: 'Come si interrompe la prescrizione?', a: 'Con un atto scritto che mette in mora il debitore, per esempio una raccomandata o una PEC di richiesta di risarcimento (art. 2943 c.c.), oppure con il riconoscimento del diritto da parte della compagnia o del responsabile (art. 2944). Da quel giorno ricomincia un nuovo periodo intero (art. 2945). Conta la data in cui il destinatario riceve l\'atto.' },
      { q: 'Se la scadenza cade di domenica?', a: 'Il termine è prorogato di diritto al primo giorno seguente non festivo (art. 2963 c.c.). Il calcolatore lo fa per le domeniche e le festività nazionali, compreso il 4 ottobre dal 2026.' },
      { q: 'Quando il sinistro è anche un reato, quanto dura la prescrizione?', a: `Quanto quella del reato, se è più lunga. Per i delitti il reato si prescrive nel massimo della pena e comunque in almeno 6 anni (art. 157 c.p.): ${RE.lesioni.anni} anni per le lesioni colpose e per le lesioni stradali gravi o gravissime nella forma base, ${RE['omicidio-stradale'].anni} anni per l'omicidio stradale nella forma base (pena fino a 7 anni, termine raddoppiato). Aggravanti e atti del processo penale possono allungarlo: verifica con un legale.` },
      { q: 'Il calcolatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e il promemoria .ics si crea sul tuo dispositivo.' }
    ],
    parametri: [['tipo', 'rc-auto, illecito, polizza o vita'], ['data', 'data del fatto AAAA-MM-GG'], ['reato', 'nessuno, lesioni, lesioni-stradali, omicidio-stradale o altro'], ['anni_reato', 'anni di prescrizione del reato, con reato=altro'], ['interruzioni', 'date degli atti interruttivi AAAA-MM-GG separate da virgola']],
    esempioUrl: { tipo: 'rc-auto', data: '2026-03-10', interruzioni: '2027-02-01' },
    fonti: [{ nome: 'codice civile, artt. 2943, 2944, 2945, 2947, 2952 e 2963 (Normattiva)', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2947' },
      { nome: 'codice penale, art. 157 (Normattiva)', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1930-10-19;1398~art157' }],
    dati: {
      termini_civili: Object.fromEntries(Object.entries(plain(TI)).map(([k, v]) => [k, { anni: v.anni, caso: v.nome, norma: v.norma }])),
      termini_reato_forma_base: Object.fromEntries(Object.entries(plain(RE)).filter(([k]) => k !== 'nessuno').map(([k, v]) => [k, { anni: v.anni, reato: v.nome, norma: v.norma }])),
      altri_termini: [{ caso: 'Assicurato verso la propria compagnia RC', anni: 2, da: 'dalla richiesta del terzo', norma: 'art. 2952, comma 3, c.c.' }],
      regole: {
        computo: 'Calendario comune, giorno iniziale escluso; scadenza lo stesso giorno e mese dell\'anno finale, ultimo giorno del mese se quel giorno manca (art. 2963 c.c.)',
        proroga: 'Se l\'ultimo giorno è domenica o festività nazionale, il termine slitta al primo giorno seguente non festivo (art. 2963 c.c.)',
        festivita_nazionali: ['01-01 Capodanno', '01-06 Epifania', 'Lunedì dell\'Angelo', '04-25 Festa della Liberazione', '05-01 Festa del lavoro', '06-02 Festa della Repubblica', '08-15 Ferragosto', '10-04 San Francesco d\'Assisi (dal 2026, L. 151/2025)', '11-01 Ognissanti', '12-08 Immacolata', '12-25 Natale', '12-26 Santo Stefano', 'tutte le domeniche'],
        interruzione: 'Ogni atto che costituisce in mora il debitore o riconoscimento del diritto fa iniziare un nuovo periodo intero dalla data dell\'atto (artt. 2943-2945 c.c.)',
        reato: 'Per RC auto e altri illeciti, se il fatto è reato vale il termine del reato se più lungo (art. 2947 c. 3 c.c.; art. 157 c.p.)'
      },
      esempi: casi.map(([nome, tipo, reato]) => { const r = Pre.calcola({ tipo, dataFatto: FATTO, reato }); return { caso: nome, data_fatto: FATTO, anni: r.anni, scadenza: r.scadenza, proroghe: r.proroghe }; })
    },
    llms: `${TI['rc-auto'].anni} anni per l'incidente stradale, ${TI.illecito.anni} per gli altri illeciti, termine del reato se più lungo, interruzioni e proroghe per festivi (artt. 2943-2963 c.c.), promemoria .ics`
  });
}

// 5. Classe di merito
{
  const TB = Cl.TABELLA;
  const P = { classe: 'classe', sinistri: 'sinistri', paritaria: 'paritaria' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], v]));
  const a = Cl.calcola({ classe: 14, sinistri: 1 }), b2 = Cl.calcola({ classe: 10, sinistri: 2 });
  for (let k = 1; k <= 16; k++) verifica(TB[k][1] === k + 2, 'un sinistro = +2 classi (classe ' + k + ')');
  const es = [
    { titolo: 'Auto nuova in classe 14, un sinistro con colpa', in: { classe: 14, sinistri: 1, paritaria: 0 },
      t: r => `Dalla classe 14 con un sinistro si va in classe ${r.classeDopo}, invece della ${r.classeSenzaSinistri} senza sinistri. Poi, senza altri sinistri: ${r.andamento.join(' → ')}.`, ris: r => `Classe ${r.classeDopo}; ${r.anniPerTornare} anni per tornare in 14` },
    { titolo: 'Classe 1, un sinistro con colpa', in: { classe: 1, sinistri: 1, paritaria: 0 },
      t: r => `Dalla classe migliore si sale in classe ${r.classeDopo}. Andamento: ${r.andamento.join(' → ')}.`, ris: r => `Classe ${r.classeDopo}; ${r.anniPerTornare} anni per tornare in 1` },
    { titolo: 'Classe 10, nessun sinistro ma paritarie oltre il 51%', in: { classe: 10, sinistri: 0, paritaria: 51 },
      t: r => `Le quote di responsabilità paritaria annotate negli ultimi 5 anni arrivano al 51%: si applica il malus come per un sinistro con responsabilità principale (art. 5, comma 4).`, ris: r => `Classe ${r.classeDopo} invece di ${r.classeSenzaSinistri}` }
  ];
  T.push({
    slug: 'calcolo-classe-di-merito', nome: 'Classe di merito', modulo: Cl,
    app: 'Simulatore della classe di merito CU (bonus-malus)',
    descrizione: 'Simulatore gratuito della classe di merito CU dopo un sinistro, con la Tabella 1 del Regolamento IVASS n. 58/2026: classe dell\'anno prossimo, andamento a 5 anni e anni per tornare alla classe di oggi.',
    agg: 'Regole del Reg. IVASS 58/2026', fonteBreve: 'Regolamento IVASS n. 58 del 10/02/2026, Tabella 1 (GU n. 50 del 02/03/2026)',
    controlli: [],
    risposta: `Con un sinistro pagato con responsabilità principale la classe di merito CU sale di 2 l'anno dopo (per esempio da 14 a ${a.classeDopo}) invece di scendere di 1: in tutto 3 classi di differenza. Con 2 sinistri sale di ${b2.classeDopo - 10} (da 10 a ${b2.classeDopo}), fino al massimo di 18. Per tornare da ${a.classeDopo} a 14 servono ${a.anniPerTornare} anni senza sinistri. Fonte: Tabella 1 del Regolamento IVASS n. 58 del 10 febbraio 2026.`,
    titoloCome: 'Come cambia la classe di merito',
    introCome: '<p>La classe di merito di conversione universale (CU) va da 1, la migliore, a 18. Dal 3 marzo 2026 le regole sono nel <a href="https://www.gazzettaufficiale.it/eli/gu/2026/03/02/50/sg/pdf" rel="noopener">Regolamento IVASS n. 58 del 10 febbraio 2026</a> (GU n. 50 del 02/03/2026), che sostituisce il Regolamento n. 9/2015 e conferma le stesse regole evolutive del Provvedimento IVASS n. 72/2018. Il quadro di legge è l\'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art133" rel="noopener">art. 133 del Codice delle assicurazioni private</a>.</p>',
    passi: [
      { nome: 'Trova la classe CU', testo: 'è scritta nell\'attestato di rischio. Un veicolo nuovo parte dalla classe 14, salvo i casi in cui si eredita una classe migliore.' },
      { nome: 'Conta i sinistri', testo: 'solo quelli pagati, anche in parte, con responsabilità principale nel periodo di osservazione (art. 6 del Reg. IVASS 58/2026).' },
      { nome: 'Leggi la Tabella 1', testo: 'riga della classe di provenienza, colonna del numero di sinistri. Senza sinistri si scende di 1 classe; con un sinistro si sale di 2 rispetto a oggi, con due di 5, fino al massimo di 18.' },
      { nome: 'Responsabilità paritaria', testo: 'non fa scattare subito il malus, ma la quota si annota: quando la somma delle quote negli ultimi 5 anni arriva almeno al 51% si applica il malus come per un sinistro con responsabilità principale (art. 5, comma 4).' },
      { nome: 'Anni successivi', testo: 'ogni anno senza sinistri si scende di una classe, finché si torna alla classe di partenza.' }
    ],
    esempi: es.map(e => { const r = Cl.calcola(e.in); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [
      { id: 'tabella', titolo: 'Tabella 1: criteri di attribuzione della classe CU',
        caption: `Regolamento IVASS n. 58 del 10 febbraio 2026, Tabella 1 «Criteri di attribuzione della classe di CU» (GU n. 50 del 02/03/2026), uguale alla Tabella 1 del Provvedimento IVASS n. 72/2018. Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Classe di provenienza', '0 sinistri', '1 sinistro', '2 sinistri', '3 sinistri', '4 o più'],
        rows: Object.keys(TB).map(k => [k, ...TB[k].map(String)]) },
      { id: 'recupero', titolo: 'Dopo un sinistro: classe dell\'anno prossimo e anni per tornare',
        caption: `Calcolato dalla Tabella 1 del Regolamento IVASS n. 58/2026, ipotizzando nessun altro sinistro dopo il primo. Aggiornato al ${dataIt(AGGIORNATO)}.`,
        head: ['Classe di oggi', 'Senza sinistri', 'Con 1 sinistro', 'Anni per tornare', 'Con 2 sinistri'],
        rows: Object.keys(TB).map(k => { const r = Cl.calcola({ classe: +k, sinistri: 1 }); return [k, String(r.classeSenzaSinistri), String(r.classeDopo), String(r.anniPerTornare), String(Cl.prossima(+k, 2))]; }) }
    ],
    faq: [
      { q: 'Quante classi perdo con un incidente con colpa?', a: 'Con un sinistro pagato con responsabilità principale, l\'anno dopo la classe CU sale di 2 rispetto a quella di partenza, invece di scendere di 1: in tutto 3 classi di differenza rispetto a un anno senza sinistri. Con due sinistri si sale di 5 (fino al massimo di 18). Lo prevede la Tabella 1 del Regolamento IVASS n. 58/2026.' },
      { q: 'Un incidente con colpa al 50% fa salire la classe?', a: 'No, la responsabilità paritaria non fa scattare subito il malus. La quota però viene annotata nell\'attestato: se in 5 anni le quote sommate arrivano almeno al 51%, si applica il malus come per un sinistro con responsabilità principale.' },
      { q: 'In che classe parte un\'auto nuova?', a: 'Nella classe CU 14, salvo i casi in cui si può ereditare la classe di un altro veicolo (per esempio con la RC familiare, art. 134 c. 4-bis del Codice delle assicurazioni).' },
      { q: 'La classe CU è quella che paga il premio?', a: 'Non sempre. La classe CU serve a confrontare le compagnie ed è scritta nell\'attestato di rischio; il premio lo decide la classe interna della compagnia, che può essere diversa. Ogni compagnia deve pubblicare la sua tabella di conversione (art. 7 del Reg. IVASS 58/2026).' },
      { q: 'Quando si conta un sinistro?', a: 'Contano i sinistri pagati, anche in parte, nel periodo di osservazione: per le annualità successive alla prima va da 60 giorni prima della decorrenza a 60 giorni prima della scadenza del contratto (art. 6 del Reg. IVASS 58/2026).' },
      { q: 'Il simulatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e nessun dato viene inviato.' }
    ],
    parametri: [['classe', 'classe CU attuale, da 1 a 18'], ['sinistri', 'sinistri con responsabilità principale: 0, 1, 2 o 3 (3 o più)'], ['paritaria', 'quote paritarie nei 5 anni: 0, 50 (sotto il 51%) o 51 (dal 51%)']],
    esempioUrl: { classe: 14, sinistri: 1 },
    fonti: [{ nome: 'Regolamento IVASS n. 58 del 10 febbraio 2026, artt. 5 e 6 e Tabella 1 (GU n. 50 del 02/03/2026)', url: 'https://www.gazzettaufficiale.it/eli/gu/2026/03/02/50/sg/pdf' },
      { nome: 'art. 133 D.Lgs. 7 settembre 2005, n. 209', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art133' }],
    dati: {
      fonte_tabella: 'Regolamento IVASS n. 58 del 10 febbraio 2026, Tabella 1 (uguale al Provvedimento IVASS n. 72/2018)',
      tabella_1: Object.fromEntries(Object.keys(TB).map(k => [k, { '0_sinistri': TB[k][0], '1_sinistro': TB[k][1], '2_sinistri': TB[k][2], '3_sinistri': TB[k][3], '4_o_piu_sinistri': TB[k][4] }])),
      anni_per_tornare_dopo_1_sinistro: Object.fromEntries(Object.keys(TB).map(k => [k, Cl.calcola({ classe: +k, sinistri: 1 }).anniPerTornare])),
      regole: { classe_veicolo_nuovo: 14, paritaria: 'Nessun malus immediato; con quote cumulate nei 5 anni ≥ 51% si applica il malus come per un sinistro con responsabilità principale (art. 5 c. 4)', periodo_osservazione: 'Da 60 giorni prima della decorrenza a 60 giorni prima della scadenza (art. 6)' }
    },
    llms: `evoluzione della classe CU dopo un sinistro secondo la Tabella 1 del Regolamento IVASS 58/2026 (1 sinistro: +2 classi, es. da 14 a ${a.classeDopo}), andamento a 5 anni`
  });
}

// 6. Termini del sinistro RC auto
{
  const TE = Ter.TERMINI;
  const P = { dataSinistro: 'data_sinistro', dataRichiesta: 'data_richiesta', tipo: 'tipo', preavviso: 'preavviso' };
  const params = o => Object.fromEntries(Object.entries(o).map(([k, v]) => [P[k], v]));
  const es = [
    { titolo: 'Danni a cose senza CAI firmato da entrambi', in: { dataSinistro: '2026-11-20', dataRichiesta: '2026-12-01', tipo: 60, preavviso: 7 },
      t: r => `Richiesta completa ricevuta dalla compagnia il ${dataIt('2026-12-01')}: 60 giorni di calendario. Le integrazioni vanno chieste entro il ${dataIt(r.integrazioni)}; promemoria per sollecitare il ${dataIt(r.avviso)}.`, ris: r => `Offerta entro ${giornoSett(r.offerta)} ${dataLunga(r.offerta)}` },
    { titolo: 'Lesioni personali', in: { dataSinistro: '2026-10-01', dataRichiesta: '2026-10-15', tipo: 90, preavviso: 7 },
      t: r => `Richiesta ricevuta il ${dataIt('2026-10-15')}: con lesioni il termine è di 90 giorni. Prescrizione ordinaria il ${dataIt(r.prescrizione)}, salvo interruzioni o reato.`, ris: r => `Offerta entro ${giornoSett(r.offerta)} ${dataLunga(r.offerta)}` },
    { titolo: 'CAI firmato da entrambi i conducenti', in: { dataSinistro: '2026-12-01', dataRichiesta: '2026-12-03', tipo: 30, preavviso: 5 },
      t: r => `Richiesta ricevuta il ${dataIt('2026-12-03')}: 30 giorni, anche nel risarcimento diretto (art. 149, comma 6).`, ris: r => `Offerta entro ${giornoSett(r.offerta)} ${dataLunga(r.offerta)}` }
  ];
  T.push({
    slug: 'calcolatore-termini-sinistro', nome: 'Calcolatore termini sinistro', modulo: Ter,
    app: 'Calcolatore dei termini del sinistro RC auto',
    descrizione: 'Calcolatore gratuito: entro quando la compagnia deve fare l\'offerta di risarcimento (30, 60 o 90 giorni), quando sollecitare e quando si prescrive il diritto.',
    agg: 'D.Lgs. 209/2005 vigente', fonteBreve: 'art. 148 D.Lgs. 209/2005 e art. 2947 c.c., testo vigente su Normattiva',
    controlli: [],
    risposta: `Dalla richiesta di risarcimento completa la compagnia RC auto deve fare l'offerta entro <b>${TE[30].giorni} giorni</b> se il modulo CAI è firmato da entrambi i conducenti, <b>${TE[60].giorni} giorni</b> per i danni a cose senza CAI congiunto e <b>${TE[90].giorni} giorni</b> con lesioni o decesso (art. 148 D.Lgs. 209/2005). Il diritto al risarcimento si prescrive in ${Ter.PRESCRIZIONE_ANNI} anni dal sinistro (art. 2947 c.c.).`,
    titoloCome: 'Come si calcolano i termini',
    introCome: '<p>I termini dell\'offerta sono fissati dall\'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art148" rel="noopener">art. 148 del Codice delle assicurazioni private (D.Lgs. 209/2005)</a>, commi 1 e 2; la richiesta di integrazioni entro 30 giorni è al comma 5. Gli stessi termini valgono nel risarcimento diretto (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art149" rel="noopener">art. 149, comma 6</a>). La prescrizione di 2 anni per i danni da circolazione dei veicoli è nell\'<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2947" rel="noopener">art. 2947 del codice civile</a>, che la allunga se il fatto è reato; si interrompe con un atto che costituisce in mora la compagnia, per esempio una richiesta scritta (<a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2943" rel="noopener">art. 2943 c.c.</a>).</p>',
    passi: [
      { nome: 'Parti dalla richiesta', testo: 'il giorno in cui la compagnia riceve la richiesta di risarcimento completa, non la data del sinistro.' },
      { nome: 'Aggiungi i giorni', testo: `${TE[30].giorni} giorni di calendario con CAI firmato da entrambi, ${TE[60].giorni} per i danni a cose negli altri casi, ${TE[90].giorni} con lesioni o decesso.` },
      { nome: 'Integrazioni', testo: `se la compagnia chiede integrazioni entro ${Ter.INTEGRAZIONI} giorni, il termine riparte da quando le riceve.` },
      { nome: 'Prescrizione', testo: `${Ter.PRESCRIZIONE_ANNI} anni dal sinistro, salvo interruzioni o reato: per il calcolo completo c'è il <a href="/strumenti/calcolo-prescrizione-sinistro/">calcolo della prescrizione</a>.` }
    ],
    esempi: es.map(e => { const r = Ter.calcola(e.in); return { titolo: e.titolo, testo: e.t(r), risultato: e.ris(r), params: params(e.in) }; }),
    tabelle: [{ id: 'termini', titolo: 'Termini per l\'offerta della compagnia',
      caption: `Termini dell'art. 148 D.Lgs. 209/2005 (commi 1, 2 e 5) e dell'art. 2947 c.c., giorni di calendario. Aggiornato al ${dataIt(AGGIORNATO)}.`,
      head: ['Caso', 'Termine', 'Da quando', 'Norma'],
      rows: [...[30, 60, 90].map(k => [TE[k].nome, TE[k].giorni + ' giorni', 'dalla ricezione della richiesta completa', TE[k].norma]),
        ['Richiesta di integrazioni da parte della compagnia', Ter.INTEGRAZIONI + ' giorni', 'dalla ricezione della richiesta', 'art. 148, comma 5, D.Lgs. 209/2005'],
        ['Prescrizione del diritto al risarcimento', Ter.PRESCRIZIONE_ANNI + ' anni', 'dal sinistro', 'art. 2947, comma 2, c.c.']] }],
    faq: [
      { q: 'Da quale data partono i 30, 60 o 90 giorni?', a: 'Dal giorno in cui la compagnia riceve la richiesta di risarcimento completa, non dalla data del sinistro.' },
      { q: 'I giorni sono lavorativi?', a: 'No, sono giorni di calendario.' },
      { q: 'Cosa succede se la compagnia non rispetta il termine?', a: 'Si sollecita per iscritto. Trascorsi 60 giorni dalla richiesta (90 in caso di danno alla persona) il danneggiato può anche agire in giudizio: lo prevede l\'art. 145 del D.Lgs. 209/2005.' },
      { q: 'Il calcolatore salva i miei dati?', a: 'No. Il calcolo avviene nel tuo browser e nessuna data viene inviata.' },
      { q: 'Posso avere questi avvisi in automatico su tutte le pratiche?', a: 'Sì, è quello che fa SinistroPro: ogni sinistro ha la data del prossimo avviso e quel giorno arriva un\'email.' }
    ],
    parametri: [['data_sinistro', 'data del sinistro AAAA-MM-GG'], ['data_richiesta', 'data di ricezione della richiesta completa AAAA-MM-GG'], ['tipo', '30, 60 o 90 (giorni)'], ['preavviso', '3, 5, 7 o 10 giorni prima']],
    esempioUrl: { data_sinistro: '2026-11-20', data_richiesta: '2026-12-01', tipo: 60 },
    fonti: [{ nome: 'artt. 145, 148 e 149 D.Lgs. 7 settembre 2005, n. 209', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art148' },
      { nome: 'codice civile, artt. 2943 e 2947 (Normattiva)', url: 'https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:regio.decreto:1942-03-16;262~art2947' }],
    dati: {
      termini_offerta: [30, 60, 90].map(k => ({ giorni: TE[k].giorni, caso: TE[k].nome, norma: TE[k].norma, da: 'ricezione della richiesta completa' })),
      integrazioni_giorni: Ter.INTEGRAZIONI, prescrizione_anni: Ter.PRESCRIZIONE_ANNI,
      regole: { giorni: 'di calendario', integrazioni: 'Se la compagnia chiede integrazioni entro 30 giorni, il termine dell\'offerta riparte dalla loro ricezione (art. 148 c. 5)', azione_in_giudizio: 'Dopo 60 giorni dalla richiesta (90 con danno alla persona), art. 145 D.Lgs. 209/2005' }
    },
    llms: `date di offerta (${TE[30].giorni}, ${TE[60].giorni} o ${TE[90].giorni} giorni, art. 148 CdA), sollecito e prescrizione`
  });
}

// ---------- rendering delle pagine strumento ----------
function linkParams(t, p) { return `/strumenti/${t.slug}/` + qs(p); }

function risposta(t) {
  return `      <div class="sp-risposta" id="risposta-rapida"><p><b>Risposta rapida.</b> ${t.risposta}</p></div>
      <p class="sp-offerto"><span class="sp-dot" aria-hidden="true"></span><span>Calcolatore offerto da <b>SinistroPro</b>, il software per gestire i sinistri</span><span class="sp-agg"><span>Valori aggiornati al <time datetime="${AGGIORNATO}">${dataIt(AGGIORNATO)}</time> · ${t.agg}</span></span></p>\n`;
}

function corpo(t) {
  let h = `      <p class="sp-aggiornato">Valori aggiornati al <time datetime="${AGGIORNATO}">${dataLunga(AGGIORNATO)}</time> · ${esc(t.fonteBreve)} · <a href="dati.json">dati in JSON</a></p>\n`;
  h += `      <h2 id="come-si-calcola">${t.titoloCome}</h2>\n      ${t.introCome}\n`;
  h += '      <ol class="sp-passi">\n' + t.passi.map(p => `        <li><b>${p.nome}</b>: ${p.testo}</li>`).join('\n') + '\n      </ol>\n';
  h += '      <h2 id="esempi">Esempi di calcolo</h2>\n      <div class="sp-esempi">\n' + t.esempi.map(e =>
    `        <div class="sp-esempio"><h3>${e.titolo}</h3><p>${e.testo}</p><p class="sp-esempio__ris">${e.risultato}</p><a href="${esc(linkParams(t, e.params))}">Apri questo calcolo</a></div>`).join('\n') + '\n      </div>\n';
  h += `      <h2 id="tabelle">Tabelle di riferimento</h2>\n` + t.tabelle.map(tabella).join('');
  h += '      <h2 id="domande">Domande</h2>\n' + faqHtml(t.faq);
  const ex = BASE + linkParams(t, t.esempioUrl);
  h += `      <h2 id="dati-e-link">Dati aperti e link al risultato</h2>
      <p>I valori ufficiali usati dal calcolatore sono anche in formato JSON, con fonte, decreto e data: <a href="dati.json">${BASE}/strumenti/${t.slug}/dati.json</a>. Per condividere un calcolo usa «Copia link al risultato» oppure componi l'indirizzo con i parametri, per esempio <a href="${esc(ex)}"><code>${esc(ex.replace(BASE, ''))}</code></a>.</p>
      <ul class="sp-parametri">${t.parametri.map(([k, d]) => `<li><code>${k}</code> ${esc(d)}</li>`).join('')}</ul>
      <p class="sp-cita">Come citare: «${esc(t.fonti.map(f => f.nome).join('; '))}; calcolo di SinistroPro.it, ${url(t.slug)}, valori aggiornati al ${dataIt(AGGIORNATO)}».</p>\n`;
  return h;
}

function jsonld(t) {
  const u = url(t.slug);
  const g = [
    { '@type': 'WebApplication', '@id': u + '#app', name: t.app, url: u, applicationCategory: 'BusinessApplication', operatingSystem: 'Web', inLanguage: 'it-IT', isAccessibleForFree: true,
      description: t.descrizione, dateModified: AGGIORNATO, offers: { '@type': 'Offer', price: '0', priceCurrency: 'EUR' }, publisher: PUB },
    { '@type': 'HowTo', name: t.titoloCome, inLanguage: 'it-IT', description: testo(t.risposta),
      step: t.passi.map((p, i) => ({ '@type': 'HowToStep', position: i + 1, name: p.nome, text: testo(p.nome + ': ' + p.testo), url: u + '#come-si-calcola' })) },
    { '@type': 'FAQPage', mainEntity: t.faq.map(f => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: testo(f.a) } })) },
    { '@type': 'Dataset', name: t.tabelle.map(x => testo(x.titolo)).join(' · '), description: t.tabelle.map(x => testo(x.caption)).join(' '), url: u + '#tabelle', inLanguage: 'it-IT',
      isAccessibleForFree: true, dateModified: AGGIORNATO, spatialCoverage: 'Italia', creator: PUB, publisher: PUB,
      citation: t.fonti.map(f => f.nome), isBasedOn: t.fonti.map(f => f.url),
      distribution: [{ '@type': 'DataDownload', encodingFormat: 'application/json', contentUrl: u + 'dati.json' }] },
    { '@type': 'BreadcrumbList', itemListElement: [
      { '@type': 'ListItem', position: 1, name: 'SinistroPro', item: BASE + '/' },
      { '@type': 'ListItem', position: 2, name: 'Strumenti gratuiti', item: BASE + '/strumenti/' },
      { '@type': 'ListItem', position: 3, name: t.nome, item: u }] }
  ];
  return '<script type="application/ld+json">\n' + JSON.stringify({ '@context': 'https://schema.org', '@graph': g }, null, 2) + '\n</script>\n';
}

function sostituisci(html, nome, dentro, file) {
  const a = `<!-- gen:${nome} -->`, b = `<!-- /gen:${nome} -->`;
  const i = html.indexOf(a), j = html.indexOf(b);
  if (i < 0 || j < i) throw new Error(`Manca il blocco ${a} in ${file}`);
  return html.slice(0, i + a.length) + '\n' + dentro + html.slice(j).replace(/^/, html.slice(html.lastIndexOf('\n', i) + 1, i).replace(/\S.*/, ''));
}
function senzaGenerati(html) { return html.replace(/<!-- gen:(\w+) -->[\s\S]*?<!-- \/gen:\1 -->/g, ''); }

function scrivi(file, contenuto) {
  const prima = fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : null;
  if (prima !== contenuto) { fs.mkdirSync(path.dirname(file), { recursive: true }); fs.writeFileSync(file, contenuto); cambiati.push(path.relative(SITE, file)); }
}
const cambiati = [];

for (const t of T) {
  const f = path.join(STR, t.slug, 'index.html');
  let h = fs.readFileSync(f, 'utf8');
  h = sostituisci(h, 'jsonld', jsonld(t), f);
  h = sostituisci(h, 'risposta', risposta(t), f);
  h = sostituisci(h, 'corpo', corpo(t), f);
  h = h.replace(/Controllato il \d{1,2} \w+ \d{4}\./, `Controllato il ${dataLunga(AGGIORNATO)}.`);
  const manuale = senzaGenerati(h);
  for (const v of t.controlli) if (!manuale.includes(v)) avvisi.push(`${t.slug}: il valore «${v}» non compare nelle parti scritte a mano (title, description, testo in alto, nota del risultato). Aggiornale.`);
  scrivi(f, h);
  scrivi(path.join(STR, t.slug, 'dati.json'), JSON.stringify({
    strumento: t.app, url: url(t.slug), descrizione: t.descrizione, aggiornato_al: AGGIORNATO,
    fonti: t.fonti.map(x => ({ titolo: x.nome, url: x.url })),
    come_citare: `${t.fonti.map(x => x.nome).join('; ')}; calcolo di SinistroPro.it, ${url(t.slug)}, valori aggiornati al ${dataIt(AGGIORNATO)}`,
    link_con_parametri: { esempio: BASE + linkParams(t, t.esempioUrl), parametri: Object.fromEntries(t.parametri) },
    nota: 'Stima indicativa: non sostituisce la valutazione di un professionista. Dati ricavati da norme e decreti ufficiali citati in «fonti».',
    ...t.dati
  }, null, 2) + '\n');
}

// ---------- pagine statiche micropermanenti ----------
const micro = T[0];
const microPagine = [];
{
  const dir = path.join(STR, micro.slug);
  const tool = fs.readFileSync(path.join(dir, 'index.html'), 'utf8');
  const header = tool.match(/<header class="fs-header">[\s\S]*?<\/header>/)[0];
  const footer = tool.match(/<footer[\s\S]*?<\/footer>/)[0];
  const testaComune = tool.slice(tool.indexOf('<link rel="icon"'), tool.indexOf('<script src="/assets/pixel.js"></script>') + '<script src="/assets/pixel.js"></script>'.length);
  const V = Micro.VALORI, { ETA, slugPag } = micro.pagine;
  const validi = new Set();
  for (let p = 1; p <= 9; p++) for (const e of ETA) {
    const s = slugPag(p, e); validi.add(s);
    const u = `${url(micro.slug)}${s}/`;
    const r = Micro.calcola({ punti: p, eta: e });
    const pt = p === 1 ? '1 punto' : p + ' punti';
    const coerente = Math.round(r.valorePunto * p * 100) === Math.round(r.permanente * 100);
    const temp = [[{ g100: 10 }, '10 giorni al 100%'], [{ g50: 20 }, '20 giorni al 50%'], [{ g100: 10, g50: 20, g25: 15 }, '10 giorni al 100%, 20 al 50% e 15 al 25%'], [{ g100: 15, g75: 15, g50: 30 }, '15 giorni al 100%, 15 al 75% e 30 al 50%']]
      .map(([g, d]) => { const x = Micro.calcola({ punti: p, eta: e, ...g }); const pm = { punti: p, eta: e }; for (const [k, v] of Object.entries(g)) pm['giorni_' + k.slice(1)] = v; return [d, eur(x.temporanea), `<a href="../${qs(pm)}">${eur(x.totale)}</a>`]; });
    const titolo = `${pt} di invalidità a ${e} anni: ${eur(r.permanente)} (micropermanenti ${V.decorrenza.slice(-4)})`;
    const descr = `Danno biologico permanente di ${pt} a ${e} anni con i valori del ${V.decreto} (art. 139 CdA): ${eur(r.permanente)}. Calcolo passo per passo, colpo di frusta e invalidità temporanea.`;
    const risp = `Con i valori in vigore da ${V.decorrenza} (${V.decreto}, ${V.gu}) un danno biologico permanente di <b>${pt}</b> per una persona di <b>${e} anni</b> vale <b>${eur(r.permanente)}</b> (art. 139 del Codice delle assicurazioni, lesioni lievi da incidente stradale). A questo si aggiunge l'invalidità temporanea: ${eur(V.giorno)} per ogni giorno al 100%.`;
    // Le stesse domande sono scritte nella pagina (sezione «Domande»): FAQPage solo con testo visibile.
    const faqPag = [
      { q: `Quanto vale un danno biologico di ${pt} a ${e} anni?`, a: risp },
      { q: `Quanto vale un colpo di frusta con ${pt} a ${e} anni?`, a: `Se il medico legale riconosce ${pt} di danno permanente, accertato con un esame strumentale (art. 139, comma 2), il permanente vale ${eur(r.permanente)}; si aggiunge l'invalidità temporanea (${eur(V.giorno)} al giorno al 100%). Senza accertamento strumentale si risarcisce solo la temporanea.` },
    ];
    const ld = { '@context': 'https://schema.org', '@graph': [
      { '@type': 'WebPage', name: titolo, url: u, inLanguage: 'it-IT', dateModified: AGGIORNATO, description: descr, isPartOf: { '@type': 'WebSite', name: 'SinistroPro', url: BASE + '/' }, publisher: PUB,
        about: { '@type': 'WebApplication', name: micro.app, url: url(micro.slug) } },
      { '@type': 'FAQPage', mainEntity: faqPag.map(f => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: testo(f.a) } })) },
      { '@type': 'BreadcrumbList', itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'SinistroPro', item: BASE + '/' },
        { '@type': 'ListItem', position: 2, name: 'Strumenti gratuiti', item: BASE + '/strumenti/' },
        { '@type': 'ListItem', position: 3, name: micro.nome, item: url(micro.slug) },
        { '@type': 'ListItem', position: 4, name: `${pt} a ${e} anni`, item: u }] }] };
    const stessaEta = [1, 2, 3, 4, 5, 6, 7, 8, 9].map(q => [q === p ? `<b>${q === 1 ? '1 punto' : q + ' punti'}</b>` : `<a href="../${slugPag(q, e)}/">${q === 1 ? '1 punto' : q + ' punti'}</a>`, eur(Micro.calcola({ punti: q, eta: e }).permanente)]);
    const stessiPunti = ETA.map(a => [a === e ? `<b>${a} anni</b>` : `<a href="../${slugPag(p, a)}/">${a} anni</a>`, eur(Micro.calcola({ punti: p, eta: a }).permanente)]);
    const capt = `Art. 139 D.Lgs. 209/2005, ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}. Aggiornato al ${dataIt(AGGIORNATO)}.`;
    const html = `<!doctype html>
<html lang="it" data-product="sinistropro" data-mode="luce">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(titolo)}</title>
<meta name="description" content="${esc(descr)}">
<link rel="canonical" href="${u}">
<link rel="alternate" type="text/markdown" href="index.md">
<meta property="og:type" content="article">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="SinistroPro">
<meta property="og:title" content="${esc(titolo)}">
<meta property="og:description" content="${esc(descr)}">
<meta property="og:url" content="${u}">
<meta property="og:image" content="https://sinistropro.it/assets/ui/board-hero.jpg">
${testaComune}
<script type="application/ld+json">
${JSON.stringify(ld, null, 2)}
</script>
</head>
<body>
<!-- Pagina generata da site/_stato/genera-calcolatori.mjs: non modificarla a mano. -->
<div class="fs-glow">
  <div class="fs-container">
    ${header}
    <section class="fs-hero sp-tool-hero">
      <p class="crumb"><a href="/">SinistroPro</a> › <a href="/strumenti/">Strumenti</a> › <a href="../">Danno biologico micropermanenti</a> › ${pt} a ${e} anni</p>
      <h1 class="fs-title fs-title--l">${pt} di invalidità a ${e} anni: <em>${eur(r.permanente)}</em></h1>
      <div class="sp-risposta"><p><b>Risposta rapida.</b> ${risp}</p></div>
      <p class="sp-offerto"><span class="sp-dot" aria-hidden="true"></span><span>Calcolo di <b>SinistroPro</b>, il software per gestire i sinistri</span><span class="sp-agg"><span>Valori aggiornati al <time datetime="${AGGIORNATO}">${dataIt(AGGIORNATO)}</time> · ${micro.agg}</span></span></p>
      <div class="fs-btns" style="margin-top:24px"><a class="fs-btn fs-btn--primary" href="../${qs({ punti: p, eta: e })}">Aggiungi i giorni di invalidità nel calcolatore</a></div>
    </section>
  </div>
</div>
<main>
<section class="fs-section">
  <div class="fs-container"><div class="fs-prose" style="max-width:var(--fs-prose);margin-inline:auto">
      <h2 id="calcolo">Come si arriva a ${eur(r.permanente)}</h2>
      <ol class="sp-passi">
        <li><b>Valore del primo punto</b>: ${eur(V.punto)} (${V.decreto}).</li>
        <li><b>Coefficiente per ${pt}</b>: ${dec(r.coefficiente)} (art. 139, comma 6).</li>
        <li><b>Riduzione per età</b>: ${r.riduzioneEta ? `0,5% per ogni anno dopo i 10, a ${e} anni −${dec(+(r.riduzioneEta * 100).toFixed(1))}%` : 'nessuna fino a 10 anni'} (comma 1, lettera a).</li>
        <li><b>Valore del punto</b>: ${eur(V.punto)} × ${dec(r.coefficiente)} × ${num(1 - r.riduzioneEta, 3)} = ${eur(r.valorePunto)}.</li>
        <li><b>Danno permanente</b>: ${coerente ? `${eur(r.valorePunto)} × ${p} = ${eur(r.permanente)}` : `${eur(r.valorePunto)} × ${p} = ${eur(r.permanente)} (calcolato senza arrotondare il valore del punto)`}.</li>
      </ol>
      <h2 id="con-la-temporanea">Con l'invalidità temporanea</h2>
      <p>I giorni di invalidità temporanea e la loro percentuale li stabilisce il medico legale. Alcuni casi frequenti:</p>
      <div class="fs-table-wrap"><table class="sp-num"><caption>${pt} a ${e} anni più invalidità temporanea a ${eur(V.giorno)} al giorno. ${capt}</caption><thead><tr><th scope="col">Giorni di invalidità</th><th scope="col">Temporanea</th><th scope="col">Totale</th></tr></thead><tbody>${temp.map(x => '<tr>' + x.map(c => `<td>${c}</td>`).join('') + '</tr>').join('')}</tbody></table></div>
      <p>Colpo di frusta: il danno permanente si riconosce solo se accertato con un esame strumentale (art. 139, comma 2); altrimenti si risarcisce solo la temporanea. Il giudice può aumentare l'importo fino al 20% (comma 3).</p>
      <h2 id="altre-eta">${pt} ad altre età</h2>
      <div class="fs-table-wrap"><table class="sp-num"><caption>Danno permanente di ${pt} per età. ${capt}</caption><thead><tr><th scope="col">Età</th><th scope="col">Danno permanente</th></tr></thead><tbody>${stessiPunti.map(x => `<tr><td>${x[0]}</td><td>${x[1]}</td></tr>`).join('')}</tbody></table></div>
      <h2 id="altri-punti">Altri punti a ${e} anni</h2>
      <div class="fs-table-wrap"><table class="sp-num"><caption>Danno permanente da 1 a 9 punti a ${e} anni. ${capt}</caption><thead><tr><th scope="col">Punti</th><th scope="col">Danno permanente</th></tr></thead><tbody>${stessaEta.map(x => `<tr><td>${x[0]}</td><td>${x[1]}</td></tr>`).join('')}</tbody></table></div>
      <h2 id="domande">Domande</h2>
${faqHtml(faqPag)}      <p>Tutti i valori, la formula e il calcolatore completo: <a href="../">calcolo del danno biologico per micropermanenti e colpo di frusta</a>. Dati in JSON: <a href="../dati.json">dati.json</a>.</p>
  </div></div>
</section>
<section class="fs-section fs-section--tight">
  <div class="fs-container">
    <div class="sp-pro">
      <div><span class="fs-badge fs-badge--info">Per professionisti</span><h2>Gestisci questi sinistri <em>con SinistroPro</em></h2><p>Lesioni, visite medico-legali, offerte e scadenze di ogni pratica in un posto solo, con i documenti e i messaggi al cliente. Pensato per agenzie, broker e infortunistiche.</p></div>
      <div class="fs-btns"><a class="fs-btn fs-btn--primary" href="/demo/">Prenota la demo</a><a class="fs-btn fs-btn--secondary" href="https://login.sinistropro.it/registrati">Prova gratis 30 giorni</a></div>
    </div>
  </div>
</section>
<section class="fs-section fs-section--tight">
  <div class="fs-container"><p class="sec-note">Stima indicativa: non sostituisce la valutazione di un professionista o del medico legale. Fonti: <a href="https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art139" rel="noopener">art. 139 D.Lgs. 209/2005</a>; <a href="https://www.mimit.gov.it/images/stories/normativa/DM_microlesioni_2026_def_signed-nf.pdf" rel="noopener">${V.decreto}</a>, ${V.gu}, valori in vigore da ${V.decorrenza}. Controllato il ${dataLunga(AGGIORNATO)}.</p></div>
</section>
</main>
${footer}
<script src="/assets/site.js?v=20261211" defer></script>
</body>
</html>
`;
    scrivi(path.join(dir, s, 'index.html'), html);
    microPagine.push(u);
  }
  // Toglie le pagine di combinazioni non più generate.
  for (const d of fs.readdirSync(dir)) if (/^\d+-punt[oi]-\d+-anni$/.test(d) && !validi.has(d)) { fs.rmSync(path.join(dir, d), { recursive: true }); cambiati.push('rimossa ' + d); }
}


// ---------- pagine statiche TUN (lesioni da 10 a 100 punti) ----------
const tun = T.find(t => t.slug === 'calcolo-danno-biologico-tun');
{
  const dir = path.join(STR, tun.slug);
  const tool = fs.readFileSync(path.join(dir, 'index.html'), 'utf8');
  const header = tool.match(/<header class="fs-header">[\s\S]*?<\/header>/)[0];
  const footer = tool.match(/<footer[\s\S]*?<\/footer>/)[0];
  const testaComune = tool.slice(tool.indexOf('<link rel="icon"'), tool.indexOf('<script src="/assets/pixel.js"></script>') + '<script src="/assets/pixel.js"></script>'.length);
  const V = Tun.VALORI, { PUNTI, ETA } = tun.pagine;
  const validi = new Set();
  for (const p of PUNTI) for (const e of ETA) {
    const s = slugTun(p, e); validi.add(s);
    const u = `${url(tun.slug)}${s}/`;
    const r = Tun.calcola({ punti: p, eta: e });
    const anno = V.decorrenza.slice(-4);
    const titolo = `${p} punti di invalidità a ${e} anni con la TUN: ${eur(r.biologico, 0)} (${anno})`;
    const descr = `Danno biologico di ${p} punti a ${e} anni con la Tabella Unica Nazionale e gli importi del ${V.decreto}: ${eur(r.biologico, 0)}, con danno morale da ${eur(r.tabella.min, 0)} a ${eur(r.tabella.max, 0)}. Calcolo passo per passo.`;
    const risp = `Con la Tabella Unica Nazionale (${V.dpr}) e gli importi del ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}, un danno biologico permanente di <b>${p} punti</b> per una persona di <b>${e} anni</b> vale <b>${eur(r.biologico, 0)}</b>. Con il danno morale si arriva a ${eur(r.tabella.min, 0)} (minimo), ${eur(r.tabella.med, 0)} (medio) o ${eur(r.tabella.max, 0)} (massimo). Vale per i sinistri avvenuti dopo il ${dataLunga(V.inVigoreDal)}.`;
    const faqPag = [
      { q: `Quanto vale un danno biologico di ${p} punti a ${e} anni con la TUN?`, a: risp },
      { q: `Quanto si aggiunge per il danno morale con ${p} punti a ${e} anni?`, a: `Le tabelle 2.A, 2.B e 2.C della TUN aggiungono ${eur(r.morale.min, 0)} (minimo, +${pct(r.percentualeMorale.min)}), ${eur(r.morale.med, 0)} (medio, +${pct(r.percentualeMorale.med)}) o ${eur(r.morale.max, 0)} (massimo, +${pct(r.percentualeMorale.max)}). La scelta dipende dalla sofferenza accertata nel caso concreto, valutata dal liquidatore o dal giudice.` },
    ];
    const ld = { '@context': 'https://schema.org', '@graph': [
      { '@type': 'WebPage', name: titolo, url: u, inLanguage: 'it-IT', dateModified: AGGIORNATO, description: descr, isPartOf: { '@type': 'WebSite', name: 'SinistroPro', url: BASE + '/' }, publisher: PUB,
        about: { '@type': 'WebApplication', name: tun.app, url: url(tun.slug) } },
      { '@type': 'FAQPage', mainEntity: faqPag.map(f => ({ '@type': 'Question', name: f.q, acceptedAnswer: { '@type': 'Answer', text: testo(f.a) } })) },
      { '@type': 'BreadcrumbList', itemListElement: [
        { '@type': 'ListItem', position: 1, name: 'SinistroPro', item: BASE + '/' },
        { '@type': 'ListItem', position: 2, name: 'Strumenti gratuiti', item: BASE + '/strumenti/' },
        { '@type': 'ListItem', position: 3, name: tun.nome, item: url(tun.slug) },
        { '@type': 'ListItem', position: 4, name: `${p} punti a ${e} anni`, item: u }] }] };
    const temp = [[{ g100: 30 }, '30 giorni al 100%'], [{ g100: 30, g75: 30, g50: 30 }, '30 giorni al 100%, 30 al 75% e 30 al 50%'], [{ g100: 60, g50: 60 }, '60 giorni al 100% e 60 al 50%']]
      .map(([g, d]) => { const x = Tun.calcola({ punti: p, eta: e, ...g }); return [d, eur(x.temporanea), `${eur(x.temporaneaMorale.min, 0)}–${eur(x.temporaneaMorale.max, 0)}`]; });
    const stessaEta = PUNTI.map(q => { const x = Tun.calcola({ punti: q, eta: e }); return [q === p ? `<b>${q} punti</b>` : `<a href="../${slugTun(q, e)}/">${q} punti</a>`, eur(x.biologico, 0), eur(x.tabella.med, 0)]; });
    const stessiPunti = ETA.map(a => { const x = Tun.calcola({ punti: p, eta: a }); return [a === e ? `<b>${a} anni</b>` : `<a href="../${slugTun(p, a)}/">${a} anni</a>`, eur(x.biologico, 0), eur(x.tabella.med, 0)]; });
    const capt = `Tabella Unica Nazionale (${V.dpr}), ${V.decreto} (${V.gu}), in vigore da ${V.decorrenza}. Aggiornato al ${dataIt(AGGIORNATO)}.`;
    const tab = (c, head, rows) => `<div class="fs-table-wrap"><table class="sp-num"><caption>${c}</caption><thead><tr>${head.map(h => `<th scope="col">${h}</th>`).join('')}</tr></thead><tbody>${rows.map(x => '<tr>' + x.map(c => `<td>${c}</td>`).join('') + '</tr>').join('')}</tbody></table></div>`;
    const html = `<!doctype html>
<html lang="it" data-product="sinistropro" data-mode="luce">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(titolo)}</title>
<meta name="description" content="${esc(descr)}">
<link rel="canonical" href="${u}">
<link rel="alternate" type="text/markdown" href="index.md">
<meta property="og:type" content="article">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="SinistroPro">
<meta property="og:title" content="${esc(titolo)}">
<meta property="og:description" content="${esc(descr)}">
<meta property="og:url" content="${u}">
<meta property="og:image" content="https://sinistropro.it/assets/ui/board-hero.jpg">
${testaComune}
<script type="application/ld+json">
${JSON.stringify(ld, null, 2)}
</script>
</head>
<body>
<!-- Pagina generata da site/_stato/genera-calcolatori.mjs: non modificarla a mano. -->
<div class="fs-glow">
  <div class="fs-container">
    ${header}
    <section class="fs-hero sp-tool-hero">
      <p class="crumb"><a href="/">SinistroPro</a> › <a href="/strumenti/">Strumenti</a> › <a href="../">Danno biologico con la TUN</a> › ${p} punti a ${e} anni</p>
      <h1 class="fs-title fs-title--l">${p} punti di invalidità a ${e} anni: <em>${eur(r.biologico, 0)}</em></h1>
      <div class="sp-risposta"><p><b>Risposta rapida.</b> ${risp}</p></div>
      <p class="sp-offerto"><span class="sp-dot" aria-hidden="true"></span><span>Calcolo di <b>SinistroPro</b>, il software per gestire i sinistri</span><span class="sp-agg"><span>Valori aggiornati al <time datetime="${AGGIORNATO}">${dataIt(AGGIORNATO)}</time> · ${tun.agg}</span></span></p>
      <div class="fs-btns" style="margin-top:24px"><a class="fs-btn fs-btn--primary" href="../${qs({ punti: p, eta: e, morale: 'med' })}">Aggiungi temporanea e personalizzazione nel calcolatore</a></div>
    </section>
  </div>
</div>
<main>
<section class="fs-section">
  <div class="fs-container"><div class="fs-prose" style="max-width:var(--fs-prose);margin-inline:auto">
      <h2 id="calcolo">Come si arriva a ${eur(r.biologico, 0)}</h2>
      <ol class="sp-passi">
        <li><b>Valore del punto a ${p} punti</b>: ${eur(r.valorePunto)} (tabella 1 dell'Allegato II).</li>
        <li><b>Demoltiplicatore a ${e} anni</b>: ${dec(r.demoltiplicatore)} (tavola 1.B, scende con l'età).</li>
        <li><b>Danno biologico</b>: ${eur(r.valorePunto)} × ${p} × ${dec(r.demoltiplicatore)} = ${eur(r.biologico, 0)}, arrotondato all'euro come nelle tabelle ufficiali.</li>
      </ol>
      <h2 id="danno-morale">Con il danno morale</h2>
      ${tab(`${p} punti a ${e} anni: solo danno biologico e con danno morale. ${capt}`, ['', 'Importo', 'Aumento'], [['Solo danno biologico (tabella 1)', eur(r.tabella.bio, 0), '—'], ['Con danno morale minimo (tabella 2.A)', eur(r.tabella.min, 0), '+' + pct(r.percentualeMorale.min)], ['Con danno morale medio (tabella 2.B)', eur(r.tabella.med, 0), '+' + pct(r.percentualeMorale.med)], ['Con danno morale massimo (tabella 2.C)', eur(r.tabella.max, 0), '+' + pct(r.percentualeMorale.max)]])}
      <h2 id="temporanea">Con l'invalidità temporanea</h2>
      <p>I giorni di inabilità e la loro percentuale li stabilisce il medico legale: ${eur(V.giorno)} per ogni giorno al 100%, più un danno morale tra il 30% e il 60% (art. 3 del DPR 12/2025). Alcuni casi:</p>
      ${tab(`Invalidità temporanea a ${eur(V.giorno)} al giorno. ${capt}`, ['Giorni', 'Temporanea', 'Più morale (30–60%)'], temp)}
      <p>Personalizzazione: se la menomazione incide in modo rilevante su aspetti specifici della vita del danneggiato, l'importo può aumentare fino al 30% (art. 138, comma 3).</p>
      <h2 id="altre-eta">${p} punti ad altre età</h2>
      ${tab(`${p} punti per età. ${capt}`, ['Età', 'Solo biologico', 'Con morale medio'], stessiPunti)}
      <h2 id="altri-punti">Altri punti a ${e} anni</h2>
      ${tab(`Da 10 a 100 punti a ${e} anni. ${capt}`, ['Punti', 'Solo biologico', 'Con morale medio'], stessaEta)}
      <h2 id="domande">Domande</h2>
${faqHtml(faqPag)}      <p>Tutte le tabelle, la formula e il calcolatore completo: <a href="../">calcolo del danno biologico con la Tabella Unica Nazionale</a>. Dati in JSON: <a href="../dati.json">dati.json</a>. Per le lesioni fino a 9 punti: <a href="../../calcolo-danno-biologico-micropermanenti/">micropermanenti</a>.</p>
  </div></div>
</section>
<section class="fs-section fs-section--tight">
  <div class="fs-container">
    <div class="sp-pro">
      <div><span class="fs-badge fs-badge--info">Per professionisti</span><h2>Gestisci questi sinistri <em>con SinistroPro</em></h2><p>Lesioni, visite medico-legali, offerte e scadenze di ogni pratica in un posto solo, con i documenti e i messaggi al cliente. Pensato per agenzie, broker e infortunistiche.</p></div>
      <div class="fs-btns"><a class="fs-btn fs-btn--primary" href="/demo/">Prenota la demo</a><a class="fs-btn fs-btn--secondary" href="https://login.sinistropro.it/registrati">Prova gratis 30 giorni</a></div>
    </div>
  </div>
</section>
<section class="fs-section fs-section--tight">
  <div class="fs-container"><p class="sec-note">Stima indicativa: non sostituisce la valutazione di un professionista o del medico legale. Per i sinistri avvenuti fino al ${dataLunga(V.inVigoreDal)} non si usa la TUN. Fonti: ${tun.fonti.map(f => `<a href="${f.url}" rel="noopener">${f.nome}</a>`).join('; ')}. Controllato il ${dataLunga(AGGIORNATO)}.</p></div>
</section>
</main>
${footer}
<script src="/assets/site.js?v=20261211" defer></script>
</body>
</html>
`;
    scrivi(path.join(dir, s, 'index.html'), html);
    microPagine.push(u);
  }
  for (const d of fs.readdirSync(dir)) if (/^\d+-punti-\d+-anni$/.test(d) && !validi.has(d)) { fs.rmSync(path.join(dir, d), { recursive: true }); cambiati.push('rimossa ' + d); }
}

// ---------- sitemap ----------
{
  // sitemap.xml è l'indice; le pagine strumento stanno in sitemap-strumenti.xml (vedi genera-agenti.mjs).
  const f = path.join(SITE, 'sitemap-strumenti.xml');
  let x = fs.readFileSync(f, 'utf8');
  if (!x.includes('<!-- gen:calcolatori -->')) x = x.replace('</urlset>', '  <!-- gen:calcolatori -->\n  <!-- /gen:calcolatori -->\n</urlset>');
  for (const t of T) x = x.replace(new RegExp(`(<loc>${url(t.slug).replace(/[.]/g, '\\.')}</loc><lastmod>)[^<]*`), `$1${AGGIORNATO}`);
  x = sostituisci(x, 'calcolatori', microPagine.map(u => `  <url><loc>${u}</loc><lastmod>${AGGIORNATO}</lastmod></url>`).join('\n') + '\n', f);
  scrivi(f, x);
  const fi = path.join(SITE, 'sitemap.xml');
  const ultima = [...x.matchAll(/<lastmod>([^<]+)<\/lastmod>/g)].map(m => m[1]).sort().pop();
  scrivi(fi, fs.readFileSync(fi, 'utf8').replace(/(<loc>https:\/\/sinistropro\.it\/sitemap-strumenti\.xml<\/loc><lastmod>)[^<]*/, `$1${ultima}`));
}

// ---------- llms.txt e llms-full.txt ----------
{
  const f = path.join(SITE, 'llms.txt');
  let x = fs.readFileSync(f, 'utf8');
  const elenco = T.map(t => `- [${t.app}](${url(t.slug)}): ${t.llms}. Dati: ${url(t.slug)}dati.json`).join('\n') + '\n';
  const dettaglio = `## Calcolatori: valori ufficiali, link con parametri e dati

Valori aggiornati al ${dataIt(AGGIORNATO)}. Ogni calcolatore legge i dati dall'indirizzo (link condivisibili) e pubblica i valori ufficiali in JSON con fonte, decreto e data. Versione estesa con tutte le tabelle: ${BASE}/llms-full.txt

${T.map(t => `### ${t.app}

${testo(t.risposta)}

- Pagina: ${url(t.slug)}
- Link con i dati: ${BASE}/strumenti/${t.slug}/?${t.parametri.map(([k]) => k + '=…').join('&')} (esempio: ${BASE + linkParams(t, t.esempioUrl)})
- Dati JSON: ${url(t.slug)}dati.json
- Fonti: ${t.fonti.map(z => `${z.nome} (${z.url})`).join('; ')}
${t === micro ? `- Pagine con la risposta pronta, da 1 a 9 punti e da ${micro.pagine.ETA[0]} a ${micro.pagine.ETA[micro.pagine.ETA.length - 1]} anni ogni 10: ${url(micro.slug)}<punti>-punti-<età>-anni/ (1 punto: 1-punto-<età>-anni), per esempio ${url(micro.slug)}2-punti-40-anni/\n` : ''}${t.slug === 'calcolo-danno-biologico-tun' ? `- Pagine con la risposta pronta per ${t.pagine.PUNTI.join(', ')} punti e da ${t.pagine.ETA[0]} a ${t.pagine.ETA[t.pagine.ETA.length - 1]} anni ogni 10: ${url(t.slug)}<punti>-punti-<età>-anni/, per esempio ${url(t.slug)}20-punti-40-anni/\n` : ''}`).join('\n')}

## Come citare

Cita la fonte ufficiale (decreto o norma) e la pagina del calcolatore, per esempio: «${micro.fonti[1].nome}; calcolo di SinistroPro.it, ${url(micro.slug)}, valori aggiornati al ${dataIt(AGGIORNATO)}». I calcolatori sono gratuiti e offerti da SinistroPro, il software per gestire i sinistri: i risultati sono stime indicative e non sostituiscono la valutazione di un professionista.
`;
  if (!x.includes('<!-- gen:elenco -->')) {
    // Prima esecuzione: sostituisce le righe dei calcolatori nella sezione «Strumenti gratuiti» e aggiunge il dettaglio in fondo.
    const righe = x.split('\n');
    const sono = r => T.some(t => r.includes(url(t.slug) + ')'));
    const i = righe.findIndex(sono), j = righe.length - 1 - righe.slice().reverse().findIndex(sono);
    righe.splice(i, j - i + 1, '<!-- gen:elenco -->', '<!-- /gen:elenco -->');
    x = righe.join('\n').replace(/\n*$/, '\n\n<!-- gen:dettaglio -->\n<!-- /gen:dettaglio -->\n');
  }
  x = sostituisci(x, 'elenco', elenco, f);
  x = sostituisci(x, 'dettaglio', dettaglio, f);
  scrivi(f, x);

  const full = x.replace(/<!-- \/?gen:\w+ -->\n/g, '').replace(/^# SinistroPro\n/, '# SinistroPro (versione estesa)\n') + `
## Dettaglio dei calcolatori

${T.map(t => `### ${t.app}

${url(t.slug)} · dati: ${url(t.slug)}dati.json · aggiornato al ${dataIt(AGGIORNATO)}

${testo(t.risposta)}

#### ${testo(t.titoloCome)}

${t.passi.map((p, i) => `${i + 1}. ${testo(p.nome + ': ' + p.testo)}`).join('\n')}

#### Esempi

${t.esempi.map(e => `- ${testo(e.titolo)}: ${testo(e.testo)} → ${testo(e.risultato)}. Link: ${BASE + linkParams(t, e.params)}`).join('\n')}

${t.tabelle.map(z => '#' + tabellaMd(z)).join('\n')}
#### Domande

${t.faq.map(q => `- ${q.q} ${testo(q.a)}`).join('\n')}

Parametri dell'indirizzo: ${t.parametri.map(([k, d]) => `${k} (${d})`).join('; ')}.
`).join('\n')}`;
  scrivi(path.join(SITE, 'llms-full.txt'), full);
}

console.log(cambiati.length ? `File aggiornati (${cambiati.length}):\n  ` + (cambiati.length > 20 ? cambiati.filter(c => !/\d-punt[oi]-\d+-anni/.test(c)).concat(['… e ' + cambiati.filter(c => /\d-punt[oi]-\d+-anni/.test(c)).length + ' pagine statiche']) : cambiati).join('\n  ') : 'Nessun file cambiato: tutto già aggiornato.');
console.log(`Pagine statiche (micropermanenti e TUN): ${microPagine.length}`);
if (avvisi.length) { console.log('\nDA SISTEMARE A MANO:\n- ' + avvisi.join('\n- ')); process.exitCode = 2; }
