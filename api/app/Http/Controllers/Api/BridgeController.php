<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\CrmClient;
use App\Models\Lead;
use App\Models\VoiceAgent;
use App\Services\AiTaskPlannerService;
use App\Services\TurfPlatformService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BridgeController extends Controller
{
    protected function authorizeBridge(Request $request): AiSetting
    {
        $setting = AiSetting::current();
        $provided = trim((string) ($request->header('X-Bridge-Token') ?: $request->bearerToken() ?: ''));

        if ($provided === '' || ! hash_equals($setting->bridge_token, $provided)) {
            abort(401, 'Invalid bridge token.');
        }

        return $setting;
    }

    public function heartbeat(Request $request, TurfPlatformService $turfPlatform): JsonResponse
    {
        $setting = $this->authorizeBridge($request);

        $setting->update([
            'modem_connected' => (bool) $request->boolean('modem_connected'),
            'modem_device_name' => $request->input('device_name'),
            'modem_firmware' => $request->input('firmware'),
            'modem_sim_number' => $request->input('sim_number'),
            'modem_carrier' => $request->input('carrier'),
            'modem_network_type' => $request->input('network_type'),
            'modem_band' => $request->input('band'),
            'modem_operator_code' => $request->input('operator_code'),
            'modem_registration' => $request->input('registration'),
            'modem_signal_csq' => (int) $request->input('signal_csq', 0),
            'modem_rsrp' => $request->input('rsrp') !== null ? (int) $request->input('rsrp') : null,
            'modem_rsrq' => $request->input('rsrq') !== null ? (int) $request->input('rsrq') : null,
            'modem_sinr' => $request->input('sinr') !== null ? (int) $request->input('sinr') : null,
            'modem_volte_ready' => (bool) $request->boolean('volte_ready'),
            'last_heartbeat_at' => now(),
        ]);

        $nextCallPayload = null;
        if (! $request->input('active_call_id') && $setting->modem_connected) {
            $queuedCall = CallLog::with(['agent', 'contact', 'aiTask'])
                ->where('direction', 'outbound')
                ->where('status', 'queued')
                ->where('should_hangup', false)
                ->orderBy('id')
                ->first();

            if ($queuedCall) {
                $agent = $queuedCall->agent
                    ?? $setting->defaultAgent
                    ?? VoiceAgent::query()->where('is_active', true)->first();

                $queuedCall->update([
                    'status' => 'dialing',
                    'voice_agent_id' => $agent?->id,
                    'workflow_type' => $queuedCall->workflow_type ?: ($agent?->workflow_type ?? 'general'),
                    'started_at' => now(),
                ]);

                $liveBriefing = $turfPlatform->buildLiveCallerBriefing($queuedCall->phone_number);
                $nextCallPayload = $this->formatCallSpec($queuedCall, $agent, $liveBriefing);
            }
        }

        return response()->json([
            'ok' => true,
            'settings' => [
                'gemini_api_key' => $setting->resolvedGeminiKey(),
                'gemini_model' => $setting->gemini_model,
                'tts_engine' => $setting->tts_engine,
                'tts_voice' => $setting->tts_voice,
                'auto_answer_inbound' => $setting->auto_answer_inbound,
                'listen_seconds' => $setting->listen_seconds,
                'max_turns' => $setting->max_turns,
            ],
            'next_outbound_call' => $nextCallPayload,
        ]);
    }

    public function registerInbound(Request $request, TurfPlatformService $turfPlatform): JsonResponse
    {
        $setting = $this->authorizeBridge($request);
        $rawPhone = trim((string) $request->input('phone_number', 'Unknown'));
        $digits = preg_replace('/\D+/', '', $rawPhone);
        $shortDigits = strlen($digits) > 10 ? substr($digits, -10) : $digits;

        $contact = $shortDigits !== ''
            ? Contact::query()->where('phone', 'like', "%{$shortDigits}")->first()
            : null;

        // Route inbound calls directly to Inbound Resolution Desk agent!
        $agent = $setting->inboundAgent
            ?? VoiceAgent::query()->where('workflow_type', 'resolution')->where('is_active', true)->first()
            ?? $setting->defaultAgent
            ?? VoiceAgent::query()->where('is_active', true)->first();

        $call = CallLog::query()->create([
            'voice_agent_id' => $agent?->id,
            'contact_id' => $contact?->id,
            'direction' => 'inbound',
            'workflow_type' => $agent?->workflow_type ?? 'resolution',
            'phone_number' => $rawPhone,
            'contact_name' => $contact?->name,
            'language' => $contact?->preferred_language ?: $agent?->language,
            'context_notes' => $contact?->context_notes,
            'status' => 'in_progress',
            'outcome' => 'ongoing',
            'started_at' => now(),
            'answered_at' => now(),
        ]);

        if ($contact) {
            $contact->update(['last_called_at' => now()]);
        }

        $liveBriefing = $turfPlatform->buildLiveCallerBriefing($rawPhone);

        return response()->json([
            'ok' => true,
            'call' => $this->formatCallSpec($call, $agent, $liveBriefing),
        ]);
    }

    public function callEvent(Request $request, CallLog $callLog, TurfPlatformService $turfPlatform): JsonResponse
    {
        $setting = $this->authorizeBridge($request);

        $updates = [];
        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            $updates['status'] = $status;
            if (in_array($status, ['completed', 'no_answer', 'failed'], true)) {
                $updates['ended_at'] = now();
            }
        }

        if ($request->boolean('answered') && ! $callLog->answered_at) {
            $updates['answered_at'] = now();
        }

        if ($request->has('duration_seconds')) {
            $updates['duration_seconds'] = (int) $request->input('duration_seconds');
        }

        if ($request->filled('outcome')) {
            $updates['outcome'] = (string) $request->input('outcome');
        }

        if ($request->filled('summary')) {
            $updates['summary'] = (string) $request->input('summary');
        }

        if (is_array($incomingExtracted = $request->input('extracted_data')) && ! empty($incomingExtracted)) {
            $existing = is_array($callLog->extracted_data) ? $callLog->extracted_data : [];
            $merged = array_merge($existing, array_filter($incomingExtracted, fn ($v) => $v !== null && $v !== ''));
            $updates['extracted_data'] = $merged;

            if (! empty($merged['needs_escalation'])) {
                $updates['escalation_required'] = true;
            }
            if (! empty($merged['owner_name']) && empty($callLog->contact_name)) {
                $updates['contact_name'] = (string) $merged['owner_name'];
            }
        }

        if (! empty($updates)) {
            $callLog->update($updates);
        }

        if (is_array($turn = $request->input('turn')) && ! empty($turn['content'])) {
            $callLog->messages()->create([
                'role' => $turn['role'] ?? 'agent',
                'content' => (string) $turn['content'],
                'latency_ms' => (int) ($turn['latency_ms'] ?? 0),
            ]);
        }

        if ($request->filled('detected_language')) {
            $callLog->update(['language' => (string) $request->input('detected_language')]);
        }

        $callLog->refresh();

        if ($callLog->contact && in_array($callLog->outcome, ['interested', 'completed'], true)) {
            $callLog->contact->update([
                'status' => $callLog->outcome === 'interested' ? 'interested' : 'contacted',
                'last_called_at' => now(),
            ]);
        }

        // Sync call outcome into Leads Pipeline and CRM Clients automatically
        if ($callLog->status === 'completed' && $callLog->answered_at) {
            $extracted = is_array($callLog->extracted_data) ? $callLog->extracted_data : [];

            if ($callLog->workflow_type === 'marketing' || $callLog->lead_id) {
                $stage = match ($callLog->outcome) {
                    'interested' => 'interested',
                    'callback_requested' => 'callback_scheduled',
                    'not_interested' => 'lost',
                    default => 'attempted',
                };
                $lead = $callLog->lead ?: Lead::query()->where('phone', $callLog->phone_number)->first();
                if ($lead) {
                    $lead->update([
                        'stage' => $lead->stage === 'converted' ? 'converted' : $stage,
                        'business_name' => $extracted['turf_name'] ?? $lead->business_name,
                        'city' => $extracted['city'] ?? $lead->city,
                        'notes' => $callLog->summary ?: $lead->notes,
                        'last_called_at' => now(),
                    ]);
                } elseif (in_array($callLog->outcome, ['interested', 'callback_requested'], true)) {
                    $newLead = Lead::query()->create([
                        'contact_id' => $callLog->contact_id,
                        'name' => $extracted['owner_name'] ?? $callLog->contact_name ?: 'Marketing Lead',
                        'phone' => $callLog->phone_number,
                        'business_name' => $extracted['turf_name'] ?? null,
                        'city' => $extracted['city'] ?? null,
                        'source' => 'Outbound AI Call',
                        'preferred_language' => $callLog->language,
                        'stage' => $stage,
                        'notes' => $callLog->summary,
                        'last_called_at' => now(),
                    ]);
                    $callLog->update(['lead_id' => $newLead->id]);
                }
            }

            if ($callLog->workflow_type === 'onboarding' && (! empty($extracted['turf_name']) || ! empty($extracted['weekday_price']) || $callLog->crm_client_id)) {
                $client = $callLog->crmClient ?: CrmClient::query()->where('phone', $callLog->phone_number)->first();
                $turfDetails = array_filter([
                    'sports' => $extracted['sports'] ?? null,
                    'surface_type' => $extracted['surface_type'] ?? null,
                    'operating_hours' => $extracted['operating_hours'] ?? null,
                    'weekday_price' => $extracted['weekday_price'] ?? null,
                    'weekend_price' => $extracted['weekend_price'] ?? null,
                ]);

                if ($client) {
                    $client->update([
                        'company_name' => $extracted['turf_name'] ?? $client->company_name,
                        'city' => $extracted['city'] ?? $client->city,
                        'turf_details' => array_merge($client->turf_details ?? [], $turfDetails),
                        'notes' => $callLog->summary ?: $client->notes,
                        'last_called_at' => now(),
                    ]);
                } else {
                    $newClient = CrmClient::query()->create([
                        'contact_id' => $callLog->contact_id,
                        'lead_id' => $callLog->lead_id,
                        'name' => $extracted['owner_name'] ?? $callLog->contact_name ?: 'Turf Partner',
                        'phone' => $callLog->phone_number,
                        'company_name' => $extracted['turf_name'] ?? null,
                        'city' => $extracted['city'] ?? null,
                        'plan_tier' => '30-Day Free Trial',
                        'account_status' => 'onboarding',
                        'preferred_language' => $callLog->language,
                        'turf_details' => $turfDetails,
                        'notes' => $callLog->summary,
                        'onboarded_at' => now(),
                        'last_called_at' => now(),
                    ]);
                    $callLog->update(['crm_client_id' => $newClient->id]);
                }
            }
        }

        // Post-call automatic turf.infoleena.com WhatsApp Bot & crm.infoleena.com Lead Sync
        if ($callLog->status === 'completed' && $setting->auto_sync_turf_webhooks && $callLog->answered_at) {
            $extracted = is_array($callLog->extracted_data) ? $callLog->extracted_data : [];
            $agent = $callLog->agent;

            $wantsInvite = ! empty($extracted['send_whatsapp_invite'])
                || ($agent?->auto_send_whatsapp_invite && in_array($callLog->outcome, ['interested', 'completed'], true) && $callLog->workflow_type === 'onboarding');

            if ($wantsInvite && ! $callLog->whatsapp_invite_sent) {
                $turfPlatform->sendWhatsAppOnboardingInvite($callLog);
            }

            if (! $callLog->crm_synced && (! empty($extracted) || in_array($callLog->workflow_type, ['onboarding', 'marketing', 'resolution'], true))) {
                $turfPlatform->syncCallToCrm($callLog);
            }
        }

        // If this call belongs to an autonomous AI Task, update progress & auto-generate Handover Report when finished!
        if ($callLog->ai_task_id && in_array($callLog->status, ['completed', 'no_answer', 'failed'], true)) {
            $task = $callLog->aiTask()->first();
            if ($task) {
                app(AiTaskPlannerService::class)->syncProgressAndMaybeGenerateReport($task);
            }
        }

        return response()->json([
            'ok' => true,
            'should_hangup' => (bool) $callLog->should_hangup,
        ]);
    }

    public function uploadRecording(Request $request, CallLog $callLog): JsonResponse
    {
        $this->authorizeBridge($request);

        $request->validate([
            'recording' => ['required', 'file', 'max:25600'],
        ]);

        $path = $request->file('recording')->storeAs(
            'recordings',
            "call_{$callLog->id}_".time().'.wav',
            'public'
        );

        $callLog->update(['recording_path' => $path]);

        return response()->json([
            'ok' => true,
            'recording_url' => $callLog->recordingUrl(),
        ]);
    }

    protected function formatCallSpec(CallLog $call, ?VoiceAgent $agent, string $liveBriefing = ''): array
    {
        $effectiveLanguage = $call->language ?: ($agent?->language ?? 'Auto-Detect (All Indian Languages)');
        $combinedContext = trim(implode("\n\n", array_filter([
            $call->context_notes,
            $liveBriefing !== '' ? "LIVE turf.infoleena.com CONTEXT:\n{$liveBriefing}" : null,
        ])));

        $task = $call->relationLoaded('aiTask') ? $call->aiTask : $call->aiTask()->first();
        $greeting = ($task && $task->custom_greeting) ? $task->custom_greeting : ($agent?->greeting_message ?? '');
        $sysPrompt = ($task && $task->custom_system_prompt) ? $task->custom_system_prompt : ($agent?->system_prompt ?? '');

        return [
            'id' => $call->id,
            'ai_task_id' => $call->ai_task_id,
            'workflow_type' => $call->workflow_type ?: ($agent?->workflow_type ?? 'general'),
            'phone_number' => $call->phone_number,
            'contact_name' => $call->contact_name,
            'language' => $effectiveLanguage,
            'context_notes' => $combinedContext,
            'agent' => $agent ? [
                'id' => $agent->id,
                'name' => $agent->name,
                'workflow_type' => $call->workflow_type ?: ($agent->workflow_type ?? 'general'),
                'language' => $effectiveLanguage,
                'base_language' => $agent->language,
                'tts_engine' => $agent->tts_engine,
                'voice_name' => $agent->voice_name,
                'greeting_message' => $greeting,
                'system_prompt' => $sysPrompt,
                'listen_seconds' => $agent->listen_seconds,
                'max_turns' => $agent->max_turns,
            ] : null,
        ];
    }
}
