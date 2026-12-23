<?php

namespace App\Livewire;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\CrmClient;
use App\Models\Lead;
use App\Models\VoiceAgent;
use App\Services\TurfPlatformService;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CrmClientsManager extends Component
{
    public string $search = '';
    public string $statusFilter = '';
    public string $planFilter = '';
    public bool $showForm = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $company_name = '';
    public string $city = '';
    public string $plan_tier = '30-Day Free Trial';
    public string $account_status = 'onboarding';
    public string $preferred_language = '';

    // Structured turf_details fields
    public string $sports = '';
    public string $operating_hours = '';
    public string $weekday_price = '';
    public string $weekend_price = '';
    public string $notes = '';

    public ?int $selectedAgentId = null;

    public function mount(): void
    {
        $this->selectedAgentId = VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
    }

    public function openCreate(): void
    {
        $this->reset([
            'editingId',
            'name',
            'phone',
            'email',
            'company_name',
            'city',
            'preferred_language',
            'sports',
            'operating_hours',
            'weekday_price',
            'weekend_price',
            'notes',
        ]);
        $this->plan_tier = '30-Day Free Trial';
        $this->account_status = 'onboarding';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $client = CrmClient::findOrFail($id);
        $details = is_array($client->turf_details) ? $client->turf_details : [];

        $this->editingId = $client->id;
        $this->name = $client->name;
        $this->phone = $client->phone;
        $this->email = (string) ($client->email ?? '');
        $this->company_name = (string) ($client->company_name ?? '');
        $this->city = (string) ($client->city ?? '');
        $this->plan_tier = (string) ($client->plan_tier ?: '30-Day Free Trial');
        $this->account_status = (string) ($client->account_status ?: 'onboarding');
        $this->preferred_language = (string) ($client->preferred_language ?? '');
        $this->sports = (string) ($details['sports'] ?? '');
        $this->operating_hours = (string) ($details['operating_hours'] ?? '');
        $this->weekday_price = (string) ($details['weekday_price'] ?? '');
        $this->weekend_price = (string) ($details['weekend_price'] ?? '');
        $this->notes = (string) ($client->notes ?? '');
        $this->showForm = true;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'plan_tier' => ['required', 'string', 'max:80'],
            'account_status' => ['required', 'string', 'in:'.implode(',', array_keys(CrmClient::STATUSES))],
            'preferred_language' => ['nullable', 'string', 'max:80'],
            'sports' => ['nullable', 'string', 'max:255'],
            'operating_hours' => ['nullable', 'string', 'max:120'],
            'weekday_price' => ['nullable', 'string', 'max:60'],
            'weekend_price' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $digits = preg_replace('/\D+/', '', $validated['phone']);
        $short = strlen($digits) > 10 ? substr($digits, -10) : $digits;
        $matchedContact = strlen($short) === 10
            ? Contact::query()->where('phone', 'like', "%{$short}")->first()
            : null;
        $matchedLead = strlen($short) === 10
            ? Lead::query()->where('phone', 'like', "%{$short}")->first()
            : null;

        $turfDetails = array_filter([
            'sports' => trim($this->sports) ?: null,
            'operating_hours' => trim($this->operating_hours) ?: null,
            'weekday_price' => trim($this->weekday_price) ?: null,
            'weekend_price' => trim($this->weekend_price) ?: null,
        ]);

        $payload = [
            'contact_id' => $matchedContact?->id,
            'lead_id' => $matchedLead?->id,
            'name' => trim($validated['name']),
            'phone' => trim($validated['phone']),
            'email' => $validated['email'] ?: null,
            'company_name' => trim((string) $validated['company_name']) ?: (trim($validated['name']).' Turf'),
            'city' => $validated['city'] ?: null,
            'plan_tier' => $validated['plan_tier'],
            'account_status' => $validated['account_status'],
            'preferred_language' => $validated['preferred_language'] ?: null,
            'turf_details' => ! empty($turfDetails) ? $turfDetails : null,
            'notes' => $validated['notes'] ?: null,
        ];

        if ($this->editingId) {
            $existing = CrmClient::findOrFail($this->editingId);
            if (! $existing->onboarded_at) {
                $payload['onboarded_at'] = now();
            }
            $existing->update($payload);
            $client = $existing;
        } else {
            $payload['onboarded_at'] = now();
            $client = CrmClient::query()->updateOrCreate(['phone' => $payload['phone']], $payload);
        }

        if ($matchedLead && $matchedLead->stage !== 'converted') {
            $matchedLead->update([
                'stage' => 'converted',
                'converted_client_id' => $client->id,
            ]);
        }

        $this->showForm = false;
        session()->flash('msg', "Saved CRM Client '{$client->company_name}'.");
    }

    public function updateStatus(int $clientId, string $status): void
    {
        if (! array_key_exists($status, CrmClient::STATUSES)) {
            return;
        }

        $client = CrmClient::findOrFail($clientId);
        $client->update(['account_status' => $status]);
        session()->flash('msg', "Updated '{$client->company_name}' status to ".CrmClient::STATUSES[$status].'.');
    }

    public function callClient(int $clientId): void
    {
        $client = CrmClient::findOrFail($clientId);
        $agentId = $this->selectedAgentId
            ?? VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
        $agent = VoiceAgent::find($agentId);

        $details = is_array($client->turf_details) ? $client->turf_details : [];
        $contextParts = array_filter([
            "CRM Client Venue: ".($client->company_name ?: $client->name),
            $client->city ? "City: {$client->city}" : null,
            "Plan: {$client->plan_tier}",
            "Account Status: ".(CrmClient::STATUSES[$client->account_status] ?? $client->account_status),
            ! empty($details['sports']) ? "Sports: {$details['sports']}" : null,
            ! empty($details['weekday_price']) ? "Weekday Rate: {$details['weekday_price']}" : null,
            ! empty($details['weekend_price']) ? "Weekend Rate: {$details['weekend_price']}" : null,
            $client->notes,
        ]);

        CallLog::query()->create([
            'voice_agent_id' => $agentId,
            'contact_id' => $client->contact_id,
            'lead_id' => $client->lead_id,
            'crm_client_id' => $client->id,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'workflow_type' => $agent?->workflow_type ?? 'onboarding',
            'phone_number' => $client->phone,
            'contact_name' => $client->name,
            'language' => $client->preferred_language ?: $agent?->language,
            'context_notes' => implode(' | ', $contextParts),
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        $client->update(['last_called_at' => now()]);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function sendWhatsAppBot(int $clientId, TurfPlatformService $turfPlatform): void
    {
        $client = CrmClient::findOrFail($clientId);
        $res = $turfPlatform->sendDirectWhatsAppInvite(
            rawPhone: $client->phone,
            ownerName: $client->name,
            language: (string) ($client->preferred_language ?? '')
        );

        if (! empty($res['ok'])) {
            session()->flash('msg', "WhatsApp Turf Bot sent to {$client->name} ({$client->phone}): {$res['message']}");
        } else {
            session()->flash('err', "WhatsApp invite notice ({$client->phone}): {$res['message']}");
        }
    }

    public function deleteClient(int $clientId): void
    {
        CrmClient::whereKey($clientId)->delete();
    }

    public function render()
    {
        $clients = CrmClient::query()
            ->when($this->statusFilter !== '', fn ($q) => $q->where('account_status', $this->statusFilter))
            ->when($this->planFilter !== '', fn ($q) => $q->where('plan_tier', $this->planFilter))
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $s)
                    ->orWhere('company_name', 'like', $s)
                    ->orWhere('phone', 'like', $s)
                    ->orWhere('city', 'like', $s)
                    ->orWhere('email', 'like', $s));
            })
            ->latest()
            ->get();

        return view('livewire.crm-clients-manager', [
            'clients' => $clients,
            'statuses' => CrmClient::STATUSES,
            'plans' => CrmClient::PLANS,
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
            'kpis' => [
                'total' => CrmClient::count(),
                'active' => CrmClient::where('account_status', 'active')->count(),
                'onboarding' => CrmClient::where('account_status', 'onboarding')->count(),
                'trial' => CrmClient::where('plan_tier', '30-Day Free Trial')->count(),
            ],
        ]);
    }
}
