<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
use App\Services\InfoleenaCrmService;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CommandCenter extends Component
{
    public string $phone_number = '9664588677';
    public string $contact_name = 'Sandeep Rathod';
    public string $call_language = '';
    public string $context_notes = 'Evening 7 PM turf slot booking confirmation.';
    public ?int $voice_agent_id = null;
    public ?int $selected_contact_id = null;

    public function mount(): void
    {
        $defaultAgent = VoiceAgent::query()->where('is_default', true)->first()
            ?? VoiceAgent::query()->where('is_active', true)->first();
        $this->voice_agent_id = $defaultAgent?->id;
    }

    public function updatedSelectedContactId($value): void
    {
        if (! $value) {
            return;
        }
        $contact = Contact::find($value);
        if ($contact) {
            $this->phone_number = $contact->phone;
            $this->contact_name = $contact->name;
            $this->call_language = (string) ($contact->preferred_language ?? '');
            $this->context_notes = (string) ($contact->context_notes ?? '');
        }
    }

    public function placeOutboundCall(): void
    {
        $this->validate([
            'phone_number' => ['required', 'string', 'min:10', 'max:20'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'call_language' => ['nullable', 'string', 'max:80'],
            'context_notes' => ['nullable', 'string', 'max:2000'],
            'voice_agent_id' => ['required', 'exists:voice_agents,id'],
        ]);

        $agent = VoiceAgent::find($this->voice_agent_id);
        $digits = preg_replace('/\D+/', '', $this->phone_number);
        $short = strlen($digits) > 10 ? substr($digits, -10) : $digits;
        $contact = $short !== '' ? Contact::query()->where('phone', 'like', "%{$short}")->first() : null;
        $remoteClient = $short !== '' ? app(InfoleenaCrmService::class)->findClientByPhone($short) : null;

        $explicitLang = IndianLanguages::canonicalize($this->call_language);
        if ($explicitLang) {
            IndianLanguages::rememberForPhone($this->phone_number, $explicitLang, trim($this->contact_name) ?: $contact?->name, $remoteClient['id'] ?? $contact?->crm_client_id);
        }
        $resolvedLang = $explicitLang
            ?: IndianLanguages::recallForPhone($this->phone_number)
            ?: (trim($this->call_language) ?: ($contact?->preferred_language ?: $agent?->language));

        CallLog::query()->create([
            'voice_agent_id' => $this->voice_agent_id,
            'contact_id' => $contact?->id,
            'crm_client_id' => $remoteClient['id'] ?? $contact?->crm_client_id,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'workflow_type' => $agent?->workflow_type ?? 'general',
            'phone_number' => trim($this->phone_number),
            'contact_name' => trim($this->contact_name) ?: $contact?->name,
            'language' => $resolvedLang,
            'context_notes' => trim($this->context_notes) ?: $contact?->context_notes,
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        session()->flash('call_queued', 'Outbound AI call queued! The USB Voice Worker will dial within 2 seconds.');
    }

    public function hangupCall(int $callId): void
    {
        $call = CallLog::find($callId);
        if (! $call) {
            return;
        }

        $updates = ['should_hangup' => true];
        if ($call->status === 'queued') {
            $updates['status'] = 'completed';
            $updates['outcome'] = 'cancelled';
            $updates['summary'] = 'Cancelled from Command Center before dialing.';
            $updates['ended_at'] = now();
        }
        $call->update($updates);
    }

    public function render(InfoleenaCrmService $crm)
    {
        $setting = AiSetting::current();
        $liveCall = CallLog::with(['agent', 'messages'])
            ->whereIn('status', ['queued', 'dialing', 'ringing', 'in_progress'])
            ->latest()
            ->first();

        return view('livewire.command-center', [
            'setting' => $setting,
            'workerOnline' => $setting->isWorkerOnline(),
            'agents' => VoiceAgent::query()->where('is_active', true)->orderByDesc('is_default')->get(),
            'languageOptions' => IndianLanguages::options(),
            'contacts' => Contact::query()->orderBy('name')->limit(50)->get(),
            'liveCall' => $liveCall,
            'recentCalls' => CallLog::with('agent')->latest()->limit(8)->get(),
            'stats' => [
                'total_calls' => CallLog::count(),
                'completed_calls' => CallLog::where('status', 'completed')->count(),
                'scheduled_calls' => CallLog::where('status', 'scheduled')->count(),
                'active_agents' => VoiceAgent::where('is_active', true)->count(),
                'total_contacts' => Contact::count(),
                'total_clients' => $crm->totalClientsCount(),
            ],
        ]);
    }
}
