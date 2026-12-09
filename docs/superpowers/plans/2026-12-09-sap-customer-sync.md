# SAP Customer Synchronization Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox syntax for tracking.

**Goal:** Repair customer synchronization and publish the compatible mobile refresh improvement, delivering the backend changes for production.

**Architecture:** Keep the existing SAP, catalog, job and list endpoint boundaries. Add fresh catalog fetches, branch serialization, successful-sync deduplication and bounded manual refresh. Mobile focuses/reloads and opts into manual synchronization only on pull to refresh.

**Tech Stack:** Laravel 11 / PHP 8.2+, Expo SDK 54, React Navigation 7, Node test runner, EAS Update.

**Spec:** `docs/superpowers/specs/2026-12-09-sap-customer-sync-design.md`

## Global Constraints

- Production sources are the existing `gps-tracker` and `gps-tracker-mobile` folders; preserve pre-existing changes and the user's index/branch.
- Runtime/API/package/channel isolation remains unchanged. Publish only verified clean-cache exports, never archived trials.
- Backend installation on the remote server is not claimed without user evidence. No `.env`, storage or vendor files in release packages.

## Review Focus

- Existing serialized jobs must remain loadable and must not replay cached assignments.
- A SAP outage or lock contention preserves customer data and does not claim a successful sync.
- Two Sales codes in one branch cannot race through fetch/reconciliation.
- A valid empty SAP list is distinct from a failed or malformed response.
- OTA remains compatible with installed runtimes and the backend before the new files are uploaded.

### Task 1: Backend consistency and manual refresh

**Files:** `gps-tracker/app/Services/Sap/OutstandingReceivableService.php`, `app/Services/MasterData/StoreCatalogSyncService.php`, `app/Jobs/SyncSapCustomerCatalog.php`, `app/Http/Controllers/Api/StoreController.php`, `tests/Feature/SapCatalogConsistencyTest.php`.

**Interfaces:** `customers(?User, bool $forceRefresh = false): Collection`; catalog methods `refreshQueued(User): void`, `refreshForUser(?User): array`, `syncStatus(?User): array`. Preserve all existing public methods and the job's three constructor parameters.

- [x] Write regression tests against the existing services using isolated SQLite memory storage and fake HTTP; observe expected failures for stale cache, failure freshness and duplicate work.
- [x] Implement fresh fetching, branch lock, successful-sync marker, queue deduplication and retries.
- [x] Add first-page `refresh` validation and optional paginated response metadata; test legacy list and manual refresh/cooldown/failure behavior.
- [x] Run targeted tests and the existing backend suite using the verified local testing database.

### Task 2: Mobile reload and refresh

**Files:** `gps-tracker-mobile/src/screens/StartVisitScreen.js`, `src/utils/customerCatalogRequest.js`, `tests/customerCatalogRequest.test.mjs`.

**Interfaces:** pure request builder and optional sync-status notice; existing `/stores/available` service remains compatible.

- [x] Write request/notice tests and observe missing-helper failures.
- [x] Implement the helper, focus reload, explicit first-page manual refresh, and stale-response cancellation.
- [x] Run all mobile Node tests and a clean-cache Android export; inspect the exported bundle's environment.

### Task 3: Review and delivery

**Files:** release guide, curated approval ledger, generated comparison reports, backend ZIP and hash manifest, OTA metadata.

- [x] Review the implementation independently and resolve material findings with regression coverage.
- [x] Inspect EAS production and legacy production channel mappings, native/runtime compatibility and prior release metadata.
- [x] Publish authorized Android OTA updates from verified release sources; record group IDs and delivery checks.
- [x] Package only required backend changes and installation/rollback instructions. Update approvals, deployment status, comparison reports and snapshot refs.

## Execution record

Execution is authorized by the user's request to run the repairs and publish OTA. Run inline in the designated source rather than creating a different checkout; preserve a touched-file backup. No staging application configuration is promoted. Track progress in `.superpowers/sdd/2026-12-09-sap-customer-sync/progress.md`.
