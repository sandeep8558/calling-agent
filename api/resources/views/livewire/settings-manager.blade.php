<div>
    <x-slot name="header">
        <div>
            <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Modem & AI Credentials Settings</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Configure your Gemini API key, voice models, inbound auto-answer rules, and Quectel EC200U-CN USB bridge connection.</p>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('saved'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('saved') }}
            </div>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <div class="xl:col-span-7 p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <h2 class="text-lg font-bold mb-5">Gemini AI Brain & Telephony Preferences</h2>

                <form wire:submit="save" class="space-y-5">
                    <div>
                        <x-input-label for="gemini_api_key" value="Gemini API Key" />
                        <x-text-input wire:model="gemini_api_key" id="gemini_api_key" type="password" class="mt-1.5 block w-full font-mono" placeholder="AQ.Ab8... or AIza..." />
                        <p class="text-xs text-slate-500 mt-1">Used by both Browser Mic Studio and the Python USB Voice Worker.</p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="gemini_model" value="Gemini Multimodal Brain" />
                            <select wire:model="gemini_model" id="gemini_model" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="gemini-3.1-flash-lite">gemini-3.1-flash-lite (Fastest ~1.5s)</option>
                                <option value="gemini-3.5-flash-lite">gemini-3.5-flash-lite</option>
                                <option value="gemini-flash-lite-latest">gemini-flash-lite-latest</option>
                                <option value="gemini-3.8-flash">gemini-3.8-flash</option>
                            </select>
                        </div>

                        <div>
                            <x-input-label for="tts_engine" value="Default TTS Engine" />
                            <select wire:model="tts_engine" id="tts_engine" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="gemini_tts">Gemini Neural TTS</option>
                                <option value="macos_say">macOS Local Indian Voice</option>
                            </select>
                        </div>

                        <div>
                            <x-input-label for="tts_voice" value="Default Voice" />
                            <select wire:model="tts_voice" id="tts_voice" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="Aoede">Aoede</option>
                                <option value="Kore">Kore</option>
                                <option value="Puck">Puck</option>
                                <option value="Charon">Charon</option>
                                <option value="Rishi">Rishi (macOS)</option>
                                <option value="Lekha">Lekha (macOS Hindi)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="default_agent_id" value="Default Outbound Agent (Marketing / Onboarding)" />
                            <select wire:model="default_agent_id" id="default_agent_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($agents as $ag)
                                    <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="inbound_agent_id" value="Inbound Helpline Agent (Resolution Desk)" />
                            <select wire:model="inbound_agent_id" id="inbound_agent_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($agents as $ag)
                                    <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="listen_seconds" value="Default Listen Window (sec)" />
                            <x-text-input wire:model="listen_seconds" id="listen_seconds" type="number" step="0.2" min="2.5" max="12" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="max_turns" value="Default Max Turns" />
                            <x-text-input wire:model="max_turns" id="max_turns" type="number" min="1" max="25" class="mt-1.5 block w-full" />
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-200 dark:border-slate-800 space-y-4">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">turf.infoleena.com & CRM Webhook Integration</h3>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="turf_api_base_url" value="Turf Platform Base URL" />
                                <x-text-input wire:model="turf_api_base_url" id="turf_api_base_url" type="url" class="mt-1 block w-full font-mono text-xs" />
                            </div>
                            <div>
                                <x-input-label for="crm_intake_url" value="CRM Lead Intake Webhook URL" />
                                <x-text-input wire:model="crm_intake_url" id="crm_intake_url" type="url" class="mt-1 block w-full font-mono text-xs" />
                            </div>
                        </div>
                        <div>
                            <x-input-label for="turf_webhook_key" value="Shared Bridge Key (X-CRM-Webhook-Key)" />
                            <x-text-input wire:model="turf_webhook_key" id="turf_webhook_key" type="password" class="mt-1 block w-full font-mono text-xs" />
                        </div>
                        <label class="inline-flex items-center gap-2.5 cursor-pointer text-sm font-medium">
                            <input wire:model="auto_sync_turf_webhooks" type="checkbox" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            <span>Automatically trigger turf.infoleena.com WhatsApp Onboarding Bot & CRM Lead Sync after calls</span>
                        </label>
                    </div>

                    <div class="pt-3 border-t border-slate-200 dark:border-slate-800 space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Google Contacts OAuth 2.0 (Multi-Account Sync)</h3>
                            <a href="{{ route('contacts') }}" wire:navigate class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Manage Connected Accounts →</a>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label for="google_client_id" value="Google OAuth Client ID" />
                                <x-text-input wire:model="google_client_id" id="google_client_id" type="text" class="mt-1 block w-full font-mono text-xs" placeholder="xxxx.apps.googleusercontent.com" />
                            </div>
                            <div>
                                <x-input-label for="google_client_secret" value="Google OAuth Client Secret" />
                                <x-text-input wire:model="google_client_secret" id="google_client_secret" type="password" class="mt-1 block w-full font-mono text-xs" placeholder="GOCSPX-..." />
                            </div>
                        </div>
                        <div class="text-xs text-slate-500">
                            Authorized Redirect URI (add in Google Cloud Console → People API enabled):
                            <code class="ms-1 px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-950 font-mono text-[11px] select-all">{{ route('google-contacts.callback') }}</code>
                        </div>
                    </div>

                    <div class="pt-1">
                        <label class="inline-flex items-center gap-2.5 cursor-pointer text-sm font-medium">
                            <input wire:model="auto_answer_inbound" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            <span>Automatically answer incoming SIM phone calls with the Default AI Voice Agent</span>
                        </label>
                    </div>

                    <div class="pt-2">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold shadow-sm">
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>

            <!-- Hardware USB Bridge Connection Card -->
            <div class="xl:col-span-5 p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg font-bold">USB 4G Modem Bridge</h2>
                    <span class="px-3 py-1 rounded-full text-xs font-bold {{ ($workerOnline && $setting->modem_connected) ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                        {{ ($workerOnline && $setting->modem_connected) ? 'Connected' : 'Standby' }}
                    </span>
                </div>

                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 space-y-2 text-xs">
                    <div class="flex justify-between"><span class="text-slate-500">Hardware:</span> <span class="font-semibold">{{ $setting->modem_device_name ?: '7Semi Quectel EC200U-CN' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Firmware:</span> <span class="font-mono">{{ $setting->modem_firmware ?: 'EC200UCNAAR03A03M08' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">SIM Number:</span> <span class="font-mono">{{ $setting->modem_sim_number ? '+'.$setting->modem_sim_number : '+918080324209' }}</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Carrier & Signal:</span> <span>{{ $setting->modem_carrier ?: 'IND-JIO' }} (CSQ {{ $setting->modem_signal_csq }}/31)</span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Last Heartbeat:</span> <span>{{ $setting->last_heartbeat_at ? $setting->last_heartbeat_at->diffForHumans() : 'Never' }}</span></div>
                </div>

                <div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-400">Bridge Authentication Token</span>
                        <button wire:click="regenerateToken" wire:confirm="Regenerate token?" type="button" class="text-xs text-indigo-600 hover:underline">Rotate Token</button>
                    </div>
                    <code class="block mt-1.5 p-3 rounded-xl bg-slate-950 text-emerald-400 font-mono text-xs break-all select-all">{{ $bridge_token }}</code>
                </div>

                <div>
                    <span class="text-xs font-semibold text-slate-600 dark:text-slate-400">Connect Local Mac Worker to This Website (Local or Live Domain):</span>
                    <pre class="mt-1.5 p-3.5 rounded-xl bg-slate-950 text-slate-200 font-mono text-[11px] overflow-x-auto select-all">cd /Users/sandeep/Projects/CallingAgent/voice-worker
python3 worker.py --api-url {{ url('/') }} --token {{ $bridge_token }}</pre>
                </div>
            </div>
        </div>
    </div>
</div>
