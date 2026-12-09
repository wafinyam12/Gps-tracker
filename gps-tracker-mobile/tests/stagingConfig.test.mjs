import assert from 'node:assert/strict';
import test from 'node:test';
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';

const require = createRequire(import.meta.url);
const configure = require('../app.config.js');
const { API_BASE_URL } = require('../src/api/environment.js');
const base = JSON.parse(readFileSync(new URL('../app.json', import.meta.url))).expo;
const profiles = JSON.parse(readFileSync(new URL('../eas.json', import.meta.url))).build;
const api = 'https://crm-sales.utomo-dev.xyz/api/v1';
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

test('staging identity and runtime remain compatible with the delivered APK', () => {
  assert.equal(API_BASE_URL, api);
  const config = resolve('staging', api);
  assert.equal(config.name, 'Sales Daily Staging');
  assert.equal(config.android.package, 'xyz.utomodev.salesdaily.stagingtest');
  assert.equal(config.android.versionCode, 1);
  assert.equal(config.runtimeVersion, 'staging-1.1.7');
  assert.equal(config.extra.apiBaseUrl, api);
});

test('staging defaults to its own endpoint when no override exists', () => {
  assert.equal(resolve(undefined, undefined).extra.apiBaseUrl, api);
});

test('staging refuses production variants and endpoints', () => {
  assert.throws(() => resolve('production', 'https://crm.juraganatap.com/api/v1'), /staging/i);
  assert.throws(() => resolve('staging', 'https://crm.juraganatap.com/api/v1'), /staging.*API/i);
});

test('staging checkout exposes staging and preview profiles with its isolated channel', () => {
  assert.deepEqual(Object.keys(profiles), ['staging', 'preview']);
  assert.equal(profiles.staging.env.EXPO_PUBLIC_API_BASE_URL, api);
  assert.equal(profiles.staging.channel, 'staging-test');
  assert.equal(profiles.preview.extends, 'staging');
});
