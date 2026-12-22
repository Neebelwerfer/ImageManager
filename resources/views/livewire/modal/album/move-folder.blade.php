<x-modal>
    <x-slot name="title">
        Move "{{ $folder->name }}" to...
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-col gap-1" data-testid="move-targets">
            @foreach($targets as $target)
                <button type="button" class="py-1 text-left rounded hover:bg-control-hover" style="padding-left: {{ 0.5 + $target['indent'] * 1.25 }}rem"
                    wire:key="move-target-{{ $target['id'] }}" data-testid="move-target" wire:click="moveTo({{ $target['id'] }})">{{ $target['name'] }}</button>
            @endforeach
            @if($targets === [])
                <p class="text-sm opacity-80" data-testid="move-no-targets">There is no other folder in this tree it can move to.</p>
            @endif
            @error('move') <span class="text-red-500" data-testid="move-error">{{ $message }}</span> @enderror
        </div>
    </x-slot>

    <x-slot name="buttons">
        <x-button wire:click="closeModal">Cancel</x-button>
    </x-slot>
</x-modal>
