<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Contacts & Call Leads</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Store customer context notes for personalized AI conversations and trigger one-click calls.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button wire:click="$toggle('showBulkImport')" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800">
                    Bulk CSV Paste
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

        @if ($showBulkImport)
            <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 shadow-sm space-y-4">
                <h2 class="text-base font-bold">Quick CSV Import (One contact per line: <code>Name, Phone, Context Notes</code>)</h2>
                <textarea wire:model="bulkCsv" rows="4" class="block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-xs font-mono" placeholder="Rahul Sharma, 9876543210, Interested in weekend cricket turf booking&#10;Priya Nair, 9123456780, Callback requested at 6 PM"></textarea>
                <div class="flex justify-end gap-2">
                    <button wire:click="$set('showBulkImport', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold">Cancel</button>
                    <button wire:click="importBulk" type="button" class="px-4 py-2 rounded-xl bg-indigo-600 text-white text-xs font-semibold">Import Contacts</button>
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
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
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
                            <x-input-label for="c_tags" value="Tags" />
                            <x-text-input wire:model="tags" id="c_tags" type="text" class="mt-1.5 block w-full" placeholder="VIP, Turf Booking" />
                        </div>
                        <div>
                            <x-input-label for="c_status" value="Lead Status" />
                            <select wire:model="status" id="c_status" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                                <option value="new">New</option>
                                <option value="contacted">Contacted</option>
                                <option value="interested">Interested</option>
                                <option value="converted">Converted</option>
                                <option value="do_not_call">Do Not Call</option>
                            </select>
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
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <x-text-input wire:model.live.debounce.250ms="search" type="search" class="w-full sm:w-80" placeholder="Search name, mobile, or company..." />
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
                            <th class="py-3 px-4 font-semibold">AI Briefing Notes</th>
                            <th class="py-3 px-4 font-semibold">Status</th>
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
                                <td class="py-3.5 px-4 text-xs text-slate-600 dark:text-slate-400 max-w-sm truncate">{{ $contact->context_notes ?: '—' }}</td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 capitalize">
                                        {{ str_replace('_', ' ', $contact->status) }}
                                    </span>
                                </td>
                                <td class="py-3.5 pl-4 whitespace-nowrap text-right space-x-2">
                                    <button wire:click="callContact({{ $contact->id }})" type="button" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold transition">
                                        <span>Call Now</span>
                                    </button>
                                    <button wire:click="edit({{ $contact->id }})" type="button" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-medium">Edit</button>
                                    <button wire:click="deleteContact({{ $contact->id }})" wire:confirm="Delete this contact?" type="button" class="text-xs text-rose-500 hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-8 text-center text-xs text-slate-500">No contacts found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
