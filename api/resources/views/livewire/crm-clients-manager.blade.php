<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">CRM Clients & Onboarded Turf Partners</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-300">
                        {{ $kpis['total'] }} {{ Str::plural('Client', $kpis['total']) }}
                    </span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Manage onboarded turf.infoleena.com partners, plan subscriptions, venue pricing profiles, and AI check-in calls.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('leads') }}" wire:navigate class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    View Leads Funnel →
                </a>
                <button wire:click="openCreate" type="button" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-sm">
                    + Add CRM Client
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
        @if (session('err'))
            <div role="alert" class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium">
                {{ session('err') }}
            </div>
        @endif

        <!-- Client Portfolio KPI Cards -->
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total CRM Clients</div>
                <div class="mt-2 text-3xl font-extrabold text-slate-900 dark:text-white">{{ $kpis['total'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Registered partner accounts</div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Active Partners</div>
                <div class="mt-2 text-3xl font-extrabold text-emerald-600 dark:text-emerald-400">{{ $kpis['active'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Live on turf.infoleena.com</div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">Onboarding</div>
                <div class="mt-2 text-3xl font-extrabold text-amber-600 dark:text-amber-400">{{ $kpis['onboarding'] }}</div>
                <div class="mt-1 text-xs text-slate-500">Setting up courts & photos</div>
            </div>

            <div class="p-5 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                <div class="text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">30-Day Free Trial</div>
                <div class="mt-2 text-3xl font-extrabold text-indigo-600 dark:text-indigo-400">{{ $kpis['trial'] }}</div>
                <div class="mt-1 text-xs text-slate-500">0% commission trial tier</div>
            </div>
        </div>

        @if ($showForm)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-md space-y-5">
                <h2 id="client-form-heading" class="text-lg font-bold text-slate-900 dark:text-white">{{ $editingId ? 'Edit CRM Client Profile' : 'Add New CRM Client' }}</h2>
                <form wire:submit="save" aria-labelledby="client-form-heading" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="cl_company" value="Turf / Arena / Company Name" />
                            <x-text-input wire:model="company_name" id="cl_company" name="company_name" type="text" autocomplete="organization" class="mt-1.5 block w-full" placeholder="e.g. Dange Sports Turf" />
                        </div>
                        <div>
                            <x-input-label for="cl_name" value="Owner / Partner Full Name *" />
                            <x-text-input wire:model="name" id="cl_name" name="name" type="text" autocomplete="name" class="mt-1.5 block w-full" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="cl_phone" value="Mobile Number *" />
                            <x-text-input wire:model="phone" id="cl_phone" name="phone" type="tel" autocomplete="tel" class="mt-1.5 block w-full font-mono" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <x-input-label for="cl_city" value="City / Location" />
                            <x-text-input wire:model="city" id="cl_city" name="city" type="text" autocomplete="address-level2" class="mt-1.5 block w-full" placeholder="Thane / Mumbai / Navi Mumbai" />
                        </div>
                        <div>
                            <x-input-label for="cl_email" value="Email Address" />
                            <x-text-input wire:model="email" id="cl_email" name="email" type="email" autocomplete="email" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="cl_plan" value="Subscription Plan Tier" />
                            <select wire:model="plan_tier" id="cl_plan" name="plan_tier" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($plans as $planOption)
                                    <option value="{{ $planOption }}">{{ $planOption }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="cl_status" value="Account Status" />
                            <select wire:model="account_status" id="cl_status" name="account_status" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($statuses as $stKey => $stLabel)
                                    <option value="{{ $stKey }}">{{ $stLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <fieldset class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800">
                        <legend class="px-2 text-xs font-bold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">Venue & Slot Configuration (Injected into AI Calls)</legend>
                        <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mt-2">
                            <div>
                                <x-input-label for="cl_sports" value="Sports Offered" />
                                <x-text-input wire:model="sports" id="cl_sports" name="sports" type="text" class="mt-1 block w-full text-xs" placeholder="Box Cricket, 5v5 Football" />
                            </div>
                            <div>
                                <x-input-label for="cl_hours" value="Operating Hours" />
                                <x-text-input wire:model="operating_hours" id="cl_hours" name="operating_hours" type="text" class="mt-1 block w-full text-xs" placeholder="6 AM – 12 Midnight" />
                            </div>
                            <div>
                                <x-input-label for="cl_wkday" value="Weekday Rate (/hr)" />
                                <x-text-input wire:model="weekday_price" id="cl_wkday" name="weekday_price" type="text" class="mt-1 block w-full text-xs font-mono" placeholder="₹1,000" />
                            </div>
                            <div>
                                <x-input-label for="cl_wkend" value="Weekend Rate (/hr)" />
                                <x-text-input wire:model="weekend_price" id="cl_wkend" name="weekend_price" type="text" class="mt-1 block w-full text-xs font-mono" placeholder="₹1,200" />
                            </div>
                        </div>
                    </fieldset>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="cl_lang" value="Preferred Indian Language" />
                            <select wire:model="preferred_language" id="cl_lang" name="preferred_language" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="">— Auto-Detect (All 25 Indian Languages) —</option>
                                @foreach ($languageOptions as $langKey => $langLabel)
                                    <option value="{{ $langKey }}">{{ $langLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <x-input-label for="cl_notes" value="Account Notes & Onboarding Summary" />
                            <textarea wire:model="notes" id="cl_notes" name="notes" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm" placeholder="Bank payout status, advance % preference, custom notes..."></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3">
                        <button wire:click="$set('showForm', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold">Save CRM Client</button>
                    </div>
                </form>
            </div>
        @endif

        <!-- CRM Clients Directory Card -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
            <search aria-label="Search and filter CRM clients">
                <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                    <div class="flex flex-col sm:flex-row flex-wrap gap-2.5 flex-1">
                        <label for="clients_search_input" class="sr-only">Search CRM clients</label>
                        <x-text-input
                            wire:model.live.debounce.250ms="search"
                            id="clients_search_input"
                            name="search"
                            type="search"
                            autocorrect="off"
                            spellcheck="false"
                            class="w-full sm:w-72"
                            placeholder="Search venue, owner, mobile, city..."
                        />

                        <label for="clients_status_filter" class="sr-only">Filter by account status</label>
                        <select wire:model.live="statusFilter" id="clients_status_filter" name="statusFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            <option value="">All Account Statuses</option>
                            @foreach ($statuses as $stKey => $stLabel)
                                <option value="{{ $stKey }}">{{ $stLabel }}</option>
                            @endforeach
                        </select>

                        <label for="clients_plan_filter" class="sr-only">Filter by subscription plan</label>
                        <select wire:model.live="planFilter" id="clients_plan_filter" name="planFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            <option value="">All Plan Tiers</option>
                            @foreach ($plans as $planOption)
                                <option value="{{ $planOption }}">{{ $planOption }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex items-center gap-2 text-xs">
                        <label for="client_call_agent" class="text-slate-500 whitespace-nowrap">Call with Agent:</label>
                        <select wire:model="selectedAgentId" id="client_call_agent" name="selectedAgentId" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                            @foreach ($agents as $ag)
                                <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </search>

            <h2 id="crm-clients-heading" class="sr-only">Onboarded CRM Clients Table</h2>
            <div tabindex="0" role="region" aria-labelledby="crm-clients-heading" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead class="sticky top-0 z-10 bg-white dark:bg-slate-900">
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                            <th class="py-3 pr-4 font-semibold">Venue & Partner</th>
                            <th class="py-3 px-4 font-semibold">Mobile & Language</th>
                            <th class="py-3 px-4 font-semibold">Plan & Account Status</th>
                            <th class="py-3 px-4 font-semibold">Turf Configuration</th>
                            <th class="py-3 pl-4 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($clients as $client)
                            @php
                                $td = is_array($client->turf_details) ? $client->turf_details : [];
                                $statusStyle = match ($client->account_status) {
                                    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
                                    'onboarding' => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
                                    'renewal_due' => 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800',
                                    'churned' => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
                                    default => 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <th scope="row" class="py-3.5 pr-4 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                                    <div>{{ $client->company_name ?: $client->name }}</div>
                                    <div class="text-xs font-normal text-slate-500">
                                        {{ $client->name }}{{ $client->city ? ' • '.$client->city : '' }}
                                    </div>
                                </th>

                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <div class="font-mono text-xs text-slate-800 dark:text-slate-200">{{ $client->phone }}</div>
                                    <div class="text-[11px] text-slate-500">
                                        {{ $client->preferred_language ?: 'Omnilingual Auto' }}{{ $client->email ? ' • '.$client->email : '' }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 whitespace-nowrap space-y-1">
                                    <div>
                                        <span class="px-2.5 py-0.5 rounded-lg text-[11px] font-bold bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300">
                                            {{ $client->plan_tier }}
                                        </span>
                                    </div>
                                    <div>
                                        <label for="cl_status_sel_{{ $client->id }}" class="sr-only">Update account status for {{ $client->company_name ?: $client->name }}</label>
                                        <select
                                            id="cl_status_sel_{{ $client->id }}"
                                            wire:change="updateStatus({{ $client->id }}, $event.target.value)"
                                            class="rounded-xl text-xs font-semibold py-1 pl-2.5 pr-7 border {{ $statusStyle }}"
                                        >
                                            @foreach ($statuses as $stKey => $stLabel)
                                                <option value="{{ $stKey }}" @selected($client->account_status === $stKey)>{{ $stLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-xs text-slate-600 dark:text-slate-300 max-w-xs">
                                    @if (! empty($td))
                                        <div class="font-medium truncate">
                                            {{ $td['sports'] ?? 'Multi-sport' }}
                                            @if (! empty($td['weekday_price']) || ! empty($td['weekend_price']))
                                                • <span class="font-mono">{{ $td['weekday_price'] ?? '—' }} / {{ $td['weekend_price'] ?? '—' }}</span>
                                            @endif
                                        </div>
                                        @if (! empty($td['operating_hours']))
                                            <div class="text-[11px] text-slate-400">{{ $td['operating_hours'] }}</div>
                                        @endif
                                    @else
                                        <div class="truncate text-slate-500">{{ $client->notes ?: 'Pending venue details' }}</div>
                                    @endif
                                </td>

                                <td class="py-3.5 pl-4 whitespace-nowrap text-right space-x-1.5">
                                    <button wire:click="callClient({{ $client->id }})" type="button" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                        <span>Call Client</span>
                                    </button>
                                    <button wire:click="sendWhatsAppBot({{ $client->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 text-xs font-semibold hover:bg-teal-100">
                                        WA Bot
                                    </button>
                                    <button wire:click="edit({{ $client->id }})" type="button" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-medium">Edit</button>
                                    <button wire:click="deleteClient({{ $client->id }})" wire:confirm="Remove CRM Client '{{ $client->company_name ?: $client->name }}'?" type="button" class="text-xs text-rose-500 hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-xs text-slate-500">
                                    No CRM clients yet. Click <strong>+ Add CRM Client</strong> or convert a prospect from <a href="{{ route('leads') }}" wire:navigate class="text-indigo-600 underline font-semibold">Leads</a>!
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
