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
        if (strlen($digits) > 10) {
            return substr($digits, -10);
        }

        return $digits;
    }

    /**
     * Fetch live platform config, listed turfs, and caller's WhatsApp onboarding session status from turf.infoleena.com.
     */
    public function buildLiveCallerBriefing(string $rawPhone): string
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($setting->turf_api_base_url ?: 'https://turf.infoleena.com'), '/');
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        $mobile10 = $this->normalizeTenDigit($rawPhone);

        $lines = [
            "Platform: turf.infoleena.com (Operated by LEENA IT SOLUTIONS, Support: +91 9769409405 / leenaadam28@gmail.com)",
        ];

        // 1. Cached platform config & listed turfs (5 min TTL)
        $platformSnap = Cache::remember('turf_infoleena_live_snapshot', 300, function () use ($baseUrl) {
            $snap = ['min_slots' => 2, 'search_km' => 25, 'turf_names' => []];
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
                        foreach (array_slice($list, 0, 12) as $t) {
                            if (! empty($t['name'])) {
                                $snap['turf_names'][] = $t['name'];
                            }
                        }
                    }
                }
            } catch (\Throwable) {
            }

            return $snap;
        });

        $lines[] = "Live Platform Rules: Minimum {$platformSnap['min_slots']} slots per booking, {$platformSnap['search_km']} km discovery radius.";
        if (! empty($platformSnap['turf_names'])) {
            $lines[] = 'Currently Live Venues on turf.infoleena.com: '.implode(', ', $platformSnap['turf_names']);
        }

        // 2. Live caller onboarding status lookup on turf.infoleena.com
        if (strlen($mobile10) === 10 && $webhookKey !== '') {
            try {
                $st = Http::timeout(4)
                    ->acceptJson()
                    ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                    ->get("{$baseUrl}/api/webhooks/whatsapp-onboarding/status/{$mobile10}");

                if ($st->successful() && $st->json('has_session')) {
                    $status = $st->json('status', 'active');
                    $step = $st->json('step', 'unknown');
                    $turfId = $st->json('turf_id');
                    $lines[] = "Caller Live Onboarding Session on turf.infoleena.com: ACTIVE (status={$status}, current_step={$step}"
                        .($turfId ? ", registered_turf_id=#{$turfId}" : ', turf not submitted yet').').';
                } else {
                    $lines[] = 'Caller Live Onboarding Session on turf.infoleena.com: No existing onboarding session yet for this mobile number.';
                }
            } catch (\Throwable) {
            }
        }

        return implode("\n", $lines);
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
                'message' => $json['message'] ?? ($ok ? 'WhatsApp Onboarding Bot triggered on turf.infoleena.com.' : "HTTP {$resp->status()} from turf.infoleena.com"),
            ];
        } catch (\Throwable $e) {
            Log::warning('Turf direct WhatsApp invite error: '.$e->getMessage());

            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Trigger the official WhatsApp Turf Onboarding Bot on turf.infoleena.com for a turf owner.
     */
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
            $call->update(['whatsapp_invite_sent' => true]);
        }

        return $result;
    }

    /**
     * Push voice call lead, onboarding profile, or support escalation to crm.infoleena.com.
     */
    public function syncCallToCrm(CallLog $call): bool
    {
        // If this call matches an existing synced crm.infoleena.com Client, log directly to /api/clients/{id}/communications
        if (app(InfoleenaCrmService::class)->logCallCommunication($call)) {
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
                $call->update(['crm_synced' => true]);
                if (($extId = (int) $resp->json('client_id')) > 0 && $call->crmClient && ! $call->crmClient->external_crm_id) {
                    $call->crmClient->update(['external_crm_id' => $extId, 'crm_synced_at' => now()]);
                }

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
