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
        'inbound_agent_id',
        'listen_seconds',
        'max_turns',
        'turf_api_base_url',
        'crm_base_url',
        'crm_intake_url',
        'crm_api_login',
        'crm_api_token',
        'crm_last_synced_at',
        'crm_auto_dial_followups',
        'crm_followup_cursor_at',
        'cold_max_followups',
        'warm_max_followups',
        'hot_max_followups',
        'turf_webhook_key',
        'google_client_id',
        'google_client_secret',
        'auto_sync_turf_webhooks',
        'modem_connected',
        'modem_device_name',
        'modem_firmware',
        'modem_sim_number',
        'modem_carrier',
        'modem_network_type',
        'modem_band',
        'modem_operator_code',
        'modem_registration',
        'modem_signal_csq',
        'modem_rsrp',
        'modem_rsrq',
        'modem_sinr',
        'modem_volte_ready',
        'last_heartbeat_at',
    ];

    protected function casts(): array
    {
        return [
            'auto_answer_inbound' => 'boolean',
            'auto_sync_turf_webhooks' => 'boolean',
            'listen_seconds' => 'float',
            'max_turns' => 'integer',
            'modem_connected' => 'boolean',
            'modem_signal_csq' => 'integer',
            'modem_rsrp' => 'integer',
            'modem_rsrq' => 'integer',
            'modem_sinr' => 'integer',
            'modem_volte_ready' => 'boolean',
            'last_heartbeat_at' => 'datetime',
            'crm_last_synced_at' => 'datetime',
            'crm_auto_dial_followups' => 'boolean',
            'crm_followup_cursor_at' => 'datetime',
            'cold_max_followups' => 'integer',
            'warm_max_followups' => 'integer',
            'hot_max_followups' => 'integer',
        ];
    }

    public function defaultAgent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'default_agent_id');
    }

    public function inboundAgent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'inbound_agent_id');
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

    public function signalPercent(): int
    {
        if (! $this->isWorkerOnline() || ! $this->modem_connected || $this->modem_signal_csq <= 0 || $this->modem_signal_csq === 99) {
            return 0;
        }

        return (int) min(100, max(5, round(($this->modem_signal_csq / 31) * 100)));
    }

    public function signalBars(): int
    {
        if (! $this->isWorkerOnline() || ! $this->modem_connected || $this->modem_signal_csq <= 0 || $this->modem_signal_csq === 99) {
            return 0;
        }

        return match (true) {
            $this->modem_signal_csq >= 24 => 5,
            $this->modem_signal_csq >= 18 => 4,
            $this->modem_signal_csq >= 13 => 3,
            $this->modem_signal_csq >= 8 => 2,
            default => 1,
        };
    }

    public function signalQualityLabel(): string
    {
        return match ($this->signalBars()) {
            5 => 'Excellent',
            4 => 'Strong',
            3 => 'Good',
            2 => 'Fair',
            1 => 'Weak',
            default => 'Offline',
        };
    }

    public function formattedSimNumber(): string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->modem_sim_number);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return '+91 '.substr($digits, 2, 5).' '.substr($digits, 7);
        }

        return $digits !== '' ? '+'.$digits : 'Not detected';
    }
}
