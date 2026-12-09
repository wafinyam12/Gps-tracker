# SAP customer synchronization repair

Approved scope: the user requested implementation on 9 December 2026, publication of the mobile repair through production OTA, and delivery of the necessary backend files. Earlier audit findings and proposed repairs are the basis of this design. Production source remains in the designated folders; server installation is a separate user action.

## Behavior

- Every real catalog reconciliation fetches SAP afresh. Cached outstanding balances remain available for their existing callers, but cannot reassign customers from an older catalog response.
- A cache lock for branch/database limits contention, while an exclusive SQL branch-row lock held across SAP fetch and reconciliation provides serialization through commit even if the cache lease expires. Lock contention preserves existing data.
- Queued duplicates skip work when a successful synchronization for that account is less than ten minutes old. New unique jobs use an explicit 24-hour pending window on array/database cache drivers, replacing fifteen minutes; abandoned locks remain recoverable. New dispatches have a serialized key version so old job completion cannot release a newer pending lock. Existing serialized jobs retain compatible constructor fields; old dispatch envelopes retain their recorded retry/timeout settings.
- SAP failures preserve the prior catalog, do not advance success/freshness timestamps, and propagate from queue execution so normal retries apply. Ordinary list requests remain available with stored data.
- The existing paginated GET `/stores/available` accepts optional `refresh=1` on its first page. An explicit manual refresh fetches SAP inline, with a sixty second cooldown after a successful manual refresh. It returns optional `meta.catalog_sync` status; older clients and servers remain compatible.
- Mobile reloads stored customer data when the screen receives focus. Pull to refresh requests the manual refresh flag. Searches and pagination never force SAP synchronization. Server failure/busy messages distinguish stored data from a successful update. Responses invalidated by blur or newer requests cannot replace the current list.
- No native dependencies, package IDs, runtime identities, API environment modules, credentials, or production scheduler/cron changes are needed for this repair.

## Alternatives and calls

Adding a delay to every queued job does not prevent stale cached assignments and makes the existing backlog slower. Fetching SAP on every focus/search would add unnecessary load. Keep the existing background schedule, serialize actual reconciliation, and provide an explicit bounded manual refresh.

The user has already authorized execution of the previously discussed repairs and OTA publication; additional design approval is not requested. Work happens in the explicitly designated production source with a backup of touched files, preserving pre-existing work. Deployment of other already approved but unpublished production changes is resolved separately before OTA publication.

## Validation and release

Regression tests cover forced fresh fetch, reassignment in both Sales execution orders, errors and success timestamps, repeated queued jobs, lock contention, cooldown, legacy payloads, role/branch boundaries, and mobile query/notice behavior. Run the existing application suites as well. Export Android with `expo export --clear`, verify production hostname and absence of staging hostname, inspect live EAS channel/runtime metadata, and publish compatible production updates. Deliver a checksummed backend ZIP without secrets, dependencies, or runtime storage, with install/rollback instructions and deployment status recorded separately from approval.
