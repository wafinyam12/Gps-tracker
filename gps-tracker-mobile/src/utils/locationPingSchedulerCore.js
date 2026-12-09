const MAX_AGE_MS = 5 * 60 * 1000;
const RETRY_DELAYS_MS = [5000, 15000, 30000];
const keyFor = (ownerId) => `location_ping_v1_${ownerId}`;
const timestampOf = (payload) => Date.parse(payload?.recorded_at);
const fresh = (payload, time) => Number.isFinite(timestampOf(payload))
  && timestampOf(payload) >= time - MAX_AGE_MS && timestampOf(payload) <= time + 60000;

const distanceMeters = (a, b) => {
  const rad = (degrees) => degrees * Math.PI / 180;
  const dLat = rad(a.latitude - b.latitude);
  const dLon = rad(a.longitude - b.longitude);
  const value = Math.sin(dLat / 2) ** 2
    + Math.cos(rad(a.latitude)) * Math.cos(rad(b.latitude)) * Math.sin(dLon / 2) ** 2;
  return 6371000 * 2 * Math.asin(Math.sqrt(Math.min(1, value)));
};

const observationPayload = (location, time, reference) => {
  const coords = location?.coords;
  if (!coords || location.mocked || coords.latitude == null || coords.longitude == null
    || coords.accuracy == null || location.timestamp == null) return null;
  const latitude = Number(coords.latitude);
  const longitude = Number(coords.longitude);
  const accuracy = Number(coords.accuracy);
  const timestamp = Number(location.timestamp);
  if (!Number.isFinite(latitude) || Math.abs(latitude) > 90
    || !Number.isFinite(longitude) || Math.abs(longitude) > 180
    || !Number.isFinite(accuracy) || accuracy < 0 || accuracy > 300
    || !Number.isFinite(timestamp) || timestamp < time - MAX_AGE_MS || timestamp > time + 60000) return null;
  const speed = Number.isFinite(coords.speed) && coords.speed >= 0 ? coords.speed : null;
  const bearing = Number.isFinite(coords.heading) && coords.heading >= 0 && coords.heading <= 360
    ? coords.heading : null;
  const isMoving = (speed !== null && speed >= 1) || Boolean(reference
    && distanceMeters({ latitude, longitude }, reference) > Math.max(50, accuracy + reference.accuracy));
  return {
    latitude, longitude, accuracy, speed, bearing, is_moving: isMoving,
    recorded_at: new Date(timestamp).toISOString(), is_mock_location: false,
  };
};

const retryAfterMs = (error, time) => {
  const response = error?.response;
  const value = response?.headers?.['retry-after']
    ?? response?.data?.retry_after_seconds ?? response?.data?.errors?.retry_after_seconds;
  if (value === undefined || value === null) return 0;
  const seconds = Number(value);
  if (Number.isFinite(seconds) && seconds >= 0) return seconds * 1000;
  const date = Date.parse(value);
  return Number.isFinite(date) ? Math.max(0, date - time) : 0;
};

