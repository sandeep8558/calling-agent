<?php

namespace App\Services;

use App\Models\AiSetting;
use App\Models\Contact;
use App\Models\GoogleAccount;
use Illuminate\Support\Facades\Http;

class GoogleContactsService
{
    public const SCOPES = [
        'openid',
        'email',
        'profile',
        'https://www.googleapis.com/auth/contacts.readonly',
    ];

    public function clientId(): string
    {
        $setting = AiSetting::current();

        return trim((string) ($setting->google_client_id ?: config('services.google.client_id') ?: ''));
    }

    public function clientSecret(): string
    {
        $setting = AiSetting::current();

        return trim((string) ($setting->google_client_secret ?: config('services.google.client_secret') ?: ''));
    }

    public function isConfigured(): bool
    {
        return $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    public function redirectUri(): string
    {
        return config('services.google.redirect') ?: route('google-contacts.callback');
    }

    /**
     * Build the Google OAuth 2.0 consent URL forcing account chooser (`select_account`)
     * so users can connect multiple distinct Google accounts sequentially.
     */
    public function buildAuthUrl(string $state): string
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Google OAuth Client ID & Secret are not configured yet.');
        }

        $query = http_build_query([
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'include_granted_scopes' => 'true',
            'prompt' => 'consent select_account',
            'state' => $state,
        ]);

