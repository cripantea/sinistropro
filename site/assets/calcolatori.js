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
