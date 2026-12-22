<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Image Database') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @include('partials.theme-script')
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-ink">
        <div class="flex flex-col w-full min-h-screen bg-page text-ink-muted">
            <livewire:layout.navbar />

            <div class="flex justify-center w-full">
                <a href="/" wire:navigate>
                    <x-application-logo class="w-20 h-20 fill-current text-ink-muted" />
                </a>
            </div>

            <div class="flex justify-center">
                <div class="w-full px-6 py-4 mt-6 overflow-hidden shadow-md bg-panel sm:max-w-md sm:rounded-lg">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </body>
    @livewireScriptConfig
</html>
