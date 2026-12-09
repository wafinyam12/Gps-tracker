# CRM API Audit and System Health Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add searchable 30-day API request audit and read-only server health to CRM for superadmins only.

**Architecture:** Extend the API middleware to write safe structured metadata to a dedicated database table, with a scheduled prune command. Add a superadmin-gated CRM controller/page that queries those rows and reports Laravel, database, local storage, and database queue health.

**Tech Stack:** Laravel 11, Eloquent, Blade, Spatie role middleware, existing scheduler.

**Spec:** `docs/superpowers/specs/2026-11-30-crm-api-audit-design.md`

## Global Constraints

- Retain request audit rows for 30 days.
- Never persist request/response bodies, credentials, sensitive headers, IP addresses, exception messages, or stack traces.
- Audit persistence failures must not alter API responses.
- All CRM audit and health routes require `role:superadmin`.
- Health checks are read-only and do not contact SAP or other external services.

## Review Focus

- API exceptions must leave a searchable audit record without exposing exception messages or traces.
- Database audit failure must not fail the API request.
- Non-superadmins must receive a server-side 403 for page and query routes.
- Filters must be validated and pagination must retain selected filters.
- Health checks must report unavailable queue tables/drivers without breaking the CRM page.

---

### Task 1: Persist and retain safe API request metadata

**Files:**
- Create: `gps-tracker/database/migrations/*_create_api_request_logs_table.php`
- Create: `gps-tracker/app/Models/ApiRequestLog.php`
- Modify: `gps-tracker/app/Http/Middleware/ApiRequestLog.php`
- Modify: `gps-tracker/routes/console.php`

**Interfaces:**
- Persist request ID, occurrence time, method, route, action, user ID, role, status, duration, field-name arrays, and exception class.
- Add `system:prune-api-request-logs` and schedule it daily for rows older than 30 days.

- [ ] Add migration/model and scheduled pruning command.
- [ ] Extend middleware for completed responses and thrown exceptions; catch persistence errors so API behavior is unchanged.
- [ ] Inspect schema and middleware paths for safe metadata only.

### Task 2: Add superadmin health and audit query controller

**Files:**
- Create: `gps-tracker/app/Http/Controllers/Web/CrmSystemController.php`
- Modify: `gps-tracker/routes/web.php`

**Interfaces:**
- `index(Request $request)` validates filters, returns paginated audit rows, and attaches read-only health check results.
- Health checks cover Laravel runtime, DB connection, local storage writability, and database queue/failed-job counts when the configured driver supports them.

- [ ] Add the CRM GET route behind `auth` and `role:superadmin`.
- [ ] Implement validated filters for date range, request ID, method, route, user ID, and status class.
- [ ] Implement health checks with safe unavailable states for unsupported or missing queue backends/tables.

### Task 3: Add CRM page and superadmin navigation

**Files:**
- Create: `gps-tracker/resources/views/crm/system/index.blade.php`
- Modify: `gps-tracker/resources/views/crm/layout.blade.php`

- [ ] Add a responsive page matching current CRM styling with health cards, filters, request table, and safe metadata details.
- [ ] Add a navigation link only for a user with the `superadmin` role.
- [ ] Confirm the page contains no raw payload or secret values.

### Task 4: Review and syntax-check the implementation

**Files:** all files above.

- [ ] Run `php -l` on changed PHP files.
- [ ] Run `git diff --check` and inspect the full diff for authorization and data-exposure issues.
- [ ] Do not run or add automated tests unless the user asks for test verification.
