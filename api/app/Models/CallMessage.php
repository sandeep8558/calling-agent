<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallMessage extends Model
{
    protected $fillable = [
        'call_log_id',
        'role',
        'content',
        'latency_ms',
    ];

    protected function casts(): array
    {
        return [
            'latency_ms' => 'integer',
        ];
    }

    public function callLog(): BelongsTo
    {
        return $this->belongsTo(CallLog::class);
    }
}
