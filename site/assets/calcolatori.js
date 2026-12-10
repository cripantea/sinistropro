/* SinistroPro · funzioni comuni dei calcolatori (formati, evento tool_used, copia, file da scaricare, versione da incorporare). */
(function () {
  var SPC = window.SPC = {};
  var embed = document.documentElement.classList.contains('embed');
  SPC.embed = embed;
  // Formato italiano con il punto delle migliaia anche sotto 10.000 (1.234,56 €).
  function fmt(x, d) {
    var neg = x < 0, s = Math.abs(Number(x) || 0).toFixed(d), p = s.split('.');
    p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (neg ? '−' : '') + p[0] + (d ? ',' + p[1] : '');
  }
  SPC.eur = function (x, dec) { return fmt(x, dec === 0 ? 0 : 2) + ' €'; };
  SPC.num = function (x, d) { return fmt(x, d || 0); };
  SPC.data = function (iso) { if (!iso) return '—'; var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; };
  SPC.oggi = function () { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
  SPC.$ = function (id) { return document.getElementById(id); };
  SPC.out = function (k, v) { var el = document.querySelector('[data-out="' + k + '"]'); if (el) el.textContent = v; return el; };
  // Evento tool_used una sola volta per pagina, quando l'utente cambia davvero un dato.
  var segnato = false;
  SPC.track = function (tool, esito) {
    if (segnato) return; segnato = true;
    if (window.spEvent) window.spEvent('tool_used', { tool: tool, esito: (embed ? 'widget-' : '') + esito });
  };
  SPC.evento = function (tool, esito) { if (window.spEvent) window.spEvent('tool_used', { tool: tool, esito: esito }); };
  SPC.scarica = function (nome, tipo, testo) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([testo], { type: tipo }));
    a.download = nome; document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  };
  SPC.copia = function (testo, bottone) {
    function fatto() { if (!bottone) return; var t = bottone.textContent; bottone.textContent = 'Copiato ✓'; setTimeout(function () { bottone.textContent = t; }, 1800); }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(testo).then(fatto, function () { vecchio(); });
    else vecchio();
    function vecchio() { var ta = document.createElement('textarea'); ta.value = testo; ta.style.position = 'fixed'; ta.style.opacity = '0'; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); fatto(); } catch (e) {} ta.remove(); }
  };
  // Link al risultato: i calcolatori leggono i dati dall'indirizzo (?punti=2&eta=40…) e sanno ricomporlo.
  SPC.parametri = function () { try { return new URLSearchParams(location.search); } catch (e) { return { has: function () { return false; }, get: function () { return null; } }; } };
  // mappa: { parametro: id del campo | nome dei radio | function (valore) }. Ignora i valori che il campo non accetta.
  // azzera: id dei campi da mettere a 0 quando l'indirizzo porta dei dati, così il risultato dipende solo dal link.
  SPC.daUrl = function (mappa, azzera) {
    var p = SPC.parametri(), usati = 0;
    if (azzera && Object.keys(mappa).some(function (k) { return p.has(k); })) azzera.forEach(function (id) { var el = document.getElementById(id); if (el) el.value = '0'; });
    Object.keys(mappa).forEach(function (k) {
      if (!p.has(k)) return;
      var v = String(p.get(k)).trim(), dest = mappa[k];
      if (typeof dest === 'function') { if (dest(v) !== false) usati++; return; }
      var el = document.getElementById(dest);
      if (el) {
        if (el.tagName === 'SELECT' && !Array.prototype.some.call(el.options, function (o) { return o.value === v; })) return;
        if (el.type === 'date' && !/^\d{4}-\d{2}-\d{2}$/.test(v)) return;
        if (el.type === 'number' && !isFinite(Number(v))) return;
        el.value = v; usati++; return;
      }
      var radio = Array.prototype.filter.call(document.querySelectorAll('input[type="radio"][name="' + dest + '"]'), function (r) { return r.value === v; })[0];
      if (radio) { radio.checked = true; usati++; }
    });
    return usati;
  };
  SPC.link = function (valori) {
    var q = Object.keys(valori).filter(function (k) { var v = valori[k]; return v !== '' && v !== null && v !== undefined; })
      .map(function (k) { return k + '=' + encodeURIComponent(valori[k]).replace(/%2C/g, ','); }).join('&');
    return 'https://sinistropro.it' + location.pathname + (q ? '?' + q : '');
  };
  // Pulsante «Copia link al risultato»: valori() restituisce i parametri del calcolo in corso.
  SPC.bottoneLink = function (id, tool, valori) {
    var b = document.getElementById(id); if (!b) return;
    b.addEventListener('click', function () { SPC.copia(SPC.link(valori()), b); SPC.evento(tool, 'link-copiato'); });
  };
  // Versione incorporata: i link si aprono in una nuova scheda e la pagina comunica la sua altezza al sito che la ospita.
  if (embed) document.addEventListener('DOMContentLoaded', function () {
    Array.prototype.forEach.call(document.querySelectorAll('a[href]'), function (a) { a.target = '_blank'; a.rel = 'noopener'; });
    var ultima = 0;
    function manda() {
      var h = Math.ceil(document.documentElement.scrollHeight);
      if (h !== ultima && window.parent !== window) { ultima = h; window.parent.postMessage({ spAltezza: h }, '*'); }
    }
    if (window.ResizeObserver) new ResizeObserver(manda).observe(document.body);
    window.addEventListener('load', manda); manda();
  });
})();
