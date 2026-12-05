// Guest-page motion: once-only fade-up for below-the-fold blocks.
// Content is never hidden unless the browser can observe it, so JS-off and
// reduced-motion visitors always see the full page immediately.
(function () {
  if (window.__eavMotion) return;
  window.__eavMotion = true;

  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduced || !('IntersectionObserver' in window)) return;

  var items = Array.prototype.slice.call(document.querySelectorAll('[data-motion]'));
  if (!items.length) return;

  document.querySelectorAll('[data-motion-stagger]').forEach(function (group) {
    var kids = Array.prototype.filter.call(group.children, function (child) {
      return child.hasAttribute('data-motion');
    });
    kids.forEach(function (el, i) {
      el.style.setProperty('--motion-delay', (i * 80) + 'ms');
    });
  });

  var viewport = window.innerHeight || document.documentElement.clientHeight;
  var pending = [];
  items.forEach(function (el) {
    if (el.getBoundingClientRect().top < viewport * 0.92) return; // already on screen
    el.classList.add('motion-pending');
    pending.push(el);
  });
  if (!pending.length) return;

  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('motion-in');
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

  pending.forEach(function (el) { observer.observe(el); });

  window.setTimeout(function () {
    pending.forEach(function (el) {
      if (!el.classList.contains('motion-in')) el.classList.add('motion-in');
    });
  }, 8000);
})();

// KPI count-up: decorative only — the final value is already in the HTML,
// so JS-off and reduced-motion visitors see the real numbers immediately.
(function () {
  var counters = Array.prototype.slice.call(document.querySelectorAll('[data-count-to]'));
  if (!counters.length) return;

  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduced || !('IntersectionObserver' in window) || !window.requestAnimationFrame) return;

  var run = function (el) {
    var raw = el.getAttribute('data-count-to');
    var target = parseFloat(raw) || 0;
    var decimals = raw.indexOf('.') > -1 ? raw.split('.')[1].length : 0;
    var prefix = el.getAttribute('data-count-prefix') || '';
    var suffix = el.getAttribute('data-count-suffix') || '';
    var duration = 900;
    var start = null;

    var frame = function (now) {
      if (start === null) start = now;
      var progress = Math.min((now - start) / duration, 1);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = prefix + (target * eased).toFixed(decimals) + suffix;
      if (progress < 1) window.requestAnimationFrame(frame);
      else el.textContent = prefix + target.toFixed(decimals) + suffix;
    };
    window.requestAnimationFrame(frame);
  };

  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting) return;
      observer.unobserve(entry.target);
      run(entry.target);
    });
  }, { threshold: 0.4 });

  counters.forEach(function (el) { observer.observe(el); });
})();
