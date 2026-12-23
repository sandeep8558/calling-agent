<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VoiceAgent extends Model
{
    protected $fillable = [
        'name',
        'role_title',
        'workflow_type',
        'language',
        'tts_engine',
        'voice_name',
        'greeting_message',
        'system_prompt',
        'listen_seconds',
        'max_turns',
        'is_active',
        'is_default',
        'auto_send_whatsapp_invite',
    ];

    protected function casts(): array
    {
        return [
            'listen_seconds' => 'float',
            'max_turns' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'auto_send_whatsapp_invite' => 'boolean',
        ];
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    public function workflowBadgeLabel(): string
    {
        return match ($this->workflow_type) {
            'onboarding' => 'Turf Onboarding',
            'marketing' => 'Outbound Marketing',
            'resolution' => 'Inbound Resolution',
            default => 'General Voice AI',
        };
    }
}
