<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\VoiceAgent;
use Illuminate\Support\Facades\Http;

class VoiceAiService
{
    protected array $fallbackModels = [
        'gemini-3.1-flash-lite',
        'gemini-3.5-flash-lite',
        'gemini-flash-lite-latest',
        'gemini-3.8-flash',
    ];

    protected array $ttsModels = [
        'gemini-3.8-flash-lite-tts',
        'gemini-3.8-flash-tts',
        'gemini-2.5-flash-preview-tts',
    ];

    public function converse(
        VoiceAgent $agent,
        array $history,
        ?string $userText = null,
        ?string $audioBase64 = null,
        ?string $audioMimeType = 'audio/webm'
    ): array {
        $settings = AiSetting::current();
        $apiKey = $settings->resolvedGeminiKey();

        if ($apiKey === '') {
            throw new \RuntimeException('Gemini API key is not configured in Settings.');
        }

        $transcriptSoFar = collect($history)
            ->take(-12)
            ->map(fn (array $m) => ($m['role'] === 'agent' ? 'Agent' : 'Caller').': '.$m['content'])
            ->implode("\n");

        $instruction = <<<PROMPT
You are a real-time AI Phone Calling Agent in a live voice conversation.
Agent Name: {$agent->name}
Agent Instructions:
{$agent->system_prompt}

Preferred Language Style: {$agent->language} (match the user's language naturally — English, Hindi, or Hinglish).

Conversation So Far:
{$transcriptSoFar}

Respond strictly in JSON with these keys:
- "caller_transcript": Exact words the caller said (if text input was given, echo it cleanly; if audio was given, transcribe it accurately).
- "agent_reply": Your next spoken reply (1 to 2 natural, warm, concise sentences suitable for speaking aloud on a phone call; no markdown or emojis).
- "end_call": boolean (true if the user says goodbye or the task is complete).
- "outcome": one of "ongoing", "interested", "completed", "callback_requested", "not_interested".
- "summary": 1-sentence call summary so far.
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
            $response = Http::timeout(15)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'contents' => [['role' => 'user', 'parts' => $parts]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature' => 0.5,
                    ],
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

        return [
            'caller_transcript' => trim((string) ($parsed['caller_transcript'] ?? $userText ?? '')),
            'agent_reply' => $replyText,
            'end_call' => (bool) ($parsed['end_call'] ?? false),
            'outcome' => (string) ($parsed['outcome'] ?? 'ongoing'),
            'summary' => (string) ($parsed['summary'] ?? ''),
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
