'use strict';
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const root = path.resolve(__dirname, '..');
const uploads = readFileSync(path.join(root, 'assets/js/uploads.js'), 'utf8');
const admin = readFileSync(path.join(root, 'assets/js/admin.js'), 'utf8');
// Isolate the existing photo IIFE, not the unrelated admin shell/room editor.
const resize = admin.slice(admin.indexOf('// Shrink a huge profile photo'), admin.indexOf('// Create account:'));

function harness() {
  const microtasks = [], images = [], blobs = [], revoked = [], live = new Set();
  let failTransfer = false, serial = 0;
  class Element {
    constructor() { this.listeners = {}; this.dataset = {}; this.children = []; this.files = []; this.attributes = {}; }
    addEventListener(type, fn) { (this.listeners[type] ||= []).push(fn); }
    dispatchEvent(event) {
      for (const fn of this.listeners[event.type] || []) {
        fn(event);
        // Native event listeners may have a microtask checkpoint between them.
        if (event.native) flush();
      }
    }
    setAttribute(key, value) { this.attributes[key] = value; }
    getAttribute(key) { return this.attributes[key] || null; }
    closest() { return null; }
    insertAdjacentElement() {}
    append(...nodes) { this.children.push(...nodes); }
    appendChild(node) { this.children.push(node); }
    replaceChildren() { this.children = []; }
    focus() {}
    set value(value) { if (!value) this.files = []; }
  }
  const input = new Element(); input.id = 'nu_photo'; input.form = new Element();
  const hint = new Element(), document = new Element(), window = new Element();
  document.readyState = 'complete';
  document.querySelectorAll = () => [input];
  document.getElementById = id => id === 'nu_photo' ? input : id === 'nu_photo_hint' ? hint : null;
  document.createElement = tag => tag === 'canvas' ? {
    getContext: () => ({ fillRect() {}, drawImage() {} }),
    toBlob: fn => blobs.push(fn)
  } : new Element();
  class DataTransfer {
    constructor() {
      if (failTransfer) throw new Error('FileList assignment unavailable');
      this.files = []; this.items = { add: file => this.files.push(file) };
    }
  }
  const context = vm.createContext({ document, window, DataTransfer,
    File: class { constructor(parts, name, options) { this.name = name; this.size = parts[0].size; this.type = options.type; } },
    Event: class { constructor(type) { this.type = type; } },
    CustomEvent: class { constructor(type, options) { this.type = type; Object.assign(this, options); } },
    Image: class { constructor() { this.naturalWidth = 2400; this.naturalHeight = 1600; images.push(this); } },
    queueMicrotask: fn => microtasks.push(fn),
    URL: { createObjectURL() { const url = 'blob:' + ++serial; live.add(url); return url; },
      revokeObjectURL(url) { revoked.push(url); live.delete(url); } }
  });
  function flush() { while (microtasks.length) microtasks.shift()(); }
  vm.runInContext(resize, context); // Profile handler is registered before upload initialization.
  vm.runInContext(uploads, context);
  return { input, hint, images, blobs, window, live, revoked, flush,
    failTransfer(value) { failTransfer = value; },
    choose(file, checkpoint = true) { input.files = [file]; input.dispatchEvent({ type: 'change', native: checkpoint }); flush(); },
    finish(index = 0, size = 900000) { images[index].onload(); blobs.shift()({ size }); }
  };
}
function photo(name = 'original.png') { return { name, type: 'image/png', size: 2000000, lastModified: 1 }; }

test('accepted native selection resizes despite a microtask checkpoint before upload assignment', () => {
  const h = harness(); h.choose(photo()); h.finish();
  assert.equal(h.input.files[0].name, 'original.jpg');
  assert.equal(h.input.files[0].size, 900000);
  assert.match(h.hint.textContent, /Photo ready/);
  assert.equal(h.input.eavUpload.files()[0], h.input.files[0]);
  assert.equal(h.images.length, 1, 'replacement must not recursively resize a still-large JPEG');
  assert.equal(h.input.dataset.uploadVersion, '2');
});

test('programmatic accepted selection starts resizing and replacement does not recurse', () => {
  const h = harness(); h.input.eavUpload.set([photo()]);
  assert.equal(h.images.length, 1);
  h.finish(); assert.equal(h.images.length, 1);
  assert.equal(h.input.files[0].name, 'original.jpg');
});

test('unaccepted invalid native selection never starts resizing', () => {
  const h = harness(); h.choose(photo('invalid.gif'));
  assert.equal(h.images.length, 0);
  assert.equal(h.input.files.length, 0);
});

test('late blob callback cannot replace a newer selection or a cleared selection', () => {
  for (const clear of [false, true]) {
    const h = harness(); h.choose(photo('old.png')); h.images[0].onload();
    const next = photo('new.png');
    if (clear) h.input.eavUpload.clear(); else h.choose(next);
    h.blobs.shift()({ size: 500000 });
    assert.equal(h.input.files[0], clear ? undefined : next);
  }
});

test('File identity protects replacement even before the next accepted notification', () => {
  const h = harness(); h.choose(photo(), false); h.images[0].onload();
  const next = photo('new.png'); h.input.files = [next];
  h.blobs.shift()({ size: 500000 });
  assert.equal(h.input.files[0], next);
});

test('version protects a same-File reselection from an old callback', () => {
  const h = harness(), file = photo(); h.choose(file); h.images[0].onload();
  h.input.eavUpload.clear(); h.choose(file); h.blobs.shift()({ size: 500000 });
  assert.equal(h.input.files[0], file);
});

test('fallback and external replacement publish the updated version', () => {
  const h = harness(); h.failTransfer(true);
  h.choose({ ...photo(), size: 100 });
  assert.equal(h.input.dataset.uploadVersion, '1');
  h.input.dispatchEvent({ type: 'upload:replace' });
  assert.equal(h.input.dataset.uploadVersion, '2');
});

test('BFCache pagehide preserves preview URLs; normal pagehide releases them', () => {
  const h = harness(); h.choose({ ...photo(), size: 100 });
  const urls = [...h.live]; assert.equal(urls.length, 1);
  h.window.dispatchEvent({ type: 'pagehide', persisted: true });
  assert.deepEqual([...h.live], urls);
  h.window.dispatchEvent({ type: 'pagehide', persisted: false });
  assert.equal(h.live.size, 0);
  assert.deepEqual(h.revoked, urls);
});
