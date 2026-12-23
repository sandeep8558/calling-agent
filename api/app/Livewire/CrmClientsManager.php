<?php

namespace App\Livewire;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\VoiceAgent;
use App\Services\InfoleenaCrmService;
use App\Services\TurfPlatformService;
use App\Support\IndianLanguages;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CrmClientsManager extends Component
{
    public string $search = '';
    public string $bandFilter = '';
    public string $sourceIdFilter = '';
    public string $statusIdFilter = '';
    public string $followUpScope = 'today'; // today | overdue | upcoming | completed
    public string $followUpChannel = ''; // '' = all channels, 'call' = calls only

    public bool $showForm = false;
    public bool $showCrmConnect = false;
    public ?int $editingCrmId = null;

    // crm.infoleena.com API Connection Fields
    public string $crm_base_url = 'https://crm.infoleena.com';
    public string $crm_api_login = '';
    public string $crm_api_password = '';
    public bool $crm_auto_dial_followups = true;
    public int $cold_max_followups = 3;
    public int $warm_max_followups = 4;
    public int $hot_max_followups = 5;

    // Direct CRM Client Create/Update fields (stored ONLY on crm.infoleena.com)
    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $company_name = '';
    public string $city = '';
    public string $status_id = '';
    public string $source_id = '';
    public string $notes = '';

    public ?int $selectedAgentId = null;

    // Active Client Interaction & Call Rescheduling Workspace
    public ?int $activeClientId = null;
    public ?array $activeClient = null;
    public array $clientCommunications = [];
    public array $clientFollowUps = [];

    // Schedule / Reschedule AI Call Form
    public ?int $reschedulingFollowUpId = null;
    public string $schedule_due_at = '';
    public string $schedule_purpose = 'AI Follow-up & Turf Onboarding Call';
    public string $schedule_remarks = '';
    public string $schedule_language = '';
    public ?int $schedule_agent_id = null;

    // Log CRM Interaction Form
    public string $interaction_channel = 'call';
    public string $interaction_direction = 'outbound';
    public string $interaction_outcome = 'interested';
    public int $interaction_rating = 7;
    public string $interaction_summary = '';

    public function mount(InfoleenaCrmService $crm): void
    {
        $setting = AiSetting::current();
        $this->crm_base_url = (string) ($setting->crm_base_url ?: config('services.crm.base_url') ?: 'https://crm.infoleena.com');
        $this->crm_api_login = (string) ($setting->crm_api_login ?: config('services.crm.login') ?: 'sandeep198558@gmail.com');
        $this->crm_auto_dial_followups = (bool) $setting->crm_auto_dial_followups;
        $this->cold_max_followups = (int) ($setting->cold_max_followups ?: 3);
        $this->warm_max_followups = (int) ($setting->warm_max_followups ?: 4);
        $this->hot_max_followups = (int) ($setting->hot_max_followups ?: 5);
        $this->showCrmConnect = ! $crm->isConfigured();

        $defaultAgentId = VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');

        $this->selectedAgentId = $defaultAgentId;
        $this->schedule_agent_id = $defaultAgentId;
        $this->schedule_due_at = now('Asia/Kolkata')->addHour()->format('Y-m-d\TH:i');
    }

    public function setFollowUpScope(string $scope): void
    {
        if (in_array($scope, ['today', 'overdue', 'upcoming', 'completed'], true)) {
            $this->followUpScope = $scope;
        }
    }

    public function quickRescheduleCrmFollowUp(
        int $followUpId,
        string $preset,
        int $crmClientId = 0,
        string $clientName = '',
        string $rawPhone = '',
        string $purpose = ''
    ): void {
        $now = now('Asia/Kolkata');
        $newDue = match ($preset) {
            '30m' => $now->copy()->addMinutes(30),
            '2h' => $now->copy()->addHours(2),
            'today_6pm' => $now->hour < 18 ? $now->copy()->setTime(18, 0) : $now->copy()->addDay()->setTime(18, 0),
            'tomorrow_11am' => $now->copy()->addDay()->setTime(11, 0),
            default => $now->copy()->addHour(),
        };

        app(InfoleenaCrmService::class)->rescheduleCallFollowUp(
            followUpId: $followUpId,
            newDueAt: $newDue,
            remarks: "Rescheduled from Calling Agent to {$newDue->format('d M Y, h:i A')} IST",
            crmClientId: $crmClientId ?: null,
            clientName: $clientName ?: null,
            rawPhone: $rawPhone ?: null,
            purpose: $purpose ?: 'Rescheduled CRM Follow-up Call',
            voiceAgentId: $this->selectedAgentId,
            initiatedBy: Auth::id()
        );

        $this->followUpScope = $newDue->isToday() ? 'today' : 'upcoming';
        session()->flash('msg', "Rescheduled '{$clientName}' to {$newDue->format('d M Y, h:i A')} IST in crm.infoleena.com & armed automatic AI call!");
    }

    public function markCrmFollowUpDone(int $followUpId): void
    {
        $ok = app(InfoleenaCrmService::class)->completeFollowUp($followUpId, [
            'log_communication' => true,
            'remarks' => 'Marked completed from CallingAgent Follow-Up Schedule.',
            'outcome' => 'completed',
        ]);

        if ($ok) {
            // Also cancel any pending armed auto-call tied to this follow-up since it's already done
            CallLog::query()
                ->where('crm_followup_id', $followUpId)
                ->whereIn('status', ['scheduled', 'queued'])
                ->update([
                    'status' => 'completed',
                    'outcome' => 'completed',
                    'should_hangup' => true,
                    'summary' => 'CRM follow-up marked completed.',
                    'ended_at' => now(),
                ]);

            session()->flash('msg', "Follow-up #{$followUpId} marked Completed on crm.infoleena.com!");
        } else {
            session()->flash('err', "Could not mark follow-up #{$followUpId} completed on crm.infoleena.com.");
        }
    }

    public function toggleAutoDialFollowUps(): void
    {
        $setting = AiSetting::current();
        $next = ! $setting->crm_auto_dial_followups;
        $setting->update([
            'crm_auto_dial_followups' => $next,
            'crm_followup_cursor_at' => $setting->crm_followup_cursor_at ?: now(),
        ]);
        $this->crm_auto_dial_followups = $next;
        session()->flash('msg', $next
            ? 'Automatic dialing for scheduled & rescheduled CRM calls is ENABLED.'
            : 'Automatic dialing for scheduled CRM calls is PAUSED.');
    }

    public function connectCrm(InfoleenaCrmService $crm): void
    {
        $this->validate([
            'crm_base_url' => ['required', 'url', 'max:255'],
            'crm_api_login' => ['required', 'string', 'max:255'],
            'crm_api_password' => ['required', 'string', 'max:255'],
        ]);

        try {
            $crm->authenticate($this->crm_api_login, $this->crm_api_password, $this->crm_base_url);
            $this->crm_api_password = '';
            $this->showCrmConnect = false;
            session()->flash('msg', "Connected live to {$this->crm_base_url} (zero local client duplication)!");
        } catch (\Throwable $e) {
            session()->flash('err', 'CRM connection error: '.$e->getMessage());
        }
    }

    public function refreshLiveCrm(InfoleenaCrmService $crm): void
    {
        $crm->flushShortCaches();
        if ($this->activeClientId) {
            $this->openInteractions($this->activeClientId);
        }
        session()->flash('msg', 'Refreshed live clients, interactions, and follow-up schedules from crm.infoleena.com.');
    }

    public function openCreate(): void
    {
        $this->reset([
            'editingCrmId',
            'name',
            'phone',
            'email',
            'company_name',
            'city',
            'status_id',
            'source_id',
            'notes',
        ]);
        $this->showForm = true;
    }

    public function edit(int $crmClientId, InfoleenaCrmService $crm): void
    {
        $client = $crm->getClient($crmClientId);
        if (! $client) {
            session()->flash('err', "Could not load Client #{$crmClientId} from crm.infoleena.com.");

            return;
        }

        $this->editingCrmId = $client['id'];
        $this->name = (string) $client['name'];
        $this->phone = (string) $client['phone'];
        $this->email = (string) ($client['email'] ?? '');
        $this->company_name = (string) ($client['company'] ?? '');
        $this->city = (string) ($client['city'] ?? '');
        $this->status_id = (string) ($client['status_id'] ?? '');
        $this->source_id = (string) ($client['source_id'] ?? '');
        $this->notes = (string) ($client['notes'] ?? '');
        $this->showForm = true;
    }

    public function save(InfoleenaCrmService $crm): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'min:10', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'status_id' => ['nullable', 'string', 'max:20'],
            'source_id' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        $remoteId = $crm->upsertClientInCrm([
            'name' => trim($validated['name']),
            'company' => trim((string) $validated['company_name']) ?: null,
            'mobile' => trim($validated['phone']),
            'email' => $validated['email'] ?: null,
            'city' => $validated['city'] ?: null,
            'status_id' => $validated['status_id'] ?: null,
            'source_id' => $validated['source_id'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ], $this->editingCrmId);

        if ($remoteId) {
            $this->showForm = false;
            session()->flash('msg', "Saved Client #{$remoteId} directly on crm.infoleena.com!");
        } else {
            session()->flash('err', 'Failed to save client on crm.infoleena.com.');
        }
    }

    public function deleteClient(int $crmClientId, InfoleenaCrmService $crm): void
    {
        if ($crm->deleteClientInCrm($crmClientId)) {
            if ($this->activeClientId === $crmClientId) {
                $this->closeInteractions();
            }
            session()->flash('msg', "Removed Client #{$crmClientId} on crm.infoleena.com.");
        }
    }

    /**
     * Open the live CRM Interaction History & Call Rescheduler Drawer for a specific crm.infoleena.com client.
     */
    public function openInteractions(int $crmClientId, ?int $followUpIdToReschedule = null, ?string $followUpPurpose = null): void
    {
        $crm = app(InfoleenaCrmService::class);
        $client = $crm->getClient($crmClientId);
        if (! $client) {
            session()->flash('err', "Unable to load Client #{$crmClientId} from crm.infoleena.com.");

            return;
        }

        $this->activeClientId = $crmClientId;
        $this->activeClient = $client;
        $this->clientCommunications = $crm->getClientCommunications($crmClientId);
        $this->clientFollowUps = $crm->getClientFollowUps($crmClientId);

        $this->reschedulingFollowUpId = $followUpIdToReschedule;
        $this->schedule_purpose = $followUpPurpose ?: ($followUpIdToReschedule ? 'Rescheduled CRM Follow-up Call' : 'AI Follow-up & Turf Onboarding Call');
        $this->schedule_due_at = now('Asia/Kolkata')->addHour()->format('Y-m-d\TH:i');
        $this->schedule_remarks = '';
    }

    public function closeInteractions(): void
    {
        $this->reset(['activeClientId', 'activeClient', 'clientCommunications', 'clientFollowUps', 'reschedulingFollowUpId']);
    }

    public function applyTimePreset(string $preset): void
    {
        $now = now('Asia/Kolkata');
        $target = match ($preset) {
            '5m' => $now->copy()->addMinutes(5),
            '15m' => $now->copy()->addMinutes(15),
            '1h' => $now->copy()->addHour(),
            '2h' => $now->copy()->addHours(2),
            'today_6pm' => $now->hour < 18 ? $now->copy()->setTime(18, 0) : $now->copy()->addDay()->setTime(18, 0),
            'tomorrow_11am' => $now->copy()->addDay()->setTime(11, 0),
            default => $now->copy()->addHour(),
        };

        $this->schedule_due_at = $target->format('Y-m-d\TH:i');
    }

    public function prepareRescheduleFollowUp(int $followUpId, string $purpose = ''): void
    {
        $this->reschedulingFollowUpId = $followUpId;
        if ($purpose !== '') {
            $this->schedule_purpose = $purpose;
        }
        $this->schedule_due_at = now('Asia/Kolkata')->addHour()->format('Y-m-d\TH:i');
    }

    /**
     * Save a new scheduled AI call OR reschedule an existing CRM follow-up on crm.infoleena.com
     * and arm CallingAgent to dial automatically at that exact IST timestamp!
     */
    public function saveScheduledOrRescheduledCall(InfoleenaCrmService $crm): void
    {
        if (! $this->activeClient) {
            return;
        }

        $this->validate([
            'schedule_due_at' => ['required', 'date'],
            'schedule_purpose' => ['required', 'string', 'max:255'],
            'schedule_remarks' => ['nullable', 'string', 'max:1500'],
        ]);

        $dueAt = Carbon::parse($this->schedule_due_at, 'Asia/Kolkata');
        $agentId = $this->schedule_agent_id ?: $this->selectedAgentId;

        if ($this->reschedulingFollowUpId) {
            $crm->rescheduleCallFollowUp(
                followUpId: $this->reschedulingFollowUpId,
                newDueAt: $dueAt,
                remarks: $this->schedule_remarks ?: "Rescheduled to {$dueAt->format('d M Y, h:i A')} IST",
                crmClientId: (int) $this->activeClient['id'],
                clientName: (string) $this->activeClient['name'],
                rawPhone: (string) $this->activeClient['phone'],
                purpose: $this->schedule_purpose,
                voiceAgentId: $agentId,
                initiatedBy: Auth::id()
            );
            $actionLabel = 'Rescheduled CRM follow-up & armed automatic AI call';
        } else {
            $crm->scheduleCallFollowUp(
                crmClientId: (int) $this->activeClient['id'],
                clientName: (string) $this->activeClient['name'],
                rawPhone: (string) $this->activeClient['phone'],
                dueAt: $dueAt,
                purpose: $this->schedule_purpose,
                voiceAgentId: $agentId,
                remarks: $this->schedule_remarks ?: null,
                initiatedBy: Auth::id(),
                language: $this->schedule_language ?: null
            );
            $actionLabel = 'Scheduled CRM follow-up & armed automatic AI call';
        }

        $this->reschedulingFollowUpId = null;
        $this->schedule_remarks = '';
        $this->openInteractions((int) $this->activeClient['id']);
        session()->flash('msg', "{$actionLabel} for {$this->activeClient['name']} at {$dueAt->format('d M Y, h:i A')} IST!");
    }

    /**
     * Log a manual CRM interaction (Call, WhatsApp, SMS, Meeting, Visit) directly onto crm.infoleena.com.
     */
    public function submitCrmInteraction(InfoleenaCrmService $crm): void
    {
        if (! $this->activeClientId) {
            return;
        }

        $this->validate([
            'interaction_channel' => ['required', 'in:call,whatsapp,sms,email,meeting,visit'],
            'interaction_direction' => ['required', 'in:outbound,inbound'],
            'interaction_outcome' => ['nullable', 'string', 'max:50'],
            'interaction_rating' => ['required', 'integer', 'min:0', 'max:9'],
            'interaction_summary' => ['required', 'string', 'min:3', 'max:3000'],
        ]);

        $res = $crm->logInteraction($this->activeClientId, [
            'channel' => $this->interaction_channel,
            'direction' => $this->interaction_direction,
            'outcome' => $this->interaction_outcome ?: 'connected',
            'response_rating' => $this->interaction_rating,
            'summary' => trim($this->interaction_summary),
        ]);

        if ($res) {
            $this->interaction_summary = '';
            $this->openInteractions($this->activeClientId);
            session()->flash('msg', 'Logged interaction directly to crm.infoleena.com and updated client score!');
        } else {
            session()->flash('err', 'Failed to log interaction on crm.infoleena.com.');
        }
    }

    /**
     * Immediately dial a live CRM client right now (optionally linked to a pending CRM follow-up).
     */
    public function callClientNow(int $crmClientId, ?int $crmFollowUpId = null): void
    {
        $crm = app(InfoleenaCrmService::class);
        $client = $crm->getClient($crmClientId);
        if (! $client || empty($client['phone'])) {
            session()->flash('err', "Client #{$crmClientId} does not have a valid 10-digit mobile number.");

            return;
        }

        $agentId = $this->selectedAgentId
            ?? VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->value('id')
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
        $agent = VoiceAgent::find($agentId);

        $cats = ! empty($client['categories']) ? implode(', ', $client['categories']) : null;
        $contextParts = array_filter([
            "crm.infoleena.com Client #{$client['id']}",
            'Client / Venue: '.($client['company'] ?: $client['name']),
            ! empty($client['city']) ? "City: {$client['city']}" : null,
            $cats ? "Categories: {$cats}" : null,
            "CRM Status: {$client['status_name']} | Source: {$client['source_name']}",
            "CRM Score: {$client['conversion_band']} (Rating {$client['interest_rating']}/9, Score {$client['conversion_score']}/9)",
            $client['notes'] ?: null,
        ]);

        $rememberedLang = IndianLanguages::recallForPhone((string) $client['phone']);

        CallLog::query()->create([
            'voice_agent_id' => $agentId,
            'crm_client_id' => $client['id'],
            'crm_followup_id' => $crmFollowUpId,
            'initiated_by' => Auth::id(),
            'direction' => 'outbound',
            'workflow_type' => $agent?->workflow_type ?? 'onboarding',
            'phone_number' => $client['phone'],
            'contact_name' => $client['name'],
            'language' => $rememberedLang ?: $agent?->language,
            'context_notes' => implode(' | ', $contextParts),
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function dialArmedCallNow(int $callId): void
    {
        $call = CallLog::findOrFail($callId);
        $call->update([
            'status' => 'queued',
            'scheduled_for' => now(),
        ]);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function quickShiftArmedCall(int $callId, int $addMinutes, InfoleenaCrmService $crm): void
    {
        $call = CallLog::findOrFail($callId);
        $base = ($call->scheduled_for && $call->scheduled_for->gt(now())) ? $call->scheduled_for : now();
        $newDue = $base->copy()->addMinutes($addMinutes);

        if ($call->crm_followup_id) {
            $crm->rescheduleCallFollowUp(
                followUpId: $call->crm_followup_id,
                newDueAt: $newDue,
                remarks: "Shifted by +{$addMinutes} mins from Calling Agent",
                crmClientId: $call->crm_client_id,
                clientName: $call->contact_name,
                rawPhone: $call->phone_number
            );
        } else {
            $call->update([
                'status' => 'scheduled',
                'scheduled_for' => $newDue,
            ]);
        }

        session()->flash('msg', "Rescheduled call for {$call->contact_name} to {$newDue->timezone('Asia/Kolkata')->format('d M, h:i A')} IST.");
    }

    public function cancelArmedCall(int $callId): void
    {
        CallLog::whereKey($callId)->update([
            'status' => 'completed',
            'outcome' => 'cancelled',
            'should_hangup' => true,
            'summary' => 'Scheduled callback cancelled by operator.',
            'ended_at' => now(),
        ]);
        session()->flash('msg', 'Cancelled scheduled auto-call.');
    }

    public function saveSegmentRetryPolicy(): void
    {
        $this->validate([
            'cold_max_followups' => ['required', 'integer', 'min:1', 'max:10'],
            'warm_max_followups' => ['required', 'integer', 'min:1', 'max:10'],
            'hot_max_followups' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        AiSetting::current()->update([
            'cold_max_followups' => $this->cold_max_followups,
            'warm_max_followups' => $this->warm_max_followups,
            'hot_max_followups' => $this->hot_max_followups,
        ]);

        session()->flash('msg', "Saved segment follow-up limits (Cold: {$this->cold_max_followups}, Warm: {$this->warm_max_followups}, Hot: {$this->hot_max_followups} attempts → Auto-Churned).");
    }

    public function sendImageUpdateWhatsApp(int $crmClientId, InfoleenaCrmService $crm, TurfPlatformService $turfPlatform): void
    {
        $client = $crm->getClient($crmClientId);
        if (! $client) {
            return;
        }

        $res = $turfPlatform->sendWhatsAppImageUpdatePrompt(
            rawPhone: (string) ($client['whatsapp_number'] ?: $client['phone']),
            ownerName: (string) $client['name'],
            turfName: (string) ($client['company'] ?: $client['name']),
            crmClientId: $crmClientId
        );

        session()->flash(! empty($res['ok']) ? 'msg' : 'err', $res['message']);
    }

    public function sendListedConfirmationWhatsApp(int $crmClientId, InfoleenaCrmService $crm, TurfPlatformService $turfPlatform): void
    {
        $client = $crm->getClient($crmClientId);
        if (! $client) {
            return;
        }

        $turfPlatform->sendTurfListedConfirmation(
            rawPhone: (string) ($client['whatsapp_number'] ?: $client['phone']),
            ownerName: (string) $client['name'],
            turfName: (string) ($client['company'] ?: $client['name']),
            crmClientId: $crmClientId
        );

        session()->flash('msg', "Sent Turf Listed WhatsApp confirmation to {$client['name']} & marked Converted in crm.infoleena.com!");
    }

    public function sendWhatsAppBot(int $crmClientId, InfoleenaCrmService $crm, TurfPlatformService $turfPlatform): void
    {
        $client = $crm->getClient($crmClientId);
        if (! $client) {
            return;
        }

        $res = $turfPlatform->sendDirectWhatsAppInvite(
            rawPhone: (string) ($client['whatsapp_number'] ?: $client['phone']),
            ownerName: (string) $client['name']
        );

        if (! empty($res['ok'])) {
            $crm->logInteraction($crmClientId, [
                'channel' => 'whatsapp',
                'direction' => 'outbound',
                'outcome' => 'message_sent',
                'summary' => 'Triggered WhatsApp Turf Onboarding Bot from CallingAgent.',
            ]);
            session()->flash('msg', "WhatsApp Turf Bot sent to {$client['name']} ({$client['phone']}) & logged in CRM!");
        } else {
            session()->flash('err', "WhatsApp invite notice ({$client['phone']}): {$res['message']}");
        }
    }

    public function render(InfoleenaCrmService $crm)
    {
        $setting = AiSetting::current();
        $configured = $crm->isConfigured();

        $liveResult = $configured
            ? $crm->fetchClients([
                'per_page' => 100,
                'search' => $this->search,
                'conversion_band' => $this->bandFilter ? strtolower($this->bandFilter) : '',
                'status_id' => $this->statusIdFilter,
                'source_id' => $this->sourceIdFilter,
            ])
            : ['total' => 0, 'items' => [], 'error' => null];

        $masters = $configured ? $crm->getMasters() : ['statuses' => [], 'sources' => [], 'categories' => []];
        $followUpOverview = $configured
            ? $crm->fetchFollowUpsWithCounts($this->followUpScope, $this->followUpChannel ?: null)
            : ['scope' => $this->followUpScope, 'items' => [], 'counts' => ['today' => 0, 'overdue' => 0, 'upcoming' => 0, 'completed' => 0]];

        // Auto-select 'overdue' on initial load ONLY if today has 0 items and overdue has items? No — keep 'today' default and show counts clearly on all 4 tabs!
        $armedCalls = CallLog::with('agent')
            ->where('direction', 'outbound')
            ->where('status', 'scheduled')
            ->where('should_hangup', false)
            ->orderBy('scheduled_for')
            ->get();

        $items = collect($liveResult['items'] ?? []);
        $fuCounts = $followUpOverview['counts'];

        return view('livewire.crm-clients-manager', [
            'clients' => $items,
            'totalCrmClients' => $liveResult['total'] ?? $items->count(),
            'crmError' => $liveResult['error'] ?? null,
            'setting' => $setting,
            'crmConfigured' => $configured,
            'crmStatuses' => $masters['statuses'],
            'crmSources' => $masters['sources'],
            'followUpItems' => $followUpOverview['items'],
            'followUpCounts' => $fuCounts,
            'armedCalls' => $armedCalls,
            'agents' => VoiceAgent::query()->where('is_active', true)->get(),
            'languageOptions' => IndianLanguages::options(),
            'kpis' => [
                'total' => $liveResult['total'] ?? $items->count(),
                'today_followups' => $fuCounts['today'] ?? 0,
                'overdue_followups' => $fuCounts['overdue'] ?? 0,
                'upcoming_followups' => $fuCounts['upcoming'] ?? 0,
                'completed_followups' => $fuCounts['completed'] ?? 0,
                'armed_callbacks' => $armedCalls->count(),
            ],
        ]);
    }
}
