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
