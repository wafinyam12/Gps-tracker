<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $targets = DB::table('daily_targets')
                ->whereNull('set_by')
                ->where('target_visits', 5)
                ->where('target_date', '>=', now('Asia/Jakarta')->toDateString());

            (clone $targets)->whereRaw('WEEKDAY(target_date) BETWEEN 0 AND 4')
                ->update(['target_visits' => 7, 'updated_at' => now()]);

            (clone $targets)->whereRaw('WEEKDAY(target_date) = 5')
                ->update(['target_visits' => 2, 'updated_at' => now()]);

            (clone $targets)->whereRaw('WEEKDAY(target_date) = 6')
                ->update(['target_visits' => 0, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // Preserve target data: it may have been edited after this adjustment.
    }
};
