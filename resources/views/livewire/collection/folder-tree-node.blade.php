<li wire:key="tree-node-{{ $node['id'] }}" data-testid="tree-node">
    <div class="flex items-center gap-1 rounded hover:bg-gray-400 hover:dark:bg-gray-500 {{ $node['current'] ? 'bg-gray-400 dark:bg-gray-500 font-semibold' : '' }}" style="padding-left: {{ $level * 0.9 }}rem">
        @if(count($node['children']) > 0)
            <button type="button" class="w-5 text-center" x-on:click="toggle({{ $node['id'] }})" :aria-label="isOpen({{ $node['id'] }}) ? 'Close' : 'Open'" data-testid="tree-toggle"><span x-text="isOpen({{ $node['id'] }}) ? '▾' : '▸'"></span></button>
        @else
            <span class="w-5"></span>
        @endif
        <a href="{{ route('collection.type.show', ['albums', $node['id']]) }}" wire:navigate class="flex-1 py-0.5 truncate {{ $node['matched'] ? 'underline' : '' }}" title="{{ $node['name'] }}" data-testid="tree-link">{{ $node['name'] }}</a>
        <span class="pr-1 text-xs opacity-60">{{ $node['count'] }}</span>
    </div>
    @if(count($node['children']) > 0)
        <ul x-show="isOpen({{ $node['id'] }})">
            @foreach($node['children'] as $child)
                @include('livewire.collection.folder-tree-node', ['node' => $child, 'level' => $level + 1])
            @endforeach
        </ul>
    @endif
</li>
