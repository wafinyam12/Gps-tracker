<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\MasterData\StoreCatalogSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncSapCustomerCatalog implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // A bounded pending window also allows recovery after an abandoned dispatch.
    public int $uniqueFor = 86400;

    // Null is the legacy default when old serialized jobs omit this property.
    public ?string $uniqueKeyVersion = null;

    public int $tries = 3;

    public int $timeout = 60;

    public function backoff(): array
    {
        return [60, 180, 600];
    }

    public function __construct(
        public readonly int $userId,
        public readonly int $teamId,
        public readonly string $slpCode,
    ) {
        $this->uniqueKeyVersion = 'catalog-v2';
    }

    public function uniqueId(): string
    {
        $prefix = $this->uniqueKeyVersion ? $this->uniqueKeyVersion.'|' : '';

        return $prefix.$this->teamId.'|'.$this->slpCode;
    }

    public function handle(StoreCatalogSyncService $catalog): void
    {
        $user = User::query()
            ->with('team')
            ->find($this->userId);

        // Do not sync a stale queue message after a user is moved to another
        // branch or receives a different SAP sales code.
        if (! $user
            || ! $user->is_active
            || ! $user->hasAnyRole(['sales', 'spv'])
            || (int) $user->team_id !== $this->teamId
            || (string) $user->sapSalesCode() !== $this->slpCode) {
            return;
        }

        $catalog->refreshQueued($user);
    }
}
