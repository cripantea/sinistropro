/* SinistroPro · Calcolo danno biologico per lesioni di lieve entità (micropermanenti, 1-9 punti).
   Fonti: art. 139 D.Lgs. 209/2005 (coefficienti c. 6, riduzione per età c. 1 lett. a, temporanea c. 1 lett. b,
   aumento fino al 20% c. 3); importi del DM MIMIT 20 luglio 2026 (GU n. 173 del 28/07/2026), in vigore da aprile 2026.
   Test: test.mjs nella stessa cartella. */
(function (root, factory) {
  var m = factory();
  if (typeof module === 'object' && module.exports) module.exports = m; else root.SPMicro = m;
})(this, function () {
  var VALORI = {
    punto: 988.45,          // valore del primo punto, DM 20/07/2026 art. 1 lett. a)
    giorno: 57.64,          // ogni giorno di inabilità assoluta, DM 20/07/2026 art. 1 lett. b)
    decreto: 'DM MIMIT 20 luglio 2026',
    gu: 'GU Serie Generale n. 173 del 28/07/2026',
    decorrenza: 'aprile 2026'
  };
  // Art. 139, comma 6: coefficiente moltiplicatore per punti da 1 a 9.
  var COEFF = [0, 1, 1.1, 1.2, 1.3, 1.5, 1.7, 1.9, 2.1, 2.3];

  function cent(x) { return Math.round((x + 1e-9) * 100) / 100; }
  function n(v, min, max) { v = Number(v); if (!isFinite(v)) v = 0; return Math.min(max, Math.max(min, v)); }

  // Riduzione dello 0,5% per ogni anno di età a partire dall'undicesimo (art. 139 c. 1 lett. a).
  function riduzioneEta(eta) { eta = Math.floor(n(eta, 0, 120)); return eta > 10 ? 0.005 * (eta - 10) : 0; }

  function calcola(o) {
    var punti = Math.round(n(o.punti, 0, 9));
    var eta = Math.floor(n(o.eta, 0, 120));
    var rid = riduzioneEta(eta);
    var valorePunto = punti ? VALORI.punto * COEFF[punti] * (1 - rid) : 0;
    var permanente = cent(valorePunto * punti);
    var g100 = n(o.g100, 0, 3650), g75 = n(o.g75, 0, 3650), g50 = n(o.g50, 0, 3650), g25 = n(o.g25, 0, 3650);
    var giorniEquivalenti = g100 + g75 * 0.75 + g50 * 0.5 + g25 * 0.25;
    var temporanea = cent(VALORI.giorno * giorniEquivalenti);
    var biologico = cent(permanente + temporanea);
    var pers = n(o.personalizzazione, 0, 20);
    var aumento = cent(biologico * pers / 100);
    var spese = cent(n(o.spese, 0, 1e9));
    return {
      punti: punti, eta: eta, coefficiente: COEFF[punti] || 0, riduzioneEta: rid,
      valorePunto: cent(valorePunto), permanente: permanente,
      giorniEquivalenti: giorniEquivalenti, temporanea: temporanea,
      dettaglioTemporanea: { g100: cent(g100 * VALORI.giorno), g75: cent(g75 * VALORI.giorno * 0.75), g50: cent(g50 * VALORI.giorno * 0.5), g25: cent(g25 * VALORI.giorno * 0.25) },
      biologico: biologico, personalizzazione: pers, aumento: aumento, spese: spese,
      totale: cent(biologico + aumento + spese)
    };
  }
  return { VALORI: VALORI, COEFF: COEFF, riduzioneEta: riduzioneEta, calcola: calcola };
});
