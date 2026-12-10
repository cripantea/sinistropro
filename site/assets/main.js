document.documentElement.classList.add('js');
(function(){
  // entrate a cascata, una volta sola
  const io = 'IntersectionObserver' in window ? new IntersectionObserver((es)=>{
    es.forEach(e=>{ if(!e.isIntersecting) return; const el=e.target; const sib=[...el.parentElement.querySelectorAll(':scope > .reveal')];
      el.style.transitionDelay=(Math.max(0,sib.indexOf(el))*70)+'ms'; el.classList.add('in'); io.unobserve(el); });
  },{rootMargin:'0px 0px -8% 0px'}) : null;
  document.querySelectorAll('.reveal').forEach(el=> io ? io.observe(el) : el.classList.add('in'));
  setTimeout(()=>document.querySelectorAll('.reveal').forEach(el=>el.classList.add('in')),4000);

  // calcolatore scadenze
  const $=id=>document.getElementById(id);
  const fmt=d=>d.toLocaleDateString('it-IT',{day:'2-digit',month:'2-digit',year:'numeric'});
  const add=(d,n)=>{const x=new Date(d);x.setDate(x.getDate()+n);return x};
  const out=k=>document.querySelector('[data-out="'+k+'"]');
  function calc(){
    const sin=new Date($('d-sin').value), ric=new Date($('d-ric').value), gg=+$('tipo').value, pre=+$('pre').value;
    $('pre-o').textContent=pre+' giorni';
    if(isNaN(sin)||isNaN(ric)) return;
    const off=add(ric,gg), avv=add(off,-pre), pres=new Date(sin); pres.setFullYear(pres.getFullYear()+2);
    out('sinistro').textContent=fmt(sin); out('richiesta').textContent=fmt(ric);
    out('avviso').textContent=fmt(avv); out('offerta').textContent=fmt(off); out('prescrizione').textContent=fmt(pres);
    const today=new Date(); today.setHours(0,0,0,0);
    const left=Math.round((off-today)/864e5); const m=out('mancano');
    m.classList.toggle('late',left<0);
    m.textContent = left>1 ? 'Mancano '+left+' giorni al termine dell\'offerta.' : left===1 ? 'Manca 1 giorno al termine dell\'offerta.' : left===0 ? 'Il termine dell\'offerta scade oggi.' : 'Termine dell\'offerta superato da '+(-left)+' giorni.';
  }
  ['d-sin','d-ric','tipo','pre'].forEach(id=>{const el=$(id); el&&el.addEventListener('input',calc)});
  if($('d-sin')) calc();

  // accordion dei passi
  const acc=document.querySelector('[data-acc]');
  if(acc) acc.addEventListener('click',e=>{const b=e.target.closest('.stage'); if(!b) return;
    acc.querySelectorAll('.stage').forEach(s=>{const on=s===b; s.classList.toggle('open',on); s.setAttribute('aria-expanded',on)});});

  // ora locale nel footer
  const clk=$('clock'); const tick=()=>{ if(clk) clk.textContent=new Date().toLocaleTimeString('it-IT',{hour:'2-digit',minute:'2-digit',timeZone:'Europe/Rome'}) };
  tick(); setInterval(tick,30000);
})();
