// Test della prescrizione. Uso: node site/_stato/test-calcolatori/calcolo-prescrizione-sinistro.test.mjs
// Gli esempi applicano il testo degli artt. 2943, 2945, 2947, 2952 e 2963 c.c. e 157 c.p. (Normattiva).
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
const ctx = { module: { exports: {} } };
vm.runInNewContext(readFileSync(new URL('../../strumenti/calcolo-prescrizione-sinistro/calc.js', import.meta.url), 'utf8'), ctx);
const P = ctx.module.exports;
let ok = 0;
const t = (nome, fn) => { fn(); ok++; console.log('ok -', nome); };
const J = x => JSON.parse(JSON.stringify(x));

t('Pasqua: 5/4/2026, 28/3/2027, 16/4/2028 (calendario ufficiale)', () => {
  assert.equal(P.pasqua(2026), '2026-04-05'); assert.equal(P.pasqua(2027), '2027-03-28'); assert.equal(P.pasqua(2028), '2028-04-16');
});
t('RC auto, sinistro 10/06/2024: 2 anni → 10/06/2026 (art. 2947 c. 2)', () => assert.equal(P.calcola({ tipo: 'rc-auto', dataFatto: '2024-06-10' }).scadenza, '2026-06-10'));
t('scadenza di domenica 15/03/2026 → lunedì 16/03/2026 (art. 2963 c. 3)', () => {
  const r = P.calcola({ tipo: 'rc-auto', dataFatto: '2024-03-15' });
  assert.equal(r.scadenza, '2026-03-16'); assert.equal(r.proroghe.length, 1);
});
t('fatto illecito non stradale, 4/10/2021: 5 anni → 4/10/2026 è festivo (L. 151/2025) e domenica → 5/10/2026', () => {
  assert.equal(P.calcola({ tipo: 'illecito', dataFatto: '2021-10-04' }).scadenza, '2026-10-05');
});
t('29 febbraio: il termine si compie l\'ultimo giorno di febbraio', () => assert.equal(P.calcola({ tipo: 'polizza', dataFatto: '2024-02-29' }).scadenza, '2026-02-28'));
t('interruzione: nuovo periodo di 2 anni dalla data dell\'atto (art. 2945 c. 1); atto tardivo non interrompe', () => {
  const r = P.calcola({ tipo: 'rc-auto', dataFatto: '2023-01-20', interruzioni: ['2024-11-12', '2027-06-01'] });
  assert.equal(r.scadenza, '2026-11-12');
  assert.equal(J(r.passi).map(p => p.tipo).join(','), 'inizio,interruzione,tardiva');
  const s = P.calcola({ tipo: 'rc-auto', dataFatto: '2020-01-20', interruzioni: ['2023-06-01'] });
  assert.equal(s.scadenza, '2022-01-20'); assert.equal(J(s.passi)[1].tipo, 'tardiva');
});
t('reato: lesioni colpose → 6 anni; omicidio stradale → 14 anni (art. 157 c.p.)', () => {
  assert.equal(P.calcola({ tipo: 'rc-auto', dataFatto: '2024-06-10', reato: 'lesioni' }).scadenza, '2030-06-10');
  assert.equal(P.calcola({ tipo: 'rc-auto', dataFatto: '2024-06-10', reato: 'omicidio-stradale' }).scadenza, '2038-06-10');
});
t('polizza vita: 10 anni; il reato non cambia i termini contrattuali', () => {
  assert.equal(P.calcola({ tipo: 'vita', dataFatto: '2020-07-07', reato: 'lesioni' }).anni, 10);
});
t('Lunedì dell\'Angelo festivo: 6/4/2026', () => assert.equal(P.festivo('2026-04-06'), 'Lunedì dell\'Angelo'));
console.log(`\n${ok} controlli superati`);
