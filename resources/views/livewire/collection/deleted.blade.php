<div class="flex justify-center w-full h-full" x-data="{ selected: $wire.entangle('selected'), pageIds: @js($this->images->pluck('uuid')->all()),
        toggle(id) { this.selected = this.selected.includes(id) ? this.selected.filter((s) => s !== id) : [...this.selected, id]; },
        allSelected() { return this.pageIds.length > 0 && this.pageIds.every((id) => this.selected.includes(id)); },
        toggleAll() { this.selected = this.allSelected() ? [] : [...this.pageIds]; } }">
    <x-grid class="w-full md:w-10/12">
        <x-slot name="header">
            <div class="mx-3">
                <div class="flex items-center justify-between">
                    <h1 class="text-xl font-semibold">Recently deleted</h1>
                    <a href="{{ route('collection') }}" wire:navigate class="inline-flex items-center p-1 border rounded min-h-11 md:min-h-0 hover:bg-control-hover ">Back to Images</a>
                </div>
                <p class="my-2">Deleted images are removed for good after {{ \App\Models\Image::SOFT_DELETE_GRACE_DAYS }} day. Until then you can restore them.</p>

                @if ($notice !== '')
                    <div class="flex items-start justify-between gap-3 p-2 my-2 bg-control border rounded" data-testid="deleted-notice">
                        <span>{{ $notice }}</span>
                        <button type="button" class="px-2 border rounded hover:bg-control-hover" wire:click="dismissNotice" aria-label="Dismiss">Dismiss</button>
                    </div>
                @endif

                @if ($this->images->isNotEmpty())
                    <div class="flex flex-row items-center gap-2">
                        <x-button class="h-fit" type="button" x-on:click="toggleAll()" data-testid="deleted-select-all"><span x-text="allSelected() ? 'Deselect all' : 'Select all'"></span></x-button>
                        <x-button class="h-fit" type="button" x-bind:disabled="selected.length === 0" wire:click="restore" data-testid="deleted-restore">Restore</x-button>
                        <button type="button" class="p-1 mt-4 text-white bg-red-700 border rounded border-line-strong hover:bg-red-400 disabled:opacity-50" x-bind:disabled="selected.length === 0"
                            wire:confirm="Delete the selected images for good? This cannot be undone." wire:click="deleteNow" data-testid="deleted-delete-now">Delete now</button>
                        <span class="mt-4 text-sm" x-text="selected.length + ' selected'"></span>
                    </div>
                @endif
            </div>
        </x-slot>

        @forelse ($this->images as $image)
            <button type="button" wire:key="deleted-{{ $image->uuid }}" data-testid="deleted-card"
                class="relative transition ease-in-out shadow-md delay-75 shadow-black border-white/20"
                style="width: 256px; height: 300px" x-on:click="toggle('{{ $image->uuid }}')"
                :class="selected.includes('{{ $image->uuid }}') ? 'bg-blue-800 border' : 'bg-black text-white border'">
                <img class="object-scale-down px-1 mt-1" style="width: 255px; height: 250px;" src="{{ route('deleted.thumbnail', $image->uuid) }}" alt="">
                <div class="px-1 text-sm text-left">
                    <div>Deleted {{ $image->deleted_at->diffForHumans() }}</div>
                    <div data-testid="deleted-time-left">{{ \App\Livewire\Collection\Deleted::timeLeftText($image) }}</div>
                </div>
            </button>
        @empty
            <div class="col-span-full p-4" data-testid="deleted-empty" style="grid-column: 1 / -1">Nothing deleted recently.</div>
        @endforelse
        <div style="grid-column: 1 / -1">{{ $this->images->links('pagination.pages') }}</div>
    </x-grid>
</div>
