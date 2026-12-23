<div>
    <x-slot name="header">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">AI Voice Agents</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Configure personas, system prompts, spoken greetings, languages, and neural TTS voices.</p>
            </div>
            <button wire:click="createNew" type="button" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold shadow-sm transition">
                <span>+ New Voice Agent</span>
            </button>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8 space-y-6">
        @if (session('saved'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium">
                {{ session('saved') }}
            </div>
        @endif

        @if ($showEditor)
            <div class="p-6 sm:p-8 rounded-3xl bg-white dark:bg-slate-900 border-2 border-indigo-500/40 shadow-lg space-y-5">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-4">
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">
                        {{ $editingId ? 'Edit AI Voice Agent' : 'Create AI Voice Agent' }}
                    </h2>
                    <button wire:click="$set('showEditor', false)" type="button" class="text-xs font-semibold text-slate-500 hover:text-slate-800 dark:hover:text-white">
                        Close ✕
                    </button>
                </div>

                <form wire:submit="save" class="space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <x-input-label for="agent_name" value="Agent Name" />
                            <x-text-input wire:model="name" id="agent_name" type="text" class="mt-1.5 block w-full" placeholder="Aarav — Turf Onboarding" required />
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label for="workflow_type" value="turf.infoleena.com Workflow" />
                            <select wire:model="workflow_type" id="workflow_type" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm">
                                <option value="onboarding">Turf Onboarding Process</option>
                                <option value="marketing">Outbound Marketing</option>
                                <option value="resolution">Inbound Resolution Desk</option>
                                <option value="general">General Custom Agent</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="role_title" value="Role / Department" />
                            <x-text-input wire:model="role_title" id="role_title" type="text" class="mt-1.5 block w-full" placeholder="Booking & Reception Desk" />
                        </div>
                        <div>
                            <x-input-label for="language" value="Opening Greeting Language (Speaks All 25 Live)" />
                            <select wire:model.live="language" id="language" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm">
                                @foreach ($languageOptions as $langKey => $langLabel)
                                    <option value="{{ $langKey }}">{{ $langLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                        <div>
                            <x-input-label for="tts_engine" value="Speech Synthesis Engine" />
                            <select wire:model="tts_engine" id="tts_engine" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm">
                                <option value="gemini_tts">Gemini Neural TTS (All 22+ Indian Languages)</option>
                                <option value="macos_say">macOS Local Indian Voices (Ultra-Fast)</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="voice_name" value="Voice Profile" />
                            <select wire:model="voice_name" id="voice_name" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm">
                                <option value="Aoede">Aoede (Warm Female Neural — Pan-India)</option>
                                <option value="Kore">Kore (Clear Female Neural — Pan-India)</option>
                                <option value="Puck">Puck (Energetic Male Neural — Pan-India)</option>
                                <option value="Charon">Charon (Calm Male Neural — Pan-India)</option>
                                <option value="Fenrir">Fenrir (Deep Male Neural — Pan-India)</option>
                                <option value="Zephyr">Zephyr (Bright Neutral Neural — Pan-India)</option>
                                <option value="Rishi">Rishi (macOS Indian English)</option>
                                <option value="Lekha">Lekha (macOS Hindi / Devanagari)</option>
                                <option value="Vani">Vani (macOS Tamil)</option>
                                <option value="Geeta">Geeta (macOS Telugu)</option>
                                <option value="Soumya">Soumya (macOS Kannada)</option>
                                <option value="Piya">Piya (macOS Bengali / Assamese)</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label for="listen_seconds" value="Caller Listen Window (sec)" />
                            <x-text-input wire:model="listen_seconds" id="listen_seconds" type="number" step="0.2" min="2.5" max="12" class="mt-1.5 block w-full" />
                        </div>
                        <div>
                            <x-input-label for="max_turns" value="Max Conversation Turns" />
                            <x-text-input wire:model="max_turns" id="max_turns" type="number" min="1" max="25" class="mt-1.5 block w-full" />
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <x-input-label for="greeting_message" value="Opening Greeting Spoken on Pickup (supports {name})" />
                            <button wire:click="applySampleGreeting" type="button" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">
                                Insert Native Greeting for {{ $language }}
                            </button>
                        </div>
                        <textarea wire:model="greeting_message" id="greeting_message" rows="2" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm" required></textarea>
                        <x-input-error :messages="$errors->get('greeting_message')" class="mt-1" />
                    </div>

                    <div>
                        <x-input-label for="system_prompt" value="AI System Instructions & Knowledge Base" />
                        <textarea wire:model="system_prompt" id="system_prompt" rows="6" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900/80 dark:text-slate-100 text-sm font-mono" required></textarea>
                        <x-input-error :messages="$errors->get('system_prompt')" class="mt-1" />
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-4 pt-2">
                        <div class="flex flex-wrap items-center gap-6">
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input wire:model="is_active" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>Agent Active</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input wire:model="is_default" type="checkbox" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span>Default Outbound Agent</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                                <input wire:model="auto_send_whatsapp_invite" type="checkbox" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                <span>Auto-Send turf.infoleena.com WhatsApp Bot Invite</span>
                            </label>
                        </div>

                        <div class="flex items-center gap-3">
                            <button wire:click="$set('showEditor', false)" type="button" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-sm font-medium">Cancel</button>
                            <button type="submit" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-semibold shadow-sm">Save Voice Agent</button>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
            @foreach ($agents as $agent)
                <div class="p-6 rounded-3xl bg-white dark:bg-slate-900 border {{ $agent->is_default ? 'border-indigo-500/60 ring-1 ring-indigo-500/20' : 'border-slate-200/80 dark:border-slate-800' }} shadow-sm flex flex-col justify-between space-y-5">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h3 class="font-bold text-base text-slate-900 dark:text-white">{{ $agent->name }}</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $agent->role_title ?: 'AI Voice Assistant' }}</p>
                            </div>
                            @if ($agent->is_default)
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">Default</span>
                            @endif
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2 text-xs">
                            <span class="px-2.5 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 font-semibold">{{ $agent->workflowBadgeLabel() }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-semibold">Speaks All 25 Indian Languages</span>
                            <span class="px-2.5 py-1 rounded-lg bg-violet-50 dark:bg-violet-950/60 text-violet-700 dark:text-violet-300 font-medium">Voice: {{ $agent->voice_name }}</span>
                            <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">{{ $agent->call_logs_count }} calls</span>
                        </div>

                        <div class="mt-4 p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-950/80 border border-slate-200/60 dark:border-slate-800 text-xs text-slate-600 dark:text-slate-300 italic line-clamp-3">
                            "{{ $agent->greeting_message }}"
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-3 border-t border-slate-100 dark:border-slate-800 text-xs font-semibold">
                        <div class="flex items-center gap-3">
                            <button wire:click="edit({{ $agent->id }})" type="button" class="text-indigo-600 dark:text-indigo-400 hover:underline">Edit Prompt</button>
                            @if (! $agent->is_default)
                                <button wire:click="makeDefault({{ $agent->id }})" type="button" class="text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">Make Default</button>
                            @endif
                        </div>
                        <div class="flex items-center gap-3">
                            <a href="{{ route('studio', ['agent' => $agent->id]) }}" wire:navigate class="text-emerald-600 dark:text-emerald-400 hover:underline">Test Mic →</a>
                            @if (! $agent->is_default)
                                <button wire:click="deleteAgent({{ $agent->id }})" wire:confirm="Delete this voice agent?" type="button" class="text-rose-500 hover:underline">Delete</button>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
