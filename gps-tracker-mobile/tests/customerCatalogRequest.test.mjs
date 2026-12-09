import assert from 'node:assert/strict';
import test from 'node:test';

const { buildCustomerCatalogParams, getCustomerCatalogNotice } = await import('../src/utils/customerCatalogRequest.js').catch(() => ({}));

test('focus and search requests read the catalog without forcing a SAP fetch', () => {
  assert.deepEqual(buildCustomerCatalogParams?.({ keyword: '  Jaya  ', nextPage: 1, pageSize: 25 }), {
    page: 1, per_page: 25, search: 'Jaya',
  });
});

test('manual first-page refresh sends the SAP refresh flag with valid coordinates', () => {
  assert.deepEqual(buildCustomerCatalogParams?.({
    keyword: '', nextPage: 1, pageSize: 25, refresh: true, coords: { latitude: -7, longitude: 110 },
  }), { page: 1, per_page: 25, latitude: -7, longitude: 110, refresh: 1 });
});

test('pagination never repeats a manual SAP refresh and omits unusable GPS coordinates', () => {
  assert.deepEqual(buildCustomerCatalogParams?.({
    keyword: 'C00000487', nextPage: 2, pageSize: 25, refresh: true, coords: { latitude: NaN, longitude: 110 },
  }), { page: 2, per_page: 25, search: 'C00000487' });
});

test('old backend payloads and successful sync do not produce an error notice', () => {
  assert.equal(getCustomerCatalogNotice?.(undefined), '');
  assert.equal(getCustomerCatalogNotice?.({ status: 'success' }), '');
});

test('SAP failure and contention display stored-data notices supplied by the backend', () => {
  assert.equal(getCustomerCatalogNotice?.({ status: 'failed', message: 'Data terakhir ditampilkan.' }), 'Data terakhir ditampilkan.');
  assert.ok(getCustomerCatalogNotice?.({ status: 'busy' }));
  assert.ok(getCustomerCatalogNotice?.({ status: 'cooldown' }));
});
