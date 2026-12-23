<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Calling Agent') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            body { font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; }
            dialog:modal { overscroll-behavior: contain; }
            dialog::backdrop {
                background: rgba(15, 23, 42, 0.55);
                backdrop-filter: blur(3px);
                overflow: hidden;
                overscroll-behavior: contain;
            }
            .table-region {
                overflow-x: auto;
                max-inline-size: 100%;
                container-type: inline-size;
            }
        </style>
    </head>
    <body class="h-full antialiased bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100">
        <div class="min-h-screen">
            <livewire:layout.navigation />

            <div class="lg:ps-64 flex flex-col min-h-screen">
                @if (isset($header))
                    <header class="sticky top-0 z-20 bg-white/85 dark:bg-slate-900/85 backdrop-blur-md border-b border-slate-200/80 dark:border-slate-800">
                        <div class="w-full py-4 px-4 sm:px-6 lg:px-8">
                            {{ $header }}
                        </div>
                    </header>
                @endif

                <main class="flex-1 w-full">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
