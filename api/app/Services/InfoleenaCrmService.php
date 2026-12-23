<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\CallLog;
use App\Models\VoiceAgent;
use App\Support\IndianLanguages;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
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

    public function authenticate(string $login, string $password, ?string $customBaseUrl = null): string
    {
        $setting = AiSetting::current();
        $baseUrl = rtrim((string) ($customBaseUrl ?: $this->baseUrl()), '/');

        $resp = Http::timeout(12)
            ->acceptJson()
            ->post("{$baseUrl}/api/login", [
                'login' => trim($login),
                'password' => $password,
                'device_name' => 'calling-agent-live-crm',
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
            'crm_last_synced_at' => now(),
            'crm_followup_cursor_at' => $setting->crm_followup_cursor_at ?: now(),
        ]);

        $this->flushShortCaches();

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

    protected function crmRequest(string $method, string $path, array $data = []): ?Response
    {
        try {
            $token = $this->resolveToken();
            if (! $token) {
                return null;
            }

            $url = $this->baseUrl().'/'.ltrim($path, '/');
            $send = function (string $tok) use ($method, $url, $data): Response {
                /** @var PendingRequest $req */
                $req = Http::timeout(12)->acceptJson()->withToken($tok);

                return match (strtoupper($method)) {
                    'GET' => $req->get($url, $data),
                    'POST' => $req->post($url, $data),
                    'PUT' => $req->put($url, $data),
                    'DELETE' => $req->delete($url, $data),
                    default => $req->get($url, $data),
                };
            };

            $resp = $send($token);
            if ($resp->status() === 401) {
                $refreshed = $this->resolveToken(forceRefresh: true);
                if ($refreshed) {
                    $resp = $send($refreshed);
                }
            }

            return $resp;
        } catch (\Throwable $e) {
            Log::warning("InfoleenaCrmService [{$method} {$path}] failed: ".$e->getMessage());

            return null;
        }
    }

    public function flushShortCaches(): void
    {
        Cache::forget('crm_infoleena_total_clients_count');
        Cache::forget('crm_infoleena_masters');
    }

    /**
     * Fast cached count of live clients on crm.infoleena.com for Command Center KPI display.
     */
    public function totalClientsCount(): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        return (int) Cache::remember('crm_infoleena_total_clients_count', 60, function () {
            $resp = $this->crmRequest('GET', '/api/clients', ['per_page' => 5]);
            if ($resp && $resp->successful()) {
                return (int) data_get($resp->json(), 'clients.total', 0);
            }

            return 0;
        });
    }

    /**
     * Fetch live CRM Masters (Statuses, Sources, Categories) directly from crm.infoleena.com.
     */
    public function getMasters(): array
    {
        if (! $this->isConfigured()) {
            return ['statuses' => [], 'sources' => [], 'categories' => []];
        }

        return Cache::remember('crm_infoleena_masters', 180, function () {
            $statuses = $this->crmRequest('GET', '/api/statuses')?->json('statuses') ?? [];
            $sources = $this->crmRequest('GET', '/api/sources')?->json('sources') ?? [];
            $categories = $this->crmRequest('GET', '/api/categories')?->json('categories') ?? [];

            return [
                'statuses' => is_array($statuses) ? $statuses : [],
                'sources' => is_array($sources) ? $sources : [],
                'categories' => is_array($categories) ? $categories : [],
            ];
        });
    }

    /**
     * Live fetch of CRM clients directly from https://crm.infoleena.com/api/clients (zero local DB duplication).
     */
    public function fetchClients(array $filters = []): array
    {
        $query = array_filter([
            'per_page' => $filters['per_page'] ?? 100,
            'page' => $filters['page'] ?? 1,
            'search' => trim((string) ($filters['search'] ?? '')) ?: null,
            'conversion_band' => trim((string) ($filters['conversion_band'] ?? '')) ?: null,
            'status_id' => ! empty($filters['status_id']) ? (int) $filters['status_id'] : null,
            'source_id' => ! empty($filters['source_id']) ? (int) $filters['source_id'] : null,
            'sort_by' => $filters['sort_by'] ?? 'latest',
        ], fn ($v) => $v !== null && $v !== '');

        $resp = $this->crmRequest('GET', '/api/clients', $query);
        if (! $resp || ! $resp->successful()) {
            return ['total' => 0, 'items' => [], 'error' => $resp ? "HTTP {$resp->status()}" : 'Unable to reach crm.infoleena.com'];
        }

        $paginator = $resp->json('clients') ?: [];
        $items = collect($paginator['data'] ?? [])->map(fn (array $c) => $this->normalizeRemoteClient($c))->values()->all();
        $total = (int) ($paginator['total'] ?? count($items));

        Cache::put('crm_infoleena_total_clients_count', $total, 60);

        return [
            'total' => $total,
            'items' => $items,
            'error' => null,
        ];
    }

    public function getClient(int $crmClientId): ?array
    {
        $resp = $this->crmRequest('GET', "/api/clients/{$crmClientId}");
        if ($resp && $resp->successful() && is_array($c = $resp->json('client'))) {
            return $this->normalizeRemoteClient($c);
        }

        return null;
    }

    public function findClientByPhone(string $rawPhone): ?array
    {
        $norm = $this->normalizePhone($rawPhone);
        if (strlen($norm) !== 10) {
            return null;
        }

        $resp = $this->crmRequest('POST', '/api/clients/check-duplicate', ['mobile' => $norm]);
        if ($resp && $resp->successful() && $resp->json('duplicate') && is_array($c = $resp->json('client'))) {
            return $c;
        }

        return null;
    }

    /**
     * Create or update a client directly on crm.infoleena.com (used by +Add Client, Contact->Client, Lead->Client).
     */
    public function upsertClientInCrm(array $payload, ?int $editingCrmId = null): ?int
    {
        $normPhone = $this->normalizePhone($payload['mobile'] ?? $payload['phone'] ?? '');
        if (strlen($normPhone) !== 10) {
            return null;
        }

        if ($editingCrmId) {
            $resp = $this->crmRequest('PUT', "/api/clients/{$editingCrmId}", array_filter([
                'name' => $payload['name'] ?? null,
                'company' => $payload['company'] ?? null,
                'mobile' => $normPhone,
                'whatsapp_number' => $normPhone,
                'email' => $payload['email'] ?? null,
                'city' => $payload['city'] ?? null,
                'status_id' => ! empty($payload['status_id']) ? (int) $payload['status_id'] : null,
                'source_id' => ! empty($payload['source_id']) ? (int) $payload['source_id'] : null,
                'notes' => $payload['notes'] ?? null,
            ], fn ($v) => $v !== null));

            $this->flushShortCaches();

            return ($resp && $resp->successful()) ? $editingCrmId : null;
        }

        // Check if client already exists on crm.infoleena.com by mobile
        $existing = $this->findClientByPhone($normPhone);
        if ($existing && ! empty($existing['id'])) {
            return (int) $existing['id'];
        }

        // Otherwise ingest cleanly via lead-intake webhook or POST /api/clients
        $setting = AiSetting::current();
        $webhookKey = trim((string) ($setting->turf_webhook_key ?: 'lits_crm_intake_2026'));
        try {
            $intake = Http::timeout(8)
                ->acceptJson()
                ->withHeaders(['X-CRM-Webhook-Key' => $webhookKey])
                ->post($this->baseUrl().'/api/webhooks/lead-intake', [
                    'name' => $payload['name'] ?? 'Turf Partner',
                    'company' => $payload['company'] ?? null,
                    'mobile' => $normPhone,
                    'email' => $payload['email'] ?? null,
                    'city' => $payload['city'] ?? null,
                    'source' => $payload['source'] ?? 'CallingAgent Voice AI',
                    'category' => $payload['category'] ?? 'Turf Booking',
                    'notes' => $payload['notes'] ?? null,
                ]);

            if ($intake->successful() && ($cid = (int) $intake->json('client_id')) > 0) {
                $this->flushShortCaches();

                return $cid;
            }
        } catch (\Throwable) {
        }

        $resp = $this->crmRequest('POST', '/api/clients', array_filter([
            'name' => $payload['name'] ?? 'Turf Partner',
            'company' => $payload['company'] ?? null,
            'mobile' => $normPhone,
            'whatsapp_number' => $normPhone,
            'email' => $payload['email'] ?? null,
            'city' => $payload['city'] ?? null,
            'status_id' => ! empty($payload['status_id']) ? (int) $payload['status_id'] : null,
            'source_id' => ! empty($payload['source_id']) ? (int) $payload['source_id'] : null,
            'notes' => $payload['notes'] ?? null,
        ], fn ($v) => $v !== null));

        $this->flushShortCaches();

        return ($resp && $resp->successful()) ? (int) data_get($resp->json(), 'client.id') : null;
    }

    public function deleteClientInCrm(int $crmClientId): bool
    {
        $resp = $this->crmRequest('DELETE', "/api/clients/{$crmClientId}");
        $this->flushShortCaches();

        return (bool) ($resp && $resp->successful());
    }

    /**
     * Send a WhatsApp or SMS message directly to a CRM client via crm.infoleena.com (/api/clients/{id}/send-message).
     */
    public function sendMessageToClient(int $crmClientId, string $body, string $channel = 'whatsapp'): bool
    {
        $resp = $this->crmRequest('POST', "/api/clients/{$crmClientId}/send-message", [
            'channel' => $channel,
            'body' => $body,
        ]);

        return (bool) ($resp && $resp->successful() && $resp->json('status') !== false);
    }

    /**
     * Return max follow-up attempts (3 to 5) allowed for a CRM client's conversion segment before marking Churned.
     */
    public function maxFollowUpsForSegment(?string $conversionBand): int
    {
        $setting = AiSetting::current();

        return match (ucfirst(strtolower(trim((string) $conversionBand)))) {
            'Hot' => max(1, (int) ($setting->hot_max_followups ?: 5)),
            'Warm' => max(1, (int) ($setting->warm_max_followups ?: 4)),
            default => max(1, (int) ($setting->cold_max_followups ?: 3)),
        };
    }

    /**
     * Update a client's pipeline status on crm.infoleena.com by slug ('lost', 'converted', 'do-not-contact', 'interested').
     */
    public function updateClientStatusBySlug(int $crmClientId, string $slug, ?string $timelineNote = null): bool
    {
        $masters = $this->getMasters();
        $matched = collect($masters['statuses'] ?? [])->first(
            fn ($st) => strtolower((string) ($st['slug'] ?? '')) === strtolower($slug)
                || strtolower((string) ($st['name'] ?? '')) === strtolower($slug)
        );

        $fallbackIds = [
            'new' => 1,
            'contacted' => 2,
            'interested' => 3,
            'follow-up' => 4,
            'not-interested' => 5,
            'converted' => 6,
            'lost' => 7,
            'do-not-contact' => 8,
        ];

        $statusId = (int) ($matched['id'] ?? ($fallbackIds[strtolower($slug)] ?? 0));
        if ($statusId <= 0) {
            return false;
        }

        $resp = $this->crmRequest('PUT', "/api/clients/{$crmClientId}", [
            'status_id' => $statusId,
        ]);

        if ($timelineNote) {
            $this->logInteraction($crmClientId, [
                'channel' => 'call',
                'direction' => 'outbound',
                'outcome' => $slug,
                'response_rating' => $slug === 'converted' ? 9 : 0,
                'summary' => $timelineNote,
            ]);
        }

        $this->flushShortCaches();

        return (bool) ($resp && $resp->successful());
    }

    /**
     * Fetch a client's live interaction history (calls, WhatsApp, SMS, meetings) from crm.infoleena.com.
     */
    public function getClientCommunications(int $crmClientId): array
    {
        $resp = $this->crmRequest('GET', "/api/clients/{$crmClientId}/communications", ['per_page' => 30]);
        if ($resp && $resp->successful()) {
            return data_get($resp->json(), 'communications.data', []) ?: [];
        }

        return [];
    }

    /**
     * Log an interaction (call, WhatsApp, SMS, meeting, visit) directly onto crm.infoleena.com,
     * optionally chaining a next_follow_up_at timestamp.
     */
    public function logInteraction(int $crmClientId, array $payload): ?array
    {
        $resp = $this->crmRequest('POST', "/api/clients/{$crmClientId}/communications", $payload);
        if ($resp && $resp->successful()) {
            return $resp->json();
        }

        return null;
    }

    /**
     * Fetch follow-ups for the selected scope ('today', 'overdue', 'upcoming', 'completed')
     * along with live counts across all four scopes concurrently from crm.infoleena.com.
     */
    public function fetchFollowUpsWithCounts(string $activeScope = 'today', ?string $channel = null): array
    {
        $validScopes = ['today', 'overdue', 'upcoming', 'completed'];
        $scope = in_array($activeScope, $validScopes, true) ? $activeScope : 'today';
        $empty = [
            'scope' => $scope,
            'items' => [],
            'counts' => ['today' => 0, 'overdue' => 0, 'upcoming' => 0, 'completed' => 0],
        ];

        try {
            $token = $this->resolveToken();
            if (! $token) {
                return $empty;
            }

            $baseUrl = $this->baseUrl();
            $responses = Http::pool(function (Pool $pool) use ($validScopes, $scope, $channel, $token, $baseUrl) {
                $reqs = [];
                foreach ($validScopes as $sc) {
                    $reqs[$sc] = $pool->as($sc)
                        ->timeout(10)
                        ->acceptJson()
                        ->withToken($token)
                        ->get("{$baseUrl}/api/follow-ups", array_filter([
                            'scope' => $sc,
                            'channel' => $channel,
                            'per_page' => $sc === $scope ? 50 : 1,
                        ]));
                }

                return $reqs;
            });

            $counts = ['today' => 0, 'overdue' => 0, 'upcoming' => 0, 'completed' => 0];
            $items = [];

            foreach ($validScopes as $sc) {
                $r = $responses[$sc] ?? null;
                if ($r instanceof Response && $r->successful()) {
                    $counts[$sc] = (int) data_get($r->json(), 'follow_ups.total', 0);
                    if ($sc === $scope) {
                        $items = data_get($r->json(), 'follow_ups.data', []) ?: [];
                    }
                }
            }

            return [
                'scope' => $scope,
                'items' => $items,
                'counts' => $counts,
            ];
        } catch (\Throwable $e) {
            Log::warning('InfoleenaCrmService fetchFollowUpsWithCounts failed: '.$e->getMessage());

            return $empty;
        }
    }

    /**
     * Fetch pending or due follow-ups directly from crm.infoleena.com.
     */
    public function fetchFollowUps(string $scope = 'pending', ?string $channel = 'call', int $perPage = 50): array
    {
        $resp = $this->crmRequest('GET', '/api/follow-ups', array_filter([
            'scope' => $scope,
            'channel' => $channel,
            'per_page' => $perPage,
        ]));

        if ($resp && $resp->successful()) {
            return data_get($resp->json(), 'follow_ups.data', []) ?: [];
        }

        return [];
    }

    public function getClientFollowUps(int $crmClientId): array
    {
        $resp = $this->crmRequest('GET', "/api/clients/{$crmClientId}/follow-ups");
        if ($resp && $resp->successful()) {
            return $resp->json('follow_ups') ?: [];
        }

        return [];
    }

    /**
     * Create a new call follow-up on crm.infoleena.com AND arm CallingAgent to auto-dial at due_at!
     */
    public function scheduleCallFollowUp(
        int $crmClientId,
        string $clientName,
        string $rawPhone,
        Carbon $dueAt,
        string $purpose,
        ?int $voiceAgentId = null,
        ?string $remarks = null,
        ?int $initiatedBy = null,
        ?string $language = null
    ): array {
        $normPhone = $this->normalizePhone($rawPhone);
        $crmFollowUpId = null;

        $resp = $this->crmRequest('POST', "/api/clients/{$crmClientId}/follow-ups", [
            'due_at' => $dueAt->timezone('Asia/Kolkata')->toIso8601String(),
            'channel' => 'call',
            'purpose' => $purpose,
            'remarks' => $remarks,
        ]);

        if ($resp && $resp->successful()) {
            $crmFollowUpId = (int) data_get($resp->json(), 'follow_up.id');
        }

        $call = $this->armScheduledCallLog(
            crmClientId: $crmClientId,
            crmFollowUpId: $crmFollowUpId ?: null,
            clientName: $clientName,
            phone: $normPhone ?: $rawPhone,
            dueAt: $dueAt,
            purpose: $purpose,
            remarks: $remarks,
            voiceAgentId: $voiceAgentId,
            initiatedBy: $initiatedBy,
            language: $language
        );

        return [
            'crm_followup_id' => $crmFollowUpId,
            'scheduled_call' => $call,
        ];
    }

    /**
     * Reschedule an existing CRM follow-up on crm.infoleena.com AND update/arm the auto-dial CallLog for the new time!
     */
    public function rescheduleCallFollowUp(
        int $followUpId,
        Carbon $newDueAt,
        ?string $remarks = null,
        ?int $crmClientId = null,
        ?string $clientName = null,
        ?string $rawPhone = null,
        ?string $purpose = null,
        ?int $voiceAgentId = null,
        ?int $initiatedBy = null
    ): array {
        $newFollowUpId = $followUpId;

        $resp = $this->crmRequest('POST', "/api/follow-ups/{$followUpId}/reschedule", array_filter([
            'due_at' => $newDueAt->timezone('Asia/Kolkata')->toIso8601String(),
            'remarks' => $remarks,
        ], fn ($v) => $v !== null));

        if ($resp && $resp->successful()) {
            $fu = $resp->json('follow_up') ?: [];
            $newFollowUpId = (int) ($fu['id'] ?? $followUpId);
            $crmClientId = $crmClientId ?: (int) ($fu['client_id'] ?? 0);
            $purpose = $purpose ?: (string) ($fu['purpose'] ?? 'Rescheduled CRM Call');
        }

        // Cancel or retarget any existing un-dialed CallLog tied to the old followUpId
        $existingScheduled = CallLog::query()
            ->where('crm_followup_id', $followUpId)
            ->whereIn('status', ['scheduled', 'queued'])
            ->first();

        if ($existingScheduled) {
            $existingScheduled->update([
                'crm_followup_id' => $newFollowUpId,
                'status' => $newDueAt->lte(now()) ? 'queued' : 'scheduled',
                'scheduled_for' => $newDueAt,
                'context_notes' => trim("RESCHEDULED CRM CALL: {$purpose}".($remarks ? " | Notes: {$remarks}" : '')),
            ]);

            return [
                'crm_followup_id' => $newFollowUpId,
                'scheduled_call' => $existingScheduled,
            ];
        }

        // Resolve client details from CRM if not passed in
        if ($crmClientId && (! $rawPhone || ! $clientName)) {
            $remoteClient = $this->getClient($crmClientId);
            $clientName = $clientName ?: ($remoteClient['name'] ?? 'CRM Client');
            $rawPhone = $rawPhone ?: ($remoteClient['phone'] ?? '');
        }

        $call = null;
        if ($rawPhone) {
            $call = $this->armScheduledCallLog(
                crmClientId: $crmClientId,
                crmFollowUpId: $newFollowUpId,
                clientName: $clientName ?: 'CRM Client',
                phone: $this->normalizePhone($rawPhone) ?: $rawPhone,
                dueAt: $newDueAt,
                purpose: $purpose ?: 'Rescheduled CRM Call',
                remarks: $remarks,
                voiceAgentId: $voiceAgentId,
                initiatedBy: $initiatedBy
            );
        }

        return [
            'crm_followup_id' => $newFollowUpId,
            'scheduled_call' => $call,
        ];
    }

    public function completeFollowUp(int $followUpId, array $payload = []): bool
    {
        $resp = $this->crmRequest('POST', "/api/follow-ups/{$followUpId}/complete", $payload);

        return (bool) ($resp && $resp->successful());
    }

    /**
     * Called inside BridgeController::heartbeat() so due scheduled calls AND newly rescheduled
     * follow-ups created inside crm.infoleena.com automatically trigger the 4G VoLTE AI dialer on time!
     */
    public function dispatchDueScheduledCalls(): void
    {
        // 1. Promote any local scheduled CallLog whose scheduled_for timestamp has arrived
        CallLog::query()
            ->where('direction', 'outbound')
            ->where('status', 'scheduled')
            ->where('should_hangup', false)
            ->whereNotNull('scheduled_for')
            ->where('scheduled_for', '<=', now())
            ->update(['status' => 'queued']);

        // 2. Poll crm.infoleena.com at most once every 25s for due call follow-ups created/rescheduled since cursor
        $setting = AiSetting::current();
        if (! $setting->crm_auto_dial_followups || ! $this->isConfigured()) {
            return;
        }

        if (! Cache::add('crm_due_followups_poll_lock', 1, 25)) {
            return;
        }

        if (! $setting->crm_followup_cursor_at) {
            $setting->update(['crm_followup_cursor_at' => now()]);

            return;
        }

        $cursor = $setting->crm_followup_cursor_at;
        $resp = $this->crmRequest('GET', '/api/follow-ups/today');
        if (! $resp || ! $resp->successful()) {
            return;
        }

        $candidates = array_merge(
            $resp->json('today') ?: [],
            $resp->json('overdue') ?: []
        );

        foreach ($candidates as $fu) {
            if (($fu['channel'] ?? '') !== 'call' || ($fu['status'] ?? '') !== 'pending') {
                continue;
            }

            $fuId = (int) ($fu['id'] ?? 0);
            if ($fuId <= 0 || empty($fu['due_at'])) {
                continue;
            }

            $dueAt = Carbon::parse($fu['due_at']);
            $createdAt = ! empty($fu['created_at']) ? Carbon::parse($fu['created_at']) : $dueAt;

            // Only auto-dial follow-ups created or rescheduled AFTER cursor whose due_at has arrived!
            if ($createdAt->lt($cursor) || $dueAt->gt(now())) {
                continue;
            }

            if (CallLog::query()->where('crm_followup_id', $fuId)->exists()) {
                continue;
            }

            $clientData = $fu['client'] ?? [];
            $phone = $this->normalizePhone($clientData['mobile'] ?? $clientData['whatsapp_number'] ?? '');
            if (strlen($phone) !== 10) {
                continue;
            }

            $this->armScheduledCallLog(
                crmClientId: (int) ($fu['client_id'] ?? ($clientData['id'] ?? 0)) ?: null,
                crmFollowUpId: $fuId,
                clientName: (string) ($clientData['name'] ?? 'CRM Client'),
                phone: $phone,
                dueAt: now(),
                purpose: (string) ($fu['purpose'] ?? 'Scheduled CRM Follow-up Call'),
                remarks: $fu['remarks'] ?? null
            );
        }
    }

    /**
     * Handle post-call CRM interaction logging, follow-up completion, autonomous AI call rescheduling
     * (busy, unreachable, network issue, not interested), AND 3-to-5 per-segment follow-up cap -> Auto-Churn!
     */
    public function syncCompletedCallAndMaybeReschedule(CallLog $call): ?CallLog
    {
        if ($call->outcome === 'cancelled') {
            return null;
        }

        $extracted = is_array($call->extracted_data) ? $call->extracted_data : [];
        $crmClientId = $call->crm_client_id;
        $normPhone = $this->normalizePhone($call->phone_number);

        if (! $crmClientId && $this->isConfigured() && strlen($normPhone) === 10) {
            $matched = $this->findClientByPhone($normPhone);
            if ($matched && ! empty($matched['id'])) {
                $crmClientId = (int) $matched['id'];
                $call->update(['crm_client_id' => $crmClientId]);
            }
        }

        // Explicit Do-Not-Call opt-out: immediately mark DNC in CRM and never reschedule
        if ($call->outcome === 'do_not_call') {
            if ($crmClientId && $this->isConfigured()) {
                if ($call->crm_followup_id) {
                    $this->completeFollowUp($call->crm_followup_id, [
                        'log_communication' => false,
                        'remarks' => 'Caller requested Do Not Contact.',
                    ]);
                }
                $this->updateClientStatusBySlug($crmClientId, 'do-not-contact', '[AI Call] Caller explicitly requested Do Not Contact.');
                $call->update(['crm_synced' => true]);
            }

            return null;
        }

        // Determine if this call should be rescheduled:
        // 1) Busy / Callback Requested
        // 2) Unreachable / No Answer
        // 3) Network Issue / Hardware Drop
        // 4) Not Interested (gentle nurture follow-up up to segment's 3-5 limit)
        $rawReschedule = trim((string) ($extracted['reschedule_at'] ?? $extracted['callback_time'] ?? ''));
        $isBusyOrCallback = in_array($call->outcome, ['callback_requested', 'busy'], true) || $rawReschedule !== '';
        $isUnreachable = $call->status === 'no_answer' || in_array($call->outcome, ['unanswered', 'unreachable'], true);
        $isNetworkIssue = $call->status === 'failed' || in_array($call->outcome, ['failed', 'network_issue'], true);
        $isNotInterested = $call->outcome === 'not_interested';

        $needsReschedule = $isBusyOrCallback || $isUnreachable || $isNetworkIssue || $isNotInterested;

        if ($needsReschedule) {
            // Determine client's conversion segment ('Cold' => 3, 'Warm' => 4, 'Hot' => 5)
            $remoteClient = ($crmClientId && $this->isConfigured()) ? $this->getClient($crmClientId) : null;
            $band = (string) ($remoteClient['conversion_band'] ?? 'Cold');
            $maxAttempts = $this->maxFollowUpsForSegment($band);

            // Count non-converting attempts for this client/phone so far
            $historyAttempts = CallLog::query()
                ->where('direction', 'outbound')
                ->where(function ($q) use ($crmClientId, $normPhone, $call) {
                    if ($crmClientId) {
                        $q->where('crm_client_id', $crmClientId);
                    } elseif ($normPhone !== '') {
                        $q->where('phone_number', 'like', "%{$normPhone}");
                    } else {
                        $q->whereKey($call->id);
                    }
                })
                ->whereIn('status', ['completed', 'no_answer', 'failed'])
                ->whereNotIn('outcome', ['interested', 'completed', 'cancelled'])
                ->count();

            $attemptNumber = max((int) $call->followup_attempt + 1, $historyAttempts);
            if ((int) $call->followup_attempt !== $attemptNumber) {
                $call->update(['followup_attempt' => $attemptNumber]);
            }

            // If we hit the segment's 3-5 follow-up cap without conversion -> Mark as Churned ('lost') in CRM!
            if ($attemptNumber >= $maxAttempts) {
                $churnSummary = "[Auto-Churned] Reached {$attemptNumber}/{$maxAttempts} follow-up attempts for {$band} segment without conversion (Last outcome: ".($call->outcome ?: $call->status).'). Marked as Churned/Lost.';

                if ($crmClientId && $this->isConfigured()) {
                    if ($call->crm_followup_id) {
                        $this->completeFollowUp($call->crm_followup_id, [
                            'log_communication' => false,
                            'remarks' => $churnSummary,
                        ]);
                    }
                    $this->updateClientStatusBySlug($crmClientId, 'lost', $churnSummary);
                }

                $call->update([
                    'onboarding_state' => 'churned',
                    'crm_synced' => true,
                ]);

                return null;
            }

            // Otherwise compute the optimal rescheduled IST timestamp by reason!
            $nowIst = now('Asia/Kolkata');
            if ($isBusyOrCallback) {
                $dueAt = $this->parseRescheduleTimeIst($rawReschedule);
                $reasonTag = 'Client Busy / Callback Requested';
                $rating = 6;
            } elseif ($isNetworkIssue) {
                $dueAt = $nowIst->copy()->addMinutes(30);
                $reasonTag = 'Network / Call Drop Issue (Quick Retry)';
                $rating = 4;
            } elseif ($isUnreachable) {
                $dueAt = $nowIst->hour < 17
                    ? $nowIst->copy()->addHours(3)
                    : $nowIst->copy()->addDay()->setTime(11, 0, 0);
                $reasonTag = 'Client Unreachable / No Answer';
                $rating = 0;
            } else {
                // Not Interested -> soft follow-up after 2 days at 11:30 AM IST
                $dueAt = $nowIst->copy()->addDays(2)->setTime(11, 30, 0);
                $reasonTag = 'Not Interested (Nurture Follow-Up)';
                $rating = 2;
            }

            $nextAttempt = $attemptNumber + 1;
            $customReason = trim((string) ($extracted['reschedule_reason'] ?? ''));
            $purpose = "Attempt #{$nextAttempt}/{$maxAttempts} ({$band}) — ".($customReason !== '' ? $customReason : $reasonTag);

            $summaryLines = array_filter([
                "[AI Auto-Rescheduled (#{$attemptNumber}/{$maxAttempts} {$band}) → {$dueAt->timezone('Asia/Kolkata')->format('d M Y, h:i A')} IST]",
                "Trigger: {$reasonTag}",
                $customReason !== '' ? "Detail: {$customReason}" : null,
                $call->summary ? "Summary: {$call->summary}" : null,
            ]);

            $newFollowUpId = null;

            if ($crmClientId && $this->isConfigured()) {
                if ($call->crm_followup_id) {
                    $resched = $this->crmRequest('POST', "/api/follow-ups/{$call->crm_followup_id}/reschedule", [
                        'due_at' => $dueAt->timezone('Asia/Kolkata')->toIso8601String(),
                        'remarks' => implode("\n", $summaryLines),
                    ]);
                    $newFollowUpId = (int) data_get($resched?->json(), 'follow_up.id');

                    $this->logInteraction($crmClientId, [
                        'channel' => 'call',
                        'direction' => $call->direction === 'inbound' ? 'inbound' : 'outbound',
                        'summary' => implode("\n", $summaryLines),
                        'outcome' => $call->outcome ?: $call->status,
                        'response_rating' => $rating,
                        'duration_seconds' => (int) $call->duration_seconds,
                    ]);
                } else {
                    $commRes = $this->logInteraction($crmClientId, [
                        'channel' => 'call',
                        'direction' => $call->direction === 'inbound' ? 'inbound' : 'outbound',
                        'summary' => implode("\n", $summaryLines),
                        'outcome' => $call->outcome ?: $call->status,
                        'response_rating' => $rating,
                        'duration_seconds' => (int) $call->duration_seconds,
                        'next_follow_up_at' => $dueAt->timezone('Asia/Kolkata')->toIso8601String(),
                        'follow_up_channel' => 'call',
                        'follow_up_purpose' => $purpose,
                    ]);
                    $newFollowUpId = (int) data_get($commRes, 'follow_up.id');
                }

                $call->update(['crm_synced' => true]);
            }

            return $this->armScheduledCallLog(
                crmClientId: $crmClientId,
                crmFollowUpId: $newFollowUpId ?: null,
                clientName: $call->contact_name ?: ($remoteClient['name'] ?? 'Client'),
                phone: $normPhone ?: $call->phone_number,
                dueAt: $dueAt,
                purpose: $purpose,
                remarks: "Previous call #{$call->id} ({$reasonTag}): {$call->summary}",
                voiceAgentId: $call->voice_agent_id,
                initiatedBy: $call->initiated_by,
                language: $call->language,
                contactId: $call->contact_id,
                followupAttempt: $attemptNumber
            );
        }

        // Standard positive/completed call logging back to crm.infoleena.com
        if (! $crmClientId || ! $this->isConfigured()) {
            return null;
        }

        if ($call->status === 'completed' && $call->answered_at) {
            $method = $call->preferred_onboarding_method ?: ($extracted['preferred_onboarding_method'] ?? null);
            $summaryLines = array_filter([
                '[AI 4G Voice Call — '.strtoupper($call->workflow_type ?: 'general').']',
                $method ? 'Preferred Onboarding Method: '.strtoupper((string) $method) : null,
                $call->onboarding_state ? 'Onboarding State: '.$call->onboarding_state : null,
                $call->summary ? 'Summary: '.$call->summary : null,
                $call->language ? 'Language: '.$call->language : null,
                ! empty($extracted) ? 'Captured Details: '.json_encode($extracted, JSON_UNESCAPED_UNICODE) : null,
            ]);
            $summaryText = implode("\n", $summaryLines) ?: 'Completed AI voice call.';

            $rating = match ($call->outcome) {
                'interested' => 8,
                'completed' => 7,
                default => 5,
            };

            if ($call->crm_followup_id) {
                $ok = $this->completeFollowUp($call->crm_followup_id, [
                    'log_communication' => true,
                    'remarks' => $summaryText,
                    'outcome' => $call->outcome ?: 'completed',
                    'response_rating' => $rating,
                    'duration_seconds' => (int) $call->duration_seconds,
                ]);
                if ($ok) {
                    $call->update(['crm_synced' => true]);

                    return null;
                }
            }

            $res = $this->logInteraction($crmClientId, [
                'channel' => 'call',
                'direction' => $call->direction === 'inbound' ? 'inbound' : 'outbound',
                'summary' => $summaryText,
                'outcome' => $call->outcome ?: 'completed',
                'response_rating' => $rating,
                'duration_seconds' => (int) $call->duration_seconds,
            ]);

            if ($res) {
                $call->update(['crm_synced' => true]);
            }
        }

        return null;
    }

    public function parseRescheduleTimeIst(string $raw): Carbon
    {
        $nowIst = now('Asia/Kolkata');
        $clean = trim($raw);

        if ($clean !== '') {
            try {
                $parsed = Carbon::parse($clean, 'Asia/Kolkata');
                if ($parsed->gt($nowIst->copy()->addMinutes(1))) {
                    return $parsed;
                }
            } catch (\Throwable) {
            }
        }

        // Default sensible fallback: +2 hours if before 7 PM IST, otherwise tomorrow 11:00 AM IST
        if ($nowIst->hour < 19) {
            return $nowIst->copy()->addHours(2);
        }

        return $nowIst->copy()->addDay()->setTime(11, 0, 0);
    }

    protected function armScheduledCallLog(
        ?int $crmClientId,
        ?int $crmFollowUpId,
        string $clientName,
        string $phone,
        Carbon $dueAt,
        string $purpose,
        ?string $remarks = null,
        ?int $voiceAgentId = null,
        ?int $initiatedBy = null,
        ?string $language = null,
        ?int $contactId = null,
        int $followupAttempt = 0
    ): CallLog {
        $agent = $voiceAgentId
            ? VoiceAgent::find($voiceAgentId)
            : (VoiceAgent::query()->where('workflow_type', 'onboarding')->where('is_active', true)->first()
                ?? VoiceAgent::query()->where('is_default', true)->first()
                ?? VoiceAgent::query()->where('is_active', true)->first());

        $isDueNow = $dueAt->lte(now());

        $resolvedLang = IndianLanguages::canonicalize($language)
            ?: IndianLanguages::recallForPhone($phone)
            ?: ($language ?: $agent?->language);

        return CallLog::query()->create([
            'voice_agent_id' => $agent?->id,
            'contact_id' => $contactId,
            'crm_client_id' => $crmClientId,
            'crm_followup_id' => $crmFollowUpId,
            'followup_attempt' => $followupAttempt,
            'initiated_by' => $initiatedBy,
            'direction' => 'outbound',
            'workflow_type' => $agent?->workflow_type ?? 'onboarding',
            'phone_number' => $phone,
            'contact_name' => $clientName,
            'language' => $resolvedLang,
            'context_notes' => trim("SCHEDULED CRM FOLLOW-UP: {$purpose}".($remarks ? " | {$remarks}" : '')),
            'status' => $isDueNow ? 'queued' : 'scheduled',
            'scheduled_for' => $dueAt,
            'outcome' => 'ongoing',
        ]);
    }

    protected function normalizeRemoteClient(array $remote): array
    {
        $normPhone = $this->normalizePhone($remote['mobile'] ?? $remote['whatsapp_number'] ?? '');

        return [
            'id' => (int) ($remote['id'] ?? 0),
            'name' => (string) ($remote['name'] ?? 'CRM Client'),
            'company' => $remote['company'] ?? null,
            'phone' => $normPhone ?: (string) ($remote['mobile'] ?? ''),
            'raw_mobile' => (string) ($remote['mobile'] ?? ''),
            'whatsapp_number' => $this->normalizePhone($remote['whatsapp_number'] ?? '') ?: $normPhone,
            'email' => $remote['email'] ?? null,
            'city' => $remote['city'] ?? null,
            'status_id' => data_get($remote, 'status.id') ?: ($remote['status_id'] ?? null),
            'status_name' => (string) (data_get($remote, 'status.name') ?: 'New'),
            'status_color' => (string) (data_get($remote, 'status.color') ?: '#6366f1'),
            'source_id' => data_get($remote, 'source.id') ?: ($remote['source_id'] ?? null),
            'source_name' => (string) (data_get($remote, 'source.name') ?: 'Direct CRM'),
            'categories' => collect($remote['categories'] ?? [])->pluck('name')->filter()->values()->all(),
            'interest_rating' => (int) ($remote['interest_rating'] ?? 0),
            'conversion_score' => (int) ($remote['conversion_score'] ?? 0),
            'conversion_band' => (string) ($remote['conversion_band'] ?? 'Cold'),
            'notes' => (string) ($remote['notes'] ?? ''),
            'last_contacted_at' => $remote['last_contacted_at'] ?? null,
            'next_follow_up_at' => $remote['next_follow_up_at'] ?? null,
            'created_at' => $remote['created_at'] ?? null,
        ];
    }
}
