<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\VoiceAgent;
use Illuminate\Support\Facades\Http;

class VoiceAiService
{
    protected array $fallbackModels = [
        'gemini-3.1-flash-lite',
        'gemini-flash-lite-latest',
        'gemini-3.5-flash-lite',
    ];

    protected array $ttsModels = [
        'gemini-3.1-flash-tts-preview',
        'gemini-2.5-flash-preview-tts',
    ];

    public function localizeGreeting(string $greeting, string $targetLanguage, string $baseLanguage = ''): string
    {
        if (
            $targetLanguage === ''
            || $targetLanguage === $baseLanguage
            || str_contains(strtolower($targetLanguage), 'auto-detect')
        ) {
            return $greeting;
        }

        $settings = AiSetting::current();
        $apiKey = $settings->resolvedGeminiKey();
        if ($apiKey === '') {
            return $greeting;
        }

        $prompt = "Adapt and translate this spoken phone call greeting naturally into {$targetLanguage}. "
            ."Use the natural spoken conversational style and native script of {$targetLanguage} (or Roman Hinglish if Hinglish is requested) so neural Text-to-Speech pronounces it authentically. "
            ."Return ONLY the translated spoken sentence with no quotes or explanation:\n\n{$greeting}";

        foreach ($this->fallbackModels as $model) {
            try {
                $resp = Http::timeout(8)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['temperature' => 0.3],
                    ]
                );
                if ($resp->successful()) {
                    $translated = trim((string) data_get($resp->json(), 'candidates.0.content.parts.0.text', ''));
                    if ($translated !== '') {
                        return trim($translated, "\"' \n\r");
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $greeting;
    }

    public function converse(
        VoiceAgent $agent,
        array $history,
        ?string $userText = null,
        ?string $audioBase64 = null,
        ?string $audioMimeType = 'audio/webm',
        ?string $languageOverride = null
    ): array {
        $settings = AiSetting::current();
        $apiKey = $settings->resolvedGeminiKey();

        if ($apiKey === '') {
            throw new \RuntimeException('Gemini API key is not configured in Settings.');
        }

        $targetLanguage = trim((string) ($languageOverride ?: $agent->language ?: 'Auto-Detect (All Indian Languages)'));
        $isAuto = str_contains(strtolower($targetLanguage), 'auto-detect');
        $canonicalLocked = (! $isAuto && $targetLanguage !== '') ? \App\Support\IndianLanguages::canonicalize($targetLanguage) : null;

        if ($canonicalLocked) {
            $languageRule = "LOCKED CUSTOMER LANGUAGE: {$canonicalLocked}. "
                ."CRITICAL STICKY LANGUAGE RULE: This customer has ALREADY selected {$canonicalLocked}. "
                ."You MUST reply 100% in {$canonicalLocked} (using its natural spoken phrasing and native script so neural TTS pronounces it authentically), "
                ."EVEN IF the caller says short English words or phrases like 'Okay', 'Yes', 'On-call', 'WhatsApp', 'Call me after some time', 'Busy right now', numbers, or prices! "
                ."ONLY switch away from {$canonicalLocked} if the caller EXPLICITLY asks to change language (for example: 'Please speak in Hindi' or 'Talk to me in English'), in which case set \"explicit_language_change\": true and \"detected_language\" to the newly requested language. Otherwise keep \"detected_language\": \"{$canonicalLocked}\" and \"explicit_language_change\": false.";
        } else {
            $languageRule = 'EVERY AGENT ON THIS PLATFORM IS 100% OMNILINGUAL ACROSS ALL INDIAN LANGUAGES (Hindi, Hinglish, Indian English, Marathi, Gujarati, Bengali, Tamil, Telugu, Kannada, Malayalam, Punjabi, Odia, Assamese, Urdu, Konkani, Nepali, Maithili, Sindhi, Kashmiri, Dogri, Manipuri/Meitei, Bodo, Santali, and Sanskrit). '
                .'CRITICAL RULE: Detect the language the caller just spoke (or explicitly asked you to speak) and reply fluently in THAT EXACT SAME LANGUAGE using its natural spoken phrasing and native script so neural TTS pronounces it authentically. '
                .($isAuto
                    ? 'If the caller only said a neutral word like "Hello", default smoothly to warm Hinglish / Indian English until they reveal their preferred language.'
                    : "Only when the caller's utterance is neutral/ambiguous (like 'Hello'), use {$targetLanguage} as the fallback.");
        }

        $transcriptSoFar = collect($history)
            ->take(-8)
            ->map(fn (array $m) => ($m['role'] === 'agent' ? 'Agent' : 'Caller').': '.$m['content'])
            ->implode("\n");

        $istNow = now('Asia/Kolkata')->format('Y-m-d H:i:s (l)');
        $workflow = $agent->workflow_type ?: 'general';
        $extractionSchema = '"extracted_data": SPARSE object — ONLY include keys whose values were newly stated or changed on THIS turn (OMIT all empty/unchanged keys for ultra-low latency! Allowed keys when present: '
            .'"preferred_onboarding_method" ["whatsapp"|"on_call"|"website"], '
            .'"on_call_onboarding_complete" [true], "request_image_update" [true], '
            .'"owner_name", "turf_name", "city", "sports", "surface_type", "operating_hours", "weekday_price", "weekend_price", '
            .'"send_whatsapp_invite" [true], "caller_type" ["player"|"turf_owner"], "issue_category", "booking_reference", "resolution_provided", "needs_escalation" [true], '
            .'"reschedule_at" ["YYYY-MM-DD HH:MM:SS" 24h IST], "reschedule_reason")';

        $instruction = <<<PROMPT
You are a real-time AI Phone Calling Agent in India conducting a live voice conversation for turf.infoleena.com & crm.infoleena.com.
Current Date & Time (IST, Asia/Kolkata): {$istNow}
Agent Name: {$agent->name} (Workflow: {$workflow})
Agent Instructions:
{$agent->system_prompt}

Language Directive ({$targetLanguage}):
{$languageRule}

FAST LIVE PHONE PACING & WORKFLOW RULES:
- Keep "agent_reply" crisp, natural, and fast: ONE short spoken sentence (10 to 18 words max), asking only ONE question at a time so TTS starts speaking immediately.
- Ask interested turf owners their preferred onboarding method: "whatsapp", "on_call", or "website", and set extracted_data.preferred_onboarding_method.
- If they choose "on_call", collect turf_name, city, sports, surface_type, operating_hours, weekday_price, and weekend_price one question at a time, then set on_call_onboarding_complete=true and request_image_update=true.
- If they ask to upload/update turf photos, set request_image_update=true.
- If busy / callback requested, set outcome="callback_requested", end_call=true, and extracted_data.reschedule_at ("YYYY-MM-DD HH:MM:SS" IST).
- If line/network issue, set outcome="network_issue" and end_call=true. If not interested, set outcome="not_interested" (or "do_not_call" if explicit) and end_call=true.

Conversation So Far:
{$transcriptSoFar}

Respond strictly in compact JSON:
- "caller_transcript": Exact words the caller said.
- "agent_reply": 1 concise spoken sentence (10-18 words, no markdown/emojis).
- "detected_language": Canonical language name (keep "{$canonicalLocked}" if locked unless caller explicitly requested a language switch).
- "explicit_language_change": boolean (true ONLY if caller explicitly asked to switch languages).
- "end_call": boolean.
- "outcome": "ongoing"|"interested"|"completed"|"callback_requested"|"busy"|"network_issue"|"not_interested"|"do_not_call".
- "summary": Short 8-12 word English summary.
- {$extractionSchema}
PROMPT;

        $parts = [['text' => $instruction]];
        if ($audioBase64) {
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $audioMimeType ?: 'audio/webm',
                    'data' => $audioBase64,
                ],
            ];
        } elseif ($userText !== null) {
            $parts[] = ['text' => "Caller just said: {$userText}"];
        }

        $models = array_values(array_unique(array_filter([
            $settings->gemini_model,
            ...$this->fallbackModels,
        ])));

        $lastError = 'Unknown Gemini error';
        $parsed = null;
        $latencyMs = 0;

        foreach ($models as $model) {
            $t0 = microtime(true);
            $genCfg = [
                'responseMimeType' => 'application/json',
                'temperature' => 0.35,
                'maxOutputTokens' => 260,
            ];
            if (in_array($model, ['gemini-3.1-flash-lite', 'gemini-3.1-flash-lite-preview', 'gemini-3.5-flash-lite'], true)) {
                $genCfg['thinkingConfig'] = ['thinkingBudget' => 0];
            }

            $response = Http::timeout(15)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => $genCfg,
                ]
            );

