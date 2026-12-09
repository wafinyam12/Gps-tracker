# CRM API Audit and System Health

## Intent

Give superadmins a CRM page to investigate API errors and inspect basic server health without SSH access. The existing API middleware already logs useful metadata to rotating Laravel files, but those records are not searchable in CRM.

## Goals

- Persist one structured audit row for each API request, including completed error responses and thrown exceptions.
- Show searchable, paginated request history and a detail view containing request ID, time, method, route/action, user and role, HTTP status, duration, submitted field names, validation field names, and exception class when available.
- Retain audit rows for 30 days and prune them automatically.
- Show read-only health checks for Laravel, database connectivity, local storage writability, and database queue backlog/failures where available.
- Restrict all audit and health routes to `superadmin` server-side; show the CRM navigation link only to superadmins.
- Keep API behavior fail-open if audit persistence fails.

## Non-goals and safety boundaries

- Do not persist request/response bodies, tokens, passwords, headers, IP addresses, exception messages, or stack traces.
- Do not probe SAP, R2, or other external services as part of the page load.
- Do not claim that queue backlog proves a worker process is alive; report backlog/failure counts and label unavailable checks clearly.
- Do not add log export or automated polling in this change.

## Approaches

- **Structured database audit table (selected):** reliable filters and pagination in CRM, stable fields, and a clear 30-day retention policy. It adds one best-effort insert per API request.
- **Parse existing Laravel log files:** avoids a schema change and extra database writes, but depends on log formatting and filesystem access and only retains the configured rotating-log window.

The database approach is selected because the user chose it and needs searchable request-level audit history in CRM.

## Design

Extend `ApiRequestLog` to persist safe request metadata in a dedicated table, including a correlated request ID and exception class for thrown API errors. Preserve Laravel's existing logs and response behavior. Add a daily pruning command for records older than 30 days. Add a superadmin-only CRM page with server-side filters and a read-only health summary. Use existing Laravel role middleware for authorization.

## Constraints and calls

- Use existing Laravel 11, Blade CRM styling, database queue configuration, and `Asia/Jakarta` display time.
- Keep API request logging best-effort: database failure must not turn a successful API request into an error.
- Health checks are informational and must not mutate application data.
