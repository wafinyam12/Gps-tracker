<?php

namespace Tests\Feature;

use App\Models\DailyTarget;
use App\Models\User;
use App\Services\Visits\VisitAnalyticsService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DailyTargetDefaultTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public static function calendarDates(): array
    {
        return [
            'Monday' => ['2026-12-07', 7],
            'Tuesday' => ['2026-12-08', 7],
            'Wednesday' => ['2026-12-09', 7],
            'Thursday' => ['2026-12-10', 7],
            'Friday' => ['2026-12-11', 7],
            'Saturday' => ['2026-12-12', 2],
            'Sunday is a day off' => ['2026-12-13', 0],
        ];
    }

    #[DataProvider('calendarDates')]
    public function test_default_target_follows_the_requested_date(string $date, int $expected): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 12, 9, 0, 0, 'Asia/Jakarta'));
        $sales = User::factory()->create();

        $target = app(VisitAnalyticsService::class)->targetForUserDate($sales->id, $date);

        $this->assertSame($expected, $target);
        $this->assertDatabaseHas('daily_targets', [
            'user_id' => $sales->id,
            'target_date' => $date,
            'target_visits' => $expected,
            'set_by' => null,
        ]);
    }

    public function test_manual_targets_take_priority_even_when_the_value_matches_the_old_default(): void
    {
        $sales = User::factory()->create();
        $manager = User::factory()->create();
        DailyTarget::setTarget($sales->id, '2026-12-12', 5, $manager->id);

        $this->assertSame(5, app(VisitAnalyticsService::class)->targetForUserDate($sales->id, '2026-12-12'));
        $this->assertDatabaseHas('daily_targets', [
            'user_id' => $sales->id,
            'target_date' => '2026-12-12',
            'target_visits' => 5,
            'set_by' => $manager->id,
        ]);
        $this->assertDatabaseCount('daily_targets', 1);
    }

    public function test_weekly_summary_adds_weekday_and_saturday_defaults(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 9, 0, 0, 'Asia/Jakarta'));
        $sales = User::factory()->create();

        $summary = app(VisitAnalyticsService::class)->summarizeByUser(
            collect([$sales]), collect(), '2026-12-07', '2026-12-13',
        )->first();

        $this->assertSame(37, $summary['summary']['target_visits']);
    }

    public function test_sunday_without_visits_does_not_generate_an_under_target_warning(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 14, 9, 0, 0, 'Asia/Jakarta'));
        $sales = User::factory()->create();

        $summary = app(VisitAnalyticsService::class)->summarizeByDate(
            collect([$sales]), collect(), '2026-12-13', '2026-12-13',
        )->first();

        $this->assertSame(0, $summary['target_visits']);
        $this->assertSame(0, $summary['completion_pct']);
        $this->assertCount(0, $summary['warnings']);
    }

    public function test_explicit_fallback_is_still_supported(): void
    {
        $sales = User::factory()->create();

        $this->assertSame(9, app(VisitAnalyticsService::class)->targetForUserDate($sales->id, '2026-12-12', 9));
    }

    public function test_migration_adjusts_only_old_automatic_defaults_from_today_in_wib(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 7, 0, 30, 0, 'Asia/Jakarta'));
        $sales = User::factory()->create();
        $manager = User::factory()->create();
        foreach (['2026-12-05', '2026-12-06', '2026-12-07', '2026-12-11', '2026-12-12', '2026-12-13'] as $date) {
            DailyTarget::setTarget($sales->id, $date, 5);
        }
        DailyTarget::setTarget($sales->id, '2026-12-08', 5, $manager->id);
        DailyTarget::setTarget($sales->id, '2026-12-09', 9);

        $migration = require database_path('migrations/2026_12_07_000000_adjust_automatic_daily_target_defaults.php');
        $migration->up();
        $migration->up();

        $this->assertSame([
            '2026-12-05' => 5,
            '2026-12-06' => 5,
            '2026-12-07' => 7,
            '2026-12-08' => 5,
            '2026-12-09' => 9,
            '2026-12-11' => 7,
            '2026-12-12' => 2,
            '2026-12-13' => 0,
        ], DailyTarget::where('user_id', $sales->id)->orderBy('target_date')->pluck('target_visits', 'target_date')->all());
        $this->assertDatabaseHas('daily_targets', [
            'user_id' => $sales->id,
            'target_date' => '2026-12-08',
            'target_visits' => 5,
            'set_by' => $manager->id,
        ]);
    }
}
