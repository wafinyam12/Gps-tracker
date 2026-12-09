# Location Ping Smoothing Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Spread routine location uploads without blocking user actions or duplicating database rows on retry.

**Architecture:** A dependency-injected scheduler persists per-user state and shares one upload path across foreground/background tracking. An additive UUID index and per-user transaction make backend replay safe.

**Tech Stack:** Expo SDK 54, SecureStore, Node test runner, Laravel 11, MySQL.

**Spec:** `docs/superpowers/specs/2026-12-08-location-ping-smoothing-design.md`.

## Constraints and review focus

- Preserve the existing dirty workspace and work in the current staging branch; no commit, push, migration against staging, or OTA publication.
- Startup 0–60s; moving 120–150s; stationary 240–300s; native callbacks may arrive late.
- Three retries maximum, Retry-After respected; no retry of permanent 4xx.
- Slow HTTP must not hold the state lock; observations arriving during send remain available.
- A restored scheduler must not reset due times or change an ambiguous pending request's UUID.
- Logout/consent revocation must prevent delayed data from being sent using another account.
- Legacy mobile clients continue accepting HTTP 201 without UUID.
- Older or replayed pings must not move the latest trusted snapshot backwards.

## Task 1: Scheduler and tracking integration

Files: create `gps-tracker-mobile/src/utils/locationPingSchedulerCore.js`, `locationPingScheduler.js`, and `tests/locationPingScheduler.test.mjs`; modify `backgroundTracker.js`, `useLocationTracker.js`, `visitSampleQueueCore.js`, and its cadence test.

Interface: `createLocationPingScheduler({storage, send, createUuid, now, random})` returns `start(ownerId)`, `offer(ownerId, location)`, `flush(ownerId)`, and `clear(ownerId)`. The wrapper rechecks stored identity and consent before upload and uses a 10-second request timeout.

- [x] Write meaningful failing scheduler tests and observe failure.
- [x] Implement the scheduler and integrate both upload paths; keep visits independent.
- [x] Run all mobile tests: 97 passed, no failures (existing Node module-type warnings).

## Task 2: Replay-safe backend

Files: additive location ping migration; `LocationPing.php`, `LocationController.php`, new `Services/LocationPingRecorder.php`, new `tests/Feature/LocationPingDeliveryTest.php`.

Interface: optional `client_uuid` UUID in existing `/api/v1/location/ping`; replay returns the original ping ID/trust/reason with HTTP 201. `LocationPingRecorder::record(User, array)` returns the response data.

- [x] Write failing tests for replay, per-user identity, legacy clients, old observations and snapshot ordering: four expected failing behaviors confirmed before implementation.
- [x] Implement per-user locked transaction and additive unique index.
- [x] Run focused tests, then the full backend suite: 148 passed, 839 assertions; 16 existing PHPUnit deprecations.

## Task 3: Verification and operations

- [x] Review integration and async failure paths; fix any material issue with regression coverage. Independent review confirmed the retry-exhaustion fix and found no remaining important issues in scope.
- [x] Export Android production JS bundle locally and record the result: `tmp/location-ping-ota-117-final`, successful export, SHA-256 in release notes.
- [x] Document deployment order, rollback, device QA, and staging capacity limits in `docs/operations/location-ping-delivery.md`.
- [x] Prepare local-work report and API key recommendation. No staging deployment or OTA publication; operations and security recommendations documented separately.

## Execution ledger

Design timing approved in conversation before this plan. Execute in place because this task builds on already modified tracking/release work in the user's staging checkout. No branch or commit changes.

Pre-flight: Task 1 sends optional UUID and Task 2 accepts it. Backend migration must ship first; old clients omit the field and remain supported.

Ruling: general native polling uses balanced 60–75s callbacks while visit sampling remains high accuracy 60s. Upload timing is an eligibility deadline, not a promise of exact OS callback delivery. This avoids background sleeps and allows retries without tying up a native task. Battery impact needs device QA.

Review regression: a long Retry-After was originally lost when the pending GPS point expired. A new test failed 2-versus-1 uploads; the fix stores cooldown independently of the expiring point. The full mobile suite then passed.

Independent review found that an exhausted observation could be sent again with a new UUID on a later cycle. Expanded test failed 5-versus-4 attempts at 290 seconds, then passed after clearing the exhausted point and preserving an observed-timestamp watermark. The reviewer confirmed both exhaustion paths and cached-observation replay are fixed. Final full mobile result remains 97/97. Backend unchanged after its 148/148 run.

Final artifact: Android HBC SHA-256 `7333F1E033E05372E4436BB849832CE7ADBF06D4080EC5A3589080FC266F91BE`. No external writes performed. Deployment starts with the additive migration alone, then model/service, then controller, to avoid a controller-before-schema window.
