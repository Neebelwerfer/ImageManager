<x-modal formAction="save">
    <x-slot name="title">
        Add Tag
    </x-slot>

    <x-slot name="content">
        <div class="flex flex-col">
            <label for="name" class="">Name</label>
            <input type="text" id="name" class=" form-control" wire:model.live.debounce.200ms="name" placeholder="Type a tag..." autocomplete="off" autofocus/>
        </div>

        @error('name')
            <span class="text-red-500">{{ $message }}</span>
        @enderror

        @if(count($this->suggestions))
            <div class="flex flex-wrap gap-1 pt-2">
                @foreach($this->suggestions as $suggestion)
                    <button type="button" class="px-2 border border-line-strong rounded bg-modal-chip text-modal-ink hover:bg-modal-bar" wire:click="pick(@js($suggestion))">{{ \Illuminate\Support\Str::ucfirst($suggestion) }}</button>
                @endforeach
            </div>
        @endif
    </x-slot>

    <x-slot name="buttons">
        <x-button variant="success" type="submit">Add</x-button>
        <x-button type="button" wire:click="closeModal">Cancel</x-button>
    </x-slot>
</x-modal>
