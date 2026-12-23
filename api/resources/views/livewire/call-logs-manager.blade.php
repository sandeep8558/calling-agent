<div wire:poll.5s>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Call Logs, Recordings & Transcripts</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Audit full two-way 4G VoLTE recordings, AI summaries, and turn-by-turn transcripts.</p>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if ($selectedCall)
            <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-md space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                            Call #{{ $selectedCall->id }} — {{ $selectedCall->contact_name ?: 'Caller' }} ({{ $selectedCall->phone_number }})
                        </h2>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Agent: <span class="font-semibold">{{ $selectedCall->agent?->name ?? 'Default' }}</span> •
                            Outcome: <span class="font-semibold capitalize">{{ str_replace('_', ' ', $selectedCall->outcome) }}</span> •
                            Duration: {{ $selectedCall->duration_seconds }}s
                        </p>
                    </div>
                    <button wire:click="$set('selectedCallId', null)" type="button" class="px-3.5 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs font-semibold">
                        Close Transcript ✕
                    </button>
                </div>

                @php
                    $turnLatencies = $selectedCall->messages->where('role', 'agent')->where('latency_ms', '>', 0)->pluck('latency_ms')->sort()->values();
                    $avgLat = $turnLatencies->isNotEmpty() ? (int) round($turnLatencies->avg()) : null;
                    $minLat = $turnLatencies->first();
                    $p95Lat = $turnLatencies->isNotEmpty() ? $turnLatencies->get((int) floor(($turnLatencies->count() - 1) * 0.95)) : null;
                @endphp
                @if ($avgLat !== null)
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                        <div class="px-3.5 py-2 rounded-2xl bg-emerald-50/80 dark:bg-emerald-950/40 border border-emerald-200/70 dark:border-emerald-800/50 text-emerald-900 dark:text-emerald-200">
                            <span class="font-semibold">Fastest Turn:</span> {{ $minLat }}ms
                        </div>
                        <div class="px-3.5 py-2 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 text-slate-800 dark:text-slate-200">
                            <span class="font-semibold">Average Turn Latency:</span> {{ $avgLat }}ms
                        </div>
                        <div class="px-3.5 py-2 rounded-2xl bg-amber-50/80 dark:bg-amber-950/40 border border-amber-200/70 dark:border-amber-800/50 text-amber-900 dark:text-amber-200">
                            <span class="font-semibold">P95 Turn Latency:</span> {{ $p95Lat }}ms
                        </div>
                    </div>
                @endif

                @if ($selectedCall->summary)
                    <div class="p-3.5 rounded-2xl bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-200/70 dark:border-indigo-800/60 text-xs text-indigo-950 dark:text-indigo-200">
                        <span class="font-bold">AI Call Summary:</span> {{ $selectedCall->summary }}
                    </div>
                @endif

                @if ($selectedCall->recordingUrl())
                    <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800">
                        <div class="text-xs font-semibold text-slate-600 dark:text-slate-400 mb-2">Full Stitched Call Audio (.wav)</div>
                        <audio controls class="w-full h-9" src="{{ $selectedCall->recordingUrl() }}"></audio>
                    </div>
                @endif

                <div class="space-y-2.5 max-h-80 overflow-y-auto p-1">
                    @forelse ($selectedCall->messages as $m)
                        <div class="flex {{ $m->role === 'agent' ? 'justify-start' : 'justify-end' }}">
                            <div class="max-w-[82%] px-4 py-2.5 rounded-2xl text-xs leading-relaxed {{ $m->role === 'agent' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-900 dark:text-slate-100' }}">
                                <div class="text-[10px] font-bold uppercase opacity-75 mb-0.5">
                                    {{ $m->role === 'agent' ? 'AI Agent' : 'Caller' }}
                                    @if ($m->latency_ms > 0)
                                        • {{ $m->latency_ms }}ms
                                    @endif
                                </div>
                                <div>{{ $m->content }}</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-slate-500 text-center py-6">No transcript turns captured for this call.</p>
                    @endforelse
                </div>
            </div>
        @endif

        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <x-text-input wire:model.live.debounce.250ms="search" type="search" class="w-full sm:w-80" placeholder="Search mobile, contact, or summary..." />
                <select wire:model.live="direction" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                    <option value="">All Channels</option>
                    <option value="outbound">Outbound 4G SIM</option>
                    <option value="inbound">Inbound 4G SIM</option>
                    <option value="web_test">Browser Mic Test</option>
                </select>
            </div>

            <div tabindex="0" role="region" aria-label="Call history logs" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                            <th class="py-3 pr-4 font-semibold">Caller / Recipient</th>
                            <th class="py-3 px-4 font-semibold">Channel</th>
                            <th class="py-3 px-4 font-semibold">Agent</th>
                            <th class="py-3 px-4 font-semibold">Status & Outcome</th>
                            <th class="py-3 px-4 font-semibold">Audio Recording</th>
                            <th class="py-3 pl-4 font-semibold text-right">Transcript</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($calls as $call)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <th scope="row" class="py-3.5 pr-4 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                                    <div>{{ $call->contact_name ?: 'Unknown' }}</div>
                                    <div class="text-xs font-normal font-mono text-slate-500">{{ $call->phone_number }} • {{ $call->created_at?->format('d M h:i A') }}</div>
                                </th>
                                <td class="py-3.5 px-4 whitespace-nowrap text-xs uppercase font-medium text-slate-600 dark:text-slate-300">
                                    {{ str_replace('_', ' ', $call->direction) }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap text-xs text-slate-700 dark:text-slate-300">
                                    {{ $call->agent?->name ?? '—' }}
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap text-xs">
                                    <span class="px-2.5 py-1 rounded-full font-semibold {{ $call->status === 'completed' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' : ($call->isLive() ? 'bg-indigo-100 text-indigo-700' : 'bg-rose-100 text-rose-700') }}">
                                        {{ str_replace('_', ' ', $call->status) }}
                                    </span>
                                    <span class="ms-1 text-slate-500 capitalize">({{ str_replace('_', ' ', $call->outcome) }} • {{ $call->duration_seconds }}s)</span>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    @if ($call->recordingUrl())
                                        <audio controls preload="none" class="h-8 w-48" src="{{ $call->recordingUrl() }}"></audio>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="py-3.5 pl-4 whitespace-nowrap text-right">
                                    <button wire:click="viewTranscript({{ $call->id }})" type="button" class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 text-xs font-semibold hover:bg-indigo-100">
                                        Transcript ({{ $call->messages_count }})
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-8 text-center text-xs text-slate-500">No call logs found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div>{{ $calls->links() }}</div>
        </div>
    </div>
</div>
