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

function harness({ profile = false, current = '', usersPhoto = false } = {}) {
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
    hasAttribute(key) { return Object.prototype.hasOwnProperty.call(this.attributes, key); }
    getAttribute(key) { return this.attributes[key] || null; }
    removeAttribute(key) { delete this.attributes[key]; }
    closest(selector) { return selector === '.set-avatar-row' && profile ? row : null; }
    querySelector(selector) {
      if (selector === '[data-avatar-prev]' && profile) return avatar;
      if (selector === '[data-avatar-initial]' && profile) return initial;
      return null;
    }
    insertAdjacentElement(position, node) {
      assert.equal(position, 'afterend');
      if (!this.parentElement) return;
      const siblings = this.parentElement.children;
      siblings.splice(siblings.indexOf(this) + 1, 0, node); node.parentElement = this.parentElement;
    }
    append(...nodes) { nodes.forEach(node => this.appendChild(node)); }
    appendChild(node) { this.children.push(node); node.parentElement = this; }
    replaceChildren() { this.children = []; }
    get firstElementChild() { return this.children[0]; }
    focus() {}
    set value(value) { if (!value) this.files = []; }
  }
  const input = new Element(); input.id = profile ? (usersPhoto ? 'euPhoto25' : 'photoInput') : 'nu_photo'; input.form = new Element();
  if (usersPhoto) input.setAttribute('data-profile-photo', '');
  const row = new Element(), picker = new Element(), avatar = new Element(), initial = new Element();
  initial.style = {}; picker.appendChild(avatar); row.append(picker, input); input.form.appendChild(row);
  input.setAttribute('data-current-image', current);
  const hint = new Element(), document = new Element(), window = new Element();
  document.readyState = 'complete';
  document.querySelectorAll = () => [input];
  document.getElementById = id => id === input.id ? input : id === input.id + '_hint' ? hint
    : profile && id === 'avatarPrev' ? avatar : profile && id === 'avatarInitial' ? initial : null;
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
  const panel = [...row.children, ...input.form.children].find(node => node.className === 'upload-preview');
  return { input, hint, images, blobs, window, live, revoked, flush, row, panel, avatar, initial,
    failTransfer(value) { failTransfer = value; },
    choose(file, checkpoint = true) { input.files = [file]; input.dispatchEvent({ type: 'change', native: checkpoint }); flush(); },
    finish(index = 0, size = 900000) { images[index].onload(); blobs.shift()({ size }); }
  };
}
function photo(name = 'original.png') { return { name, type: 'image/png', size: 2000000, lastModified: 1 }; }

test('Users edit avatar uses the same picker and keeps previews out of the row', () => {
  const current = '../assets/images/profiles/u25.jpg';
  const h = harness({ profile: true, usersPhoto: true, current });
  assert.equal(h.avatar.src, current, 'saved user photo must show in the avatar');
  assert.equal(h.panel.parentElement, h.input.form, 'preview must stay outside the nowrap row');
  assert.equal(h.panel.children.length, 0, 'no duplicate saved-photo tile');
  h.choose({ ...photo(), size: 100 });
  assert.ok(h.avatar.src.startsWith('blob:'), 'a newly selected photo previews in the avatar');
});

test('Settings preview and validation message stay outside the nowrap avatar row', () => {
  const h = harness({ profile: true });
  assert.equal(h.panel.parentElement, h.input.form, 'preview must not compete with the avatar picker for row width');
  assert.equal(h.input.form.children[2].className, 'upload-message');
  assert.equal(h.row.children.length, 2, 'row keeps only the picker and hidden input');
});

test('Settings renders the saved photo only in the avatar, unlike generic uploads', () => {
  const current = '../assets/images/profiles/saved.jpg';
  const h = harness({ profile: true, current });
  assert.equal(h.avatar.src, current);
  assert.equal(h.panel.children.length, 0, 'saved avatar must not have a duplicate preview tile');
  const generic = harness({ current });
  assert.equal(generic.panel.children.length, 1, 'other uploads retain their current-photo tile');
});

test('Settings selected preview retains enlarge and remove controls and restores the saved avatar', () => {
  for (const current of ['', '../assets/images/profiles/saved.jpg']) {
    const h = harness({ profile: true, current });
    h.choose({ ...photo(), size: 100 });
    const tile = h.panel.firstElementChild, url = h.avatar.src;
    assert.equal(tile.children[0].className, 'upload-thumb');
    assert.equal(tile.children[0].children[0].src, url);
    assert.equal(tile.children[0].listeners.click.length, 1);
    assert.equal(tile.children[2].textContent, 'Remove selection');
    h.window.dispatchEvent({ type: 'pagehide', persisted: true });
    assert.equal(h.live.has(url), true);
    tile.children[2].dispatchEvent({ type: 'click' });
    assert.equal(h.input.files.length, 0);
    assert.equal(h.panel.children.length, 0);
    assert.equal(h.live.size, 0);
    assert.equal(h.avatar.hidden, !current);
    if (current) assert.equal(h.avatar.src, current);
    assert.equal(h.initial.style.display, current ? 'none' : '');
  }
});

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
