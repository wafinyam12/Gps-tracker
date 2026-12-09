# CRM Batch User and Branch Upload Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let CRM admins download XLSX templates and batch-create users and branches from validated XLSX/CSV files.

**Architecture:** Keep spreadsheet parsing and row validation in focused CRM services, using the already-installed Laravel Excel package. Validate the entire file before a single database transaction; web controllers only authorize, call services, and render the result.

**Tech Stack:** Laravel 11, Blade, Maatwebsite Laravel Excel / PhpSpreadsheet.

**Spec:** `docs/superpowers/specs/2026-12-03-crm-batch-user-branch-upload-design.md`

## Global Constraints

- Imports are insert-only and all-or-nothing.
- Limit input to 500 worksheet rows after the header and 10 MB; accept `.xlsx` and `.csv`.
- Limit parsed columns to the template width: 10 columns for users and 9 for branches.
- Only `admin` and `superadmin` may import users; branch admins import sole-role Sales users for their own branch only.
- Only `superadmin` may import branches.
- Never flash, render, or log uploaded passwords in row errors or success summaries.
- Do not add a dependency or alter mobile/API contracts.
- Do not add or run tests unless the user asks for testing/verification; run non-test PHP/route/view checks only.
- Preserve unrelated dirty workspace changes and do not commit.

## Review Focus

- Duplicate identifiers within the same file must fail before writes, including identifiers already in the database.
- Foreign branch codes submitted by a branch admin must be rejected; blank branch code uses their assigned branch.
- A malformed workbook, missing header, empty file, or file above row/size limit returns a useful CRM error without a partial import.
- A file with extra columns cannot expand spreadsheet parsing beyond the template width.
- Invalid rows report row numbers and field names without exposing supplied passwords.
- A valid multi-row file writes all rows in one transaction; storage/unique constraint failure rolls the transaction back.

## File Structure

- `gps-tracker/app/Imports/CrmHeadingRowsImport.php`: read first-sheet heading rows through Laravel Excel.
- `gps-tracker/app/Exports/CrmUsersImportTemplateExport.php` and `CrmTeamsImportTemplateExport.php`: header-only text-formatted XLSX templates.
- `gps-tracker/app/Services/Crm/CrmSpreadsheetRows.php`: header, blank-row, and row-count handling shared by imports.
- `gps-tracker/app/Services/Crm/CrmUserBulkImportService.php`: user row normalization, authorization-aware scope validation, duplicate checks, and transactional creation.
- `gps-tracker/app/Services/Crm/CrmTeamBulkImportService.php`: branch row normalization, credential pairing, duplicate checks, and transactional creation.
- `gps-tracker/app/Http/Controllers/Web/CrmUserController.php` and `CrmTeamController.php`: import and template-download actions.
- `gps-tracker/routes/web.php`: active, role-gated import and template routes.
- `gps-tracker/resources/views/crm/users/index.blade.php` and `teams/index.blade.php`: import controls and row-level feedback.

---

### Task 1: Add shared spreadsheet parsing and user bulk import

**Interfaces:**
- `CrmSpreadsheetRows::read(UploadedFile $file, array $expectedHeaders): array` returns `rows`, `errors`, and `error_count`.
- `CrmUserBulkImportService::import(UploadedFile $file, User $actor): array` returns `imported`, `error_count`, and a capped `errors` list.
- On any validation error, `imported` is zero and no writes occur.

- [x] Add a first-sheet `WithHeadingRow` importer and shared parser with strict required headers, blank-row removal, and a bounded 500-row limit.
- [x] Add user validation and normalization for required identity/password/role fields, status, SAP code, branch code, case-normalized in-file duplicates, and database uniqueness.
- [x] Apply admin/superadmin role precedence and branch scope; require active branches for assigned users; reject all foreign branch codes from branch admins.
- [x] Create all valid users and assign their selected roles in one DB transaction; return row-level errors without credential values and roll back on write conflicts.
- [x] Add a header-only XLSX user template with text-formatted columns and clear CRM field names.

### Task 2: Add branch bulk import and templates

**Interfaces:**
- `CrmTeamBulkImportService::import(UploadedFile $file): array` returns `imported`, `error_count`, and a capped `errors` list.
- On any validation error, `imported` is zero and no writes occur.

- [x] Validate branch name/code/DB SAP uniqueness, required coordinates and their bounds, optional fields, active status, and paired UD Portal credentials.
- [x] Normalize DB SAP before uniqueness checks and create all valid branches with spatial `Point` locations in one DB transaction.
- [x] Add a header-only XLSX branch template with text-formatted columns.

### Task 3: Connect CRM routes and import controls

- [x] Add authorized upload and template-download actions to user and branch controllers; accept only XLSX/CSV files up to 10 MB and show safe file-level errors.
- [x] Add `/crm/users/import`, `/crm/users/import-template`, `/crm/branches/import`, and `/crm/branches/import-template`; restrict branch import/template to superadmin.
- [x] Add template links, upload forms, field errors, row error summaries, and success counts to both list pages.
- [x] Run PHP lint, confirm route middleware, run `php artisan view:cache`, and run `git diff --check`; no tests were run.
