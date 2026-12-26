<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>
<body class="antialiased">
    <livewire:layout.navbar />
    <div class="relative flex justify-center min-h-screen bg-page items-top  sm:items-center sm:pt-0">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="flex items-center pt-8 sm:justify-start sm:pt-0">
                <div class="px-4 text-lg tracking-wider text-ink-muted border-r border-line">
                    @yield('code')
                </div>

                <div class="ml-4 text-lg tracking-wider text-ink-muted uppercase">
                    @yield('message')
                </div>
            </div>
        </div>
    </div>
</body>
@livewireScriptConfig
</html>
