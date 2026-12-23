<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Contacts & Google Address Book</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Sync multiple Google Contacts accounts, manage your central phonebook, and promote contacts to Leads or CRM Clients.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button wire:click="$toggle('showBulkImport')" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    CSV / Google Export Import
                </button>
                <button wire:click="openCreate" type="button" class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold shadow-sm">
                    + Add Contact
                </button>
            </div>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('msg'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('msg') }}
            </div>
        @endif
        @if (session('err'))
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium">
                {{ session('err') }}
            </div>
        @endif

        <!-- Multi-Account Google Contacts Sync Hub -->
        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div class="flex items-start gap-3.5">
                    <span class="h-11 w-11 rounded-2xl bg-blue-50 dark:bg-blue-950/60 border border-blue-200/70 dark:border-blue-800/60 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 font-extrabold text-lg">
                        G
                    </span>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-bold text-slate-900 dark:text-white">Connected Google Contacts Accounts</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300">
                                {{ $googleAccounts->count() }} {{ Str::plural('Account', $googleAccounts->count()) }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Link multiple personal & work Gmail / Google Workspace accounts. Google prompts account selection each time so every account syncs independently.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    @if ($googleConfigured)
                        <div class="flex items-center gap-2">
                            <input
                                wire:model="newAccountLabel"
                                type="text"
                                placeholder="Label (e.g. Personal / Work)"
                                class="w-44 rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs py-2"
                            />
                            <a
                                href="{{ route('google-contacts.connect') }}"
                                x-on:click="if ($wire.newAccountLabel) { $el.href = '{{ route('google-contacts.connect') }}?label=' + encodeURIComponent($wire.newAccountLabel); }"
                                class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 dark:hover:bg-indigo-500 text-white text-xs font-bold shadow-sm transition"
                            >
                                <span>+ Connect Google Account</span>
                            </a>
                        </div>

                        @if ($googleAccounts->count() > 1)
                            <button wire:click="syncAllGoogleAccounts" wire:loading.attr="disabled" type="button" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                <span wire:loading.remove wire:target="syncAllGoogleAccounts">Sync All ({{ $googleAccounts->count() }})</span>
                                <span wire:loading wire:target="syncAllGoogleAccounts">Syncing...</span>
                            </button>
                        @endif
                    @endif

                    <button wire:click="$toggle('showGoogleConfig')" type="button" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">
                        {{ $googleConfigured ? 'OAuth Settings' : 'Setup Google OAuth' }}
                    </button>
                </div>
            </div>

            @if ($showGoogleConfig || ! $googleConfigured)
                <div class="p-5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 dark:text-white">Google Cloud OAuth 2.0 Credentials (People API)</h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Enable <strong>Google People API</strong> in Google Cloud Console and add this Authorized Redirect URI:
                                <code class="ms-1 px-2 py-0.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-mono text-[11px] text-indigo-600 dark:text-indigo-400 select-all">{{ route('google-contacts.callback') }}</code>
                            </p>
                        </div>
                    </div>

                    <form wire:submit="saveGoogleOAuthConfig" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                        <div class="md:col-span-5">
                            <x-input-label for="g_cid" value="Google Client ID" />
                            <x-text-input wire:model="google_client_id" id="g_cid" type="text" class="mt-1 block w-full font-mono text-xs" placeholder="xxxx.apps.googleusercontent.com" required />
                        </div>
                        <div class="md:col-span-5">
                            <x-input-label for="g_sec" value="Google Client Secret" />
                            <x-text-input wire:model="google_client_secret" id="g_sec" type="password" class="mt-1 block w-full font-mono text-xs" placeholder="GOCSPX-..." required />
                        </div>
                        <div class="md:col-span-2">
                            <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold">
                                Save OAuth Keys
                            </button>
                        </div>
                    </form>
                </div>
            @endif

            @if ($googleAccounts->isNotEmpty())
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 pt-1">
                    @foreach ($googleAccounts as $gAcc)
                        <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200/80 dark:border-slate-800 flex flex-col justify-between gap-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if ($gAcc->avatar)
                                        <img src="{{ $gAcc->avatar }}" alt="" class="h-10 w-10 rounded-xl object-cover shrink-0" />
                                    @else
                                        <div class="h-10 w-10 rounded-xl bg-indigo-600 text-white font-bold text-sm flex items-center justify-center shrink-0">
                                            {{ strtoupper(substr($gAcc->email, 0, 1)) }}
                                        </div>
                                    @endif
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-sm font-bold text-slate-900 dark:text-white truncate">{{ $gAcc->name ?: $gAcc->email }}</span>
                                            @if ($gAcc->account_label)
                                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">{{ $gAcc->account_label }}</span>
                                            @endif
                                        </div>
                                        <div class="text-xs font-mono text-slate-500 truncate">{{ $gAcc->email }}</div>
                                    </div>
                                </div>

                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 shrink-0">
                                    {{ $gAcc->contacts_count }}
                                </span>
                            </div>

                            @if ($gAcc->last_sync_error)
                                <div class="text-[11px] text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/40 px-2.5 py-1.5 rounded-lg line-clamp-2">
                                    {{ $gAcc->last_sync_error }}
                                </div>
                            @endif

                            <div class="flex items-center justify-between pt-2 border-t border-slate-200/70 dark:border-slate-800 text-xs">
                                <span class="text-[11px] text-slate-500">
                                    {{ $gAcc->last_synced_at ? 'Synced '.$gAcc->last_synced_at->diffForHumans() : 'Not synced yet' }}
                                </span>
                                <div class="flex items-center gap-2.5 font-semibold">
                                    <button wire:click="$set('accountFilter', '{{ $gAcc->id }}')" type="button" class="text-slate-600 dark:text-slate-300 hover:underline">Filter</button>
                                    <button wire:click="syncGoogleAccount({{ $gAcc->id }})" type="button" class="text-indigo-600 dark:text-indigo-400 hover:underline">Sync</button>
                                    <button wire:click="syncGoogleAccount({{ $gAcc->id }}, true)" type="button" class="text-emerald-600 dark:text-emerald-400 hover:underline">Full Sync</button>
                                    <button wire:click="disconnectGoogleAccount({{ $gAcc->id }})" wire:confirm="Disconnect {{ $gAcc->email }}? Synced contacts will remain in your CRM." type="button" class="text-rose-500 hover:underline">Remove</button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($showBulkImport)
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <h2 class="text-base font-bold">Upload Google Contacts Export (<code>contacts.csv</code>)</h2>
                    <p class="text-xs text-slate-500">Exported a CSV from <a href="https://contacts.google.com" target="_blank" rel="noopener" class="text-indigo-600 underline">contacts.google.com</a>? Upload it directly here.</p>
                    <form wire:submit="importGoogleCsvFile" class="space-y-3">
                        <input type="file" wire:model="googleCsvFile" accept=".csv,.txt" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100" required />
                        <x-input-error :messages="$errors->get('googleCsvFile')" class="mt-1" />
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold">Import Google CSV File</button>
                        </div>
                    </form>
                </div>

                <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                    <h2 class="text-base font-bold">Quick Line Paste (<code>Name, Phone, Context Notes</code>)</h2>
                    <textarea wire:model="bulkCsv" rows="3" class="block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs font-mono" placeholder="Rahul Sharma, 9876543210, Interested in weekend cricket turf booking&#10;Priya Nair, 9123456780, Callback requested at 6 PM"></textarea>
                    <div class="flex justify-end gap-2">
                        <button wire:click="$set('showBulkImport', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">Close</button>
                        <button wire:click="importBulk" type="button" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold">Import Pasted Lines</button>
                    </div>
                </div>
            </div>
        @endif

        @if ($showForm)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-md space-y-4">
                <h2 class="text-lg font-bold">{{ $editingId ? 'Edit Contact' : 'New Contact' }}</h2>
                <form wire:submit="save" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="c_name" value="Full Name" />
                            <x-text-input wire:model="name" id="c_name" type="text" class="mt-1.5 block w-full" required />
                        </div>
                        <div>
                            <x-input-label for="c_phone" value="Phone Number" />
                            <x-text-input wire:model="phone" id="c_phone" type="tel" class="mt-1.5 block w-full font-mono" required />
                        </div>
                        <div>
                            <x-input-label for="c_company" value="Company / Group" />
                            <x-text-input wire:model="company" id="c_company" type="text" class="mt-1.5 block w-full" />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label for="c_email" value="Email" />
                            <x-text-input wire:model="email" id="c_email" type="email" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="c_lang" value="Preferred Indian Language" />
                            <select wire:model="preferred_language" id="c_lang" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="">— Agent Default / Auto —</option>
                                @foreach ($languageOptions as $langKey => $langLabel)
                                    <option value="{{ $langKey }}">{{ $langLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label for="c_tags" value="Labels / Groups" />
                            <x-text-input wire:model="tags" id="c_tags" type="text" class="mt-1.5 block w-full" placeholder="Family, Friends, Business" />
                        </div>
                    </div>
                    <div>
                        <x-input-label for="c_notes" value="AI Context Notes (Injected into Gemini prompt during calls)" />
                        <textarea wire:model="context_notes" id="c_notes" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm"></textarea>
                    </div>
                    <div class="flex justify-end gap-3">
                        <button wire:click="$set('showForm', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm">Cancel</button>
                        <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-white text-sm font-semibold">Save Contact</button>
                    </div>
                </form>
            </div>
        @endif

        <div class="p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-col sm:flex-row gap-2.5 flex-1">
                    <x-text-input wire:model.live.debounce.250ms="search" type="search" class="w-full sm:w-80" placeholder="Search name, mobile, tag, or company..." />
                    <select wire:model.live="accountFilter" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                        <option value="">All Accounts & Sources ({{ $contacts->count() }})</option>
                        <option value="manual">Manual / Local Contacts Only</option>
                        @foreach ($googleAccounts as $gAcc)
                            <option value="{{ $gAcc->id }}">Google: {{ $gAcc->displayLabel() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-center gap-2 text-xs">
                    <span class="text-slate-500">Call using Agent:</span>
                    <select wire:model="selectedAgentId" class="rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs">
                        @foreach ($agents as $ag)
                            <option value="{{ $ag->id }}">{{ $ag->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div tabindex="0" role="region" aria-label="Contacts directory" class="table-region">
                <table class="w-full text-left border-collapse text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 dark:border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                            <th class="py-3 pr-4 font-semibold">Contact</th>
                            <th class="py-3 px-4 font-semibold">Mobile</th>
                            <th class="py-3 px-4 font-semibold">Google Account / Source</th>
                            <th class="py-3 px-4 font-semibold">Labels & Notes</th>
                            <th class="py-3 pl-4 font-semibold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($contacts as $contact)
                            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <th scope="row" class="py-3.5 pr-4 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                                    <div>{{ $contact->name }}</div>
                                    <div class="text-xs font-normal text-slate-500">{{ $contact->company ?: $contact->email }}</div>
                                </th>
                                <td class="py-3.5 px-4 font-mono text-xs whitespace-nowrap">{{ $contact->phone }}</td>
                                <td class="py-3.5 px-4 text-xs whitespace-nowrap">
                                    @if ($contact->googleAccount)
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 font-medium">
                                            <span class="font-bold">G</span>
                                            <span>{{ $contact->googleAccount->account_label ?: $contact->googleAccount->email }}</span>
                                        </span>
                                    @else
                                        <span class="text-slate-400">Phonebook</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-xs text-slate-600 dark:text-slate-400 max-w-xs truncate">{{ $contact->tags ?: ($contact->context_notes ?: '—') }}</td>
                                <td class="py-3.5 pl-4 whitespace-nowrap text-right space-x-1.5">
                                    <button wire:click="callContact({{ $contact->id }})" type="button" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                        <span>Call</span>
                                    </button>
                                    @if (! $contact->lead)
                                        <button wire:click="promoteToLead({{ $contact->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 text-xs font-semibold hover:bg-amber-100">
                                            + Lead
                                        </button>
                                    @else
                                        <a href="{{ route('leads') }}" wire:navigate class="px-2 py-1 rounded-lg bg-amber-100/70 dark:bg-amber-950 text-amber-800 dark:text-amber-300 text-[11px] font-semibold">Lead ✓</a>
                                    @endif
                                    @if (! $contact->crm_client_id)
                                        <button wire:click="promoteToClient({{ $contact->id }})" type="button" class="px-2.5 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 text-xs font-semibold hover:bg-indigo-100">
                                            + Client
                                        </button>
                                    @else
                                        <a href="{{ route('clients') }}" wire:navigate class="px-2 py-1 rounded-lg bg-indigo-100/70 dark:bg-indigo-950 text-indigo-800 dark:text-indigo-300 text-[11px] font-semibold">CRM #{{ $contact->crm_client_id }} ✓</a>
                                    @endif
                                    <button wire:click="edit({{ $contact->id }})" type="button" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-medium">Edit</button>
                                    <button wire:click="deleteContact({{ $contact->id }})" wire:confirm="Delete this contact?" type="button" class="text-xs text-rose-500 hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-xs text-slate-500">No contacts found. Connect a Google Account above or add a contact manually!</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
