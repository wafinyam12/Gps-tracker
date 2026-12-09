import { randomUUID } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { performance } from 'node:perf_hooks';
import { setTimeout as delay } from 'node:timers/promises';
import { pathToFileURL } from 'node:url';
import { parseArgs } from 'node:util';

const STAGING_URL = 'https://crm-sales.utomo-dev.xyz/api/v1';
const allowedHosts = new Set(['crm-sales.utomo-dev.xyz', 'localhost', '127.0.0.1', '[::1]']);
const round = (value) => Math.round(value * 100) / 100;
class InputError extends Error {}

const boundedInteger = (value, min, max, label) => {
  if (!Number.isInteger(value) || value < min || value > max) {
    throw new InputError(`${label} harus bilangan bulat ${min}–${max}.`);
  }
};

const requestJson = async (url, options, timeoutMs, signal) => {
  const timeout = AbortSignal.timeout(timeoutMs);
  const response = await fetch(url, {
    ...options, redirect: 'manual',
    signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
  });
  let body = null;
  try { body = await response.json(); } catch (error) {
    if (timeout.aborted || signal?.aborted) throw error;
  }
  return { status: response.status, body };
};

const summarize = (results) => {
  const times = results.map((item) => item.duration_ms).sort((a, b) => a - b);
  const percentile = (value) => times.length ? times[Math.max(0, Math.ceil(times.length * value) - 1)] : null;
  const statuses = {};
  for (const item of results) {
    const key = String(item.status ?? item.reason);
    statuses[key] = (statuses[key] || 0) + 1;
  }
  const ids = results.filter((item) => item.ok).map((item) => item.ping_id);
  return {
    total: results.length,
    success: results.filter((item) => item.ok).length,
    failed: results.filter((item) => !item.ok).length,
    statuses,
    latency_ms: { min: times[0] ?? null, p50: percentile(0.5), p95: percentile(0.95), max: times.at(-1) ?? null },
    duplicate_ping_ids: ids.length - new Set(ids).size,
  };
};

export async function runLoadTest({
  baseUrl = STAGING_URL, actors = [], users = 50, rounds = 1, pauseMs = 10000,
  timeoutMs = 15000, signal, onRound = () => {},
}) {
  const url = new URL(baseUrl);
  if (!allowedHosts.has(url.hostname) || !['http:', 'https:'].includes(url.protocol)
    || (url.hostname === 'crm-sales.utomo-dev.xyz' && url.protocol !== 'https:')
    || url.username || url.password || url.search || url.hash || url.pathname.replace(/\/$/, '') !== '/api/v1') {
    throw new InputError('URL hanya boleh backend staging yang dikenal atau localhost dengan path /api/v1.');
  }
  baseUrl = url.href.replace(/\/$/, '');
  boundedInteger(users, 1, 100, 'users');
  boundedInteger(rounds, 1, 10, 'rounds');
  boundedInteger(pauseMs, 10000, 300000, 'pause-ms');
  boundedInteger(timeoutMs, 100, 60000, 'timeout-ms');
  if (!Array.isArray(actors) || actors.length < users) throw new InputError(`Perlu minimal ${users} token akun uji.`);
  const selected = actors.slice(0, users).map((actor) => {
    const latitude = actor.latitude ?? -6.2;
    const longitude = actor.longitude ?? 106.8;
    if (typeof actor.token !== 'string' || !actor.token.trim()
      || !Number.isFinite(latitude) || Math.abs(latitude) > 90
      || !Number.isFinite(longitude) || Math.abs(longitude) > 180) {
      throw new InputError('Token atau koordinat akun uji tidak valid.');
    }
    return { ...actor, token: actor.token.trim(), latitude, longitude };
  });
  if (new Set(selected.map((actor) => actor.token)).size !== users) throw new InputError('Gunakan token dari akun berbeda.');

  // Identity checks are outside the timed burst and bounded to five concurrent reads.
  let cursor = 0;
  await Promise.all(Array.from({ length: Math.min(5, users) }, async () => {
    while (cursor < users) {
      const actor = selected[cursor++];
      const { status, body } = await requestJson(`${baseUrl}/auth/me`, {
        headers: { Accept: 'application/json', Authorization: `Bearer ${actor.token}` },
      }, timeoutMs, signal);
      const user = body?.data?.user;
      if (status !== 200 || !user?.id || !user.username?.startsWith('loadtest_')
        || !['sales', 'spv'].includes(user.role) || !user.is_active) {
        throw new InputError(`Preflight gagal (HTTP ${status}): gunakan akun dummy aktif berawalan loadtest_ dengan role sales/spv.`);
      }
      actor.user_id = user.id;
    }
  }));
  if (new Set(selected.map((actor) => actor.user_id)).size !== users) throw new InputError('Token harus milik akun berbeda, bukan beberapa token satu akun.');

  const runId = randomUUID().replaceAll('-', '').slice(0, 12);
  const startedAt = new Date().toISOString();
  const results = [];
  const bursts = [];
  for (let wave = 1; wave <= rounds && !signal?.aborted; wave++) {
    const waveStart = performance.now();
    const waveResults = await Promise.all(selected.map(async (actor) => {
      const requestId = `lt-${runId}-${wave}-${actor.user_id}`;
      const started = performance.now();
      try {
        const { status, body } = await requestJson(`${baseUrl}/location/ping`, {
          method: 'POST',
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', Authorization: `Bearer ${actor.token}`, 'X-Request-ID': requestId },
          body: JSON.stringify({
            latitude: actor.latitude, longitude: actor.longitude, accuracy: 10, speed: 0,
            is_moving: false, is_mock_location: false, recorded_at: new Date().toISOString(),
          }),
        }, timeoutMs, signal);
        const ok = status === 201 && body?.success === true && body?.data?.trusted === true && Number.isInteger(body?.data?.ping_id);
        const reason = ok ? null : status !== 201 ? `http_${status}`
          : /^[a-z_]{1,60}$/.test(body?.data?.integrity_reason || '') ? body.data.integrity_reason : 'invalid_or_untrusted_response';
        return { request_id: requestId, user_id: actor.user_id, wave, status, ok, ping_id: Number.isInteger(body?.data?.ping_id) ? body.data.ping_id : null, reason, duration_ms: round(performance.now() - started) };
      } catch (error) {
        const reason = signal?.aborted ? 'interrupted' : error.name === 'TimeoutError' ? 'timeout' : 'network_error';
        return { request_id: requestId, user_id: actor.user_id, wave, status: null, ok: false, ping_id: null, reason, duration_ms: round(performance.now() - started) };
      }
    }));
    results.push(...waveResults);
    const burst = { wave, wall_ms: round(performance.now() - waveStart), ...summarize(waveResults) };
    bursts.push(burst);
    onRound(burst);
    if (wave < rounds && !signal?.aborted) {
      try { await delay(pauseMs, undefined, { signal }); } catch (error) {
        if (!signal?.aborted) throw error;
      }
    }
  }
  return { run_id: runId, base_url: baseUrl, started_at: startedAt, finished_at: new Date().toISOString(), users, planned_rounds: rounds, interrupted: Boolean(signal?.aborted), summary: summarize(results), bursts, results };
}

