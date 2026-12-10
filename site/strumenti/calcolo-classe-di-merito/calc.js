/* SinistroPro · Simulatore della classe di merito CU (bonus-malus RC auto).
   Fonte: Regolamento IVASS n. 58 del 10 febbraio 2026 (GU n. 50 del 02/03/2026), art. 5 e Tabella 1
   «Criteri di attribuzione della classe di CU»: stessa tabella del Provvedimento IVASS n. 72/2018 e del Reg. IVASS n. 9/2015,
   che il Reg. 58/2026 ha sostituito mantenendo le regole evolutive.
   Responsabilità paritaria (art. 5 c. 4): nessun malus, ma la quota si annota; quando nell'ultimo quinquennio
   il cumulo raggiunge almeno il 51% si applica il malus (qui: conta come un sinistro con responsabilità principale).
   Test: test.mjs nella stessa cartella. */
(function (root, factory) {
  var m = factory();
  if (typeof module === 'object' && module.exports) module.exports = m; else root.SPClasse = m;
})(this, function () {
  // TABELLA[classe di provenienza] = classe di assegnazione con 0, 1, 2, 3, 4 o più sinistri.
  var TABELLA = {
    1: [1, 3, 6, 9, 12], 2: [1, 4, 7, 10, 13], 3: [2, 5, 8, 11, 14], 4: [3, 6, 9, 12, 15], 5: [4, 7, 10, 13, 16],
    6: [5, 8, 11, 14, 17], 7: [6, 9, 12, 15, 18], 8: [7, 10, 13, 16, 18], 9: [8, 11, 14, 17, 18], 10: [9, 12, 15, 18, 18],
    11: [10, 13, 16, 18, 18], 12: [11, 14, 17, 18, 18], 13: [12, 15, 18, 18, 18], 14: [13, 16, 18, 18, 18],
    15: [14, 17, 18, 18, 18], 16: [15, 18, 18, 18, 18], 17: [16, 18, 18, 18, 18], 18: [17, 18, 18, 18, 18]
  };
  function n(v, min, max) { v = Math.round(Number(v)); if (!isFinite(v)) v = min; return Math.min(max, Math.max(min, v)); }
  function prossima(classe, sinistri) { return TABELLA[n(classe, 1, 18)][n(sinistri, 0, 4)]; }

  // Anni senza sinistri per arrivare (o scendere sotto) alla classe obiettivo.
  function anniPer(da, obiettivo) { var k = 0; while (da > obiettivo && k < 30) { da = prossima(da, 0); k++; } return k; }

  // o: classe (1-18), sinistri con responsabilità principale nel periodo di osservazione, paritaria = quota cumulata (%) nei 5 anni
  function calcola(o) {
    var classe = n(o.classe, 1, 18), sinistri = n(o.sinistri, 0, 10), par = Math.max(0, Number(o.paritaria) || 0);
    var paritariaConta = par >= 51;
    var effettivi = Math.min(4, sinistri + (paritariaConta ? 1 : 0));
    var dopo = prossima(classe, effettivi);
    var senza = prossima(classe, 0);
    var anni = [dopo];
    while (anni.length < 6) anni.push(prossima(anni[anni.length - 1], 0));
    var ritorno = anniPer(dopo, classe);
    return { classe: classe, sinistri: sinistri, paritaria: par, paritariaConta: paritariaConta, sinistriConteggiati: effettivi,
      classeDopo: dopo, classeSenzaSinistri: senza, salto: dopo - senza, andamento: anni, anniPerTornare: ritorno };
  }
  return { TABELLA: TABELLA, prossima: prossima, anniPer: anniPer, calcola: calcola };
});
