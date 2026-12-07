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
// Bell + funnel panels: toggle, outside-click, Escape. On phones each panel
// becomes a bottom sheet: it moves to <body> so no card's stacking context can
// trap or clip it, and a dim backdrop makes dismissal obvious.
(function () {
  var backdrop = null;
  function isPhone() { try { return window.matchMedia('(max-width: 575.98px)').matches; } catch (e) { return false; } }
  function showBackdrop() {
    if (!backdrop) { backdrop = document.createElement('div'); backdrop.className = 'pop-backdrop'; document.body.appendChild(backdrop); }
    document.body.classList.add('pop-open');
  }
  function hideBackdrop() {
    if (backdrop) { backdrop.remove(); backdrop = null; }
    document.body.classList.remove('pop-open');
  }
  function resetPop(p) {
    p.classList.remove('pop-fixed');
    ['width', 'left', 'right', 'top', 'bottom', 'max-height'].forEach(function (k) { p.style.removeProperty(k); });
    if (p.__home && p.parentNode === document.body) p.__home.insertBefore(p, p.__homeNext || null);
    p.__home = null; p.__homeNext = null;
  }
  function placePop(btn, pop) {
    if (!isPhone()) { resetPop(pop); return; }
    if (pop.parentNode !== document.body) {
      pop.__home = pop.parentNode; pop.__homeNext = pop.nextSibling;
      document.body.appendChild(pop);
    }
    pop.classList.add('pop-fixed');
    showBackdrop();
  }
  function closePanels() {
    document.querySelectorAll('.notif-panel.open,.filter-panel.open').forEach(function (p) { p.classList.remove('open'); resetPop(p); });
    document.querySelectorAll('.notif-bell.open,.filter-btn.open').forEach(function (b) { b.classList.remove('open'); b.setAttribute('aria-expanded', 'false'); });
    hideBackdrop();
  }
  function bindPanel(btn, pop) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var will = !pop.classList.contains('open'); closePanels();
      if (will) placePop(btn, pop);
      pop.classList.toggle('open', will); btn.classList.toggle('open', will); btn.setAttribute('aria-expanded', will ? 'true' : 'false');
    });
  }
  document.querySelectorAll('.notif-bell').forEach(function (btn) {
    var pop = btn.parentNode.querySelector('.notif-panel'); if (pop) bindPanel(btn, pop);
  });
  document.querySelectorAll('.filter-btn').forEach(function (btn) {
    var pop = btn.parentNode.querySelector('.filter-panel'); if (pop) bindPanel(btn, pop);
  });
  document.addEventListener('click', function (e) {
    if (e.target.closest && (e.target.closest('.notif-panel') || e.target.closest('.filter-panel'))) return;
    closePanels();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closePanels(); });
  // A sheet must not drift or sit behind a modal — close it first.
  window.addEventListener('scroll', function () { if (isPhone()) closePanels(); }, { passive: true });
  document.addEventListener('show.bs.modal', closePanels);
  try { window.matchMedia('(max-width: 575.98px)').addEventListener('change', closePanels); } catch (e) {}
})();
// Shrink a huge profile photo in the browser before upload so a slow laptop
// link cannot time out the POST (the server still re-checks type and size).
(function () {
  var input = document.getElementById('nu_photo'); if (!input) return;
  var hint = document.getElementById('nu_photo_hint');
  input.addEventListener('upload:change', function (e) {
    if (e.detail && e.detail.replacement) return;
    var f = input.files && input.files[0], selectionVersion = input.dataset.uploadVersion;
    if (!f || !/^image\//.test(f.type) || f.size <= 800 * 1024 || typeof DataTransfer === 'undefined') return;
    var url = URL.createObjectURL(f), img = new Image();
    img.onload = function () {
      URL.revokeObjectURL(url);
      var max = 1200, w = img.naturalWidth || img.width, h = img.naturalHeight || img.height;
      if (!w || !h) return;
      var s = Math.min(1, max / Math.max(w, h));
      var c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(w * s)); c.height = Math.max(1, Math.round(h * s));
      var g = c.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
      c.toBlob(function (blob) {
        if (!blob || blob.size >= f.size || !input.files || input.files[0] !== f || input.dataset.uploadVersion !== selectionVersion) return;
        try {
          var dt = new DataTransfer();
          dt.items.add(new File([blob], (f.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }));
          input.files = dt.files;
          input.dispatchEvent(new Event('upload:replace'));
        } catch (e) { return; }
        if (hint) hint.textContent = 'Photo ready — shrunk from ' + Math.round(f.size / 1024) + ' KB to ' + Math.round(blob.size / 1024) + ' KB.';
      }, 'image/jpeg', 0.85);
    };
    img.onerror = function () { URL.revokeObjectURL(url); };
    img.src = url;
  });
})();
// Create account: one POST per click, even on a slow connection.
(function () {
  var form = document.querySelector('#newUser form'); if (!form) return;
  form.addEventListener('submit', function () {
    var b = form.querySelector('.eavm-actions .btn-ocean');
    if (b) { b.disabled = true; b.textContent = 'Creating…'; }
  });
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
    setTimeout(function () { if (sk.parentNode) sk.parentNode.removeChild(sk); }, 400);
  }, 1100);
});
// Entrance failsafe: the cascade/rise animations are decoration. If the browser
// never runs them (frozen rendering, battery saver, DevTools), the classes that
// carry the delayed animation are stripped so no block can stay invisible.
setTimeout(function () {
  var stuck = document.querySelectorAll('.cascade-unveil, .rise-in');
  for (var i = 0; i < stuck.length; i++) {
    stuck[i].classList.remove('cascade-unveil');
    stuck[i].classList.remove('rise-in');
    stuck[i].style.animationDelay = '';
  }
  var sk = document.getElementById('skeleton-overlay');
  if (sk && sk.parentNode) sk.parentNode.removeChild(sk);
}, 3000);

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
  var pending = null, sourceModal = null, continuing = false, SWAP = 180;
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
    var label = document.getElementById('guardContinueLabel');
    var hint = document.getElementById('guardContinueHint');
    var danger = /delete|reject|cancel booking/i.test(title);
    if (cont) cont.classList.toggle('confirmation-card--danger', danger);
    if (label) label.textContent = step === '2' ? 'Continue to password' : title.replace(/\?$/, '');
    if (hint) hint.textContent = step === '2' ? 'Your password is required before anything changes.' : 'Confirm and apply the action described above.';
    var icon = document.getElementById('guardActionIcon');
    var symbol = /cancel booking/i.test(title) ? 'a-cancel-booking' : /delete|reject/i.test(title) ? 'a-trash' :
      /check in/i.test(title) ? 'a-in' : /check out/i.test(title) ? 'a-out2' : /complete/i.test(title) ? 'a-flag' :
      /hide|deactiv/i.test(title) ? 'a-hide' : /extend|extension/i.test(title) ? 'a-cal' : /changes|edit/i.test(title) ? 'a-edit' :
      /payment/i.test(title) ? 'a-receipt' : 'a-check';
    if (icon) icon.setAttribute('href', '#' + symbol);
    var g = modal('guard1');
    continuing = false;
    sourceModal = f.closest('.modal.show');
    if (g && sourceModal) {
      sourceModal.addEventListener('hidden.bs.modal', function () { g.show(); }, { once: true });
      bootstrap.Modal.getOrCreateInstance(sourceModal).hide();
    } else if (g) g.show();
  }, true);
  document.addEventListener('hidden.bs.modal', function (e) {
    var cancelled = (e.target.id === 'guard1' && !continuing) ||
      (e.target.id === 'guard2' && pending && pending.dataset.guardDone !== '1');
    if (cancelled && sourceModal) {
      bootstrap.Modal.getOrCreateInstance(sourceModal).show();
      sourceModal = null;
    }
  });
  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('#guardContinue') : null;
    if (!btn || !pending) return;
    continuing = true;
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
    var ic = b.querySelector('use');
    if (ic) ic.setAttribute('href', show ? '#a-hide' : '#a-eye');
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

