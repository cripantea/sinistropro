// Test dei termini del sinistro RC auto. Uso: node site/_stato/test-calcolatori/calcolatore-termini-sinistro.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolatore-termini-sinistro/calc.js', import.meta.url), 'utf8'), ctx);
const M = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };

t('art. 148: 30, 60 e 90 giorni', () => assert.deepEqual([30, 60, 90].map(k => M.TERMINI[k].giorni), [30, 60, 90]));
t('60 giorni dalla richiesta ricevuta il 01/12/2026 → 30/01/2027, sollecito 7 giorni prima', () => {
  const r = M.calcola({ dataSinistro: '2026-11-20', dataRichiesta: '2026-12-01', tipo: 60, preavviso: 7 });
  assert.equal(r.offerta, '2027-01-30'); assert.equal(r.avviso, '2027-01-23'); assert.equal(r.integrazioni, '2026-12-31');
  assert.equal(r.prescrizione, '2028-11-20'); assert.equal(r.prePrescrizione, '2028-08-20');
});
t('90 giorni per le lesioni, attraverso il cambio di anno', () => assert.equal(M.calcola({ dataSinistro: '2026-10-01', dataRichiesta: '2026-10-15', tipo: 90 }).offerta, '2027-01-13'));
t('sinistro del 29/02/2028: prescrizione come Date.setFullYear (01/03/2030)', () => assert.equal(M.calcola({ dataSinistro: '2028-02-29', dataRichiesta: '2028-03-01', tipo: 30 }).prescrizione, '2030-03-01'));
t('richiesta prima del sinistro: errore', () => assert.ok(M.calcola({ dataSinistro: '2026-05-10', dataRichiesta: '2026-05-01', tipo: 30 }).errore));
console.log(ok + ' controlli superati');
