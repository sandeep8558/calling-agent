<?php

use App\Livewire\Actions\Logout;
use App\Models\AiSetting;
use Livewire\Volt\Component;

new class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    $navSetting = AiSetting::current();
    $workerOnline = $navSetting->isWorkerOnline() && $navSetting->modem_connected;
    $navItems = [
        [
            'label' => 'Command Center',
            'route' => 'dashboard',
            'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
        ],
        [
            'label' => 'AI Task Planner',
            'route' => 'tasks',
            'icon' => 'M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        ],
        [
            'label' => 'Turf Workflows Hub',
            'route' => 'turf.workflows',
            'icon' => 'M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21',
        ],
        [
            'label' => 'AI Voice Agents',
            'route' => 'agents',
            'icon' => 'M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23-.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5',
        ],
        [
            'label' => 'Contacts',
            'route' => 'contacts',
            'icon' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z',
        ],
        [
            'label' => 'Leads',
            'route' => 'leads',
            'icon' => 'M3 4.5h18m-16.5 5.25h15m-12 5.25h9m-6 5.25h3',
        ],
        [
            'label' => 'CRM Clients',
            'route' => 'clients',
            'icon' => 'M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 00.75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 00-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0112 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 01-.673-.38m0 0A2.18 2.18 0 013 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 013.413-.387m7.5 0V5.25A2.25 2.25 0 0013.5 3h-3a2.25 2.25 0 00-2.25 2.25v.894m7.5 0a48.667 48.667 0 00-7.5 0M12 12.75h.008v.008H12v-.008z',
        ],
        [
            'label' => 'Call Logs & Audio',
            'route' => 'calls',
            'icon' => 'M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z',
        ],
        [
            'label' => 'Browser Mic Studio',
            'route' => 'studio',
            'icon' => 'M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z',
        ],
        [
            'label' => 'Modem & AI Settings',
            'route' => 'settings',
            'icon' => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z',
        ],
    ];
@endphp

<div>
    <!-- Mobile Top Header Navbar -->
    <div class="lg:hidden sticky top-0 z-30 flex items-center justify-between px-4 h-16 bg-slate-900 text-white border-b border-slate-800">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2.5">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z" />
                </svg>
            </span>
            <span class="font-bold tracking-tight text-base">Calling Agent</span>
        </a>

        <button
            type="button"
            aria-label="Open navigation menu"
            aria-controls="mobile-nav-drawer"
            onclick="document.getElementById('mobile-nav-drawer').showModal()"
            class="inline-flex items-center justify-center p-2 rounded-xl text-slate-300 hover:text-white hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-indigo-500"
        >
            <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
            </svg>
        </button>
    </div>

    <!-- Mobile Off-Canvas Native Dialog Drawer -->
    <dialog
        id="mobile-nav-drawer"
        aria-label="Navigation drawer"
        onclick="if (event.target === this) this.close()"
        class="lg:hidden m-0 p-0 h-dvh max-h-none w-72 max-w-[82vw] bg-slate-900 text-slate-100 border-r border-slate-800 shadow-2xl"
    >
        <div class="flex flex-col h-full justify-between p-4">
            <div>
                <div class="flex items-center justify-between pb-4 mb-4 border-b border-slate-800">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-600 text-white">
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
                            </svg>
                        </span>
                        <div>
                            <div class="font-bold text-sm text-white">Calling Agent</div>
                            <div class="text-[11px] text-slate-400">4G VoLTE Voice AI</div>
                        </div>
                    </div>
                    <button
                        type="button"
                        autofocus
                        aria-label="Close navigation menu"
                        onclick="document.getElementById('mobile-nav-drawer').close()"
                        class="p-2 rounded-xl text-slate-400 hover:text-white hover:bg-slate-800"
                    >
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <nav class="space-y-1.5">
                    @foreach ($navItems as $item)
                        @php $active = request()->routeIs($item['route']); @endphp
                        <a
                            href="{{ route($item['route']) }}"
                            wire:navigate
                            onclick="document.getElementById('mobile-nav-drawer').close()"
                            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition {{ $active ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white' }}"
                        >
                            <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            <div class="pt-4 border-t border-slate-800 space-y-2">
                <div class="flex items-center gap-3 px-2 py-1.5">
                    <div class="h-10 w-10 rounded-xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-300 font-bold text-sm flex items-center justify-center shrink-0">
                        {{ auth()->user()->initials() }}
                    </div>
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-white truncate">{{ auth()->user()->name }}</div>
                        <div class="text-xs text-slate-400 truncate">{{ auth()->user()->mobile ?: auth()->user()->email }}</div>
                    </div>
                </div>
                <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-2.5 w-full px-3 py-2 rounded-xl text-xs font-medium text-slate-300 hover:bg-slate-800 hover:text-white">
                    <span>Profile Settings</span>
                </a>
                <button wire:click="logout" type="button" class="flex items-center gap-2.5 w-full px-3 py-2 rounded-xl text-xs font-medium text-rose-400 hover:bg-rose-950/50 hover:text-rose-300 text-left">
                    <span>Log Out</span>
                </button>
            </div>
        </div>
    </dialog>

    <!-- Desktop Fixed Left Sidebar -->
    <aside class="hidden lg:fixed lg:inset-y-0 lg:z-30 lg:flex lg:w-64 lg:flex-col bg-slate-900 text-slate-100 border-r border-slate-800">
        <div class="flex flex-col flex-1 min-h-0 justify-between p-4">
            <div>
                <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-3 px-2 py-2 mb-5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-950/50">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 006-6v-1.5m-6 7.5a6 6 0 01-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 01-3-3V4.5a3 3 0 116 0v8.25a3 3 0 01-3 3z" />
                        </svg>
                    </span>
                    <div>
                        <div class="font-bold text-base tracking-tight text-white leading-tight">Calling Agent</div>
                        <div class="text-xs text-slate-400">AI 4G Voice Platform</div>
                    </div>
                </a>

                <!-- Live Hardware & Network Status Pill -->
                <div class="mb-5 px-3.5 py-3 rounded-2xl bg-slate-800/75 border border-slate-700/70 space-y-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] uppercase tracking-wider font-semibold text-slate-400">Network</span>
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold {{ $workerOnline ? 'text-emerald-400' : 'text-amber-400' }}">
                            <span class="h-2 w-2 rounded-full {{ $workerOnline ? 'bg-emerald-400 animate-pulse' : 'bg-amber-400' }}"></span>
                            {{ $workerOnline ? ($navSetting->modem_carrier ?: 'Online') : 'Standby' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between text-xs text-slate-300">
                        <span class="font-mono truncate">{{ $navSetting->formattedSimNumber() }}</span>
                        <span class="text-[11px] text-indigo-300 font-semibold">{{ $navSetting->modem_band ?: '4G VoLTE' }}</span>
                    </div>
                </div>

                <!-- Navigation Menu -->
                <nav class="space-y-1.5">
                    @foreach ($navItems as $item)
                        @php $active = request()->routeIs($item['route']); @endphp
                        <a
                            href="{{ route($item['route']) }}"
                            wire:navigate
                            class="flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition {{ $active ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-950/60' : 'text-slate-300 hover:bg-slate-800/80 hover:text-white' }}"
                        >
                            <svg class="w-5 h-5 shrink-0 {{ $active ? 'text-white' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </div>

            <!-- Bottom User Card -->
            <div class="pt-4 border-t border-slate-800">
                <div class="p-3 rounded-2xl bg-slate-800/60 border border-slate-700/60 space-y-3">
                    <div class="flex items-center gap-3">
                        <div class="h-10 w-10 rounded-xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-300 font-bold text-sm flex items-center justify-center shrink-0">
                            {{ auth()->user()->initials() }}
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold text-white truncate" x-data="{{ json_encode(['name' => auth()->user()->name]) }}" x-text="name" x-on:profile-updated.window="name = $event.detail.name"></div>
                            <div class="text-xs text-slate-400 truncate">{{ auth()->user()->mobile ?: auth()->user()->email }}</div>
                        </div>
                    </div>

                    <div class="space-y-1 pt-1 border-t border-slate-700/60">
                        <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-2.5 w-full px-2.5 py-1.5 rounded-xl text-xs font-medium text-slate-300 hover:bg-slate-700/70 hover:text-white transition">
                            <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                            </svg>
                            <span>Profile Settings</span>
                        </a>

                        <button wire:click="logout" type="button" class="flex items-center gap-2.5 w-full px-2.5 py-1.5 rounded-xl text-xs font-medium text-rose-400 hover:bg-rose-950/50 hover:text-rose-300 transition text-left">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                            </svg>
                            <span>Log Out</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </aside>
</div>
