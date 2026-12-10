// Test del calcolo micropermanenti. Uso: node site/_stato/test-calcolatori/calcolo-danno-biologico-micropermanenti.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolo-danno-biologico-micropermanenti/calc.js', import.meta.url), 'utf8'), ctx);
const M = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };

t('valori del DM 20/07/2026 (PDF MIMIT): 988,45 € e 57,64 €', () => {
  assert.equal(M.VALORI.punto, 988.45); assert.equal(M.VALORI.giorno, 57.64);
});
t('coefficienti dell\'art. 139 c. 6', () => assert.deepEqual(JSON.parse(JSON.stringify(M.COEFF)), [0, 1, 1.1, 1.2, 1.3, 1.5, 1.7, 1.9, 2.1, 2.3]));
// Esempio pubblicato da MioLegale (miolegale.it/calcolo/lesioni-micropermanenti, valori 2026):
// 40 anni, 3 punti, 10 gg al 100%, 20 gg al 50%, 15 gg al 25% → permanente 3.024,66; temporanea 1.368,95; totale 4.393,61.
t('esempio MioLegale 2026: 40 anni, 3 punti', () => {
  const r = M.calcola({ eta: 40, punti: 3, g100: 10, g50: 20, g25: 15 });
  assert.equal(r.riduzioneEta, 0.15); assert.equal(r.valorePunto, 1008.22);
  assert.equal(r.permanente, 3024.66); assert.equal(r.temporanea, 1368.95); assert.equal(r.totale, 4393.61);
});
t('inabilità parziale MioLegale: 75% = 43,23; 50% = 28,82; 25% = 14,41 al giorno', () => {
  const r = M.calcola({ g75: 1, g50: 1, g25: 1 });
  assert.equal(r.dettaglioTemporanea.g75, 43.23); assert.equal(r.dettaglioTemporanea.g50, 28.82); assert.equal(r.dettaglioTemporanea.g25, 14.41);
});
// Esempi ricavati dal testo dell'art. 139 con i valori del DM:
t('1 punto a 10 anni: nessuna riduzione → 988,45', () => assert.equal(M.calcola({ eta: 10, punti: 1 }).permanente, 988.45));
t('1 punto a 11 anni: riduzione 0,5% → 983,51', () => assert.equal(M.calcola({ eta: 11, punti: 1 }).permanente, 983.51)); // 988,45 × 0,995
t('9 punti a 30 anni: 988,45 × 2,3 × 0,90 × 9 = 18.414,82', () => assert.equal(M.calcola({ eta: 30, punti: 9 }).permanente, 18414.82));
t('aumento del 20% su permanente + temporanea, poi spese', () => {
  const r = M.calcola({ eta: 40, punti: 3, g100: 10, g50: 20, g25: 15, personalizzazione: 20, spese: 100 });
  assert.equal(r.aumento, 878.72); assert.equal(r.totale, 5372.33);
});
t('limiti: personalizzazione oltre 20% e punti oltre 9 vengono riportati al massimo', () => {
  const r = M.calcola({ eta: 5, punti: 12, personalizzazione: 50 });
  assert.equal(r.punti, 9); assert.equal(r.personalizzazione, 20);
});
console.log(`\n${ok} controlli superati`);
