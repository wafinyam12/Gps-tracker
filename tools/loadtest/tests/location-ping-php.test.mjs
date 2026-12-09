import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, rmdir, unlink, writeFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import test from 'node:test';

const fixture = async (t, count, pingHandler, sameUser = false, identityOverride = null) => {
  const server = createServer(async (request, response) => {
    const userId = Number(request.headers.authorization?.split('-').at(-1));
    if (request.url.endsWith('/auth/me')) {
      const override = identityOverride?.(userId, request);
      if (override) {
        response.writeHead(override.status, { 'Content-Type': 'application/json' });
        return response.end(JSON.stringify(override.body));
      }
      response.setHeader('Content-Type', 'application/json');
      return response.end(JSON.stringify({ success: true, data: { user: {
        id: sameUser ? 1 : userId, username: `loadtest_php_${userId}`, role: 'sales', is_active: true,
      } } }));
    }
    await pingHandler(request, response, userId);
  });
  await new Promise((done) => server.listen(0, '127.0.0.1', done));
  const directory = await mkdtemp(resolve('tmp/location-php-test-'));
  const credentials = join(directory, 'users.json');
  const output = join(directory, 'report.json');
  await writeFile(credentials, JSON.stringify({ users: Array.from({ length: count }, (_, i) => ({ token: `php-test-token-${i + 1}`, latitude: -6.2, longitude: 106.8 })) }));
  t.after(async () => {
    await new Promise((done) => { server.close(done); server.closeAllConnections(); });
    await unlink(credentials);
    await unlink(output).catch(() => {});
    await rmdir(directory);
  });
  return async (extra = []) => {
    const urlOption = extra.find((value) => value.startsWith('--url=')) || `--url=http://127.0.0.1:${server.address().port}/api/v1`;
    const child = spawn(process.env.PHP_BINARY || 'php', [
      resolve('tools/loadtest/location-ping.php'), `--tokens=${credentials}`, `--out=${output}`,
      urlOption, `--users=${count}`, ...extra.filter((value) => !value.startsWith('--url=')),
    ]);
    let terminal = '';
    child.stdout.on('data', (chunk) => { terminal += chunk; });
    child.stderr.on('data', (chunk) => { terminal += chunk; });
    const code = await new Promise((done, reject) => { child.once('error', reject); child.once('close', done); });
    const report = await readFile(output, 'utf8').then(JSON.parse).catch(() => null);
    assert.equal(terminal.includes('php-test-token-'), false);
    return { code, report, terminal };
  };
};

test('PHP CLI sends 50 overlapping HTTP pings and writes the latency report', async (t) => {
  let active = 0;
  let peak = 0;
  const ids = new Set();
  const tokens = new Set();
  const run = await fixture(t, 50, async (request, response, userId) => {
    assert.equal(request.url, '/api/v1/location/ping');
    ids.add(request.headers['x-request-id']);
    tokens.add(request.headers.authorization);
    active++;
    peak = Math.max(peak, active);
    let raw = '';
    for await (const chunk of request) raw += chunk;
    const payload = JSON.parse(raw);
    assert.equal(payload.is_mock_location, false);
    assert.ok(Number.isFinite(Date.parse(payload.recorded_at)));
    await delay(25);
    active--;
    response.writeHead(201, { 'Content-Type': 'application/json' });
    response.end(JSON.stringify({ success: true, data: { ping_id: userId, trusted: true } }));
  });
  const result = await run();
  assert.equal(result.code, 0, result.terminal);
  assert.equal(result.report.summary.success, 50);
  assert.equal(result.report.summary.failed, 0);
  assert.equal(ids.size, 50);
  assert.equal(tokens.size, 50);
  assert.ok(peak > 1);
  assert.equal(JSON.stringify(result.report).includes('php-test-token-'), false);
});

test('PHP refuses two tokens belonging to one account before sending pings', async (t) => {
  let pings = 0;
  const run = await fixture(t, 2, (_request, response) => { pings++; response.end('{}'); }, true);
  const result = await run();
  assert.equal(result.code, 1);
  assert.match(result.terminal, /akun berbeda/i);
  assert.equal(pings, 0);
});

test('PHP records 429 and untrusted 201 without retrying them', async (t) => {
  let pings = 0;
  const run = await fixture(t, 2, (_request, response, userId) => {
    pings++;
    response.writeHead(userId === 1 ? 429 : 201, { 'Content-Type': 'application/json' });
    response.end(userId === 1 ? '{}' : '{"success":true,"data":{"ping_id":2,"trusted":false,"integrity_reason":"impossible_travel"}}');
  });
  const result = await run();
  assert.equal(result.code, 1, result.terminal);
  assert.equal(result.report.summary.failed, 2);
  assert.equal(result.report.summary.statuses['429'], 1);
  assert.equal(result.report.results[1].reason, 'impossible_travel');
  assert.equal(pings, 2);
});

test('PHP bounds a stalled HTTP response with a timeout', async (t) => {
  const run = await fixture(t, 1, () => {});
  const result = await run(['--timeout-ms=100']);
  assert.equal(result.code, 1, result.terminal);
  assert.equal(result.report.results[0].reason, 'timeout');
});

test('PHP refuses the production URL', async (t) => {
  let pings = 0;
  const run = await fixture(t, 1, (_request, response) => { pings++; response.end('{}'); });
  const result = await run(['--url=https://crm.juraganatap.com/api/v1']);
  assert.equal(result.code, 1);
  assert.match(result.terminal, /staging/i);
  assert.equal(pings, 0);
});

test('a preflight 500 identifies the failed account and trace ID without blaming its role', async (t) => {
  let pings = 0;
  let traceId;
  const run = await fixture(t, 6, (_request, response) => { pings++; response.end('{}'); }, false, (id, request) => {
    if (id !== 6) return null;
    traceId = request.headers['x-request-id'];
    return { status: 500, body: { message: 'Private database failure details' } };
  });
  const result = await run();
  assert.equal(result.code, 1);
  assert.match(result.terminal, /server.*HTTP 500/i);
  assert.match(result.terminal, /akun #6/i);
  assert.match(traceId || '', /^lt-[a-f0-9]+-pre-6$/);
  assert.ok(result.terminal.includes(traceId));
  assert.doesNotMatch(result.terminal, /role|Private database failure details/i);
  assert.equal(pings, 0);
});

test('a valid identity with an unsuitable role is reported as a role issue', async (t) => {
  let pings = 0;
  const run = await fixture(t, 1, (_request, response) => { pings++; response.end('{}'); }, false, () => ({
    status: 200, body: { success: true, data: { user: { id: 1, username: 'loadtest_admin', role: 'admin', is_active: true } } },
  }));
  const result = await run();
  assert.equal(result.code, 1);
  assert.match(result.terminal, /role/i);
  assert.equal(pings, 0);
});