// Only small state operations are serialized. HTTP must never hold this lock.
export const createLocationPingScheduler = ({ storage, send, createUuid, now = Date.now, random = Math.random }) => {
  let mutation = Promise.resolve();
  const inFlight = new Set();
  const serial = (operation) => {
    const run = mutation.then(operation, operation);
    mutation = run.catch(() => {});
    return run;
  };
  const jitter = (max) => Math.floor(Math.max(0, Math.min(1, random())) * max);
  const save = (ownerId, state) => storage.setItem(keyFor(ownerId), JSON.stringify(state));
  const read = async (ownerId) => {
    const raw = await storage.getItem(keyFor(ownerId));
    if (raw === null) {
      return { version: 1, dueAt: now() + jitter(60000), lastSentAt: null, latest: null, pending: null };
    }
    const state = JSON.parse(raw);
    if (state?.version !== 1 || !Number.isFinite(state.dueAt)) throw new Error('Jadwal lokasi tidak valid.');
    return state;
  };
  const nextCycle = (state, time) => {
    state.lastSentAt = time;
    state.movingDueAt = time + 120000 + jitter(30000);
    state.dueAt = state.latest?.is_moving ? state.movingDueAt : time + 240000 + jitter(60000);
  };

  return {
    start: (ownerId) => serial(async () => { await save(ownerId, await read(ownerId)); }),

    offer: (ownerId, location) => serial(async () => {
      const state = await read(ownerId);
      const payload = observationPayload(location, now(), state.lastSentLocation ?? state.pending?.payload);
      const newestAt = Math.max(timestampOf(state.latest) || 0, timestampOf(state.lastSentLocation) || 0,
        timestampOf(state.pending?.payload) || 0, state.lastObservedAt ?? 0);
      if (!payload || timestampOf(payload) <= newestAt) return false;
      state.latest = payload;
      state.lastObservedAt = timestampOf(payload);
      if (payload.is_moving && state.lastSentAt !== null) {
        state.dueAt = Math.min(state.dueAt, state.movingDueAt);
      }
      await save(ownerId, state);
      return true;
    }),

    flush: async (ownerId) => {
      if (inFlight.has(ownerId)) return { status: 'in_flight' };
      inFlight.add(ownerId);
      try {
        const pending = await serial(async () => {
          const state = await read(ownerId);
          const time = now();
          if (time < (state.notBefore ?? 0)) return null;
          if (state.pending && !fresh(state.pending.payload, time)) state.pending = null;
          if (state.latest && !fresh(state.latest, time)) state.latest = null;
          if (state.pending) {
            if (state.pending.attempts >= 4) {
              if (timestampOf(state.latest) <= timestampOf(state.pending.payload)) state.latest = null;
              state.pending = null;
              nextCycle(state, time);
              await save(ownerId, state);
              return null;
            }
            if (time < state.pending.retryAt) return null;
            state.pending.attempts += 1;
          } else {
            if (!state.latest || time < state.dueAt) return null;
            state.pending = {
              payload: { ...state.latest, client_uuid: createUuid() }, attempts: 1, retryAt: time,
            };
          }
          await save(ownerId, state);
          return state.pending;
        });
        if (!pending) return { status: 'waiting' };

        let failure = null;
        try { await send(pending.payload, ownerId); } catch (error) { failure = error; }
        return await serial(async () => {
          // A logout/clear while HTTP was running must not recreate the old state.
          const raw = await storage.getItem(keyFor(ownerId));
          if (raw === null) return { status: 'cleared' };
          const state = JSON.parse(raw);
          if (state.pending?.payload.client_uuid !== pending.payload.client_uuid) return { status: 'cleared' };
          const time = now();
          if (!failure) {
            state.lastSentLocation = pending.payload;
            if (timestampOf(state.latest) <= timestampOf(pending.payload)) state.latest = null;
            state.pending = null;
            nextCycle(state, time);
            // Use the sent motion classification when no newer observation exists.
            if (!state.latest && pending.payload.is_moving) state.dueAt = state.movingDueAt;
            await save(ownerId, state);
            return { status: 'sent' };
          }
          const status = failure.response?.status;
          const retryable = !status || status === 429 || status >= 500;
          const delay = RETRY_DELAYS_MS[pending.attempts - 1];
          state.notBefore = time + retryAfterMs(failure, time);
          if (retryable && delay !== undefined) {
            state.pending.retryAt = Math.max(time + delay + jitter(15000), state.notBefore);
            await save(ownerId, state);
            return { status: 'retry_scheduled', retry_count: pending.attempts, response_status: status, error_code: failure.code };
          }
          state.pending = null;
          nextCycle(state, time);
          if (timestampOf(state.latest) <= timestampOf(pending.payload)) state.latest = null;
          await save(ownerId, state);
          return { status: 'dropped', response_status: status, error_code: failure.code };
        });
      } finally {
        inFlight.delete(ownerId);
      }
    },

    clear: (ownerId) => serial(() => storage.removeItem(keyFor(ownerId))),
  };
};
