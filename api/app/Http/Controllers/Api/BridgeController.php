<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
use App\Services\AiTaskPlannerService;
use App\Services\InfoleenaCrmService;
use App\Services\TurfPlatformService;
use App\Support\IndianLanguages;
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

    public function heartbeat(Request $request, TurfPlatformService $turfPlatform, InfoleenaCrmService $crm): JsonResponse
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

        // Automatically promote due scheduled calls, due CRM follow-ups, and check awaiting turf image uploads!
        $crm->dispatchDueScheduledCalls();
        $turfPlatform->pollPendingImageUploadsAndSendListedConfirmation();

        $nextCallPayload = null;
        if (! $request->input('active_call_id') && $setting->modem_connected) {
            $queuedCall = CallLog::with(['agent', 'contact', 'aiTask'])
                ->where('direction', 'outbound')
                ->where('status', 'queued')
                ->where('should_hangup', false)
                ->where(fn ($q) => $q->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))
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

        $rememberedLang = IndianLanguages::recallForPhone($rawPhone);

        $call = CallLog::query()->create([
            'voice_agent_id' => $agent?->id,
            'contact_id' => $contact?->id,
            'crm_client_id' => $contact?->crm_client_id,
            'direction' => 'inbound',
            'workflow_type' => $agent?->workflow_type ?? 'resolution',
            'phone_number' => $rawPhone,
            'contact_name' => $contact?->name,
            'language' => $rememberedLang ?: ($contact?->preferred_language ?: $agent?->language),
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
            if (! empty($merged['preferred_onboarding_method']) && in_array($merged['preferred_onboarding_method'], ['whatsapp', 'on_call', 'website'], true)) {
                $updates['preferred_onboarding_method'] = (string) $merged['preferred_onboarding_method'];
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

        // Lock & persist customer's selected language permanently across all future calls!
        $explicitLangChange = $request->boolean('explicit_language_change');
        $rawDetected = (string) ($request->input('selected_language') ?: $request->input('detected_language') ?: '');
        $incomingCanonical = IndianLanguages::canonicalize($rawDetected);
        $existingLocked = IndianLanguages::canonicalize($callLog->language)
            ?: IndianLanguages::recallForPhone($callLog->phone_number);

        if ($incomingCanonical && ($explicitLangChange || ! $existingLocked)) {
            $callLog->update(['language' => $incomingCanonical]);
            IndianLanguages::rememberForPhone(
                rawPhone: $callLog->phone_number,
                rawLanguage: $incomingCanonical,
                customerName: $callLog->contact_name,
                crmClientId: $callLog->crm_client_id
            );
        } elseif ($existingLocked && $callLog->language !== $existingLocked) {
            $callLog->update(['language' => $existingLocked]);
        }

        $callLog->refresh();

        if ($callLog->contact && in_array($callLog->outcome, ['interested', 'completed'], true)) {
            $callLog->contact->update([
                'status' => $callLog->outcome === 'interested' ? 'interested' : 'contacted',
                'last_called_at' => now(),
            ]);
        }

        // Post-call Onboarding Method Dispatch (On-Call -> WA Image Request | WhatsApp Bot | Website Link | Image Update)
        if ($callLog->status === 'completed' && $setting->auto_sync_turf_webhooks && $callLog->answered_at) {
            $extracted = is_array($callLog->extracted_data) ? $callLog->extracted_data : [];
            $agent = $callLog->agent;
            $method = strtolower((string) ($callLog->preferred_onboarding_method ?: ($extracted['preferred_onboarding_method'] ?? '')));

            $onCallDone = ! empty($extracted['on_call_onboarding_complete'])
                || ($method === 'on_call' && ! empty($extracted['turf_name']))
                || ($callLog->workflow_type === 'onboarding' && $method === '' && ! empty($extracted['turf_name']) && ! empty($extracted['weekday_price']));

            if ($onCallDone && $callLog->onboarding_state !== 'awaiting_images' && $callLog->onboarding_state !== 'listed_confirmed') {
                $turfPlatform->completeOnCallOnboardingAndRequestImages($callLog, $callLog->crm_client_id);
            } elseif (! empty($extracted['request_image_update']) && ! $callLog->whatsapp_invite_sent) {
                $turfPlatform->sendWhatsAppImageUpdatePrompt(
                    rawPhone: $callLog->phone_number,
                    ownerName: (string) ($extracted['owner_name'] ?? $callLog->contact_name ?: 'Partner'),
                    turfName: ! empty($extracted['turf_name']) ? (string) $extracted['turf_name'] : null,
                    crmClientId: $callLog->crm_client_id,
                    language: (string) $callLog->language,
                    isNewOnCallOnboarding: false
                );
                $callLog->update([
                    'whatsapp_invite_sent' => true,
                    'onboarding_state' => $callLog->onboarding_state ?: 'image_update_sent',
                ]);
            } elseif ($method === 'website' && ! $callLog->whatsapp_invite_sent) {
                $turfPlatform->sendWebsiteOnboardingWhatsApp($callLog, $callLog->crm_client_id);
            } else {
                $wantsInvite = $method === 'whatsapp'
                    || ! empty($extracted['send_whatsapp_invite'])
                    || ($agent?->auto_send_whatsapp_invite && in_array($callLog->outcome, ['interested', 'completed'], true) && $callLog->workflow_type === 'onboarding');

                if ($wantsInvite && ! $callLog->whatsapp_invite_sent) {
                    $turfPlatform->sendWhatsAppOnboardingInvite($callLog);
                }
            }
        }

        // Live crm.infoleena.com Interaction Logging, Follow-Up Completion, Auto-Rescheduling (Busy/Unreachable/Network/Not Interested), & 3-5 Segment Churn
        if (in_array($callLog->status, ['completed', 'no_answer', 'failed'], true)) {
            $callLog->refresh();
            app(InfoleenaCrmService::class)->syncCompletedCallAndMaybeReschedule($callLog);
            $callLog->refresh();

            if ($callLog->status === 'completed' && $setting->auto_sync_turf_webhooks && $callLog->answered_at && ! $callLog->crm_synced) {
                $extracted = is_array($callLog->extracted_data) ? $callLog->extracted_data : [];
                if (! empty($extracted) || in_array($callLog->workflow_type, ['onboarding', 'marketing', 'resolution'], true)) {
                    $turfPlatform->syncCallToCrm($callLog);
                }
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
        $lockedLanguage = IndianLanguages::canonicalize($call->language)
            ?: IndianLanguages::recallForPhone($call->phone_number);
        $effectiveLanguage = $lockedLanguage ?: ($call->language ?: ($agent?->language ?? 'Auto-Detect (All Indian Languages)'));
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
            'locked_language' => $lockedLanguage,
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
