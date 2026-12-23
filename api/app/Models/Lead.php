<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    public const STAGES = [
        'new' => 'New Prospect',
        'attempted' => 'Call Attempted',
        'interested' => 'Interested',
        'callback_scheduled' => 'Callback Scheduled',
        'trial_started' => 'Free Trial Started',
        'converted' => 'Converted to Client',
        'lost' => 'Not Interested',
    ];

    protected $fillable = [
        'contact_id',
        'name',
        'phone',
        'email',
        'business_name',
        'city',
        'source',
        'preferred_language',
        'stage',
        'callback_at',
        'notes',
        'last_called_at',
        'converted_client_id',
    ];

    protected function casts(): array
    {
        return [
            'callback_at' => 'datetime',
            'last_called_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function convertedClient(): BelongsTo
    {
        return $this->belongsTo(CrmClient::class, 'converted_client_id');
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    public function convertToClient(string $planTier = '30-Day Free Trial', string $accountStatus = 'onboarding'): CrmClient
    {
        $client = CrmClient::query()->updateOrCreate(
            ['phone' => $this->phone],
            [
                'contact_id' => $this->contact_id,
                'lead_id' => $this->id,
                'name' => $this->name,
                'email' => $this->email,
                'company_name' => $this->business_name ?: "{$this->name} Turf",
                'city' => $this->city,
                'plan_tier' => $planTier,
                'account_status' => $accountStatus,
                'preferred_language' => $this->preferred_language,
                'notes' => $this->notes,
                'onboarded_at' => now(),
            ]
        );

        $this->update([
            'stage' => 'converted',
            'converted_client_id' => $client->id,
        ]);

        return $client;
    }
}
