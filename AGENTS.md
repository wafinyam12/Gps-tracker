# Production and staging source ownership

The user designated `D:/gps tracker` as production source. Keep the requested WIB, daily-target and ping improvements here; the user explicitly chose to separate only staging application configuration.

## Source locations

- Production backend: `D:/gps tracker/gps-tracker`.
- Production mobile: `D:/gps tracker/gps-tracker-mobile`.
- Staging backend: `D:/sales daily staging/gps-tracker` (linked Git worktree, branch `staging`).
- Staging mobile: `D:/sales daily staging/gps-tracker-mobile`.

The production checkout uses local branch `main`; the staging checkout uses local branch `staging` in the same repository. The previous extracted staging folder is preserved in `D:/sales daily staging-backup-20261209-before-git`. Keep branch names distinct from Expo OTA channels. Local branch setup does not authorize a push or deployment.

Work requested specifically for staging belongs in those staging folders. Read their applicable instructions. Do not silently implement staging-only behavior in production source. The mobile SDK instructions in `gps-tracker-mobile/AGENTS.md` still apply.

## Approval record

Record every user-approved change in `docs/release/staging-to-production.md`: stable change ID, behavior, affected files, approval scope, tests, migration/config requirements, staging UAT evidence, and production deployment status. User approval to keep or implement code is distinct from evidence that the change is already deployed. Preserve approvals already given; do not ask again for the same authorization.

Update the generated backend/mobile reports with `tools/deploy/compare-sources.py`. Do not overwrite the curated approval record with generated output. Refresh local Git comparison snapshots with `tools/deploy/snapshot-sources.py` when source changes; the exact commands are in the approval record. The refs under `refs/compare/` are filtered source snapshots for comparison, not release branches or complete development checkouts.

After updating the curated record, synchronize its reference copy at `D:/sales daily staging/STAGING-TO-PRODUCTION.md` when authorized to write that location.

## Promotion

Keep production API/package/runtime/channel and staging API/package/runtime/channel distinct. Promote approved feature changes, preserving `src/api/environment.js`, app config and build profiles. `src/api/client.js` is shared and reads its URL from that environment module. Never copy `.env`, credentials, runtime storage, vendor or node_modules between environments as part of promotion.

Export with a clean Metro cache (`expo export --clear`) and verify the resulting bundle contains its intended API and not the other environment's hostname. A local staging export reused an old production environment substitution during this separation; a clean-cache export removed it. Runtime API URLs are now fixed source constants to avoid that substitution path. Do not publish archived trial exports from `tmp`.

The existing GitHub `origin/main` was still an older September source when checked on 2026-12-08; it is not a verified deployed-production baseline. Do not reset the user's work to that branch. Do not alter the user's real index/working branch while refreshing comparison refs, and do not push, merge, publish OTA, or deploy unless authorized by the user's task.
