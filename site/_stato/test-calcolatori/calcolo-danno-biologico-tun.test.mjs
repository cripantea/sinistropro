// Test del calcolo TUN. Uso: node site/_stato/test-calcolatori/calcolo-danno-biologico-tun.test.mjs
// Le celle qui sotto sono copiate dall'Allegato II del DM MIMIT 28/09/2026 (PDF su mimit.gov.it):
// [tabella, punti, età, importo in euro]; tabella: bio = solo danno biologico, min/med/max = con danno morale.
// (Al momento della pubblicazione il calcolo è stato confrontato con tutte le 36.400 celle del PDF: 0 differenze.)
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolo-danno-biologico-tun/calc.js', import.meta.url), 'utf8'), ctx);
const T = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };
const CELLE = [["bio",91,57,688039.0],["med",35,88,171322.0],["max",54,83,385704.0],["max",85,3,1329442.0],["bio",73,27,589476.0],["min",44,84,251897.0],["max",36,6,308144.0],["max",81,82,763078.0],["max",68,52,701048.0],["max",15,58,51955.0],["min",93,15,1349913.0],["bio",26,7,122909.0],["bio",50,71,244568.0],["bio",96,38,835796.0],["med",10,25,30293.0],["bio",73,16,625263.0],["max",40,69,254689.0],["bio",23,23,92490.0],["max",64,52,633591.0],["med",32,74,162087.0],["min",48,58,349366.0],["med",94,53,1140144.0],["min",79,44,883449.0],["med",69,45,726457.0],["med",68,63,631425.0],["med",77,15,1031042.0],["max",96,9,1562268.0],["bio",51,62,268563.0],["med",51,39,452040.0],["bio",48,97,190535.0],["max",77,63,800888.0],["med",11,35,34177.0],["med",12,29,41009.0],["max",29,90,126619.0],["min",23,4,134816.0],["med",29,61,149628.0],["bio",10,1,27259.0],["bio",100,100,586485.0],["bio",50,1,368880.0],["bio",44,63,209632.0],["bio",44,90,173695.0],["max",25,1,169566.0],["max",85,1,1342870.0],["max",90,1,1469872.0],["min",10,1,32983.0],["med",30,40,180953.0]];
t(`${CELLE.length} celle ufficiali dell'Allegato II`, () => {
  for (const [tab, p, a, v] of CELLE) {
    const x = tab === 'bio' ? T.biologico(p, a) : T.biologico(p, a) + T.morale(tab, p, a);
    assert.equal(x, v, `${tab} ${p} punti, ${a} anni`);
  }
});
t('tavola 1.B: età 1 = 1,0; età 40 = 0,81; età 100 = 0,542', () => { assert.equal(T.D[0], 1); assert.equal(T.D[39], 0.81); assert.equal(T.D[99], 0.542); });
t('valore del punto a 10 punti = 2.725,88 € (988,45 × 2,75773, tavola 1.A del DPR 12/2025)', () => assert.equal(T.A[0], 2725.88));
t('esempio: 25 punti, 40 anni, morale medio, 30 gg al 100%', () => {
  const r = T.calcola({ punti: 25, eta: 40, morale: 'med', g100: 30 });
  // Allegato II, 25 punti e 40 anni: tabella 1 = 96.183 €; tabella 2.B (morale medio) = 132.540 €.
  // Temporanea: 30 × 57,64 = 1.729,20 €, più il 45% (metà della forbice 30-60% dell'art. 3 c. 2 DPR) = 778,14 €.
  assert.equal(r.biologico, 96183); assert.equal(r.tabella.med, 132540); assert.equal(r.temporanea, 1729.2); assert.equal(r.moraleTemporanea, 778.14);
  assert.equal(r.totale, 135047.34);
});
t('personalizzazione: massimo 30% sul danno biologico permanente', () => {
  const r = T.calcola({ punti: 10, eta: 1, personalizzazione: 45 });
  assert.equal(r.personalizzazione, 30); assert.equal(r.aumento, 8177.7);
});
t('si applica solo ai sinistri dopo il 05/03/2025 (art. 5 DPR 12/2025)', () => {
  assert.equal(T.applicabile('2025-03-05'), false); assert.equal(T.applicabile('2025-03-06'), true); assert.equal(T.applicabile('2024-12-01'), false);
});
console.log(`\n${ok} controlli superati`);
