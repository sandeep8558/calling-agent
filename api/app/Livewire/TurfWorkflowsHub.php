<?php

namespace App\Livewire;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
use App\Services\InfoleenaCrmService;
use App\Services\TurfPlatformService;
use App\Support\IndianLanguages;
use App\Support\TurfAgentsProvisioner;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class TurfWorkflowsHub extends Component
{
    public string $activeTab = 'onboarding'; // onboarding | marketing | resolution

    // Onboarding quick-call form
    public string $onb_owner_name = '';
    public string $onb_phone = '';
    public string $onb_turf_hint = '';
    public string $onb_language = 'Auto-Detect (All Indian Languages)';

    // Outbound marketing batch campaign form
    public string $campaign_leads_csv = '';
    public string $campaign_language = 'Auto-Detect (All Indian Languages)';

    public function mount(): void
    {
        if (VoiceAgent::whereIn('workflow_type', ['onboarding', 'marketing', 'resolution'])->count() < 3) {
            TurfAgentsProvisioner::provision();
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['onboarding', 'marketing', 'resolution'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function startOnboardingCall(): void
    {
        $this->validate([
            'onb_phone' => ['required', 'string', 'min:10', 'max:20'],
            'onb_owner_name' => ['nullable', 'string', 'max:150'],
            'onb_turf_hint' => ['nullable', 'string', 'max:500'],
            'onb_language' => ['required', 'string', 'max:80'],
        ]);

        $agent = VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->first()
            ?? TurfAgentsProvisioner::provision()['onboarding'];

        $resolvedOnbLang = IndianLanguages::canonicalize($this->onb_language)
            ?: IndianLanguages::recallForPhone($this->onb_phone)
            ?: $this->onb_language;

        $contact = Contact::query()->updateOrCreate(
            ['phone' => trim($this->onb_phone)],
            [
                'name' => trim($this->onb_owner_name) ?: 'Turf Owner',
                'preferred_language' => IndianLanguages::canonicalize($resolvedOnbLang) ?: null,
                'tags' => 'Turf Onboarding',
                'context_notes' => trim($this->onb_turf_hint) ?: 'Turf Owner onboarding onto turf.infoleena.com (30-Day 0% Commission Trial).',
            ]
        );

        $remoteClientId = app(InfoleenaCrmService::class)->upsertClientInCrm([
            'name' => $contact->name,
            'company' => trim($this->onb_turf_hint) ?: "{$contact->name} Turf",
            'mobile' => $contact->phone,
            'source' => 'CallingAgent Onboarding Hub',
            'category' => 'Turf Booking',
            'notes' => $contact->context_notes,
        ]);

        if ($remoteClientId) {
            $contact->update(['crm_client_id' => $remoteClientId]);
        }

        CallLog::query()->create([
            'voice_agent_id' => $agent->id,
            'contact_id' => $contact->id,
            'crm_client_id' => $remoteClientId,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'workflow_type' => 'onboarding',
            'phone_number' => $contact->phone,
            'contact_name' => $contact->name,
            'language' => $resolvedOnbLang,
            'context_notes' => $contact->context_notes,
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        $this->reset(['onb_owner_name', 'onb_phone', 'onb_turf_hint']);
        session()->flash('hub_msg', 'Onboarding call queued! The EC200U-CN worker will dial and collect venue details.');
    }

    public function launchMarketingCampaign(): void
    {
        $this->validate([
            'campaign_leads_csv' => ['required', 'string', 'min:10'],
            'campaign_language' => ['required', 'string', 'max:80'],
        ]);

        $agent = VoiceAgent::query()->where('workflow_type', 'marketing')->where('is_active', true)->first()
            ?? TurfAgentsProvisioner::provision()['marketing'];

        $lines = preg_split('/\r\n|\r|\n/', trim($this->campaign_leads_csv)) ?: [];
        $queuedCount = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', str_getcsv($line));
            if (count($parts) === 1) {
                $cName = 'Turf Owner';
                $cPhone = $parts[0];
                $cNotes = '';
            } else {
                $cName = $parts[0] ?: 'Turf Owner';
                $cPhone = $parts[1] ?? '';
                $cNotes = $parts[2] ?? '';
            }

            $digits = preg_replace('/\D+/', '', $cPhone);
            if (strlen($digits) < 10) {
                continue;
            }

            $resolvedCampLang = IndianLanguages::canonicalize($this->campaign_language)
                ?: IndianLanguages::recallForPhone($cPhone)
                ?: $this->campaign_language;

            $contact = Contact::query()->updateOrCreate(
                ['phone' => $cPhone],
                [
                    'name' => $cName,
                    'preferred_language' => IndianLanguages::canonicalize($resolvedCampLang) ?: null,
                    'tags' => 'Outbound Marketing',
                    'context_notes' => $cNotes !== '' ? "Turf/City: {$cNotes}" : 'Outbound turf.infoleena.com 30-day free trial & ₹999 Founder Offer pitch.',
                ]
            );

            $remoteClientId = app(InfoleenaCrmService::class)->upsertClientInCrm([
                'name' => $contact->name,
                'company' => $cNotes ?: null,
                'mobile' => $contact->phone,
                'source' => 'CallingAgent Marketing Hub',
                'category' => 'Turf Booking',
                'notes' => $contact->context_notes,
            ]);

            if ($remoteClientId) {
                $contact->update(['crm_client_id' => $remoteClientId]);
            }

            CallLog::query()->create([
                'voice_agent_id' => $agent->id,
                'contact_id' => $contact->id,
                'crm_client_id' => $remoteClientId,
                'initiated_by' => Auth::id(),
                'direction' => 'outbound',
                'workflow_type' => 'marketing',
                'phone_number' => $contact->phone,
                'contact_name' => $contact->name,
                'language' => $resolvedCampLang,
                'context_notes' => $contact->context_notes,
                'status' => 'queued',
                'outcome' => 'ongoing',
            ]);
            $queuedCount++;
        }

        $this->campaign_leads_csv = '';
        session()->flash('hub_msg', "Queued {$queuedCount} outbound marketing calls! Your 4G modem will dial them sequentially.");
    }

    public function triggerWhatsAppInvite(int $callId, TurfPlatformService $turfPlatform): void
    {
        $call = CallLog::findOrFail($callId);
        $res = $turfPlatform->sendWhatsAppOnboardingInvite($call);
        session()->flash('hub_msg', $res['message']);
    }

    public function triggerImageRequest(int $callId, TurfPlatformService $turfPlatform): void
    {
        $call = CallLog::findOrFail($callId);
        $ex = is_array($call->extracted_data) ? $call->extracted_data : [];
        $res = $turfPlatform->sendWhatsAppImageUpdatePrompt(
            rawPhone: $call->phone_number,
            ownerName: (string) ($ex['owner_name'] ?? $call->contact_name ?: 'Partner'),
            turfName: ! empty($ex['turf_name']) ? (string) $ex['turf_name'] : null,
            crmClientId: $call->crm_client_id,
            language: (string) $call->language
        );
        $call->update(['whatsapp_invite_sent' => true, 'onboarding_state' => $call->onboarding_state ?: 'awaiting_images']);
        session()->flash('hub_msg', $res['message']);
    }

    public function triggerListedConfirmation(int $callId, TurfPlatformService $turfPlatform): void
    {
        $call = CallLog::findOrFail($callId);
        $ex = is_array($call->extracted_data) ? $call->extracted_data : [];
        $turfPlatform->sendTurfListedConfirmation(
            rawPhone: $call->phone_number,
            ownerName: (string) ($ex['owner_name'] ?? $call->contact_name ?: 'Partner'),
            turfName: (string) ($ex['turf_name'] ?? 'Your Turf'),
            crmClientId: $call->crm_client_id,
            call: $call
        );
        session()->flash('hub_msg', "Sent WhatsApp Turf Listed confirmation to {$call->phone_number} & marked Converted in CRM!");
    }

    public function pushToCrm(int $callId, TurfPlatformService $turfPlatform): void
    {
        $call = CallLog::findOrFail($callId);
        $ok = $turfPlatform->syncCallToCrm($call);
        session()->flash('hub_msg', $ok ? 'Synced lead & call summary to crm.infoleena.com!' : 'CRM webhook sync could not reach crm.infoleena.com.');
    }

    public function markEscalationResolved(int $callId): void
    {
        CallLog::whereKey($callId)->update(['escalation_resolved' => true]);
        session()->flash('hub_msg', "Ticket #{$callId} marked resolved.");
    }

    public function render()
    {
        return view('livewire.turf-workflows-hub', [
            'languageOptions' => IndianLanguages::options(),
            'onboardingCalls' => CallLog::with('agent')->where('workflow_type', 'onboarding')->latest()->limit(25)->get(),
            'marketingCalls' => CallLog::with('agent')->where('workflow_type', 'marketing')->latest()->limit(25)->get(),
            'resolutionCalls' => CallLog::with('agent')->where('workflow_type', 'resolution')->latest()->limit(25)->get(),
            'counts' => [
                'onboarding' => CallLog::where('workflow_type', 'onboarding')->count(),
                'wa_invites' => CallLog::where('whatsapp_invite_sent', true)->count(),
                'marketing' => CallLog::where('workflow_type', 'marketing')->count(),
                'hot_leads' => CallLog::where('workflow_type', 'marketing')->where('outcome', 'interested')->count(),
                'resolution' => CallLog::where('workflow_type', 'resolution')->count(),
                'open_escalations' => CallLog::where('escalation_required', true)->where('escalation_resolved', false)->count(),
            ],
        ]);
    }
}
