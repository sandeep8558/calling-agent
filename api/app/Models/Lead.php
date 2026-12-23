<?php

namespace App\Models;

use App\Services\InfoleenaCrmService;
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
        'converted' => 'Converted to CRM Client',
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
            'converted_client_id' => 'integer',
            'callback_at' => 'datetime',
            'last_called_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function callLogs(): HasMany
    {
        return $this->hasMany(CallLog::class);
    }

    /**
     * Push this Lead directly into crm.infoleena.com without storing a duplicate local CRM client row.
     */
    public function convertToRemoteCrmClient(): ?int
    {
        $crm = app(InfoleenaCrmService::class);
        $remoteClientId = $crm->upsertClientInCrm([
            'name' => $this->name,
            'company' => $this->business_name ?: "{$this->name} Turf",
            'mobile' => $this->phone,
            'email' => $this->email,
            'city' => $this->city,
            'source' => $this->source ?: 'CallingAgent Leads Pipeline',
            'category' => 'Turf Booking',
            'notes' => $this->notes,
        ]);

        $this->update([
            'stage' => 'converted',
            'converted_client_id' => $remoteClientId,
        ]);

        if ($this->contact_id && $remoteClientId) {
            Contact::whereKey($this->contact_id)->update(['crm_client_id' => $remoteClientId]);
        }

        return $remoteClientId;
    }
}
