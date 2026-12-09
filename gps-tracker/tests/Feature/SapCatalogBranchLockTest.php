<?php

namespace Tests\Feature;

use App\Models\Team;
use App\Models\User;
use App\Services\MasterData\StoreCatalogSyncService;
use Carbon\Carbon;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SapCatalogBranchLockTest extends TestCase
{
    use RefreshDatabase;

    private ?Connection $probe = null;
    private ?int $probeTeamId = null;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        $probe = $this->probe;
        $teamId = $this->probeTeamId;
        parent::tearDown(); // Roll back fixture users before removing the committed branch.
        if ($probe && $teamId) $probe->table('teams')->where('id', $teamId)->delete();
        $probe?->disconnect();
    }

    public function test_branch_is_exclusively_locked_during_sap_fetch_even_after_the_cache_lease_expires(): void
    {
        if (DB::getDriverName() !== 'mysql') $this->markTestSkipped('Requires MySQL row lock semantics.');
        $settings = config('database.connections.'.config('database.default'));
        $settings['options'][\PDO::ATTR_PERSISTENT] = false;
        config(['database.connections.sap_lock_probe' => $settings]);
        $this->probe = DB::connection('sap_lock_probe');
        // Commit the branch outside the test transaction. A shared probe below
        // then detects an exclusive sync lock, not an uncommitted fixture insert.
        $team = new Team;
        $team->setConnection('sap_lock_probe');
        $team->fill(['code' => 'LOCK-PROBE', 'name' => 'Lock probe', 'db_sap' => 'LOCK_DB',
            'location' => new Point(-6.2, 106.8), 'is_active' => true])->save();
        $this->probeTeamId = $team->id;
        $user = User::factory()->create(['team_id' => $team->id, 'slpCode' => '541', 'is_active' => true]);
        $user->assignRole(Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']));
        $user->load('team');
        $blocked = false;
        Http::preventStrayRequests();
        Http::fake(function () use (&$blocked, $team) {
            Carbon::setTestNow(Carbon::now()->addSeconds(121));
            $this->probe->statement('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $this->probe->transaction(fn () => $this->probe->table('teams')
                    ->where('id', $team->id)->sharedLock()->first());
            } catch (QueryException $error) {
                $blocked = ($error->errorInfo[1] ?? null) === 1205;
            }
            return Http::response(['status' => 'success', 'data' => [[
                'Customer Code' => 'LOCK-CUSTOMER', 'Customer Name' => 'Lock test', 'Invoices' => [],
            ]]], 200);
        });
        app(StoreCatalogSyncService::class)->sync(false, $user, true);
        $this->assertTrue($blocked, 'Another connection must not read a newer branch snapshot before the active sync commits.');
    }
}
