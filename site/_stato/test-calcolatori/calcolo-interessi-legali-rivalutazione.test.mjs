// Test di interessi legali e rivalutazione. Uso: node site/_stato/test-calcolatori/calcolo-interessi-legali-rivalutazione.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolo-interessi-legali-rivalutazione/calc.js', import.meta.url), 'utf8'), ctx);
const I = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };

// Rivalutazione: esempi ufficiali ISTAT.
t('ISTAT, nota «Indice dei prezzi per le rivalutazioni monetarie», es. 3: gen 2009 → gen 2026 = 1,336', () => {
  assert.equal(I.indice('2009-01').valore, 134.2); assert.equal(I.indice('2026-01').valore, 100.4);
  assert.equal(I.coefficiente('2009-01', '2026-01'), 1.336);
});
t('DM MIMIT 20/07/2026: FOI aprile 2026 su aprile 2025 = +2,6%', () => assert.equal(I.coefficiente('2025-04', '2026-04'), 1.026));
t('ISTAT, comunicato FOI di ottobre 2026: +5,4% su ottobre 2025 e +6,5% su ottobre 2024', () => {
  assert.equal(I.indice('2026-10').valore, 105.4);
  assert.equal(Math.round((I.coefficiente('2025-10', '2026-10') - 1) * 1000) / 10, 5.4);
  assert.equal(Math.round((I.coefficiente('2024-10', '2026-10') - 1) * 1000) / 10, 6.5);
});
// Tassi: decreti MEF (note all'art. 1284 c.c. su Normattiva).
t('tassi legali dai decreti MEF', () => {
  assert.equal(I.tasso(2023).tasso, 5); assert.equal(I.tasso(2025).tasso, 2); assert.equal(I.tasso(2026).tasso, 1.6);
  assert.equal(I.tasso(2003).tasso, 3); assert.equal(I.tasso(2007).tasso, 2.5); assert.equal(I.tasso(2013).tasso, 2.5); assert.equal(I.tasso(2020).tasso, 0.05);
});
t('10.000 € per tutto il 2025 al 2% = 200 €', () => {
  const r = I.calcola({ capitale: 10000, dal: '2024-12-31', al: '2025-12-31', modo: 'interessi' });
  assert.equal(r.righe.length, 1); assert.equal(r.righe[0].giorni, 365); assert.equal(r.interessi, 200); assert.equal(r.totale, 10200);
});
t('10.000 € dal 30/06/2025 al 30/06/2026: 184 gg al 2% + 181 gg all\'1,6% = 100,82 + 79,34', () => {
  const r = I.calcola({ capitale: 10000, dal: '2025-06-30', al: '2026-06-30', modo: 'interessi' });
  assert.deepEqual(JSON.parse(JSON.stringify(r.righe.map(x => [x.anno, x.giorni, x.interessi]))), [[2025, 184, 100.82], [2026, 181, 79.34]]);
  assert.equal(r.interessi, 180.16);
});
t('5.000 € nel 2023 (anno al 5%): 500 € su 10.000 → 250 €', () => {
  assert.equal(I.calcola({ capitale: 5000, dal: '2022-12-31', al: '2023-12-31', modo: 'interessi' }).interessi, 250);
});
t('solo rivalutazione: 10.000 € da gennaio 2009 a gennaio 2026 = 13.360 € (coefficiente ISTAT 1,336)', () => {
  const r = I.calcola({ capitale: 10000, dal: '2009-01-15', al: '2026-01-15', modo: 'rivalutazione' });
  assert.equal(r.capitaleRivalutato, 13360); assert.equal(r.interessi, 0);
});
t('rivalutazione + interessi anno per anno: ogni anno sul capitale rivalutato a fine periodo', () => {
  const r = I.calcola({ capitale: 10000, dal: '2024-10-15', al: '2026-10-15', modo: 'entrambi' });
  const c25 = I.coefficiente('2024-10', '2025-12'), c26 = I.coefficiente('2024-10', '2026-10');
  assert.equal(r.righe[1].coefficiente, c25); assert.equal(r.righe[2].coefficiente, c26);
  assert.equal(r.righe[1].interessi, Math.round(10000 * c25 * 0.02 * 100) / 100);
  assert.equal(r.coefficiente, 1.065); assert.equal(r.capitaleRivalutato, 10650);
});
t('blocchi: prima del 1999, dopo il 31/12/2027 (tasso 2028 non ancora fissato), date invertite', () => {
  assert.ok(I.calcola({ capitale: 1, dal: '1998-05-01', al: '2000-01-01' }).errore);
  assert.ok(I.calcola({ capitale: 1, dal: '2026-01-01', al: '2028-01-01' }).errore);
  assert.ok(I.calcola({ capitale: 1, dal: '2026-01-02', al: '2026-01-01' }).errore);
});
t('mese oltre l\'ultimo indice pubblicato: usa l\'ultimo e lo segnala', () => {
  const r = I.calcola({ capitale: 1000, dal: '2026-01-10', al: '2026-12-20', modo: 'rivalutazione' });
  assert.equal(r.meseFinale, I.ultimoIndice); assert.equal(r.indiceStimato, true);
});
t('tasso 2027: 3,40% (DM 14 dicembre 2026, GU n. 291 del 15/12/2026) e indice novembre 2026 = 105,1', () => {
  assert.equal(I.tasso(2027).tasso, 3.4); assert.equal(I.tasso(2026).tasso, 1.6);
  assert.equal(I.ULTIMO, '2027-12-31'); assert.equal(I.indice('2026-11').valore, 105.1);
  const r = I.calcola({ capitale: 10000, dal: '2026-07-01', al: '2027-07-01', modo: 'interessi' });
  assert.ok(!r.errore); assert.equal(r.righe[r.righe.length - 1].tasso, 3.4);
});
console.log(`\n${ok} controlli superati`);
