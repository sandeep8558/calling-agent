<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\VoiceAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CallApiController extends Controller
{
    public function agents(): JsonResponse
    {
        return response()->json(VoiceAgent::query()->where('is_active', true)->orderByDesc('is_default')->get());
    }

    public function index(): JsonResponse
    {
        $calls = CallLog::with(['agent:id,name', 'messages'])->latest()->paginate(25);

        return response()->json($calls);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone_number' => ['required', 'string', 'min:10', 'max:20'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:80'],
            'context_notes' => ['nullable', 'string', 'max:2000'],
            'voice_agent_id' => ['nullable', 'exists:voice_agents,id'],
        ]);

        $setting = AiSetting::current();
        $agentId = $validated['voice_agent_id']
            ?? $setting->default_agent_id
            ?? VoiceAgent::query()->where('is_default', true)->value('id')
            ?? VoiceAgent::query()->value('id');
        $agent = VoiceAgent::find($agentId);

        $digits = preg_replace('/\D+/', '', $validated['phone_number']);
        $shortDigits = strlen($digits) > 10 ? substr($digits, -10) : $digits;
        $contact = $shortDigits !== ''
            ? Contact::query()->where('phone', 'like', "%{$shortDigits}")->first()
            : null;

        $call = CallLog::query()->create([
            'voice_agent_id' => $agentId,
            'contact_id' => $contact?->id,
            'initiated_by' => $request->user()?->id,
            'direction' => 'outbound',
            'phone_number' => $validated['phone_number'],
            'contact_name' => $validated['contact_name'] ?? $contact?->name,
            'language' => $validated['language'] ?? $contact?->preferred_language ?? $agent?->language,
            'context_notes' => $validated['context_notes'] ?? $contact?->context_notes,
            'status' => 'queued',
            'outcome' => 'ongoing',
        ]);

        return response()->json([
            'message' => 'Outbound AI call queued.',
            'call' => $call->load('agent'),
        ], 201);
    }

    public function hangup(CallLog $callLog): JsonResponse
    {
        $updates = ['should_hangup' => true];
        if ($callLog->status === 'queued') {
            $updates['status'] = 'completed';
            $updates['outcome'] = 'cancelled';
            $updates['summary'] = 'Cancelled from API before dialing.';
            $updates['ended_at'] = now();
        }
        $callLog->update($updates);

        return response()->json([
            'message' => 'Hangup signal sent.',
            'call' => $callLog->fresh(),
        ]);
    }
}
