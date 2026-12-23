<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\AiTask;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\CrmClient;
use App\Models\Lead;
use App\Models\VoiceAgent;
use Illuminate\Support\Facades\Http;

class AiTaskPlannerService
{
    protected array $fallbackModels = [
        'gemini-3.1-flash-lite',
        'gemini-3.5-flash-lite',
        'gemini-flash-lite-latest',
        'gemini-3.8-flash',
    ];

    /**
     * Analyze a natural-language user task, identify target recipients, select the best Voice Agent,
     * and construct a complete AI calling execution plan.
     */
    public function createPlan(
        string $taskPrompt,
        array $selectedContactIds = [],
        string $extraTargetsCsv = '',
        ?int $userId = null,
        array $selectedGoogleAccountIds = [],
        array $selectedLeadIds = [],
        array $selectedClientIds = []
    ): AiTask {
        $contacts = Contact::with('googleAccount')->orderBy('name')->limit(300)->get();
        $leads = Lead::query()->orderBy('name')->limit(200)->get();
        $clients = CrmClient::query()->orderBy('company_name')->limit(200)->get();
        $agents = VoiceAgent::query()->where('is_active', true)->get();

        // Pre-resolve explicitly selected Google Accounts, Leads, CRM Clients, individual contacts, and pasted CSV lines
        $explicitTargets = [];
        if (! empty($selectedGoogleAccountIds)) {
            foreach ($contacts->whereIn('google_account_id', $selectedGoogleAccountIds) as $c) {
                $key = $this->cleanPhoneKey($c->phone);
                if (strlen($key) === 10) {
                    $explicitTargets['p_'.$key] = [
                        'contact_id' => $c->id,
                        'name' => $c->name,
                        'phone' => $c->phone,
                        'language' => $c->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                        'context' => $c->context_notes ?: ($c->company ?: ''),
                    ];
                }
            }
        }

        if (! empty($selectedLeadIds)) {
            foreach ($leads->whereIn('id', $selectedLeadIds) as $ld) {
                $key = $this->cleanPhoneKey($ld->phone);
                if (strlen($key) === 10) {
                    $explicitTargets['p_'.$key] = [
                        'contact_id' => $ld->contact_id,
                        'lead_id' => $ld->id,
                        'name' => $ld->name,
                        'phone' => $ld->phone,
                        'language' => $ld->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                        'context' => trim(($ld->business_name ? "Lead Turf: {$ld->business_name}. " : '').($ld->notes ?? '')),
                    ];
                }
            }
        }

        if (! empty($selectedClientIds)) {
            foreach ($clients->whereIn('id', $selectedClientIds) as $cl) {
                $key = $this->cleanPhoneKey($cl->phone);
                if (strlen($key) === 10) {
                    $explicitTargets['p_'.$key] = [
                        'contact_id' => $cl->contact_id,
                        'lead_id' => $cl->lead_id,
                        'crm_client_id' => $cl->id,
                        'name' => $cl->name,
                        'phone' => $cl->phone,
                        'language' => $cl->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                        'context' => trim("CRM Client: {$cl->company_name} ({$cl->plan_tier}). ".($cl->notes ?? '')),
                    ];
                }
            }
        }

        if (! empty($selectedContactIds)) {
            foreach ($contacts->whereIn('id', $selectedContactIds) as $c) {
                $explicitTargets['p_'.$this->cleanPhoneKey($c->phone)] = [
                    'contact_id' => $c->id,
                    'name' => $c->name,
                    'phone' => $c->phone,
                    'language' => $c->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                    'context' => $c->context_notes ?: ($c->company ?: ''),
                ];
            }
        }

        foreach (preg_split('/\r\n|\r|\n/', trim($extraTargetsCsv)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', str_getcsv($line));
            if (count($parts) === 1 && preg_match('/\d{10,}/', preg_replace('/\D+/', '', $parts[0]))) {
                $ph = $parts[0];
                $nm = 'Recipient';
                $ctx = '';
            } else {
                $nm = $parts[0] ?? 'Recipient';
                $ph = $parts[1] ?? '';
                $ctx = $parts[2] ?? '';
            }
            $key = $this->cleanPhoneKey($ph);
            if (strlen($key) === 10) {
                $matched = $contacts->first(fn ($c) => $this->cleanPhoneKey($c->phone) === $key);
                $explicitTargets['p_'.$key] = [
                    'contact_id' => $matched?->id,
                    'name' => $nm !== 'Recipient' ? $nm : ($matched?->name ?: 'Recipient'),
                    'phone' => $ph,
                    'language' => $matched?->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                    'context' => $ctx !== '' ? $ctx : ($matched?->context_notes ?: ''),
                ];
            }
        }

        // Also extract any 10-digit Indian mobile numbers written directly inside the task prompt
        if (preg_match_all('/(?:\+?91[\s\-]?)?([6-9]\d{9})\b/', $taskPrompt, $matches)) {
            foreach ($matches[1] as $tenDigit) {
                if (! isset($explicitTargets['p_'.$tenDigit])) {
                    $matched = $contacts->first(fn ($c) => $this->cleanPhoneKey($c->phone) === $tenDigit);
                    $explicitTargets['p_'.$tenDigit] = [
                        'contact_id' => $matched?->id,
                        'name' => $matched?->name ?: 'Contact',
                        'phone' => $matched?->phone ?: $tenDigit,
                        'language' => $matched?->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                        'context' => $matched?->context_notes ?: '',
                    ];
                }
            }
        }

        $contactsDirectoryForAi = collect()
            ->concat($contacts->take(80)->map(fn ($c) => [
                'record_type' => 'contact',
                'id' => $c->id,
                'name' => $c->name,
                'phone' => $c->phone,
                'company' => $c->company,
                'google_account' => $c->googleAccount?->displayLabel(),
                'tags' => $c->tags,
                'notes' => $c->context_notes,
            ]))
            ->concat($leads->take(60)->map(fn ($ld) => [
                'record_type' => 'lead',
                'id' => $ld->id,
                'name' => $ld->name,
                'phone' => $ld->phone,
                'company' => $ld->business_name,
                'city' => $ld->city,
                'stage' => $ld->stage,
                'notes' => $ld->notes,
            ]))
            ->concat($clients->take(60)->map(fn ($cl) => [
                'record_type' => 'crm_client',
                'id' => $cl->id,
                'name' => $cl->name,
                'phone' => $cl->phone,
                'company' => $cl->company_name,
                'city' => $cl->city,
                'plan_tier' => $cl->plan_tier,
                'account_status' => $cl->account_status,
                'notes' => $cl->notes,
            ]))
            ->values()
            ->all();

        $agentsForAi = $agents->map(fn ($a) => [
            'id' => $a->id,
            'name' => $a->name,
            'workflow_type' => $a->workflow_type,
        ])->values()->all();

        $aiPlan = $this->askGeminiForPlan($taskPrompt, $explicitTargets, $contactsDirectoryForAi, $agentsForAi);

        $workflow = in_array($aiPlan['workflow_type'] ?? '', ['onboarding', 'marketing', 'resolution', 'general'], true)
            ? $aiPlan['workflow_type']
            : $this->guessWorkflowType($taskPrompt);

        $chosenAgent = $agents->firstWhere('id', (int) ($aiPlan['voice_agent_id'] ?? 0))
            ?? $agents->firstWhere('workflow_type', $workflow)
            ?? $agents->firstWhere('is_default', true)
            ?? $agents->first();

        // Merge explicit targets + AI-selected targets from CRM directory
        $finalTargets = array_values($explicitTargets);
        $seenPhones = array_keys($explicitTargets);

        foreach (($aiPlan['targets'] ?? []) as $t) {
            $ph = trim((string) ($t['phone'] ?? ''));
            $key = $this->cleanPhoneKey($ph);
            if (strlen($key) !== 10 || in_array('p_'.$key, $seenPhones, true)) {
                continue;
            }
            $matched = $contacts->first(fn ($c) => $this->cleanPhoneKey($c->phone) === $key);
            $finalTargets[] = [
                'contact_id' => $matched?->id,
                'name' => trim((string) ($t['name'] ?? '')) ?: ($matched?->name ?: 'Contact'),
                'phone' => $matched?->phone ?: $ph,
                'language' => trim((string) ($t['language'] ?? '')) ?: ($matched?->preferred_language ?: 'Auto-Detect (All Indian Languages)'),
                'context' => trim((string) ($t['context'] ?? '')) ?: ($matched?->context_notes ?: ''),
            ];
            $seenPhones[] = 'p_'.$key;
        }

        // If user wrote "call all contacts / leads" and no explicit phone was matched yet, fallback to all non-DNC contacts
        if (empty($finalTargets) && $contacts->isNotEmpty()) {
            foreach ($contacts->where('status', '!=', 'do_not_call')->take(20) as $c) {
                $key = $this->cleanPhoneKey($c->phone);
                if (strlen($key) === 10 && ! in_array('p_'.$key, $seenPhones, true)) {
                    $finalTargets[] = [
                        'contact_id' => $c->id,
                        'name' => $c->name,
                        'phone' => $c->phone,
                        'language' => $c->preferred_language ?: 'Auto-Detect (All Indian Languages)',
                        'context' => $c->context_notes ?: '',
                    ];
                    $seenPhones[] = 'p_'.$key;
                }
            }
        }

        $title = trim((string) ($aiPlan['title'] ?? '')) ?: mb_strimwidth($taskPrompt, 0, 72, '…');
        $customGreeting = trim((string) ($aiPlan['custom_greeting'] ?? ''))
            ?: ($chosenAgent?->greeting_message ?? 'Namaste {name}! Main turf.infoleena.com AI desk se baat kar raha hoon.');
        $customSystemPrompt = trim((string) ($aiPlan['custom_system_prompt'] ?? ''))
            ?: (($chosenAgent?->system_prompt ?? '')."\n\nSPECIFIC MISSION TASK:\n{$taskPrompt}");

        $planSteps = is_array($aiPlan['steps'] ?? null) && ! empty($aiPlan['steps'])
            ? array_values($aiPlan['steps'])
            : [
                'Identify target recipients and load live turf.infoleena.com context for each phone number.',
                'Dial each recipient sequentially over 4G VoLTE and greet warmly (auto-matching all 25 Indian languages).',
                'Execute the mission conversation, collect required answers, and trigger WhatsApp/CRM actions.',
                'Compile transcripts, outcomes, and extracted data into an Executive Handover Report.',
            ];

        return AiTask::query()->create([
            'created_by' => $userId,
            'voice_agent_id' => $chosenAgent?->id,
            'title' => $title,
            'task_prompt' => $taskPrompt,
            'workflow_type' => $workflow,
            'status' => 'planned',
            'custom_greeting' => $customGreeting,
            'custom_system_prompt' => $customSystemPrompt,
            'plan_json' => [
                'strategy_summary' => $aiPlan['strategy_summary'] ?? 'Autonomous voice calling plan tailored to your task objective.',
                'steps' => $planSteps,
                'questions_to_ask' => $aiPlan['questions_to_ask'] ?? [],
                'success_criteria' => $aiPlan['success_criteria'] ?? 'Complete calls, capture answers accurately, and deliver structured report.',
                'targets' => $finalTargets,
            ],
            'total_calls' => count($finalTargets),
            'completed_calls' => 0,
            'successful_calls' => 0,
        ]);
    }

    /**
     * Queue all planned calls in a task so the EC200U-CN 4G USB Worker executes them immediately.
     */
    public function executeTask(AiTask $task): AiTask
    {
        if ($task->callLogs()->count() > 0) {
            return $task;
        }

        $targets = data_get($task->plan_json, 'targets', []);
        if (empty($targets)) {
            throw new \RuntimeException('No valid 10-digit phone numbers were found in the plan. Add at least one contact or phone number.');
        }

        foreach ($targets as $target) {
            $tKey = $this->cleanPhoneKey((string) ($target['phone'] ?? ''));
            $leadId = $target['lead_id'] ?? (strlen($tKey) === 10 ? Lead::query()->where('phone', 'like', "%{$tKey}")->value('id') : null);
            $clientId = $target['crm_client_id'] ?? (strlen($tKey) === 10 ? CrmClient::query()->where('phone', 'like', "%{$tKey}")->value('id') : null);

            CallLog::query()->create([
                'ai_task_id' => $task->id,
                'voice_agent_id' => $task->voice_agent_id,
                'contact_id' => $target['contact_id'] ?? null,
                'lead_id' => $leadId,
                'crm_client_id' => $clientId,
                'initiated_by' => $task->created_by,
                'direction' => 'outbound',
                'workflow_type' => $task->workflow_type,
                'phone_number' => $target['phone'],
                'contact_name' => $target['name'] ?? null,
                'language' => $target['language'] ?? 'Auto-Detect (All Indian Languages)',
                'context_notes' => trim("MISSION OBJECTIVE: {$task->title}\n".($target['context'] ?? '')),
                'status' => 'queued',
                'outcome' => 'ongoing',
            ]);
        }

        $task->update([
            'status' => 'executing',
            'total_calls' => count($targets),
            'started_at' => now(),
        ]);

        return $task->fresh(['callLogs', 'agent']);
    }

    /**
     * Sync call counters and automatically synthesize the Executive Handover Report when all calls finish.
     */
    public function syncProgressAndMaybeGenerateReport(AiTask $task): void
    {
        $calls = $task->callLogs()->get();
        $total = $calls->count();
        if ($total === 0) {
            return;
        }

        $terminalStatuses = ['completed', 'no_answer', 'failed'];
        $finished = $calls->filter(fn (CallLog $c) => in_array($c->status, $terminalStatuses, true))->count();
        $answered = $calls->filter(fn (CallLog $c) => $c->answered_at !== null || $c->status === 'completed' && $c->outcome !== 'cancelled' && $c->outcome !== 'unanswered')->count();

        $task->update([
            'total_calls' => $total,
            'completed_calls' => $finished,
            'successful_calls' => $answered,
        ]);

        if ($finished >= $total && $task->status !== 'completed') {
            $report = $this->generateHandoverReport($task->fresh(['callLogs.messages', 'agent']));
            $task->update([
                'status' => 'completed',
                'report_json' => $report,
                'completed_at' => now(),
            ]);
        }
    }

    /**
     * Synthesize a comprehensive Executive Handover Report across all calls in the task.
     */
    public function generateHandoverReport(AiTask $task): array
    {
        $task->loadMissing(['callLogs.messages', 'agent']);
        $calls = $task->callLogs;

        $totalCalls = $calls->count();
        $answeredCalls = $calls->filter(fn (CallLog $c) => $c->answered_at !== null)->count();
        $interestedCount = $calls->where('outcome', 'interested')->count();
        $totalDuration = (int) $calls->sum('duration_seconds');
        $waSentCount = $calls->where('whatsapp_invite_sent', true)->count();
        $escalationsCount = $calls->where('escalation_required', true)->count();

        $callDossiers = $calls->map(function (CallLog $c) {
            $transcript = $c->messages
                ->map(fn ($m) => strtoupper($m->role).': '.$m->content)
                ->implode(' | ');

            return [
                'call_id' => $c->id,
                'recipient' => $c->contact_name ?: 'Recipient',
                'phone' => $c->phone_number,
                'status' => $c->status,
                'outcome' => $c->outcome,
                'language_spoken' => $c->language ?: 'Auto',
                'duration_seconds' => $c->duration_seconds,
                'summary' => $c->summary,
                'extracted_data' => $c->extracted_data ?: [],
                'whatsapp_invite_sent' => $c->whatsapp_invite_sent,
                'escalation_required' => $c->escalation_required,
                'transcript' => mb_strimwidth($transcript, 0, 1800, '…'),
            ];
        })->values()->all();

        $aiSynthesis = $this->askGeminiForReport($task, $callDossiers);

        $recipientRows = [];
        $aiRecipientNotes = collect($aiSynthesis['recipient_ takeaways'] ?? $aiSynthesis['recipient_takeaways'] ?? [])
            ->keyBy('phone');

        foreach ($callDossiers as $d) {
            $aiNote = $aiRecipientNotes->get($d['phone']);
            $recipientRows[] = [
                'call_id' => $d['call_id'],
                'recipient' => $d['recipient'],
                'phone' => $d['phone'],
                'status' => $d['status'],
                'outcome' => $d['outcome'],
                'language' => $d['language_spoken'],
                'duration_seconds' => $d['duration_seconds'],
                'key_findings' => $aiNote['key_findings'] ?? ($d['summary'] ?: $this->formatExtractedInline($d['extracted_data'])),
                'extracted_data' => $d['extracted_data'],
                'whatsapp_sent' => $d['whatsapp_invite_sent'],
                'escalation_required' => $d['escalation_required'],
            ];
        }

        return [
            'generated_at' => now()->timezone('Asia/Kolkata')->format('d M Y, h:i A').' IST',
            'metrics' => [
                'total_calls' => $totalCalls,
                'answered_calls' => $answeredCalls,
                'unanswered_calls' => max(0, $totalCalls - $answeredCalls),
                'interested_or_positive' => $interestedCount,
                'total_talk_seconds' => $totalDuration,
                'whatsapp_invites_sent' => $waSentCount,
                'escalations_flagged' => $escalationsCount,
            ],
            'executive_summary' => $aiSynthesis['executive_summary']
                ?? "Completed {$totalCalls} planned call(s) ({$answeredCalls} connected, {$totalDuration}s total talk time) for task: {$task->title}.",
            'key_highlights' => is_array($aiSynthesis['key_highlights'] ?? null) && ! empty($aiSynthesis['key_highlights'])
                ? $aiSynthesis['key_highlights']
                : [
                    "Executed {$totalCalls} outbound call(s) using {$task->agent?->name}.",
                    "{$answeredCalls} recipient(s) answered; {$waSentCount} WhatsApp invite(s) dispatched.",
                ],
            'recommended_next_actions' => is_array($aiSynthesis['recommended_next_actions'] ?? null) && ! empty($aiSynthesis['recommended_next_actions'])
                ? $aiSynthesis['recommended_next_actions']
                : ['Review call transcripts and follow up with unanswered or callback-requested leads.'],
            'recipient_reports' => $recipientRows,
        ];
    }

    protected function askGeminiForPlan(string $taskPrompt, array $explicitTargets, array $crmContacts, array $agents): array
    {
        $apiKey = AiSetting::current()->resolvedGeminiKey();
        if ($apiKey === '') {
            return [];
        }

        $explicitJson = json_encode(array_values($explicitTargets), JSON_UNESCAPED_UNICODE);
        $crmJson = json_encode($crmContacts, JSON_UNESCAPED_UNICODE);
        $agentsJson = json_encode($agents, JSON_UNESCAPED_UNICODE);

        $prompt = <<<PROMPT
You are an Autonomous AI Calling Mission Planner for turf.infoleena.com (operated by LEENA IT SOLUTIONS).
The operator gave you this task:
"""
{$taskPrompt}
"""

Explicitly selected/extracted targets so far:
{$explicitJson}

Available CRM Contacts directory (pick matching contacts from here ONLY if the user's task asks to call specific named people, tags, companies, or "all contacts/leads" and they aren't already in explicit targets):
{$crmJson}

Available Voice Agents:
{$agentsJson}

Design a concrete, ready-to-execute phone calling plan and return STRICT JSON with these exact keys:
- "title": Short 4-9 word mission title.
- "workflow_type": One of "onboarding", "marketing", "resolution", or "general".
- "voice_agent_id": Integer ID of the best matching Voice Agent from Available Voice Agents.
- "strategy_summary": 1-2 sentences explaining how the AI will execute this task on the phone.
- "steps": Array of 4 concise step strings showing the execution plan.
- "questions_to_ask": Array of 2-4 specific questions/points the AI must cover on each call.
- "success_criteria": 1 sentence defining what counts as a successful call for this task.
- "custom_greeting": Natural spoken phone greeting (use {name} placeholder for recipient name; keep to 1-2 short sentences; invite them to reply in any Indian language).
- "custom_system_prompt": Complete instructions for the live voice AI during the call so it fulfills the operator's exact task, asks one short question at a time, speaks all 25 Indian languages fluently matching the caller, and extracts structured answers.
- "targets": Array of target objects [{"name": "...", "phone": "...", "language": "Auto-Detect (All Indian Languages)", "context": "..."}] combining explicit targets plus any matching CRM contacts requested by the prompt.
PROMPT;

        foreach ($this->fallbackModels as $model) {
            try {
                $resp = Http::timeout(14)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.3,
                        ],
                    ]
                );
                if ($resp->successful()) {
                    $raw = data_get($resp->json(), 'candidates.0.content.parts.0.text', '{}');
                    $decoded = json_decode((string) $raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    protected function askGeminiForReport(AiTask $task, array $callDossiers): array
    {
        $apiKey = AiSetting::current()->resolvedGeminiKey();
        if ($apiKey === '') {
            return [];
        }

        $dossiersJson = json_encode($callDossiers, JSON_UNESCAPED_UNICODE);
        $prompt = <<<PROMPT
You are an Executive AI Operations Analyst handing over the final report for an autonomous phone calling mission on turf.infoleena.com.

Operator's Original Task:
"{$task->task_prompt}"

Completed Call Dossiers (statuses, transcripts, extracted data):
{$dossiersJson}

Produce an accurate, insightful handover report strictly in JSON with these exact keys:
- "executive_summary": 2-3 sentence executive summary answering the operator's original task with concrete outcomes.
- "key_highlights": Array of 3-5 crisp bullet strings highlighting major findings, answers gathered, conversions, or issues spotted.
- "recommended_next_actions": Array of 2-4 actionable next steps for the operator (naming specific recipients where relevant).
- "recipient_takeaways": Array of objects [{"phone": "...", "key_findings": "1-2 sentence crisp takeaway of what this person said or what happened"}].
PROMPT;

        foreach ($this->fallbackModels as $model) {
            try {
                $resp = Http::timeout(14)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.3,
                        ],
                    ]
                );
                if ($resp->successful()) {
                    $raw = data_get($resp->json(), 'candidates.0.content.parts.0.text', '{}');
                    $decoded = json_decode((string) $raw, true);
                    if (is_array($decoded)) {
                        return $decoded;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return [];
    }

    protected function cleanPhoneKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    protected function guessWorkflowType(string $prompt): string
    {
        $p = strtolower($prompt);
        if (str_contains($p, 'onboard') || str_contains($p, 'setup') || str_contains($p, 'register turf')) {
            return 'onboarding';
        }
        if (str_contains($p, 'resolv') || str_contains($p, 'issue') || str_contains($p, 'refund') || str_contains($p, 'support') || str_contains($p, 'payout')) {
            return 'resolution';
        }
        if (str_contains($p, 'market') || str_contains($p, 'pitch') || str_contains($p, 'trial') || str_contains($p, 'offer') || str_contains($p, 'lead')) {
            return 'marketing';
        }

        return 'general';
    }

    protected function formatExtractedInline(array $extracted): string
    {
        if (empty($extracted)) {
            return 'No structured fields captured.';
        }

        return collect($extracted)
            ->filter(fn ($v) => $v !== null && $v !== '' && $v !== false)
            ->map(fn ($v, $k) => str_replace('_', ' ', ucfirst((string) $k)).': '.(is_bool($v) ? 'Yes' : $v))
            ->implode(' • ');
    }
}
