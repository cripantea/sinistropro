/* SinistroPro · Termini del sinistro RC auto: offerta della compagnia, integrazioni e prescrizione ordinaria.
   Fonti: art. 148 D.Lgs. 209/2005 (commi 1 e 2: offerta entro 30, 60 o 90 giorni dalla richiesta completa; comma 5: integrazioni
   entro 30 giorni), art. 149 comma 6 (stessi termini nel risarcimento diretto), art. 145 (azione in giudizio dopo 60 o 90 giorni),
   art. 2947 c.c. (prescrizione di 2 anni per i danni da circolazione dei veicoli).
   Giorni di calendario. La prescrizione qui è quella ordinaria a 2 anni, senza interruzioni né proroghe per i festivi:
   per il calcolo completo c'è /strumenti/calcolo-prescrizione-sinistro/.
   Test: site/_stato/test-calcolatori/calcolatore-termini-sinistro.test.mjs */
(function (root, factory) {
  var m = factory();
  if (typeof module === 'object' && module.exports) module.exports = m; else root.SPTermini = m;
})(this, function () {
  var TERMINI = {
    30: { giorni: 30, nome: 'Danni a cose, modulo CAI firmato da entrambi i conducenti', norma: 'art. 148, comma 1, D.Lgs. 209/2005' },
    60: { giorni: 60, nome: 'Danni a cose, CAI firmato da uno solo o assente', norma: 'art. 148, comma 1, D.Lgs. 209/2005' },
    90: { giorni: 90, nome: 'Lesioni personali o decesso', norma: 'art. 148, comma 2, D.Lgs. 209/2005' }
  };
  var INTEGRAZIONI = 30, PRESCRIZIONE_ANNI = 2, GIORNO = 864e5;
  function parse(s) { var p = String(s).split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
  function iso(t) { return new Date(t).toISOString().slice(0, 10); }
  function piuGiorni(t, n) { return t + n * GIORNO; }

  // o: dataSinistro, dataRichiesta ('AAAA-MM-GG'), tipo (30, 60 o 90), preavviso (giorni prima del termine dell'offerta)
  function calcola(o) {
    if (!o.dataSinistro || !o.dataRichiesta) return { errore: 'Inserisci le due date.' };
    var sin = parse(o.dataSinistro), ric = parse(o.dataRichiesta);
    if (ric < sin) return { errore: 'La richiesta non può essere precedente al sinistro: controlla le date.' };
    var tipo = TERMINI[o.tipo] || TERMINI[60], pre = Math.max(0, Math.round(Number(o.preavviso) || 0));
    var offerta = piuGiorni(ric, tipo.giorni);
    var p = new Date(sin); p.setUTCFullYear(p.getUTCFullYear() + PRESCRIZIONE_ANNI);
    var pp = new Date(p.getTime()); pp.setUTCMonth(pp.getUTCMonth() - 3);
    return {
      tipo: tipo, offerta: iso(offerta), avviso: iso(piuGiorni(offerta, -pre)), integrazioni: iso(piuGiorni(ric, INTEGRAZIONI)),
      prescrizione: iso(p.getTime()), prePrescrizione: iso(pp.getTime())
    };
  }
  return { TERMINI: TERMINI, INTEGRAZIONI: INTEGRAZIONI, PRESCRIZIONE_ANNI: PRESCRIZIONE_ANNI, calcola: calcola };
});