            if ($response->successful()) {
                $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text', '{}');
                $decoded = json_decode((string) $rawText, true);
                if (is_array($decoded)) {
                    $parsed = $decoded;
                    $latencyMs = (int) round((microtime(true) - $t0) * 1000);
                    break;
                }
            }

            $lastError = "{$model} HTTP {$response->status()}: ".substr($response->body(), 0, 180);
        }

        if (! $parsed) {
            throw new \RuntimeException($lastError);
        }

        $replyText = trim((string) ($parsed['agent_reply'] ?? ''));
        $audioDataUri = null;
        if ($replyText !== '') {
            $audioDataUri = $this->synthesizeSpeechDataUri($replyText, $agent->voice_name ?: $settings->tts_voice, $apiKey);
        }

        $explicitSwitch = (bool) ($parsed['explicit_language_change'] ?? false);
        $detected = (string) ($parsed['detected_language'] ?? $targetLanguage);
        if ($canonicalLocked && ! $explicitSwitch) {
            $detected = $canonicalLocked;
        }

        return [
            'caller_transcript' => trim((string) ($parsed['caller_transcript'] ?? $userText ?? '')),
            'agent_reply' => $replyText,
            'detected_language' => $detected,
            'explicit_language_change' => $explicitSwitch,
            'end_call' => (bool) ($parsed['end_call'] ?? false),
            'outcome' => (string) ($parsed['outcome'] ?? 'ongoing'),
            'summary' => (string) ($parsed['summary'] ?? ''),
            'extracted_data' => is_array($parsed['extracted_data'] ?? null) ? $parsed['extracted_data'] : [],
            'latency_ms' => $latencyMs,
            'audio_data_uri' => $audioDataUri,
        ];
    }

    public function synthesizeSpeechDataUri(string $text, string $voiceName, string $apiKey): ?string
    {
        $validVoices = ['Aoede', 'Kore', 'Puck', 'Charon', 'Fenrir', 'Zephyr'];
        $voice = in_array($voiceName, $validVoices, true) ? $voiceName : 'Aoede';

        foreach ($this->ttsModels as $ttsModel) {
            $resp = Http::timeout(12)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$ttsModel}:generateContent?key={$apiKey}",
                [
                    'contents' => [['parts' => [['text' => $text]]]],
                    'generationConfig' => [
                        'responseModalities' => ['AUDIO'],
                        'speechConfig' => [
                            'voiceConfig' => [
                                'prebuiltVoiceConfig' => ['voiceName' => $voice],
                            ],
                        ],
                    ],
                ]
            );

            if ($resp->successful()) {
                $b64 = data_get($resp->json(), 'candidates.0.content.parts.0.inlineData.data');
                $mime = data_get($resp->json(), 'candidates.0.content.parts.0.inlineData.mimeType', 'audio/wav');
                if ($b64) {
                    return "data:{$mime};base64,{$b64}";
                }
            }
        }

        return null;
    }
}
