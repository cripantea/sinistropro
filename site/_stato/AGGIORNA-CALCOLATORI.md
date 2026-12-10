# Aggiornare i calcolatori di sinistropro.it

Runbook per l'agente che aggiorna i valori ufficiali. La cartella `site/_stato` non viene pubblicata (rsync la esclude).

## Regola d'oro

I numeri vivono **solo** nei `calc.js`. Tutto il resto (esempi, tabelle, risposta rapida, FAQ, JSON-LD, `dati.json`, pagine statiche, `llms.txt`, `llms-full.txt`, sitemap) si rigenera con un comando:

```sh
node site/_stato/genera-calcolatori.mjs
```

Se termina con «DA SISTEMARE A MANO» (codice di uscita 2), un valore nuovo non compare nelle parti scritte a mano della pagina: correggile (vedi tabella sotto) e rilancia.
Mai scrivere un importo a mano in un blocco `<!-- gen:… -->`: viene sovrascritto.

## Dove sta ogni valore

| Strumento | Valore | File da modificare | Fonte ufficiale | Quando cambia |
|---|---|---|---|---|
| calcolo-danno-biologico-micropermanenti | primo punto, euro al giorno, decreto, GU, decorrenza (`VALORI`); coefficienti (`COEFF`, art. 139 c. 6, cambiano solo per legge) | `site/strumenti/calcolo-danno-biologico-micropermanenti/calc.js` | DM MIMIT annuale «danno biologico di lieve entità – aggiornamento importi»: https://www.mimit.gov.it/it/normativa/decreti-ministeriali (cerca «lieve entità»); GU; testo art. 139: https://www.normattiva.it/uri-res/N2Ls?urn:nir:stato:decreto.legislativo:2005-09-07;209~art139 | un decreto all'anno, di solito pubblicato in estate con decorrenza da aprile |
| calcolo-danno-biologico-tun | `A` (valore del punto 10-100), `D` (demoltiplicatori per età), `B`/`PCT` (danno morale), eccezioni di arrotondamento, `VALORI` (decreto, GU, decorrenza, euro al giorno) | `site/strumenti/calcolo-danno-biologico-tun/calc.js` | DM MIMIT annuale «danno non patrimoniale per lesioni di non lieve entità – aggiornamento importi», Allegato I (tavola 1.B) e Allegato II (tabelle 1, 2.A, 2.B, 2.C) | un decreto all'anno (2026: DM 28/09/2026); l'euro al giorno segue il DM delle micropermanenti |
| calcolo-interessi-legali-rivalutazione | tasso legale (`TASSI`, aggiungere `{ dal: 2027, tasso: …, dm: …, gu: … }`), `ULTIMO` (ultima data calcolabile, es. `'2027-12-31'`) | `site/strumenti/calcolo-interessi-legali-rivalutazione/calc.js` | decreto MEF in GU **entro il 15 dicembre** di ogni anno (art. 1284 c.c.): https://www.gazzettaufficiale.it e note all'art. 1284 su Normattiva | ogni anno, entro il 15/12 |
| calcolo-interessi-legali-rivalutazione | indice FOI senza tabacchi (`FOI.b2025.v`, aggiungere il valore del nuovo mese in fondo) | stesso `calc.js` | ISTAT, banca dati https://esploradati.istat.it/ (flusso FOI senza tabacchi) e https://www.istat.it/notizia/indice-dei-prezzi-per-le-rivalutazioni-monetarie/ | ogni mese, circa a metà del mese successivo |
| calcolo-prescrizione-sinistro | termini (`TIPI`, `REATI`), festività (`festivo`) | `site/strumenti/calcolo-prescrizione-sinistro/calc.js` | codice civile artt. 2943-2963 e codice penale art. 157 su Normattiva; leggi sulle festività | solo se cambia la legge |
| calcolo-classe-di-merito | `TABELLA` (Tabella 1) | `site/strumenti/calcolo-classe-di-merito/calc.js` | Regolamento IVASS n. 58/2026, Tabella 1 (GU n. 50 del 02/03/2026); https://www.ivass.it (normativa, regolamenti) | solo con un nuovo regolamento IVASS |
| calcolatore-termini-sinistro | `TERMINI` (30/60/90), `INTEGRAZIONI`, `PRESCRIZIONE_ANNI` | `site/strumenti/calcolatore-termini-sinistro/calc.js` | artt. 145, 148, 149 D.Lgs. 209/2005 su Normattiva | solo se cambia la legge |

### Cosa fa il generatore (non toccare a mano)

