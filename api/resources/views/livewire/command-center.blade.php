<div wire:poll.2500ms>
    @php
        $bars = $setting->signalBars();
        $sigPct = $setting->signalPercent();
        $sigQuality = $setting->signalQualityLabel();
        $isNetLive = $workerOnline && $setting->modem_connected;
    @endphp

    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">AI Voice Command Center</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Trigger live 4G VoLTE AI phone calls, monitor real-time cellular network telemetry, and view streaming transcripts.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <!-- Live Network Header Pill -->
                <div class="inline-flex items-center gap-2.5 px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700 text-xs">
                    <div class="flex items-end gap-0.5 h-3.5" aria-label="Signal strength {{ $bars }} of 5 bars">
                        @foreach ([1 => 'h-1.5', 2 => 'h-2', 3 => 'h-2.5', 4 => 'h-3', 5 => 'h-3.5'] as $bIdx => $bHeight)
                            <span class="w-1 rounded-sm transition-all {{ $bHeight }} {{ $bars >= $bIdx ? ($bars >= 3 ? 'bg-emerald-500' : 'bg-amber-500') : 'bg-slate-300 dark:bg-slate-600' }}"></span>
                        @endforeach
                    </div>
                    <span class="font-bold text-slate-900 dark:text-white">
                        {{ $isNetLive ? ($setting->modem_carrier ?: '4G Network') : 'No Network' }}
                    </span>
                    @if ($isNetLive && $setting->modem_volte_ready)
                        <span class="px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 font-bold text-[10px] uppercase tracking-wider">VoLTE</span>
                    @endif
                </div>

                <a href="{{ route('studio') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 dark:bg-indigo-600 text-white text-xs font-semibold hover:bg-slate-800 dark:hover:bg-indigo-500 transition">
                    <span class="h-2 w-2 rounded-full bg-violet-300"></span>
                    <span>Test in Browser Mic</span>
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('call_queued'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium flex items-center justify-between">
                <span>{{ session('call_queued') }}</span>
            </div>
        @endif

        <!-- Live Cellular Network & SIM Telemetry Banner -->
        <div class="p-5 sm:p-6 rounded-3xl bg-gradient-to-br from-slate-900 via-slate-900 to-indigo-950 text-white border border-slate-800 shadow-md">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                <!-- Left: Carrier, Bars & Registration -->
                <div class="flex items-center gap-4">
                    <div class="h-14 w-14 rounded-2xl bg-white/10 border border-white/15 flex flex-col items-center justify-center shrink-0">
                        <div class="flex items-end gap-1 h-6">
                            @foreach ([1 => 'h-2', 2 => 'h-3', 3 => 'h-4', 4 => 'h-5', 5 => 'h-6'] as $bIdx => $bHeight)
                                <span class="w-1.5 rounded-sm transition-all {{ $bHeight }} {{ $bars >= $bIdx ? ($bars >= 3 ? 'bg-emerald-400' : 'bg-amber-400') : 'bg-slate-700' }}"></span>
                            @endforeach
                        </div>
                        <span class="text-[10px] font-bold text-slate-300 mt-1">{{ $sigPct }}%</span>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs uppercase tracking-wider font-semibold text-indigo-300">Active Cellular Network</span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $isNetLive ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/30' : 'bg-amber-500/20 text-amber-300 border border-amber-400/30' }}">
                                <span class="h-1.5 w-1.5 rounded-full {{ $isNetLive ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400' }}"></span>
                                {{ $isNetLive ? ($setting->modem_registration ?: 'Registered (Home)') : 'Modem Standby' }}
                            </span>
                            @if ($isNetLive && $setting->modem_volte_ready)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-500/25 text-indigo-200 border border-indigo-400/30">
                                    HD VoLTE / IMS Ready
                                </span>
                            @endif
                        </div>

                        <div class="mt-1 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                            <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                                {{ $isNetLive ? ($setting->modem_carrier ?: '4G LTE Network') : 'USB Modem Offline' }}
                            </h2>
                            <span class="text-sm font-mono text-slate-300">
                                {{ $setting->formattedSimNumber() }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Right: Live Radio & Signal Breakdown Pills -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 lg:min-w-[520px]">
                    <div class="p-3 rounded-2xl bg-white/5 border border-white/10">
                        <div class="text-[11px] text-slate-400 font-medium">Radio & LTE Band</div>
                        <div class="mt-1 text-sm font-bold text-white truncate">
                            {{ $setting->modem_band ?: ($setting->modem_network_type ?: '4G LTE') }}
                        </div>
                        <div class="text-[11px] text-indigo-300 truncate">
                            {{ $setting->modem_network_type ?: 'E-UTRAN' }}{{ $setting->modem_operator_code ? ' • PLMN '.$setting->modem_operator_code : '' }}
                        </div>
                    </div>

                    <div class="p-3 rounded-2xl bg-white/5 border border-white/10">
                        <div class="text-[11px] text-slate-400 font-medium">Signal Quality</div>
                        <div class="mt-1 text-sm font-bold {{ $bars >= 3 ? 'text-emerald-400' : ($bars >= 1 ? 'text-amber-400' : 'text-slate-400') }}">
                            {{ $sigQuality }} ({{ $bars }}/5)
                        </div>
                        <div class="text-[11px] text-slate-300 font-mono">
                            CSQ: {{ $setting->modem_signal_csq }}/31
                        </div>
                    </div>

                    <div class="p-3 rounded-2xl bg-white/5 border border-white/10">
                        <div class="text-[11px] text-slate-400 font-medium">RF Power (RSRP)</div>
                        <div class="mt-1 text-sm font-bold font-mono text-white">
                            {{ $setting->modem_rsrp !== null ? $setting->modem_rsrp.' dBm' : '—' }}
                        </div>
                        <div class="text-[11px] text-slate-300 font-mono">
                            RSRQ: {{ $setting->modem_rsrq !== null ? $setting->modem_rsrq.' dB' : '—' }}
                        </div>
                    </div>

                    <div class="p-3 rounded-2xl bg-white/5 border border-white/10">
                        <div class="text-[11px] text-slate-400 font-medium">Modem Hardware</div>
                        <div class="mt-1 text-xs font-bold text-white truncate">
                            {{ $setting->modem_device_name ?: 'Quectel EC200U-CN' }}
                        </div>
                        <div class="text-[11px] text-slate-400 truncate">
                            {{ $setting->last_heartbeat_at ? 'Sync '.$setting->last_heartbeat_at->diffForHumans() : 'Waiting for sync' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPI Metrics Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">SIM & Network Line</div>
                <div class="mt-2 flex items-baseline justify-between gap-2">
                    <div class="text-lg font-bold text-slate-900 dark:text-white truncate">
                        {{ $setting->modem_carrier ?: 'IND-JIO' }}
                    </div>
                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full {{ ($workerOnline && $setting->modem_volte_ready) ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300' }}">
                        {{ $setting->modem_band ?: '4G VoLTE' }}
                    </span>
                </div>
                <div class="mt-1 text-xs text-slate-500 dark:text-slate-400 font-mono">
                    {{ $setting->formattedSimNumber() }}
                </div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total AI Calls</div>
                <div class="mt-2 text-3xl font-extrabold text-slate-900 dark:text-white">{{ $stats['total_calls'] }}</div>
                <div class="mt-1 text-xs text-emerald-600 dark:text-emerald-400 font-medium">{{ $stats['completed_calls'] }} completed conversations</div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Active Voice Agents</div>
                <div class="mt-2 text-3xl font-extrabold text-slate-900 dark:text-white">{{ $stats['active_agents'] }}</div>
                <div class="mt-1 text-xs text-slate-500 dark:text-slate-400">Inbound auto-answer: <span class="font-semibold">{{ $setting->auto_answer_inbound ? 'ON' : 'OFF' }}</span></div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">CRM Directory</div>
                <div class="mt-2 flex items-baseline gap-3">
                    <div class="text-2xl font-extrabold text-slate-900 dark:text-white">{{ $stats['total_contacts'] }} <span class="text-xs font-medium text-slate-500">Contacts</span></div>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-semibold">
                    <a href="{{ route('contacts') }}" wire:navigate class="text-slate-600 dark:text-slate-300 hover:underline">Contacts</a>
                    <a href="{{ route('leads') }}" wire:navigate class="text-amber-600 dark:text-amber-400 hover:underline">{{ $stats['total_leads'] ?? 0 }} Leads</a>
                    <a href="{{ route('clients') }}" wire:navigate class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $stats['total_clients'] ?? 0 }} Clients</a>
                </div>
            </div>
        </div>

        <!-- Quick Outbound Dialer + Live Call Monitor -->
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
            <!-- Quick AI Dialer -->
            <div class="xl:col-span-5 p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between mb-5">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Launch Outbound AI Call</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Dials over your Jio 4G SIM and speaks autonomously with Gemini.</p>
                    </div>
                    <span class="h-10 w-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                        </svg>
                    </span>
                </div>

                <form wire:submit="placeOutboundCall" class="space-y-4">
                    <div>
                        <x-input-label for="voice_agent_id" value="Select AI Voice Agent" />
                        <select wire:model="voice_agent_id" id="voice_agent_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach ($agents as $agent)
                                <option value="{{ $agent->id }}">{{ $agent->name }} ({{ $agent->language }} • {{ $agent->voice_name }})</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('voice_agent_id')" class="mt-1" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="selected_contact_id" value="Quick-Fill Contact (Optional)" />
                            <select wire:model.live="selected_contact_id" id="selected_contact_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">— Manual Entry —</option>
                                @foreach ($contacts as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }} ({{ $c->phone }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <x-input-label for="call_language" value="Opening Greeting Language (Auto-Switches Live)" />
                            <select wire:model="call_language" id="call_language" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                                <option value="">— Auto-Detect (All 25 Indian Languages) —</option>
                                @foreach ($languageOptions as $langKey => $langLabel)
                                    <option value="{{ $langKey }}">{{ $langLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="phone_number" value="Phone Number" />
                            <x-text-input wire:model="phone_number" id="phone_number" type="tel" class="mt-1.5 block w-full font-mono" placeholder="9664588677" required />
                            <x-input-error :messages="$errors->get('phone_number')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="contact_name" value="Customer Name" />
                            <x-text-input wire:model="contact_name" id="contact_name" type="text" class="mt-1.5 block w-full" placeholder="Sandeep Rathod" />
                        </div>
                    </div>

                    <div>
                        <x-input-label for="context_notes" value="Call Context / Custom Briefing for AI" />
                        <textarea wire:model="context_notes" id="context_notes" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm focus:border-indigo-500 focus:ring-indigo-500" placeholder="e.g., Confirming today's 7 PM turf slot booking for ₹1,200..."></textarea>
                    </div>

                    <button type="submit" class="w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm shadow-sm transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                        </svg>
                        <span>Dial & Start AI Conversation</span>
                    </button>
                </form>
            </div>

            <!-- Live Call Feed -->
            <div class="xl:col-span-7 p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between pb-4 border-b border-slate-200/80 dark:border-slate-800">
                        <div>
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Live Call Telemetry & Transcript</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Real-time streaming state from the EC200U-CN Voice Worker.</p>
                        </div>

                        @if ($liveCall)
                            <div class="flex items-center gap-3">
                                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wide bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                    <span class="h-2 w-2 rounded-full bg-emerald-500 animate-ping"></span>
                                    {{ str_replace('_', ' ', $liveCall->status) }}
                                </span>
                                <button wire:click="hangupCall({{ $liveCall->id }})" type="button" class="px-3.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold transition">
                                    End Call
                                </button>
                            </div>
                        @else
                            <span class="px-3 py-1 rounded-full text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                Idle — Waiting for Call
                            </span>
                        @endif
                    </div>

                    @if ($liveCall)
                        <div class="mt-4 p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/70 dark:border-slate-800">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 dark:text-slate-400">
                                <div>
                                    <span class="font-bold text-slate-900 dark:text-white">{{ $liveCall->contact_name ?: 'Caller' }}</span>
                                    <span class="font-mono ms-1">({{ $liveCall->phone_number }})</span>
                                </div>
                                <div>Agent: <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ $liveCall->agent?->name ?? 'Default' }}</span></div>
                            </div>

                            <div class="mt-4 space-y-2.5 max-h-64 overflow-y-auto pr-1">
                                @forelse ($liveCall->messages as $msg)
                                    <div class="flex {{ $msg->role === 'agent' ? 'justify-start' : 'justify-end' }}">
                                        <div class="max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs leading-relaxed {{ $msg->role === 'agent' ? 'bg-indigo-600 text-white' : 'bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 border border-slate-200 dark:border-slate-700' }}">
                                            <div class="font-bold text-[10px] uppercase opacity-75 mb-0.5">
                                                {{ $msg->role === 'agent' ? 'AI Agent' : 'Caller' }}
                                                @if ($msg->latency_ms > 0)
                                                    • {{ $msg->latency_ms }}ms
                                                @endif
                                            </div>
                                            <div>{{ $msg->content }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-8 text-xs text-slate-500 dark:text-slate-400">
                                        Waiting for call pickup to begin voice stream...
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    @else
                        <div class="py-12 text-center">
                            <div class="mx-auto h-12 w-12 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mb-3">
                                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
                                </svg>
                            </div>
                            <p class="text-sm font-semibold text-slate-700 dark:text-slate-200">No active call on the line</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-md mx-auto">
                                Use the dialer on the left to place an outbound AI call, call <span class="font-mono font-semibold">+91 80803 24209</span> for inbound auto-answer, or open <a href="{{ route('studio') }}" wire:navigate class="text-indigo-600 dark:text-indigo-400 underline">Browser Mic Studio</a>.
                            </p>
                        </div>
                    @endif
                </div>

                @if (! $workerOnline)
                    <div class="mt-4 p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/60 text-xs text-amber-800 dark:text-amber-200">
                        <span class="font-bold">Start the USB Hardware Worker on your Mac:</span>
                        <code class="block mt-1 font-mono text-[11px] bg-amber-100/80 dark:bg-slate-900 px-2.5 py-1.5 rounded-lg select-all">cd /Users/sandeep/Projects/CallingAgent/voice-worker && python3 worker.py</code>
                    </div>
                @endif
            </div>
        </div>

        <!-- Recent Call Activity Table -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white" id="recent-calls-caption">Recent Call Sessions</h2>
                <a href="{{ route('calls') }}" wire:navigate class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">View all logs & recordings →</a>
            </div>

            <div tabindex="0" role="region" aria-labelledby="recent-calls-caption" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500 dark:text-slate-400">
                            <th class="py-3 pr-4 font-semibold">Contact / Number</th>
                            <th class="py-3 px-4 font-semibold">Channel</th>
                            <th class="py-3 px-4 font-semibold">AI Agent</th>
                            <th class="py-3 px-4 font-semibold">Status</th>
                            <th class="py-3 px-4 font-semibold">Duration</th>
                            <th class="py-3 pl-4 font-semibold">Time (IST)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        @forelse ($recentCalls as $call)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition">
                                <th scope="row" class="py-3 pr-4 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                                    <div>{{ $call->contact_name ?: 'Unknown Caller' }}</div>
                                    <div class="text-xs font-normal font-mono text-slate-500">{{ $call->phone_number }}</div>
                                </th>
                                <td class="py-3 px-4 whitespace-nowrap text-xs">
                                    <span class="px-2.5 py-1 rounded-lg font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 uppercase">
                                        {{ str_replace('_', ' ', $call->direction) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap text-xs text-slate-700 dark:text-slate-300">{{ $call->agent?->name ?? '—' }}</td>
                                <td class="py-3 px-4 whitespace-nowrap text-xs">
                                    <span class="px-2.5 py-1 rounded-full font-semibold {{ $call->status === 'completed' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : ($call->isLive() ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300') }}">
                                        {{ str_replace('_', ' ', $call->status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap text-xs font-mono text-slate-600 dark:text-slate-400">{{ $call->duration_seconds }}s</td>
                                <td class="py-3 pl-4 whitespace-nowrap text-xs text-slate-500">{{ $call->created_at?->format('d M, h:i A') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-xs text-slate-500">No calls recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Git Repository & Self-Updater Console Widget -->
        <div
            wire:ignore
            x-data="{
                info: null,
                loadingInfo: false,
                updating: false,
                consoleOutput: 'Ready. Click Refresh Status or Pull & Deploy Update.',
                async fetchInfo() {
                    this.loadingInfo = true;
                    try {
                        const r = await fetch('{{ route('git.info') }}', { headers: { 'Accept': 'application/json' } });
                        this.info = await r.json();
                    } catch (e) {
                        this.consoleOutput = 'Failed to load git diagnostics: ' + e.message;
                    } finally {
                        this.loadingInfo = false;
                    }
                },
                async runUpdate() {
                    this.updating = true;
                    this.consoleOutput = 'Executing git pull origin main, migrations, and cache flush...';
                    try {
                        const r = await fetch('{{ route('git.update') }}', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                            }
                        });
                        const data = await r.json();
                        this.consoleOutput = data.output || 'Update completed.';
                        await this.fetchInfo();
                    } catch (e) {
                        this.consoleOutput = 'Update error: ' + e.message;
                    } finally {
                        this.updating = false;
                    }
                }
            }"
            x-init="fetchInfo()"
            class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm"
        >
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Git Self-Updater & Deployment Console</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pull latest repository commits, run database migrations, and clear caches in one click.</p>
                </div>
                <div class="flex items-center gap-2.5">
                    <button @click="fetchInfo()" type="button" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                        Refresh Status
                    </button>
                    <button @click="runUpdate()" :disabled="updating" type="button" class="px-4 py-2 rounded-xl bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 dark:hover:bg-indigo-500 text-white text-xs font-semibold transition disabled:opacity-50">
                        <span x-text="updating ? 'Updating...' : 'Pull & Update'"></span>
                    </button>
                </div>
            </div>

            <template x-if="info">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4 text-xs">
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200/70 dark:border-slate-800">
                        <span class="text-slate-400 block">Branch & Runtime</span>
                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-200" x-text="info.branch + ' • PHP ' + info.php_version + ' • ' + info.timezone"></span>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200/70 dark:border-slate-800">
                        <span class="text-slate-400 block">Latest Commit</span>
                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-200 truncate block" x-text="info.commit"></span>
                    </div>
                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200/70 dark:border-slate-800">
                        <span class="text-slate-400 block">Remote Origin</span>
                        <span class="font-mono font-semibold text-slate-800 dark:text-slate-200 truncate block" x-text="info.remote || 'Not configured'"></span>
                    </div>
                </div>
            </template>

            <pre class="p-4 rounded-2xl bg-slate-950 text-emerald-400 font-mono text-xs overflow-x-auto max-h-48 leading-relaxed border border-slate-800" x-text="consoleOutput"></pre>
        </div>
    </div>
</div>
