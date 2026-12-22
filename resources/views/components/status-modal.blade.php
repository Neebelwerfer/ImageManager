<div x-data="{ showModal: true }">
    <div x-show="showModal" class="fixed inset-0 z-40 flex items-center justify-center bg-black bg-opacity-50">
        <!-- Modal Content -->
        <div class="w-1/2 max-w-3xl p-8 rounded-lg shadow-lg bg-panel text-ink" x-on:click.away="showModal = false">
            <h2 class="mb-4 text-2xl font-bold border-b">{{ $header }}</h2>

            <div class="my-2 mb-6 space-y-2 overflow-auto">
                {{ $slot }}
            </div>

            @isset($buttons)
                {{ $buttons }}
            @else
                <!-- Close Button -->
                <button x-on:click="showModal = false" class="px-4 py-2 rounded-md text-on-accent bg-danger">
                    Close
                </button>
            @endisset

        </div>
    </div>
</div>
