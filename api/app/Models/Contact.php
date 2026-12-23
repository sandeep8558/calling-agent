<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $fillable = [
        'google_account_id',
        'google_resource_name',
        'crm_client_id',
        'name',
        'phone',
        'email',
        'company',
        'preferred_language',
        'tags',
        'context_notes',
        'status',
        'last_called_at',
    ];

    protected function casts(): array
    {
        return [
            'crm_client_id' => 'integer',
            'last_called_at' => 'datetime',
        ];
    }

    public function googleAccount(): BelongsTo
    {
        return $this->belongsTo(GoogleAccount::class);
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }
}
