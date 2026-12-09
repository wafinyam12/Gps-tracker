<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocationLoadTestPreparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://crm-sales.utomo-dev.xyz']);
        Storage::fake('local');
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);
    }

    public function test_preparation_creates_distinct_dummy_users_and_usable_expiring_tokens(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-09T02:00:00Z'));
        $existing = User::factory()->create(['is_active' => true]);
        $this->artisan('loadtest:location-users', ['--count' => '3'])->assertSuccessful();
        $files = Storage::disk('local')->allFiles();
        $this->assertCount(1, $files);
        $fixture = json_decode(Storage::disk('local')->get($files[0]), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(3, $fixture['users']);
        $this->assertCount(3, array_unique(array_column($fixture['users'], 'user_id')));
        $this->assertTrue($existing->fresh()->is_active);

        $this->withHeader('Authorization', 'Bearer '.$fixture['users'][0]['token'])
            ->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.user.role', 'sales');
        $this->postJson('/api/v1/location/ping', [
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10,
            'recorded_at' => now()->toISOString(), 'is_mock_location' => false,
        ])->assertStatus(201)->assertJsonPath('data.trusted', true);
        foreach ($fixture['users'] as $actor) {
            $user = User::findOrFail($actor['user_id']);
            $this->assertStringStartsWith('loadtest_', $user->username);
            $this->assertNotNull($user->tokens()->first()->expires_at);
            $this->assertNull($user->team_id);
            $this->assertNull($user->slpCode);
        }
    }

    public function test_cleanup_only_disables_the_selected_dummy_run_and_revokes_its_tokens(): void
    {
        $existing = User::factory()->create(['is_active' => true]);
        $this->artisan('loadtest:location-users', ['--count' => '2'])->assertSuccessful();
        $firstFile = Storage::disk('local')->allFiles()[0];
        $fixture = json_decode(Storage::disk('local')->get($firstFile), true, flags: JSON_THROW_ON_ERROR);
        $this->artisan('loadtest:location-users', ['--count' => '1'])->assertSuccessful();

        $this->artisan('loadtest:location-users', ['--cleanup' => $fixture['run_id']])->assertSuccessful();

        foreach ($fixture['users'] as $actor) {
            $user = User::findOrFail($actor['user_id']);
            $this->assertFalse($user->is_active);
            $this->assertSame(0, $user->tokens()->count());
        }
        $this->assertTrue($existing->fresh()->is_active);
        $this->assertSame(2, User::where('is_active', true)->count());
    }

    public function test_preparation_refuses_the_production_host_without_creating_users(): void
    {
        config(['app.url' => 'https://crm.juraganatap.com']);
        $this->artisan('loadtest:location-users')->assertFailed();
        $this->assertDatabaseCount('users', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_preparation_rejects_an_unbounded_user_count(): void
    {
        $this->artisan('loadtest:location-users', ['--count' => '101'])->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }
}
