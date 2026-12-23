<div wire:poll.3s>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Autonomous AI Task Planner & Report Center</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">Plan ➔ Call ➔ Report</span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Give a plain-language goal — Gemini designs the calling strategy, dials your targets in all 25 Indian languages, and hands over a structured report.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('task_msg'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('task_msg') }}
            </div>
        @endif
        @if (session('task_err'))
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium">
                {{ session('task_err') }}
            </div>
        @endif

        <!-- Top Composer: Assign a Task to the AI Agent -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5 print:hidden">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">1. Assign a Mission to Your AI Agent</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Describe who to call, what to ask or pitch, and what report you want back.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="text-slate-400">Quick Templates:</span>
                    <button wire:click="useTemplate('onboarding')" type="button" class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 font-semibold hover:bg-indigo-100">
                        Turf Onboarding
                    </button>
                    <button wire:click="useTemplate('marketing')" type="button" class="px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300 font-semibold hover:bg-emerald-100">
                        Founder Offer Marketing
                    </button>
                    <button wire:click="useTemplate('resolution')" type="button" class="px-3 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300 font-semibold hover:bg-amber-100">
                        Issue Resolution Follow-Up
                    </button>
                </div>
            </div>

            <div class="space-y-4">
                <div>
                    <textarea
                        wire:model="task_prompt"
                        rows="3"
                        class="block w-full rounded-2xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Example: Call Sandeep Rathod (9664588677) to onboard his Box Cricket turf onto turf.infoleena.com, ask his operating hours and weekday/weekend pricing, send him the WhatsApp Onboarding Bot, and hand over a full report..."
                    ></textarea>
                    <x-input-error :messages="$errors->get('task_prompt')" class="mt-1" />
                </div>

                <details class="group rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800 p-4">
                    <summary class="cursor-pointer text-xs font-semibold text-slate-700 dark:text-slate-300 flex items-center justify-between">
                        <span>Optional: Target Google Accounts, Contacts, Sales Leads, CRM Clients, or Paste Numbers</span>
                        <span class="text-indigo-600 dark:text-indigo-400">Expand ▾</span>
                    </summary>

                    @if ($googleAccounts->isNotEmpty())
                        <div class="mt-4 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div class="text-xs font-semibold text-slate-600 dark:text-slate-400 mb-2">Include All Contacts from Connected Google Account(s)</div>
                            <div class="flex flex-wrap gap-3">
                                @foreach ($googleAccounts as $gAcc)
                                    <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs cursor-pointer">
                                        <input type="checkbox" wire:model="selected_google_account_ids" value="{{ $gAcc->id }}" class="rounded border-slate-300 text-indigo-600">
                                        <span class="font-bold text-blue-600">G</span>
                                        <span class="font-semibold">{{ $gAcc->displayLabel() }}</span>
                                        <span class="text-slate-400">({{ $gAcc->contacts_count }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="mt-4 grid grid-cols-1 lg:grid-cols-4 gap-4">
                        <div>
                            <div class="text-xs font-semibold text-slate-600 dark:text-slate-400 mb-2">Contacts ({{ $contacts->count() }})</div>
                            <div class="max-h-36 overflow-y-auto space-y-1.5 p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
                                @foreach ($contacts as $c)
                                    <label class="flex items-center gap-2 text-xs cursor-pointer">
                                        <input type="checkbox" wire:model="selected_contact_ids" value="{{ $c->id }}" class="rounded border-slate-300 text-indigo-600">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $c->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <div class="text-xs font-semibold text-amber-600 dark:text-amber-400 mb-2">Sales Leads ({{ $leads->count() }})</div>
                            <div class="max-h-36 overflow-y-auto space-y-1.5 p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
                                @forelse ($leads as $ld)
                                    <label class="flex items-center gap-2 text-xs cursor-pointer">
                                        <input type="checkbox" wire:model="selected_lead_ids" value="{{ $ld->id }}" class="rounded border-slate-300 text-amber-600">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $ld->business_name ?: $ld->name }}</span>
                                    </label>
                                @empty
                                    <div class="text-[11px] text-slate-400 py-2">No leads saved yet.</div>
                                @endforelse
                            </div>
                        </div>

                        <div>
                            <div class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 mb-2">Live CRM Clients ({{ $clients->count() }})</div>
                            <div class="max-h-36 overflow-y-auto space-y-1.5 p-2.5 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800">
                                @forelse ($clients as $cl)
                                    <label class="flex items-center gap-2 text-xs cursor-pointer">
                                        <input type="checkbox" wire:model="selected_client_ids" value="{{ $cl['id'] }}" class="rounded border-slate-300 text-indigo-600">
                                        <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">#{{ $cl['id'] }} {{ $cl['company'] ?: $cl['name'] }}</span>
                                    </label>
                                @empty
                                    <div class="text-[11px] text-slate-400 py-2">Connect crm.infoleena.com first.</div>
                                @endforelse
                            </div>
                        </div>

                        <div>
                            <div class="text-xs font-semibold text-slate-600 dark:text-slate-400 mb-2">Or Paste Extra (<code>Name, Mobile</code>)</div>
                            <textarea wire:model="extra_targets_csv" rows="4" class="block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 font-mono text-xs" placeholder="GreenTurf Arena, 9876543210, Kalyan&#10;SkyBox Cricket, 9123456780, Thane"></textarea>
                        </div>
                    </div>
                </details>

                <div class="flex flex-wrap items-center justify-end gap-3">
                    <button wire:click="planOnly" wire:loading.attr="disabled" type="button" class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs sm:text-sm font-semibold text-slate-800 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                        <span wire:loading.remove wire:target="planOnly">Preview AI Plan First</span>
                        <span wire:loading wire:target="planOnly">AI is Planning...</span>
                    </button>

                    <button wire:click="planAndExecute" wire:loading.attr="disabled" type="button" class="px-6 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs sm:text-sm font-bold shadow-sm transition">
                        <span wire:loading.remove wire:target="planAndExecute">⚡ Plan & Auto-Execute Calls Now</span>
                        <span wire:loading wire:target="planAndExecute">Planning & Dispatching...</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Bottom Grid: Mission History + Active Mission Execution & Handover Report -->
        @if ($tasks->isNotEmpty())
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                <!-- Left: Mission List -->
                <div class="xl:col-span-3 space-y-3 print:hidden">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500 px-1">Recent AI Missions</h3>
                    @foreach ($tasks as $t)
                        <button
                            wire:click="selectTask({{ $t->id }})"
                            type="button"
                            class="w-full text-left p-4 rounded-2xl border transition {{ $activeTask?->id === $t->id ? 'bg-indigo-600 text-white border-indigo-500 shadow-md' : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}"
                        >
                            <div class="flex items-center justify-between gap-2 text-[11px] font-bold uppercase">
                                <span class="{{ $activeTask?->id === $t->id ? 'text-indigo-200' : 'text-indigo-600 dark:text-indigo-400' }}">#{{ $t->id }} • {{ $t->workflow_type }}</span>
                                <span class="px-2 py-0.5 rounded-full {{ $t->status === 'completed' ? 'bg-emerald-500/20 text-emerald-300' : 'bg-white/15' }}">
                                    {{ $t->status }}
                                </span>
                            </div>
                            <div class="mt-1.5 text-sm font-bold line-clamp-2">{{ $t->title }}</div>
                            <div class="mt-1.5 text-[11px] {{ $activeTask?->id === $t->id ? 'text-indigo-100' : 'text-slate-500' }}">
                                {{ $t->completed_calls }}/{{ $t->total_calls }} calls • {{ $t->created_at?->format('d M h:i A') }}
                            </div>
                        </button>
                    @endforeach
                </div>

                <!-- Right: Active Mission Plan, Live Execution & Handover Report -->
                <div class="xl:col-span-9 space-y-6">
                    @if ($activeTask)
                        @php
                            $plan = $activeTask->plan_json ?? [];
                            $report = $activeTask->report_json;
                            $pct = $activeTask->progressPercent();
                        @endphp

                        <!-- 4-Stage Autonomous Pipeline Tracker -->
                        <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <span class="text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Mission #{{ $activeTask->id }} • {{ strtoupper($activeTask->workflow_type) }}</span>
                                    <h2 class="text-xl font-extrabold text-slate-900 dark:text-white mt-0.5">{{ $activeTask->title }}</h2>
                                    <p class="text-xs text-slate-500 mt-1">Assigned Task: "{{ $activeTask->task_prompt }}"</p>
                                </div>

                                <div class="flex items-center gap-2 print:hidden">
                                    @if ($activeTask->status === 'planned')
                                        <button wire:click="approveAndExecute" type="button" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-sm">
                                            ▶ Approve & Start Calling ({{ $activeTask->total_calls }})
                                        </button>
                                    @elseif ($activeTask->status === 'executing')
                                        <button wire:click="cancelRemainingCalls" type="button" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold">
                                            Stop & Handover Report Now
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- Stage Progress Bar -->
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-2 text-xs">
                                <div class="p-3 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 font-semibold">
                                    ✓ 1. Task Understood
                                </div>
                                <div class="p-3 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 font-semibold">
                                    ✓ 2. AI Strategy Planned
                                </div>
                                <div class="p-3 rounded-2xl border font-semibold {{ in_array($activeTask->status, ['executing', 'completed']) ? 'bg-indigo-50 dark:bg-indigo-950/50 border-indigo-200 dark:border-indigo-800 text-indigo-800 dark:text-indigo-200' : 'bg-slate-50 dark:bg-slate-950 border-slate-200 dark:border-slate-800 text-slate-400' }}">
                                    {{ $activeTask->status === 'completed' ? '✓' : '●' }} 3. Calling ({{ $activeTask->completed_calls }}/{{ $activeTask->total_calls }} • {{ $pct }}%)
                                </div>
                                <div class="p-3 rounded-2xl border font-semibold {{ $report ? 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200' : 'bg-slate-50 dark:bg-slate-950 border-slate-200 dark:border-slate-800 text-slate-400' }}">
                                    {{ $report ? '✓ 4. Handover Report Ready' : '4. Handover Report Pending' }}
                                </div>
                            </div>
                        </div>

                        <!-- EXECUTIVE HANDOVER REPORT (Shown prominently once generated!) -->
                        @if ($report)
                            <div class="p-6 sm:p-8 rounded-3xl bg-gradient-to-br from-white via-white to-indigo-50/40 dark:from-slate-900 dark:via-slate-900 dark:to-indigo-950/30 border-2 border-emerald-500/50 shadow-md space-y-6">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-4">
                                    <div>
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                            Final AI Handover Report • {{ $report['generated_at'] ?? '' }}
                                        </span>
                                        <h3 class="text-xl font-extrabold text-slate-900 dark:text-white mt-1.5">Mission Outcome & Executive Report</h3>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2 print:hidden">
                                        <button wire:click="regenerateReport" type="button" class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">
                                            Refresh AI Analysis
                                        </button>
                                        <button wire:click="downloadCsvReport" type="button" class="px-3.5 py-2 rounded-xl bg-slate-900 dark:bg-slate-800 text-white text-xs font-semibold">
                                            Download CSV
                                        </button>
                                        <button onclick="window.print()" type="button" class="px-3.5 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold">
                                            Print / Save PDF
                                        </button>
                                    </div>
                                </div>

                                <!-- Report KPI Metrics -->
                                @php $m = $report['metrics'] ?? []; @endphp
                                <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-center">
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold">{{ $m['total_calls'] ?? 0 }}</div>
                                        <div class="text-[11px] text-slate-500">Total Dialed</div>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold text-emerald-600">{{ $m['answered_calls'] ?? 0 }}</div>
                                        <div class="text-[11px] text-slate-500">Connected</div>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold text-indigo-600">{{ $m['interested_or_positive'] ?? 0 }}</div>
                                        <div class="text-[11px] text-slate-500">Interested</div>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold">{{ $m['total_talk_seconds'] ?? 0 }}s</div>
                                        <div class="text-[11px] text-slate-500">Talk Time</div>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold text-emerald-600">{{ $m['whatsapp_invites_sent'] ?? 0 }}</div>
                                        <div class="text-[11px] text-slate-500">WA Bot Sent</div>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xl font-extrabold {{ ($m['escalations_flagged'] ?? 0) > 0 ? 'text-rose-600' : '' }}">{{ $m['escalations_flagged'] ?? 0 }}</div>
                                        <div class="text-[11px] text-slate-500">Escalations</div>
                                    </div>
                                </div>

                                <!-- Executive Summary -->
                                <div class="p-4 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200/70 dark:border-indigo-800/60 text-sm text-slate-800 dark:text-slate-100 leading-relaxed">
                                    <div class="text-xs font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-300 mb-1">Executive Summary</div>
                                    {{ $report['executive_summary'] ?? '' }}
                                </div>

                                <!-- Highlights & Next Actions -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div class="p-4 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Key Findings & Highlights</div>
                                        <ul class="space-y-1.5 text-xs text-slate-700 dark:text-slate-300 list-disc list-inside">
                                            @foreach (($report['key_highlights'] ?? []) as $hl)
                                                <li>{{ $hl }}</li>
                                            @endforeach
                                        </ul>
                                    </div>

                                    <div class="p-4 rounded-2xl bg-white dark:bg-slate-950 border border-slate-200/80 dark:border-slate-800">
                                        <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-2">Recommended Next Actions</div>
                                        <ul class="space-y-1.5 text-xs text-slate-700 dark:text-slate-300 list-disc list-inside">
                                            @foreach (($report['recommended_next_actions'] ?? []) as $act)
                                                <li>{{ $act }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>

                                <!-- Per-Recipient Breakdown Table -->
                                <div tabindex="0" role="region" aria-label="Recipient handover table" class="table-region">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr class="border-b border-slate-200 dark:border-slate-800 uppercase text-slate-500">
                                                <th class="py-2.5 pr-3">Recipient</th>
                                                <th class="py-2.5 px-3">Status & Outcome</th>
                                                <th class="py-2.5 px-3">Language</th>
                                                <th class="py-2.5 pl-3">Findings & Extracted Data</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                            @foreach (($report['recipient_reports'] ?? []) as $row)
                                                <tr>
                                                    <th scope="row" class="py-3 pr-3 font-semibold whitespace-nowrap">
                                                        <div>{{ $row['recipient'] }}</div>
                                                        <div class="font-mono font-normal text-slate-500">{{ $row['phone'] }} ({{ $row['duration_seconds'] }}s)</div>
                                                    </th>
                                                    <td class="py-3 px-3 whitespace-nowrap">
                                                        <span class="px-2 py-0.5 rounded-full font-bold capitalize bg-slate-100 dark:bg-slate-800">{{ str_replace('_', ' ', $row['outcome'] ?: $row['status']) }}</span>
                                                        @if (! empty($row['whatsapp_sent']))
                                                            <span class="ms-1 text-emerald-600 font-bold">• WA Sent</span>
                                                        @endif
                                                    </td>
                                                    <td class="py-3 px-3 whitespace-nowrap">{{ $row['language'] }}</td>
                                                    <td class="py-3 pl-3 text-slate-700 dark:text-slate-300">{{ $row['key_findings'] }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        <!-- AI Execution Plan & Live Call Progress Card -->
                        <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5 print:hidden">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-base font-bold text-slate-900 dark:text-white">AI Execution Plan & Call Queue</h3>
                                    <p class="text-xs text-slate-500 mt-0.5">{{ $plan['strategy_summary'] ?? '' }}</p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="px-3 py-1 rounded-xl text-xs font-semibold bg-slate-100 dark:bg-slate-800">
                                        Agent: {{ $activeTask->agent?->name ?? 'Auto' }}
                                    </span>
                                    @if ($activeTask->callLogs->isNotEmpty() && ! $report)
                                        <button wire:click="regenerateReport" type="button" class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 text-xs font-semibold">
                                            Generate Interim Report
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <!-- Planned Steps -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                                @foreach (($plan['steps'] ?? []) as $idx => $stepText)
                                    <div class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200/70 dark:border-slate-800 flex items-start gap-2.5">
                                        <span class="h-5 w-5 rounded-lg bg-indigo-600 text-white font-bold flex items-center justify-center shrink-0 text-[11px]">{{ $idx + 1 }}</span>
                                        <span class="text-slate-700 dark:text-slate-300">{{ $stepText }}</span>
                                    </div>
                                @endforeach
                            </div>

                            @if ($activeTask->status === 'planned')
                                <!-- Editable Script Before Execution -->
                                <div class="space-y-3 pt-2 border-t border-slate-200 dark:border-slate-800">
                                    <div>
                                        <x-input-label value="AI Planned Opening Greeting (Editable before starting)" />
                                        <textarea wire:model="editable_greeting" rows="2" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs"></textarea>
                                    </div>
                                    <div>
                                        <x-input-label value="AI Planned Call Instructions & Questions (Editable before starting)" />
                                        <textarea wire:model="editable_system_prompt" rows="4" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs font-mono"></textarea>
                                    </div>
                                </div>
                            @endif

                            <!-- Targets / Live Calls Table -->
                            <div tabindex="0" role="region" aria-label="Planned and executing calls" class="table-region">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="border-b border-slate-200 dark:border-slate-800 uppercase text-slate-500">
                                            <th class="py-2.5 pr-3">Target Recipient</th>
                                            <th class="py-2.5 px-3">Call Status</th>
                                            <th class="py-2.5 pl-3">Live Transcript / Context</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @if ($activeTask->callLogs->isNotEmpty())
                                            @foreach ($activeTask->callLogs as $call)
                                                <tr>
                                                    <th scope="row" class="py-3 pr-3 font-semibold whitespace-nowrap">
                                                        <div>{{ $call->contact_name ?: 'Recipient' }}</div>
                                                        <div class="font-mono font-normal text-slate-500">{{ $call->phone_number }}</div>
                                                    </th>
                                                    <td class="py-3 px-3 whitespace-nowrap">
                                                        <span class="px-2.5 py-1 rounded-full font-bold uppercase text-[10px] {{ $call->status === 'completed' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : ($call->isLive() ? 'bg-indigo-100 text-indigo-800 animate-pulse' : 'bg-rose-100 text-rose-800') }}">
                                                            {{ str_replace('_', ' ', $call->status) }}
                                                        </span>
                                                    </td>
                                                    <td class="py-3 pl-3 text-slate-600 dark:text-slate-300">
                                                        @if ($call->messages->isNotEmpty())
                                                            <span class="font-semibold">{{ $call->messages->last()->role === 'agent' ? 'AI:' : 'Caller:' }}</span>
                                                            "{{ \Illuminate\Support\Str::limit($call->messages->last()->content, 110) }}"
                                                        @else
                                                            {{ $call->summary ?: 'Waiting in 4G dialer queue...' }}
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @else
                                            @foreach (($plan['targets'] ?? []) as $t)
                                                <tr>
                                                    <th scope="row" class="py-3 pr-3 font-semibold whitespace-nowrap">
                                                        <div>{{ $t['name'] ?? 'Recipient' }}</div>
                                                        <div class="font-mono font-normal text-slate-500">{{ $t['phone'] ?? '' }}</div>
                                                    </th>
                                                    <td class="py-3 px-3 whitespace-nowrap">
                                                        <span class="px-2.5 py-1 rounded-full font-semibold bg-slate-100 dark:bg-slate-800">Ready to Dial</span>
                                                    </td>
                                                    <td class="py-3 pl-3 text-slate-500">{{ $t['context'] ?: 'Omnilingual 25-language execution' }}</td>
                                                </tr>
                                            @endforeach
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
