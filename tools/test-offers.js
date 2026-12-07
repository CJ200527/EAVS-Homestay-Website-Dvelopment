'use strict';
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const source = readFileSync(path.resolve(__dirname, '../assets/js/offers.js'), 'utf8');

function harness() {
  class Element {
    constructor() { this.listeners = {}; this.attributes = {}; this.one = {}; this.many = {}; this.dataset = {}; this.writes = 0; }
    addEventListener(type, fn) { this.listeners[type] = fn; }
    querySelector(selector) { return this.one[selector]; }
    querySelectorAll(selector) { return this.many[selector] || []; }
    setAttribute(key, value) { this.attributes[key] = value; }
    getAttribute(key) { return this.attributes[key]; }
    set textContent(value) { this.text = value; this.writes++; }
    get textContent() { return this.text; }
    closest(selector) { return this.selector === selector ? this : null; }
    contains() { return false; }
  }
  const root = new Element(), document = new Element(), reduced = new Element();
  const status = new Element(), play = new Element(), count = new Element(), indicators = new Element();
  const slides = ['Room One', 'Room Two'].map(name => {
    const slide = new Element(); slide.attributes['aria-label'] = name;
    slide.many['[data-offer-photo]'] = [new Element(), new Element()];
    slide.one['.offer-photo-controls'] = new Element(); slide.one['[data-photo-count]'] = new Element();
    return slide;
  });
  root.classList = { add() {} }; document.body = { classList: { contains: () => false } };
  root.many['[data-offer-slide]'] = slides;
  indicators.many.button = [new Element(), new Element()];
  Object.assign(root.one, { '[data-offer-controls]': new Element(), '[data-offer-indicators]': indicators,
    '[data-offer-play]': play, '[data-offer-status]': status, '[data-room-count]': count });
  document.one['[data-offers]'] = root;
  reduced.matches = false;
  let time = 0, interval;
  vm.runInNewContext(source, { document, performance: { now: () => time },
    window: { matchMedia: () => reduced, setInterval: fn => { interval = fn; } } });
  return { status, count, slides, play, reduced,
    advance(seconds) { for (let i = 0; i < seconds * 4; i++) { time += 250; interval(); } },
    click(selector, dataset = {}) { const target = new Element(); target.selector = selector; target.dataset = dataset; root.listeners.click({ target }); }
  };
}

test('automatic room advancement keeps visible status room-neutral without repeat announcements', () => {
  const h = harness(); h.advance(10);
  assert.equal(h.count.textContent, '2 / 2');
  assert.equal(h.slides[1].hidden, false);
  assert.doesNotMatch(h.status.textContent, /Room One|Room Two/);
  assert.match(h.status.textContent, /Slideshow on/);
  assert.equal(h.status.writes, 1);
});

test('manual room changes leave playback-only live status alone', () => {
  const h = harness(), writes = h.status.writes;
  h.click('[data-room-step]', { roomStep: '1' });
  assert.equal(h.count.textContent, '2 / 2');
  assert.equal(h.status.writes, writes);
});

test('playback toggle and reduced-motion preference still announce their state', () => {
  const h = harness(); h.click('[data-offer-play]');
  assert.match(h.status.textContent, /Slideshow paused/);
  h.advance(12); assert.equal(h.count.textContent, '1 / 2');
  h.click('[data-offer-play]'); assert.match(h.status.textContent, /Slideshow on/);
  h.reduced.matches = true; h.reduced.listeners.change();
  assert.match(h.status.textContent, /Slideshow paused/);
  assert.doesNotMatch(h.status.textContent, /Room One|Room Two/);
});
