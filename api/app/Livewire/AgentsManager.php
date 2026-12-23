<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\VoiceAgent;
use App\Support\IndianLanguages;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AgentsManager extends Component
{
    public bool $showEditor = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $role_title = '';
    public string $workflow_type = 'general';
    public string $language = 'Auto-Detect (All Indian Languages)';
    public string $tts_engine = 'gemini_tts';
    public string $voice_name = 'Aoede';
    public string $greeting_message = 'Namaste {name}! How can I help you today?';
    public string $system_prompt = '';
    public float $listen_seconds = 4.8;
    public int $max_turns = 8;
    public bool $is_active = true;
    public bool $is_default = false;
    public bool $auto_send_whatsapp_invite = false;

    public function createNew(): void
    {
        $this->reset(['editingId', 'name', 'role_title']);
        $this->workflow_type = 'general';
        $this->language = 'Auto-Detect (All Indian Languages)';
        $this->tts_engine = 'gemini_tts';
        $this->voice_name = 'Aoede';
        $this->greeting_message = IndianLanguages::sampleGreeting('Auto-Detect (All Indian Languages)');
        $this->system_prompt = "You are a polite, helpful Indian AI voice calling assistant.\n- You speak ALL 22 Indian Scheduled Languages, Hinglish, and English fluently.\n- Immediately match and switch to whichever language the caller speaks.\n- Keep spoken responses concise (1-2 sentences).";
        $this->listen_seconds = 4.8;
        $this->max_turns = 8;
        $this->is_active = true;
        $this->is_default = false;
        $this->auto_send_whatsapp_invite = false;
        $this->showEditor = true;
    }

    public function edit(int $id): void
    {
        $agent = VoiceAgent::findOrFail($id);
        $this->editingId = $agent->id;
        $this->name = $agent->name;
        $this->role_title = (string) $agent->role_title;
        $this->workflow_type = $agent->workflow_type ?: 'general';
        $this->language = $agent->language;
        $this->tts_engine = $agent->tts_engine;
        $this->voice_name = $agent->voice_name;
        $this->greeting_message = $agent->greeting_message;
        $this->system_prompt = $agent->system_prompt;
        $this->listen_seconds = (float) $agent->listen_seconds;
        $this->max_turns = (int) $agent->max_turns;
        $this->is_active = (bool) $agent->is_active;
        $this->is_default = (bool) $agent->is_default;
        $this->auto_send_whatsapp_invite = (bool) $agent->auto_send_whatsapp_invite;
        $this->showEditor = true;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'role_title' => ['nullable', 'string', 'max:150'],
            'workflow_type' => ['required', 'in:onboarding,marketing,resolution,general'],
            'language' => ['required', 'string', 'max:80'],
            'tts_engine' => ['required', 'in:gemini_tts,macos_say'],
            'voice_name' => ['required', 'string', 'max:50'],
            'greeting_message' => ['required', 'string', 'max:1000'],
            'system_prompt' => ['required', 'string', 'max:10000'],
            'listen_seconds' => ['required', 'numeric', 'min:2.5', 'max:12'],
            'max_turns' => ['required', 'integer', 'min:1', 'max:25'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'auto_send_whatsapp_invite' => ['boolean'],
        ]);

        if ($this->is_default) {
            VoiceAgent::query()->update(['is_default' => false]);
        }

        $agent = VoiceAgent::query()->updateOrCreate(
            ['id' => $this->editingId],
            $validated
        );

        if ($this->is_default) {
            AiSetting::current()->update(['default_agent_id' => $agent->id]);
        }

        $this->showEditor = false;
        session()->flash('saved', "Voice Agent '{$agent->name}' saved successfully.");
    }

    public function makeDefault(int $id): void
    {
        VoiceAgent::query()->update(['is_default' => false]);
        $agent = VoiceAgent::findOrFail($id);
        $agent->update(['is_default' => true, 'is_active' => true]);
        AiSetting::current()->update(['default_agent_id' => $agent->id]);
    }

    public function applySampleGreeting(): void
    {
        $this->greeting_message = IndianLanguages::sampleGreeting($this->language);
    }

    public function deleteAgent(int $id): void
    {
        if (VoiceAgent::count() <= 1) {
            return;
        }
        VoiceAgent::whereKey($id)->delete();
    }

    public function render()
    {
        return view('livewire.agents-manager', [
            'agents' => VoiceAgent::withCount('callLogs')->orderByDesc('is_default')->latest()->get(),
            'languageOptions' => IndianLanguages::options(),
        ]);
    }
}
