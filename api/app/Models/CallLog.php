<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class CallLog extends Model
{
    protected $fillable = [
        'ai_task_id',
        'voice_agent_id',
        'contact_id',
        'crm_client_id',
        'crm_followup_id',
        'followup_attempt',
        'initiated_by',
        'direction',
        'workflow_type',
        'preferred_onboarding_method',
        'phone_number',
        'contact_name',
        'language',
        'context_notes',
        'status',
        'scheduled_for',
        'outcome',
        'should_hangup',
        'duration_seconds',
        'recording_path',
        'summary',
        'extracted_data',
        'whatsapp_invite_sent',
        'onboarding_state',
        'crm_synced',
        'escalation_required',
        'escalation_resolved',
        'started_at',
        'answered_at',
        'ended_at',
    ];

    protected function casts(): array
    {
        return [
            'crm_client_id' => 'integer',
            'crm_followup_id' => 'integer',
            'followup_attempt' => 'integer',
            'scheduled_for' => 'datetime',
            'should_hangup' => 'boolean',
            'duration_seconds' => 'integer',
            'extracted_data' => 'array',
            'whatsapp_invite_sent' => 'boolean',
            'crm_synced' => 'boolean',
            'escalation_required' => 'boolean',
            'escalation_resolved' => 'boolean',
            'started_at' => 'datetime',
            'answered_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function aiTask(): BelongsTo
    {
        return $this->belongsTo(AiTask::class, 'ai_task_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'voice_agent_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(CallMessage::class)->orderBy('id');
    }

    public function recordingUrl(): ?string
    {
        if (! $this->recording_path) {
            return null;
        }

        return Storage::disk('public')->url($this->recording_path);
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['queued', 'dialing', 'ringing', 'in_progress'], true);
    }
}
