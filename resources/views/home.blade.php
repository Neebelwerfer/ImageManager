<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Laravel</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />


    <!-- Styles -->
    @include('partials.theme-script')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="font-sans antialiased">
    <div class="flex flex-col justify-between min-h-screen bg-page text-ink">

        <livewire:layout.navbar />

        <main class="mt-2">

            <div class="container mx-auto text-center">
                @auth
                    <h1 class="text-3xl font-bold">Welcome, {{ Auth::user()->name }}!</h1>

                    <div class="grid gap-3 px-4 mt-4 sm:grid-cols-3">
                        <a href="{{ route('collection.album') }}" class="block p-6 bg-panel border border-line rounded-lg shadow hover:bg-control-hover ">
                            <h5 class="mb-2 text-2xl font-bold tracking-tight text-ink ">Collection</h5>
                        </a>

                        <a href="{{ route('manage') }}" class="block p-6 bg-panel border border-line rounded-lg shadow hover:bg-control-hover ">
                            <h5 class="mb-2 text-2xl font-bold tracking-tight text-ink ">Manage</h5>
                        </a>

                        <a href="{{ route('upload') }}" class="block p-6 bg-panel border border-line rounded-lg shadow hover:bg-control-hover ">
                            <h5 class="mb-2 text-2xl font-bold tracking-tight text-ink ">Upload Image</h5>
                        </a>
                    </div>
                @else
                    <h1 class="text-3xl font-bold"><a class="text-link" href="{{ route('login') }}">Login</a> to manage images</h1>
                @endauth
            </div>

        </main>
        <footer
            class="w-full mt-4 text-center border-t text-ink-muted bg-bar-deep border-line-strong">
            Laravel v{{ Illuminate\Foundation\Application::VERSION }} (PHP v{{ PHP_VERSION }})
        </footer>
    </div>

    @livewire('wire-elements-modal')
    @livewireScriptConfig
</body>

</html>
