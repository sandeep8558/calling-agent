<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiTask extends Model
{
    protected $fillable = [
        'created_by',
        'voice_agent_id',
        'title',
        'task_prompt',
        'workflow_type',
        'status',
        'custom_greeting',
        'custom_system_prompt',
        'plan_json',
        'total_calls',
        'completed_calls',
        'successful_calls',
        'report_json',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'plan_json' => 'array',
            'report_json' => 'array',
            'total_calls' => 'integer',
            'completed_calls' => 'integer',
            'successful_calls' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(VoiceAgent::class, 'voice_agent_id');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class, 'ai_task_id')->orderBy('id');
    }

    public function progressPercent(): int
    {
        if ($this->total_calls <= 0) {
            return $this->status === 'completed' ? 100 : 0;
        }

        return (int) min(100, round(($this->completed_calls / $this->total_calls) * 100));
    }
}
