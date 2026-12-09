import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import vm from 'node:vm';
import { buildCustomerCatalogParams, getCustomerCatalogNotice } from '../src/utils/customerCatalogRequest.js';

const require = createRequire(import.meta.url);
const { parse } = require('@babel/parser');
const source = readFileSync(new URL('../src/screens/StartVisitScreen.js', import.meta.url), 'utf8');
const ast = parse(source, { sourceType: 'module', plugins: ['jsx'] });
let loader;
const walk = (node) => {
  if (!node || typeof node !== 'object') return;
  if (node.type === 'VariableDeclarator' && node.id?.name === 'loadStores') loader = node.init.arguments[0];
  for (const value of Object.values(node)) {
    if (Array.isArray(value)) value.forEach(walk);
    else if (value && typeof value === 'object') walk(value);
  }
};
walk(ast);

const deferred = () => {
  let resolve;
  const promise = new Promise((done) => { resolve = done; });
  return { promise, resolve };
};

function scenario() {
  const readStarted = deferred();
  const cached = deferred();
  const state = { stores: [] };
  const requestSeqRef = { current: 0 };
  let requests = 0;
  const context = {
    requestSeqRef, location: null, PAGE_SIZE: 25,
    buildCustomerCatalogParams, getCustomerCatalogNotice,
    setStores: (value) => { state.stores = typeof value === 'function' ? value(state.stores) : value; },
    setLoading() {}, setLoadingMore() {}, setSelectedStore() {}, setPage() {}, setHasMore() {}, setNotice() {},
    logEvent() {}, Alert: { alert() {} },
    normalizeStore: (store) => store, dedupeStores: (stores) => stores,
    extractAvailableStoresPayload: (response) => ({ items: response.data.data.items, meta: {} }),
    storeService: {
      getAvailableStores: async () => {
        requests += 1;
        if (requests === 1) throw new Error('Network unavailable');
        return { data: { data: { items: [{ id: 2, name: 'Fresh customer' }] } } };
      },
    },
    offlineQueue: {
      cacheStores: async () => {},
      cachedStores: () => { readStarted.resolve(); return cached.promise; },
    },
  };
  return { load: vm.runInNewContext(`(${source.slice(loader.start, loader.end)})`, context),
    readStarted, cached, state, requestSeqRef };
}

test('a delayed offline fallback cannot replace a newer online customer list', async () => {
  const run = scenario();
  const older = run.load();
  await run.readStarted.promise;
  await run.load();
  assert.equal(run.state.stores[0].id, 2);
  run.cached.resolve({ stores: [{ id: 1, name: 'Old cached customer' }] });
  await older;
  assert.equal(run.state.stores[0].id, 2);
});

test('blurred requests cannot apply an offline fallback after losing focus', async () => {
  const run = scenario();
  const request = run.load();
  await run.readStarted.promise;
  run.requestSeqRef.current += 1;
  run.cached.resolve({ stores: [{ id: 1 }] });
  await request;
  assert.equal(run.state.stores.length, 0);
});
