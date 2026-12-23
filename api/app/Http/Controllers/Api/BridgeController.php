<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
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

    public function heartbeat(Request $request): JsonResponse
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
            $queuedCall = CallLog::with(['agent', 'contact'])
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
                    'started_at' => now(),
                ]);

                $nextCallPayload = $this->formatCallSpec($queuedCall, $agent);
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

    public function registerInbound(Request $request): JsonResponse
    {
        $setting = $this->authorizeBridge($request);
        $rawPhone = trim((string) $request->input('phone_number', 'Unknown'));
        $digits = preg_replace('/\D+/', '', $rawPhone);
        $shortDigits = strlen($digits) > 10 ? substr($digits, -10) : $digits;

        $contact = $shortDigits !== ''
            ? Contact::query()->where('phone', 'like', "%{$shortDigits}")->first()
            : null;

        $agent = $setting->defaultAgent
            ?? VoiceAgent::query()->where('is_default', true)->first()
            ?? VoiceAgent::query()->where('is_active', true)->first();

        $call = CallLog::query()->create([
            'voice_agent_id' => $agent?->id,
            'contact_id' => $contact?->id,
            'direction' => 'inbound',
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

        return response()->json([
            'ok' => true,
            'call' => $this->formatCallSpec($call, $agent),
        ]);
    }

    public function callEvent(Request $request, CallLog $callLog): JsonResponse
    {
        $this->authorizeBridge($request);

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

        if ($callLog->contact && in_array($callLog->outcome, ['interested', 'completed'], true)) {
            $callLog->contact->update([
                'status' => $callLog->outcome === 'interested' ? 'interested' : 'contacted',
                'last_called_at' => now(),
            ]);
        }

        return response()->json([
            'ok' => true,
            'should_hangup' => (bool) $callLog->fresh()->should_hangup,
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

    protected function formatCallSpec(CallLog $call, ?VoiceAgent $agent): array
    {
        $effectiveLanguage = $call->language ?: ($agent?->language ?? 'Auto-Detect (All Indian Languages)');

        return [
            'id' => $call->id,
            'phone_number' => $call->phone_number,
            'contact_name' => $call->contact_name,
            'language' => $effectiveLanguage,
            'context_notes' => $call->context_notes,
            'agent' => $agent ? [
                'id' => $agent->id,
                'name' => $agent->name,
                'language' => $effectiveLanguage,
                'base_language' => $agent->language,
                'tts_engine' => $agent->tts_engine,
                'voice_name' => $agent->voice_name,
                'greeting_message' => $agent->greeting_message,
                'system_prompt' => $agent->system_prompt,
                'listen_seconds' => $agent->listen_seconds,
                'max_turns' => $agent->max_turns,
            ] : null,
        ];
    }
}
