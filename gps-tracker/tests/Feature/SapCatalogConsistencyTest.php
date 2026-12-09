<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\StoreController;
use App\Jobs\SyncSapCustomerCatalog;
use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\MasterData\StoreCatalogSyncService;
use Carbon\Carbon;
use Illuminate\Bus\UniqueLock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Spatie\Permission\Models\Role;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SapCatalogConsistencyTest extends TestCase
{
    private StoreCatalogSyncService $catalog;
    private array $remote;
    private bool $failSap = false;
    private ?array $payloadOverride = null;
    private ?string $rawPayloadOverride = null;
    private ?\Closure $onSapFetch = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'logging.default' => 'null',
            'sap.outstanding_receivable_base_url' => 'https://sap-test.invalid/customers',
            'sap.outstanding_receivable_cache_minutes' => 10,
        ]);
        DB::purge('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'code', 'db_sap'] as $column) $table->string($column);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            foreach (['name', 'username', 'email', 'password', 'slpCode'] as $column) $table->string($column)->nullable();
            $table->unsignedBigInteger('team_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->integer('expiration');
        });
        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });
        config(['cache.stores.database.connection' => 'sqlite', 'cache.stores.database.lock_connection' => 'sqlite',
            'cache.stores.database.table' => 'cache', 'cache.stores.database.lock_table' => 'cache_locks']);
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('team_id')->nullable();
            foreach (['code', 'external_bp_code', 'sap_slp_code', 'name', 'address', 'area', 'branch', 'city',
                'location', 'pic_name', 'pic_phone', 'status', 'tags', 'master_source', 'master_payload'] as $column) {
                $table->text($column)->nullable();
            }
            $table->integer('geofence_radius')->nullable();
            $table->boolean('is_priority')->default(false);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('assignment_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['team_id', 'external_bp_code']);
        });
        Carbon::setTestNow(Carbon::parse('2026-12-09 09:00:00', 'Asia/Jakarta'));
        Sleep::fake(true, true);
        $this->remote = ['541' => [$this->customer('MOVED')], '538' => []];
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($this->onSapFetch) ($this->onSapFetch)();
            if ($this->failSap) return Http::response(['status' => 'error'], 503);
            if ($this->rawPayloadOverride !== null) return Http::response($this->rawPayloadOverride, 200, ['Content-Type' => 'application/json']);
            if ($this->payloadOverride !== null) return Http::response($this->payloadOverride, 200);
            return Http::response(['status' => 'success', 'data' => $this->remote[basename($request->url())]], 200);
        });
        $this->catalog = app(StoreCatalogSyncService::class);
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(string $code): array
    {
        return ['Customer Code' => $code, 'Customer Name' => 'Store '.$code, 'Invoices' => []];
    }

    private function sales(string $code, ?Team $team = null, string $role = 'sales'): User
    {
        $team ??= Team::firstOrCreate(['code' => 'TEST'], ['name' => 'Test', 'db_sap' => 'TEST_DB']);
        $user = User::create(['name' => 'Sales '.$code, 'username' => $code.'-'.$team->id,
            'email' => $code.'-'.$team->id.'@example.test', 'password' => 'password',
            'team_id' => $team->id, 'slpCode' => $code, 'is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));
        return $user->load('team');
    }

    private function available(User $user, array $params = []): array
    {
        $request = Request::create('/api/v1/stores/available', 'GET', ['page' => 1, 'per_page' => 25, ...$params]);
        $request->setUserResolver(fn () => $user);
        return app(StoreController::class)->available($request, $this->catalog)->getData(true);
    }

    public function test_forced_catalog_refresh_discovers_new_customer_despite_cached_empty_sap_response(): void
    {
        $user = $this->sales('538');
        $this->catalog->sync(false, $user, true);
        $this->remote['538'] = [$this->customer('NEW')];
        $this->catalog->sync(false, $user, true);
        $this->assertSame('538', Store::where('external_bp_code', 'NEW')->value('sap_slp_code'));
        Http::assertSentCount(2);
    }

    public function test_old_sales_sync_cannot_revert_a_moved_customer_from_an_old_sap_cache(): void
    {
        $old = $this->sales('541');
        $new = $this->sales('538');
        $this->catalog->sync(false, $old, true);
        $id = Store::where('external_bp_code', 'MOVED')->value('id');
        $this->catalog->sync(false, $new, true);
        $this->remote = ['541' => [], '538' => [$this->customer('MOVED')]];
        $this->catalog->sync(false, $new, true);
        $this->catalog->sync(false, $old, true);
        $store = Store::findOrFail($id);
        $this->assertSame('538', $store->sap_slp_code);
        $this->assertSame('active', $store->status);
        $this->assertSame(1, Store::where('external_bp_code', 'MOVED')->count());
    }

    public function test_failed_sap_sync_preserves_customer_and_propagates_the_error(): void
    {
        $user = $this->sales('541');
        $this->catalog->sync(false, $user, true);
        $before = Store::firstOrFail()->getRawOriginal('last_synced_at');
        $lastSuccess = $this->catalog->syncStatus($user)['last_synced_at'];
        $this->assertNotNull($lastSuccess);
        $this->failSap = true;
        Carbon::setTestNow(Carbon::now()->addMinutes(20));
        $caught = null;
        try { $this->catalog->sync(false, $user, true); } catch (\Throwable $error) { $caught = $error; }
        $this->assertNotNull($caught, 'A queue caller must be able to retry a failed SAP request.');
        $this->assertSame('active', Store::firstOrFail()->status);
        $this->assertSame($before, Store::firstOrFail()->getRawOriginal('last_synced_at'));
        $this->assertSame($lastSuccess, $this->catalog->syncStatus($user)['last_synced_at']);
    }

    public function test_queued_duplicates_skip_recent_success_and_sync_again_after_ten_minutes(): void
    {
        $user = $this->sales('541');
        $job = new SyncSapCustomerCatalog($user->id, $user->team_id, '541');
        $job->handle($this->catalog);
        $this->remote['541'][] = $this->customer('NEXT');
        $job->handle($this->catalog);
        Http::assertSentCount(1);
        $this->assertFalse(Store::where('external_bp_code', 'NEXT')->exists());
        Carbon::setTestNow(Carbon::now()->addMinutes(11));
        $job->handle($this->catalog);
        Http::assertSentCount(2);
        $this->assertTrue(Store::where('external_bp_code', 'NEXT')->exists());
    }

    public static function cacheDrivers(): array
    {
        return ['array' => ['array'], 'production database driver' => ['database']];
    }

    #[DataProvider('cacheDrivers')]
    public function test_pending_jobs_deduplicate_long_backlogs_and_allow_orphan_lock_recovery(string $driver): void
    {
        $user = $this->sales('538');
        $job = new SyncSapCustomerCatalog($user->id, $user->team_id, '538');
        $lock = new UniqueLock(Cache::store($driver));
        $this->assertTrue($lock->acquire($job));
        Carbon::setTestNow(Carbon::now()->addHours(2));
        $this->assertFalse($lock->acquire($job), 'A pending job must not acquire a duplicate after its old TTL.');
        Carbon::setTestNow(Carbon::now()->addDays(2));
        $this->assertTrue($lock->acquire($job), 'An orphaned lock must eventually be recoverable on every cache driver.');
        $lock->release($job);
        $this->assertTrue($lock->acquire($job));
    }

    public function test_manual_refresh_has_a_success_cooldown_and_can_read_new_sap_data_afterwards(): void
    {
        $user = $this->sales('538');
        $this->remote['538'] = [$this->customer('ONE')];
        $first = $this->catalog->refreshForUser($user);
        $this->remote['538'][] = $this->customer('TWO');
        $second = $this->catalog->refreshForUser($user);
        $this->assertSame('success', $first['status']);
        $this->assertSame('cooldown', $second['status']);
        $this->assertSame(1, Store::count());
        Http::assertSentCount(1);
        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->assertSame('success', $this->catalog->refreshForUser($user)['status']);
        $this->assertSame(2, Store::count());
    }

    public function test_manual_refresh_fails_without_destroying_stored_customers_or_advancing_success(): void
    {
        $user = $this->sales('541');
        $this->catalog->sync(false, $user, true);
        $before = Store::firstOrFail()->last_synced_at->toISOString();
        $this->failSap = true;
        Carbon::setTestNow(Carbon::now()->addMinutes(20));
        $response = $this->available($user, ['refresh' => 1]);
        $this->assertSame('failed', $response['data']['meta']['catalog_sync']['status']);
        $this->assertSame($before, $response['data']['meta']['catalog_sync']['last_synced_at']);
        $this->assertSame('MOVED', $response['data']['items'][0]['external_bp_code']);
    }

    public function test_first_page_manual_refresh_updates_list_but_normal_search_and_next_page_do_not_force_sap(): void
    {
        $user = $this->sales('538');
        $this->available($user);
        $this->remote['538'] = [$this->customer('NEW')];
        $this->assertEmpty($this->available($user, ['search' => 'NEW'])['data']['items']);
        $updated = $this->available($user, ['refresh' => 1]);
        $this->assertSame('NEW', $updated['data']['items'][0]['external_bp_code']);
        $this->assertSame('success', $updated['data']['meta']['catalog_sync']['status']);
        $this->available($user, ['page' => 2, 'refresh' => 1]);
        Http::assertSentCount(2);
    }

    public function test_branch_lock_covers_different_sales_codes_during_the_sap_fetch(): void
    {
        $old = $this->sales('541');
        $new = $this->sales('538');
        $nested = null;
        $this->onSapFetch = function () use ($new, &$nested) {
            $this->onSapFetch = null;
            $nested = $this->catalog->refreshForUser($new);
        };
        $this->catalog->sync(false, $old, true);
        $this->assertSame('busy', $nested['status']);
        $this->assertSame('541', Store::firstOrFail()->sap_slp_code);
        Http::assertSentCount(1);
    }

    public function test_successful_empty_catalog_releases_only_its_own_customer_assignments(): void
    {
        $old = $this->sales('541');
        $new = $this->sales('538');
        $this->remote['538'] = [$this->customer('OTHER')];
        $this->catalog->sync(false, $old, true);
        $this->catalog->sync(false, $new, true);
        $this->remote['541'] = [];
        $this->catalog->sync(false, $old, true);
        $this->assertSame('inactive', Store::where('external_bp_code', 'MOVED')->value('status'));
        $this->assertSame('active', Store::where('external_bp_code', 'OTHER')->value('status'));
    }

    public function test_job_skips_accounts_that_have_left_sales_roles(): void
    {
        $user = $this->sales('541', role: 'admin');
        (new SyncSapCustomerCatalog($user->id, $user->team_id, '541'))->handle($this->catalog);
        Http::assertNothingSent();
    }

    public static function invalidSapPayloads(): array
    {
        return [
            'missing data' => [['status' => 'success']],
            'null data' => [['status' => 'success', 'data' => null]],
            'invalid row' => [['status' => 'success', 'data' => [null]]],
            'missing CardCode' => [['status' => 'success', 'data' => [['Customer Name' => 'Incomplete']]]],
            'unexpected envelope' => [['status' => 'success', 'data' => ['items' => []]]],
        ];
    }

    #[DataProvider('invalidSapPayloads')]
    public function test_malformed_sap_payload_is_not_treated_as_an_empty_customer_catalog(array $payload): void
    {
        $user = $this->sales('541');
        $this->catalog->sync(false, $user, true);
        $this->payloadOverride = $payload;
        $result = $this->catalog->refreshForUser($user);
        $this->assertSame('failed', $result['status']);
        $this->assertSame('active', Store::firstOrFail()->status);
        $this->assertSame('541', Store::firstOrFail()->sap_slp_code);
    }

    public function test_an_old_serialized_job_remains_compatible_and_uses_the_new_execution_deduplication(): void
    {
        $user = $this->sales('541');
        $class = SyncSapCustomerCatalog::class;
        $payload = sprintf('O:%d:"%s":3:{s:6:"userId";i:%d;s:6:"teamId";i:%d;s:7:"slpCode";s:3:"541";}',
            strlen($class), $class, $user->id, $user->team_id);
        $oldJob = unserialize($payload, ['allowed_classes' => [SyncSapCustomerCatalog::class]]);
        $oldJob->handle($this->catalog);
        $oldJob->handle($this->catalog);
        $this->assertSame('541', Store::firstOrFail()->sap_slp_code);
        Http::assertSentCount(1);
    }

    public function test_raw_json_object_is_not_treated_as_a_valid_empty_customer_list(): void
    {
        $user = $this->sales('541');
        $this->catalog->sync(false, $user, true);
        $this->rawPayloadOverride = '{"status":"success","data":{}}';
        $this->assertSame('failed', $this->catalog->refreshForUser($user)['status']);
        $this->assertSame('active', Store::firstOrFail()->status);
    }

    public function test_a_legacy_job_completion_cannot_release_a_new_pending_job_lock(): void
    {
        $user = $this->sales('541');
        $class = SyncSapCustomerCatalog::class;
        $payload = sprintf('O:%d:"%s":3:{s:6:"userId";i:%d;s:6:"teamId";i:%d;s:7:"slpCode";s:3:"541";}',
            strlen($class), $class, $user->id, $user->team_id);
        $legacy = unserialize($payload, ['allowed_classes' => [$class]]);
        $new = new SyncSapCustomerCatalog($user->id, $user->team_id, '541');
        $locks = new UniqueLock(Cache::store('database'));
        $this->assertTrue($locks->acquire($new));
        $locks->release($legacy);
        $this->assertFalse($locks->acquire($new));
    }

    public function test_success_markers_are_published_only_after_the_branch_transaction_commits(): void
    {
        $user = $this->sales('541');
        $levels = [];
        Event::listen(\Illuminate\Cache\Events\KeyWritten::class, function ($event) use (&$levels) {
            if (str_starts_with($event->key, 'store-catalog:') && str_contains($event->key, ':success:')) {
                $levels[] = DB::connection()->transactionLevel();
            }
        });
        $this->catalog->sync(false, $user, true);
        $this->assertSame([0], $levels, 'A file/array cache must not expose a successful sync before the SQL commit.');
    }
}
