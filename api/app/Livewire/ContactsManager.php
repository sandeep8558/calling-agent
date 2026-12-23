<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class ContactsManager extends Component
{
    public string $search = '';
    public bool $showForm = false;
    public bool $showBulkImport = false;
    public ?int $editingId = null;

    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $company = '';
    public string $preferred_language = '';
    public string $tags = '';
    public string $context_notes = '';
    public string $status = 'new';

    public string $bulkCsv = '';
    public ?int $selectedAgentId = null;

    public function mount(): void
    {
        $this->selectedAgentId = AiSetting::current()->default_agent_id
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'phone', 'email', 'company', 'preferred_language', 'tags', 'context_notes']);
        $this->status = 'new';
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $c = Contact::findOrFail($id);
        $this->editingId = $c->id;
        $this->name = $c->name;
        $this->phone = $c->phone;
        $this->email = (string) $c->email;
        $this->company = (string) $c->company;
        $this->preferred_language = (string) ($c->preferred_language ?? '');
        $this->tags = (string) $c->tags;
        $this->context_notes = (string) $c->context_notes;
        $this->status = $c->status;
        $this->showForm = true;
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'preferred_language' => ['nullable', 'string', 'max:80'],
            'tags' => ['nullable', 'string', 'max:255'],
            'context_notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'string', 'max:30'],
        ]);

        $validated['preferred_language'] = $validated['preferred_language'] ?: null;
        Contact::query()->updateOrCreate(['id' => $this->editingId], $validated);
        $this->showForm = false;
        session()->flash('msg', 'Contact saved.');
    }

    public function importBulk(): void
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($this->bulkCsv)) ?: [];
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
            [$cName, $cPhone] = [$parts[0], $parts[1]];
            $cNotes = $parts[2] ?? '';
            if (preg_match('/\d{10,}/', preg_replace('/\D+/', '', $cPhone))) {
                Contact::query()->updateOrCreate(
                    ['phone' => $cPhone],
                    ['name' => $cName ?: 'Lead', 'context_notes' => $cNotes ?: null]
                );
                $imported++;
            }
        }

        $this->bulkCsv = '';
        $this->showBulkImport = false;
        session()->flash('msg', "Imported {$imported} contacts successfully.");
    }

    public function callContact(int $contactId): void
    {
        $contact = Contact::findOrFail($contactId);
        $agentId = $this->selectedAgentId
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');

        $agent = VoiceAgent::find($agentId);

        CallLog::query()->create([
            'voice_agent_id' => $agentId,
            'contact_id' => $contact->id,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'phone_number' => $contact->phone,
            'contact_name' => $contact->name,
            'language' => $contact->preferred_language ?: $agent?->language,
            'context_notes' => $contact->context_notes,
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function deleteContact(int $id): void
    {
        Contact::whereKey($id)->delete();
    }

    public function render()
    {
        $contacts = Contact::query()
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub->where('name', 'like', $s)->orWhere('phone', 'like', $s)->orWhere('company', 'like', $s));
            })
            ->latest()
            ->get();

        return view('livewire.contacts-manager', [
            'contacts' => $contacts,
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
        ]);
    }
}
