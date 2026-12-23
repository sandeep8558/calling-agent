<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Sales & Marketing Leads Pipeline</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
                        {{ $totalLeads }} {{ Str::plural('Lead', $totalLeads) }}
                    </span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Track prospects across funnel stages, dial outbound AI pitches, and convert interested turf owners into CRM Clients.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button wire:click="$toggle('showBulkImport')" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    Bulk CSV Lead Paste
                </button>
                <button wire:click="openCreate" type="button" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-sm">
                    + Add Lead
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('msg'))
            <div role="status" class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium flex flex-wrap items-center justify-between gap-2">
                <span>{{ session('msg') }}</span>
                <a href="{{ route('clients') }}" wire:navigate class="text-xs font-bold underline hover:opacity-80">View CRM Clients →</a>
            </div>
        @endif

        <!-- Pipeline Stage Filter Pills (Single-Row Horizontal Scroll on Small Screens) -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1" role="group" aria-label="Filter leads by pipeline stage">
            <button
                wire:click="setStageFilter('')"
                type="button"
                aria-pressed="{{ $stageFilter === '' ? 'true' : 'false' }}"
                class="flex-none inline-flex items-center gap-2 px-3.5 py-2 rounded-2xl text-xs font-bold border transition {{ $stageFilter === '' ? 'bg-slate-900 text-white border-slate-900 dark:bg-indigo-600 dark:border-indigo-500 shadow-sm' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}"
            >
                <span>All Stages</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] {{ $stageFilter === '' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">{{ $totalLeads }}</span>
            </button>

            @foreach ($stages as $stageKey => $stageLabel)
                @php
                    $cnt = $stageCounts[$stageKey] ?? 0;
                    $active = $stageFilter === $stageKey;
                @endphp
                <button
                    wire:click="setStageFilter('{{ $stageKey }}')"
                    type="button"
                    aria-pressed="{{ $active ? 'true' : 'false' }}"
                    class="flex-none inline-flex items-center gap-2 px-3.5 py-2 rounded-2xl text-xs font-bold border transition {{ $active ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}"
                >
                    <span>{{ $stageLabel }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] {{ $active ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">{{ $cnt }}</span>
                </button>
            @endforeach
        </div>

        @if ($showBulkImport)
            <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <div>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Bulk Import Sales Leads (<code>Owner / Turf Name, Phone, City, Notes</code>)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Paste one prospect per line to queue them into your New Prospect funnel.</p>
                </div>
                <div>
                    <label for="bulk_leads_csv" class="sr-only">Paste CSV lead lines</label>
                    <textarea wire:model="bulkLeadsCsv" id="bulk_leads_csv" name="bulkLeadsCsv" rows="4" class="block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs font-mono" placeholder="GreenField Box Cricket, 9876543210, Thane, 2 astro courts&#10;Metro Kickoff Arena, 9123456780, Pune, Interested in ₹999 Founder Offer"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button wire:click="$set('showBulkImport', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">Close</button>
                    <button wire:click="importBulkLeads" type="button" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold">Import Leads</button>
                </div>
            </div>
        @endif

        @if ($showForm)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-md space-y-4">
                <h2 id="lead-form-heading" class="text-lg font-bold text-slate-900 dark:text-white">{{ $editingId ? 'Edit Sales Lead' : 'Add New Sales Lead' }}</h2>
                <form wire:submit="save" aria-labelledby="lead-form-heading" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="lead_name" value="Prospect Full Name *" />
                            <x-text-input wire:model="name" id="lead_name" name="name" type="text" autocomplete="name" class="mt-1.5 block w-full" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="lead_phone" value="Mobile Number *" />
                            <x-text-input wire:model="phone" id="lead_phone" name="phone" type="tel" autocomplete="tel" class="mt-1.5 block w-full font-mono" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="lead_business" value="Turf / Business Name" />
                            <x-text-input wire:model="business_name" id="lead_business" name="business_name" type="text" autocomplete="organization" class="mt-1.5 block w-full" placeholder="e.g. Skyline Box Cricket" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <x-input-label for="lead_city" value="City / Area" />
                            <x-text-input wire:model="city" id="lead_city" name="city" type="text" autocomplete="address-level2" class="mt-1.5 block w-full" placeholder="Mumbai / Thane / Pune" />
                        </div>
                        <div>
                            <x-input-label for="lead_email" value="Email Address" />
                            <x-text-input wire:model="email" id="lead_email" name="email" type="email" autocomplete="email" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="lead_source" value="Lead Source" />
                            <select wire:model="source" id="lead_source" name="source" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="Manual">Manual Entry</option>
                                <option value="Contacts Directory">Contacts Directory</option>
                                <option value="Google Contacts">Google Contacts</option>
                                <option value="Outbound AI Call">Outbound AI Call</option>
                                <option value="Turf Marketing Hub">Turf Marketing Hub</option>
                                <option value="turf.infoleena.com">turf.infoleena.com</option>
                                <option value="CSV Lead Import">CSV Lead Import</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="lead_stage" value="Pipeline Stage" />
                            <select wire:model="stage" id="lead_stage" name="stage" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($stages as $sKey => $sLabel)
                                    <option value="{{ $sKey }}">{{ $sLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="lead_lang" value="Preferred Indian Language" />
                            <select wire:model="preferred_language" id="lead_lang" name="preferred_language" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="">— Auto-Detect (All 25 Indian Languages) —</option>
                                @foreach ($languageOptions as $langKey => $langLabel)
                                    <option value="{{ $langKey }}">{{ $langLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <x-input-label for="lead_notes" value="Sales Pitch Context & Call Notes" />
                            <textarea wire:model="notes" id="lead_notes" name="notes" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm" placeholder="Current booking pain points, number of courts, callback preferences..."></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3">
                        <button wire:click="$set('showForm', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold">Save Lead</button>
                    </div>
                </form>
            </div>
        @endif

        <!-- Leads Pipeline Table Card -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
            <search aria-label="Search and filter leads">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 flex-1">
                        <label for="leads_search_input" class="sr-only">Search leads</label>
                        <x-text-input
                            wire:model.live.debounce.250ms="search"
                            id="leads_search_input"
                            name="search"
                            type="search"
                            autocorrect="off"
                            spellcheck="false"
                            class="w-full sm:w-80"
                            placeholder="Search prospect, turf name, mobile, city..."
                        />
                        <span class="text-xs text-slate-500" id="leads-pipeline-heading">
                            Showing <strong>{{ $leads->count() }}</strong> {{ Str::plural('lead', $leads->count()) }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 text-xs">
                        <label for="lead_call_agent" class="text-slate-500 whitespace-nowrap">Pitch with Agent:</label>
                        <select wire:model="selectedAgentId" id="lead_call_agent" name="selectedAgentId" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            @foreach ($agents as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </search>

            <div tabindex="0" role="region" aria-labelledby="leads-pipeline-heading" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-white dark:bg-slate-900">
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                            <th class="py-3 pr-4 font-semibold">Prospect / Turf</th>
                            <th class="py-3 px-4 font-semibold">Mobile & Source</th>
                            <th class="py-3 px-4 font-semibold">Pipeline Stage</th>
                            <th class="py-3 px-4 font-semibold">Notes & Last Call</th>
                            <th class="py-3 pl-4 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($leads as $lead)
                            @php
                                $stageBadge = match ($lead->stage) {
                                    'interested', 'trial_started' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
                                    'callback_scheduled' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
                                    'converted' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800',
                                    'lost' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
                                    default => 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <th scope="row" class="py-3.5 pr-4 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                                    <div>{{ $lead->name }}</div>
                                    <div class="text-xs font-normal text-slate-500">
                                        {{ $lead->business_name ?: 'Independent Turf Prospect' }}{{ $lead->city ? ' • '.$lead->city : '' }}
                                    </div>
                                </th>

                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-mono text-xs text-slate-800 dark:text-slate-200">{{ $lead->phone }}</div>
                                    <div class="text-[11px] text-slate-500">
                                        {{ $lead->source }}{{ $lead->preferred_language ? ' • '.$lead->preferred_language : '' }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <label for="stage_sel_{{ $lead->id }}" class="sr-only">Update pipeline stage for {{ $lead->name }}</label>
                                    <select
                                        id="stage_sel_{{ $lead->id }}"
                                        wire:change="updateStage({{ $lead->id }}, $event.target.value)"
                                        class="rounded-xl text-xs font-semibold py-1.5 pl-2.5 pr-7 border {{ $stageBadge }}"
                                    >
                                        @foreach ($stages as $sKey => $sLabel)
                                            <option value="{{ $sKey }}" @selected($lead->stage === $sKey)>{{ $sLabel }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td class="py-3.5 px-4 text-xs text-slate-600 dark:text-slate-400 max-w-xs">
                                    <div class="truncate">{{ $lead->notes ?: '—' }}</div>
                                    @if ($lead->last_called_at)
                                        <div class="text-[11px] text-slate-400 mt-0.5">Last called {{ $lead->last_called_at->diffForHumans() }}</div>
                                    @endif
                                </td>

                                <td class="py-3.5 pl-4 whitespace-nowrap text-right space-x-1.5">
                                    <button wire:click="callLead({{ $lead->id }})" type="button" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                        <span>Call Lead</span>
                                    </button>

                                    @if ($lead->stage !== 'converted' && ! $lead->converted_client_id)
                                        <button wire:click="convertLeadToClient({{ $lead->id }})" type="button" class="px-3 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 text-xs font-semibold hover:bg-indigo-100">
                                            Convert → Client
                                        </button>
                                    @else
                                        <a href="{{ route('clients') }}" wire:navigate class="inline-flex items-center px-2.5 py-1 rounded-lg bg-indigo-100/80 dark:bg-indigo-950 text-indigo-800 dark:text-indigo-300 text-[11px] font-bold">
                                            CRM Client ✓
                                        </a>
                                    @endif

                                    <button wire:click="edit({{ $lead->id }})" type="button" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-medium">Edit</button>
                                    <button wire:click="deleteLead({{ $lead->id }})" wire:confirm="Remove '{{ $lead->name }}' from Leads?" type="button" class="text-xs text-rose-500 hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-xs text-slate-500">
                                    No leads in this stage yet. Click <strong>+ Add Lead</strong>, paste a CSV list, or promote someone from <a href="{{ route('contacts') }}" wire:navigate class="text-indigo-600 underline font-semibold">Contacts</a>!
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
