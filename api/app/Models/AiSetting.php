<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiSetting extends Model
{
    protected $fillable = [
        'gemini_api_key',
        'gemini_model',
        'tts_engine',
        'tts_voice',
        'bridge_token',
        'auto_answer_inbound',
        'default_agent_id',
        'listen_seconds',
        'max_turns',
        'modem_connected',
        'modem_device_name',
        'modem_firmware',
        'modem_sim_number',
        'modem_carrier',
        'modem_signal_csq',
        'modem_volte_ready',
        'last_heartbeat_at',
    ];

    protected function casts(): array
    {
        return [
            'auto_answer_inbound' => 'boolean',
            'listen_seconds' => 'float',
            'max_turns' => 'integer',
            'modem_connected' => 'boolean',
            'modem_signal_csq' => 'integer',
            'modem_volte_ready' => 'boolean',
            'last_heartbeat_at' => 'datetime',
        ];
    }

    public function defaultAgent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'default_agent_id');
    }

    public static function current(): self
    {
        $setting = static::query()->first();

        if (! $setting) {
            $defaultAgent = VoiceAgent::query()->where('is_default', true)->first() ?? VoiceAgent::query()->first();
            $setting = static::query()->create([
                'gemini_api_key' => config('services.gemini.api_key'),
                'gemini_model' => config('services.gemini.model', 'gemini-3.1-flash-lite'),
                'tts_engine' => 'gemini_tts',
                'tts_voice' => 'Aoede',
                'bridge_token' => 'ca_bridge_'.Str::random(36),
                'auto_answer_inbound' => true,
                'default_agent_id' => $defaultAgent?->id,
                'listen_seconds' => 4.8,
                'max_turns' => 8,
            ]);
        }

        return $setting;
    }

    public function resolvedGeminiKey(): string
    {
        return trim((string) ($this->gemini_api_key ?: config('services.gemini.api_key') ?: ''));
    }

    public function isWorkerOnline(): bool
    {
        return $this->last_heartbeat_at !== null && $this->last_heartbeat_at->gt(now()->subSeconds(15));
    }
}
