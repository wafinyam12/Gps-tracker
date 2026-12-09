import assert from 'node:assert/strict';
import test from 'node:test';
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
const configure = require('../app.config.js');
const { API_BASE_URL } = require('../src/api/environment.js');
const base = JSON.parse(readFileSync(new URL('../app.json', import.meta.url))).expo;
const profiles = JSON.parse(readFileSync(new URL('../eas.json', import.meta.url))).build;
const api = 'https://crm.juraganatap.com/api/v1';
const resolve = (variant, url) => {
  const saved = [process.env.APP_VARIANT, process.env.EXPO_PUBLIC_API_BASE_URL];
  try {
    for (const [name, value] of [['APP_VARIANT', variant], ['EXPO_PUBLIC_API_BASE_URL', url]]) {
      if (value === undefined) delete process.env[name]; else process.env[name] = value;
    }
    return configure({ config: structuredClone(base) });
  } finally {
    for (const [index, name] of ['APP_VARIANT', 'EXPO_PUBLIC_API_BASE_URL'].entries()) {
      if (saved[index] === undefined) delete process.env[name]; else process.env[name] = saved[index];
    }
  }
};

test('production keeps the installed identity and production API metadata', () => {
  assert.equal(API_BASE_URL, api);
  const config = resolve('production', api);
  assert.equal(config.name, 'Sales Daily');
  assert.equal(config.android.package, 'xyz.utomodev.salesdaily.staging');
  assert.equal(config.android.versionCode, 11);
  assert.deepEqual(config.runtimeVersion, { policy: 'appVersion' });
  assert.equal(config.extra.environment, 'production');
  assert.equal(config.extra.apiBaseUrl, api);
});

test('production resolves safely without a local environment override', () => {
  assert.equal(resolve(undefined, undefined).extra.apiBaseUrl, api);
});

test('production refuses staging variants and endpoints', () => {
  assert.throws(() => resolve('staging', 'https://crm-sales.utomo-dev.xyz/api/v1'), /production/i);
  assert.throws(() => resolve('production', 'https://crm-sales.utomo-dev.xyz/api/v1'), /production.*API/i);
});

test('production checkout exposes only the production build profile', () => {
  assert.deepEqual(Object.keys(profiles), ['production']);
  assert.equal(profiles.production.env.EXPO_PUBLIC_API_BASE_URL, api);
  assert.equal(profiles.production.channel, 'production');
});
