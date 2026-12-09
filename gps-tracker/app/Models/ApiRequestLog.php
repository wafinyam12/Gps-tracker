<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiRequestLog extends Model
{
    protected $fillable = [
        'request_id',
        'occurred_at',
        'method',
        'route',
        'action',
        'user_id',
        'role',
        'status',
        'duration_ms',
        'field_names',
        'validation_fields',
        'exception_class',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'duration_ms' => 'decimal:2',
        'field_names' => 'array',
        'validation_fields' => 'array',
    ];
}
