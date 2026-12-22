<li wire:key="tree-node-{{ $node['id'] }}" data-testid="tree-node">
    <div class="flex items-center gap-1 rounded hover:bg-gray-400 hover:dark:bg-gray-500 {{ $node['current'] ? 'bg-gray-400 dark:bg-gray-500 font-semibold' : '' }}" style="padding-left: {{ $level * 0.9 }}rem">
        @if(count($node['children']) > 0)
            <button type="button" class="w-5 text-center" x-on:click="toggle({{ $node['id'] }})" :aria-label="isOpen({{ $node['id'] }}) ? 'Close' : 'Open'" data-testid="tree-toggle"><span x-text="isOpen({{ $node['id'] }}) ? '▾' : '▸'"></span></button>
        @else
            <span class="w-5"></span>
        @endif
        <a href="{{ route('collection.type.show', ['albums', $node['id']]) }}" wire:navigate class="flex-1 py-0.5 truncate {{ $node['matched'] ? 'underline' : '' }}" title="{{ $node['name'] }}" data-testid="tree-link">{{ $node['name'] }}</a>
        @if($node['canAdd'])
            <button type="button" class="px-1.5 mr-0.5 rounded opacity-60 hover:opacity-100 hover:bg-gray-500" title="New folder in {{ $node['name'] }}" aria-label="New folder in {{ $node['name'] }}" data-testid="tree-add-folder"
                wire:click="$dispatch('openModal', {component: 'modal.image.create-relation-classification', arguments: {'type': 'album', 'parentId': {{ $node['id'] }} } })">+</button>
        @endif
    </div>
    @if(count($node['children']) > 0)
        <ul x-show="isOpen({{ $node['id'] }})">
            @foreach($node['children'] as $child)
                @include('livewire.collection.folder-tree-node', ['node' => $child, 'level' => $level + 1])
            @endforeach
        </ul>
    @endif
</li>
