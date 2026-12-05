/* admin.js — toasts, bell/filter panels, skeleton arrival, cascade unveil. Offline, vanilla. */
function showToast(message, category) {
  var host = document.getElementById('toast-container');
  if (!host) { host = document.createElement('div'); host.id = 'toast-container'; host.className = 'toast-container'; document.body.insertBefore(host, document.body.firstChild); }
  var cat = category || 'info';
  var card = document.createElement('div');
  card.className = 'toast-card toast-' + cat;
  var msg = document.createElement('span'); msg.className = 'toast-message'; msg.textContent = message;
  var close = document.createElement('button'); close.type = 'button'; close.className = 'toast-close'; close.textContent = '✕';
  close.addEventListener('click', function () { if (card.parentNode) card.remove(); });
  card.appendChild(msg); card.appendChild(close); host.appendChild(card);
  setTimeout(function () {
    card.style.transition = 'opacity .4s ease,transform .4s ease'; card.style.opacity = '0'; card.style.transform = 'translateY(-20px) scale(.9)';
    setTimeout(function () { if (card.parentNode) card.remove(); }, 400);
  }, 4000);
  return card;
}
// Auto-dismiss server-rendered flash toasts
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('#toast-container .toast-card').forEach(function (t) {
    setTimeout(function () {
      t.style.transition = 'opacity .4s ease,transform .4s ease'; t.style.opacity = '0'; t.style.transform = 'translateY(-20px) scale(.9)';
      setTimeout(function () { if (t.parentNode) t.remove(); }, 400);
    }, 4000);
  });
});
// Bell + funnel panels: toggle, outside-click, Escape
(function () {
  function closePanels() {
    document.querySelectorAll('.notif-panel.open,.filter-panel.open').forEach(function (p) { p.classList.remove('open'); });
    document.querySelectorAll('.notif-bell.open,.filter-btn.open').forEach(function (b) { b.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); });
  }
  document.querySelectorAll('.notif-bell').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var pop = btn.parentNode.querySelector('.notif-panel'); if (!pop) return;
      var will = !pop.classList.contains('open'); closePanels();
      pop.classList.toggle('open', will); btn.classList.toggle('open', will); btn.setAttribute('aria-expanded', will ? 'true' : 'false');
    });
  });
  document.querySelectorAll('.filter-btn').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var pop = btn.parentNode.querySelector('.filter-panel'); if (!pop) return;
      var will = !pop.classList.contains('open'); closePanels();
      pop.classList.toggle('open', will); btn.classList.toggle('open', will); btn.setAttribute('aria-expanded', will ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function (e) {
    if (e.target.closest && (e.target.closest('.notif-panel') || e.target.closest('.filter-panel'))) return;
    closePanels();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanels(); });
})();
// Bootstrap modals live inside glass cards (backdrop-filter traps fixed
// positioning), so relocate each modal to <body> when shown.
document.addEventListener('show.bs.modal', function (e) {
  var m = e.target && e.target.closest ? e.target.closest('.modal') : null;
  if (m && m.parentNode !== document.body) document.body.appendChild(m);
});
var ADMIN_TOAST_DELAY = 700;
document.addEventListener('submit', function (e) {
  var f = e.target;
  if (!f || f.tagName !== 'FORM' || !f.hasAttribute('data-toast-form')) return;
  if ((f.getAttribute('method') || 'GET').toUpperCase() !== 'GET') return;
  if (f.hasAttribute('data-toast-shown')) return;
  e.preventDefault(); f.setAttribute('data-toast-shown', '1');
  showToast('Searching records.', 'info');
  try { sessionStorage.setItem('eavRowsAnim', '1'); } catch (err) {}
  setTimeout(function () { f.submit(); }, ADMIN_TOAST_DELAY);
}, true);
// Sidebar clicks plant one-shot flag; arrival handler runs cascade (VT skipped — cascade is the base)
document.addEventListener('click', function (e) {
  var a = e.target && e.target.closest ? e.target.closest('.ad-side .side-link') : null;
  if (!a || a.href.indexOf('logout.php') !== -1) return;
  try { sessionStorage.setItem('eavTabAnim', '1'); } catch (err) {}
});
function staggerUnveil() {
  if (window.__staggerDone) return; window.__staggerDone = true;
  try { if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return; } catch (e) {}
  var STEP = 0.12, i = 0;
  function arm(el) {
    el.classList.add('cascade-unveil');
    el.style.animationDelay = (0.08 + (i++) * STEP).toFixed(2) + 's';
  }
  document.querySelectorAll('.ad-body > *').forEach(arm);
}
try {
  var arrival = false;
  try { arrival = sessionStorage.getItem('eavTabAnim') === '1' || sessionStorage.getItem('eavRowsAnim') === '1'; } catch (e) {}
  try { sessionStorage.removeItem('eavTabAnim'); sessionStorage.removeItem('eavRowsAnim'); } catch (e2) {}
  if (arrival) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', staggerUnveil);
    else staggerUnveil();
  }
} catch (e) {}
// Skeleton: shown only when landing from login (?welcome=1); fades, flag cleaned so refresh never replays
document.addEventListener('DOMContentLoaded', function () {
  var sk = document.getElementById('skeleton-overlay');
  if (!sk) return;
  try {
    if (window.history.replaceState) window.history.replaceState(null, '', window.location.pathname);
  } catch (e) {}
  setTimeout(function () {
    sk.style.transition = 'opacity .4s ease'; sk.style.opacity = '0';
    setTimeout(function () { sk.style.display = 'none'; }, 400);
  }, 1100);
});

