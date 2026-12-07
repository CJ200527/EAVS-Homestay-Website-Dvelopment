// Landing photo lightbox: links work without JS; this only upgrades them.
(function () {
  'use strict';

  var allLinks = Array.prototype.slice.call(document.querySelectorAll('[data-photo]'));
  var links = allLinks;
  var box = document.getElementById('photoLightbox');
  if (!links.length || !box) return;

  var opener = document.querySelector('[data-gallery-open]');
  var img = box.querySelector('[data-lb-img]');
  var caption = box.querySelector('[data-lb-caption]');
  var sub = box.querySelector('[data-lb-sub]');
  var count = box.querySelector('[data-lb-count]');
  var btnClose = box.querySelector('[data-lb-close]');
  var btnPrev = box.querySelector('[data-lb-prev]');
  var btnNext = box.querySelector('[data-lb-next]');
  var backdrop = box.querySelector('[data-lb-backdrop]');
  var index = 0;
  var lastFocus = null;
  var touchX = null;
  var touchY = null;

  function at(i) {
    return links[(i + links.length) % links.length];
  }

  function paint(i, preload) {
    index = (i + links.length) % links.length;
    var el = at(index);
    var src = el.getAttribute('href');
    var title = el.getAttribute('data-caption') || '';
    var note = el.getAttribute('data-sub') || '';
    img.src = src;
    img.alt = el.getAttribute('data-alt') || title;
    caption.textContent = title;
    sub.textContent = note;
    count.textContent = (index + 1) + ' / ' + links.length;

    if (preload) {
      [index - 1, index + 1].forEach(function (n) {
        var next = at(n);
        var pre = new Image();
        pre.src = next.getAttribute('href');
      });
    }
  }

  function open(i, trigger) {
    lastFocus = trigger || document.activeElement;
    var target = allLinks[i], group = target.getAttribute('data-gallery') || '';
    var seen = {};
    links = allLinks.filter(function (el) {
      if ((el.getAttribute('data-gallery') || '') !== group || seen[el.href]) return false;
      seen[el.href] = true; return true;
    });
    paint(links.findIndex(function (el) { return el.href === target.href; }), true);
    box.classList.add('is-open');
    box.setAttribute('aria-hidden', 'false');
    var scrollbar = window.innerWidth - document.documentElement.clientWidth;
    if (scrollbar > 0) document.body.style.paddingRight = scrollbar + 'px';
    document.body.classList.add('lb-open');
    window.setTimeout(function () { btnClose.focus(); }, 30);
  }

  function close() {
    box.classList.remove('is-open');
    box.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('lb-open');
    document.body.style.paddingRight = '';
    img.removeAttribute('src');
    if (lastFocus && lastFocus.focus) lastFocus.focus();
    lastFocus = null;
  }

  function go(step) {
    paint(index + step, true);
  }

  links.forEach(function (el, i) {
    el.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      e.preventDefault();
      open(i, el);
    });
  });

  if (opener) {
    opener.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
      e.preventDefault();
      open(0, opener);
    });
  }

  btnClose.addEventListener('click', close);
  btnPrev.addEventListener('click', function () { go(-1); });
  btnNext.addEventListener('click', function () { go(1); });
  if (backdrop) backdrop.addEventListener('click', close);

  document.addEventListener('keydown', function (e) {
    if (!box.classList.contains('is-open')) return;
    if (e.key === 'Escape') {
      close();
    } else if (e.key === 'ArrowLeft') {
      e.preventDefault(); go(-1);
    } else if (e.key === 'ArrowRight') {
      e.preventDefault(); go(1);
    } else if (e.key === 'Tab') {
      var focusable = [btnClose, btnPrev, btnNext];
      var current = focusable.indexOf(document.activeElement);
      if (e.shiftKey) {
        e.preventDefault();
        focusable[current <= 0 ? focusable.length - 1 : current - 1].focus();
      } else {
        e.preventDefault();
        focusable[(current + 1) % focusable.length].focus();
      }
    }
  });

  box.addEventListener('touchstart', function (e) {
    if (e.touches.length !== 1) return;
    touchX = e.touches[0].clientX;
    touchY = e.touches[0].clientY;
  }, { passive: true });

  box.addEventListener('touchend', function (e) {
    if (touchX === null || !e.changedTouches.length) return;
    var dx = e.changedTouches[0].clientX - touchX;
    var dy = e.changedTouches[0].clientY - touchY;
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) go(dx < 0 ? 1 : -1);
    touchX = null;
    touchY = null;
  }, { passive: true });
})();
