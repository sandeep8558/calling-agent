<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $fillable = [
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
            'last_called_at' => 'datetime',
        ];
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }
}
