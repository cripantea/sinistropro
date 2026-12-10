// Test del simulatore classe di merito CU. Uso: node site/_stato/test-calcolatori/calcolo-classe-di-merito.test.mjs
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolo-classe-di-merito/calc.js', import.meta.url), 'utf8'), ctx);
const K = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };
// Tabella 1 del Reg. IVASS 58/2026 (GU n. 50 del 02/03/2026), uguale al Provv. IVASS 72/2018: righe ricopiate dal PDF.
const UFFICIALE = `1 1 3 6 9 12|2 1 4 7 10 13|3 2 5 8 11 14|4 3 6 9 12 15|5 4 7 10 13 16|6 5 8 11 14 17|7 6 9 12 15 18|8 7 10 13 16 18|9 8 11 14 17 18|10 9 12 15 18 18|11 10 13 16 18 18|12 11 14 17 18 18|13 12 15 18 18 18|14 13 16 18 18 18|15 14 17 18 18 18|16 15 18 18 18 18|17 16 18 18 18 18|18 17 18 18 18 18`;
t('tutte le 90 caselle della Tabella 1', () => {
  for (const riga of UFFICIALE.split('|')) {
    const [cl, ...dest] = riga.split(' ').map(Number);
    dest.forEach((d, s) => assert.equal(K.prossima(cl, s), d, `classe ${cl}, ${s} sinistri`));
  }
});
t('classe 14 (nuovo veicolo) con 1 sinistro → 16; senza sinistri → 13', () => {
  const r = K.calcola({ classe: 14, sinistri: 1 });
  assert.equal(r.classeDopo, 16); assert.equal(r.classeSenzaSinistri, 13); assert.equal(r.salto, 3); assert.equal(r.anniPerTornare, 2);
});
t('classe 1 con 2 sinistri → 6, poi un anno in meno per ogni anno senza sinistri', () => {
  const r = K.calcola({ classe: 1, sinistri: 2 });
  assert.equal(JSON.stringify(r.andamento), JSON.stringify([6, 5, 4, 3, 2, 1])); assert.equal(r.anniPerTornare, 5);
});
t('4 o più sinistri: colonna «4 sinistri o più»', () => assert.equal(K.calcola({ classe: 5, sinistri: 7 }).classeDopo, 16));
t('paritaria: sotto il 51% nessun malus, dal 51% conta come un sinistro', () => {
  assert.equal(K.calcola({ classe: 8, paritaria: 50 }).classeDopo, 7);
  const r = K.calcola({ classe: 8, paritaria: 100 });
  assert.equal(r.paritariaConta, true); assert.equal(r.classeDopo, 10);
});
console.log(`\n${ok} controlli superati`);
