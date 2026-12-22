<div class="w-full">
    @if($visible)
        {{-- Own key per search so a new search starts with the right branches open; the user's own opening and closing survives other re-renders. --}}
        <div class="px-1 pb-2 text-sm" data-testid="folder-tree" wire:key="tree-{{ md5($search) }}-{{ $currentId }}"
            x-data="{ open: @js(collect($this->nodes)->flatMap(fn ($node) => $this->openIds($node))->values()->all()), isOpen(id) { return this.open.includes(id); }, toggle(id) { this.open = this.isOpen(id) ? this.open.filter((o) => o !== id) : [...this.open, id]; } }">
            @if($this->mayCreate)
                <button type="button" class="w-full px-2 py-1 mb-1 text-left border rounded bg-gray-700 dark:bg-slate-700 hover:bg-gray-400 hover:dark:bg-gray-500" data-testid="tree-new-folder"
                    wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {'type': 'album', 'parentId': {{ $currentId ?? 'null' }} } })">
                    + New folder @if($this->currentName)<span class="text-xs opacity-70">in {{ $this->currentName }}</span>@endif
                </button>
            @endif

            <ul class="max-h-96 overflow-y-auto">
                @forelse($this->nodes as $node)
                    @include('livewire.collection.folder-tree-node', ['node' => $node, 'level' => 0])
                @empty
                    <li class="px-2 py-1 text-xs opacity-70" data-testid="tree-empty">{{ trim($search) !== '' ? 'No folder here matches' : 'No folders yet' }}</li>
                @endforelse
            </ul>
        </div>
    @endif
</div>