// ---- Mobile drawer (v0.22.1) ----------------------------------------------
// ≤860px: the hamburger in the masthead opens the ocean rail from the left.
// Backdrop, Escape, link tap and resizing back to desktop all close it.
(function () {
  var side = document.getElementById('adSide');
  var burger = document.getElementById('adBurger');
  var back = document.getElementById('adNavBackdrop');
  if (!side || !burger || !back) return;
  var lastFocus = null;
  function setOpen(open) {
    side.classList.toggle('is-open', open);
    back.classList.toggle('is-open', open);
    document.body.classList.toggle('nav-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    if (open) {
      lastFocus = document.activeElement;
      var first = side.querySelector('.side-link');
      if (first) first.focus();
    } else if (lastFocus && lastFocus.focus) {
      lastFocus.focus(); lastFocus = null;
    }
  }
  burger.addEventListener('click', function () { setOpen(!side.classList.contains('is-open')); });
  back.addEventListener('click', function () { setOpen(false); });
  side.addEventListener('click', function (e) { if (e.target.closest('a')) setOpen(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && side.classList.contains('is-open')) setOpen(false);
  });
  var mq = window.matchMedia('(max-width: 860px)');
  function onChange() { if (!mq.matches && side.classList.contains('is-open')) setOpen(false); }
  if (mq.addEventListener) mq.addEventListener('change', onChange);
  else if (mq.addListener) mq.addListener(onChange);
})();

