<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Image Database</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />

    <!-- Theme first, so the page never flashes the wrong colours -->
    @include('partials.theme-script')

    <!-- Styles -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="font-sans antialiased">
    <div class="flex flex-col min-h-screen bg-page text-ink-muted">

        <livewire:layout.navbar />

        <!-- Page Heading -->
        @if (isset($header))
            <header class="shadow bg-bar-deep">
                <div class="px-4 py-2 mx-auto md:py-4 max-w-fit sm:px-6 lg:px-8">
                    {{ $header }}
                </div>
            </header>
        @endif

        <main class="flex flex-col flex-grow">
            {{ $slot }}
        </main>

        <footer
            class="z-10 w-full text-center border-t text-ink-muted bg-bar-deep border-line">
            Image Manager v0.0.1
        </footer>
    </div>

    <div x-data class="fixed top-0 left-0 w-full h-full origin-center bg-black/40 {{ $attributes->get('class') }}" x-show="$store.modalManagement.currentLevel > -1"></div>
    {{-- Messages from the server or the page (see resources/js/Images/Toast.js). Inline position: the old simple-modal
         teleports into the first `body div.fixed`, so no other overlay may use the class `fixed`. --}}
    <div x-data="toastArea" x-on:toast.window="add($event.detail)" class="inset-x-0 flex flex-col items-center gap-2 px-3 pointer-events-none bottom-6" style="position: fixed; z-index: 60" data-testid="toast-area">
        <template x-for="toast in toasts" :key="toast.id">
            <div role="status" aria-live="polite" x-on:click="dismiss(toast.id)" data-testid="toast" x-bind:data-kind="toast.kind"
                 class="max-w-md px-4 py-2 text-sm border rounded shadow-lg pointer-events-auto cursor-pointer bg-panel text-ink border-line-strong"
                 x-bind:class="toast.kind === 'error' ? '!border-red-700 border-l-4' : (toast.kind === 'success' ? '!border-green-700 border-l-4' : '')" x-text="toast.message"></div>
        </template>
    </div>
    @livewire('wire-elements-modal')
    @livewireScriptConfig
</body>
</html>
