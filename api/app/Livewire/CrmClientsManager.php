<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\CrmClient;
use App\Models\Lead;
use App\Models\VoiceAgent;
use App\Services\InfoleenaCrmService;
use App\Services\TurfPlatformService;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CrmClientsManager extends Component
{
    public string $search = '';
    public string $bandFilter = '';
    public string $sourceFilter = '';
    public string $crmStatusFilter = '';
    public bool $showForm = false;
    public bool $showCrmConnect = false;
    public ?int $editingId = null;

    // crm.infoleena.com API Connection Fields
    public string $crm_base_url = 'https://crm.infoleena.com';
    public string $crm_api_login = '';
    public string $crm_api_password = '';

    // Client CRUD fields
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

    public function mount(InfoleenaCrmService $crm): void
    {
        $setting = AiSetting::current();
        $this->crm_base_url = (string) ($setting->crm_base_url ?: config('services.crm.base_url') ?: 'https://crm.infoleena.com');
        $this->crm_api_login = (string) ($setting->crm_api_login ?: config('services.crm.login') ?: 'sandeep198558@gmail.com');
        $this->showCrmConnect = ! $crm->isConfigured();

        $this->selectedAgentId = VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
    }

    public function connectAndSyncCrm(InfoleenaCrmService $crm): void
    {
        $this->validate([
            'crm_base_url' => ['required', 'url', 'max:255'],
            'crm_api_login' => ['required', 'string', 'max:255'],
            'crm_api_password' => ['required', 'string', 'max:255'],
        ]);

        try {
            $crm->authenticate($this->crm_api_login, $this->crm_api_password, $this->crm_base_url);
            $stats = $crm->syncClients();
            $this->crm_api_password = '';
            $this->showCrmConnect = false;
            session()->flash('msg', "Connected to {$this->crm_base_url} and synced {$stats['total_remote']} CRM clients ({$stats['created']} new, {$stats['updated']} updated)!");
        } catch (\Throwable $e) {
            session()->flash('err', 'CRM connection error: '.$e->getMessage());
        }
    }

    public function syncFromCrmNow(InfoleenaCrmService $crm): void
    {
        try {
            $stats = $crm->syncClients();
            session()->flash('msg', "Synced {$stats['total_remote']} clients from crm.infoleena.com ({$stats['created']} new, {$stats['updated']} updated).");
        } catch (\Throwable $e) {
            $this->showCrmConnect = true;
            session()->flash('err', $e->getMessage());
        }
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
            'company_name' => trim((string) $validated['company_name']) ?: trim($validated['name']),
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
        $cats = is_array($client->crm_categories) && ! empty($client->crm_categories)
            ? implode(', ', $client->crm_categories)
            : null;

        $contextParts = array_filter([
            $client->external_crm_id ? "crm.infoleena.com Client #{$client->external_crm_id}" : null,
            'Client / Venue: '.($client->company_name ?: $client->name),
            $client->city ? "City: {$client->city}" : null,
            $cats ? "CRM Categories: {$cats}" : null,
            $client->crm_status ? "CRM Status: {$client->crm_status}" : null,
            $client->crm_source ? "Lead Source: {$client->crm_source}" : null,
            "CRM Score: {$client->conversion_band} (Rating {$client->interest_rating}/9, Score {$client->conversion_score}/9)",
            "Plan: {$client->plan_tier}",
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
            rawPhone: $client->whatsapp_number ?: $client->phone,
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

    public function render(InfoleenaCrmService $crm)
    {
        $setting = AiSetting::current();

        $clients = CrmClient::query()
            ->when($this->bandFilter !== '', fn ($q) => $q->where('conversion_band', $this->bandFilter))
            ->when($this->sourceFilter !== '', fn ($q) => $q->where('crm_source', $this->sourceFilter))
            ->when($this->crmStatusFilter !== '', fn ($q) => $q->where('crm_status', $this->crmStatusFilter))
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $s)
                    ->orWhere('company_name', 'like', $s)
                    ->orWhere('phone', 'like', $s)
                    ->orWhere('city', 'like', $s)
                    ->orWhere('notes', 'like', $s)
                    ->orWhere('external_crm_id', 'like', $s));
            })
            ->orderByRaw('external_crm_id IS NULL ASC, external_crm_id DESC, id DESC')
            ->get();

        $distinctSources = CrmClient::query()
            ->whereNotNull('crm_source')
            ->where('crm_source', '!=', '')
            ->distinct()
            ->orderBy('crm_source')
            ->pluck('crm_source')
            ->all();

        $distinctCrmStatuses = CrmClient::query()
            ->whereNotNull('crm_status')
            ->where('crm_status', '!=', '')
            ->distinct()
            ->orderBy('crm_status')
            ->pluck('crm_status')
            ->all();

        return view('livewire.crm-clients-manager', [
            'clients' => $clients,
            'setting' => $setting,
            'crmConfigured' => $crm->isConfigured(),
            'statuses' => CrmClient::STATUSES,
            'plans' => CrmClient::PLANS,
            'distinctSources' => $distinctSources,
            'distinctCrmStatuses' => $distinctCrmStatuses,
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
            'kpis' => [
                'total' => CrmClient::count(),
                'synced_crm' => CrmClient::whereNotNull('external_crm_id')->count(),
                'warm_or_hot' => CrmClient::whereIn('conversion_band', ['Hot', 'Warm'])->count(),
                'fb_leads' => CrmClient::where('crm_source', 'Facebook Lead Ads')->count(),
                'gmaps_or_platform' => CrmClient::whereIn('crm_source', ['Google Maps', 'TurfBooking Platform'])->count(),
            ],
        ]);
    }
}
