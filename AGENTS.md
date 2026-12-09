# Staging source

This directory is staging source. The backend is `gps-tracker`; the mobile app is `gps-tracker-mobile`. Production source is `D:/gps tracker`.

Implement staging work here. Keep API `https://crm-sales.utomo-dev.xyz/api/v1`, Android package `xyz.utomodev.salesdaily.stagingtest`, channel `staging-test`, and runtime `staging-1.1.7`. Read the mobile SDK instructions before Expo changes. The production API/package/runtime/channel must not be copied into this app.

For each user-approved change, update the canonical record `D:/gps tracker/docs/release/staging-to-production.md` and this directory's `STAGING-TO-PRODUCTION.md` reference copy. Include stable change ID, behavior, files, tests, approval scope and migration/deployment status. Preserve approvals already provided; implementation approval alone does not prove deployment.

Use comparison scripts from `D:/gps tracker/tools/deploy` to refresh backend/mobile diffs and local refs under `refs/compare/` in the existing repository. Those refs are filtered source snapshots, not deployment branches. Do not initialize an unrelated repository and push this flattened backend ZIP layout over the existing monorepo.

When promoting an approved feature, preserve each environment's config. Treat `app.json`, `app.config.js`, `eas.json`, `.env` templates and `src/api/environment.js` as environment-specific. The API client itself is shared. Export with `--clear` and verify the compiled bundle's API hostname before release; do not publish archived trial exports. Do not overwrite production source as an incidental part of a staging task. No push, release or deployment without authorization in the user's task.

## Local Git workflow

This folder is the linked worktree for local branch `staging` of the repository at `D:/gps tracker` (branch `main`). The original extracted staging source is backed up at `D:/sales daily staging-backup-20261209-before-git`. Sync committed main features using `git merge main` from this clean checkout, preserving staging configuration. Legacy local branches named `staging/*` were renamed to `legacy/staging-*` without changing commits or remote branches. The user subsequently authorized publishing main/staging to GitHub on 9 December 2026; see GIT-PUSH-20261209-01. Further pushes require authorization in the current task. Server deployment and OTA publication are separate actions. Read `docs/operations/git-main-staging.md`.
