/* Prenotazione demo in stile Calendly, sopra l'API pubblica del calendario "Demo SinistroPro" su Fusion CRM.
   Mostra oggi e i prossimi 3 giorni lavorativi; il resto lo decide il CRM (orari, impegni Google, preavviso). */
(function () {
  var API = 'https://crm.fusionsoft.it/api/prenota/cmvj7gm94000801loys23zc9a';
  var WORKDAYS_AHEAD = 3;
  var WD = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
  var WD_SHORT = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];
  var MONTHS = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  function todayISO() {
    var d = new Date();
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
  }
  function dayLabel(day) {
    var p = day.day.split('-');
    return WD[day.weekday] + ' ' + Number(p[2]) + ' ' + MONTHS[Number(p[1]) - 1];
  }
  // Oggi (se ha orari) più i prossimi 3 giorni lavorativi.
  function pickDays(days) {
    var today = todayISO(), out = [], ahead = 0;
    for (var i = 0; i < days.length; i++) {
      var d = days[i];
      if (d.weekday === 0 || d.weekday === 6) continue;
      if (d.day === today) { if (d.slots.length) out.push(d); continue; }
      if (ahead >= WORKDAYS_AHEAD) break;
      ahead++;
      out.push(d);
    }
    return out;
  }

  function mount(root) {
    var state = { days: [], dayIdx: 0, slot: null, step: 'pick' };

    var card = el('div', 'bk');
    var side = el('aside', 'bk-side');
    var who = el('div', 'bk-who');
    who.appendChild(el('span', 'bk-avatar', 'LP'));
    var whoTxt = el('div');
    whoTxt.appendChild(el('span', 'bk-name', 'Luca Pantea'));
    whoTxt.appendChild(el('span', 'bk-role', 'SinistroPro'));
    who.appendChild(whoTxt);
    side.appendChild(who);
    side.appendChild(el('h3', 'bk-title', 'Demo SinistroPro'));
    var meta = el('ul', 'bk-meta');
    [['bk-i-clock', '20 minuti'], ['bk-i-video', 'Videochiamata, il link arriva via email'], ['bk-i-globe', 'Ora italiana']].forEach(function (m) {
      var li = el('li', m[0], m[1]); meta.appendChild(li);
    });
    side.appendChild(meta);
    side.appendChild(el('p', 'bk-desc', 'Ti mostro SinistroPro sulle tue pratiche: la Board con tutti i sinistri, la scheda completa e i promemoria sulle scadenze. Se puoi, tieni a portata di mano 2 o 3 sinistri veri.'));
    var chosen = el('p', 'bk-chosen'); chosen.hidden = true;
    side.appendChild(chosen);

    var main = el('div', 'bk-main');
    card.appendChild(side);
    card.appendChild(main);
    root.innerHTML = '';
    root.appendChild(card);

    function renderPick() {
      main.innerHTML = '';
      chosen.hidden = true;
      main.appendChild(el('h4', 'bk-h', 'Scegli giorno e ora'));
      if (!state.days.length) {
        main.appendChild(el('p', 'bk-empty', 'Nei prossimi giorni non ci sono orari liberi. Lasciaci il numero qui sotto e ti scriviamo noi.'));
        return;
      }
      var tabs = el('div', 'bk-days');
      state.days.forEach(function (d, i) {
        var b = el('button', 'bk-day' + (i === state.dayIdx ? ' on' : ''));
        b.type = 'button';
        b.disabled = !d.slots.length;
        var p = d.day.split('-');
        b.appendChild(el('span', 'bk-day-wd', d.day === todayISO() ? 'oggi' : WD_SHORT[d.weekday]));
        b.appendChild(el('strong', null, String(Number(p[2]))));
        b.appendChild(el('span', 'bk-day-n', d.slots.length ? d.slots.length + ' orari' : 'pieno'));
        b.addEventListener('click', function () { state.dayIdx = i; state.slot = null; renderPick(); });
        tabs.appendChild(b);
      });
      main.appendChild(tabs);
      var day = state.days[state.dayIdx];
      main.appendChild(el('p', 'bk-dayname', dayLabel(day)));
      var list = el('div', 'bk-slots');
      day.slots.forEach(function (s) {
        var row = el('div', 'bk-slot-row');
        var b = el('button', 'bk-slot' + (state.slot && state.slot.start === s.start ? ' on' : ''), s.time);
        b.type = 'button';
        b.addEventListener('click', function () { state.slot = { start: s.start, time: s.time, day: day }; renderPick(); });
        row.appendChild(b);
        if (state.slot && state.slot.start === s.start) {
          var next = el('button', 'bk-next', 'Avanti');
          next.type = 'button';
          next.addEventListener('click', function () { state.step = 'form'; renderForm(); });
          row.appendChild(next);
        }
        list.appendChild(row);
      });
      main.appendChild(list);
    }

    function field(label, name, type, required, placeholder) {
      var w = el('label', 'bk-field');
      w.appendChild(el('span', null, label + (required ? ' *' : '')));
      var i = type === 'textarea' ? el('textarea') : el('input');
      if (type !== 'textarea') i.type = type;
      i.name = name; i.id = 'bk-' + name; i.required = !!required;
      if (placeholder) i.placeholder = placeholder;
      w.appendChild(i);
      return w;
    }

    function renderForm(errorMsg) {
      main.innerHTML = '';
      chosen.hidden = false;
      chosen.textContent = dayLabel(state.slot.day) + ', ore ' + state.slot.time;
      var back = el('button', 'bk-back', '← Cambia orario');
      back.type = 'button';
      back.addEventListener('click', function () { state.step = 'pick'; renderPick(); });
      main.appendChild(back);
      main.appendChild(el('h4', 'bk-h', 'I tuoi dati'));
      var f = el('form', 'bk-form');
      f.appendChild(field('Nome e cognome', 'name', 'text', true));
      f.appendChild(field('Email', 'email', 'email', true));
      f.appendChild(field('Telefono', 'phone', 'tel', true, 'Per avvisarti su WhatsApp se cambia qualcosa'));
      f.appendChild(field('Agenzia e quanti sinistri aperti gestite', 'notes', 'textarea', false, 'Es. Agenzia Rossi, circa 150 sinistri, oggi su Excel'));
      var hp = el('input'); hp.type = 'text'; hp.name = 'website'; hp.tabIndex = -1; hp.autocomplete = 'off'; hp.className = 'bk-hp'; hp.setAttribute('aria-hidden', 'true');
      f.appendChild(hp);
      var pr = el('label', 'bk-privacy');
      var cb = el('input'); cb.type = 'checkbox'; cb.name = 'privacy'; cb.required = true; cb.id = 'bk-privacy';
      pr.appendChild(cb);
      var t = el('span'); t.innerHTML = 'Acconsento al trattamento dei miei dati per gestire questo appuntamento (<a href="/privacy/" target="_blank">informativa</a>).';
      pr.appendChild(t);
      f.appendChild(pr);
      if (errorMsg) f.appendChild(el('p', 'bk-error', errorMsg));
      var sub = el('button', 'bk-submit', 'Conferma la demo');
      sub.type = 'submit';
      f.appendChild(sub);
      f.addEventListener('submit', function (ev) {
        ev.preventDefault();
        sub.disabled = true; sub.textContent = 'Prenoto…';
        var body = {
          start: state.slot.start,
          name: f.elements['name'].value.trim(),
          email: f.elements['email'].value.trim(),
          phone: f.elements['phone'].value.trim() || undefined,
          notes: f.elements['notes'].value.trim() || undefined,
          privacy: cb.checked,
          website: hp.value
        };
        fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
          .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }, function () { return { status: r.status, j: null }; }); })
          .then(function (res) {
            if (res.j && res.j.ok) { if (window.spEvent) window.spEvent('demo_booked', { source: location.pathname }, 'Schedule', { content_name: 'Demo SinistroPro' }); else if (window.spTrack) window.spTrack('Schedule', { content_name: 'Demo SinistroPro' }); return renderDone(); }
            if (res.status === 409) { state.step = 'pick'; state.slot = null; return load('Quell\'orario è appena stato preso: scegline un altro.'); }
            renderForm((res.j && res.j.error) || 'Prenotazione non riuscita. Riprova.');
          })
          .catch(function () { renderForm('Connessione non riuscita. Riprova.'); });
      });
      main.appendChild(f);
    }

    function renderDone() {
      main.innerHTML = '';
      var d = el('div', 'bk-done');
      d.appendChild(el('span', 'bk-done-ic', '✓'));
      d.appendChild(el('h4', 'bk-h', 'Demo prenotata'));
      d.appendChild(el('p', null, dayLabel(state.slot.day) + ', ore ' + state.slot.time + '.'));
      d.appendChild(el('p', null, 'Ti arriva la conferma via email con il link della videochiamata. A presto!'));
      main.appendChild(d);
    }

    function load(notice) {
      main.innerHTML = '';
      main.appendChild(el('p', 'bk-loading', 'Carico gli orari liberi…'));
      fetch(API).then(function (r) { return r.json(); }).then(function (j) {
        state.days = pickDays((j && j.days) || []);
        state.dayIdx = Math.max(0, state.days.findIndex(function (d) { return d.slots.length; }));
        renderPick();
        if (notice) main.insertBefore(el('p', 'bk-error', notice), main.firstChild);
      }).catch(function () {
        main.innerHTML = '';
        main.appendChild(el('p', 'bk-empty', 'Non riesco a caricare gli orari. Ricarica la pagina o lasciaci il numero qui sotto.'));
      });
    }
    load();
  }

  document.querySelectorAll('[data-booking]').forEach(mount);
})();
