@props(['route' => '#'])

<a href="{{ $route }}"
    class="block p-6 border rounded-lg shadow bg-panel border-line hover:bg-control-hover">
    <h5 class="mb-2 text-2xl font-bold tracking-tight text-ink">{{ $slot }}</h5>
</a>
