<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\VoiceAgent;
use App\Services\VoiceAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BrowserVoiceController extends Controller
{
    public function start(Request $request, VoiceAiService $ai): JsonResponse
    {
        $request->validate([
            'voice_agent_id' => ['required', 'exists:voice_agents,id'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'language' => ['nullable', 'string', 'max:80'],
        ]);

        $agent = VoiceAgent::findOrFail($request->integer('voice_agent_id'));
        $settings = AiSetting::current();
        $contactName = trim((string) ($request->input('contact_name') ?: $request->user()?->name ?: 'Friend'));
        $chosenLanguage = trim((string) ($request->input('language') ?: $agent->language));

        $greeting = trim(str_replace('{name}', $contactName, $agent->greeting_message));
        if ($chosenLanguage !== '' && $chosenLanguage !== $agent->language) {
            $greeting = $ai->localizeGreeting($greeting, $chosenLanguage, $agent->language);
        }

        $callLog = CallLog::query()->create([
            'voice_agent_id' => $agent->id,
            'initiated_by' => $request->user()?->id,
            'direction' => 'web_test',
            'workflow_type' => $agent->workflow_type ?: 'general',
            'phone_number' => 'Browser Mic',
            'contact_name' => $contactName,
            'language' => $chosenLanguage,
            'status' => 'in_progress',
            'outcome' => 'ongoing',
            'started_at' => now(),
            'answered_at' => now(),
        ]);

        $callLog->messages()->create([
            'role' => 'agent',
            'content' => $greeting,
            'latency_ms' => 0,
        ]);

        $audioUri = null;
        try {
            $apiKey = $settings->resolvedGeminiKey();
            if ($apiKey !== '') {
                $audioUri = $ai->synthesizeSpeechDataUri($greeting, $agent->voice_name ?: $settings->tts_voice, $apiKey);
            }
        } catch (\Throwable) {
            $audioUri = null;
        }

        return response()->json([
            'call_id' => $callLog->id,
            'language' => $chosenLanguage,
            'greeting' => $greeting,
            'audio_data_uri' => $audioUri,
        ]);
    }

    public function turn(Request $request, CallLog $callLog, VoiceAiService $ai): JsonResponse
    {
        $request->validate([
            'text' => ['nullable', 'string', 'max:2000'],
            'audio_base64' => ['nullable', 'string'],
            'mime_type' => ['nullable', 'string', 'max:80'],
        ]);

        $agent = $callLog->agent ?? VoiceAgent::query()->firstOrFail();
        $history = $callLog->messages()
            ->get(['role', 'content'])
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])
            ->all();

        $res = $ai->converse(
            agent: $agent,
            history: $history,
            userText: $request->input('text'),
            audioBase64: $request->input('audio_base64'),
            audioMimeType: $request->input('mime_type', 'audio/webm'),
            languageOverride: $callLog->language ?: $agent->language
        );

        if ($res['caller_transcript'] !== '') {
            $callLog->messages()->create([
                'role' => 'caller',
                'content' => $res['caller_transcript'],
                'latency_ms' => 0,
            ]);
        }

        if ($res['agent_reply'] !== '') {
            $callLog->messages()->create([
                'role' => 'agent',
                'content' => $res['agent_reply'],
                'latency_ms' => $res['latency_ms'],
            ]);
        }

        $mergedExtracted = array_merge(
            is_array($callLog->extracted_data) ? $callLog->extracted_data : [],
            array_filter($res['extracted_data'] ?? [], fn ($v) => $v !== null && $v !== '')
        );
        $needsEscalation = ! empty($mergedExtracted['needs_escalation']) || $callLog->escalation_required;

        $canonicalDetected = \App\Support\IndianLanguages::canonicalize($res['detected_language'] ?? null);
        $currentCanonical = \App\Support\IndianLanguages::canonicalize($callLog->language);
        $resolvedLanguage = $callLog->language;
        if ($canonicalDetected && (! $currentCanonical || ! empty($res['explicit_language_change']))) {
            $resolvedLanguage = $canonicalDetected;
        }

        if ($res['end_call']) {
            $callLog->update([
                'language' => $resolvedLanguage,
                'status' => 'completed',
                'outcome' => $res['outcome'] !== 'ongoing' ? $res['outcome'] : 'completed',
                'summary' => $res['summary'] ?: 'Browser test conversation completed.',
                'extracted_data' => $mergedExtracted,
                'escalation_required' => $needsEscalation,
                'duration_seconds' => $callLog->answered_at ? (int) $callLog->answered_at->diffInSeconds(now()) : 0,
                'ended_at' => now(),
            ]);
        } else {
            $callLog->update([
                'language' => $resolvedLanguage,
                'outcome' => $res['outcome'],
                'summary' => $res['summary'] ?: $callLog->summary,
                'extracted_data' => $mergedExtracted,
                'escalation_required' => $needsEscalation,
            ]);
        }

        return response()->json($res);
    }

    public function stop(CallLog $callLog): JsonResponse
    {
        if ($callLog->isLive()) {
            $callLog->update([
                'status' => 'completed',
                'outcome' => $callLog->outcome !== 'ongoing' ? $callLog->outcome : 'completed',
                'summary' => $callLog->summary ?: 'Browser voice session ended by user.',
                'duration_seconds' => $callLog->answered_at ? (int) $callLog->answered_at->diffInSeconds(now()) : 0,
                'ended_at' => now(),
            ]);
        }

        return response()->json(['ok' => true]);
    }
}
