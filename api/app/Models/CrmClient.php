<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmClient extends Model
{
    public const STATUSES = [
        'onboarding' => 'Onboarding in Progress',
        'active' => 'Active Partner',
        'renewal_due' => 'Renewal Due',
        'paused' => 'Paused',
        'churned' => 'Churned',
    ];

    public const PLANS = [
        '30-Day Free Trial',
        'Founder Offer ₹999/mo',
        'Annual Partner ₹9,999/yr',
        'Standard Partner ₹3,000/mo',
        '8% Pay-Per-Booking',
    ];

    protected $fillable = [
        'external_crm_id',
        'contact_id',
        'lead_id',
        'name',
        'phone',
        'whatsapp_number',
        'email',
        'company_name',
        'city',
        'plan_tier',
        'account_status',
        'crm_status',
        'crm_source',
        'crm_categories',
        'interest_rating',
        'conversion_score',
        'conversion_band',
        'preferred_language',
        'turf_details',
        'notes',
        'onboarded_at',
        'last_called_at',
        'next_follow_up_at',
        'crm_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'external_crm_id' => 'integer',
            'crm_categories' => 'array',
            'interest_rating' => 'integer',
            'conversion_score' => 'integer',
            'turf_details' => 'array',
            'onboarded_at' => 'datetime',
            'last_called_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'crm_synced_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }
}
