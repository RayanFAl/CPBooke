<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'method',
    'path',
    'route_name',
    'status_code',
    'duration_ms',
    'ip_address',
    'user_agent',
    'correlation_id',
    'request_headers',
    'request_query',
    'request_body',
    'response_body',
    'request_truncated',
    'response_truncated',
    'occurred_at',
])]
class UserApiLog extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'request_query' => 'array',
            'request_body' => 'array',
            'response_body' => 'array',
            'request_truncated' => 'boolean',
            'response_truncated' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
