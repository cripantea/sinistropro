/* SinistroPro · /test-agenzia/: test a passi per il traffico Meta.
   Il risultato si calcola nel browser e si vede senza lasciare dati. Alla fine: prenotazione demo
   (booking.js, lo stesso della pagina /demo/) e, come alternativa, il modulo Fusion CRM già usato su /demo/.
   Eventi: quiz_start (QuizIniziato), quiz_complete (QuizCompletato), generate_lead (Lead) all'invio del
   modulo; la prenotazione manda già demo_booked (Schedule) da booking.js. */
(function () {
  var FORM_ID = 'cmvircutb000201pbnbbhiv4a';
  var QUIZ = 'test-agenzia';

  var TIPI = {
    agenzia: { nome: 'Agenzia assicurativa', perte: 'Per un\'agenzia: i sinistri di tutte le compagnie in un\'unica Board per stato, accanto al gestionale d\'agenzia che resta per polizze e titoli.' },
    broker: { nome: 'Broker', perte: 'Per un broker: i sinistri di tutti i clienti e di tutte le compagnie in un posto, con la scheda cliente che mostra tutti i suoi sinistri.' },
    infortunistica: { nome: 'Studio di infortunistica', perte: 'Per uno studio di infortunistica: gli stati della Board con i nomi del tuo studio, e WhatsApp ed email con l\'assistito dentro la pratica.' },
    perito: { nome: 'Perito', perte: 'Per un perito: incarichi, sopralluoghi e consegne con un promemoria, e documenti e foto in ogni pratica.' }
  };
  var DOLORI = {
    documenti: {
      nome: 'Cercare documenti, email e WhatsApp sparsi',
      costo: 'Ogni ricerca sembra di pochi minuti, ma si ripete su ogni pratica, ogni settimana, per ogni persona dello studio.',
      fix: 'In SinistroPro documenti, email e messaggi WhatsApp stanno dentro la pratica del sinistro: si aprono da lì, senza cercarli.'
    },
    clienti: {
      nome: 'Rispondere ai clienti che chiedono «a che punto è?»',
      costo: 'Ogni «a che punto è?» interrompe il lavoro e, quando la risposta non è pronta, diventa un «la richiamo io» in più da ricordare.',
      fix: 'In SinistroPro lo stato di ogni sinistro si legge in un colpo d\'occhio sulla Board, e l\'aggiornamento al cliente parte su WhatsApp dalla pratica.'
    },
    scadenze: {
      nome: 'Ricordarsi scadenze, solleciti e richiami',
      costo: 'Una scadenza ricordata tardi vuol dire un sollecito in ritardo, un cliente scontento o, nel caso peggiore, un termine perso.',
      fix: 'SinistroPro manda un promemoria prima di ogni scadenza e ogni mattina mostra l\'elenco delle pratiche da muovere oggi.'
    },
    persone: {
      nome: 'Capire chi sta seguendo cosa, e a che punto è',
      costo: 'Quando lo stato delle pratiche sta nella testa delle persone, ogni assenza ferma il lavoro e ogni domanda passa da una persona sola.',
      fix: 'In SinistroPro ogni pratica ha stato, note datate e prossima azione: chiunque in studio la apre e sa cosa fare.'
    }
  };
  var CONSIGLI = {
    Scadenze: 'Scadenze: dai a ogni pratica aperta una prossima azione con una data, e un avviso qualche giorno prima del termine.',
    Persone: 'Persone: lo stato di ogni pratica scritto nella pratica, non nella testa di chi la segue, così un collega può continuare.',
    Clienti: 'Clienti: lo stato di ogni sinistro leggibile in un posto solo, per rispondere subito invece di richiamare.',
    Informazioni: 'Informazioni: documenti, email e messaggi nello stesso posto della pratica, con categorie uguali per tutti.'
  };
  var PROFILI = {
    basso: { nome: 'il Regista', livello: 'basso', testo: 'Avete un metodo: le pratiche hanno una data e le informazioni si trovano. La sfida adesso è un\'altra: tenere questo ordine anche quando le pratiche crescono, arriva un collega nuovo o qualcuno manca per qualche giorno.' },
    medio: { nome: 'l\'Equilibrista', livello: 'medio', testo: 'Il vostro ufficio regge perché le persone giuste ricordano le cose al momento giusto. Funziona finché nessuno manca e il carico non cresce: il giorno che succede, è lì che una scadenza scivola senza che nessuno se ne accorga.' },
    alto: { nome: 'il Pompiere', livello: 'alto', testo: 'Le giornate se ne vanno a spegnere urgenze: telefonate, documenti da ritrovare, scadenze ricordate all\'ultimo. Non è un problema di impegno, anzi: è che il lavoro sta in troppi posti diversi, e ogni settimana questo costa ore.' }
  };
  // Stima dichiarata: sinistri aperti (valore medio della fascia scelta) × minuti a settimana per pratica.
  var VOLUMI = { pochi: 20, medi: 65, tanti: 200, moltissimi: 350 };
  var MINUTI = { '0': 2, '1': 4, '2': 6 };

  var stage = document.getElementById('stage');
  var form = document.getElementById('quiz');
  var out = document.getElementById('risultato');
  var caricati = false, ultimo = null;

  function $(id) { return document.getElementById(id); }
  function profilo(r) {
    var raw = ['q4', 'q5', 'q6', 'q7', 'q8'].reduce(function (t, k) { return t + (+r[k] || 0); }, 0);
    var punti = raw * 10;
    return { raw: raw, punti: punti, p: raw <= 3 ? PROFILI.basso : raw <= 6 ? PROFILI.medio : PROFILI.alto };
  }
  function ore(r) {
    var n = VOLUMI[r.volume] || 20, m = MINUTI[r.q7] || 4;
    return { n: n, m: m, h: Math.max(1, Math.round(n * m * 52 / 12 / 60)) };
  }
  function anima(el, fino) {
    var t0 = null, dur = 700;
    try { if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) { el.textContent = fino; return; } } catch (e) {}
    function f(t) { if (!t0) t0 = t; var k = Math.min(1, (t - t0) / dur); el.textContent = Math.round(fino * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(f); }
    requestAnimationFrame(f);
  }
  function carica(src) {
    var s = document.createElement('script');
    s.src = src; s.async = true;
    document.body.appendChild(s);
  }

  function mostra(r) {
    var x = profilo(r), p = x.p, t = TIPI[r.tipo] || TIPI.agenzia, d = DOLORI[r.dolore] || DOLORI.scadenze, o = ore(r);
    ultimo = { tipo: r.tipo, profilo: p.livello, punteggio: x.punti, dolore: r.dolore };
    stage.hidden = true;
    $('r-tipo').textContent = t.nome;
    $('r-profilo').textContent = p.nome;
    $('r-livello').textContent = '· ' + p.livello;
    anima($('r-punti'), x.punti);
    var meter = $('r-meter');
    meter.style.width = '0%';
    setTimeout(function () { meter.style.width = Math.max(x.punti, 3) + '%'; }, 60);
    $('r-testo').textContent = p.testo;
    $('r-dolore').textContent = d.nome;
    $('r-costo').textContent = d.costo;
    $('r-ore').textContent = o.h;
    $('r-stima').innerHTML = 'Stima fatta con le tue risposte: circa ' + o.n + ' sinistri aperti × ' + o.m + ' minuti a settimana per pratica, tra ricerche, telefonate e aggiornamenti. Con i tuoi numeri esatti: <a href="/strumenti/costo-sinistri-a-mano/">calcolatore del tempo</a>.';
    // Le due aree con il punteggio più alto; a pari merito vince l'ordine delle domande.
    var aree = {};
    form.querySelectorAll('fieldset[data-area]').forEach(function (fs) {
      var c = fs.querySelector('input:checked'); if (!c) return;
      aree[fs.dataset.area] = (aree[fs.dataset.area] || 0) + (+c.value);
    });
    var ordine = Object.keys(aree).filter(function (a) { return aree[a] > 0; }).sort(function (a, b) { return aree[b] - aree[a]; }).slice(0, 2);
    if (!ordine.length) ordine = ['Scadenze'];
    var ul = $('r-lista'); ul.innerHTML = '';
    ordine.forEach(function (a) { var li = document.createElement('li'); li.textContent = CONSIGLI[a]; ul.appendChild(li); });
    $('r-fix').textContent = d.fix;
    $('r-perte').textContent = t.perte;

    if (window.spEvent) window.spEvent('quiz_complete', { quiz: QUIZ, tipo: r.tipo, profilo: p.livello, punteggio: x.punti, dolore: r.dolore }, 'QuizCompletato', { content_name: 'Test ufficio sinistri', tipo: r.tipo, profilo: p.livello, punteggio: x.punti }, true);

    // Prenotazione e modulo si caricano solo a test finito: prima non servono.
    var host = $('fusion-form-' + FORM_ID);
    host.setAttribute('data-fusion-context', JSON.stringify({ test: QUIZ, tipo: t.nome, profilo: p.nome, punteggio: x.punti, dolore: d.nome }));
    if (!caricati) {
      caricati = true;
      $('booking').setAttribute('data-booking', '');
      carica('/assets/booking.js?v=20261212');
      var s = document.createElement('script');
      s.src = 'https://crm.fusionsoft.it/api/embed/form/' + FORM_ID; s.async = true;
      host.parentNode.appendChild(s);
    }
  }

  document.addEventListener('fusion-form:submitted', function (ev) {
    if (!ev.detail || ev.detail.formId !== FORM_ID) return;
    if (window.spEvent) window.spEvent('generate_lead', { source: QUIZ, profilo: ultimo ? ultimo.profilo : '' }, 'Lead', { content_name: 'Test ufficio sinistri' });
  });

  window.SPQuiz.mount(form, {
    result: out,
    endowed: true,
    finishText: 'Vedi il mio profilo',
    hints: [
      'La domanda più facile: si parte da qui.',
      'Serve a stimare quanto tempo è in gioco.',
      'Questa è la più importante.',
      'Ora 5 domande veloci sul vostro metodo.',
      'Siete oltre metà.',
      'Ancora 3 domande.',
      'Penultima.',
      'Ultima domanda: poi vedi il tuo profilo e il punteggio.'
    ],
    onStart: function (r) {
      if (window.spEvent) window.spEvent('quiz_start', { quiz: QUIZ, tipo: r.tipo || '' }, 'QuizIniziato', { content_name: 'Test ufficio sinistri', tipo: r.tipo || '' }, true);
    },
    onDone: mostra,
    onBack: function () { stage.hidden = false; }
  });
})();