// ---- Instant hover helper (v0.15.2) ----------------------------------------
// Native title tooltips wait about a second and render tiny. Convert them to
// data-tip and draw one shared body-level label instead, so table scroll
// containers and sticky headers cannot clip it.
(function () {
  var tip = null, timer = null;
  function ensure() {
    if (!tip) {
      tip = document.createElement('div');
      tip.className = 'eav-tip';
      tip.setAttribute('role', 'tooltip');
      document.body.appendChild(tip);
    }
    return tip;
  }
  function place(el) {
    var txt = el.getAttribute('data-tip');
    if (!txt) return;
    var t = ensure();
    t.textContent = txt;
    t.classList.add('on');
    var r = el.getBoundingClientRect(), w = t.offsetWidth, h = t.offsetHeight;
    var left = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, window.innerWidth - w - 8));
    var top = r.top - h - 10;
    if (top < 8) top = r.bottom + 10;
    t.style.left = left + 'px';
    t.style.top = top + 'px';
  }
  function hide() { if (tip) tip.classList.remove('on'); }
  document.addEventListener('DOMContentLoaded', function () {
    var els = document.querySelectorAll('[title]');
    for (var i = 0; i < els.length; i++) {
      els[i].setAttribute('data-tip', els[i].getAttribute('title'));
      els[i].removeAttribute('title');
    }
  });
  document.addEventListener('pointerover', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-tip]') : null;
    if (!el) return;
    clearTimeout(timer);
    timer = setTimeout(function () { place(el); }, 120);
  });
  document.addEventListener('pointerout', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('[data-tip]') : null;
    if (el && el.contains(e.relatedTarget)) return;
    clearTimeout(timer);
    hide();
  });
  window.addEventListener('scroll', hide, true);
  document.addEventListener('click', hide, true);
})();

// ---- Two-step guard (v0.15) ------------------------------------------------
// Any form with data-guard="1" shows a confirm modal; "2" adds a password step
// that the server re-checks against the signed-in admin. Nothing is sent until
// the last step passes.
(function () {
  var pending = null, SWAP = 180;
  function modal(id) {
    var el = document.getElementById(id);
    return (el && window.bootstrap) ? bootstrap.Modal.getOrCreateInstance(el) : null;
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.matches || !f.matches('form[data-guard]')) return;
    if (f.dataset.guardDone === '1') return;
    e.preventDefault();
    pending = f;
    var step = f.getAttribute('data-guard') || '1';
    var msg = f.getAttribute('data-guard-msg') || 'Are you sure?';
    var title = f.getAttribute('data-guard-title') || 'Please confirm';
    var target = f.getAttribute('data-guard-target') || '';
    var t1 = document.getElementById('guard1Title'); if (t1) t1.textContent = title;
    var m1 = document.getElementById('guard1Msg'); if (m1) m1.textContent = msg;
    var t2 = document.getElementById('guard2Target'); if (t2) t2.textContent = target || msg;
    var cont = document.getElementById('guardContinue');
    if (cont) cont.textContent = step === '2' ? 'Continue' : 'Yes, confirm';
    var g = modal('guard1'); if (g) g.show();
  }, true);
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('#guardContinue') : null;
    if (!btn || !pending) return;
    var g1 = modal('guard1'); if (g1) g1.hide();
    if ((pending.getAttribute('data-guard') || '1') === '2') {
      var p = document.getElementById('guardPass'); if (p) p.value = '';
      setTimeout(function () {
        var g2 = modal('guard2'); if (g2) g2.show();
        setTimeout(function () { var p2 = document.getElementById('guardPass'); if (p2) p2.focus(); }, 220);
      }, SWAP);
    } else {
      pending.dataset.guardDone = '1'; pending.submit();
    }
  });
  // Delegated: the guard modals are printed after this script, so binding
  // directly to #guardPassForm at parse time would find nothing and the modal
  // would post its own empty form instead of the guarded one.
  document.addEventListener('submit', function (e) {
    var pf = e.target;
    if (!pf || !pf.id || pf.id !== 'guardPassForm') return;
    e.preventDefault();
    if (!pending) return;
    var input = document.getElementById('guardPass');
    if (!input || !input.value) { if (input) input.focus(); return; }
    var h = document.createElement('input');
    h.type = 'hidden'; h.name = 'admin_password'; h.value = input.value;
    pending.appendChild(h);
    pending.dataset.guardDone = '1';
    var g2 = modal('guard2'); if (g2) g2.hide();
    setTimeout(function () { pending.submit(); }, SWAP);
  });
  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest ? e.target.closest('[data-toggle-pass]') : null;
    if (!b) return;
    var inp = document.getElementById(b.getAttribute('data-toggle-pass'));
    if (!inp) return;
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    b.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
  // Pages reached with ?edit=… open their edit modal once, then clean the URL.
  document.addEventListener('DOMContentLoaded', function () {
    var el = document.querySelector('[data-auto-open]');
    if (!el || !window.bootstrap) return;
    bootstrap.Modal.getOrCreateInstance(el).show();
    el.addEventListener('hidden.bs.modal', function () {
      try {
        if (location.search.indexOf('edit=') !== -1 && history.replaceState) history.replaceState(null, '', location.pathname);
      } catch (err) {}
    }, { once: true });
  });
})();

