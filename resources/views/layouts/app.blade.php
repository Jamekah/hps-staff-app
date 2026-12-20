<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=source-sans-3:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div class="min-h-screen bg-paper flex flex-col safe-bottom">
            <livewire:layout.navigation />

            {{-- Dismissible enable-push banner: only shown while permission is undecided --}}
            <div x-data="{ state: window.hpsPushState ? window.hpsPushState() : 'unsupported' }"
                x-show="state === 'default'" x-cloak
                class="bg-ink text-ink-100 text-sm">
                <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex items-center justify-between gap-3">
                    <p class="font-medium">Get notified about events, gym sessions and announcements.</p>
                    <div class="flex items-center gap-2 shrink-0">
                        <button @click="window.hpsEnablePush().then(ok => state = ok ? 'granted' : window.hpsPushState())"
                            class="bg-accent px-3 py-1.5 text-[11px] font-semibold uppercase tracking-label text-white transition hover:bg-accent-600">
                            Enable
                        </button>
                        <button @click="window.hpsDismissPush(); state = 'dismissed'"
                            class="p-1 text-ink-400 transition hover:text-white" aria-label="Dismiss">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Page Heading -->
            @if (isset($header))
                <header class="border-b border-ink-300 bg-white">
                    <div class="max-w-7xl mx-auto py-5 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <!-- Page Content -->
            <main class="flex-1">
                {{ $slot }}
            </main>

            <x-support-footer />
        </div>
        <x-form-errors-popup />
    </body>
</html>
