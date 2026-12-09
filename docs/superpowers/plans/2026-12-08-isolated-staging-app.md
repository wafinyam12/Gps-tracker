# Isolated Staging App Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Deliver a separately installable staging APK pointing to crm-sales.utomo-dev.xyz and a backend source handoff for the user's staging upload.

**Architecture:** Dynamic Expo configuration derives a staging identity from the existing app.json; EAS profile pins environment, endpoint, channel, and runtime. Production identity stays intact. Backend delivery is a secret-free archive for the user to upload.

**Tech Stack:** Expo SDK 54, EAS Build, Node test runner, Laravel 11/Hostinger PHP.

**Spec:** `docs/superpowers/specs/2026-12-08-isolated-staging-app-design.md`.

## Global constraints and review focus

- New staging package `xyz.utomodev.salesdaily.stagingtest`, channel `staging-test`, runtime `staging-1.1.7`.
- API exactly `https://crm-sales.utomo-dev.xyz/api/v1`; staging refuses a missing or different URL.
- Keep legacy `staging` EAS channel and production build identity unchanged.
- Never upload backend/env/storage/credential material with the EAS build archive.
- Backend archive preserves hidden public rewrite rules and excludes server-specific state/secrets.
- User owns backend deployment; do not change staging data or publish an OTA.

## Task 1: Mobile variant

- [x] Write failing tests in `gps-tracker-mobile/tests/appVariant.test.mjs` for production identity, staging identity, endpoint guard, profile inheritance and legacy-channel avoidance.
- [x] Add `gps-tracker-mobile/app.config.js`; adjust `eas.json`; add root `.easignore` for this monorepo.
- [x] Run all mobile tests (101 passed) and resolve real Expo config for staging/production.
- [x] Inspect the actual EAS upload archive before submitting the build: 115 mobile files, 1,506,154 bytes, required files present, no backend/env/credentials.

## Task 2: Build and handoff

- [x] Start staging Android APK build on the existing EAS project; created new-package remote keystore without exposing keys.
- [x] Create a backend source ZIP excluding secrets/state, including the PHP load tester, and verify its entry list and checksum: 187 entries, all 186 source manifest checksums verified by independent reviewer.
- [x] Document backend deployment, environment settings, migration order and stale-cache clearing in `docs/release/staging-isolated-1.1.7.md`.
- [x] Review variant isolation; wait for EAS completion, verify download, and prepare the artifact link with outstanding device checks. EAS FINISHED, actual APK identity/runtime/channel/API verified; see release verification notes.

## Ledger

The user explicitly requested the new staging app and will upload the backend. Execute in the current staging checkout, preserving its existing work. No commit or branch changes. A new variant in the shared codebase is the implementation choice; no separate EAS project or dependency upgrade is needed.

EAS build `f9415056-03f6-4452-bbde-41fd480e338b`, created 2026-12-08T03:43:54Z. Remote metadata confirms package `xyz.utomodev.salesdaily.stagingtest`, SDK54, runtime `staging-1.1.7`, update channel `staging-test`, version1.1.7/build1. Build status was IN_PROGRESS on the last poll. CLI cache path: `tmp/npm-cache/_npx/e25a38a8cc65d08e/node_modules/eas-cli/bin/run`. Network commands require sandbox escalation; successful commands used EAS_NO_VCS=1, EAS_PROJECT_ROOT=D:/gps tracker, EXPO_NO_DOTENV=1, APP_VARIANT=staging and the explicit staging API. This avoids writing Git metadata in the user's dirty checkout; no Git history/state was changed.

Archive regression: the initial `.easignore` exception ending in `/` did not match the directory path passed by EAS's Windows copy filter, producing an empty local inspection. Changed the exception to `!/gps-tracker-mobile`, verified the actual copied archive and required files before confirming keystore creation/upload. Uploaded archive was710KB compressed. Root/backend state excluded.

Backend artifact metadata: `tmp/staging-backend-package.json`, final file `tmp/sales-daily-backend-staging-20261208-105537.zip`. Ruling: freeze the backend ZIP already handed to the user; it includes the live EAS build page and unchanged backend source. Record final APK artifact information separately instead of replacing a file the user may already be uploading.

Independent review found no material isolation, backend packaging, or deployment-instruction issues. Reviewer did not inspect the remote build/finished APK. `tmp/verify_staging_apk.py` can read actual binary Android manifest/resources and check package/runtime/channel/API strings after download. It was exercised against an existing older APK successfully; pass `--assert-staging` for the new APK. No device installation or backend deployment has been performed.

Final completion: EAS FINISHED. APK `https://expo.dev/artifacts/eas/i6SycJ40qRV9o47PIg6i1JJVmiXmYMMzaQVsho6SSeI.apk`, local `tmp/SalesDailyStaging-1.1.7.apk`,137787063bytes,SHA256`9e22b45218cc5f1e0e51e830df1372d619859fcc5c260c1f14d86382b258b2b9`. Binary manifest confirms package/version/build; resources confirm label/runtime/channel; Hermes bundle contains staging API and no production hostname. `--assert-staging` passed. Final ZIP187entries,186/186manifest checksums pass,no forbidden state entries,SHA256`39dcdfda23b4f5a02e73c710e594ef9925b4f39f571b8bfd0c000994680110c5`. Public endpoint smoke test returned401 without login. No backend deployment, OTA publication, or phone installation performed. See `docs/release/staging-isolated-1.1.7-verification.md`.
