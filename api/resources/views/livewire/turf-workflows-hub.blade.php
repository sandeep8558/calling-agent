<div wire:poll.4s>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">turf.infoleena.com Voice Operations Hub</h1>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">Live Bridge</span>
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Manage Turf Owner Onboarding, Outbound Founder-Offer Marketing Campaigns, and Inbound 24x7 Resolution Tickets.</p>
            </div>
            <a href="https://turf.infoleena.com" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-900 dark:bg-slate-800 text-white text-xs font-semibold hover:bg-slate-800">
                <span>Open turf.infoleena.com ↗</span>
            </a>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('hub_msg'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('hub_msg') }}
            </div>
        @endif

        <!-- 3-Pillar Selector Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <button wire:click="setTab('onboarding')" type="button" class="text-left p-5 rounded-3xl border transition {{ $activeTab === 'onboarding' ? 'bg-indigo-600 text-white border-indigo-500 shadow-md' : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider {{ $activeTab === 'onboarding' ? 'text-indigo-200' : 'text-indigo-600 dark:text-indigo-400' }}">1. Onboarding Process</span>
                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full {{ $activeTab === 'onboarding' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">{{ $counts['onboarding'] }} calls</span>
                </div>
                <div class="mt-2 text-lg font-extrabold">Turf Owner Onboarding</div>
                <p class="mt-1 text-xs {{ $activeTab === 'onboarding' ? 'text-indigo-100' : 'text-slate-500 dark:text-slate-400' }}">
                    Collects turf name, sports, surface, timings & pricing + triggers WhatsApp Onboarding Bot ({{ $counts['wa_invites'] }} invites sent).
                </p>
            </button>

            <button wire:click="setTab('marketing')" type="button" class="text-left p-5 rounded-3xl border transition {{ $activeTab === 'marketing' ? 'bg-indigo-600 text-white border-indigo-500 shadow-md' : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider {{ $activeTab === 'marketing' ? 'text-indigo-200' : 'text-emerald-600 dark:text-emerald-400' }}">2. Outbound Marketing</span>
                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full {{ $activeTab === 'marketing' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' }}">{{ $counts['hot_leads'] }} interested</span>
                </div>
                <div class="mt-2 text-lg font-extrabold">30-Day Trial & ₹999 Offer</div>
                <p class="mt-1 text-xs {{ $activeTab === 'marketing' ? 'text-indigo-100' : 'text-slate-500 dark:text-slate-400' }}">
                    Batch outbound 4G dialer pitching 0% commission Free Trial, advance payment protection & QR standee.
                </p>
            </button>

            <button wire:click="setTab('resolution')" type="button" class="text-left p-5 rounded-3xl border transition {{ $activeTab === 'resolution' ? 'bg-indigo-600 text-white border-indigo-500 shadow-md' : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-indigo-400' }}">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider {{ $activeTab === 'resolution' ? 'text-indigo-200' : 'text-amber-600 dark:text-amber-400' }}">3. Inbound Resolution</span>
                    <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full {{ $counts['open_escalations'] > 0 ? 'bg-rose-500 text-white' : ($activeTab === 'resolution' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300') }}">
                        {{ $counts['open_escalations'] }} escalations
                    </span>
                </div>
                <div class="mt-2 text-lg font-extrabold">Player & Owner Helpdesk</div>
                <p class="mt-1 text-xs {{ $activeTab === 'resolution' ? 'text-indigo-100' : 'text-slate-500 dark:text-slate-400' }}">
                    Auto-answers +91 80803 24209 in all 25 Indian languages for bookings, 7-day refunds, payouts & slot locks.
                </p>
            </button>
        </div>

        <!-- TAB 1: ONBOARDING PIPELINE -->
        @if ($activeTab === 'onboarding')
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                <div class="xl:col-span-4 p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Start Turf Onboarding Call</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Agent <strong>Aarav</strong> calls the turf owner, collects venue details by voice, and sends the WhatsApp Onboarding Bot.</p>
                    </div>

                    <form wire:submit="startOnboardingCall" class="space-y-4">
                        <div>
                            <x-input-label for="onb_owner_name" value="Turf Owner Name" />
                            <x-text-input wire:model="onb_owner_name" id="onb_owner_name" type="text" class="mt-1 block w-full" placeholder="e.g., Rajesh Patil" />
                        </div>
                        <div>
                            <x-input-label for="onb_phone" value="Owner Mobile Number" />
                            <x-text-input wire:model="onb_phone" id="onb_phone" type="tel" class="mt-1 block w-full font-mono" placeholder="9876543210" required />
                            <x-input-error :messages="$errors->get('onb_phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="onb_language" value="Owner's Preferred Indian Language" />
                            <select wire:model="onb_language" id="onb_language" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($languageOptions as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="onb_turf_hint" value="Known Venue / Locality Hint (Optional)" />
                            <x-text-input wire:model="onb_turf_hint" id="onb_turf_hint" type="text" class="mt-1 block w-full" placeholder="e.g., GreenZone Box Cricket, Thane" />
                        </div>
                        <button type="submit" class="w-full py-3 px-4 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold shadow-sm transition">
                            Call & Onboard Turf Owner
                        </button>
                    </form>
                </div>

                <div class="xl:col-span-8 p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Voice-Extracted Turf Onboarding Profiles</h2>
                    <div tabindex="0" role="region" aria-label="Onboarding calls" class="table-region">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase text-slate-500">
                                    <th class="py-3 pr-4">Owner & Phone</th>
                                    <th class="py-3 px-3">Extracted Turf Details</th>
                                    <th class="py-3 px-3">Rates & Timings</th>
                                    <th class="py-3 pl-3 text-right">turf.infoleena.com Sync</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse ($onboardingCalls as $call)
                                    @php $ex = $call->extracted_data ?? []; @endphp
                                    <tr>
                                        <th scope="row" class="py-3.5 pr-4 font-semibold whitespace-nowrap">
                                            <div>{{ $ex['owner_name'] ?? $call->contact_name ?: 'Turf Owner' }}</div>
                                            <div class="text-xs font-mono font-normal text-slate-500">{{ $call->phone_number }} • {{ str_replace('_', ' ', $call->status) }}</div>
                                        </th>
                                        <td class="py-3.5 px-3 text-xs">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-slate-800 dark:text-slate-100">{{ $ex['turf_name'] ?? 'Pending capture' }}</span>
                                                @if ($call->preferred_onboarding_method)
                                                    <span class="px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 font-bold uppercase text-[10px]">
                                                        {{ str_replace('_', '-', $call->preferred_onboarding_method) }}
                                                    </span>
                                                @endif
                                                @if ($call->onboarding_state)
                                                    <span class="px-2 py-0.5 rounded-md bg-amber-50 dark:bg-amber-950 text-amber-800 dark:text-amber-300 font-bold text-[10px]">
                                                        {{ str_replace('_', ' ', $call->onboarding_state) }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div class="text-slate-500 mt-0.5">
                                                {{ implode(' • ', array_filter([$ex['city'] ?? null, $ex['sports'] ?? null, $ex['surface_type'] ?? null])) ?: ($call->summary ?: 'In progress...') }}
                                            </div>
                                        </td>
                                        <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                            <div>Hours: <span class="font-semibold">{{ $ex['operating_hours'] ?? '—' }}</span></div>
                                            <div>WD: {{ $ex['weekday_price'] ?? '—' }} / WE: {{ $ex['weekend_price'] ?? '—' }}</div>
                                        </td>
                                        <td class="py-3.5 pl-3 text-right whitespace-nowrap space-x-1.5">
                                            <button wire:click="triggerWhatsAppInvite({{ $call->id }})" type="button" class="px-2.5 py-1.5 rounded-xl text-xs font-semibold {{ $call->whatsapp_invite_sent ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-indigo-600 text-white' }}">
                                                {{ $call->whatsapp_invite_sent ? '✓ WA Sent' : 'WA Bot' }}
                                            </button>
                                            <button wire:click="triggerImageRequest({{ $call->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-300 text-xs font-semibold">
                                                📸 WA Image
                                            </button>
                                            <button wire:click="triggerListedConfirmation({{ $call->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">
                                                {{ $call->onboarding_state === 'listed_confirmed' ? '✓ Listed' : '✅ Confirm Listed' }}
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="py-10 text-center text-xs text-slate-500">No onboarding calls yet. Launch your first turf onboarding call on the left!</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- TAB 2: OUTBOUND MARKETING CAMPAIGN -->
        @if ($activeTab === 'marketing')
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-6">
                <div class="xl:col-span-5 p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Batch Outbound Turf Marketing Dialer</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Agent <strong>Rohan</strong> pitches the <strong>30-Day 0% Commission Free Trial</strong> + <strong>₹999/mo Founder Offer</strong> and triggers the WhatsApp signup link for interested owners.</p>
                    </div>

                    <form wire:submit="launchMarketingCampaign" class="space-y-4">
                        <div>
                            <x-input-label for="campaign_language" value="Campaign Spoken Indian Language" />
                            <select wire:model="campaign_language" id="campaign_language" class="mt-1 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                @foreach ($languageOptions as $k => $lbl)
                                    <option value="{{ $k }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <x-input-label for="campaign_leads_csv" value="Turf Leads List (One per line: Owner/Turf Name, Mobile, City/Courts)" />
                            <textarea wire:model="campaign_leads_csv" id="campaign_leads_csv" rows="6" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 font-mono text-xs" placeholder="Arena 7 Box Cricket, 9876543210, Kalyan West 2 courts&#10;KickOff Football Turf, 9123456789, Navi Mumbai" required></textarea>
                            <x-input-error :messages="$errors->get('campaign_leads_csv')" class="mt-1" />
                        </div>

                        <button type="submit" class="w-full py-3 px-4 rounded-2xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-semibold shadow-sm transition">
                            Queue Outbound Marketing Campaign
                        </button>
                    </form>
                </div>

                <div class="xl:col-span-7 p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">Outbound Marketing Call Outcomes</h2>
                    <div tabindex="0" role="region" aria-label="Marketing calls" class="table-region">
                        <table class="w-full text-left border-collapse text-sm">
                            <thead>
                                <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase text-slate-500">
                                    <th class="py-3 pr-4">Lead / Turf</th>
                                    <th class="py-3 px-3">Outcome</th>
                                    <th class="py-3 px-3">AI Qualification Notes</th>
                                    <th class="py-3 pl-3 text-right">Follow-Up</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                @forelse ($marketingCalls as $call)
                                    @php $ex = $call->extracted_data ?? []; @endphp
                                    <tr>
                                        <th scope="row" class="py-3.5 pr-4 font-semibold whitespace-nowrap">
                                            <div>{{ $ex['turf_name'] ?? $call->contact_name ?: 'Turf Lead' }}</div>
                                            <div class="text-xs font-mono font-normal text-slate-500">{{ $call->phone_number }} • {{ $call->language }}</div>
                                        </th>
                                        <td class="py-3.5 px-3 whitespace-nowrap text-xs">
                                            <span class="px-2.5 py-1 rounded-full font-bold capitalize {{ $call->outcome === 'interested' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : ($call->outcome === 'callback_requested' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300') }}">
                                                {{ str_replace('_', ' ', $call->status === 'queued' ? 'queued' : $call->outcome) }}
                                            </span>
                                        </td>
                                        <td class="py-3.5 px-3 text-xs text-slate-600 dark:text-slate-300 max-w-xs">
                                            {{ $call->summary ?: implode(' • ', array_filter([$ex['city'] ?? null, isset($ex['court_count']) ? $ex['court_count'].' courts' : null, $ex['current_booking_method'] ?? null, $ex['callback_time'] ?? null])) ?: 'Queued for dialing...' }}
                                        </td>
                                        <td class="py-3.5 pl-3 text-right whitespace-nowrap">
                                            <button wire:click="triggerWhatsAppInvite({{ $call->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 text-xs font-semibold">
                                                {{ $call->whatsapp_invite_sent ? '✓ WA Sent' : 'Send WA Trial' }}
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="py-10 text-center text-xs text-slate-500">No marketing campaign calls yet. Paste turf numbers on the left to launch!</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        <!-- TAB 3: INBOUND RESOLUTION DESK -->
        @if ($activeTab === 'resolution')
            <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-200 dark:border-slate-800">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900 dark:text-white">Inbound Resolution Helpline (+91 80803 24209)</h2>
                        <p class="text-xs text-slate-500 mt-0.5">Incoming calls automatically connect to <strong>Kavya — Inbound Resolution Desk</strong> with live <code>turf.infoleena.com</code> session lookup and Auto-Detect across all 25 Indian languages.</p>
                    </div>
                    <a href="{{ route('studio') }}" wire:navigate class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold">
                        Simulate Inbound Call in Browser Mic
                    </a>
                </div>

                <div tabindex="0" role="region" aria-label="Inbound resolution tickets" class="table-region">
                    <table class="w-full text-left border-collapse text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase text-slate-500">
                                <th class="py-3 pr-4">Caller</th>
                                <th class="py-3 px-3">Type & Category</th>
                                <th class="py-3 px-3">AI Resolution Summary</th>
                                <th class="py-3 pl-3 text-right">Escalation Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @forelse ($resolutionCalls as $call)
                                @php $ex = $call->extracted_data ?? []; @endphp
                                <tr>
                                    <th scope="row" class="py-3.5 pr-4 font-semibold whitespace-nowrap">
                                        <div>{{ $call->contact_name ?: 'Caller' }}</div>
                                        <div class="text-xs font-mono font-normal text-slate-500">{{ $call->phone_number }} • {{ $call->created_at?->format('d M h:i A') }}</div>
                                    </th>
                                    <td class="py-3.5 px-3 text-xs whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 font-semibold uppercase">{{ $ex['caller_type'] ?? 'Caller' }}</span>
                                        <div class="text-slate-500 mt-1 capitalize">{{ str_replace('_', ' ', $ex['issue_category'] ?? 'general_inquiry') }} {{ !empty($ex['booking_reference']) ? '(#'.$ex['booking_reference'].')' : '' }}</div>
                                    </td>
                                    <td class="py-3.5 px-3 text-xs text-slate-600 dark:text-slate-300 max-w-md">
                                        {{ $ex['resolution_provided'] ?? $call->summary ?: 'Call in progress...' }}
                                    </td>
                                    <td class="py-3.5 pl-3 text-right whitespace-nowrap">
                                        @if ($call->escalation_required && ! $call->escalation_resolved)
                                            <button wire:click="markEscalationResolved({{ $call->id }})" type="button" class="px-3 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold">
                                                ⚠ Needs Admin — Mark Done
                                            </button>
                                        @elseif ($call->escalation_required && $call->escalation_resolved)
                                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">Escalation Resolved ✓</span>
                                        @else
                                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">Resolved by AI ✓</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-10 text-center text-xs text-slate-500">No inbound support calls yet. Dial <strong>+91 80803 24209</strong> from any phone to test live Inbound Resolution!</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
</div>
