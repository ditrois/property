'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { value } = require('../resources/runtime-data.cjs');
const root = fs.mkdtempSync(path.join(os.tmpdir(), 'property-runtime-data-test-'));
const filename = path.join(root, 'synthetic.json');
let passed = 0;
function same(key, expected) { assert.deepEqual(value(key, filename), expected);passed++; }
function refused(file, key) { assert.throws(() => value(key, file));passed++; }
try {
  const data = { text: "Synthetic ' quote \\ slash\nUnicode ✓", zero: 0, nothing: null,
    off: false, nested: { label: 'Example' }, list: ['x', 'y'] };
  fs.writeFileSync(filename, JSON.stringify(data));
  for (const [key, item] of Object.entries(data)) same(key, item);
  same('nested.label', 'Example');same('list.0', 'x');
  const read = fs.readSync;let reads = 0;
  fs.readSync = (...args) => {reads++;return read(...args);};
  try {
    for (let i = 0; i < 1000; i++) same('text', data.text);
    assert.equal(reads, 0);passed++;
    assert.equal(Object.isFrozen(value('nested', filename)), true);passed++;
    assert.equal(Object.isFrozen(value('list', filename)), true);passed++;
    fs.writeFileSync(filename, JSON.stringify({...data, text: 'changed synthetic data'}));
    same('text', 'changed synthetic data');assert.ok(reads > 0);passed++;
  } finally {fs.readSync = read;}
  for (const key of ['', '.', '../text', 'text.', 'nested..label', 'missing', 'text.child', 'list.9', '__proto__.polluted']) refused(filename, key);
  const link = path.join(root, 'linked.json');fs.symlinkSync(filename, link);
  refused(link, 'text');refused(root, 'text');refused(filename + '-missing', 'text');
  for (const bad of ['[]', 'null', 'false', '"scalar"', '{bad-json', '']) {
    fs.writeFileSync(filename, bad);refused(filename, 'text');
  }
  fs.writeFileSync(filename, JSON.stringify({ text: 'a'.repeat(1_000_000) }));refused(filename, 'text');
} finally {
  for (const name of fs.readdirSync(root)) fs.unlinkSync(path.join(root, name));
  fs.rmdirSync(root);
}
process.stdout.write(JSON.stringify({ passed, failed: 0, application_executed: false }) + '\n');
