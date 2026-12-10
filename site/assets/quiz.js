/* SinistroPro · quiz a passi: una domanda per schermata, barra «Domanda 3 di 8», avanti automatico
   alla risposta, Indietro, tastiera (frecce per scegliere, Invio o Avanti per proseguire).
   Le risposte restano nel browser: questo file non invia nulla.
   Uso: SPQuiz.mount(form, { result, onStart, onDone(answers), onBack, finishText, endowed, hints })
   Ogni domanda è un elemento [data-step] (di solito un fieldset con dei radio). */
(function () {
  var reduce = false;
  try { reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  var DELAY = reduce ? 120 : 380;

  function mount(form, opt) {
    opt = opt || {};
    var steps = [].slice.call(form.querySelectorAll('[data-step]'));
    var total = steps.length, cur = 0, started = false, arrowKey = false, timer = null, done = false;
    var resultEl = opt.result || null;

    form.classList.add('sq-on');
    var head = document.createElement('div');
    head.className = 'sq-head';
    head.innerHTML = '<div class="sq-meta"><button type="button" class="sq-back">← Indietro</button>' +
      '<span class="sq-count" aria-live="polite"></span></div>' +
      '<div class="sq-bar" role="progressbar" aria-label="Avanzamento" aria-valuemin="0" aria-valuemax="100"><span></span></div>' +
      '<p class="sq-hint" hidden></p>';
    form.insertBefore(head, form.firstChild);
    var back = head.querySelector('.sq-back'), count = head.querySelector('.sq-count'),
      bar = head.querySelector('.sq-bar'), fill = bar.querySelector('span'), hint = head.querySelector('.sq-hint');

    var nav = document.createElement('div');
    nav.className = 'sq-nav';
    nav.innerHTML = '<button type="submit" class="fs-btn fs-btn--primary sq-next">Avanti</button>';
    form.appendChild(nav);
    var next = nav.querySelector('.sq-next');

    function answered(s) { return !!s.querySelector('input:checked'); }
    function progress(n) {
      // endowed: aver aperto il test conta già come primo passo fatto
      var pct = opt.endowed ? (n + 1) / (total + 1) : n / total;
      pct = Math.max(pct, 0.04);
      fill.style.width = Math.round(pct * 100) + '%';
      bar.setAttribute('aria-valuenow', String(Math.round(pct * 100)));
    }
    function inView() {
      var r = form.getBoundingClientRect();
      if (r.top < 0 || r.top > window.innerHeight * 0.6) form.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
    }
    function focusStep(s) {
      var t = s.querySelector('input:checked') || s.querySelector('input');
      if (t) { try { t.focus({ preventScroll: true }); } catch (e) { t.focus(); } }
    }
    function show(n, dir, focus) {
      clearTimeout(timer);
      cur = n;
      steps.forEach(function (s, k) { s.hidden = k !== n; });
      var s = steps[n];
      s.classList.remove('sq-in-r', 'sq-in-l');
      if (dir && !reduce) { void s.offsetWidth; s.classList.add(dir > 0 ? 'sq-in-r' : 'sq-in-l'); }
      count.textContent = 'Domanda ' + (n + 1) + ' di ' + total;
      progress(n);
      back.classList.toggle('off', n === 0);
      back.disabled = n === 0;
      next.textContent = n === total - 1 ? (opt.finishText || 'Vedi il risultato') : 'Avanti';
      next.disabled = !answered(s);
      var h = opt.hints && opt.hints[n];
      hint.hidden = !h; hint.textContent = h || '';
      if (focus) focusStep(s);
      if (dir) inView();
    }
    function answers() {
      var out = {};
      steps.forEach(function (s) {
        var c = s.querySelector('input:checked');
        if (c) out[c.name] = c.value;
      });
      return out;
    }
    function finish() {
      if (steps.some(function (s) { return !answered(s); })) {
        for (var k = 0; k < total; k++) if (!answered(steps[k])) return show(k, -1, true);
      }
      done = true;
      fill.style.width = '100%';
      var delay = reduce ? 0 : 260;
      setTimeout(function () {
        form.hidden = true;
        if (opt.onDone) opt.onDone(answers());
        if (resultEl) {
          resultEl.hidden = false;
          resultEl.classList.remove('sq-in-r'); if (!reduce) { void resultEl.offsetWidth; resultEl.classList.add('sq-in-r'); }
          var t = resultEl.querySelector('[data-focus]') || resultEl;
          if (!t.hasAttribute('tabindex')) t.setAttribute('tabindex', '-1');
          try { t.focus({ preventScroll: true }); } catch (e) { t.focus(); }
          var r = resultEl.getBoundingClientRect();
          if (r.top < 0 || r.top > window.innerHeight * 0.5) resultEl.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
        }
      }, delay);
    }
    function advance() {
      if (!answered(steps[cur])) return;
      if (cur < total - 1) show(cur + 1, 1, true);
      else finish();
    }

    form.addEventListener('keydown', function (ev) {
      arrowKey = /^Arrow/.test(ev.key);
    });
    form.addEventListener('pointerdown', function () { arrowKey = false; });
    form.addEventListener('change', function (ev) {
      if (!ev.target || ev.target.type !== 'radio') return;
      var s = steps[cur];
      next.disabled = !answered(s);
      if (!started) { started = true; if (opt.onStart) opt.onStart(answers()); }
      var lab = ev.target.closest('label');
      if (lab && !reduce) { lab.classList.remove('sq-picked'); void lab.offsetWidth; lab.classList.add('sq-picked'); }
      // Con le frecce si sta ancora scegliendo: si prosegue con Invio o Avanti.
      if (arrowKey) return;
      clearTimeout(timer);
      timer = setTimeout(advance, DELAY);
    });
    form.addEventListener('submit', function (ev) { ev.preventDefault(); advance(); });
    back.addEventListener('click', function () { if (cur > 0) show(cur - 1, -1, true); });

    var api = {
      // dal risultato torna all'ultima domanda, con le risposte già date
      review: function () {
        done = false;
        if (opt.onBack) opt.onBack();
        if (resultEl) resultEl.hidden = true;
        form.hidden = false;
        show(total - 1, -1, true);
      },
      restart: function () {
        done = false;
        if (opt.onBack) opt.onBack();
        form.reset();
        if (resultEl) resultEl.hidden = true;
        form.hidden = false;
        show(0, -1, true);
      },
      answers: answers
    };
    if (resultEl) {
      resultEl.hidden = true;
      resultEl.addEventListener('click', function (ev) {
        var b = ev.target.closest && ev.target.closest('[data-sq]');
        if (!b) return;
        if (b.getAttribute('data-sq') === 'review') api.review();
        if (b.getAttribute('data-sq') === 'restart') api.restart();
      });
    }
    show(0, 0, false);
    return api;
  }

  window.SPQuiz = { mount: mount };
})();
