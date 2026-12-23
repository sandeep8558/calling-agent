<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\CallLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurfPlatformService
{
    public function normalizeTenDigit(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }
        if (strlen($digits) > 10) {
            return substr($digits, -10);
        }

        return $digits;
    }

    /**
     * Fetch live platform config, policies, listed turfs, caller's WhatsApp onboarding session status,
     * and caller's live crm.infoleena.com profile so inbound & outbound calls answer strictly per turf.infoleena.com.
     */
    public function buildLiveCallerBriefing(string $rawPhone): string
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        $lines = [
            "Platform: {$baseUrl} (Operated by LEENA IT SOLUTIONS, Support: +91 9769409405 / leenaadam28@gmail.com)",
            'Partner Plans: 30-Day 0% Commission Free Trial (₹0 setup), First 100 Turfs Founder Offer ₹999/mo (or ₹9,999/yr) 0% commission, or 8% pay-per-booking.',
            'Three Onboarding Methods Available: 1) WhatsApp Turf Bot, 2) On-Call right now (followed by WhatsApp photo upload & Turf Listed confirmation), 3) Website self-registration.',
        ];

        // 1. Cached platform config & listed turfs (5 min TTL)
        $platformSnap = Cache::remember('turf_infoleena_live_snapshot', 300, function () use ($baseUrl) {
            $snap = ['min_slots' => 2, 'search_km' => 25, 'turf_summaries' => []];
            try {
                $cfg = Http::timeout(4)->acceptJson()->get("{$baseUrl}/api/config");
                if ($cfg->successful()) {
                    $snap['min_slots'] = $cfg->json('min_slots_booking', 2);
                    $snap['search_km'] = $cfg->json('turf_search_km', 25);
                }
                $turfsResp = Http::timeout(4)->acceptJson()->get("{$baseUrl}/api/turfs");
                if ($turfsResp->successful()) {
                    $list = $turfsResp->json('data') ?? $turfsResp->json();
                    if (is_array($list)) {
                        foreach (array_slice($list, 0, 15) as $t) {
                            if (! empty($t['name'])) {
                                $city = $t['location']['city'] ?? ($t['city'] ?? '');
                                $snap['turf_summaries'][] = trim($t['name'].($city ? " ({$city})" : ''));
                            }
                        }
                    }
                }
            } catch (\Throwable) {
            }

            return $snap;
        });

        $lines[] = "Live Booking Rules: Minimum {$platformSnap['min_slots']} slots per booking, {$platformSnap['search_km']} km discovery radius, 20%-50% UPI advance payment, 7-day refund on approved cancellations.";
        if (! empty($platformSnap['turf_summaries'])) {
            $lines[] = 'Currently Listed Venues on turf.infoleena.com: '.implode(', ', $platformSnap['turf_summaries']);
        }

        // 2. Live caller onboarding status lookup on turf.infoleena.com
        $sessionStatus = $this->fetchOnboardingSessionStatus($mobile10);
        if (! empty($sessionStatus['has_session'])) {
            $status = $sessionStatus['status'] ?? 'active';
            $step = $sessionStatus['step'] ?? 'unknown';
            $turfId = $sessionStatus['turf_id'] ?? null;
            $lines[] = "Caller Live Onboarding Session on turf.infoleena.com: ACTIVE (status={$status}, current_step={$step}"
                .($turfId ? ", registered_turf_id=#{$turfId}" : ', awaiting photos/submission').').';
        } else {
            $lines[] = 'Caller Live Onboarding Session on turf.infoleena.com: No existing onboarding session yet for this mobile number.';
        }

        // 3. Live CRM client profile lookup on crm.infoleena.com
        $crm = app(InfoleenaCrmService::class);
        if (strlen($mobile10) === 10 && $crm->isConfigured()) {
            $crmMatch = $crm->findClientByPhone($mobile10);
            if ($crmMatch && ! empty($crmMatch['id'])) {
                $full = $crm->getClient((int) $crmMatch['id']) ?: $crmMatch;
                $lines[] = sprintf(
                    'Caller Live CRM Profile (crm.infoleena.com #%d): Name=%s, Company=%s, Status=%s, Segment=%s, Notes=%s',
                    $full['id'],
                    $full['name'] ?? '',
                    $full['company'] ?? 'N/A',
                    $full['status_name'] ?? 'New',
                    $full['conversion_band'] ?? 'Cold',
                    mb_strimwidth((string) ($full['notes'] ?? ''), 0, 220, '…')
                );
            }
        }

        return implode("\n", $lines);
    }

    public function fetchOnboardingSessionStatus(string $rawPhone): array
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        if (strlen($mobile10) !== 10 || $webhookKey === '') {
            return ['has_session' => false];
        }

        try {
            $st = Http::timeout(5)
                ->acceptJson()
                ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                ->get("{$baseUrl}/api/webhooks/whatsapp-onboarding/status/{$mobile10}");

            if ($st->successful()) {
                return $st->json() ?: ['has_session' => false];
            }
        } catch (\Throwable) {
        }

        return ['has_session' => false];
    }

    /**
     * Trigger the official WhatsApp Turf Onboarding Bot directly for a CRM Client or phone number.
     */
    public function sendDirectWhatsAppInvite(string $rawPhone, string $ownerName = 'Partner', string $language = '', bool $useTemplate = false): array
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        if (strlen($mobile10) !== 10) {
            return ['ok' => false, 'message' => 'Valid 10-digit mobile number required for WhatsApp invite.'];
        }

        $lang = $this->mapToTurfBotLanguageCode($language);

        try {
            $resp = Http::timeout(8)
                ->acceptJson()
                ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                ->post("{$baseUrl}/api/webhooks/whatsapp-onboarding/invite", [
                    'mobile' => $mobile10,
                    'name' => $ownerName ?: 'Partner',
                    'language' => $lang,
                    'use_template_first' => $useTemplate,
                ]);

            $json = $resp->json() ?: [];
            $ok = ($resp->successful() && ! empty($json['ok'])) || ! empty($json['session_id']);

            return [
                'ok' => $ok,
                'session_id' => $json['session_id'] ?? null,
                'message' => $json['message'] ?? ($ok ? 'WhatsApp Onboarding Bot triggered on turf.infoleena.com.' : "HTTP {$resp->status()} from turf.infoleena.com"),
            ];
        } catch (\Throwable $e) {
            Log::warning('Turf direct WhatsApp invite error: '.$e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function sendWhatsAppOnboardingInvite(CallLog $call, bool $useTemplate = false): array
    {
        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $ownerName = (string) ($extracted['owner_name'] ?? $call->contact_name ?: 'Partner');
        $result = $this->sendDirectWhatsAppInvite(
            rawPhone: (string) $call->phone_number,
            ownerName: $ownerName,
            language: (string) $call->language,
            useTemplate: $useTemplate
        );

        if (! empty($result['ok'])) {
            $call->update([
                'whatsapp_invite_sent' => true,
                'preferred_onboarding_method' => $call->preferred_onboarding_method ?: 'whatsapp',
                'onboarding_state' => $call->onboarding_state ?: 'whatsapp_bot_sent',
            ]);
        }

        return $result;
    }

    /**
     * Send Website Self-Onboarding WhatsApp link when a turf owner chooses "website" as their preferred method.
     */
    public function sendWebsiteOnboardingWhatsApp(CallLog $call, ?int $crmClientId = null): bool
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $ownerName = (string) ($extracted['owner_name'] ?? $call->contact_name ?: 'Partner');

        $crm = app(InfoleenaCrmService::class);
        $cid = $crmClientId ?: $call->crm_client_id ?: $crm->upsertClientInCrm([
            'name' => $ownerName,
            'company' => $extracted['turf_name'] ?? null,
            'mobile' => $call->phone_number,
            'city' => $extracted['city'] ?? null,
            'source' => 'CallingAgent Voice AI (Website Onboarding)',
            'category' => 'Turf Booking',
        ]);

        $body = "Hi {$ownerName}, thank you for speaking with us! As requested, here is your direct Website Onboarding link for turf.infoleena.com (30-Day 0% Commission Free Trial):\n\n{$baseUrl}/register\n\nNeed any help? Call or WhatsApp us anytime!";
        $sent = $cid ? $crm->sendMessageToClient($cid, $body, 'whatsapp') : false;

        $call->update([
            'crm_client_id' => $cid ?: $call->crm_client_id,
            'preferred_onboarding_method' => 'website',
            'whatsapp_invite_sent' => true,
            'onboarding_state' => 'website_link_sent',
        ]);

        return $sent;
    }

    /**
     * Send WhatsApp message asking the turf owner to upload/update turf photos (used both for image updates and post-on-call onboarding).
     */
    public function sendWhatsAppImageUpdatePrompt(
        string $rawPhone,
        string $ownerName = 'Partner',
        ?string $turfName = null,
        ?int $crmClientId = null,
        string $language = '',
        bool $isNewOnCallOnboarding = false
    ): array {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        if (strlen($mobile10) !== 10) {
            return ['ok' => false, 'message' => 'Valid 10-digit mobile number required.'];
        }

        // Ensure WhatsApp session is active on turf.infoleena.com so incoming image replies attach straight to their turf!
        $inviteRes = $this->sendDirectWhatsAppInvite($mobile10, $ownerName, $language);

        if (! $isNewOnCallOnboarding && $webhookKey !== '') {
            // Route existing turf owner into photo update flow on turf.infoleena.com
            try {
                Http::timeout(6)
                    ->acceptJson()
                    ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                    ->post("{$baseUrl}/api/webhooks/whatsapp-onboarding", [
                        'payload' => [
                            'from' => '91'.$mobile10,
                            'profile_name' => $ownerName,
                            'type' => 'text',
                            'text' => ['body' => 'UPDATE'],
                        ],
                    ]);
            } catch (\Throwable) {
            }
        }

        $crm = app(InfoleenaCrmService::class);
        $cid = $crmClientId ?: ($crm->isConfigured() ? ($crm->findClientByPhone($mobile10)['id'] ?? null) : null);

        $venueLabel = $turfName ? "*{$turfName}*" : 'your sports turf';
        $body = $isNewOnCallOnboarding
            ? "📸 Hi {$ownerName}, we have completed your On-Call Onboarding for {$venueLabel} on turf.infoleena.com!\n\nPlease reply right here on WhatsApp with *2 to 5 clear photos* of your turf (and reply *DONE* after sending). As soon as your images are received, we will publish your turf live and send your listing confirmation!"
            : "📸 Hi {$ownerName}, please reply right here on WhatsApp with the updated photos/images for {$venueLabel} on turf.infoleena.com (reply *DONE* once uploaded) so we can update your live venue gallery immediately!";

        $crmMsgSent = $cid ? $crm->sendMessageToClient((int) $cid, $body, 'whatsapp') : false;

        return [
            'ok' => ! empty($inviteRes['ok']) || $crmMsgSent,
            'crm_client_id' => $cid,
            'message' => "Sent WhatsApp Image Upload prompt to +91 {$mobile10}.",
        ];
    }

    /**
     * Complete On-Call Turf Onboarding:
     * 1. Upsert client & captured turf profile into crm.infoleena.com
     * 2. Pre-fill the owner's onboarding session on turf.infoleena.com up to the Photos step
     * 3. Send WhatsApp message asking for turf images
     * 4. Arm 'awaiting_images' watcher so once images are uploaded, Turf Listed confirmation is sent automatically!
     */
    public function completeOnCallOnboardingAndRequestImages(CallLog $call, ?int $crmClientId = null): array
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($call->phone_number);

        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $ownerName = trim((string) ($extracted['owner_name'] ?? $call->contact_name ?: 'Turf Partner'));
        $turfName = trim((string) ($extracted['turf_name'] ?? "{$ownerName} Turf"));
        $city = trim((string) ($extracted['city'] ?? 'Mumbai'));
        $sports = trim((string) ($extracted['sports'] ?? 'Box Cricket, Football'));
        $surface = trim((string) ($extracted['surface_type'] ?? 'Artificial Grass'));
        $hours = trim((string) ($extracted['operating_hours'] ?? '6 AM to 11 PM'));
        $weekdayRate = trim((string) ($extracted['weekday_price'] ?? '1000'));
        $weekendRate = trim((string) ($extracted['weekend_price'] ?? $weekdayRate));

        $crm = app(InfoleenaCrmService::class);
        $notes = "On-Call Onboarding Captured:\nTurf: {$turfName}\nCity: {$city}\nSports: {$sports} ({$surface})\nHours: {$hours}\nRates: Weekday {$weekdayRate} / Weekend {$weekendRate}\nStatus: Awaiting WhatsApp Turf Images";

        $cid = $crmClientId ?: $call->crm_client_id ?: $crm->upsertClientInCrm([
            'name' => $ownerName,
            'company' => $turfName,
            'mobile' => $mobile10,
            'city' => $city,
            'source' => 'CallingAgent On-Call Onboarding',
            'category' => 'Turf Booking',
            'notes' => $notes,
        ]);

        // Pre-fill session on turf.infoleena.com via invite + bridge so owner only needs to send photos on WhatsApp!
        $this->sendDirectWhatsAppInvite($mobile10, $ownerName, (string) $call->language);

        if ($webhookKey !== '' && strlen($mobile10) === 10) {
            $prefillSummary = "Owner Name: {$ownerName}, Turf Name: {$turfName}, Surface: {$surface}, City: {$city}, Sports: {$sports}, Timings: {$hours}, Weekday Price: {$weekdayRate}, Weekend Price: {$weekendRate}";
            try {
                Http::timeout(8)
                    ->acceptJson()
                    ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                    ->post("{$baseUrl}/api/webhooks/whatsapp-onboarding", [
                        'payload' => [
                            'from' => '91'.$mobile10,
                            'profile_name' => $ownerName,
                            'type' => 'text',
                            'text' => ['body' => $prefillSummary],
                        ],
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Turf on-call prefill bridge warning: '.$e->getMessage());
            }
        }

        $imgRes = $this->sendWhatsAppImageUpdatePrompt(
            rawPhone: $mobile10,
            ownerName: $ownerName,
            turfName: $turfName,
            crmClientId: $cid ? (int) $cid : null,
            language: (string) $call->language,
            isNewOnCallOnboarding: true
        );

        $call->update([
            'crm_client_id' => $cid ?: $call->crm_client_id,
            'preferred_onboarding_method' => 'on_call',
            'whatsapp_invite_sent' => true,
            'onboarding_state' => 'awaiting_images',
        ]);

        return $imgRes;
    }

    /**
     * Send WhatsApp Confirmation that the Turf is Listed on turf.infoleena.com and mark Converted in CRM!
     */
    public function sendTurfListedConfirmation(
        string $rawPhone,
        string $ownerName = 'Partner',
        string $turfName = 'Your Turf',
        ?int $turfId = null,
        ?int $crmClientId = null,
        ?CallLog $call = null
    ): bool {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        $crm = app(InfoleenaCrmService::class);
        $cid = $crmClientId
            ?: $call?->crm_client_id
            ?: ($crm->isConfigured() && strlen($mobile10) === 10 ? ($crm->findClientByPhone($mobile10)['id'] ?? null) : null);

        $turfRef = $turfId ? " (Venue ID #{$turfId})" : '';
        $body = "🎉 Congratulations {$ownerName}! Your sports venue *{$turfName}*{$turfRef} is now officially LISTED on {$baseUrl} with your *30-Day 0% Commission Free Trial* active!\n\n✅ Manage bookings, walk-in slot locks & payouts: {$baseUrl}/login\n📞 Partner Helpline: +91 9769409405";

        $sent = false;
        if ($cid && $crm->isConfigured()) {
            $sent = $crm->sendMessageToClient((int) $cid, $body, 'whatsapp');
            $crm->updateClientStatusBySlug(
                (int) $cid,
                'converted',
                "[Turf Listed Confirmation Sent] Venue '{$turfName}'{$turfRef} listed on turf.infoleena.com after image upload."
            );
        }

        if ($call) {
            $call->update([
                'crm_client_id' => $cid ?: $call->crm_client_id,
                'onboarding_state' => 'listed_confirmed',
                'crm_synced' => true,
            ]);
        }

        return $sent;
    }

    /**
     * Periodically check any On-Call Onboarded turfs awaiting WhatsApp photos;
     * as soon as turf.infoleena.com reports their photos/turf_id are submitted, send Turf Listed Confirmation!
     */
    public function pollPendingImageUploadsAndSendListedConfirmation(): int
    {
        if (! Cache::add('turf_awaiting_images_poll_lock', 1, 25)) {
            return 0;
        }

        $waitingCalls = CallLog::query()
            ->where('onboarding_state', 'awaiting_images')
            ->latest('id')
            ->limit(15)
            ->get();

        $confirmed = 0;
        foreach ($waitingCalls as $call) {
            $st = $this->fetchOnboardingSessionStatus($call->phone_number);
            if (! empty($st['turf_id']) || ($st['status'] ?? '') === 'completed') {
                $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
                $this->sendTurfListedConfirmation(
                    rawPhone: $call->phone_number,
                    ownerName: (string) ($extracted['owner_name'] ?? $call->contact_name ?: 'Partner'),
                    turfName: (string) ($extracted['turf_name'] ?? 'Your Turf'),
                    turfId: ! empty($st['turf_id']) ? (int) $st['turf_id'] : null,
                    crmClientId: $call->crm_client_id,
                    call: $call
                );
                $confirmed++;
            }
        }

        return $confirmed;
    }

    /**
     * Push voice call lead, onboarding profile, or support escalation to crm.infoleena.com.
     */
    public function syncCallToCrm(CallLog $call): bool
    {
        if ($call->crm_synced) {
            return true;
        }

        $setting = AiSetting::current();
        $crmUrl = trim((string) ($setting->crm_intake_url ?: 'https://crm.infoleena.com/api/webhooks/lead-intake'));
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($call->phone_number);

        if ($crmUrl === '' || strlen($mobile10) !== 10) {
            return false;
        }

        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $workflow = $call->workflow_type ?: ($call->agent?->workflow_type ?? 'general');

        $category = match ($workflow) {
            'onboarding' => 'Turf Booking — Voice Onboarding',
            'marketing' => 'Turf Booking — Outbound Marketing',
            'resolution' => 'Turf Booking — Support Resolution',
            default => 'Turf Booking — AI Voice Call',
        };

        $noteParts = [
            'Workflow: '.strtoupper($workflow),
            'Outcome: '.$call->outcome,
            'Language: '.($call->language ?: 'Auto'),
        ];
        if ($call->preferred_onboarding_method) {
            $noteParts[] = 'Preferred Onboarding Method: '.strtoupper($call->preferred_onboarding_method);
        }
        if ($call->summary) {
            $noteParts[] = 'Summary: '.$call->summary;
        }
        if (! empty($extracted)) {
            $noteParts[] = 'Extracted Data: '.json_encode($extracted, JSON_UNESCAPED_UNICODE);
        }

        try {
            $resp = Http::timeout(6)
                ->acceptJson()
                ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                ->post($crmUrl, [
                    'name' => $extracted['owner_name'] ?? $call->contact_name ?: 'Turf Contact',
                    'mobile' => $mobile10,
                    'company' => $extracted['turf_name'] ?? null,
                    'city' => $extracted['city'] ?? null,
                    'source' => 'CallingAgent 4G Voice AI (turf.infoleena.com)',
                    'category' => $category,
                    'notes' => implode("\n", $noteParts),
                ]);

            if ($resp->successful()) {
                $updates = ['crm_synced' => true];
                if (($extId = (int) $resp->json('client_id')) > 0 && ! $call->crm_client_id) {
                    $updates['crm_client_id'] = $extId;
                }
                $call->update($updates);
                app(InfoleenaCrmService::class)->flushShortCaches();

                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('CRM Voice Call sync warning: '.$e->getMessage());
        }

        return false;
    }

    protected function mapToTurfBotLanguageCode(string $language): string
    {
        $l = strtolower($language);

        return match (true) {
            str_contains($l, 'hindi') || str_contains($l, 'hinglish') => 'hi',
            str_contains($l, 'marathi') => 'mr',
            str_contains($l, 'gujarati') => 'gu',
            str_contains($l, 'tamil') => 'ta',
            str_contains($l, 'telugu') => 'te',
            str_contains($l, 'kannada') => 'kn',
            str_contains($l, 'bengali') => 'bn',
            str_contains($l, 'malayalam') => 'ml',
            str_contains($l, 'punjabi') => 'pa',
            default => 'en',
        };
    }
}
