<?php

namespace App\Services;

use App\Models\LocationPing;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use MatanYadaev\EloquentSpatial\Objects\Point;

class LocationPingRecorder
{
    private const WORKING_TIMEZONE = 'Asia/Jakarta';
    private const START_MINUTE = 7 * 60 + 30;
    private const END_MINUTE = 18 * 60;

    public function __construct(private readonly LocationIntegrityService $locationIntegrity)
    {
    }

    public function record(User $actor, array $data): array
    {
        $receivedAt = now()->utc();
        $recordedAt = isset($data['recorded_at']) ? Carbon::parse($data['recorded_at'])->utc() : $receivedAt;

        // Enforce server time as well as observation time, including delayed night pings.
        // Check before starting a transaction or touching the user's live snapshot.
        if (! $this->withinWorkingHours($receivedAt) || ! $this->withinWorkingHours($recordedAt)) {
            return ['stored' => false, 'reason' => 'outside_working_hours'];
        }

        return DB::transaction(function () use ($actor, $data, $recordedAt) {
            // Serialize only this account. Other sales users remain independent.
            $user = User::query()->lockForUpdate()->findOrFail($actor->getKey());
            $uuid = isset($data['client_uuid']) ? strtolower($data['client_uuid']) : null;
            if ($uuid !== null) {
                $existing = LocationPing::where('user_id', $user->id)->where('client_uuid', $uuid)->first();
                if ($existing) {
                    return $this->result($existing);
                }
            }

            $accuracy = isset($data['accuracy']) ? (float) $data['accuracy'] : null;
            $integrity = $this->locationIntegrity->pingIntegrity(
                $user, (float) $data['latitude'], (float) $data['longitude'],
                $accuracy, $recordedAt, (bool) ($data['is_mock_location'] ?? false),
            );
            $bearing = $data['bearing'] ?? null;
            if ($bearing !== null && ($bearing < 0 || $bearing > 360)) {
                $bearing = null;
            }
            $point = new Point(latitude: (float) $data['latitude'], longitude: (float) $data['longitude']);
            $ping = LocationPing::create([
                'user_id' => $user->id,
                'client_uuid' => $uuid,
                'location' => $point,
                'accuracy' => $accuracy,
                'speed' => isset($data['speed']) ? max(0, (float) $data['speed']) : null,
                'bearing' => $bearing,
                'battery' => $data['battery'] ?? null,
                'is_moving' => (bool) ($data['is_moving'] ?? false),
                'is_mock_location' => ! $integrity['trusted'],
                'integrity_reason' => $integrity['reason'],
                'recorded_at' => $recordedAt,
            ]);

            $snapshot = ['last_seen_at' => now()];
            if ($integrity['trusted'] && ! LocationPing::where('user_id', $user->id)
                ->where('is_mock_location', false)->where('recorded_at', '>', $recordedAt)->exists()) {
                $snapshot['last_location'] = $point;
            }
            $user->update($snapshot);

            return $this->result($ping);
        });
    }

    private function withinWorkingHours(CarbonInterface $time): bool
    {
        $local = $time->copy()->setTimezone(self::WORKING_TIMEZONE);
        $minute = $local->hour * 60 + $local->minute;

        return $minute >= self::START_MINUTE && $minute < self::END_MINUTE;
    }

    private function result(LocationPing $ping): array
    {
        return [
            'ping_id' => $ping->id,
            'is_mock_location' => $ping->is_mock_location,
            'trusted' => ! $ping->is_mock_location,
            'integrity_reason' => $ping->integrity_reason,
        ];
    }
}
