# CRM manual SAP catalog sync

The user requested a Master Toko button to refresh customer assignments changed in SAP immediately, for all Sales or one selected Sales, without waiting for the ten-minute scheduler or for Sales to open the mobile app. This authorizes implementation in the designated production source; deployment is separate.

## Approach

Use the existing catalog reconciliation service directly through authenticated CRM requests. The browser processes one account per request, sequentially, so bulk refresh does not wait behind the scheduled queue and does not put every SAP call inside one long HTTP request. Existing queue dispatch would retain the backlog delay; one HTTP request for all accounts would risk hosting timeouts.

## Behavior and scope

- Add a collapsible Sync Katalog SAP panel with branch and Sales selectors, all Sales by default, and per-account progress/results. Keep this panel outside the live-replaced store list.
- Add a Sales filter to the existing Master Toko list, scoped by both branch and normalized SAP Sales code.
- Admin may sync its own branch; superadmin may select any authorized branch. Existing read-only CRM roles retain read-only access.
- Eligible accounts are active Sales/SPV with a branch SAP database and nonblank SAP Sales code, matching scheduled catalog ownership. Deduplicate bulk targets by branch and normalized code. Revalidate each account immediately before its sync.
- CRM refresh bypasses both queued freshness and the mobile manual-refresh cooldown: a recent mobile refresh must not hide a subsequent SAP change. Preserve SAP fresh fetches, branch locks, reconciliation, failure preservation, and the existing mobile cooldown.
- After successful sync, the existing mobile customer endpoint returns the new database assignments immediately on its next request. No push or mobile release is needed; an already rendered phone screen still needs to reload its list.
- Surface failures and interrupted batches honestly; preserve completed results. Keep the page open during bulk processing. Provide a link to reload the filtered store list.
- No schema/config changes, dependency installation, staging feature edits, push, or deployment.

## Validation

Exercise real routes and catalog reconciliation with HTTP-faked SAP and the isolated testing database: branch/role restrictions, eligible and filtered targets, duplicate identities, assignment moves despite recent cached success, next mobile request visibility, invalid/inactive accounts, and SAP failures preserving data. Exercise sequential browser orchestration, progress, partial failures, and interrupted batches with Node tests. Run the backend suite and PHP/JS checks, then update the curated approval record and generated source comparisons.

## User follow-up: searchable Sales dropdown

The user requested search because the Sales list exceeds fifty accounts. Enhance the native Sales selects in both the sync panel and store filters with a dependency-free combobox matching name, branch, and SAP code. Keep search text independent from the submitted selection; require a result to be chosen and prevent Enter on no results from submitting a sync. Respect current branch scope, support keyboard/mouse selection, reinitialize after live replacement, and disable search during an active batch. Ship only the two changed UI files as a patch; server deployment remains a separate user action.