// ---- Landing-style entrance for the pilot pages (v0.18, paper v0.19) -------
// Dashboard + Booking only (body.theme-paper / theme-ocean). One-time card rise
// + KPI count-up; final values are already in the HTML, so JS-off and
// reduced-motion users get the finished page with nothing hidden.
(function () {
  if (!document.body) return;
  var themed = document.body.classList.contains('theme-paper') || document.body.classList.contains('theme-ocean');
  if (!themed) return;
  var reduce = false;
  try { reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  function start() {
    if (!reduce) {
      var blocks = document.querySelectorAll('.ad-body > .row, .ad-body > .ad-card');
      for (var i = 0; i < blocks.length; i++) {
        blocks[i].classList.add('rise-in');
        if (!blocks[i].style.animationDelay) blocks[i].style.animationDelay = (0.04 + i * 0.07).toFixed(2) + 's';
      }
    }
    if (reduce) return;
    var nums = document.querySelectorAll('[data-count]');
    for (var j = 0; j < nums.length; j++) (function (el) {
      var target = parseInt(el.getAttribute('data-count'), 10);
      if (isNaN(target)) return;
      var t0 = null, dur = 850;
      el.textContent = '0';
      // rAF pauses in background tabs; snap to the real value shortly after.
      setTimeout(function () { el.textContent = target; }, dur + 500);
      function step(ts) {
        if (t0 === null) t0 = ts;
        var p = Math.min(1, (ts - t0) / dur);
        p = 1 - Math.pow(1 - p, 3);
        el.textContent = Math.round(target * p);
        if (p < 1) window.requestAnimationFrame(step);
      }
      window.requestAnimationFrame(step);
    })(nums[j]);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();

// In-page photo viewer: links marked data-img-pop open here, never a new tab.
(function () {
  var lastFocus = null;
  function refs() {
    var pop = document.getElementById('eavImgPop');
    if (!pop) return null;
    return { pop: pop, img: document.getElementById('eavImgPopImg'), cap: document.getElementById('eavImgPopCap') };
  }
  function open(src, caption, trigger) {
    var r = refs();
    if (!r || !src) return;
    lastFocus = trigger || document.activeElement;
    r.img.src = src;
    r.img.alt = caption || 'Photo';
    r.cap.textContent = caption || '';
    r.pop.classList.add('is-open');
    r.pop.setAttribute('aria-hidden', 'false');
    document.body.classList.add('imgpop-open');
    var x = r.pop.querySelector('.imgpop-x');
    if (x) x.focus();
  }
  function close() {
    var r = refs();
    if (!r) return;
    r.pop.classList.remove('is-open');
    r.pop.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('imgpop-open');
    r.img.removeAttribute('src');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
    lastFocus = null;
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest ? e.target.closest('a[data-img-pop]') : null;
    if (!a) return;
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
    e.preventDefault();
    open(a.getAttribute('data-img-pop') || a.getAttribute('href'), a.getAttribute('data-img-caption') || '', a);
  });
  document.addEventListener('click', function (e) {
    var r = refs();
    if (!r || !r.pop.classList.contains('is-open')) return;
    if (e.target === r.pop || e.target.hasAttribute('data-imgpop-close')) close();
  });
  document.addEventListener('keydown', function (e) {
    var r = refs();
    if (r && e.key === 'Escape' && r.pop.classList.contains('is-open')) close();
  });
})();
