<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoiceAgent extends Model
{
    protected $fillable = [
        'name',
        'role_title',
        'language',
        'tts_engine',
        'voice_name',
        'greeting_message',
        'system_prompt',
        'listen_seconds',
        'max_turns',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'listen_seconds' => 'float',
            'max_turns' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }
}
