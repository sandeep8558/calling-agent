<?php

namespace App\Livewire;

use App\Models\CallLog;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\VoiceAgent;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class LeadsManager extends Component
{
    public string $search = '';
    public string $stageFilter = '';
    public bool $showForm = false;
    public bool $showBulkImport = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $business_name = '';
    public string $city = '';
    public string $source = 'Manual';
    public string $preferred_language = '';
    public string $stage = 'new';
    public string $notes = '';

    public string $bulkLeadsCsv = '';
    public ?int $selectedAgentId = null;

    public function mount(): void
    {
        $this->selectedAgentId = VoiceAgent::query()->where('workflow_type', 'marketing')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
    }

    public function setStageFilter(string $stage): void
    {
        $this->stageFilter = $stage;
    }

    public function openCreate(): void
    {
        $this->reset([
            'editingId',
            'name',
            'phone',
            'email',
            'business_name',
            'city',
            'preferred_language',
            'notes',
        ]);
        $this->source = 'Manual';
        $this->stage = 'new';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $lead = Lead::findOrFail($id);
        $this->editingId = $lead->id;
        $this->name = $lead->name;
        $this->phone = $lead->phone;
        $this->email = (string) ($lead->email ?? '');
        $this->business_name = (string) ($lead->business_name ?? '');
        $this->city = (string) ($lead->city ?? '');
        $this->source = (string) ($lead->source ?: 'Manual');
        $this->preferred_language = (string) ($lead->preferred_language ?? '');
        $this->stage = (string) ($lead->stage ?: 'new');
        $this->notes = (string) ($lead->notes ?? '');
        $this->showForm = true;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'source' => ['required', 'string', 'max:60'],
            'preferred_language' => ['nullable', 'string', 'max:80'],
            'stage' => ['required', 'string', 'in:'.implode(',', array_keys(Lead::STAGES))],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $digits = preg_replace('/\D+/', '', $validated['phone']);
        $short = strlen($digits) > 10 ? substr($digits, -10) : $digits;
        $matchedContact = strlen($short) === 10
            ? Contact::query()->where('phone', 'like', "%{$short}")->first()
            : null;

        $payload = [
            'contact_id' => $matchedContact?->id,
            'name' => trim($validated['name']),
            'phone' => trim($validated['phone']),
            'email' => $validated['email'] ?: null,
            'business_name' => $validated['business_name'] ?: null,
            'city' => $validated['city'] ?: null,
            'source' => trim($validated['source']),
            'preferred_language' => $validated['preferred_language'] ?: null,
            'stage' => $validated['stage'],
            'notes' => $validated['notes'] ?: null,
        ];

        if ($this->editingId) {
            Lead::whereKey($this->editingId)->update($payload);
        } else {
            Lead::query()->updateOrCreate(['phone' => $payload['phone']], $payload);
        }

        $this->showForm = false;
        session()->flash('msg', 'Lead saved in sales pipeline.');
    }

    public function importBulkLeads(): void
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($this->bulkLeadsCsv)) ?: [];
        $imported = 0;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', str_getcsv($line));
            if (count($parts) < 2) {
                continue;
            }

            $lName = $parts[0] ?: 'Turf Prospect';
            $lPhone = $parts[1] ?? '';
            $lCity = $parts[2] ?? '';
            $lNotes = $parts[3] ?? '';

            $digits = preg_replace('/\D+/', '', $lPhone);
            if (strlen($digits) < 10) {
                continue;
            }
            $short = strlen($digits) > 10 ? substr($digits, -10) : $digits;
            $matchedContact = Contact::query()->where('phone', 'like', "%{$short}")->first();

            Lead::query()->updateOrCreate(
                ['phone' => $lPhone],
                [
                    'contact_id' => $matchedContact?->id,
                    'name' => $lName,
                    'business_name' => $lName,
                    'city' => $lCity ?: null,
                    'source' => 'CSV Lead Import',
                    'stage' => 'new',
                    'notes' => $lNotes ?: 'Outbound turf.infoleena.com 30-day free trial prospect.',
                ]
            );
            $imported++;
        }

        $this->bulkLeadsCsv = '';
        $this->showBulkImport = false;
        session()->flash('msg', "Imported {$imported} lead(s) into the sales pipeline.");
    }

    public function updateStage(int $leadId, string $newStage): void
    {
        if (! array_key_exists($newStage, Lead::STAGES)) {
            return;
        }

        $lead = Lead::findOrFail($leadId);
        if ($newStage === 'converted') {
            $remoteId = $lead->convertToRemoteCrmClient();
            session()->flash('msg', "Converted '{$lead->name}' directly into crm.infoleena.com".($remoteId ? " (Client #{$remoteId})" : '').'!');

            return;
        }

        $lead->update(['stage' => $newStage]);
        session()->flash('msg', "Updated '{$lead->name}' stage to ".Lead::STAGES[$newStage].'.');
    }

    public function callLead(int $leadId): void
    {
        $lead = Lead::findOrFail($leadId);
        $agentId = $this->selectedAgentId
            ?? VoiceAgent::query()->where('workflow_type', 'marketing')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
        $agent = VoiceAgent::find($agentId);

        $contextParts = array_filter([
            $lead->business_name ? "Business/Turf: {$lead->business_name}" : null,
            $lead->city ? "City: {$lead->city}" : null,
            "Lead Stage: ".(Lead::STAGES[$lead->stage] ?? $lead->stage),
            $lead->notes,
        ]);

        CallLog::query()->create([
            'voice_agent_id' => $agentId,
            'contact_id' => $lead->contact_id,
            'lead_id' => $lead->id,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'workflow_type' => $agent?->workflow_type ?? 'marketing',
            'phone_number' => $lead->phone,
            'contact_name' => $lead->name,
            'language' => $lead->preferred_language ?: $agent?->language,
            'context_notes' => implode(' | ', $contextParts),
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        if ($lead->stage === 'new') {
            $lead->update(['stage' => 'attempted', 'last_called_at' => now()]);
        } else {
            $lead->update(['last_called_at' => now()]);
        }

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function convertLeadToClient(int $leadId): void
    {
        $lead = Lead::findOrFail($leadId);
        $remoteId = $lead->convertToRemoteCrmClient();
        session()->flash('msg', "Converted '{$lead->name}' directly into crm.infoleena.com".($remoteId ? " (Client #{$remoteId})" : '').'!');
    }

    public function deleteLead(int $leadId): void
    {
        Lead::whereKey($leadId)->delete();
    }

    public function render()
    {
        $rawStageCounts = Lead::query()
            ->selectRaw('stage, COUNT(*) as aggregate')
            ->groupBy('stage')
            ->pluck('aggregate', 'stage')
            ->all();

        $totalLeads = array_sum($rawStageCounts);

        $leads = Lead::query()
            ->when($this->stageFilter !== '', fn ($q) => $q->where('stage', $this->stageFilter))
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub
                    ->where('name', 'like', $s)
                    ->orWhere('phone', 'like', $s)
                    ->orWhere('business_name', 'like', $s)
                    ->orWhere('city', 'like', $s)
                    ->orWhere('source', 'like', $s));
            })
            ->latest()
            ->get();

        return view('livewire.leads-manager', [
            'leads' => $leads,
            'stages' => Lead::STAGES,
            'stageCounts' => $rawStageCounts,
            'totalLeads' => $totalLeads,
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
        ]);
    }
}