// PH mobile fields: digits only, 11 of them, shown as "0917 123 4567" while
// typing and "+63 917 123 4567" once complete (server re-checks with ph_phone()).
(function () {
  function fmt(raw, final) {
    var d = String(raw).replace(/\D+/g, '');
    if (d.length > 2 && d.indexOf('63') === 0) d = '0' + d.slice(2);
    else if (d.charAt(0) === '9' && d.length > 1) d = '0' + d;
    d = d.slice(0, 11);
    if (final && /^09\d{9}$/.test(d)) return '+63 ' + d.slice(1, 4) + ' ' + d.slice(4, 7) + ' ' + d.slice(7);
    var out = d.slice(0, 4);
    if (d.length > 4) out += ' ' + d.slice(4, 7);
    if (d.length > 7) out += ' ' + d.slice(7, 11);
    return out;
  }
  document.querySelectorAll('input[data-ph-phone]').forEach(function (el) {
    el.addEventListener('input', function () { var v = fmt(el.value); if (v !== el.value) el.value = v; });
    el.addEventListener('blur', function () { var v = fmt(el.value, true); if (v !== el.value) el.value = v; });
  });
})();

// Sticky phone masthead (v0.23.3): shadow only once the strip pins to the top.
(function () {
  var strip = document.querySelector('.head-strip');
  if (!strip) return;
  function onScroll() { strip.classList.toggle('is-stuck', strip.getBoundingClientRect().top <= 0.5); }
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
})();

// Scroll memory (v0.23.4): a refresh or filter reload keeps the admin where they
// were, and a filtered deep-link (KPI cards) lands on the results table instead
// of the masthead. The target sits below the sticky phone strip.
(function () {
  if (!document.body || !document.body.classList.contains('theme-paper')) return;
  var key = 'adScroll:' + location.pathname;
  var strip = document.querySelector('.head-strip');
  var saved = 0;
  try { saved = parseInt(sessionStorage.getItem(key) || '', 10) || 0; } catch (e) {}
  var samePage = false;
  try { samePage = !!document.referrer && new URL(document.referrer).pathname === location.pathname; } catch (e) {}
  function pin(y) { if (y > 0) window.scrollTo(0, y); }

  if (samePage && saved > 0) {
    pin(saved);
    requestAnimationFrame(function () { pin(saved); });
    window.addEventListener('load', function () { pin(saved); });
  } else if (/[?&](filter|paid|bal|q|status|factive|fstatus)=/.test(location.search)) {
    var wrap = document.querySelector('.bookings-grid, .rooms-grid, .users-grid');
    wrap = wrap ? (wrap.closest('.ad-card') || wrap) : document.querySelector('.table-responsive');
    if (wrap) pin(wrap.getBoundingClientRect().top + window.pageYOffset - ((strip ? strip.offsetHeight : 0) + 12));
  }

  var t = 0;
  window.addEventListener('scroll', function () {
    if (t) return;
    t = setTimeout(function () {
      t = 0;
      try { sessionStorage.setItem(key, String(Math.round(window.pageYOffset))); } catch (e) {}
    }, 150);
  }, { passive: true });
})();

// Phones (v0.24.0): lock pinch/double-tap zoom — a zoomed admin shell (drawer,
// filters, tables) is unusable. The viewport meta covers Chrome/Android; Safari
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
