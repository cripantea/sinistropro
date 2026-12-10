/* SinistroPro · Calcolo della prescrizione del diritto al risarcimento o all'indennizzo.
   Fonti (codice civile, testo vigente su Normattiva): art. 2947 (5 anni per il fatto illecito, 2 per la circolazione
   dei veicoli, termine più lungo se il fatto è reato), art. 2952 (2 anni per i diritti dal contratto di assicurazione,
   10 per la vita), artt. 2943-2945 (interruzione: nuovo periodo dalla data dell'atto), art. 2963 (computo: calendario
   comune, il giorno iniziale non si conta, se il termine scade in giorno festivo è prorogato al giorno seguente non festivo).
   Codice penale: art. 157 (prescrizione del reato: massimo della pena, almeno 6 anni per i delitti; doppio per il 589-bis),
   art. 590 (lesioni colpose), art. 590-bis (lesioni stradali gravi o gravissime: fino a 3 anni), art. 589-bis (omicidio stradale: fino a 7 anni).
   Festività: L. 260/1949 e successive, 4 ottobre dal 2026 (L. 151/2025).
   Test: test.mjs nella stessa cartella. */
(function (root, factory) {
  var m = factory();
  if (typeof module === 'object' && module.exports) module.exports = m; else root.SPPrescrizione = m;
})(this, function () {
  var TIPI = {
    'rc-auto': { anni: 2, nome: 'Danni da circolazione di veicoli (RC auto)', norma: 'art. 2947, comma 2, c.c.' },
    'illecito': { anni: 5, nome: 'Altro fatto illecito (RC generale, buca stradale, danni da terzi)', norma: 'art. 2947, comma 1, c.c.' },
    'polizza': { anni: 2, nome: 'Indennizzo dalla propria polizza (furto, incendio, casa, infortuni, kasko)', norma: 'art. 2952, comma 2, c.c.' },
    'vita': { anni: 10, nome: 'Polizza vita', norma: 'art. 2952, comma 2, c.c.' }
  };
  // Termine minimo del reato secondo l'art. 157 c.p. (senza aggravanti a effetto speciale e senza interruzioni del procedimento penale).
  var REATI = {
    'nessuno': { anni: 0, nome: 'Nessun reato' },
    'lesioni': { anni: 6, nome: 'Lesioni personali colpose (art. 590 c.p.)', norma: 'art. 157 c.p.: almeno 6 anni per i delitti' },
    'lesioni-stradali': { anni: 6, nome: 'Lesioni stradali gravi o gravissime (art. 590-bis c.p., comma 1)', norma: 'art. 157 c.p.: pena massima 3 anni, quindi 6 anni' },
    'omicidio-stradale': { anni: 14, nome: 'Omicidio stradale (art. 589-bis c.p., comma 1)', norma: 'art. 157 c.p.: pena massima 7 anni, raddoppiata dal comma 6 = 14 anni' }
  };

  function pasqua(y) { // calendario gregoriano (Meeus/Jones/Butcher)
    var a = y % 19, b = Math.floor(y / 100), c = y % 100, d = Math.floor(b / 4), e = b % 4, f = Math.floor((b + 8) / 25),
      g = Math.floor((b - f + 1) / 3), h = (19 * a + b - d - g + 15) % 30, i = Math.floor(c / 4), k = c % 4,
      l = (32 + 2 * e + 2 * i - h - k) % 7, m = Math.floor((a + 11 * h + 22 * l) / 451),
      mese = Math.floor((h + l - 7 * m + 114) / 31), giorno = ((h + l - 7 * m + 114) % 31) + 1;
    return Date.UTC(y, mese - 1, giorno);
  }
  var GIORNO = 864e5;
  function parse(s) { var p = String(s).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
  function iso(t) { return new Date(t).toISOString().slice(0, 10); }
  function festivo(t) {
    var d = new Date(t), y = d.getUTCFullYear(), md = iso(t).slice(5);
    if (d.getUTCDay() === 0) return 'domenica';
    var fisse = { '01-01': 'Capodanno', '01-06': 'Epifania', '04-25': 'Festa della Liberazione', '05-01': 'Festa del lavoro', '06-02': 'Festa della Repubblica', '08-15': 'Ferragosto', '11-01': 'Ognissanti', '12-08': 'Immacolata', '12-25': 'Natale', '12-26': 'Santo Stefano' };
    if (y >= 2026) fisse['10-04'] = 'San Francesco d\'Assisi';
    if (fisse[md]) return fisse[md];
    if (t === pasqua(y) + GIORNO) return 'Lunedì dell\'Angelo';
    return null;
  }
  // Scadenza a N anni dal giorno t (art. 2963): stesso giorno e mese; se manca (29/2) l'ultimo giorno del mese.
  function piuAnni(t, anni) {
    var d = new Date(t), y = d.getUTCFullYear() + anni, m = d.getUTCMonth(), g = d.getUTCDate();
    var ultimo = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
    return Date.UTC(y, m, Math.min(g, ultimo));
  }
  function proroga(t) { var motivi = []; var f; while ((f = festivo(t))) { motivi.push(iso(t) + ' ' + f); t += GIORNO; } return { t: t, motivi: motivi }; }

  // o: tipo, dataFatto 'AAAA-MM-GG', reato (chiave di REATI) o anniReato (numero), interruzioni: ['AAAA-MM-GG', ...]
  function calcola(o) {
    var tipo = TIPI[o.tipo] || TIPI['rc-auto'];
    if (!o.dataFatto) return { errore: 'Inserisci la data del fatto.' };
    var anniCivile = tipo.anni, anniReato = 0, reato = null;
    if (o.tipo === 'rc-auto' || o.tipo === 'illecito') {
      if (o.reato === 'altro') anniReato = Math.max(0, Math.round(Number(o.anniReato) || 0));
      else if (REATI[o.reato]) { reato = REATI[o.reato]; anniReato = reato.anni; }
    }
    var anni = Math.max(anniCivile, anniReato);
    var t0 = parse(o.dataFatto), scad = proroga(piuAnni(t0, anni));
    var passi = [{ tipo: 'inizio', data: o.dataFatto, scadenza: iso(scad.t), proroghe: scad.motivi }];
    var interr = (o.interruzioni || []).filter(Boolean).slice().sort();
    for (var i = 0; i < interr.length; i++) {
      var ti = parse(interr[i]);
      if (ti < t0) { passi.push({ tipo: 'prima', data: interr[i] }); continue; }
      if (ti > scad.t) { passi.push({ tipo: 'tardiva', data: interr[i] }); continue; }
      scad = proroga(piuAnni(ti, anni));
      passi.push({ tipo: 'interruzione', data: interr[i], scadenza: iso(scad.t), proroghe: scad.motivi });
    }
    return { tipo: tipo, anni: anni, anniCivile: anniCivile, anniReato: anniReato, reato: reato, scadenza: iso(scad.t), proroghe: scad.motivi, passi: passi };
  }
  return { TIPI: TIPI, REATI: REATI, pasqua: function (y) { return iso(pasqua(y)); }, festivo: function (s) { return festivo(parse(s)); }, calcola: calcola };
});