async function main() {
  const { values } = parseArgs({ options: {
    tokens: { type: 'string' }, url: { type: 'string', default: STAGING_URL },
    users: { type: 'string', default: '50' }, rounds: { type: 'string', default: '1' },
    'pause-ms': { type: 'string', default: '10000' }, 'timeout-ms': { type: 'string', default: '15000' },
    out: { type: 'string' }, help: { type: 'boolean', default: false },
  } });
  if (values.help) {
    console.log('node tools/loadtest/location-ping.mjs --tokens tmp/location-loadtest.json --users 50 --rounds 1\nOpsional: --rounds 3 --pause-ms 10000 --timeout-ms 15000 --out tmp/report.json\nHanya staging/localhost; akun dummy loadtest_; tidak melakukan retry otomatis.');
    return;
  }
  if (!values.tokens) throw new InputError('Isi --tokens dengan path file JSON akun uji.');
  let fixture;
  try { fixture = JSON.parse(await readFile(resolve(values.tokens), 'utf8')); }
  catch { throw new InputError('File token tidak dapat dibaca atau format JSON tidak valid.'); }
  const controller = new AbortController();
  const interrupt = () => controller.abort();
  process.once('SIGINT', interrupt);
  try {
    const report = await runLoadTest({
      baseUrl: values.url, actors: Array.isArray(fixture) ? fixture : fixture.users,
      users: Number(values.users), rounds: Number(values.rounds), pauseMs: Number(values['pause-ms']), timeoutMs: Number(values['timeout-ms']), signal: controller.signal,
      onRound: (burst) => console.log(`Gelombang ${burst.wave}: ${burst.success}/${burst.total} sukses; gagal ${burst.failed}; p95 ${burst.latency_ms.p95} ms; HTTP ${JSON.stringify(burst.statuses)}`),
    });
    const output = resolve(values.out || `tmp/location-loadtest-report-${report.run_id}.json`);
    await mkdir(dirname(output), { recursive: true });
    await writeFile(output, `${JSON.stringify(report, null, 2)}\n`, { flag: 'wx', mode: 0o600 });
    console.log(`Run ID: ${report.run_id}\nHasil: ${output}\nTotal: ${report.summary.success}/${report.summary.total} sukses; p50 ${report.summary.latency_ms.p50} ms; p95 ${report.summary.latency_ms.p95} ms; max ${report.summary.latency_ms.max} ms.`);
    process.exitCode = report.interrupted ? 130 : report.summary.failed || report.summary.duplicate_ping_ids ? 1 : 0;
  } finally { process.removeListener('SIGINT', interrupt); }
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  main().catch((error) => {
    console.error(error instanceof InputError ? error.message : 'Pengujian gagal disiapkan. Periksa koneksi staging, file token, izin file output, dan parameter. Jalankan --help untuk contoh.');
    process.exitCode = 1;
  });
}
