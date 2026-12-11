<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\Team;
use App\Models\User;
use App\Services\MasterData\StoreCatalogSyncService;
use App\Services\Sap\OutstandingReceivableService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Laravel\Sanctum\Sanctum;
use MatanYadaev\EloquentSpatial\Objects\Point;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CrmStoreCatalogSyncTest extends TestCase
{
    use RefreshDatabase;

    private Team $branchA;

    private Team $branchB;

    private User $admin;

    private User $superadmin;

    private User $salesA;

    private User $salesB;

    private array $remote = [];

    private bool $failSap = false;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'cache.default' => 'array',
            'logging.default' => 'null',
            'sap.outstanding_receivable_base_url' => 'https://sap-test.invalid/customers',
        ]);
        foreach (['admin', 'superadmin', 'sales', 'spv', 'manager'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->branchA = $this->team('SYNC-A');
        $this->branchB = $this->team('SYNC-B');
        $this->admin = $this->user('admin', $this->branchA);
        $this->superadmin = $this->user('superadmin');
        $this->salesA = $this->user('sales', $this->branchA, '541');
        $this->salesB = $this->user('sales', $this->branchB, '541');
        Sleep::fake(true, true);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            if ($this->failSap) {
                return Http::response(['status' => 'error'], 503);
            }

            return Http::response([
                'status' => 'success',
                'data' => $this->remote[basename($request->url())] ?? [],
            ]);
        });
    }

    protected function tearDown(): void
    {
        Sleep::fake(false);
        parent::tearDown();
    }

    public function test_all_targets_include_only_authorized_active_sap_sales_and_deduplicate_identity(): void
    {
        $spv = $this->user('spv', $this->branchA, '538');
        $this->user('sales', $this->branchA, ' 541 ');
        $this->user('sales', $this->branchA, '');
        $this->user('sales', $this->branchA, '   ');
        $this->user('manager', $this->branchA, '999');
        $inactive = $this->user('sales', $this->branchA, '777');
        $inactive->update(['is_active' => false]);
        $withoutDatabase = $this->team('NO-SAP');
        $withoutDatabase->update(['db_sap' => '   ']);
        $this->user('sales', $withoutDatabase, '123');
        Queue::fake();

        $response = $this->actingAs($this->admin)
            ->getJson('/crm/stores/catalog-sync/targets')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->assertEqualsCanonicalizing(
            ['538', '541'], array_column($response->json('data'), 'sap_sales_code'),
        );
        $this->assertContains($spv->id, array_column($response->json('data'), 'id'));
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_superadmin_can_select_all_branches_a_branch_or_one_sales(): void
    {
        $this->actingAs($this->superadmin)
            ->getJson('/crm/stores/catalog-sync/targets')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/crm/stores/catalog-sync/targets?team_id='.$this->branchB->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->salesB->id);
        $this->getJson('/crm/stores/catalog-sync/targets?sales_id='.$this->salesA->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->salesA->id);
        $this->getJson('/crm/stores/catalog-sync/targets?team_id='.$this->branchB->id.'&sales_id='.$this->salesA->id)
            ->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_branch_admin_cannot_enumerate_or_refresh_another_branch_even_with_direct_requests(): void
    {
        $this->actingAs($this->admin)
            ->getJson('/crm/stores/catalog-sync/targets?team_id='.$this->branchB->id)
            ->assertForbidden();
        $this->getJson('/crm/stores/catalog-sync/targets?sales_id='.$this->salesB->id)
            ->assertNotFound();
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesB->id])
            ->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_read_only_roles_guests_and_inactive_admins_cannot_sync(): void
    {
        $this->getJson('/crm/stores/catalog-sync/targets')->assertUnauthorized();
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])->assertUnauthorized();
        foreach (['manager', 'spv'] as $role) {
            $this->actingAs($this->user($role, $this->branchA))
                ->getJson('/crm/stores/catalog-sync/targets')->assertForbidden();
            $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])->assertForbidden();
            $this->get('/crm/stores')->assertOk()->assertDontSee('data-catalog-sync-form', false);
        }
        $this->admin->update(['is_active' => false]);
        $this->actingAs($this->admin)
            ->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])
            ->assertRedirect(route('crm.login'));
        Http::assertNothingSent();
    }

    public function test_direct_sync_moves_customer_after_recent_mobile_refresh_and_mobile_reads_it_immediately(): void
    {
        $oldSales = $this->user('sales', $this->branchA, '538');
        $catalog = app(StoreCatalogSyncService::class);
        $this->remote['538'] = [$this->customer('MOVED')];
        $catalog->refreshForUser($oldSales);
        $catalog->refreshForUser($this->salesA);
        $storeId = Store::where('external_bp_code', 'MOVED')->value('id');
        $this->remote = ['538' => [], '541' => [$this->customer('MOVED'), $this->customer('NEW')]];
        Queue::fake();

        $this->actingAs($this->admin)
            ->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])
            ->assertOk()->assertJsonPath('data.status', 'success')
            ->assertJsonPath('data.sales_id', $this->salesA->id);

        $this->assertDatabaseHas('stores', ['id' => $storeId, 'sap_slp_code' => '541', 'status' => 'active']);
        $this->assertDatabaseHas('stores', ['team_id' => $this->branchA->id, 'external_bp_code' => 'NEW']);
        Queue::assertNothingPushed();
        Http::assertSentCount(3);

        Sanctum::actingAs($this->salesA);
        $response = $this->getJson('/api/v1/stores/available')->assertOk();
        $this->assertEqualsCanonicalizing(['MOVED', 'NEW'], array_column($response->json('data'), 'external_bp_code'));
        Sanctum::actingAs($oldSales);
        $this->getJson('/api/v1/stores/available')->assertOk()->assertJsonCount(0, 'data');
        Http::assertSentCount(3);
    }

    public function test_sync_rechecks_eligibility_after_target_list_was_loaded(): void
    {
        $this->actingAs($this->admin)->getJson('/crm/stores/catalog-sync/targets')->assertOk();
        $this->salesA->update(['is_active' => false]);
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])->assertNotFound();
        $this->salesA->update(['is_active' => true, 'team_id' => $this->branchB->id]);
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])->assertNotFound();
        $this->salesA->update(['team_id' => $this->branchA->id, 'slpCode' => ' ']);
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_branch_selection_is_preserved_if_sales_moves_between_target_selection_and_sync(): void
    {
        $this->actingAs($this->superadmin)
            ->getJson('/crm/stores/catalog-sync/targets?team_id='.$this->branchA->id)
            ->assertOk()->assertJsonPath('data.0.id', $this->salesA->id);
        $this->salesA->update(['team_id' => $this->branchB->id]);
        $this->postJson('/crm/stores/catalog-sync', [
            'sales_id' => $this->salesA->id, 'team_id' => $this->branchA->id,
        ])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_admin_with_manager_read_access_still_cannot_sync_other_branches(): void
    {
        $this->admin->assignRole('manager');
        $this->actingAs($this->admin)->getJson('/crm/stores/catalog-sync/targets')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/crm/stores/catalog-sync/targets?sales_id='.$this->salesB->id)->assertNotFound();
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesB->id])->assertNotFound();
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesB->id, 'team_id' => $this->branchB->id])
            ->assertForbidden();
        $this->get('/crm/stores')->assertOk()
            ->assertViewHas('syncSalesUsers', fn ($users) => $users !== null && $users->pluck('id')->all() === [$this->salesA->id]);
        Http::assertNothingSent();
    }

    public function test_stale_target_sap_code_is_rejected_instead_of_refreshing_another_catalog(): void
    {
        $this->actingAs($this->superadmin)
            ->getJson('/crm/stores/catalog-sync/targets?sales_id='.$this->salesA->id)
            ->assertOk();
        $this->salesA->update(['slpCode' => '600']);
        $this->postJson('/crm/stores/catalog-sync', [
            'sales_id' => $this->salesA->id, 'team_id' => $this->branchA->id, 'sap_sales_code' => '541',
        ])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_sales_code_zero_fetches_sap_and_never_deactivates_customers_without_a_fetch(): void
    {
        $sales = $this->user('sales', $this->branchA, '0');
        $this->store('ZERO-EXISTING', $this->branchA, '0');
        $this->remote['0'] = [$this->customer('ZERO-EXISTING'), $this->customer('ZERO-NEW')];
        $this->actingAs($this->admin)
            ->postJson('/crm/stores/catalog-sync', ['sales_id' => $sales->id])
            ->assertOk()->assertJsonPath('data.status', 'success');
        $this->assertDatabaseHas('stores', ['external_bp_code' => 'ZERO-EXISTING', 'sap_slp_code' => '0', 'status' => 'active']);
        $this->assertDatabaseHas('stores', ['external_bp_code' => 'ZERO-NEW', 'sap_slp_code' => '0', 'status' => 'active']);
        Http::assertSentCount(1);
        $details = app(OutstandingReceivableService::class)->resolve($sales->load('team'), 'ZERO-EXISTING');
        $this->assertSame('success', $details['status']);
    }

    public function test_failed_sap_sync_preserves_previous_customer_assignments_and_reports_failure(): void
    {
        $this->remote['541'] = [$this->customer('EXISTING')];
        app(StoreCatalogSyncService::class)->refreshForUser($this->salesA);
        $this->failSap = true;
        $this->actingAs($this->admin)
            ->postJson('/crm/stores/catalog-sync', ['sales_id' => $this->salesA->id])
            ->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertDatabaseHas('stores', [
            'team_id' => $this->branchA->id, 'external_bp_code' => 'EXISTING',
            'sap_slp_code' => '541', 'status' => 'active',
        ]);
    }

    public function test_master_store_sales_filter_matches_branch_and_code_and_shows_sync_controls_for_admin(): void
    {
        $otherSales = $this->user('sales', $this->branchA, '538');
        $selected = $this->store('OWN', $this->branchA, '541');
        $this->store('OTHER', $this->branchA, '538');
        $this->store('OTHER-BRANCH', $this->branchB, '541');

        $this->actingAs($this->superadmin)
            ->get('/crm/stores?sales_id='.$this->salesA->id)
            ->assertOk()
            ->assertViewHas('stores', fn ($stores) => $stores->total() === 1 && $stores->first()->id === $selected->id)
            ->assertSee('data-catalog-sync-form', false)
            ->assertSee('name="sales_id"', false);
        $this->actingAs($this->admin)
            ->get('/crm/stores?sales_id='.$this->salesB->id)->assertNotFound();
        $this->get('/crm/stores?sales_id='.$otherSales->id)
            ->assertOk()->assertViewHas('stores', fn ($stores) => $stores->total() === 1);
    }

    public function test_missing_or_malformed_sales_input_does_not_fetch_sap(): void
    {
        $this->actingAs($this->admin)->postJson('/crm/stores/catalog-sync', [])
            ->assertUnprocessable()->assertJsonValidationErrors('sales_id');
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => 'all'])
            ->assertUnprocessable()->assertJsonValidationErrors('sales_id');
        $this->postJson('/crm/stores/catalog-sync', ['sales_id' => 999999])->assertNotFound();
        Http::assertNothingSent();
    }

    private function team(string $code): Team
    {
        return Team::create([
            'code' => $code, 'name' => $code, 'db_sap' => $code,
            'location' => new Point(-7.9, 112.7), 'is_active' => true,
        ]);
    }

    private function user(string $role, ?Team $team = null, ?string $code = null): User
    {
        $user = User::factory()->create(['team_id' => $team?->id, 'slpCode' => $code, 'is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function customer(string $code): array
    {
        return ['Customer Code' => $code, 'Customer Name' => 'Toko '.$code, 'Invoices' => []];
    }

    private function store(string $code, Team $team, string $salesCode): Store
    {
        return Store::create([
            'team_id' => $team->id, 'code' => $code, 'external_bp_code' => $code,
            'sap_slp_code' => $salesCode, 'name' => 'Toko '.$code, 'status' => 'active',
            'master_source' => 'sap_outstanding_receivable', 'geofence_radius' => 50,
        ]);
    }
}
