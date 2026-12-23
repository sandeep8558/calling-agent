<div>
    <x-slot name="header">
        <div>
            <h1 class="font-bold text-2xl text-slate-900 dark:text-white tracking-tight">Browser Voice & Mic Studio</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-0.5">Talk to any AI Voice Agent directly from your browser microphone or keyboard—anywhere, even without SIM hardware attached.</p>
        </div>
    </x-slot>

    <div class="py-6 px-4 sm:px-6 lg:px-8">
        <div
            x-data="{
                agentId: '{{ $selectedAgentId }}',
                language: '',
                contactName: '{{ addslashes(auth()->user()->name) }}',
                callId: null,
                active: false,
                recording: false,
                thinking: false,
                statusText: 'Select an AI Voice Agent and click Start Voice Session.',
                textInput: '',
                messages: [],
                mediaRecorder: null,
                audioChunks: [],
                currentAudio: null,

                playDataUri(uri) {
                    if (!uri) return;
                    if (this.currentAudio) {
                        this.currentAudio.pause();
                    }
                    this.currentAudio = new Audio(uri);
                    this.currentAudio.play().catch(() => {});
                },

                async startSession() {
                    this.thinking = true;
                    this.messages = [];
                    this.statusText = 'Connecting to Gemini Voice Brain...';
                    try {
                        const r = await fetch('{{ route('studio.start') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                            },
                            body: JSON.stringify({ voice_agent_id: this.agentId, contact_name: this.contactName, language: this.language })
                        });
                        const data = await r.json();
                        if (!r.ok) throw new Error(data.message || 'Failed to start session');
                        this.callId = data.call_id;
                        this.active = true;
                        this.messages.push({ role: 'agent', content: data.greeting, latency_ms: 0 });
                        this.playDataUri(data.audio_data_uri);
                        this.statusText = 'Live! Click Tap to Speak (Mic) or type below.';
                    } catch (e) {
                        this.statusText = 'Error: ' + e.message;
                    } finally {
                        this.thinking = false;
                    }
                },

                async toggleMic() {
                    if (!this.active || this.thinking) return;
                    if (this.recording && this.mediaRecorder) {
                        this.mediaRecorder.stop();
                        this.recording = false;
                        return;
                    }
                    try {
                        if (this.currentAudio) this.currentAudio.pause();
                        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                        this.audioChunks = [];
                        this.mediaRecorder = new MediaRecorder(stream);
                        this.mediaRecorder.ondataavailable = (e) => {
                            if (e.data.size > 0) this.audioChunks.push(e.data);
                        };
                        this.mediaRecorder.onstop = async () => {
                            stream.getTracks().forEach(t => t.stop());
                            const mime = this.mediaRecorder.mimeType || 'audio/webm';
                            const blob = new Blob(this.audioChunks, { type: mime });
                            const reader = new FileReader();
                            reader.onloadend = () => {
                                const b64 = reader.result.split(',')[1];
                                this.sendTurn({ audio_base64: b64, mime_type: mime });
                            };
                            reader.readAsDataURL(blob);
                        };
                        this.mediaRecorder.start();
                        this.recording = true;
                        this.statusText = 'Listening... Click Stop & Send when finished speaking.';
                    } catch (e) {
                        this.statusText = 'Microphone permission error: ' + e.message;
                    }
                },

                async sendText() {
                    if (!this.active || !this.textInput.trim() || this.thinking) return;
                    const txt = this.textInput.trim();
                    this.textInput = '';
                    await this.sendTurn({ text: txt });
                },

                async sendTurn(payload) {
                    this.thinking = true;
                    this.statusText = 'Gemini is transcribing & synthesizing voice...';
                    try {
                        const r = await fetch(`/studio/session/${this.callId}/turn`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                            },
                            body: JSON.stringify(payload)
                        });
                        const data = await r.json();
                        if (!r.ok) throw new Error(data.message || 'Turn failed');
                        if (data.caller_transcript) {
                            this.messages.push({ role: 'caller', content: data.caller_transcript, latency_ms: 0 });
                        }
                        if (data.agent_reply) {
                            this.messages.push({ role: 'agent', content: data.agent_reply, latency_ms: data.latency_ms || 0 });
                            this.playDataUri(data.audio_data_uri);
                        }
                        if (data.end_call) {
                            this.active = false;
                            this.statusText = 'Call ended naturally (' + (data.outcome || 'completed') + ').';
                        } else {
                            this.statusText = 'Your turn — tap Mic or type a reply.';
                        }
                    } catch (e) {
                        this.statusText = 'AI Error: ' + e.message;
                    } finally {
                        this.thinking = false;
                    }
                },

                async stopSession() {
                    if (!this.callId) return;
                    if (this.currentAudio) this.currentAudio.pause();
                    await fetch(`/studio/session/${this.callId}/stop`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                        }
                    });
                    this.active = false;
                    this.statusText = 'Session ended and saved to Call Logs.';
                }
            }"
            class="grid grid-cols-1 xl:grid-cols-12 gap-6"
        >
            <!-- Controls Card -->
            <div class="xl:col-span-4 p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-5">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">Session Setup</h2>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400">Choose AI Voice Agent</label>
                    <select x-model="agentId" :disabled="active" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                        @foreach ($agents as $ag)
                            <option value="{{ $ag->id }}">{{ $ag->name }} ({{ $ag->voice_name }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400">Spoken Indian Language</label>
                    <select x-model="language" :disabled="active" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm">
                        <option value="">— Agent Default —</option>
                        @foreach ($languageOptions as $langKey => $langLabel)
                            <option value="{{ $langKey }}">{{ $langLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-600 dark:text-slate-400">Simulated Caller Name</label>
                    <input x-model="contactName" :disabled="active" type="text" class="mt-1.5 block w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm" />
                </div>

                <div class="pt-2 space-y-3">
                    <template x-if="!active">
                        <button @click="startSession()" :disabled="thinking" type="button" class="w-full py-3 px-5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm shadow-sm transition disabled:opacity-50">
                            <span x-text="thinking ? 'Starting...' : 'Start Browser Voice Call'"></span>
                        </button>
                    </template>

                    <template x-if="active">
                        <div class="space-y-3">
                            <button
                                @click="toggleMic()"
                                :disabled="thinking"
                                type="button"
                                :class="recording ? 'bg-rose-600 hover:bg-rose-500 animate-pulse' : 'bg-emerald-600 hover:bg-emerald-500'"
                                class="w-full py-4 px-5 rounded-2xl text-white font-bold text-sm shadow-md transition disabled:opacity-50"
                            >
                                <span x-text="recording ? '● Stop & Send Voice' : '🎤 Tap to Speak (Mic)'"></span>
                            </button>

                            <button @click="stopSession()" type="button" class="w-full py-2.5 px-4 rounded-xl border border-rose-300 dark:border-rose-800 text-rose-600 dark:text-rose-400 text-xs font-semibold">
                                Hang Up Session
                            </button>
                        </div>
                    </template>
                </div>

                <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-950 border border-slate-200 dark:border-slate-800 text-xs text-slate-600 dark:text-slate-300" x-text="statusText"></div>
            </div>

            <!-- Live Conversation Panel -->
            <div class="xl:col-span-8 p-6 sm:p-7 rounded-3xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between min-h-[460px]">
                <div class="space-y-3 overflow-y-auto max-h-96 pr-1">
                    <template x-if="messages.length === 0">
                        <div class="text-center py-20 text-sm text-slate-400">
                            Click <span class="font-semibold text-indigo-500">Start Browser Voice Call</span> to hear the AI Agent greet you with Gemini Neural TTS.
                        </div>
                    </template>

                    <template x-for="(m, idx) in messages" :key="idx">
                        <div class="flex" :class="m.role === 'agent' ? 'justify-start' : 'justify-end'">
                            <div class="max-w-[80%] px-4 py-3 rounded-2xl text-sm leading-relaxed" :class="m.role === 'agent' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-900 dark:text-slate-100'">
                                <div class="text-[10px] font-bold uppercase opacity-75 mb-1" x-text="m.role === 'agent' ? ('AI Agent' + (m.latency_ms ? ' • ' + m.latency_ms + 'ms' : '')) : 'You'"></div>
                                <div x-text="m.content"></div>
                            </div>
                        </div>
                    </template>
                </div>

                <form @submit.prevent="sendText()" class="mt-4 pt-4 border-t border-slate-200 dark:border-slate-800 flex gap-2">
                    <input x-model="textInput" :disabled="!active || thinking" type="text" placeholder="Or type a message in English / Hindi / Hinglish..." class="flex-1 rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm disabled:opacity-50" />
                    <button type="submit" :disabled="!active || thinking || !textInput.trim()" class="px-5 py-2.5 rounded-xl bg-slate-900 dark:bg-indigo-600 text-white text-xs font-semibold disabled:opacity-40">
                        Send
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
