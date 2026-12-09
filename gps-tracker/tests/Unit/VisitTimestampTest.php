<?php

namespace Tests\Unit;

use App\Models\VisitLog;
use Carbon\Carbon;
use Tests\TestCase;

class VisitTimestampTest extends TestCase
{
    public function test_utc_visit_times_are_stored_in_wib_and_keep_their_original_instant(): void
    {
        $visit = new VisitLog([
            'checkin_at' => Carbon::parse('2026-12-07T02:00:00Z'),
            'checkout_at' => Carbon::parse('2026-12-07T02:30:00Z'),
        ]);

        $this->assertSame('2026-12-07 09:00:00', $visit->getAttributes()['checkin_at']);
        $this->assertSame('2026-12-07 09:30:00', $visit->getAttributes()['checkout_at']);
        $this->assertSame('2026-12-07T02:00:00.000000Z', $visit->checkin_at->toISOString());
        $this->assertSame('2026-12-07T02:30:00.000000Z', $visit->checkout_at->toISOString());
    }

    public function test_explicit_offsets_are_converted_before_storing_visit_times(): void
    {
        $visit = new VisitLog([
            'checkin_at' => '2026-12-07T09:00:00+08:00',
            'checkout_at' => '2026-12-07T01:30:00Z',
        ]);

        $this->assertSame('2026-12-07 08:00:00', $visit->getAttributes()['checkin_at']);
        $this->assertSame('2026-12-07 08:30:00', $visit->getAttributes()['checkout_at']);
    }

    public function test_stored_local_times_and_null_checkout_are_preserved(): void
    {
        $visit = new VisitLog;
        $visit->setRawAttributes(['checkin_at' => '2026-12-07 09:00:00', 'checkout_at' => null]);

        $this->assertSame('2026-12-07T02:00:00.000000Z', $visit->checkin_at->toISOString());
        $this->assertNull($visit->checkout_at);
        $visit->checkout_at = null;
        $this->assertNull($visit->getAttributes()['checkout_at']);
    }
}
