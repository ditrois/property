'use strict';
const __runtimeData = require("../runtime-data.cjs");


const SERATUS_PRIVATE_ID = __runtimeData.value("extension.javascript.JS_f07a92b0bd31fd3b433751e5");
const PROPERTY_PRIVATE_ID = __runtimeData.value("extension.javascript.JS_20af9fbfabd5810ac9ef511a");
const PROPERTY_PATH = /^\/repos\/ditrois\/(?:property|property-private)(?=\/|$)/i;

function verifyPropertyIdentity(repository) {
  if (repository?.id !== PROPERTY_PRIVATE_ID || repository.owner?.login !== __runtimeData.text("extension.javascript.JS_0fdc43ecbc95c8130d676d77")
      || !['property', 'property-private'].includes(repository.name)
      || repository.full_name !== __runtimeData.text("extension.javascript.JS_4a7735f80f96134d3f340b99") + repository.name
      || repository.private !== true || repository.visibility !== 'private'
      || repository.archived !== false || repository.disabled !== false || repository.has_issues !== true) {
    throw Error('Private Property tracker identity or availability could not be verified');
  }
  return repository;
}

// Preserve policy selectors and existing state keys; API targets use live names.
function policyRepository(name) {
  const normalized = String(name ?? '').toLowerCase();
  if (normalized === __runtimeData.text("extension.javascript.JS_4343499b515ced3d4f826ed6")) return __runtimeData.text("extension.javascript.JS_186325b4892b77682125c486");
  return normalized === __runtimeData.text("extension.javascript.JS_7cf84f1a0795be66f02009dd") ? __runtimeData.text("extension.javascript.JS_62816c580e07d887e2b95dec") : normalized;
}

function stateRepository(repository) {
  if (repository.id === SERATUS_PRIVATE_ID) return 'seratus-art';
  return repository.id === PROPERTY_PRIVATE_ID ? 'property' : repository.name;
}

function validateSeratusIdentity(repository) {
  if (repository.full_name?.toLowerCase() === __runtimeData.text("extension.javascript.JS_4343499b515ced3d4f826ed6")
      && (repository.id !== SERATUS_PRIVATE_ID || repository.private !== true)) {
    throw Error('Seratus private issue repository identity changed');
  }
  if (repository.full_name?.toLowerCase() === __runtimeData.text("extension.javascript.JS_186325b4892b77682125c486")
      && repository.id !== SERATUS_PRIVATE_ID) {
    throw Error('Reused public Seratus name cannot be an issue automation target');
  }
}

module.exports = { policyRepository, stateRepository, validateSeratusIdentity, PROPERTY_PRIVATE_ID, PROPERTY_PATH, verifyPropertyIdentity };
