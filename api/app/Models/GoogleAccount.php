<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoogleAccount extends Model
{
    protected $fillable = [
        'user_id',
        'google_user_id',
        'email',
        'name',
        'avatar',
        'account_label',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'sync_token',
        'contacts_count',
        'last_synced_at',
        'last_sync_error',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'contacts_count' => 'integer',
            'last_synced_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function displayLabel(): string
    {
        return $this->account_label ? "{$this->account_label} ({$this->email})" : $this->email;
    }
}
