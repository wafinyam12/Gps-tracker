<?php

namespace App\Services\MasterData;

use App\Jobs\SyncSapCustomerCatalog;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\Sap\OutstandingReceivableService;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class StoreCatalogSyncService
{
    private const CACHE_PREFIX = 'store-catalog:v4';
    private const QUEUED_SYNC_INTERVAL_SECONDS = 600;
    private const MANUAL_REFRESH_COOLDOWN_SECONDS = 60;
    private const DEFAULT_GEOFENCE_RADIUS_METERS = 50;
    private const MAX_GEOFENCE_RADIUS_METERS = 50;

    public function __construct(
        private readonly LocalSapBusinessPartnerProvider $fallbackProvider,
        private readonly OutstandingReceivableService $outstandingReceivableService,
    ) {
    }

    public function sync(bool $onlyActive = false, ?User $user = null, bool $force = false): Collection
    {
        $this->ensureCatalog($onlyActive, $user, $force);

        return $this->queryStores($user, $onlyActive);
    }

    public function activeStores(?User $user = null): Collection
    {
        return $this->sync(true, $user);
    }

    public function allStores(?User $user = null): Collection
    {
        return $this->sync(false, $user);
    }

    public function findByExternalCode(string $externalCode, ?User $user = null): ?Store
    {
        $normalizedCode = $this->normalizeExternalCode($externalCode);
        if (! $normalizedCode) {
            return null;
        }

        $this->ensureCatalog(false, $user);

        return $this->scopeQuery(Store::query(), $user)
            ->select($this->storeColumns())
            ->where('external_bp_code', $normalizedCode)
            ->first();
    }

    public function findById(int $storeId, ?User $user = null, bool $onlyActive = true): ?Store
    {
        $this->ensureCatalog($onlyActive, $user);

        return $this->scopeQuery(Store::query(), $user, $onlyActive)
            ->select($this->storeColumns())
            ->whereKey($storeId)
            ->first();
    }

    /** Apply the authenticated user's customer boundary to a stores query. */
    public function scopeQuery(Builder $query, ?User $user = null, bool $onlyActive = false): Builder
    {
        if ($this->isAreaManager($user)) {
            $query->where('master_source', 'sap_outstanding_receivable');

            if ($user->team_id === null) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('team_id', (int) $user->team_id)
                    ->whereIn('sap_slp_code', array_map('strval', array_keys($this->areaManagerSalesOwnerNames($user))));
            }
        } elseif ($this->hasSapCredentials($user)) {
            $query->where('master_source', 'sap_outstanding_receivable');
            $query->where('team_id', (int) $user->team_id)
                ->where('sap_slp_code', $this->sapSalesCode($user));
        } else {
            $query->where('master_source', 'sap_dummy');
        }

        if ($onlyActive) {
            $query->where('status', 'active');
        }

        return $query;
    }

    /** @return array<string, string> SAP Sales code => owner name in the AM's branch. */
    public function areaManagerSalesOwnerNames(?User $user): array
    {
        if (! $this->isAreaManager($user) || $user->team_id === null) {
            return [];
        }

        $names = User::query()
            ->where('team_id', (int) $user->team_id)
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'sales')->where('guard_name', 'web'))
            ->get(['name', 'slpCode'])
            ->groupBy(fn (User $sales) => $sales->sapSalesCode() ?? '')
            ->filter(fn (Collection $sales, string $code) => $code !== '')
            ->map(fn (Collection $sales) => $sales->pluck('name')
                ->map(fn ($name) => trim((string) $name))
                ->filter(fn (string $name) => $name !== '')
                ->unique()
                ->sort()
                ->values()
                ->implode(', '))
            ->all();

        if ($user->is_active && $user->sapSalesCode()) {
            $names[$user->sapSalesCode()] = trim((string) $user->name);
        }

        return $names;
    }

    public function warm(?User $user = null, bool $onlyActive = false): void
    {
        if (! $this->hasSapCredentials($user)) {
            return;
        }

        $this->sync($onlyActive, $user, true);
    }

    public function refreshQueued(User $user): void
    {
        if (! $this->hasSapCredentials($user)) {
            return;
        }

        try {
            $this->refreshCatalog($user, false, skipRecent: true);
        } catch (Throwable $throwable) {
            $this->recordFailure($user, $throwable);
            throw $throwable;
        }
    }

    public function syncStatus(?User $user): array
    {
        $identity = $this->resolveCatalogIdentity($user);

        return [
            'status' => Cache::has(self::CACHE_PREFIX.':failed:'.$identity)
                ? 'failed'
                : ($this->hasFreshCatalog($identity) ? 'success' : 'cached'),
            'last_synced_at' => Cache::get($this->lastSuccessKey($identity)),
        ];
    }

    public function refreshForUser(?User $user, bool $force = false): array
    {
        if (! $this->hasSapCredentials($user)) {
            return [...$this->syncStatus($user), 'status' => 'unavailable',
                'message' => 'Daftar customer cabang diperbarui otomatis melalui akun Sales.'];
        }

        try {
            // Authorized CRM refreshes must see SAP changes even immediately
            // after a mobile refresh; existing callers retain their cooldown.
            $result = $this->refreshCatalog($user, true, manual: ! $force);

            return [...$this->syncStatus($user), 'status' => $result,
                'message' => $result === 'cooldown'
                    ? 'Daftar terakhir ditampilkan. Tunggu sebentar sebelum sinkronisasi SAP berikutnya.'
                    : null];
        } catch (LockTimeoutException) {
            return [...$this->syncStatus($user), 'status' => 'busy',
                'message' => 'Pembaruan customer sedang berjalan. Daftar terakhir ditampilkan; coba lagi sebentar.'];
        } catch (Throwable $throwable) {
            $this->recordFailure($user, $throwable);

            return [...$this->syncStatus($user), 'status' => 'failed',
                'message' => 'Pembaruan SAP belum berhasil. Daftar customer terakhir tetap ditampilkan.'];
        }
    }

    public function ensureCatalog(bool $onlyActive = false, ?User $user = null, bool $force = false): void
    {
        // AMs share branch Sales catalogs and may additionally own a SAP code.
        if ($this->isAreaManager($user) && ! $this->hasSapCredentials($user)) {
            return;
        }

        $identity = $this->resolveCatalogIdentity($user);

        if (! $force && $this->hasFreshCatalog($identity)) {
            return;
        }

        $hasRows = $this->isAreaManager($user)
            ? Store::query()->where('master_source', 'sap_outstanding_receivable')
                ->where('team_id', (int) $user->team_id)
                ->where('sap_slp_code', $this->sapSalesCode($user))->exists()
            : $this->hasCatalogRows($user);

        if (! $force && $hasRows) {
            $this->scheduleWarmup($user, $onlyActive);

            return;
        }

        try {
            $this->refreshCatalog($user, $onlyActive);
        } catch (Throwable $throwable) {
            $this->recordFailure($user, $throwable);
            if ($force) {
                throw $throwable;
            }
        }
    }

    private function scheduleWarmup(?User $user, bool $onlyActive): void
    {
        if (! $this->hasSapCredentials($user)) {
            return;
        }

        $identity = $this->resolveCatalogIdentity($user);
        if ($this->hasPendingWarmup($identity)) {
            return;
        }

        $pendingSeconds = max(10, (int) config('sap.store_catalog_warmup_seconds', 30));
        Cache::put($this->warmupPendingKey($identity), true, now()->addSeconds($pendingSeconds));

        try {
            SyncSapCustomerCatalog::dispatch(
                (int) $user->id,
                (int) $user->team_id,
                (string) $this->sapSalesCode($user),
            )->onQueue('sap-sync');
        } catch (Throwable $throwable) {
            $this->clearWarmupPending($identity);

            Log::warning('Failed to queue SAP store catalog warmup', [
                'user_id' => $user?->id,
                'db_sap' => $user?->sapDatabase(),
                'slp_code' => $user?->sapSalesCode(),
                'error' => $throwable->getMessage(),
            ]);
        }
    }

    public function normalizeExternalCode(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        $value = trim($value);

        return $value !== '' ? $value : null;
    }

    private function resolveSourceData(?User $user): array
    {
        if ($this->hasSapCredentials($user)) {
            // Outstanding-detail caches must never restore an old Sales assignment.
            $partners = $this->outstandingReceivableService->customers($user, true)
                ->map(fn (array $customer) => $this->mapSapCustomerToStorePartner($customer))
                ->filter(fn (array $partner) => filled($partner['external_bp_code'] ?? null))
                ->unique('external_bp_code')
                ->values();

            return ['source' => 'sap_outstanding_receivable', 'partners' => $partners];
        }

        return [
            'source' => 'sap_dummy',
            'partners' => $this->fallbackProvider->all(),
        ];
    }

    private function refreshCatalog(?User $user, bool $onlyActive, bool $skipRecent = false, bool $manual = false): string
    {
        $refresh = function () use ($user, $skipRecent, $manual): string {
            $identity = $this->resolveCatalogIdentity($user);
            $lastSuccess = Cache::get($this->lastSuccessKey($identity));
            if ($skipRecent && $lastSuccess
                && Carbon::parse($lastSuccess)->greaterThan(now()->subSeconds(self::QUEUED_SYNC_INTERVAL_SECONDS))) {
                $this->clearWarmupPending($identity);
                return 'recent';
            }
            if ($manual && Cache::has(self::CACHE_PREFIX.':manual:'.$identity)) {
                return 'cooldown';
            }

            $resolved = $this->resolveSourceData($user);
            $now = now('Asia/Jakarta');
            $source = $resolved['source'];
            $partners = $resolved['partners'];
            $teamId = $this->hasSapCredentials($user) ? (int) $user->team_id : null;
            $salesCode = $this->hasSapCredentials($user) ? $this->sapSalesCode($user) : null;

            DB::transaction(function () use ($partners, $now, $source, $teamId, $salesCode) {
                $syncedCodes = [];

                $partners->each(function (array $partner) use (&$syncedCodes, $now, $source, $teamId, $salesCode) {
                    $store = $this->upsertPartner($partner, $now, $source, $teamId, $salesCode);

                    if ($store) {
                        $syncedCodes[] = $store->external_bp_code;
                    }
                });

                $this->deactivateMissingStores($source, $syncedCodes, $now, $teamId, $salesCode);
            });
            DB::afterCommit(function () use ($identity, $manual): void {
                $this->markCatalogFresh($identity);
                if ($manual) {
                    Cache::put(self::CACHE_PREFIX.':manual:'.$identity, true, now()->addSeconds(self::MANUAL_REFRESH_COOLDOWN_SECONDS));
                }
                $this->clearWarmupPending($identity);
            });
            return 'success';
        };

        if (! $this->hasSapCredentials($user)) {
            return $refresh();
        }

        // Different Sales in the same branch can own the same CardCode at different times.
        // Hold this lock across both the SAP read and the database transaction.
        $branchKey = self::CACHE_PREFIX.':branch:'.sha1($user->team_id.'|'.$user->sapDatabase());
        return Cache::lock($branchKey, 120)->block(3, function () use ($user, $refresh): string {
            // The SQL lock survives a cache lease expiry and is held until commit.
            return DB::transaction(function () use ($user, $refresh): string {
                Team::query()->whereKey($user->team_id)->lockForUpdate()->firstOrFail();

                return $refresh();
            });
        });
    }

    private function recordFailure(?User $user, Throwable $throwable): void
    {
        $identity = $this->resolveCatalogIdentity($user);
        Cache::put(self::CACHE_PREFIX.':failed:'.$identity, true, now()->addMinutes(10));
        $this->clearWarmupPending($identity);
        Log::warning('Failed to sync SAP store catalog', [
            'user_id' => $user?->id, 'db_sap' => $user?->sapDatabase(),
            'slp_code' => $user?->sapSalesCode(), 'error' => $throwable->getMessage(),
        ]);
    }

    private function lastSuccessKey(string $identity): string
    {
        return self::CACHE_PREFIX.':success:'.$identity;
    }

    private function queryStores(?User $user, bool $onlyActive): Collection
    {
        return $this->scopeQuery(Store::query(), $user, $onlyActive)
            ->select($this->storeColumns())
            ->orderBy('name')
            ->get();
    }

    private function resolveCatalogIdentity(?User $user): string
    {
        if ($this->hasSapCredentials($user)) {
            return 'sap_outstanding_receivable:'.sha1(
                (string) $user?->team_id.'|'
                .trim((string) $user?->sapDatabase()).'|'
                .trim((string) $user?->sapSalesCode())
            );
        }

        return 'sap_dummy';
    }

    private function hasSapCredentials(?User $user): bool
    {
        return $user?->team_id !== null
            && filled($user?->sapDatabase())
            && filled($this->sapSalesCode($user));
    }

    private function isAreaManager(?User $user): bool
    {
        return $user?->hasRole('spv') ?? false;
    }

    private function hasCatalogRows(?User $user): bool
    {
        return $this->scopeQuery(Store::query(), $user)->exists();
    }

    private function sapSalesCode(?User $user): ?string
    {
        return $user?->sapSalesCode();
    }

    private function hasFreshCatalog(string $identity): bool
    {
        return Cache::has($this->freshCatalogKey($identity));
    }

    private function hasPendingWarmup(string $identity): bool
    {
        return Cache::has($this->warmupPendingKey($identity));
    }

    private function markCatalogFresh(string $identity): void
    {
        $ttl = max(1, (int) config('sap.store_catalog_refresh_minutes', 15));
        Cache::put($this->freshCatalogKey($identity), now('Asia/Jakarta')->toISOString(), now()->addMinutes($ttl));
        Cache::put($this->lastSuccessKey($identity), now('Asia/Jakarta')->toISOString(), now()->addDay());
        Cache::forget(self::CACHE_PREFIX.':failed:'.$identity);
    }

    private function mapSapCustomerToStorePartner(array $customer): array
    {
        $externalCode = $this->normalizeExternalCode($customer['card_code'] ?? null);
        $name = trim((string) ($customer['card_name'] ?? ''));
        $address = trim((string) ($customer['address'] ?? ''));
        $picName = trim((string) ($customer['pic_name'] ?? ''));
        $picPhone = trim((string) ($customer['pic_phone'] ?? ''));

        return [
            'external_bp_code' => $externalCode,
            'code' => $externalCode,
            'name' => $name !== '' ? $name : $externalCode,
            'address' => $address !== '' ? $address : null,
            'area' => null,
            'branch' => null,
            'city' => null,
            'status' => 'active',
            'geofence_radius' => self::DEFAULT_GEOFENCE_RADIUS_METERS,
            'pic_name' => $picName !== '' ? $picName : null,
            'pic_phone' => $picPhone !== '' ? $picPhone : null,
            'is_priority' => false,
            'tags' => ['sap_business_partner', 'sap_outstanding_receivable'],
            'master_source' => 'sap_outstanding_receivable',
            'master_payload' => $this->buildCompactMasterPayload($customer),
        ];
    }

    private function upsertPartner(
        array $partner,
        $now,
        string $source,
        ?int $teamId = null,
        ?string $salesCode = null,
    ): ?Store
    {
        $externalCode = $this->normalizeExternalCode($partner['external_bp_code'] ?? $partner['code'] ?? null);
        if (! $externalCode) {
            return null;
        }

        $existingQuery = Store::withTrashed()
            ->where('external_bp_code', $externalCode)
            ->where('master_source', $source);

        if ($teamId !== null) {
            $existingQuery->where('team_id', $teamId);
        } else {
            $existingQuery->whereNull('team_id');
        }

        $existing = $existingQuery->first();

        // Pre-scope records were global. When SAP confirms that a legacy
        // CardCode belongs to this branch, adopt that one row so existing
        // visit history and locally captured coordinates are retained.
        if (! $existing && $teamId !== null && $source === 'sap_outstanding_receivable') {
            $existing = Store::withTrashed()
                ->whereNull('team_id')
                ->where('master_source', $source)
                ->where('external_bp_code', $externalCode)
                ->first();
        }

        $payload = [
            'team_id'          => $teamId,
            'code'             => $partner['code'] ?? $externalCode,
            'external_bp_code' => $externalCode,
            'sap_slp_code'     => $salesCode,
            'name'             => $partner['name'] ?? $externalCode,
            'address'          => $partner['address'] ?? null,
            'area'             => $partner['area'] ?? null,
            'branch'           => $partner['branch'] ?? $partner['area'] ?? $partner['city'] ?? null,
            'city'             => $partner['city'] ?? null,
            'geofence_radius'  => $this->normalizeGeofenceRadius($partner['geofence_radius'] ?? null),
            'pic_name'         => $partner['pic_name'] ?? null,
            'pic_phone'        => $partner['pic_phone'] ?? null,
            'status'           => $partner['status'] ?? 'active',
            'is_priority'      => (bool) ($partner['is_priority'] ?? false),
            'tags'             => array_values(array_unique(array_filter(array_merge(
                $partner['tags'] ?? [],
                [$source]
            )))),
            'master_source'    => $source,
            'master_payload'   => $partner['master_payload'] ?? $partner,
            'last_synced_at'   => $now,
            'assignment_synced_at' => $teamId !== null ? $now : null,
        ];

        if ($existing?->location) {
            $payload['location'] = $existing->location;
        }

        // SAP's catalog payload supplies the default radius on each refresh.
        // Keep any radius already calibrated on the CRM master record.
        if ($existing) {
            $payload['geofence_radius'] = $this->normalizeGeofenceRadius($existing->geofence_radius);
        }

        if ($existing) {
            if ($existing->trashed()) {
                $existing->restore();
            }

            if ($this->sameCatalogPayload($existing, $payload)) {
                $existing->forceFill([
                    'last_synced_at' => $now,
                    'assignment_synced_at' => $teamId !== null ? $now : $existing->assignment_synced_at,
                ])->save();

                return $existing->fresh();
            }

            $existing->fill($payload)->save();

            return $existing->fresh();
        }

        return Store::create($payload);
    }

    private function deactivateMissingStores(
        string $source,
        array $syncedCodes,
        $now,
        ?int $teamId = null,
        ?string $salesCode = null,
    ): void
    {
        $query = Store::query()
            ->where('master_source', $source);

        if ($teamId !== null) {
            $query->where('team_id', $teamId)
                ->where('sap_slp_code', $salesCode);
        } else {
            $query->whereNull('team_id');
        }

        if (! empty($syncedCodes)) {
            $query->whereNotIn('external_bp_code', $syncedCodes);
        }

        $query->update([
            'status' => 'inactive',
            'last_synced_at' => $now,
            'sap_slp_code' => $teamId !== null ? null : DB::raw('sap_slp_code'),
            'assignment_synced_at' => $teamId !== null ? $now : DB::raw('assignment_synced_at'),
        ]);
    }

    private function buildCompactMasterPayload(array $customer): array
    {
        return [
            'source' => 'sap_outstanding_receivable',
            'card_code' => $customer['card_code'] ?? $customer['customer_code'] ?? null,
            'card_name' => $customer['card_name'] ?? $customer['customer_name'] ?? null,
            'address' => $customer['address'] ?? $customer['customer_address'] ?? null,
            'pic_name' => $customer['pic_name'] ?? null,
            'pic_phone' => $customer['pic_phone'] ?? null,
            'payment_terms' => $customer['payment_terms'] ?? null,
            'invoice_count' => (int) ($customer['invoice_count'] ?? $customer['total_document_outstanding'] ?? 0),
            'current_balance' => (float) ($customer['current_balance'] ?? $customer['total_balance'] ?? 0),
        ];
    }

    private function normalizeGeofenceRadius(mixed $radius): int
    {
        $radius = (int) ($radius ?: self::DEFAULT_GEOFENCE_RADIUS_METERS);

        if ($radius <= 0) {
            return self::DEFAULT_GEOFENCE_RADIUS_METERS;
        }

        return min($radius, self::MAX_GEOFENCE_RADIUS_METERS);
    }

    private function sameCatalogPayload(Store $existing, array $payload): bool
    {
        $existingPayload = $existing->master_payload ?? [];

        return $existing->code === $payload['code']
            && (int) $existing->team_id === (int) ($payload['team_id'] ?? null)
            && $existing->external_bp_code === $payload['external_bp_code']
            && $existing->sap_slp_code === ($payload['sap_slp_code'] ?? null)
            && $existing->name === $payload['name']
            && $existing->address === $payload['address']
            && $existing->area === $payload['area']
            && $existing->branch === $payload['branch']
            && $existing->city === $payload['city']
            && $existing->pic_name === ($payload['pic_name'] ?? null)
            && $existing->pic_phone === ($payload['pic_phone'] ?? null)
            && (int) $existing->geofence_radius === (int) $payload['geofence_radius']
            && (bool) $existing->is_priority === (bool) $payload['is_priority']
            && ($existing->status === $payload['status'])
            && ($existingPayload['source'] ?? null) === ($payload['master_payload']['source'] ?? null)
            && ($existingPayload['card_code'] ?? null) === ($payload['master_payload']['card_code'] ?? null)
            && ($existingPayload['card_name'] ?? null) === ($payload['master_payload']['card_name'] ?? null)
            && ($existingPayload['address'] ?? null) === ($payload['master_payload']['address'] ?? null)
            && ($existingPayload['pic_name'] ?? null) === ($payload['master_payload']['pic_name'] ?? null)
            && ($existingPayload['pic_phone'] ?? null) === ($payload['master_payload']['pic_phone'] ?? null)
            && ($existingPayload['payment_terms'] ?? null) === ($payload['master_payload']['payment_terms'] ?? null)
            && (float) ($existingPayload['current_balance'] ?? 0) === (float) ($payload['master_payload']['current_balance'] ?? 0)
            && (int) ($existingPayload['invoice_count'] ?? 0) === (int) ($payload['master_payload']['invoice_count'] ?? 0);
    }

    private function storeColumns(): array
    {
        return [
            'id',
            'team_id',
            'code',
            'external_bp_code',
            'sap_slp_code',
            'name',
            'address',
            'area',
            'branch',
            'city',
            'location',
            'geofence_radius',
            'pic_name',
            'pic_phone',
            'status',
            'is_priority',
            'tags',
            'master_source',
            'last_synced_at',
            'assignment_synced_at',
            'created_at',
            'updated_at',
            'deleted_at',
        ];
    }

    private function freshCatalogKey(string $identity): string
    {
        return self::CACHE_PREFIX.':fresh:'.$identity;
    }

    private function warmupPendingKey(string $identity): string
    {
        return self::CACHE_PREFIX.':pending:'.$identity;
    }

    private function clearWarmupPending(string $identity): void
    {
        Cache::forget($this->warmupPendingKey($identity));
    }
}