- `site/strumenti/<strumento>/index.html`, blocchi `<!-- gen:jsonld -->` (JSON-LD WebApplication, HowTo, FAQPage, Dataset, BreadcrumbList con `dateModified`), `<!-- gen:risposta -->` (risposta rapida e «Valori aggiornati al»), `<!-- gen:corpo -->` (come si calcola, esempi, tabelle con caption, domande, dati e link). Aggiorna anche la data «Controllato il …» in fondo alla pagina.
- `site/strumenti/<strumento>/dati.json`.
- `site/strumenti/calcolo-danno-biologico-micropermanenti/<N>-punti-<E>-anni/index.html` (63 pagine: 1-9 punti × 20-80 anni ogni 10; 1 punto = `1-punto-<E>-anni`). Le combinazioni non più generate vengono cancellate.
- `site/sitemap.xml` (blocco `<!-- gen:calcolatori -->` e `lastmod` delle pagine strumento), `site/llms.txt` (blocchi `gen:elenco` e `gen:dettaglio`), tutto `site/llms-full.txt`.

### Cosa resta scritto a mano (controllare dopo ogni cambio)

In ogni `index.html`, fuori dai blocchi generati: `<title>`, `meta description`, `og:title`/`og:description`, il paragrafo `fs-lead` in alto, la nota `fs-result__note` nel riquadro del risultato, i testi dei `<option>` del modulo, la riga «Fonti» in fondo (link ai PDF dei decreti). Per micropermanenti e interessi il generatore avvisa se il valore nuovo manca da queste parti.
Nel generatore (`site/_stato/genera-calcolatori.mjs`) ci sono i testi, le URL delle fonti (`fonti`, `introCome`) e le date degli esempi: se esce un nuovo decreto aggiorna lì l'URL del PDF/pagina MIMIT.

## Procedura

1. Leggi il nuovo atto ufficiale (decreto in GU o tabella ISTAT). Non usare siti terzi come fonte; se un valore non è verificabile, non inserirlo.
2. Modifica solo il `calc.js` dello strumento (valori e commento in testa con decreto, GU e decorrenza).
3. Aggiorna i test in `site/_stato/test-calcolatori/<strumento>.test.mjs` con almeno un caso preso dal testo ufficiale (per la TUN: celle del PDF).
4. In `genera-calcolatori.mjs` metti `AGGIORNATO` alla data di oggi (`AAAA-MM-GG`); se cambia il decreto aggiorna l'URL della fonte.
5. Rigenera: `node site/_stato/genera-calcolatori.mjs`. Correggi le parti a mano segnalate.
6. Test: `for f in site/_stato/test-calcolatori/*.test.mjs; do node "$f" || exit 1; done`
7. Controllo visivo: `python3 -m http.server -d site 8931` e apri gli strumenti; verifica che i risultati dei link «Apri questo calcolo» coincidano con gli esempi.
8. Commit in italiano, `git pull --rebase origin main`, push su `main`: il workflow `.github/workflows/sito.yml` pubblica. Se fallisce per un errore di rete: `gh run rerun <id>`.
9. Verifica in produzione senza JavaScript: `curl -s https://sinistropro.it/strumenti/<strumento>/ | grep "Risposta rapida"` e `curl -s https://sinistropro.it/strumenti/<strumento>/dati.json | head`.

## Calendario

- **Entro il 15 dicembre**: tasso legale dell'anno dopo (MEF). Finché non esce, il calcolatore si ferma al 31/12 dell'anno in corso e la pagina lo dice.
- **Ogni mese (metà mese)**: nuovo indice FOI ISTAT.
- **Ogni anno (decreti MIMIT, di solito tra luglio e ottobre, decorrenza aprile)**: micropermanenti e TUN.
- **Quando IVASS cambia il regolamento bonus-malus**: classe di merito.
- **Gennaio di ogni anno**: controllare le festività dell'anno per la prescrizione.

## Link con i parametri (non cambiare i nomi: sono pubblicati in llms.txt)

- micropermanenti: `punti, eta, giorni_100, giorni_75, giorni_50, giorni_25, personalizzazione, spese`
- TUN: `punti, eta, data, giorni_100, giorni_75, giorni_50, giorni_25, morale (no|min|med|max), personalizzazione`
- interessi: `importo, dal, al, modo (entrambi|interessi|rivalutazione)`
- prescrizione: `tipo (rc-auto|illecito|polizza|vita), data, reato, anni_reato, interruzioni (date separate da virgola)`
- classe di merito: `classe, sinistri (0-3), paritaria (0|50|51)`
- termini: `data_sinistro, data_richiesta, tipo (30|60|90), preavviso`

La lettura dei parametri è in `site/assets/calcolatori.js` (`SPC.daUrl`, `SPC.link`, `SPC.bottoneLink`) e nello script in fondo a ogni pagina.
