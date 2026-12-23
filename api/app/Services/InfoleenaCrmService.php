<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\Contact;
use App\Models\CrmClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InfoleenaCrmService
{
    public function baseUrl(): string
    {
        $setting = AiSetting::current();

        return rtrim((string) ($setting->crm_base_url ?: config('services.crm.base_url') ?: 'https://crm.infoleena.com'), '/');
    }

    public function normalizePhone(?string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $rawPhone);
        if ($digits === '') {
            return '';
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        return strlen($digits) > 10 ? substr($digits, -10) : $digits;
    }

    public function isConfigured(): bool
    {
        $setting = AiSetting::current();

        return ! empty($setting->crm_api_token)
            || ! empty(config('services.crm.token'))
            || (! empty(config('services.crm.login')) && ! empty(config('services.crm.password')));
    }

    /**
     * Authenticate against POST https://crm.infoleena.com/api/login and persist the Sanctum token.
     */
    public function authenticate(string $login, string $password, ?string $customBaseUrl = null): string
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($customBaseUrl ?: $this->baseUrl()), '/');

        $resp = Http::timeout(12)
            ->acceptJson()
            ->post("{$baseUrl}/api/login", [
                'login' => trim($login),
                'password' => $password,
                'device_name' => 'calling-agent-platform',
            ]);

        if (! $resp->successful() || empty($resp->json('token'))) {
            $errMsg = $resp->json('message')
                ?? data_get($resp->json(), 'errors.login.0')
                ?? ("CRM login failed with HTTP {$resp->status()}");
            throw new \RuntimeException((string) $errMsg);
        }

        $token = (string) $resp->json('token');

        $setting->update([
            'crm_base_url' => $baseUrl,
            'crm_api_login' => trim($login),
            'crm_api_token' => $token,
        ]);

        return $token;
    }

    public function resolveToken(bool $forceRefresh = false): ?string
    {
        $setting = AiSetting::current();

        if (! $forceRefresh) {
            $existing = trim((string) ($setting->crm_api_token ?: config('services.crm.token') ?: ''));
            if ($existing !== '') {
                return $existing;
            }
        }

        $login = trim((string) ($setting->crm_api_login ?: config('services.crm.login') ?: ''));
        $password = (string) (config('services.crm.password') ?: '');

        if ($login !== '' && $password !== '') {
            return $this->authenticate($login, $password);
        }

        return null;
    }

    /**
     * Pull all clients from https://crm.infoleena.com/api/clients and sync them into crm_clients.
     */
    public function syncClients(bool $removeLocalUnsynced = false): array
    {
        $token = $this->resolveToken();
        if (! $token) {
            throw new \RuntimeException('crm.infoleena.com API credentials are not connected yet. Enter your CRM login & password to connect.');
        }

        $baseUrl = $this->baseUrl();
        $page = 1;
        $lastPage = 1;
        $created = 0;
        $updated = 0;
        $syncedExternalIds = [];

        do {
            $resp = Http::timeout(15)
                ->acceptJson()
                ->withToken($token)
                ->get("{$baseUrl}/api/clients", [
                    'per_page' => 100,
                    'page' => $page,
                ]);

            if ($resp->status() === 401) {
                $token = $this->resolveToken(forceRefresh: true);
                if (! $token) {
                    throw new \RuntimeException('crm.infoleena.com API token expired. Please reconnect your CRM account.');
                }
                $resp = Http::timeout(15)
                    ->acceptJson()
                    ->withToken($token)
                    ->get("{$baseUrl}/api/clients", [
                        'per_page' => 100,
                        'page' => $page,
                    ]);
            }

            if (! $resp->successful()) {
                throw new \RuntimeException("crm.infoleena.com returned HTTP {$resp->status()} while fetching clients.");
            }

            $paginator = $resp->json('clients') ?: [];
            $rows = $paginator['data'] ?? [];
            $lastPage = max(1, (int) ($paginator['last_page'] ?? 1));

            foreach ($rows as $remote) {
                $extId = (int) ($remote['id'] ?? 0);
                $normPhone = $this->normalizePhone($remote['mobile'] ?? $remote['whatsapp_number'] ?? '');
                if ($extId <= 0 || $normPhone === '') {
                    continue;
                }

                $syncedExternalIds[] = $extId;

                $crmStatusName = (string) (data_get($remote, 'status.name') ?: 'New');
                $crmStatusSlug = strtolower((string) (data_get($remote, 'status.slug') ?: 'new'));
                $crmSegment = strtolower((string) (data_get($remote, 'status.segment_type') ?: 'open'));
                $crmSourceName = data_get($remote, 'source.name');
                $categories = collect($remote['categories'] ?? [])
                    ->pluck('name')
                    ->filter()
                    ->values()
                    ->all();

                $accountStatus = match (true) {
                    $crmSegment === 'converted' || $crmStatusSlug === 'converted' => 'active',
                    $crmSegment === 'dnc' || ! empty($remote['do_not_contact']) => 'paused',
                    $crmSegment === 'lost' || $crmStatusSlug === 'lost' => 'churned',
                    default => 'onboarding',
                };

                $matchedContact = Contact::query()->where('phone', 'like', "%{$normPhone}")->first();

                $existing = CrmClient::query()->where('external_crm_id', $extId)->first()
                    ?? CrmClient::query()->whereNull('external_crm_id')->where('phone', 'like', "%{$normPhone}")->first();

                $payload = [
                    'external_crm_id' => $extId,
                    'contact_id' => $existing?->contact_id ?: $matchedContact?->id,
                    'name' => trim((string) ($remote['name'] ?? 'CRM Client')),
                    'phone' => $normPhone,
                    'whatsapp_number' => $this->normalizePhone($remote['whatsapp_number'] ?? '') ?: $normPhone,
                    'email' => ! empty($remote['email']) ? trim((string) $remote['email']) : ($existing?->email),
                    'company_name' => ! empty($remote['company']) ? trim((string) $remote['company']) : ($existing?->company_name ?: trim((string) ($remote['name'] ?? ''))),
                    'city' => ! empty($remote['city']) ? trim((string) $remote['city']) : ($existing?->city),
                    'account_status' => $accountStatus,
                    'crm_status' => $crmStatusName,
                    'crm_source' => $crmSourceName ?: ($existing?->crm_source),
                    'crm_categories' => ! empty($categories) ? $categories : ($existing?->crm_categories),
                    'interest_rating' => (int) ($remote['interest_rating'] ?? 0),
                    'conversion_score' => (int) ($remote['conversion_score'] ?? 0),
                    'conversion_band' => (string) ($remote['conversion_band'] ?? 'Cold'),
                    'notes' => ! empty($remote['notes']) ? (string) $remote['notes'] : ($existing?->notes),
                    'onboarded_at' => ! empty($remote['converted_at'])
                        ? Carbon::parse($remote['converted_at'])
                        : (! empty($remote['created_at']) ? Carbon::parse($remote['created_at']) : ($existing?->onboarded_at ?: now())),
                    'last_called_at' => ! empty($remote['last_contacted_at'])
                        ? Carbon::parse($remote['last_contacted_at'])
                        : $existing?->last_called_at,
                    'next_follow_up_at' => ! empty($remote['next_follow_up_at'])
                        ? Carbon::parse($remote['next_follow_up_at'])
                        : null,
                    'crm_synced_at' => now(),
                ];

                if ($existing) {
                    $existing->update($payload);
                    $updated++;
                } else {
                    $payload['plan_tier'] = '30-Day Free Trial';
                    CrmClient::query()->create($payload);
                    $created++;
                }
            }

            $page++;
        } while ($page <= $lastPage);

        if ($removeLocalUnsynced && ! empty($syncedExternalIds)) {
            CrmClient::query()->whereNull('external_crm_id')->delete();
        }

        AiSetting::current()->update(['crm_last_synced_at' => now()]);

        return [
            'total_remote' => count($syncedExternalIds),
            'created' => $created,
            'updated' => $updated,
            'total_local' => CrmClient::count(),
        ];
    }

    /**
     * Log a completed AI Voice Call directly into POST https://crm.infoleena.com/api/clients/{id}/communications
     * so crm.infoleena.com timeline, interest rating, and conversion score update automatically.
     */
    public function logCallCommunication(CallLog $call): bool
    {
        $normPhone = $this->normalizePhone($call->phone_number);
        $client = $call->crmClient
            ?? ($normPhone !== '' ? CrmClient::query()->where('phone', 'like', "%{$normPhone}")->first() : null);

        if (! $client || ! $client->external_crm_id) {
            return false;
        }

        $token = $this->resolveToken();
        if (! $token) {
            return false;
        }

        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $summaryLines = array_filter([
            '[AI 4G Voice Call — '.strtoupper($call->workflow_type ?: 'general').']',
            $call->summary ? 'Summary: '.$call->summary : null,
            $call->language ? 'Language: '.$call->language : null,
            ! empty($extracted) ? 'Captured Details: '.json_encode($extracted, JSON_UNESCAPED_UNICODE) : null,
        ]);

        $rating = match ($call->outcome) {
            'interested' => 8,
            'callback_requested' => 6,
            'completed' => 5,
            'not_interested' => 2,
            default => 4,
        };

        try {
            $resp = Http::timeout(8)
                ->acceptJson()
                ->withToken($token)
                ->post($this->baseUrl()."/api/clients/{$client->external_crm_id}/communications", [
                    'channel' => 'call',
                    'direction' => $call->direction === 'inbound' ? 'inbound' : 'outbound',
                    'summary' => implode("\n", $summaryLines) ?: 'Completed AI voice call.',
                    'outcome' => $call->outcome ?: 'completed',
                    'response_rating' => $rating,
                    'duration_seconds' => (int) $call->duration_seconds,
                ]);

            if ($resp->successful()) {
                $scores = $resp->json('client_scores') ?: [];
                $client->update([
                    'interest_rating' => (int) ($scores['interest_rating'] ?? $client->interest_rating),
                    'conversion_score' => (int) ($scores['conversion_score'] ?? $client->conversion_score),
                    'conversion_band' => (string) ($scores['conversion_band'] ?? $client->conversion_band),
                    'last_called_at' => now(),
                    'crm_synced_at' => now(),
                ]);
                $call->update([
                    'crm_client_id' => $client->id,
                    'crm_synced' => true,
                ]);

                return true;
            }
        } catch (\Throwable $e) {
            Log::warning('crm.infoleena.com communication log failed: '.$e->getMessage());
        }

        return false;
    }
}
