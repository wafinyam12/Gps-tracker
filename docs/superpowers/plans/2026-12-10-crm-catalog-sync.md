# CRM Manual SAP Catalog Sync Implementation Plan

> **For agentic workers:** Use superpowers:executing-plans to implement inline in the user-designated production checkout. The user requested the concrete implementation; do not create a separate staging feature or deploy it.

**Goal:** Refresh changed SAP customer assignments immediately from CRM for all eligible Sales or one selected Sales.

**Architecture:** Authorized CRM endpoints enumerate scoped targets and refresh one current account directly using the existing catalog service. A small browser module performs sequential requests and reports actual results independently of the live store-list replacement.

**Tech Stack:** Laravel 11, Blade, browser JavaScript modules, PHPUnit, Node test runner.

**Spec:** `docs/superpowers/specs/2026-12-10-crm-catalog-sync-design.md`

## Global Constraints

- Work in `D:/gps tracker` production source, preserving staging configuration and existing approvals.
- No migration, dependency installation, push, OTA, or deployment.
- Existing mobile manual cooldown and queued freshness remain unchanged for their callers.

## Review Focus

- Identical Sales codes in different branches must never mix customers.
- Stale target lists must not sync disabled, moved, or unauthorized accounts.
- A SAP reassignment immediately after mobile refresh must not hit a cooldown.
- A failed SAP request must not deactivate the previous catalog or report success.
- Background CRM updates must not destroy batch progress; session/network interruption must stop further calls.

## Task 1: Authorized refresh endpoints and list filtering

**Files:** `gps-tracker/tests/Feature/CrmStoreCatalogSyncTest.php`, `gps-tracker/app/Http/Controllers/Web/CrmStoreController.php`, `gps-tracker/routes/web.php`, `gps-tracker/app/Services/MasterData/StoreCatalogSyncService.php`.

**Interfaces:** GET `/crm/stores/catalog-sync/targets?team_id=&sales_id=` returns `data` with target id/name/team_id/team_name/sap_sales_code; POST `/crm/stores/catalog-sync` sends `sales_id` plus expected `team_id` and `sap_sales_code` and returns `data` with sales identity and service status/message/last_synced_at. `refreshForUser(?User $user, bool $force = false): array` preserves existing defaults; CRM uses `force: true`.

- [x] Write route/catalog tests with real reconciliation and fake SAP; run and observe missing endpoints/filter failures.
- [x] Implement scoped eligible-user query, routes, validation, target enumeration, direct refresh, and Sales list filter.
- [x] Run focused tests and existing catalog/store regressions.

## Task 2: CRM control, sequential processing, and delivery record

**Files:** `gps-tracker/resources/views/crm/stores/index.blade.php`, `gps-tracker/public/js/crm-store-sync.js`, `gps-tracker/tests/js/crm-store-sync.test.mjs`, curated/generated release records.

**Interfaces:** `syncCatalogTargets(targets, syncOne, onResult)` sequentially invokes one refresh at a time, records statuses, and stops on transport/session errors; the Blade panel supplies endpoints/CSRF and authorized selectors.

- [x] Write failing browser-orchestration tests, then implement module and Blade controls with progress/results outside the live root.
- [x] Verify scoped selectors, prevent duplicate submission, and retain results/reload link after partial failures.
- [x] Run Node tests, full backend suite, syntax/style checks, and a final independent review.
- [x] Record approval scope, test results, no migration/config, staging UAT not performed, and production deployment pending. Refresh comparison reports/refs without changing HEAD or the real index.

## Task 3: Searchable Sales dropdown (user request, 10 December)

**Files:** `public/js/crm-store-sync.js`, `resources/views/crm/stores/index.blade.php`, `tests/js/crm-store-sync.test.mjs` within the backend, plus release records.

**Design:** Progressively enhance each native Sales select into a searchable combobox using existing styles and no dependency. Match name/branch/SAP code, honor branch restrictions, preserve the submitted selection while typing, and require an explicit result selection. Provide keyboard navigation, empty results, and initialization after CRM live replacement. Native selects remain the submitted source of truth and work when JavaScript is unavailable. Disable the search during sync.

**Interfaces:** `createSalesSearch(options, teamId, selectedValue)` with `find(query)`, `choose(value)`, and `value` keeps search text separate from the selected target. Each option has string `value`, `label`, and `teamId`.

- [x] Observe search tests failing, implement matching/selection and combobox, then pass behavioral tests.
- [x] Verify full backend suite, JS control handlers, and independent review; package a two-file patch and update approval/comparison records. Real-browser visual QA remains unavailable and is documented in the handoff.
