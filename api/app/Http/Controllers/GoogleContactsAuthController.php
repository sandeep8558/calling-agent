<?php

namespace App\Http\Controllers;

use App\Services\GoogleContactsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class GoogleContactsAuthController extends Controller
{
    public function connect(Request $request, GoogleContactsService $google): RedirectResponse
    {
        if (! $google->isConfigured()) {
            return redirect()
                ->route('contacts')
                ->with('err', 'Please enter your Google OAuth Client ID and Client Secret first.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_label', trim((string) $request->query('label', '')));

        return redirect()->away($google->buildAuthUrl($state));
    }

    public function callback(Request $request, GoogleContactsService $google): RedirectResponse
    {
        if ($request->filled('error')) {
            return redirect()
                ->route('contacts')
                ->with('err', 'Google authorization cancelled or denied: '.$request->query('error'));
        }

        $expectedState = (string) $request->session()->pull('google_oauth_state', '');
        $label = (string) $request->session()->pull('google_oauth_label', '');
        $providedState = (string) $request->query('state', '');

        if ($expectedState === '' || ! hash_equals($expectedState, $providedState)) {
            return redirect()
                ->route('contacts')
                ->with('err', 'Invalid OAuth state. Please try connecting your Google account again.');
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()
                ->route('contacts')
                ->with('err', 'Missing authorization code from Google.');
        }

        try {
            $account = $google->exchangeCodeForAccount(
                code: $code,
                userId: (int) Auth::id(),
                accountLabel: $label !== '' ? $label : null
            );

            $stats = $google->syncAccount($account);

            return redirect()
                ->route('contacts')
                ->with('msg', "Connected Google account {$account->email} — imported {$stats['imported']} new and updated {$stats['updated']} contacts!");
        } catch (\Throwable $e) {
            return redirect()
                ->route('contacts')
                ->with('err', 'Google Contacts sync error: '.$e->getMessage());
        }
    }
}
