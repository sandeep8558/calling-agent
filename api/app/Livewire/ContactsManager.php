<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\GoogleAccount;
use App\Models\Lead;
use App\Models\VoiceAgent;
use App\Services\GoogleContactsService;
use App\Services\InfoleenaCrmService;
use App\Support\IndianLanguages;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class ContactsManager extends Component
{
    use WithFileUploads;

    public string $search = '';
    public string $accountFilter = ''; // '' = all, 'manual' = local only, or google_account_id
    public bool $showForm = false;
    public bool $showBulkImport = false;
    public bool $showGoogleConfig = false;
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
    public $googleCsvFile = null;
    public ?int $selectedAgentId = null;

    // Multi-Account Google OAuth fields
    public string $newAccountLabel = '';
    public string $google_client_id = '';
    public string $google_client_secret = '';

    public function mount(GoogleContactsService $google): void
    {
        $s = AiSetting::current();
        $this->selectedAgentId = $s->default_agent_id
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');

        $this->google_client_id = (string) ($s->google_client_id ?: config('services.google.client_id') ?: '');
        $this->google_client_secret = (string) ($s->google_client_secret ?: config('services.google.client_secret') ?: '');
        $this->showGoogleConfig = ! $google->isConfigured();
    }

    public function saveGoogleOAuthConfig(): void
    {
        $this->validate([
            'google_client_id' => ['required', 'string', 'max:255'],
            'google_client_secret' => ['required', 'string', 'max:500'],
        ]);

        AiSetting::current()->update([
            'google_client_id' => trim($this->google_client_id),
            'google_client_secret' => trim($this->google_client_secret),
        ]);

        $this->showGoogleConfig = false;
        session()->flash('msg', 'Google OAuth credentials saved! Click "+ Connect Google Account" to link as many Google accounts as you want.');
    }

    public function syncGoogleAccount(int $accountId, GoogleContactsService $google, bool $full = false): void
    {
        $account = GoogleAccount::where('user_id', Auth::id())->findOrFail($accountId);

        try {
            $stats = $google->syncAccount($account, $full);
            session()->flash('msg', "Synced {$account->email}: {$stats['imported']} new, {$stats['updated']} updated.");
        } catch (\Throwable $e) {
            session()->flash('err', "Sync error ({$account->email}): ".$e->getMessage());
        }
    }

    public function syncAllGoogleAccounts(GoogleContactsService $google): void
    {
        $accounts = GoogleAccount::where('user_id', Auth::id())->where('is_active', true)->get();
        $totalNew = 0;
        $totalUpd = 0;
        $errors = [];

        foreach ($accounts as $acc) {
            try {
                $st = $google->syncAccount($acc);
                $totalNew += $st['imported'];
                $totalUpd += $st['updated'];
            } catch (\Throwable $e) {
                $errors[] = "{$acc->email}: {$e->getMessage()}";
            }
        }

        if (! empty($errors)) {
            session()->flash('err', implode(' | ', $errors));
        } else {
            session()->flash('msg', "Synced {$accounts->count()} Google account(s): {$totalNew} new, {$totalUpd} updated contacts.");
        }
    }

    public function disconnectGoogleAccount(int $accountId): void
    {
        $account = GoogleAccount::where('user_id', Auth::id())->findOrFail($accountId);
        $email = $account->email;
        $account->delete(); // nullOnDelete preserves imported contacts in CRM
        if ($this->accountFilter === (string) $accountId) {
            $this->accountFilter = '';
        }
        session()->flash('msg', "Disconnected Google account {$email} (synced contacts were preserved in your CRM).");
    }

    public function importGoogleCsvFile(GoogleContactsService $google): void
    {
        $this->validate([
            'googleCsvFile' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $path = $this->googleCsvFile->getRealPath();
        $handle = fopen($path, 'r');
        if (! $handle) {
            return;
        }

        $headers = fgetcsv($handle) ?: [];
        $headerMap = [];
        foreach ($headers as $idx => $h) {
            $cleanH = strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
            $headerMap[$cleanH] = $idx;
        }

        $imported = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $first = $row[$headerMap['first name'] ?? -1] ?? '';
            $middle = $row[$headerMap['middle name'] ?? -1] ?? '';
            $last = $row[$headerMap['last name'] ?? -1] ?? '';
            $fullName = trim(implode(' ', array_filter([$first, $middle, $last])));
            if ($fullName === '' && isset($headerMap['name'])) {
                $fullName = trim((string) ($row[$headerMap['name']] ?? ''));
            }

            $rawPhone = '';
            foreach (['phone 1 - value', 'mobile phone', 'primary phone', 'phone'] as $pCol) {
                if (isset($headerMap[$pCol]) && ! empty($row[$headerMap[$pCol]])) {
                    // Google CSV sometimes joins two numbers with " ::: "
                    $rawPhone = trim(explode(':::', (string) $row[$headerMap[$pCol]])[0]);
                    break;
                }
            }

            $normPhone = $google->normalizePhone($rawPhone);
            if ($normPhone === '') {
                continue;
            }

            $emailVal = '';
            foreach (['e-mail 1 - value', 'email 1 - value', 'email'] as $eCol) {
                if (isset($headerMap[$eCol]) && ! empty($row[$headerMap[$eCol]])) {
                    $emailVal = trim(explode(':::', (string) $row[$headerMap[$eCol]])[0]);
                    break;
                }
            }

            $org = trim((string) ($row[$headerMap['organization name'] ?? ($headerMap['organization 1 - name'] ?? -1)] ?? ''));
            $notes = trim((string) ($row[$headerMap['notes'] ?? -1] ?? ''));
            $labels = trim(str_replace(['* myContacts', ':::'], ['', ','], (string) ($row[$headerMap['labels'] ?? -1] ?? '')));

            Contact::query()->updateOrCreate(
                ['phone' => $normPhone],
                [
                    'name' => $fullName ?: 'Google Contact',
                    'email' => $emailVal ?: null,
                    'company' => $org ?: null,
                    'tags' => trim($labels, ' ,') ?: 'Google CSV',
                    'context_notes' => $notes ?: null,
                ]
            );
            $imported++;
        }
        fclose($handle);

        $this->googleCsvFile = null;
        $this->showBulkImport = false;
        session()->flash('msg', "Imported {$imported} contacts from Google Contacts CSV!");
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
            'workflow_type' => $agent?->workflow_type ?? 'general',
            'phone_number' => $contact->phone,
            'contact_name' => $contact->name,
            'language' => $contact->preferred_language ?: $agent?->language,
            'context_notes' => $contact->context_notes,
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function promoteToLead(int $contactId): void
    {
        $contact = Contact::findOrFail($contactId);
        Lead::query()->updateOrCreate(
            ['phone' => $contact->phone],
            [
                'contact_id' => $contact->id,
                'name' => $contact->name,
                'email' => $contact->email,
                'business_name' => $contact->company,
                'source' => $contact->googleAccount ? ('Google: '.$contact->googleAccount->email) : 'Contacts Directory',
                'preferred_language' => $contact->preferred_language,
                'notes' => $contact->context_notes,
            ]
        );
        session()->flash('msg', "Added '{$contact->name}' to Leads Pipeline!");
    }

    public function promoteToClient(int $contactId, InfoleenaCrmService $crm): void
    {
        $contact = Contact::findOrFail($contactId);
        $remoteId = $crm->upsertClientInCrm([
            'name' => $contact->name,
            'company' => $contact->company ?: "{$contact->name} Turf",
            'mobile' => $contact->phone,
            'email' => $contact->email,
            'source' => $contact->googleAccount ? ('Google Contacts: '.$contact->googleAccount->email) : 'CallingAgent Contacts',
            'category' => 'Turf Booking',
            'notes' => $contact->context_notes,
        ]);

        if ($remoteId) {
            $contact->update(['crm_client_id' => $remoteId]);
            session()->flash('msg', "Pushed '{$contact->name}' directly to crm.infoleena.com (Client #{$remoteId})!");
        } else {
            session()->flash('err', 'Could not push contact to crm.infoleena.com — check CRM API connection.');
        }
    }

    public function deleteContact(int $id): void
    {
        Contact::whereKey($id)->delete();
    }

    public function render(GoogleContactsService $google)
    {
        $contacts = Contact::with(['googleAccount', 'lead:id,contact_id,stage'])
            ->when($this->accountFilter === 'manual', fn ($q) => $q->whereNull('google_account_id'))
            ->when(is_numeric($this->accountFilter), fn ($q) => $q->where('google_account_id', (int) $this->accountFilter))
            ->when($this->search !== '', function ($q) {
                $s = "%{$this->search}%";
                $q->where(fn ($sub) => $sub->where('name', 'like', $s)->orWhere('phone', 'like', $s)->orWhere('company', 'like', $s)->orWhere('tags', 'like', $s));
            })
            ->latest()
            ->get();

        return view('livewire.contacts-manager', [
            'contacts' => $contacts,
            'googleAccounts' => GoogleAccount::where('user_id', Auth::id())->orderBy('id')->get(),
            'googleConfigured' => $google->isConfigured(),
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
        ]);
    }
}
