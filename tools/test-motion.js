'use strict';
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const source = readFileSync(path.resolve(__dirname, '../assets/js/motion.js'), 'utf8');

function harness(reduce = false) {
  function element(rect) {
    const classes = new Set(), listeners = {};
    return { listeners, style: { setProperty() {} },
      classList: { add: c => classes.add(c), remove: c => classes.delete(c), contains: c => classes.has(c) },
      getBoundingClientRect: () => rect, getClientRects: () => [rect],
      addEventListener: (type, fn) => { listeners[type] = fn; }, closest: () => null };
  }
  const block = element({ top: 1200, bottom: 1400 });
  const perk = element({ left: 10, right: 610, bottom: 100 });
  const icon = element({ left: 30, right: 50, bottom: 60 });
  const rides = [], timers = [], observers = [];
  icon.animate = (frames, options) => {
    const animation = { frames, options, cancel() { this.cancelled = true; this.oncancel?.(); } };
    rides.push(animation); return animation;
  };
  perk.querySelector = () => icon;
  const outsidePerk = element({ left: 10, right: 210, bottom: 100 });
  outsidePerk.querySelector = () => icon;
  const preference = { matches: reduce, addEventListener(type, fn) { this.changed = fn; } };
  const document = { documentElement: { clientHeight: 800 },
    querySelectorAll: selector => selector === '[data-motion]' ? [block] : selector === '.scooter-perk' ? [perk, outsidePerk] : selector === '[data-offers] .scooter-perk' ? [perk] : [] };
  function Observer(callback) {
    this.observe = item => { this.item = item; };
    this.unobserve = () => { this.done = true; };
    this.disconnect = () => { this.done = true; };
    this.enter = () => callback([{ target: this.item, isIntersecting: true }]);
    observers.push(this);
  }
  vm.runInNewContext(source, { document, IntersectionObserver: Observer,
    window: { innerHeight: 800, IntersectionObserver: Observer, matchMedia: () => preference,
      setTimeout: fn => timers.push(fn), requestAnimationFrame() {} } });
  return { block, perk, outsidePerk, icon, rides, timers, observers, preference };
}

test('only What We Offer scooters receive animation handlers', () => {
  const h = harness();
  assert.equal(typeof h.perk.listeners.pointerenter, 'function');
  assert.deepEqual(Object.keys(h.outsidePerk.listeners), []);
  assert.equal(h.outsidePerk.classList.contains('scooter-ready'), false);
});

test('slow scrolling still reveals a section when it enters, not after a page-load timer', () => {
  const h = harness(); h.timers.forEach(fn => fn());
  assert.equal(h.block.classList.contains('motion-in'), false);
  h.observers[0].enter();
  assert.equal(h.block.classList.contains('motion-in'), true);
  assert.equal(h.observers[0].done, true);
});

test('unobserved sections stay visible if observation fails', () => {
  const h = harness();
  assert.equal(h.block.classList.contains('motion-pending'), false);
});

test('scooter stays on its text line, reaches the far edge and recalculates after resize', () => {
  const h = harness();
  h.perk.listeners.pointerenter();
  assert.equal(h.rides.length, 1);
  assert.ok(h.rides[0].frames.some(f => f.transform === 'translate(548px, 0)' && f.opacity === 1));
  assert.ok(h.rides[0].frames.every(f => f.transform.endsWith(', 0)')));
  h.rides[0].onfinish();
  h.perk.getBoundingClientRect = () => ({ left: 10, right: 210, bottom: 100 });
  h.perk.listeners.pointerenter();
  assert.ok(h.rides[1].frames.some(f => f.transform === 'translate(148px, 0)' && f.opacity === 1));
});

test('both wide banners and compact badges have a slow, steady visible ride', () => {
  const h = harness();
  for (const right of [610, 140]) {
    h.perk.getBoundingClientRect = () => ({ left: 10, right, bottom: 100 });
    h.perk.listeners.pointerenter();
    const ride = h.rides.at(-1);
    assert.equal(ride.options.easing, 'linear');
    assert.ok(ride.options.duration >= 4000 && ride.options.duration <= 9000);
    const arrival = ride.frames.find(f => f.transform !== 'translate(0, 0)' && f.opacity === 1);
    assert.ok(arrival.offset * ride.options.duration >= 3600);
    ride.onfinish();
  }
});

test('touch starts one finite ride without stacking animations', () => {
  const h = harness();
  assert.equal(typeof h.perk.listeners.pointerdown, 'function');
  h.perk.listeners.pointerdown({ pointerType: 'touch' });
  h.perk.listeners.pointerdown({ pointerType: 'touch' });
  assert.equal(h.rides.length, 1);
  assert.equal(h.rides[0].options.iterations ?? 1, 1);
  assert.equal(h.rides[0].frames.at(-1).transform, 'translate(0, 0)');
});

test('reduced motion disables reveals and scooter runs, including a live preference change', () => {
  const h = harness(true);
  assert.equal(h.observers.length, 0);
  h.perk.listeners.pointerenter?.();
  assert.equal(h.rides.length, 0);
  const normal = harness();
  assert.equal(typeof normal.perk.listeners.pointerenter, 'function');
  normal.perk.listeners.pointerenter();
  normal.preference.matches = true; normal.preference.changed();
  assert.equal(normal.rides[0].cancelled, true);
});
