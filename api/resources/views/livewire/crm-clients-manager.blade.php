<div wire:poll.12s>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Live CRM Clients, Interactions & Call Scheduler</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                        Live API • {{ $totalCrmClients }} {{ Str::plural('Client', $totalCrmClients) }}
                    </span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                    Zero double storage — connected live to <strong>crm.infoleena.com</strong> for interactions, call rescheduling, and automatic 4G VoLTE callback dialing.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    wire:click="toggleAutoDialFollowUps"
                    type="button"
                    aria-pressed="{{ $crm_auto_dial_followups ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border transition {{ $crm_auto_dial_followups ? 'bg-emerald-50 border-emerald-300 text-emerald-800 dark:bg-emerald-950/70 dark:border-emerald-700 dark:text-emerald-300' : 'bg-slate-100 border-slate-300 text-slate-600 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300' }}"
                >
                    <span class="h-2 w-2 rounded-full {{ $crm_auto_dial_followups ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400' }}"></span>
                    <span>Auto-Call Rescheduled: {{ $crm_auto_dial_followups ? 'ON' : 'PAUSED' }}</span>
                </button>
                <button wire:click="refreshLiveCrm" type="button" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    ↻ Refresh Live CRM
                </button>
                <button wire:click="$toggle('showCrmConnect')" type="button" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    CRM Auth
                </button>
                <button wire:click="openCreate" type="button" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-sm">
                    + New CRM Client
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('msg'))
            <div role="status" class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('msg') }}
            </div>
        @endif
        @if (session('err') || $crmError)
            <div role="alert" class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium">
                {{ session('err') ?: "crm.infoleena.com API error: {$crmError}" }}
            </div>
        @endif

        @if ($showCrmConnect || ! $crmConfigured)
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <form wire:submit="connectCrm" aria-label="Connect crm.infoleena.com API" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-4">
                        <x-input-label for="crm_url" value="CRM Base URL (Single Source of Truth)" />
                        <x-text-input wire:model="crm_base_url" id="crm_url" name="crm_base_url" type="url" class="mt-1 block w-full text-xs font-mono" required />
                    </div>
                    <div class="md:col-span-3">
                        <x-input-label for="crm_login" value="CRM Email or Mobile" />
                        <x-text-input wire:model="crm_api_login" id="crm_login" name="crm_api_login" type="text" autocomplete="username" class="mt-1 block w-full text-xs" required />
                    </div>
                    <div class="md:col-span-3">
                        <x-input-label for="crm_pass" value="CRM Password" />
                        <x-text-input wire:model="crm_api_password" id="crm_pass" name="crm_api_password" type="password" autocomplete="current-password" class="mt-1 block w-full text-xs" required />
                    </div>
                    <div class="md:col-span-2">
                        <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold">
                            Connect Live CRM
                        </button>
                    </div>
                </form>
            </div>
        @endif

        <!-- Live KPI Cards (CRM Clients + Today / Overdue / Upcoming / Completed Follow-Ups) -->
        <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-4">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500">Live CRM Clients</div>
                <div class="mt-2 text-3xl font-extrabold text-slate-900 dark:text-white">{{ $kpis['total'] }}</div>
                <div class="mt-1 text-xs text-emerald-600 dark:text-emerald-400 font-medium">Direct from crm.infoleena.com</div>
            </div>

            <button wire:click="setFollowUpScope('today')" type="button" class="text-left p-5 rounded-3xl bg-white dark:bg-slate-900 border transition shadow-sm {{ $followUpScope === 'today' ? 'border-2 border-indigo-500 ring-2 ring-indigo-500/15' : 'border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}">
                <div class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Today</div>
                <div class="mt-2 text-3xl font-extrabold text-indigo-600 dark:text-indigo-400">{{ $kpis['today_followups'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Due today in CRM</div>
            </button>

            <button wire:click="setFollowUpScope('overdue')" type="button" class="text-left p-5 rounded-3xl bg-white dark:bg-slate-900 border transition shadow-sm {{ $followUpScope === 'overdue' ? 'border-2 border-rose-500 ring-2 ring-rose-500/15' : 'border-slate-200/80 dark:border-slate-800 hover:border-rose-400' }}">
                <div class="text-xs font-semibold uppercase tracking-wider text-rose-600 dark:text-rose-400">Overdue</div>
                <div class="mt-2 text-3xl font-extrabold text-rose-600 dark:text-rose-400">{{ $kpis['overdue_followups'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Needs rescheduling / call</div>
            </button>

            <button wire:click="setFollowUpScope('upcoming')" type="button" class="text-left p-5 rounded-3xl bg-white dark:bg-slate-900 border transition shadow-sm {{ $followUpScope === 'upcoming' ? 'border-2 border-amber-500 ring-2 ring-amber-500/15' : 'border-slate-200/80 dark:border-slate-800 hover:border-amber-400' }}">
                <div class="text-xs font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">Upcoming</div>
                <div class="mt-2 text-3xl font-extrabold text-amber-600 dark:text-amber-400">{{ $kpis['upcoming_followups'] }}</div>
                <div class="mt-1 text-xs text-slate-500">{{ $kpis['armed_callbacks'] }} armed auto-call(s)</div>
            </button>

            <button wire:click="setFollowUpScope('completed')" type="button" class="text-left p-5 rounded-3xl bg-white dark:bg-slate-900 border transition shadow-sm {{ $followUpScope === 'completed' ? 'border-2 border-emerald-500 ring-2 ring-emerald-500/15' : 'border-slate-200/80 dark:border-slate-800 hover:border-emerald-400' }}">
                <div class="text-xs font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Completed</div>
                <div class="mt-2 text-3xl font-extrabold text-emerald-600 dark:text-emerald-400">{{ $kpis['completed_followups'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Finished CRM follow-ups</div>
            </button>
        </div>

        <!-- LIVE CRM FOLLOW-UPS & CALL RESCHEDULER HUB (Today | Overdue | Upcoming | Completed) -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">CRM Follow-Ups & Call Rescheduler</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Auto-reschedules on <strong>Busy / Unreachable / Network Issue / Not Interested</strong> — and marks <strong>Churned (Lost)</strong> after max segment attempts.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <form wire:submit="saveSegmentRetryPolicy" class="inline-flex flex-wrap items-center gap-1.5 px-3 py-1.5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 text-[11px]">
                        <span class="font-bold text-slate-600 dark:text-slate-300">Max Retries → Churn:</span>
                        <label class="inline-flex items-center gap-1">
                            <span class="text-slate-500">Cold</span>
                            <input type="number" min="1" max="10" wire:model="cold_max_followups" class="w-11 py-0.5 px-1.5 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-[11px] font-bold text-center" />
                        </label>
                        <label class="inline-flex items-center gap-1">
                            <span class="text-amber-600 font-semibold">Warm</span>
                            <input type="number" min="1" max="10" wire:model="warm_max_followups" class="w-11 py-0.5 px-1.5 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-[11px] font-bold text-center" />
                        </label>
                        <label class="inline-flex items-center gap-1">
                            <span class="text-rose-600 font-semibold">Hot</span>
                            <input type="number" min="1" max="10" wire:model="hot_max_followups" class="w-11 py-0.5 px-1.5 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-[11px] font-bold text-center" />
                        </label>
                        <button type="submit" class="px-2 py-0.5 rounded-lg bg-indigo-600 text-white font-bold">Save</button>
                    </form>

                    <label for="fu_channel_filter" class="sr-only">Filter follow-up channel</label>
                    <select wire:model.live="followUpChannel" id="fu_channel_filter" name="followUpChannel" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs">
                        <option value="">All Channels (Calls, WA, SMS...)</option>
                        <option value="call">Phone Calls Only</option>
                        <option value="whatsapp">WhatsApp Only</option>
                    </select>
                </div>
            </div>

            <!-- Scope Tabs: Today | Overdue | Upcoming | Completed -->
            @php
                $scopeTabs = [
                    'today' => ['label' => 'Today', 'count' => $followUpCounts['today'] ?? 0, 'badge' => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300'],
                    'overdue' => ['label' => 'Overdue', 'count' => $followUpCounts['overdue'] ?? 0, 'badge' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300'],
                    'upcoming' => ['label' => 'Upcoming', 'count' => $followUpCounts['upcoming'] ?? 0, 'badge' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'],
                    'completed' => ['label' => 'Completed', 'count' => $followUpCounts['completed'] ?? 0, 'badge' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'],
                ];
            @endphp
            <div class="flex items-center gap-2 overflow-x-auto border-b border-slate-200 dark:border-slate-800 pb-3" role="group" aria-label="CRM follow-up schedule tabs">
                @foreach ($scopeTabs as $scKey => $scMeta)
                    @php $isActiveTab = $followUpScope === $scKey; @endphp
                    <button
                        wire:click="setFollowUpScope('{{ $scKey }}')"
                        type="button"
                        aria-pressed="{{ $isActiveTab ? 'true' : 'false' }}"
                        class="flex-none inline-flex items-center gap-2 px-4 py-2 rounded-2xl text-xs font-bold border transition {{ $isActiveTab ? 'bg-slate-900 text-white border-slate-900 dark:bg-indigo-600 dark:border-indigo-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-950 text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}"
                    >
                        <span>{{ $scMeta['label'] }}</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] {{ $isActiveTab ? 'bg-white/20 text-white' : $scMeta['badge'] }}">
                            {{ $scMeta['count'] }}
                        </span>
                    </button>
                @endforeach
            </div>

            <!-- Armed Auto-Dial Banner (if any callbacks are armed) -->
            @if ($armedCalls->isNotEmpty())
                <div class="p-4 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/70 space-y-2.5">
                    <div class="text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">
                        ⏰ Armed Automatic 4G AI Callbacks ({{ $armedCalls->count() }})
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        @foreach ($armedCalls as $sc)
                            <div class="p-3 rounded-xl bg-white dark:bg-slate-900 border border-indigo-200/70 dark:border-slate-800 flex items-center justify-between gap-2 text-xs">
                                <div class="min-w-0">
                                    <div class="font-bold text-slate-900 dark:text-white truncate">
                                        {{ $sc->contact_name ?: 'CRM Client' }} <span class="font-mono font-normal text-slate-500">({{ $sc->phone_number }})</span>
                                    </div>
                                    <div class="text-[11px] text-indigo-600 dark:text-indigo-400 font-semibold">
                                        Auto-dials {{ $sc->scheduled_for?->timezone('Asia/Kolkata')->format('d M, h:i A') }} IST ({{ $sc->scheduled_for?->diffForHumans() }})
                                    </div>
                                </div>
                                <div class="flex items-center gap-1 shrink-0">
                                    <button wire:click="dialArmedCallNow({{ $sc->id }})" type="button" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold text-[11px]">Call Now</button>
                                    <button wire:click="quickShiftArmedCall({{ $sc->id }}, 30)" type="button" class="px-2 py-1 rounded-lg border border-slate-200 dark:border-slate-700 font-semibold text-[11px]">+30m</button>
                                    <button wire:click="cancelArmedCall({{ $sc->id }})" type="button" class="px-1.5 py-1 text-rose-600 font-semibold text-[11px] hover:underline">✕</button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Selected Scope Follow-Ups Table / Cards -->
            <div class="space-y-2.5 max-h-96 overflow-y-auto pr-1">
                @forelse ($followUpItems as $fu)
                    @php
                        $fuId = (int) ($fu['id'] ?? 0);
                        $fuClient = $fu['client'] ?? [];
                        $fuClientId = (int) ($fu['client_id'] ?? ($fuClient['id'] ?? 0));
                        $fuName = (string) ($fuClient['name'] ?? ('Client #'.$fuClientId));
                        $fuPhone = (string) ($fuClient['mobile'] ?? ($fuClient['whatsapp_number'] ?? ''));
                        $fuPurpose = (string) ($fu['purpose'] ?? 'Follow-up Call');
                        $fuDue = ! empty($fu['due_at']) ? \Carbon\Carbon::parse($fu['due_at'])->timezone('Asia/Kolkata') : null;
                        $fuCompletedAt = ! empty($fu['completed_at']) ? \Carbon\Carbon::parse($fu['completed_at'])->timezone('Asia/Kolkata') : null;
                        $isDone = ($fu['status'] ?? '') === 'done' || $followUpScope === 'completed';
                    @endphp
                    <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <span class="px-2 py-0.5 rounded-md font-bold uppercase text-[10px] bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300">
                                    {{ $fu['channel'] ?? 'call' }}
                                </span>
                                <span class="text-sm font-bold text-slate-900 dark:text-white">{{ $fuName }}</span>
                                @if ($fuPhone)
                                    <span class="font-mono text-slate-500">({{ $fuPhone }})</span>
                                @endif
                                @if ($isDone)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">COMPLETED ✓</span>
                                @elseif ($followUpScope === 'overdue')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300">OVERDUE</span>
                                @elseif ($followUpScope === 'today')
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300">DUE TODAY</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">UPCOMING</span>
                                @endif
                            </div>

                            <div class="text-xs font-medium text-slate-700 dark:text-slate-300">{{ $fuPurpose }}</div>

                            @if (! empty($fu['remarks']))
                                <div class="text-[11px] text-slate-500 line-clamp-1">{{ $fu['remarks'] }}</div>
                            @endif

                            <div class="text-[11px] text-slate-500">
                                @if ($isDone && $fuCompletedAt)
                                    Completed: <strong class="text-emerald-600 dark:text-emerald-400">{{ $fuCompletedAt->format('d M Y, h:i A') }} IST</strong> ({{ $fuCompletedAt->diffForHumans() }})
                                @elseif ($fuDue)
                                    Scheduled: <strong class="{{ $fuDue->isPast() ? 'text-rose-600 dark:text-rose-400' : 'text-indigo-600 dark:text-indigo-400' }}">{{ $fuDue->format('d M Y, h:i A') }} IST</strong> ({{ $fuDue->diffForHumans() }})
                                @endif
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                            @if ($fuClientId > 0)
                                <button
                                    wire:click="callClientNow({{ $fuClientId }}, {{ $isDone ? 'null' : $fuId }})"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold"
                                >
                                    {{ $isDone ? 'Call Again' : 'Call Now' }}
                                </button>
                            @endif

                            @if (! $isDone && $fuId > 0)
                                <button
                                    wire:click="quickRescheduleCrmFollowUp({{ $fuId }}, '30m', {{ $fuClientId }}, '{{ addslashes($fuName) }}', '{{ addslashes($fuPhone) }}', '{{ addslashes($fuPurpose) }}')"
                                    type="button"
                                    class="px-2.5 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-semibold hover:border-indigo-500"
                                    title="Reschedule +30 mins & arm auto-call"
                                >
                                    +30m
                                </button>
                                <button
                                    wire:click="quickRescheduleCrmFollowUp({{ $fuId }}, '2h', {{ $fuClientId }}, '{{ addslashes($fuName) }}', '{{ addslashes($fuPhone) }}', '{{ addslashes($fuPurpose) }}')"
                                    type="button"
                                    class="px-2.5 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-semibold hover:border-indigo-500"
                                    title="Reschedule +2 hours & arm auto-call"
                                >
                                    +2h
                                </button>
                                <button
                                    wire:click="quickRescheduleCrmFollowUp({{ $fuId }}, 'tomorrow_11am', {{ $fuClientId }}, '{{ addslashes($fuName) }}', '{{ addslashes($fuPhone) }}', '{{ addslashes($fuPurpose) }}')"
                                    type="button"
                                    class="px-2.5 py-1.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-semibold hover:border-indigo-500"
                                >
                                    Tomorrow 11 AM
                                </button>
                                @if ($fuClientId > 0)
                                    <button
                                        wire:click="openInteractions({{ $fuClientId }}, {{ $fuId }}, '{{ addslashes($fuPurpose) }}')"
                                        type="button"
                                        class="px-2.5 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 text-xs font-semibold hover:bg-indigo-100"
                                    >
                                        Custom Time
                                    </button>
                                @endif
                                <button
                                    wire:click="markCrmFollowUpDone({{ $fuId }})"
                                    type="button"
                                    class="px-2.5 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-xs font-bold hover:bg-emerald-100"
                                >
                                    Done ✓
                                </button>
                            @elseif ($fuClientId > 0)
                                <button
                                    wire:click="openInteractions({{ $fuClientId }})"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 text-xs font-semibold"
                                >
                                    Schedule Next Call
                                </button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="py-10 text-center text-xs text-slate-500">
                        No <strong>{{ ucfirst($followUpScope) }}</strong> follow-ups in crm.infoleena.com right now.
                    </div>
                @endforelse
            </div>
        </div>

        <!-- ACTIVE CLIENT INTERACTIONS & CALL RESCHEDULER WORKSPACE -->
        @if ($activeClient)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-600/50 shadow-lg space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200 dark:border-slate-800">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-lg bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300 font-mono text-xs font-bold">
                                CRM #{{ $activeClient['id'] }}
                            </span>
                            <h2 class="text-xl font-extrabold text-slate-900 dark:text-white">{{ $activeClient['name'] }}</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                                {{ $activeClient['conversion_band'] }} • Rating {{ $activeClient['interest_rating'] }}/9
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">
                            Mobile: <span class="font-mono font-semibold text-slate-700 dark:text-slate-300">{{ $activeClient['phone'] }}</span>
                            • Status: <strong>{{ $activeClient['status_name'] }}</strong>
                            • Source: <strong>{{ $activeClient['source_name'] }}</strong>
                            @if ($activeClient['city'])
                                • City: <strong>{{ $activeClient['city'] }}</strong>
                            @endif
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button wire:click="callClientNow({{ $activeClient['id'] }})" type="button" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold">
                            📞 Call Right Now
                        </button>
                        <button wire:click="closeInteractions" type="button" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                            Close Panel ✕
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <!-- Left 5 Cols: Schedule / Reschedule Automatic AI Call -->
                    <div class="lg:col-span-5 p-5 rounded-2xl bg-indigo-50/50 dark:bg-slate-950 border border-indigo-200/70 dark:border-slate-800 space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 id="schedule-call-heading" class="text-sm font-bold text-slate-900 dark:text-white">
                                {{ $reschedulingFollowUpId ? "Reschedule CRM Follow-Up #{$reschedulingFollowUpId}" : 'Schedule Automatic AI Callback' }}
                            </h3>
                            @if ($reschedulingFollowUpId)
                                <button wire:click="$set('reschedulingFollowUpId', null)" type="button" class="text-[11px] text-indigo-600 underline">New instead</button>
                            @endif
                        </div>

                        <div class="flex flex-wrap gap-1.5 text-[11px]">
                            <button wire:click="applyTimePreset('5m')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">+5m</button>
                            <button wire:click="applyTimePreset('15m')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">+15m</button>
                            <button wire:click="applyTimePreset('1h')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">+1 Hour</button>
                            <button wire:click="applyTimePreset('2h')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">+2 Hours</button>
                            <button wire:click="applyTimePreset('today_6pm')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">6:00 PM</button>
                            <button wire:click="applyTimePreset('tomorrow_11am')" type="button" class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold hover:border-indigo-500">Tomorrow 11 AM</button>
                        </div>

                        <form wire:submit="saveScheduledOrRescheduledCall" aria-labelledby="schedule-call-heading" class="space-y-3">
                            <div>
                                <x-input-label for="sch_due" value="Scheduled Date & Time (IST) *" />
                                <x-text-input wire:model="schedule_due_at" id="sch_due" name="schedule_due_at" type="datetime-local" class="mt-1 block w-full text-xs font-mono" required />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <x-input-label for="sch_agent" value="AI Voice Agent" />
                                    <select wire:model="schedule_agent_id" id="sch_agent" name="schedule_agent_id" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                                        @foreach ($agents as $ag)
                                            <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="sch_lang" value="Opening Language" />
                                    <select wire:model="schedule_language" id="sch_lang" name="schedule_language" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                                        <option value="">Auto-Detect (25 Languages)</option>
                                        @foreach ($languageOptions as $lKey => $lLabel)
                                            <option value="{{ $lKey }}">{{ $lLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div>
                                <x-input-label for="sch_purpose" value="Call Purpose / AI Mission *" />
                                <x-text-input wire:model="schedule_purpose" id="sch_purpose" name="schedule_purpose" type="text" class="mt-1 block w-full text-xs" required />
                            </div>

                            <div>
                                <x-input-label for="sch_remarks" value="Extra Briefing Notes for AI" />
                                <textarea wire:model="schedule_remarks" id="sch_remarks" name="schedule_remarks" rows="2" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs" placeholder="e.g. Confirm court pricing and send WhatsApp onboarding link..."></textarea>
                            </div>

                            <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm">
                                {{ $reschedulingFollowUpId ? '↻ Reschedule in CRM & Arm Auto-Call' : '⏰ Save to CRM & Arm Auto-Call' }}
                            </button>
                        </form>

                        <!-- Client's Existing CRM Follow-Ups -->
                        @if (! empty($clientFollowUps))
                            <div class="pt-3 border-t border-indigo-200/60 dark:border-slate-800 space-y-2">
                                <div class="text-xs font-bold text-slate-700 dark:text-slate-300">Client's CRM Follow-Up Schedule</div>
                                <div class="space-y-1.5 max-h-40 overflow-y-auto">
                                    @foreach ($clientFollowUps as $cfu)
                                        <div class="p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <div class="font-semibold truncate">{{ $cfu['purpose'] ?? 'Follow-up' }}</div>
                                                <div class="text-[11px] text-slate-500">
                                                    {{ ! empty($cfu['due_at']) ? \Carbon\Carbon::parse($cfu['due_at'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '' }}
                                                    • <span class="uppercase font-bold">{{ $cfu['status'] ?? '' }}</span>
                                                </div>
                                            </div>
                                            @if (($cfu['status'] ?? '') === 'pending')
                                                <button
                                                    wire:click="prepareRescheduleFollowUp({{ (int) $cfu['id'] }}, '{{ addslashes((string) ($cfu['purpose'] ?? '')) }}')"
                                                    type="button"
                                                    class="px-2 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold shrink-0"
                                                >
                                                    Reschedule
                                                </button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    <!-- Right 7 Cols: Log CRM Interaction + Live CRM Communications Timeline -->
                    <div class="lg:col-span-7 space-y-4">
                        <form wire:submit="submitCrmInteraction" aria-label="Log CRM Interaction" class="p-5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 space-y-3">
                            <div class="text-sm font-bold text-slate-900 dark:text-white">Log Client Interaction to crm.infoleena.com</div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div>
                                    <x-input-label for="int_ch" value="Channel" />
                                    <select wire:model="interaction_channel" id="int_ch" name="interaction_channel" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                                        <option value="call">Phone Call</option>
                                        <option value="whatsapp">WhatsApp</option>
                                        <option value="sms">SMS</option>
                                        <option value="meeting">Meeting</option>
                                        <option value="visit">Site Visit</option>
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="int_dir" value="Direction" />
                                    <select wire:model="interaction_direction" id="int_dir" name="interaction_direction" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                                        <option value="outbound">Outbound</option>
                                        <option value="inbound">Inbound</option>
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="int_out" value="Outcome" />
                                    <select wire:model="interaction_outcome" id="int_out" name="interaction_outcome" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                                        <option value="interested">Interested</option>
                                        <option value="connected">Connected</option>
                                        <option value="callback_requested">Callback Requested</option>
                                        <option value="not_interested">Not Interested</option>
                                        <option value="no_answer">No Answer</option>
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="int_rat" value="Rating (0–9)" />
                                    <select wire:model="interaction_rating" id="int_rat" name="interaction_rating" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs font-bold">
                                        @for ($r = 9; $r >= 0; $r--)
                                            <option value="{{ $r }}">{{ $r }} / 9</option>
                                        @endfor
                                    </select>
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2.5">
                                <div class="flex-1">
                                    <label for="int_sum" class="sr-only">Interaction summary</label>
                                    <x-text-input wire:model="interaction_summary" id="int_sum" name="interaction_summary" type="text" class="block w-full text-xs" placeholder="Write interaction summary (saved directly in crm.infoleena.com)..." required />
                                </div>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 text-white text-xs font-bold shrink-0">
                                    + Log Interaction
                                </button>
                            </div>
                        </form>

                        <!-- Live CRM Interaction Timeline -->
                        <div class="p-5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Live CRM Interaction History ({{ count($clientCommunications) }})</h3>
                                <span class="text-[11px] text-slate-500">Fetched live from crm.infoleena.com</span>
                            </div>

                            <div class="space-y-2.5 max-h-72 overflow-y-auto pr-1">
                                @forelse ($clientCommunications as $comm)
                                    <div class="p-3.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 space-y-1">
                                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div class="flex items-center gap-2">
                                                <span class="px-2 py-0.5 rounded-md font-bold uppercase text-[10px] bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300">
                                                    {{ $comm['channel'] ?? 'call' }} • {{ $comm['direction'] ?? 'outbound' }}
                                                </span>
                                                @if (! empty($comm['outcome']))
                                                    <span class="font-semibold text-slate-700 dark:text-slate-300 capitalize">{{ str_replace('_', ' ', $comm['outcome']) }}</span>
                                                @endif
                                                @if ($comm['response_rating'] !== null)
                                                    <span class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 font-bold text-[10px]">
                                                        Rating {{ $comm['response_rating'] }}/9
                                                    </span>
                                                @endif
                                                @if (! empty($comm['duration_seconds']))
                                                    <span class="font-mono text-[11px] text-slate-400">{{ $comm['duration_seconds'] }}s</span>
                                                @endif
                                            </div>
                                            <span class="text-[11px] text-slate-400">
                                                {{ ! empty($comm['communicated_at']) ? \Carbon\Carbon::parse($comm['communicated_at'])->timezone('Asia/Kolkata')->format('d M Y, h:i A') : '' }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-700 dark:text-slate-300 whitespace-pre-line leading-relaxed">{{ $comm['summary'] ?? '' }}</p>
                                    </div>
                                @empty
                                    <div class="py-8 text-center text-xs text-slate-500">No interactions logged for this client in crm.infoleena.com yet.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        @if ($showForm)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-md space-y-5">
                <h2 id="client-form-heading" class="text-lg font-bold text-slate-900 dark:text-white">
                    {{ $editingCrmId ? "Edit CRM Client #{$editingCrmId} on crm.infoleena.com" : 'Create Client Directly on crm.infoleena.com' }}
                </h2>
                <form wire:submit="save" aria-labelledby="client-form-heading" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="cl_name" value="Client / Owner Name *" />
                            <x-text-input wire:model="name" id="cl_name" name="name" type="text" autocomplete="name" class="mt-1.5 block w-full" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="cl_company" value="Turf / Company Name" />
                            <x-text-input wire:model="company_name" id="cl_company" name="company_name" type="text" autocomplete="organization" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="cl_phone" value="Mobile Number *" />
                            <x-text-input wire:model="phone" id="cl_phone" name="phone" type="tel" autocomplete="tel" class="mt-1.5 block w-full font-mono" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <x-input-label for="cl_city" value="City" />
                            <x-text-input wire:model="city" id="cl_city" name="city" type="text" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="cl_email" value="Email" />
                            <x-text-input wire:model="email" id="cl_email" name="email" type="email" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="cl_status_id" value="CRM Status" />
                            <select wire:model="status_id" id="cl_status_id" name="status_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="">— Default —</option>
                                @foreach ($crmStatuses as $st)
                                    <option value="{{ $st['id'] }}">{{ $st['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="cl_source_id" value="CRM Source" />
                            <select wire:model="source_id" id="cl_source_id" name="source_id" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="">— Default —</option>
                                @foreach ($crmSources as $src)
                                    <option value="{{ $src['id'] }}">{{ $src['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div>
                        <x-input-label for="cl_notes" value="CRM Notes" />
                        <textarea wire:model="notes" id="cl_notes" name="notes" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm"></textarea>
                    </div>

                    <div class="flex justify-end gap-3">
                        <button wire:click="$set('showForm', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold">Save directly in CRM</button>
                    </div>
                </form>
            </div>
        @endif

        <!-- LIVE CRM CLIENTS DIRECTORY (Zero Local Storage) -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
            <search aria-label="Search and filter live crm.infoleena.com clients">
                <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                    <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 flex-1">
                        <label for="clients_search_input" class="sr-only">Search live CRM clients</label>
                        <x-text-input
                            wire:model.live.debounce.300ms="search"
                            id="clients_search_input"
                            name="search"
                            type="search"
                            autocorrect="off"
                            spellcheck="false"
                            class="w-full sm:w-64"
                            placeholder="Search live CRM clients, mobile, city..."
                        />

                        <label for="clients_band_filter" class="sr-only">Filter by conversion band</label>
                        <select wire:model.live="bandFilter" id="clients_band_filter" name="bandFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            <option value="">All Bands (Hot / Warm / Cold)</option>
                            <option value="Hot">Hot (7–9)</option>
                            <option value="Warm">Warm (4–6)</option>
                            <option value="Cold">Cold (0–3)</option>
                        </select>

                        <label for="clients_source_filter" class="sr-only">Filter by CRM source</label>
                        <select wire:model.live="sourceIdFilter" id="clients_source_filter" name="sourceIdFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            <option value="">All CRM Sources</option>
                            @foreach ($crmSources as $src)
                                <option value="{{ $src['id'] }}">{{ $src['name'] }}</option>
                            @endforeach
                        </select>

                        <label for="clients_status_filter" class="sr-only">Filter by CRM status</label>
                        <select wire:model.live="statusIdFilter" id="clients_status_filter" name="statusIdFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            <option value="">All CRM Statuses</option>
                            @foreach ($crmStatuses as $st)
                                <option value="{{ $st['id'] }}">{{ $st['name'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 text-xs">
                        <label for="client_call_agent" class="text-slate-500 whitespace-nowrap">Instant Call Agent:</label>
                        <select wire:model="selectedAgentId" id="client_call_agent" name="selectedAgentId" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            @foreach ($agents as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </search>

            <h2 id="crm-clients-heading" class="sr-only">Live crm.infoleena.com Clients Table</h2>
            <div tabindex="0" role="region" aria-labelledby="crm-clients-heading" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-white dark:bg-slate-900">
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                            <th class="py-3 pr-4 font-semibold">CRM Client & Venue</th>
                            <th class="py-3 px-4 font-semibold">Mobile & Source</th>
                            <th class="py-3 px-4 font-semibold">CRM Status & Score</th>
                            <th class="py-3 px-4 font-semibold">Next Follow-Up & Notes</th>
                            <th class="py-3 pl-4 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($clients as $client)
                            @php
                                $bandBadge = match ($client['conversion_band']) {
                                    'Hot' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300',
                                    'Warm' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
                                    default => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                                };
                                $nextFu = ! empty($client['next_follow_up_at'])
                                    ? \Carbon\Carbon::parse($client['next_follow_up_at'])->timezone('Asia/Kolkata')
                                    : null;
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 {{ $activeClientId === $client['id'] ? 'bg-indigo-50/40 dark:bg-indigo-950/30' : '' }}">
                                <th scope="row" class="py-3.5 pr-4 font-semibold text-slate-900 dark:text-white">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-mono text-[11px]">#{{ $client['id'] }}</span>
                                        <span>{{ $client['name'] }}</span>
                                    </div>
                                    <div class="text-xs font-normal text-slate-500 mt-0.5 flex flex-wrap items-center gap-1.5">
                                        @if ($client['company'] && $client['company'] !== $client['name'])
                                            <span>{{ $client['company'] }}</span>
                                        @endif
                                        @if ($client['city'])
                                            <span>• {{ $client['city'] }}</span>
                                        @endif
                                        @foreach (($client['categories'] ?? []) as $catName)
                                            <span class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[10px] font-semibold">{{ $catName }}</span>
                                        @endforeach
                                    </div>
                                </th>

                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-mono text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $client['phone'] }}</div>
                                    <div class="text-[11px] text-slate-500 mt-0.5">{{ $client['source_name'] }}</div>
                                </td>

                                <td class="py-3.5 px-4 whitespace-nowrap space-y-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300">
                                            {{ $client['status_name'] }}
                                        </span>
                                        <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold {{ $bandBadge }}">
                                            {{ $client['conversion_band'] }} ({{ $client['conversion_score'] }}/9)
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-500">
                                        Interest Rating: <strong>{{ $client['interest_rating'] }}/9</strong>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-xs text-slate-600 dark:text-slate-300 max-w-sm">
                                    @if ($nextFu)
                                        <div class="text-[11px] font-semibold {{ $nextFu->isPast() ? 'text-amber-600 dark:text-amber-400' : 'text-indigo-600 dark:text-indigo-400' }}">
                                            Follow-up: {{ $nextFu->format('d M Y, h:i A') }}
                                        </div>
                                    @endif
                                    <div class="line-clamp-2 text-[11px] text-slate-500 dark:text-slate-400">
                                        {{ $client['notes'] ?: '—' }}
                                    </div>
                                </td>

                                <td class="py-3.5 pl-4 whitespace-nowrap text-right space-x-1.5">
                                    <button wire:click="callClientNow({{ $client['id'] }})" type="button" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                        <span>Call Now</span>
                                    </button>
                                    <button wire:click="openInteractions({{ $client['id'] }})" type="button" class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/80 text-indigo-700 dark:text-indigo-300 text-xs font-bold hover:bg-indigo-100">
                                        Interactions & Schedule
                                    </button>
                                    <button wire:click="sendWhatsAppBot({{ $client['id'] }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 text-xs font-semibold hover:bg-teal-100" title="Send WhatsApp Onboarding Bot">
                                        WA Bot
                                    </button>
                                    <button wire:click="sendImageUpdateWhatsApp({{ $client['id'] }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 text-xs font-semibold hover:bg-amber-100" title="Send WhatsApp message requesting turf images">
                                        📸 WA Image
                                    </button>
                                    <button wire:click="sendListedConfirmationWhatsApp({{ $client['id'] }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-xs font-semibold hover:bg-emerald-100" title="Send WhatsApp Turf Listed confirmation & mark Converted">
                                        ✅ Listed
                                    </button>
                                    <button wire:click="edit({{ $client['id'] }})" type="button" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-medium">Edit</button>
                                    <button wire:click="deleteClient({{ $client['id'] }})" wire:confirm="Archive Client '{{ $client['name'] }}' on crm.infoleena.com?" type="button" class="text-xs text-rose-500 hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-xs text-slate-500">
                                    No matching clients returned from crm.infoleena.com.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
