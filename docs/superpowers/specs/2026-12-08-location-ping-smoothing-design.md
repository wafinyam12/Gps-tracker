# Location ping smoothing

The user approved distributing routine location uploads so 50 sales users do not send together, while keeping the app responsive. Map updates outside visits can take about 2–5 minutes. This implements the previously presented timing design; API authentication changes remain recommendations for a later task.

## Approach

Use a shared, persistent mobile scheduler before HTTP is opened. A server-side sleep or a single database queue would still require Sanctum to connect to MySQL first. A sub-second random delay would leave 50 requests within roughly one second. Use startup jitter of 0–60 seconds, moving intervals of 120–150 seconds, stationary intervals of 240–300 seconds, and up to three retries with increasing random delays. Native location callbacks remain best effort: OS suspension and callback timing can delay uploads beyond their due time.

Keep the latest observation and one immutable pending request, not an unbounded ping history. Store these small records in SecureStore, scoped by account. Keep the same UUID across retries; backend uniqueness is `(user_id, client_uuid)`. Save pending state before HTTP. A per-account mutex prevents overlapping sends in the shared JS runtime. A fresh GPS observation replaces obsolete unsent observations. Network work never runs under the state mutation lock.

General tracking uses balanced local observations about once per minute, with a per-device polling offset. This allows a due upload or retry to run without long-running background timers. Preserve one-minute high-accuracy visit sampling and existing batch uploads. Avoid the redundant HomeScreen GPS watcher when background tracking already supplies observations. No ping delay is added to check-in, checkout, photos, or other API calls.

Use speed >= 1 m/s or displacement beyond both 50 m and the combined accuracy radii to infer movement. Ignore malformed, mocked, older-than-five-minute, future-by-over-one-minute, or worse-than-300 m observations for routine pings. These are scheduling/quality controls, not proof against GPS spoofing.

Backend records each UUID once in a transaction locked per user, retains compatibility with clients that omit UUID, returns HTTP 201 on replay, and does not move the trusted snapshot backwards in recorded time. Preserve integrity results on replay. No global serialization, automatic retention deletion, or authentication migration.

## Delivery and verification

Deploy the additive backend migration before mobile OTA. Test deterministic scheduling, restart persistence, bounded retries and Retry-After, concurrent callbacks, account isolation, malformed/stale observations, idempotent replay, legacy clients, and snapshot ordering. Run the mobile and backend suites and an Android export. Physical-device checks and a staging load test are required before claiming the hosting issue is resolved. Changes are prepared locally; deployment and OTA publication are separate actions.
