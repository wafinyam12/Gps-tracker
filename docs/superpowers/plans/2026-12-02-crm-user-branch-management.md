# CRM User and Branch Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add CRM web pages for managing users and branches, matching the mobile app's fields, actions, and role boundaries.

**Architecture:** Use session-authenticated Laravel web routes, dedicated CRM controllers, and Blade views. Reuse `UserRequest` and `TeamRequest` for their existing validation, while the web controllers apply record-level branch checks and return redirects with flash messages. Extend the existing CRM layout with role-gated navigation.

**Tech Stack:** Laravel, Blade, Eloquent, Spatie roles, existing Vite/Tailwind setup.

**Spec:** `docs/superpowers/specs/2026-12-02-crm-user-branch-management-design.md`

## Global Constraints

- Keep all user-facing changes inside the Laravel CRM web app; do not change the mobile app, API routes, or API response contracts.
- Only `admin` and `superadmin` may open user and branch management.
- Admins manage Sales users and their own branch only; superadmins manage all users, roles, and branches.
- Superadmin role takes precedence over overlapping roles; branch admin scope includes only accounts whose sole role is Sales.
- Do not expose or flash either password. A blank UD Portal password retains the stored value while its username remains set; clearing the username clears both credentials.
- Use existing validation, soft deletes, token revocation, and branch-membership deletion protection.
- Reject inactive CRM sessions on user/branch management routes.
- Keep existing uncommitted changes in `routes/web.php` and `resources/views/crm/layout.blade.php` intact.

## Review Focus

- Cross-branch IDs submitted by a branch admin must be rejected, even if a URL is constructed manually.
- A user must not deactivate or delete their own account.
- Duplicate usernames, emails, employee IDs, SAP codes, branch codes, or SAP databases must return field errors.
- A branch with members must remain undeletable.
- Stored UD Portal passwords must not appear in HTML or be cleared by a blank edit field.

## File Structure

- `gps-tracker/app/Http/Controllers/Web/CrmUserController.php`: user filtering, forms, persistence, activation, and deletion.
- `gps-tracker/app/Http/Requests/CrmUserRequest.php`: CRM user validation based on superadmin precedence, extending shared `UserRequest` rules.
- `gps-tracker/app/Http/Controllers/Web/CrmTeamController.php`: branch listing, forms, persistence, and deletion.
- `gps-tracker/app/Http/Requests/UserRequest.php` and `gps-tracker/app/Http/Requests/TeamRequest.php`: normalize identifiers before uniqueness validation.
- `gps-tracker/app/Http/Middleware/EnsureUserIsActive.php`, `gps-tracker/app/Http/Middleware/SanitizeInput.php`, and `gps-tracker/bootstrap/app.php`: active web-session handling and preservation/protection of UD Portal credentials.
- `gps-tracker/resources/views/crm/users/{index,form}.blade.php`: user list and form.
- `gps-tracker/resources/views/crm/teams/{index,form}.blade.php`: branch list and form.
- `gps-tracker/routes/web.php`: role-protected CRM CRUD routes.
- `gps-tracker/resources/views/crm/layout.blade.php`: navigation links for authorized roles.

---

### Task 1: Add user management

**Files:**
- Create: `gps-tracker/app/Http/Controllers/Web/CrmUserController.php`
- Create: `gps-tracker/app/Http/Requests/CrmUserRequest.php`
- Create: `gps-tracker/resources/views/crm/users/index.blade.php`
- Create: `gps-tracker/resources/views/crm/users/form.blade.php`
- Modify: `gps-tracker/routes/web.php`
- Modify: `gps-tracker/app/Http/Requests/UserRequest.php`

**Interfaces:**
- Controller actions: `index(Request)`, `create()`, `store(CrmUserRequest)`, `edit(Request, User)`, `update(CrmUserRequest, User)`, `toggleActive(Request, User)`, and `destroy(Request, User)`.
- `CrmUserRequest` extends `UserRequest`; it adjusts the SAP-code uniqueness scope when one account has both `superadmin` and `admin` roles.
- All mutating actions return redirects to `crm.users.index` with success messages; failed validation redirects back with Laravel field errors.
- Routes use `{user}` model binding so `UserRequest` can identify the edited record for uniqueness rules.

