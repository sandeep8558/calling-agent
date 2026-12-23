<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Calling Agent') }} — AI 4G Voice Calling Platform</title>
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>body { font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }</style>
    </head>
    <body class="min-h-screen bg-slate-950 text-white antialiased selection:bg-indigo-500">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
            <header class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-10 w-10 rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 flex items-center justify-center shadow-lg shadow-indigo-950">
                        <svg class="w-5 h-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
                        </svg>
                    </span>
                    <span class="font-bold text-lg tracking-tight">Calling Agent</span>
                </div>
                <div class="flex items-center gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold transition">Open Command Center</a>
                    @else
                        <a href="{{ route('login') }}" class="px-4 py-2 rounded-xl text-sm font-semibold text-slate-300 hover:text-white">Sign In</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-sm font-semibold transition">Get Started</a>
                        @endif
                    @endauth
                </div>
            </header>

            <main class="py-20 sm:py-28 text-center">
                <span class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-indigo-500/10 border border-indigo-400/25 text-indigo-300 text-xs font-semibold mb-6">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    Quectel EC200U-CN 4G VoLTE + Gemini Multimodal Voice AI
                </span>
                <h1 class="text-4xl sm:text-6xl font-extrabold tracking-tight max-w-3xl mx-auto leading-tight">
                    Autonomous AI Voice Agents over Real 4G SIM Calls
                </h1>
                <p class="mt-6 text-base sm:text-lg text-slate-400 max-w-2xl mx-auto">
                    Dial outbound campaigns, auto-answer inbound customer calls in English, Hindi, and Hinglish, test voice prompts live in your browser microphone, and review full recordings & transcripts.
                </p>
                <div class="mt-10 flex flex-wrap items-center justify-center gap-4">
                    @auth
                        <a href="{{ route('dashboard') }}" class="px-7 py-3.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 font-semibold text-sm shadow-lg shadow-indigo-950/60 transition">
                            Go to Dashboard
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="px-7 py-3.5 rounded-2xl bg-indigo-600 hover:bg-indigo-500 font-semibold text-sm shadow-lg shadow-indigo-950/60 transition">
                            Sign In to Dashboard
                        </a>
                    @endauth
                </div>
            </main>
        </div>
    </body>
</html>
