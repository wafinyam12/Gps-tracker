<?php

namespace Tests\Feature;

use App\Models\LocationPing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocationPingDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '12345678-1234-4123-8123-123456789012';

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);
        Carbon::setTestNow(Carbon::parse('2026-12-08T02:00:00Z'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sales(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole('sales');
        Sanctum::actingAs($user);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10,
            'recorded_at' => now()->toISOString(), 'client_uuid' => self::UUID,
        ], $overrides);
    }

    public function test_replay_returns_original_id_without_inserting_or_changing_the_location(): void
    {
        $user = $this->sales();
        $first = $this->postJson('/api/v1/location/ping', $this->payload())->assertCreated();
        $this->postJson('/api/v1/location/ping', $this->payload(['latitude' => -6.201]))
            ->assertCreated()->assertJsonPath('data.ping_id', $first->json('data.ping_id'))
            ->assertJsonPath('data.trusted', true);

        $this->assertSame(1, LocationPing::where('user_id', $user->id)->count());
        $this->assertEquals(-6.2, $user->fresh()->last_location->latitude);
    }

    public function test_uuid_is_scoped_to_the_authenticated_user_and_cannot_target_another_user(): void
    {
        $firstUser = $this->sales();
        $first = $this->postJson('/api/v1/location/ping', $this->payload())->assertCreated();
        $secondUser = $this->sales();
        $second = $this->postJson('/api/v1/location/ping', $this->payload(['user_id' => $firstUser->id]))->assertCreated();
        $this->assertNotEquals($first->json('data.ping_id'), $second->json('data.ping_id'));
        $this->assertDatabaseHas('location_pings', ['id' => $second->json('data.ping_id'), 'user_id' => $secondUser->id]);
        $this->assertSame(2, LocationPing::count());
    }

    public function test_legacy_clients_without_uuid_remain_supported(): void
    {
        $this->sales();
        $payload = $this->payload();
        unset($payload['client_uuid']);
        $this->postJson('/api/v1/location/ping', $payload)->assertCreated();
        $this->postJson('/api/v1/location/ping', $payload)->assertCreated();
        $this->assertSame(2, LocationPing::count());
    }

    public function test_delayed_ping_does_not_move_the_latest_trusted_position_backwards(): void
    {
        $user = $this->sales();
        $this->postJson('/api/v1/location/ping', $this->payload(['recorded_at' => '2026-12-08T09:00:00+07:00']))
            ->assertCreated()->assertJsonPath('data.trusted', true);
        $this->postJson('/api/v1/location/ping', $this->payload([
            'client_uuid' => '12345678-1234-4123-8123-123456789013',
            'latitude' => -6.2001, 'recorded_at' => '2026-12-08T08:58:00+07:00',
        ]))->assertCreated()->assertJsonPath('data.trusted', true);

        $this->assertSame(2, LocationPing::count());
        $this->assertEquals(-6.2, $user->fresh()->last_location->latitude);
        $this->assertSame('2026-12-08 02:00:00', $user->latestTrustedPing()->first()->recorded_at->format('Y-m-d H:i:s'));
    }

    public function test_mock_ping_replay_keeps_the_original_integrity_result_and_trusted_snapshot(): void
    {
        $user = $this->sales();
        $first = $this->postJson('/api/v1/location/ping', $this->payload(['is_mock_location' => true]))
            ->assertCreated()->assertJsonPath('data.trusted', false)->assertJsonPath('data.integrity_reason', 'mock_location');
        $this->postJson('/api/v1/location/ping', $this->payload())
            ->assertCreated()->assertJsonPath('data.ping_id', $first->json('data.ping_id'))
            ->assertJsonPath('data.trusted', false)->assertJsonPath('data.integrity_reason', 'mock_location');
        $this->assertSame(1, LocationPing::count());
        $this->assertNull($user->fresh()->last_location);
    }

    public function test_malformed_uuid_is_rejected_and_authentication_remains_required(): void
    {
        $this->postJson('/api/v1/location/ping', $this->payload())->assertUnauthorized();
        $this->sales();
        $this->postJson('/api/v1/location/ping', $this->payload(['client_uuid' => 'bad-id']))
            ->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->assertSame(0, LocationPing::count());
    }
}
