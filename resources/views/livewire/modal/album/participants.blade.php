<div data-testid="people">
    <h3 class="mb-1 font-semibold">People</h3>
    <div>
        <div class="flex flex-col gap-3">
            @if($this->isSubfolder)
                {{-- The link goes to the root folder; the modal is closed first so it does not stay open over the new page. --}}
                <p class="text-sm opacity-80" data-testid="people-through-root">Shared through <a href="{{ route('collection.type.show', ['albums', $this->treeRoot->id]) }}" wire:navigate x-on:click="Livewire.dispatch('closeModal')" class="underline" data-testid="people-root-link">{{ $this->treeRoot->name }}</a>. Change who has access on that folder.</p>
            @endif
            <ul class="space-y-1">
                <li class="flex items-center justify-between gap-2 pb-1 border-b border-gray-600">
                    <span>{{ $this->treeRoot->owner->name }} <span class="text-sm opacity-70">({{ $this->treeRoot->owner->email }})</span></span>
                    <span class="text-sm font-semibold">Owner</span>
                </li>
                @foreach($this->treeRoot->shares as $share)
                    <li class="flex items-center justify-between gap-2" wire:key="share-{{ $share->id }}">
                        <span>{{ $share->user->name }} <span class="text-sm opacity-70">({{ $share->user->email }})</span></span>
                        <span class="flex items-center gap-2">
                            @if($this->canManage)
                                <select class="py-0 text-black form-control" wire:change="changeRole({{ $share->shared_with_user_id }}, $event.target.value)">
                                    @foreach($roles as $role)
                                        <option value="{{ $role->value }}" @selected($share->role === $role)>{{ ucfirst($role->value) }}</option>
                                    @endforeach
                                </select>
                                <button class="px-1 rounded hover:bg-slate-600" title="Remove" wire:confirm="Remove {{ $share->user->name }}? Images they added leave the folder." wire:click="remove({{ $share->shared_with_user_id }})">&times;</button>
                            @else
                                <span class="text-sm">{{ ucfirst($share->role->value) }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>

            @if($this->canManage)
                <form class="flex flex-row items-end gap-2" wire:submit.prevent="invite">
                    <div class="flex flex-col flex-1">
                        <label>Invite by email</label>
                        <input type="email" class="text-black form-control" wire:model="email" placeholder="name@example.com"/>
                    </div>
                    <select class="text-black form-control" wire:model="newRole">
                        @foreach($roles as $role)
                            <option value="{{ $role->value }}">{{ ucfirst($role->value) }}</option>
                        @endforeach
                    </select>
                    <x-button type="submit" class="!mt-0">Invite</x-button>
                </form>
            @endif
            @error('email') <span class="text-red-500">{{ $message }}</span> @enderror
        </div>
    </div>

    <div>
        <div class="flex flex-row justify-between w-full gap-2">
            @unless($this->isOwner || $this->isSubfolder)
                <x-button variant="danger" wire:confirm="Leave this folder? Images you added leave it too." wire:click="leave">Leave folder</x-button>
            @endunless
        </div>
    </div>
</div>
