import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rmdir, unlink, writeFile } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import test from 'node:test';
import { runLoadTest } from '../location-ping.mjs';

const actors = (count) => Array.from({ length: count }, (_, index) => ({
  token: `test-token-${index + 1}`, latitude: -6.2, longitude: 106.8,
}));

const fixture = async (t, handler) => {
  const server = createServer(handler);
  await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
  t.after(() => new Promise((resolve) => {
    server.close(resolve);
    server.closeAllConnections();
  }));
  return `http://127.0.0.1:${server.address().port}/api/v1`;
};

const identity = (request, response, id = null) => {
  const tokenId = Number(request.headers.authorization?.split('-').at(-1));
  response.setHeader('Content-Type', 'application/json');
  response.end(JSON.stringify({ success: true, data: { user: {
    id: id ?? tokenId, username: `loadtest_run_${tokenId}`, role: 'sales', is_active: true,
  } } }));
};

test('a burst sends 50 overlapping pings using distinct verified users and request IDs', async (t) => {
  let active = 0;
  let peak = 0;
  let pingId = 0;
  const requests = [];
  const baseUrl = await fixture(t, async (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
    assert.equal(request.url, '/api/v1/location/ping');
    active++;
    peak = Math.max(peak, active);
    let raw = '';
    for await (const chunk of request) raw += chunk;
    requests.push({ token: request.headers.authorization, id: request.headers['x-request-id'], body: JSON.parse(raw) });
    await delay(25);
    active--;
    response.writeHead(201, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ success: true, data: { ping_id: ++pingId, trusted: true } }));
  });

  const report = await runLoadTest({ baseUrl, actors: actors(50), users: 50 });

  assert.equal(report.summary.total, 50);
  assert.equal(report.summary.success, 50);
  assert.equal(report.summary.failed, 0);
  assert.equal(new Set(requests.map((item) => item.token)).size, 50);
  assert.equal(new Set(requests.map((item) => item.id)).size, 50);
  assert.ok(peak > 1, 'requests must overlap rather than run sequentially');
  assert.ok(requests.every((item) => item.body.is_mock_location === false && Number.isFinite(Date.parse(item.body.recorded_at))));
  assert.equal(JSON.stringify(report).includes('test-token-'), false);
});

test('two tokens for the same account stop the run before writing any pings', async (t) => {
  let pings = 0;
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response, 17);
    pings++;
    response.end('{}');
  });
  await assert.rejects(runLoadTest({ baseUrl, actors: actors(2), users: 2 }), /akun berbeda/i);
  assert.equal(pings, 0);
});

test('a production URL is rejected before any HTTP request', async () => {
  await assert.rejects(runLoadTest({ baseUrl: 'https://crm.juraganatap.com/api/v1', actors: actors(1), users: 1 }), /staging/i);
});

test('HTTP 429 is counted as a failure without an automatic retry', async (t) => {
  let pings = 0;
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
    pings++;
    response.writeHead(429, { 'Content-Type': 'application/json' });
    response.end('{"message":"Too Many Attempts."}');
  });
  const report = await runLoadTest({ baseUrl, actors: actors(2), users: 2 });
  assert.equal(pings, 2);
  assert.equal(report.summary.failed, 2);
  assert.equal(report.summary.statuses['429'], 2);
});

test('HTTP 201 with an untrusted location is reported separately from accepted pings', async (t) => {
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
    response.writeHead(201, { 'Content-Type': 'application/json' });
    response.end('{"success":true,"data":{"ping_id":1,"trusted":false,"integrity_reason":"impossible_travel"}}');
  });
  const report = await runLoadTest({ baseUrl, actors: actors(1), users: 1 });
  assert.equal(report.summary.success, 0);
  assert.equal(report.summary.failed, 1);
  assert.equal(report.results[0].reason, 'impossible_travel');
});

test('a stalled response is bounded by the request timeout', async (t) => {
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
  });
  const report = await runLoadTest({ baseUrl, actors: actors(1), users: 1, timeoutMs: 100 });
  assert.equal(report.summary.failed, 1);
  assert.equal(report.results[0].reason, 'timeout');
});

test('a response whose body stalls is also counted as a timeout', async (t) => {
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
    response.writeHead(201, { 'Content-Type': 'application/json' });
    response.flushHeaders();
  });
  const report = await runLoadTest({ baseUrl, actors: actors(1), users: 1, timeoutMs: 100 });
  assert.equal(report.results[0].reason, 'timeout');
});

test('the CLI reads the credentials file and writes a token-free report', async (t) => {
  let pingId = 0;
  const baseUrl = await fixture(t, (request, response) => {
    if (request.url.endsWith('/auth/me')) return identity(request, response);
    response.writeHead(201, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ success: true, data: { ping_id: ++pingId, trusted: true } }));
  });
  const directory = await mkdtemp(resolve('tmp/location-loadtest-cli-'));
  const credentials = join(directory, 'users.json');
  const output = join(directory, 'report.json');
  t.after(async () => {
    await unlink(credentials);
    await unlink(output).catch(() => {});
    await rmdir(directory);
  });
  await writeFile(credentials, JSON.stringify({ users: actors(2) }));
  const child = spawn(process.execPath, [resolve('tools/loadtest/location-ping.mjs'), '--tokens', credentials, '--url', baseUrl, '--users', '2', '--out', output]);
  let terminal = '';
  child.stdout.on('data', (chunk) => { terminal += chunk; });
  child.stderr.on('data', (chunk) => { terminal += chunk; });
  const code = await new Promise((resolveExit, reject) => {
    child.once('error', reject);
    child.once('close', resolveExit);
  });
  assert.equal(code, 0, terminal);
  const report = JSON.parse(await readFile(output, 'utf8'));
  assert.equal(report.summary.success, 2);
  assert.equal(terminal.includes('test-token-'), false);
});
