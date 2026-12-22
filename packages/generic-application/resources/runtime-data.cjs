'use strict';

// Release data only. No eval, dynamic module name or outbound request.
const fs = require('node:fs');
const path = require('node:path');
const documentPath = path.resolve(__dirname, '../runtime/config/operator.json');
const documents = new Map();

function immutable(data, depth = 0) {
  if (depth > 64) throw Error('Runtime data nesting limit');
  if (data && typeof data === 'object') {
    for (const child of Object.values(data)) immutable(child, depth + 1);
    Object.freeze(data);
  }
  return data;
}

function value(key, filename = documentPath) {
  if (typeof key !== 'string' || !/^[A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*$/.test(key)) {
    throw Error('Invalid runtime data key');
  }
  const fd = fs.openSync(filename, fs.constants.O_RDONLY | fs.constants.O_NOFOLLOW | fs.constants.O_NONBLOCK);
  let data;
  try {
    const info = fs.fstatSync(fd, {bigint: true});
    if (!info.isFile() || info.size < 2n || info.size > 1_000_000n) throw Error('Bounded runtime data document required');
    const signature = [info.dev, info.ino, info.size, info.mtimeNs, info.ctimeNs].join(':');
    const cached = documents.get(filename);
    if (cached?.signature === signature) {
      data = cached.data;
    } else {
      const size = Number(info.size);const buffer = Buffer.alloc(size + 1);
      let length = 0;
      while (length < buffer.length) {
        const n = fs.readSync(fd, buffer, length, buffer.length - length, null);
        if (n === 0) break;
        length += n;
      }
      const after = fs.fstatSync(fd, {bigint: true});
      if (length !== size || [after.dev, after.ino, after.size, after.mtimeNs, after.ctimeNs].join(':') !== signature) throw Error('Runtime data changed while reading');
      data = immutable(JSON.parse(buffer.subarray(0, length).toString('utf8')));
      if (!data || typeof data !== 'object' || Array.isArray(data)) throw Error('Runtime data object required');
      if (documents.size >= 8 && !documents.has(filename)) documents.delete(documents.keys().next().value);
      documents.set(filename, {signature, data});
    }
  } finally {
    fs.closeSync(fd);
  }
  if (!data || typeof data !== 'object' || Array.isArray(data)) throw Error('Runtime data object required');
  for (const segment of key.split('.')) {
    if (!data || typeof data !== 'object' || !Object.hasOwn(data, segment)) throw Error('Required runtime data is unavailable');
    data = data[segment];
  }
  return data;
}

function text(key) {
  const data = value(key);
  if (typeof data !== 'string' || !data.trim()) throw Error('Non-empty configured runtime text required');
  return data;
}

function pattern(key) {
  const data = value(key);
  if (!data || Object.keys(data).sort().join(',') !== 'flags,source'
      || typeof data.source !== 'string' || typeof data.flags !== 'string') throw Error('Configured pattern data required');
  return new RegExp(data.source, data.flags);
}

module.exports = { value, text, pattern };
