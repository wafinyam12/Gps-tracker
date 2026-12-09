<?php

namespace Tests\Feature;

use App\Models\LocationPing;
use App\Models\User;
use App\Services\LocationPingRecorder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LocationPingWorkingHoursTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = '12345678-1234-4123-8123-123456789012';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-09T02:00:00Z'));
        Role::firstOrCreate(['name' => 'sales', 'guard_name' => 'web']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sales(): User
    {
        $user = User::factory()->create(['is_active' => true, 'last_seen_at' => null]);
        $user->assignRole('sales');
        Sanctum::actingAs($user);

        return $user;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10,
            'client_uuid' => self::UUID, 'recorded_at' => now()->toISOString(),
        ], $overrides);
    }

    public static function workingHourBoundaries(): array
    {
        return [
            'before opening' => ['2026-12-09T00:29:59Z', false],
            'opening inclusive' => ['2026-12-09T00:30:00Z', true],
            'before closing' => ['2026-12-09T10:59:59Z', true],
            'closing exclusive' => ['2026-12-09T11:00:00Z', false],
            'after closing' => ['2026-12-09T11:00:01Z', false],
            'reported night incident' => ['2026-12-09T15:00:00Z', false],
            'WIB date differs from UTC' => ['2026-12-08T17:10:00Z', false],
            'Sunday still uses requested hours' => ['2026-12-13T00:30:00Z', true],
        ];
    }

    #[DataProvider('workingHourBoundaries')]
    public function test_server_clock_enforces_wib_boundaries(string $serverTime, bool $allowed): void
    {
        config(['app.timezone' => 'UTC']);
        Carbon::setTestNow(Carbon::parse($serverTime));
        $user = $this->sales();
        $response = $this->postJson('/api/v1/location/ping', $this->payload());

        if ($allowed) {
            $response->assertCreated()->assertJsonPath('data.trusted', true);
            $this->assertDatabaseCount('location_pings', 1);
            $this->assertNotNull($user->fresh()->last_seen_at);
            $this->assertDatabaseCount('api_request_logs', 1);
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('working_hours');
            $this->assertDatabaseCount('location_pings', 0);
            $this->assertNull($user->fresh()->last_location);
            $this->assertNull($user->fresh()->last_seen_at);
            $this->assertDatabaseCount('api_request_logs', 0);
        }
    }

    public function test_daytime_payload_cannot_bypass_the_server_clock_at_night(): void
    {
        $this->sales();
        Carbon::setTestNow(Carbon::parse('2026-12-09T22:00:00+07:00'));
        $this->postJson('/api/v1/location/ping', $this->payload([
            'recorded_at' => '2026-12-09T09:00:00+07:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('working_hours');
        $this->assertDatabaseCount('location_pings', 0);
        $this->assertDatabaseCount('api_request_logs', 0);
    }

    public function test_night_observation_cannot_be_replayed_during_working_hours(): void
    {
        $this->sales();
        $this->postJson('/api/v1/location/ping', $this->payload([
            'recorded_at' => '2026-12-08T22:00:00+07:00',
        ]))->assertUnprocessable()->assertJsonValidationErrors('working_hours');
        $this->assertDatabaseCount('location_pings', 0);
        $this->assertDatabaseCount('api_request_logs', 0);
    }

    public function test_legacy_payload_resumes_saving_at_opening_without_uuid_or_timestamp(): void
    {
        $this->sales();
        $payload = ['latitude' => -6.2, 'longitude' => 106.8];
        Carbon::setTestNow(Carbon::parse('2026-12-09T07:29:59+07:00'));
        $this->postJson('/api/v1/location/ping', $payload)->assertUnprocessable();
        Carbon::setTestNow(Carbon::parse('2026-12-09T07:30:00+07:00'));
        $this->postJson('/api/v1/location/ping', $payload)->assertCreated();
        $this->assertDatabaseCount('location_pings', 1);
        $this->assertSame('2026-12-09 00:30:00', LocationPing::firstOrFail()->recorded_at->format('Y-m-d H:i:s'));
    }

    public function test_after_hours_replay_does_not_change_an_existing_snapshot_or_create_an_audit_row(): void
    {
        $user = $this->sales();
        $payload = $this->payload();
        $this->postJson('/api/v1/location/ping', $payload)->assertCreated();
        $lastSeen = $user->fresh()->getRawOriginal('last_seen_at');
        Carbon::setTestNow(Carbon::parse('2026-12-09T22:00:00+07:00'));
        $this->postJson('/api/v1/location/ping', array_merge($payload, ['latitude' => -7.2]))
            ->assertUnprocessable()->assertJsonValidationErrors('working_hours');
        $this->assertDatabaseCount('location_pings', 1);
        $this->assertDatabaseCount('api_request_logs', 1);
        $this->assertSame($lastSeen, $user->fresh()->getRawOriginal('last_seen_at'));
        $this->assertEquals(-6.2, $user->fresh()->last_location->latitude);
    }

    public function test_direct_recorder_call_cannot_bypass_the_policy(): void
    {
        $user = $this->sales();
        Carbon::setTestNow(Carbon::parse('2026-12-09T22:00:00+07:00'));
        $result = app(LocationPingRecorder::class)->record($user, $this->payload());
        $this->assertSame(['stored' => false, 'reason' => 'outside_working_hours'], $result);
        $this->assertDatabaseCount('location_pings', 0);
        $this->assertNull($user->fresh()->last_seen_at);
    }

    public function test_spv_routine_pings_follow_the_same_window(): void
    {
        $user = $this->sales();
        Role::firstOrCreate(['name' => 'spv', 'guard_name' => 'web']);
        $user->syncRoles(['spv']);
        Carbon::setTestNow(Carbon::parse('2026-12-09T18:00:00+07:00'));
        $this->postJson('/api/v1/location/ping', $this->payload())->assertUnprocessable();
        $this->assertDatabaseCount('location_pings', 0);
    }

    public function test_other_validation_and_authentication_failures_still_generate_audit_rows(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09T22:00:00+07:00'));
        $this->postJson('/api/v1/location/ping', $this->payload())->assertUnauthorized();
        $this->sales();
        $this->postJson('/api/v1/location/ping', $this->payload([
            'latitude' => 1000, 'location_ping_outside_working_hours' => true,
        ]))->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->assertDatabaseCount('location_pings', 0);
        $this->assertDatabaseCount('api_request_logs', 2);
    }
}
