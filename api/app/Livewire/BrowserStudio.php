<?php

namespace App\Livewire;

use App\Models\VoiceAgent;
use App\Support\IndianLanguages;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class BrowserStudio extends Component
{
    public ?int $selectedAgentId = null;

    public function mount(): void
    {
        $requested = request()->integer('agent');
        $this->selectedAgentId = $requested ?: (
            VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id')
        );
    }

    public function render()
    {
        return view('livewire.browser-studio', [
            'agents' => VoiceAgent::query()->where('is_active', true)->orderByDesc('is_default')->get(),
            'languageOptions' => IndianLanguages::options(),
        ]);
    }
}