- [x] Add routes under `auth`, active-account middleware, and `role:admin|superadmin`: list, create form, store, edit form, update, toggle-active, and delete.
- [x] Implement `index` with search across name/username/email/employee ID, filters for role/status, pagination, and superadmin-only branch filtering. Scope branch admins to their own sole-role Sales users.
- [x] Implement create/edit/store/update using `CrmUserRequest`; explicitly scope admin records, reject submitted foreign branch IDs, give superadmin precedence over overlapping roles, normalize username before uniqueness validation, normalize phone numbers like `src/utils/phone.js`, hash supplied passwords, and sync the selected role in a database transaction.
- [x] Implement toggle/delete with record access checks, prevent self-deactivation and self-deletion, revoke Sanctum tokens when deactivating/deleting, and soft-delete users.
- [x] Add a Blade list with result count, search/filters, role/status/branch, pagination, empty state, add/edit actions, and confirmation for user status/delete actions.
- [x] Add a Blade form for identity, contact, password, role, SAP sales code, branch, and active status. Show all roles to superadmin; lock branch admins to Sales and their own branch; omit password value and preserve it when blank.
- [x] Run PHP syntax checks and `php artisan route:list --path=crm/users`; seven route actions are registered.

### Task 2: Add branch management

**Files:**
- Create: `gps-tracker/app/Http/Controllers/Web/CrmTeamController.php`
- Create: `gps-tracker/resources/views/crm/teams/index.blade.php`
- Create: `gps-tracker/resources/views/crm/teams/form.blade.php`
- Modify: `gps-tracker/routes/web.php`
- Modify: `gps-tracker/app/Http/Requests/TeamRequest.php`
- Modify: `gps-tracker/app/Http/Middleware/SanitizeInput.php`
- Modify: `gps-tracker/bootstrap/app.php`

**Interfaces:**
- Controller actions: `index(Request)`, `create()`, `store(TeamRequest)`, `edit(Request, Team)`, `update(TeamRequest, Team)`, and `destroy(Request, Team)`.
- Branch edit/update permits superadmins across branches and admins only for their own branch. Branch create/delete is superadmin-only.

- [x] Add branch list/create/store/edit/update/delete routes under the CRM admin roles; protect create/store/delete routes with `role:superadmin`.
- [x] Implement a searchable, paginated branch list scoped to the admin's own branch and unscoped for superadmin, with member count, DB SAP, area, coordinates availability, and status.
- [x] Implement create/edit/store/update using `TeamRequest`; assert branch access for admin edits, uppercase DB SAP, save coordinates as `Point`, normalize nullable UD Portal fields, preserve stored password on blank input, and apply form status.
- [x] Implement superadmin-only branch deletion in a transaction that locks the branch through the membership check; reject deletion while any member exists.
- [x] Add Blade list and form for name, code, area, DB SAP, UD Portal username/password, latitude/longitude, and active status. Never place stored secret values in HTML; show only whether one is already stored.
- [x] Run PHP syntax checks and `php artisan route:list --path=crm/branches`; access-specific routes are present.

### Task 3: Connect navigation and verify the CRM build

**Files:**
- Modify: `gps-tracker/resources/views/crm/layout.blade.php`
- Modify: `gps-tracker/app/Http/Middleware/EnsureUserIsActive.php`
- Verify: `gps-tracker/routes/web.php`, both new controllers, all four new views.

**Interfaces:**
- Navigation links target `crm.users.index` and `crm.branches.index` and appear only when the authenticated user has `admin` or `superadmin` role.

- [x] Add responsive CRM navigation links in the existing layout without replacing existing audit or logout controls; require active accounts on user/branch management routes.
- [x] Review both forms and lists for CSRF, method spoofing, escaped output, field errors, flash messages, empty states, responsive table behavior, and visible keyboard focus.
- [x] Run PHP syntax checks on the new controllers, affected FormRequests, middleware, and bootstrap config; `php artisan view:cache` succeeded and `php artisan route:list --path=crm --json` listed 13 management routes. `npm.cmd run build` was attempted but is blocked because local `node_modules` lacks the declared `autoprefixer` package and offline installation returned `ENOTCACHED`.
- [x] Confirm the planned CRM files are present and preserve unrelated workspace changes already in progress; the workspace contains pre-existing edits outside this feature, so the overall diff is broader than this plan.
