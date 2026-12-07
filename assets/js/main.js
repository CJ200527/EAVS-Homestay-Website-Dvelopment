// Admin curtain card: roll down over site, roll back up on Back to site.
function openAdminCurtain(){const c=document.getElementById('adminCurtain');if(!c)return;c.classList.remove('closing');c.classList.add('open');c.setAttribute('aria-hidden','false');document.body.classList.add('curtain-lock');setTimeout(()=>document.querySelector('#adminCurtain input[name=username]')?.focus(),600);}
function closeAdminCurtain(){const c=document.getElementById('adminCurtain');if(!c)return;if(!c.classList.contains('open')&&!c.classList.contains('closing'))return;c.classList.remove('open');c.classList.add('closing');c.setAttribute('aria-hidden','true');setTimeout(()=>{c.classList.remove('closing');document.body.classList.remove('curtain-lock');},580);}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAdminCurtain();});
document.getElementById('adminCurtain')?.addEventListener('click',e=>{if(e.target.classList?.contains('curtain-shade'))closeAdminCurtain();});
// Header: scroll shadow, active link and mobile menu behavior.
(function(){
  const nav=document.querySelector('.eav-nav'); if(!nav) return;
  const links=[...nav.querySelectorAll('.nav-link')];
  const page=(location.pathname.split('/').pop()||'index.php').toLowerCase();
  const setActive=link=>{if(link)links.forEach(a=>a.classList.toggle('is-active',a===link));};
  const bySuffix=s=>links.find(a=>(a.getAttribute('href')||'').endsWith(s));
  if(page==='rooms.php'||page==='room-details.php') setActive(bySuffix('rooms.php'));
  else if(page==='booking.php'||page==='booking-success.php') setActive(bySuffix('booking.php'));
  const sections=(page==='index.php')?['about','amenities','contact'].map(id=>({el:document.getElementById(id),link:bySuffix('#'+id)})).filter(s=>s.el&&s.link):[];
  const syncSpy=()=>{
    if(!sections.length) return;
    const line=innerHeight*0.45;
    const hit=sections.find(s=>{const r=s.el.getBoundingClientRect();return r.top<=line&&r.bottom>line;});
    if(hit) setActive(hit.link); else if(scrollY<200) setActive(bySuffix('index.php'));
  };
  let ticking=false;
  const onScroll=()=>{
    if(ticking) return; ticking=true;
    requestAnimationFrame(()=>{nav.classList.toggle('is-scrolled',scrollY>24);syncSpy();ticking=false;});
  };
  onScroll(); addEventListener('scroll',onScroll,{passive:true});
  const collapseEl=nav.querySelector('.navbar-collapse');
  const hideMenu=()=>{if(collapseEl?.classList.contains('show')&&window.bootstrap) bootstrap.Collapse.getOrCreateInstance(collapseEl).hide();};
  collapseEl?.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>setTimeout(hideMenu,0)));
  document.addEventListener('click',e=>{if(!nav.contains(e.target))hideMenu();});
  document.addEventListener('keydown',e=>{if(e.key==='Escape')hideMenu();});
})();
// Availability checker + price estimator
// The booking page (booking.php) ships its own richer availability strip and
// price breakdown, and binds them to the same change events. Guard so the two
// do not fight over #availMsg / #totalHint. (v0.12.3)
async function checkAvail(){
  if(document.getElementById('bookForm')) return;   // booking.php owns these
  const ci=document.getElementById('check_in')?.value, co=document.getElementById('check_out')?.value, rm=document.getElementById('room_id')?.value;
  const box=document.getElementById('availMsg'); if(!box) return;
  if(!ci||!co||!rm){box.innerHTML='';return;}
  const r=await fetch(`check-availability.php?room_id=${rm}&check_in=${ci}&check_out=${co}`).then(x=>x.json());
  box.innerHTML=r.available?`<div class="alert alert-success">Available! ${r.nights} night(s) • Total ${r.total_formatted}</div>`:`<div class="alert alert-danger">${r.message}</div>`;
  const t=document.getElementById('totalHint'); if(t&&r.total_formatted) t.textContent='Estimated total: '+r.total_formatted;
}
['check_in','check_out','room_id'].forEach(id=>document.getElementById(id)?.addEventListener('change',checkAvail));
// Payment proof is required for EVERY method now (cash included), so there is no
// show/hide toggle left to run here.