        return "https://accounts.google.com/o/oauth2/v2/auth?{$query}";
    }

    /**
     * Exchange authorization code for tokens and fetch Google user profile.
     */
    public function exchangeCodeForAccount(string $code, int $userId, ?string $accountLabel = null): GoogleAccount
    {
        $tokenResp = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenResp->successful()) {
            throw new \RuntimeException('Google OAuth token exchange failed: '.$tokenResp->body());
        }

        $tokens = $tokenResp->json();
        $accessToken = (string) ($tokens['access_token'] ?? '');
        $refreshToken = $tokens['refresh_token'] ?? null;
        $expiresIn = (int) ($tokens['expires_in'] ?? 3599);

        if ($accessToken === '') {
            throw new \RuntimeException('Google OAuth did not return an access token.');
        }

        $profileResp = Http::withToken($accessToken)
            ->timeout(10)
            ->get('https://openidconnect.googleapis.com/v1/userinfo');

        if (! $profileResp->successful()) {
            throw new \RuntimeException('Failed to fetch Google user profile: '.$profileResp->body());
        }

        $profile = $profileResp->json();
        $email = strtolower(trim((string) ($profile['email'] ?? '')));
        if ($email === '') {
            throw new \RuntimeException('Google profile did not include an email address.');
        }

        $existing = GoogleAccount::query()
            ->where('user_id', $userId)
            ->where('email', $email)
            ->first();

        return GoogleAccount::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'email' => $email,
            ],
            [
                'google_user_id' => $profile['sub'] ?? null,
                'name' => $profile['name'] ?? $email,
                'avatar' => $profile['picture'] ?? null,
                'account_label' => $accountLabel ?: ($existing?->account_label),
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken ?: ($existing?->refresh_token),
                'token_expires_at' => now()->addSeconds(max(60, $expiresIn - 60)),
                'is_active' => true,
                'last_sync_error' => null,
            ]
        );
    }

    /**
     * Refresh the account's access token automatically if expired.
     */
    public function ensureValidAccessToken(GoogleAccount $account): string
    {
        if ($account->token_expires_at && $account->token_expires_at->isFuture() && $account->access_token) {
            return $account->access_token;
        }

        if (! $account->refresh_token) {
            throw new \RuntimeException("Google account {$account->email} needs reconnection (missing refresh token).");
        }

        $resp = Http::asForm()->timeout(12)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->clientId(),
            'client_secret' => $this->clientSecret(),
            'refresh_token' => $account->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if (! $resp->successful()) {
            $err = 'Token refresh failed: '.$resp->body();
            $account->update(['last_sync_error' => $err]);
            throw new \RuntimeException($err);
        }

        $data = $resp->json();
        $newToken = (string) ($data['access_token'] ?? '');
        $expiresIn = (int) ($data['expires_in'] ?? 3599);

        $account->update([
            'access_token' => $newToken,
            'token_expires_at' => now()->addSeconds(max(60, $expiresIn - 60)),
            'last_sync_error' => null,
        ]);

        return $newToken;
    }

    /**
     * Sync contacts (including Google Contact Groups/Labels) from a connected Google Account into CRM Contacts.
     *
     * @return array{imported: int, updated: int, skipped: int}
     */
    public function syncAccount(GoogleAccount $account, bool $forceFullSync = false): array
    {
        $token = $this->ensureValidAccessToken($account);
        $groupMap = $this->fetchContactGroupLabels($token);

        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $pageToken = null;
        $useSyncToken = (! $forceFullSync && ! empty($account->sync_token)) ? $account->sync_token : null;
        $nextSyncToken = null;

        do {
            $params = [
                'personFields' => 'names,phoneNumbers,emailAddresses,organizations,biographies,memberships,metadata',
                'pageSize' => 500,
                'requestSyncToken' => 'true',
            ];
            if ($pageToken) {
                $params['pageToken'] = $pageToken;
            }
            if ($useSyncToken) {
                $params['syncToken'] = $useSyncToken;
            }

            $resp = Http::withToken($token)
                ->timeout(20)
                ->get('https://people.googleapis.com/v1/people/me/connections', $params);

            // HTTP 410 means incremental syncToken expired — retry full sync seamlessly
            if ($resp->status() === 410 && $useSyncToken !== null) {
                $account->update(['sync_token' => null]);

                return $this->syncAccount($account->fresh(), true);
            }

            if (! $resp->successful()) {
                $err = "Google People API HTTP {$resp->status()}: ".substr($resp->body(), 0, 240);
                $account->update(['last_sync_error' => $err]);
                throw new \RuntimeException($err);
            }

            $payload = $resp->json();
            $connections = $payload['connections'] ?? [];

            foreach ($connections as $person) {
                $resourceName = (string) ($person['resourceName'] ?? '');
                if (data_get($person, 'metadata.deleted')) {
                    continue;
                }

                $phones = $person['phoneNumbers'] ?? [];
                $rawPhone = '';
                foreach ($phones as $phObj) {
                    $candidate = trim((string) ($phObj['canonicalForm'] ?? $phObj['value'] ?? ''));
                    if ($candidate !== '') {
                        $rawPhone = $candidate;
                        break;
                    }
                }

                $normalizedPhone = $this->normalizePhone($rawPhone);
                if ($normalizedPhone === '') {
                    $skipped++;
                    continue;
                }

                $displayName = trim((string) data_get($person, 'names.0.displayName', ''));
                if ($displayName === '') {
                    $displayName = trim((string) data_get($person, 'organizations.0.name', '')) ?: 'Google Contact';
                }

                $email = data_get($person, 'emailAddresses.0.value');
                $company = data_get($person, 'organizations.0.name');
                $bio = data_get($person, 'biographies.0.value');

                // Extract Google Contact Group Labels
                $labels = [];
                if ($account->account_label) {
                    $labels[] = $account->account_label;
                }
                foreach (($person['memberships'] ?? []) as $mem) {
                    $grpRes = data_get($mem, 'contactGroupMembership.contactGroupResourceName');
                    if ($grpRes && isset($groupMap[$grpRes])) {
                        $labels[] = $groupMap[$grpRes];
                    }
                }
                $tagsString = ! empty($labels) ? implode(', ', array_unique($labels)) : 'Google Contacts';

                $existing = Contact::query()
                    ->where(function ($q) use ($account, $resourceName, $normalizedPhone) {
                        if ($resourceName !== '') {
                            $q->where(function ($sub) use ($account, $resourceName) {
                                $sub->where('google_account_id', $account->id)
                                    ->where('google_resource_name', $resourceName);
                            })->orWhere('phone', $normalizedPhone);
                        } else {
                            $q->where('phone', $normalizedPhone);
                        }
                    })
                    ->first();

                if ($existing) {
                    $existing->update([
                        'google_account_id' => $existing->google_account_id ?: $account->id,
                        'google_resource_name' => $resourceName ?: $existing->google_resource_name,
                        'name' => $displayName ?: $existing->name,
                        'email' => $email ?: $existing->email,
                        'company' => $company ?: $existing->company,
                        'tags' => $existing->tags ?: $tagsString,
                        'context_notes' => $existing->context_notes ?: $bio,
                    ]);
                    $updated++;
                } else {
                    Contact::query()->create([
                        'google_account_id' => $account->id,
                        'google_resource_name' => $resourceName ?: null,
                        'name' => $displayName,
                        'phone' => $normalizedPhone,
                        'email' => $email,
                        'company' => $company,
                        'tags' => $tagsString,
                        'context_notes' => $bio,
                        'status' => 'new',
                    ]);
                    $imported++;
                }
            }

            $pageToken = $payload['nextPageToken'] ?? null;
            if (! empty($payload['nextSyncToken'])) {
                $nextSyncToken = $payload['nextSyncToken'];
            }
        } while ($pageToken);

        $account->update([
            'sync_token' => $nextSyncToken ?: $account->sync_token,
            'contacts_count' => Contact::where('google_account_id', $account->id)->count(),
            'last_synced_at' => now(),
            'last_sync_error' => null,
        ]);

        return [
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function fetchContactGroupLabels(string $token): array
    {
        $map = [];
        try {
            $resp = Http::withToken($token)
                ->timeout(10)
                ->get('https://people.googleapis.com/v1/contactGroups', ['pageSize' => 200]);

            if ($resp->successful()) {
                foreach (($resp->json('contactGroups') ?? []) as $grp) {
                    if (($grp['groupType'] ?? '') === 'USER_CONTACT_GROUP' && ! empty($grp['resourceName']) && ! empty($grp['formattedName'])) {
                        $map[$grp['resourceName']] = $grp['formattedName'];
                    }
                }
            }
        } catch (\Throwable) {
        }

        return $map;
    }

    public function normalizePhone(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw);
        if (strlen($digits) < 10) {
            return '';
        }
        // Normalize +91XXXXXXXXXX or 0XXXXXXXXXX to clean 10-digit Indian mobile when applicable
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }

        return $digits;
    }
}
