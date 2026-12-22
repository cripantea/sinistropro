/* SinistroPro · Interessi legali e rivalutazione monetaria (indice ISTAT FOI senza tabacchi).
   Tassi: art. 1284 c.c. e decreti del Ministero dell'economia (elenco su Normattiva, note all'art. 1284), dal 1999 al 2027.
   Il tasso 2028 non è ancora fissato (il decreto esce entro il 15 dicembre 2027): il calcolo si ferma al 31/12/2027.
   Indici FOI senza tabacchi: ISTAT, banca dati esploradati.istat.it (flussi 169_748_DF_DCSP_FOI1B2025_1 e _2),
   basi 1995, 2010, 2015 e 2025; coefficienti di raccordo 1,373 · 1,071 · 1,214 (nota ISTAT «Indice dei prezzi
   per le rivalutazioni monetarie», gennaio 2026). Coefficiente di rivalutazione arrotondato a 3 decimali, come da nota ISTAT.
   Interessi sul capitale rivalutato anno per anno (Cass. SU 1712/1995): per ogni anno solare, il capitale è rivalutato
   fino al mese di fine periodo e gli interessi corrono su quell'importo. Giorni effettivi su anno di 365 giorni.
   Test: test.mjs nella stessa cartella. */
(function (root, factory) {
  var m = factory();
  if (typeof module === 'object' && module.exports) module.exports = m; else root.SPInteressi = m;
})(this, function () {
  var TASSI = [
    { dal: 1999, tasso: 2.5, dm: 'DM 10 dicembre 1998', gu: 'GU n. 289 dell\'11/12/1998' },
    { dal: 2001, tasso: 3.5, dm: 'DM 11 dicembre 2000', gu: 'GU n. 292 del 15/12/2000' },
    { dal: 2002, tasso: 3, dm: 'DM 11 dicembre 2001', gu: 'GU n. 290 del 14/12/2001' },
    { dal: 2004, tasso: 2.5, dm: 'DM 1 dicembre 2003', gu: 'GU n. 286 del 10/12/2003' },
    { dal: 2008, tasso: 3, dm: 'DM 12 dicembre 2007', gu: 'GU n. 291 del 15/12/2007' },
    { dal: 2010, tasso: 1, dm: 'DM 4 dicembre 2009', gu: 'GU n. 291 del 15/12/2009' },
    { dal: 2011, tasso: 1.5, dm: 'DM 7 dicembre 2010', gu: 'GU n. 292 del 15/12/2010' },
    { dal: 2012, tasso: 2.5, dm: 'DM 12 dicembre 2011', gu: 'GU n. 291 del 15/12/2011' },
    { dal: 2014, tasso: 1, dm: 'DM 12 dicembre 2013', gu: 'GU n. 292 del 13/12/2013' },
    { dal: 2015, tasso: 0.5, dm: 'DM 11 dicembre 2014', gu: 'GU n. 290 del 15/12/2014' },
    { dal: 2016, tasso: 0.2, dm: 'DM 11 dicembre 2015', gu: 'GU n. 291 del 15/12/2015' },
    { dal: 2017, tasso: 0.1, dm: 'DM 7 dicembre 2016', gu: 'GU n. 291 del 14/12/2016' },
    { dal: 2018, tasso: 0.3, dm: 'DM 13 dicembre 2017', gu: 'GU n. 292 del 15/12/2017' },
    { dal: 2019, tasso: 0.8, dm: 'DM 12 dicembre 2018', gu: 'GU n. 291 del 15/12/2018' },
    { dal: 2020, tasso: 0.05, dm: 'DM 12 dicembre 2019', gu: 'GU n. 293 del 14/12/2019' },
    { dal: 2021, tasso: 0.01, dm: 'DM 11 dicembre 2020', gu: 'GU n. 310 del 15/12/2020' },
    { dal: 2022, tasso: 1.25, dm: 'DM 13 dicembre 2021', gu: 'GU n. 297 del 15/12/2021' },
    { dal: 2023, tasso: 5, dm: 'DM 13 dicembre 2022', gu: 'GU n. 292 del 15/12/2022' },
    { dal: 2024, tasso: 2.5, dm: 'DM 29 novembre 2023', gu: 'GU n. 288 dell\'11/12/2023' },
    { dal: 2025, tasso: 2, dm: 'DM 10 dicembre 2024', gu: 'GU n. 294 del 16/12/2024' },
    { dal: 2026, tasso: 1.6, dm: 'DM 10 dicembre 2025', gu: 'GU n. 289 del 13/12/2025' },
    { dal: 2027, tasso: 3.4, dm: 'DM 14 dicembre 2026', gu: 'GU n. 291 del 15/12/2026' }
  ];
  var PRIMO = '1999-01-01', ULTIMO = '2027-12-31';
  var FOI = {"b1995":{"dal":"1996-01","v":[102.4,102.7,103.0,103.6,104.0,104.2,104.0,104.1,104.4,104.5,104.8,104.9,105.1,105.2,105.3,105.4,105.7,105.7,105.7,105.7,105.9,106.2,106.5,106.5,106.8,107.1,107.1,107.3,107.5,107.6,107.6,107.7,107.8,108.0,108.1,108.1,108.2,108.4,108.6,109.0,109.2,109.2,109.4,109.4,109.7,109.9,110.3,110.4,110.5,111.0,111.3,111.4,111.7,112.1,112.3,112.3,112.5,112.8,113.3,113.4,113.9,114.3,114.4,114.8,115.1,115.3,115.3,115.3,115.4,115.7,115.9,116.0,116.5,116.9,117.2,117.5,117.7,117.9,118.0,118.2,118.4,118.7,119.0,119.1,119.6,119.8,120.2,120.4,120.5,120.6,120.9,121.1,121.4,121.5,121.8,121.8,122.0,122.4,122.5,122.8,123.0,123.3,123.4,123.6,123.6,123.6,123.9,123.9,123.9,124.3,124.5,124.9,125.1,125.3,125.6,125.8,125.9,126.1,126.1,126.3,126.6,126.9,127.1,127.4,127.8,127.9,128.2,128.4,128.4,128.2,128.3,128.4,128.5,128.8,129.0,129.2,129.6,129.9,130.2,130.4,130.4,130.8,131.3,131.8,132.2,132.5,133.2,133.5,134.2,134.8,135.4,135.5,135.2,135.2,134.7,134.5,134.2,134.5,134.5,134.8,135.1,135.3,135.3,135.8,135.4,135.5,135.6,135.8,136.0,136.2,136.5,137.0,137.1,137.1,137.6,137.9,137.5,137.8,137.9,138.4]},"b2010":{"dal":"2011-01","v":[101.2,101.5,101.9,102.4,102.5,102.6,102.9,103.2,103.2,103.6,103.7,104.0,104.4,104.8,105.2,105.7,105.6,105.8,105.9,106.4,106.4,106.4,106.2,106.5,106.7,106.7,106.9,106.9,106.9,107.1,107.2,107.6,107.2,107.1,106.8,107.1,107.3,107.2,107.2,107.4,107.3,107.4,107.3,107.5,107.1,107.2,107.0,107.0,106.5,106.8,107.0,107.1,107.2,107.3,107.2,107.4,107.0,107.2,107.0,107.0]},"b2015":{"dal":"2016-01","v":[99.7,99.5,99.6,99.6,99.7,99.9,100.0,100.2,100.0,100.0,100.0,100.3,100.6,101.0,101.0,101.3,101.1,101.0,101.0,101.4,101.1,100.9,100.8,101.1,101.5,101.5,101.7,101.7,102.0,102.2,102.5,102.9,102.4,102.4,102.2,102.1,102.2,102.3,102.5,102.6,102.7,102.7,102.7,103.2,102.5,102.4,102.3,102.5,102.7,102.5,102.6,102.5,102.3,102.4,102.3,102.5,101.9,102.0,102.0,102.3,102.9,103.0,103.3,103.7,103.6,103.8,104.2,104.7,104.5,105.1,105.7,106.2,107.7,108.8,109.9,109.7,110.6,111.9,112.3,113.2,113.5,117.2,117.9,118.2,118.3,118.5,118.0,118.4,118.6,118.6,118.7,119.1,119.3,119.2,118.7,118.9,119.3,119.3,119.4,119.3,119.5,119.5,120.0,120.1,120.0,120.1,120.1,120.2,120.9,121.1,121.4,121.3,121.2,121.3,121.8,121.8,121.7,121.4,121.3,121.5]},"b2025":{"dal":"2026-01","v":[100.4,100.9,101.5,102.5,102.8,102.8,103.1,103.7,104.3,105.4,105.1]}};
  // Coefficienti di raccordo verso la base successiva (ISTAT).
  var RACCORDO = { b1995: 1.373, b2010: 1.071, b2015: 1.214, b2025: 1 };
  var ORDINE = ['b1995', 'b2010', 'b2015', 'b2025'];

  function mesi(ym) { var p = ym.split('-'); return +p[0] * 12 + (+p[1] - 1); }
  function ym(m) { var y = Math.floor(m / 12), mm = m % 12 + 1; return y + '-' + (mm < 10 ? '0' : '') + mm; }
  var ultimoIndice = (function () { var b = FOI.b2025; return ym(mesi(b.dal) + b.v.length - 1); })();

  // Indice del mese con la sua base.
  function indice(meseYm) {
    var m = mesi(meseYm);
    for (var i = 0; i < ORDINE.length; i++) {
      var b = FOI[ORDINE[i]], k = m - mesi(b.dal);
      if (k >= 0 && k < b.v.length) return { base: ORDINE[i], valore: b.v[k] };
    }
    return null;
  }
  // Coefficiente ISTAT tra due mesi: rapporto degli indici × raccordi tra le basi, in un unico passaggio, 3 decimali.
  function coefficiente(da, a) {
    var i1 = indice(da), i2 = indice(a);
    if (!i1 || !i2) return null;
    var c = i2.valore / i1.valore;
    for (var k = ORDINE.indexOf(i1.base); k < ORDINE.indexOf(i2.base); k++) c *= RACCORDO[ORDINE[k]];
    return Math.round(c * 1000 + 1e-9) / 1000;
  }
  function tasso(anno) { var t = null; for (var i = 0; i < TASSI.length; i++) if (TASSI[i].dal <= anno) t = TASSI[i]; return t; }

  function parse(s) { var p = String(s).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
  function iso(t) { return new Date(t).toISOString().slice(0, 10); }
  function cent(x) { return Math.round((x + 1e-9) * 100) / 100; }
  var GIORNO = 864e5;
  function meseIndice(d) { var m = d.slice(0, 7); return m > ultimoIndice ? ultimoIndice : m; }

  // o: capitale, dal, al ('AAAA-MM-GG'), modo: 'interessi' | 'rivalutazione' | 'entrambi'
  function calcola(o) {
    var C = Number(o.capitale) || 0, dal = o.dal, al = o.al, modo = o.modo || 'entrambi';
    if (!dal || !al) return { errore: 'Inserisci le due date.' };
    if (dal < PRIMO) return { errore: 'Il calcolo parte dal 1° gennaio 1999.' };
    if (al > ULTIMO) return { errore: 'Il tasso legale del 2028 non è ancora stato fissato: scegli una data finale entro il 31/12/2027.' };
    if (al <= dal) return { errore: 'La data finale deve essere successiva a quella iniziale.' };
    var righe = [], totInt = 0, t0 = parse(dal), tFine = parse(al), mDal = meseIndice(dal);
    var stimaIndice = al.slice(0, 7) > ultimoIndice;
    // Periodi (inizio escluso, fine inclusa) divisi per anno solare, perché il tasso cambia il 1° gennaio.
    while (t0 < tFine) {
      var anno = new Date(t0 + GIORNO).getUTCFullYear();
      var t1 = Math.min(Date.UTC(anno, 11, 31), tFine);
      var gg = Math.round((t1 - t0) / GIORNO);
      var ts = tasso(anno);
      var base = C, coef = null;
      if (modo === 'entrambi') { coef = coefficiente(mDal, meseIndice(iso(t1))); base = C * coef; }
      var interessi = modo === 'rivalutazione' ? 0 : cent(base * ts.tasso / 100 * gg / 365);
      totInt = cent(totInt + interessi);
      righe.push({ anno: anno, dal: iso(t0), al: iso(t1), giorni: gg, tasso: ts.tasso, decreto: ts.dm, gu: ts.gu, coefficiente: coef, base: cent(base), interessi: interessi });
      t0 = t1;
    }
    var coefFinale = modo === 'interessi' ? null : coefficiente(mDal, meseIndice(al));
    var rivalutato = coefFinale ? cent(C * coefFinale) : C;
    return {
      capitale: C, modo: modo, righe: righe, interessi: totInt,
      coefficiente: coefFinale, rivalutazione: coefFinale ? cent(rivalutato - C) : 0, capitaleRivalutato: rivalutato,
      totale: cent(rivalutato + totInt), meseIniziale: mDal, meseFinale: meseIndice(al), indiceStimato: stimaIndice, ultimoIndice: ultimoIndice
    };
  }
  return { TASSI: TASSI, FOI: FOI, RACCORDO: RACCORDO, indice: indice, coefficiente: coefficiente, tasso: tasso, calcola: calcola, ultimoIndice: ultimoIndice, PRIMO: PRIMO, ULTIMO: ULTIMO };
});