// PH mobile fields: digits only, 11 of them, shown as "0917 123 4567" while
// typing and "+63 917 123 4567" once complete. The server re-validates with
// ph_phone() — this only keeps junk out of the box.
(function(){
  function fmt(raw, final){
    var d=String(raw).replace(/\D+/g,'');
    if(d.length>2&&d.indexOf('63')===0)d='0'+d.slice(2);
    else if(d.charAt(0)==='9'&&d.length>1)d='0'+d;
    d=d.slice(0,11);
    if(final&&/^09\d{9}$/.test(d))return '+63 '+d.slice(1,4)+' '+d.slice(4,7)+' '+d.slice(7);
    var out=d.slice(0,4);
    if(d.length>4)out+=' '+d.slice(4,7);
    if(d.length>7)out+=' '+d.slice(7,11);
    return out;
  }
  document.querySelectorAll('input[data-ph-phone]').forEach(function(el){
    el.addEventListener('input',function(){var v=fmt(el.value);if(v!==el.value)el.value=v;});
    el.addEventListener('blur',function(){var v=fmt(el.value,true);if(v!==el.value)el.value=v;});
  });
})();

// Admin curtain: password reveal + submit state (the login page runs its own copy).
document.addEventListener('click',function(e){
  var t=e.target.closest?e.target.closest('.pw-toggle'):null; if(!t)return;
  var f=t.closest('.auth-field')?.querySelector('input'); if(!f)return;
  var show=f.type==='password'; f.type=show?'text':'password';
  t.setAttribute('aria-pressed',show?'true':'false');
  t.setAttribute('aria-label',show?'Hide password':'Show password');
  var eye=t.querySelector('.ic-eye'),off=t.querySelector('.ic-eye-off');
  if(eye)eye.toggleAttribute('hidden',show); if(off)off.toggleAttribute('hidden',!show);
});
document.addEventListener('submit',function(e){
  var f=e.target; if(!f||!f.closest||!f.closest('#adminCurtain'))return;
  var b=f.querySelector('button'); if(!b)return;
  b.disabled=true; var s=b.querySelector('span'); if(s)s.textContent='Signing you in…';
},true);

// Phones (v0.24.0): lock pinch/double-tap zoom — a zoomed page breaks the booking
// form and the guest layout. The viewport meta covers Chrome/Android; Safari
// ignores user-scalable=no, so these guards cover it.
(function () {
  var stop = function (e) { e.preventDefault(); };
  document.addEventListener('touchstart', function (e) {
    if (e.touches && e.touches.length > 1) e.preventDefault();
  }, { passive: false });
  document.addEventListener('gesturestart', stop, { passive: false });
  document.addEventListener('gesturechange', stop, { passive: false });
  document.addEventListener('touchmove', function (e) {
    if (e.touches && e.touches.length > 1) e.preventDefault();
  }, { passive: false });
})();

// Offer amenity tiles (v0.24.18): touch screens get the same little animation
// the mouse gets on hover. A non-mouse pointerdown replays it via .is-fx.
document.addEventListener('pointerdown', function (e) {
  if (e.pointerType === 'mouse' || !e.target.closest) return;
  var tile = e.target.closest('.offer-amenities [data-amenity-icon]');
  if (!tile) return;
  tile.classList.remove('is-fx');
  void tile.offsetWidth;
  tile.classList.add('is-fx');
  clearTimeout(tile._fxTimer);
  tile._fxTimer = setTimeout(function () { tile.classList.remove('is-fx'); }, 1800);
}, { passive: true });
