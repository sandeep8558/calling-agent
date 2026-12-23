<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\VoiceAgent;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SettingsManager extends Component
{
    public string $gemini_api_key = '';
    public string $gemini_model = 'gemini-3.1-flash-lite';
    public string $tts_engine = 'gemini_tts';
    public string $tts_voice = 'Aoede';
    public string $bridge_token = '';
    public bool $auto_answer_inbound = true;
    public ?int $default_agent_id = null;
    public ?int $inbound_agent_id = null;
    public float $listen_seconds = 4.8;
    public int $max_turns = 8;
    public string $turf_api_base_url = 'https://turf.infoleena.com';
    public string $crm_intake_url = 'https://crm.infoleena.com/api/webhooks/lead-intake';
    public string $turf_webhook_key = 'lits_crm_intake_2026';
    public string $google_client_id = '';
    public string $google_client_secret = '';
    public bool $auto_sync_turf_webhooks = true;

    public function mount(): void
    {
        $s = AiSetting::current();
        $this->gemini_api_key = (string) ($s->gemini_api_key ?: '');
        $this->gemini_model = $s->gemini_model;
        $this->tts_engine = $s->tts_engine;
        $this->tts_voice = $s->tts_voice;
        $this->bridge_token = $s->bridge_token;
        $this->auto_answer_inbound = (bool) $s->auto_answer_inbound;
        $this->default_agent_id = $s->default_agent_id;
        $this->inbound_agent_id = $s->inbound_agent_id;
        $this->listen_seconds = (float) $s->listen_seconds;
        $this->max_turns = (int) $s->max_turns;
        $this->turf_api_base_url = (string) ($s->turf_api_base_url ?: 'https://turf.infoleena.com');
        $this->crm_intake_url = (string) ($s->crm_intake_url ?: 'https://crm.infoleena.com/api/webhooks/lead-intake');
        $this->turf_webhook_key = (string) ($s->turf_webhook_key ?: 'lits_crm_intake_2026');
        $this->google_client_id = (string) ($s->google_client_id ?: config('services.google.client_id') ?: '');
        $this->google_client_secret = (string) ($s->google_client_secret ?: config('services.google.client_secret') ?: '');
        $this->auto_sync_turf_webhooks = (bool) $s->auto_sync_turf_webhooks;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'gemini_api_key' => ['nullable', 'string', 'max:500'],
            'gemini_model' => ['required', 'string', 'max:80'],
            'tts_engine' => ['required', 'in:gemini_tts,macos_say'],
            'tts_voice' => ['required', 'string', 'max:50'],
            'auto_answer_inbound' => ['boolean'],
            'default_agent_id' => ['nullable', 'exists:voice_agents,id'],
            'inbound_agent_id' => ['nullable', 'exists:voice_agents,id'],
            'listen_seconds' => ['required', 'numeric', 'min:2.5', 'max:12'],
            'max_turns' => ['required', 'integer', 'min:1', 'max:25'],
            'turf_api_base_url' => ['required', 'url', 'max:255'],
            'crm_intake_url' => ['nullable', 'url', 'max:255'],
            'turf_webhook_key' => ['nullable', 'string', 'max:150'],
            'google_client_id' => ['nullable', 'string', 'max:255'],
            'google_client_secret' => ['nullable', 'string', 'max:500'],
            'auto_sync_turf_webhooks' => ['boolean'],
        ]);

        AiSetting::current()->update($validated);
        session()->flash('saved', 'AI & Hardware Bridge settings updated.');
    }

    public function regenerateToken(): void
    {
        $this->bridge_token = 'ca_bridge_'.Str::random(36);
        AiSetting::current()->update(['bridge_token' => $this->bridge_token]);
        session()->flash('saved', 'Bridge token regenerated. Update BRIDGE_TOKEN in voice-worker/.env.');
    }

    public function render()
    {
        $setting = AiSetting::current();

        return view('livewire.settings-manager', [
            'setting' => $setting,
            'workerOnline' => $setting->isWorkerOnline(),
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
        ]);
    }
}
