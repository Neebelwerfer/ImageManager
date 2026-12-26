{{-- The <head> of the app layout and of the error pages (they were the same, line for line). The guest layout and home
     differ (title, fonts, no csrf meta on home) and keep their own. --}}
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
