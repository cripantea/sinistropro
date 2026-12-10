/* SinistroPro · menu su telefono */
(function () {
  var b = document.querySelector('.fs-header__menu'), m = document.querySelector('.sp-mnav');
  if (!b || !m) return;
  b.addEventListener('click', function () {
    var on = m.classList.toggle('open');
    b.setAttribute('aria-expanded', on ? 'true' : 'false');
  });
  document.addEventListener('click', function (e) {
    if (m.classList.contains('open') && !m.contains(e.target) && !b.contains(e.target)) { m.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); }
  });
})();

/* SinistroPro · barra in basso su telefono: «Prenota la demo» e «Prova gratis» su ogni pagina */
(function () {
  if (!document.querySelector('.fs-header') || document.querySelector('.sp-stickybar')) return;
  var cal = document.querySelector('[data-booking]');
  var bar = document.createElement('div');
  bar.className = 'sp-stickybar';
  bar.setAttribute('role', 'region');
  bar.setAttribute('aria-label', 'Prenota la demo o prova gratis');
  bar.innerHTML = '<a class="fs-btn fs-btn--primary" href="' + (cal ? (document.getElementById('prenota') ? '#prenota' : '#') : '/demo/') + '">Prenota la demo</a>' +
    '<a class="fs-btn fs-btn--secondary" href="https://login.sinistropro.it/registrati">Prova gratis</a>';
  if (cal && !document.getElementById('prenota')) bar.firstChild.addEventListener('click', function (e) { e.preventDefault(); cal.scrollIntoView({ behavior: 'smooth', block: 'start' }); });
  document.body.appendChild(bar);
  document.body.classList.add('has-stickybar');
  // Sparisce mentre il calendario è a schermo, per non coprire orari e pulsante di conferma.
  if (cal && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (en) { bar.classList.toggle('off', en[0].isIntersecting); }, { threshold: 0.05 }).observe(cal);
  }
})();
