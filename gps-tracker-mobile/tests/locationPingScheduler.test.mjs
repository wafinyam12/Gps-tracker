import assert from 'node:assert/strict';
import test from 'node:test';
import { createLocationPingScheduler } from '../src/utils/locationPingSchedulerCore.js';

const initialTime = Date.parse('2026-12-08T02:00:00Z');
const point = (time, overrides = {}) => ({
  coords: { latitude: -6.2, longitude: 106.8, accuracy: 10, speed: 0, ...overrides },
  timestamp: time,
});
const setup = (random = () => 0.5) => {
  let time = initialTime;
  let sequence = 0;
  let transport = async () => {};
  const values = new Map();
  const attempts = [];
  const dependencies = {
    storage: {
      getItem: async (key) => values.get(key) ?? null,
      setItem: async (key, value) => { values.set(key, value); },
      removeItem: async (key) => { values.delete(key); },
    },
    now: () => time, random,
    createUuid: () => `12345678-1234-4123-8123-${String(++sequence).padStart(12, '0')}`,
    send: async (payload, owner) => { attempts.push({ payload, owner }); await transport(); },
  };
  return {
    scheduler: createLocationPingScheduler(dependencies),
    restore: () => createLocationPingScheduler(dependencies),
    attempts, values,
    advance: (ms) => { time += ms; },
    time: () => time,
    transport: (value) => { transport = value; },
  };
};

test('startup jitter survives restart and stationary uploads use the latest observation', async () => {
  const h = setup();
  await h.scheduler.start('7');
  await h.scheduler.offer('7', point(h.time()));
  assert.equal((await h.scheduler.flush('7')).status, 'waiting');
  h.advance(29999);
  assert.equal((await h.restore().flush('7')).status, 'waiting');
  h.advance(1);
  await h.restore().offer('7', point(h.time(), { latitude: -6.20001 }));
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 1);
  assert.equal(h.attempts[0].payload.latitude, -6.20001);
  h.advance(269999);
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 1);
  h.advance(1);
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 2);
});

test('movement brings the next upload forward; GPS drift does not', async () => {
  const h = setup(() => 0);
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  h.advance(119999);
  await h.scheduler.offer('7', point(h.time(), { latitude: -6.20002 }));
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 1);
  h.advance(1);
  await h.scheduler.offer('7', point(h.time(), { speed: 2 }));
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 2);
  assert.equal(h.attempts[1].payload.is_moving, true);
});

test('retry preserves UUID across restarts, respects Retry-After, and never queues every sample', async () => {
  const h = setup(() => 0);
  h.transport(async () => { throw Object.assign(new Error('busy'), { response: { status: 429, headers: { 'retry-after': '90' } } }); });
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  const id = h.attempts[0].payload.client_uuid;
  for (let i = 0; i < 20; i++) {
    h.advance(1000);
    await h.scheduler.offer('7', point(h.time(), { latitude: -6.20001 }));
  }
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 1);
  assert.ok([...h.values.values()].join('').length < 2000);
  h.advance(70000);
  h.transport(async () => {});
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 2);
  assert.equal(h.attempts[1].payload.client_uuid, id);
});

test('slow upload does not block observations or allow overlapping foreground/background sends', async () => {
  const h = setup(() => 0);
  let release;
  let started;
  const ready = new Promise((resolve) => { started = resolve; });
  h.transport(() => new Promise((resolve) => { release = resolve; started(); }));
  await h.scheduler.offer('7', point(h.time()));
  const sending = h.scheduler.flush('7');
  await ready;
  h.advance(1000);
  await h.scheduler.offer('7', point(h.time(), { latitude: -6.201 }));
  assert.equal((await h.scheduler.flush('7')).status, 'in_flight');
  release();
  await sending;
  h.advance(120000);
  h.transport(async () => {});
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 2);
  assert.equal(h.attempts[1].payload.latitude, -6.201);
});

test('transient failures stop after three retries and permanent errors are not retried', async () => {
  const h = setup(() => 0);
  h.transport(async () => { throw Object.assign(new Error('server'), { response: { status: 500 } }); });
  await h.scheduler.offer('7', point(h.time()));
  for (const wait of [0, 5000, 15000, 30000]) {
    h.advance(wait);
    await h.scheduler.flush('7');
  }
  assert.equal(h.attempts.length, 4);
  h.advance(30000);
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 4);
  h.advance(210000);
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 4, 'an exhausted observation must not get a new UUID on the next cycle');
  assert.equal(await h.scheduler.offer('7', point(initialTime)), false);
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 4);
  await h.scheduler.clear('7');
  h.transport(async () => { throw Object.assign(new Error('invalid'), { response: { status: 422 } }); });
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  h.advance(60000);
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 5);
});

test('invalid observations, old timestamps and owner state cannot leak into other accounts', async () => {
  const h = setup(() => 0);
  for (const observation of [
    point(h.time() - 300001), point(h.time() + 60001),
    point(h.time(), { latitude: 91 }), point(h.time(), { accuracy: 301 }),
    { ...point(h.time()), mocked: true }, point(h.time(), { latitude: null }),
  ]) assert.equal(await h.scheduler.offer('7', observation), false);
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 0);
  await h.scheduler.offer('7', point(h.time(), { latitude: -6.201 }));
  await h.scheduler.offer('7', point(h.time() - 1));
  await h.scheduler.flush('8');
  assert.equal(h.attempts.length, 0);
  await h.scheduler.clear('7');
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 0);
});

test('stale pending retry is replaced by the newest observation instead of replaying an old position', async () => {
  const h = setup(() => 0);
  h.transport(async () => { throw new Error('offline'); });
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  h.advance(301000);
  await h.scheduler.offer('7', point(h.time(), { latitude: -6.201 }));
  h.transport(async () => {});
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 2);
  assert.notEqual(h.attempts[0].payload.client_uuid, h.attempts[1].payload.client_uuid);
  assert.equal(h.attempts[1].payload.latitude, -6.201);
});

test('Retry-After still applies when the old pending GPS point has expired', async () => {
  const h = setup(() => 0);
  h.transport(async () => { throw Object.assign(new Error('busy'), { response: { status: 429, headers: { 'retry-after': '600' } } }); });
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  h.advance(301000);
  await h.scheduler.offer('7', point(h.time()));
  h.transport(async () => {});
  await h.restore().flush('7');
  assert.equal(h.attempts.length, 1);
  h.advance(299000);
  await h.scheduler.offer('7', point(h.time()));
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 2);
});

test('clear during an upload cannot recreate the previous account state', async () => {
  const h = setup(() => 0);
  let release;
  let started;
  const ready = new Promise((resolve) => { started = resolve; });
  h.transport(() => new Promise((resolve) => { release = resolve; started(); }));
  await h.scheduler.offer('7', point(h.time()));
  const sending = h.scheduler.flush('7');
  await ready;
  await h.scheduler.clear('7');
  release();
  assert.equal((await sending).status, 'cleared');
  assert.equal(h.values.size, 0);
});

test('persisting the delivery identity must succeed before HTTP starts', async () => {
  const h = setup(() => 0);
  await h.scheduler.offer('7', point(h.time()));
  const oldSet = h.values.set;
  h.values.set = () => { throw new Error('disk full'); };
  await assert.rejects(h.scheduler.flush('7'), /disk full/);
  assert.equal(h.attempts.length, 0);
  h.values.set = oldSet;
  await h.scheduler.flush('7');
  assert.equal(h.attempts.length, 1);
});
