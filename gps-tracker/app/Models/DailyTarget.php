<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

class DailyTarget extends Model
{
    protected $fillable = [
        'user_id',
        'target_date',
        'target_visits',
        'set_by',
    ];

    protected $casts = [
        'target_date' => 'date',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function setter()
    {
        return $this->belongsTo(User::class, 'set_by');
    }

    public static function resolveTarget(int $userId, string $date, ?int $default = null): self
    {
        $default ??= match (CarbonImmutable::parse($date, 'Asia/Jakarta')->dayOfWeekIso) {
            6 => 2,
            7 => 0,
            default => 7,
        };

        return static::firstOrCreate(
            [
                'user_id'     => $userId,
                'target_date' => $date,
            ],
            [
                'target_visits' => $default,
            ],
        );
    }

    public static function setTarget(int $userId, string $date, int $targetVisits, ?int $setBy = null): self
    {
        return static::updateOrCreate(
            [
                'user_id'     => $userId,
                'target_date' => $date,
            ],
            [
                'target_visits' => $targetVisits,
                'set_by'        => $setBy,
            ]
        );
    }
}
