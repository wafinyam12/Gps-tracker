# Mobile Production Release 1.1.7 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Publish production API OTA updates for installed Android runtimes 1.1.5 and 1.1.6, then produce an installable production APK 1.1.7.

**Architecture:** Existing EAS project and Android package stay in place. OTA targets branch `staging` with explicit runtime selection and production environment; the new APK targets channel `production` with the same production API URL.

**Tech Stack:** Expo SDK 54, EAS Build, EAS Update, Android APK.

**Spec:** `docs/superpowers/specs/2026-12-01-mobile-production-release-design.md`

## Global Constraints

- Production API: `https://crm.juraganatap.com/api/v1`.
- New APK version: `1.1.7`, Android versionCode greater than `10`, runtime `1.1.7`.
- Preserve `xyz.utomodev.salesdaily.staging` Android package and existing EAS project/signing.
- Existing APKs are subscribed to channel `staging`; old runtime updates must be published separately for `1.1.5` and `1.1.6`.
- Do not modify backend files or distribute the APK to sales.

## Review Focus

- A missing production variable silently falls back to staging in `src/api/client.js`; inspect the bundled API URL before publishing.
- Runtime `1.1.5` must not receive a bundle requiring native code added in `1.1.6`; inspect native dependencies and avoid publishing if incompatible.
- The two OTA records must each show the intended Android runtime, branch, and production API URL.
- The new Android artifact must be an installable APK, not an AAB.
- The new build must use channel `production`, runtime `1.1.7`, and a versionCode greater than installed build `10`.

---

### Task 1: Release preflight

**Files:** Read `gps-tracker-mobile/app.json`, `gps-tracker-mobile/eas.json`, `gps-tracker-mobile/package.json`, `gps-tracker-mobile/src/api/client.js`, and release documentation.

- [x] Check EAS CLI access/account and production environment variable; set `EXPO_PUBLIC_API_BASE_URL` to the production URL in the EAS production environment if missing.
- [x] Compare the source/native dependencies required by the current JS bundle with Android runtimes 1.1.5 and 1.1.6.
- [x] Export an Android JS bundle with the production URL and verify the bundled URL before OTA publication.

### Task 2: Publish old-runtime OTA updates

**Files:** Temporarily modify and restore `gps-tracker-mobile/app.json` runtimeVersion.

- [x] Publish Android update on branch `staging` with runtimeVersion `1.1.5` and EAS environment `production`; capture update group ID.
- [x] Restore `runtimeVersion.policy=appVersion` while app version remains `1.1.6` and publish Android update on branch `staging` with runtime `1.1.6`; capture update group ID.
- [x] Read both update records and verify branch, platform, runtime, and production URL evidence.

### Task 3: Build production APK 1.1.7

**Files:** Modify `gps-tracker-mobile/app.json`, `gps-tracker-mobile/eas.json`, `gps-tracker-mobile/package.json`, and release documentation.

- [x] Set app and package versions to `1.1.7`; ensure Android versionCode increments above `10` and `runtimeVersion` uses `appVersion` policy.
- [x] Set EAS production profile to `distribution: internal`, Android `buildType: apk`, EAS `environment: production`, `channel: production`, and production API URL.
- [x] Resolve Expo config and verify version, package, channel, artifact type, and API environment.
- [x] Run Android EAS build with production profile and capture build ID/APK URL.
- [x] Read the completed EAS build record and confirm success, APK artifact, runtime `1.1.7`, production channel, and versionCode greater than `10`.

### Task 4: Release handoff

**Files:** Update `docs/release/build-staging.md` or a focused production release note.

- [x] Record the APK link, OTA update IDs, production endpoint, and installation instructions.
- [x] Warn that uninstall erases unsynced encrypted offline visits, photos, and drafts; users should sync and check pending work first.
- [x] Review the final mobile-only diff and report any blocked EAS step with the exact error.
