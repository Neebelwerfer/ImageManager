<x-simple-modal class="z-10" name="collection-selection">
    <x-slot name="title">
        <p x-text="context.type === 'album' ? 'Choose a folder' : context.type"></p>
    </x-slot>

    <x-slot name="content">
        {{-- Folders are chosen in a tree; categories keep the sorted, paged list below. --}}
        <template x-if="context.type === 'album'">
            <div
                x-data="{
                    folders: null,
                    async init() { this.folders = await this.$wire.getFolders(); }
                }"
                x-on:folder-picked="$dispatch('album' + (context.event ?? 'Selected'), {selection: $event.detail}); closeModal()"
                x-on:folder-add="$dispatch('modalOpen', {name: 'collection-create', context: {...context, parentId: $event.detail.parentId, parentName: $event.detail.parentName}})"
            >
                <p x-show="folders === null">Loading...</p>
                <template x-if="folders !== null"><x-folder-picker source="folders" /></template>
            </div>
        </template>
        <template x-if="context.type != null && context.type !== 'album'">
            <div
                x-data="{
                    data: [],
                    page: 1,
                    pageCount: 1,

                    eventName()
                    {
                        if(this.context.event != null)
                        {
                            return this.context.event;
                        }
                        return 'Selected'
                    },

                    async load(page)
                    {
                        const result = await this.$wire.getEntries(this.context.type, page);
                        this.data = result.entries;
                        this.page = result.page;
                        this.pageCount = result.pageCount;
                    }
                }"
                x-init="load(1)"
            >
                <div class="grid grid-cols-3 gap-2 mt-2 rounded" data-testid="collection-entries">
                    <template x-for="entry in data" :key="entry.id">
                        <button class="flex items-center justify-center w-full p-2 border rounded bg-control text-ink hover:bg-control-hover" x-on:click="$dispatch(context.type + eventName(), {selection: entry}); closeModal()">
                            <p x-text="entry.name">
                        </button>
                    </template>
                </div>
                <p x-show="data.length === 0" class="mt-2 text-modal-ink">Nothing here yet. Create one below.</p>
                <div class="flex flex-row items-center justify-center gap-3 mt-2 text-modal-ink" x-show="pageCount > 1">
                    <button type="button" class="px-2 py-1 text-ink bg-control border rounded disabled:opacity-50" data-testid="collection-prev" :disabled="page <= 1" x-on:click="load(page - 1)">Prev</button>
                    <span data-testid="collection-page" x-text="'Page ' + page + ' of ' + pageCount"></span>
                    <button type="button" class="px-2 py-1 text-ink bg-control border rounded disabled:opacity-50" data-testid="collection-next" :disabled="page >= pageCount" x-on:click="load(page + 1)">Next</button>
                </div>
                <template x-if="context.noOption != null && context.noOption">
                    <x-button wire:click="$dispatch(context.type + eventName(), {selection: []}); closeModal()">None</x-button>
                </template>
            </div>
        </template>
    </x-slot>

    <x-slot name="buttons">
        <x-button x-on:click="closeModal()">Close</x-button>
        <x-button x-on:click="$dispatch('modalOpen', {name: 'collection-create', context: {...context, parentId: null, parentName: null}})" class="flex gap-1" data-testid="collection-create-button">Create <span x-text="context.type === 'album' ? 'a top-level folder' : context.type"></span></x-button>
    </x-slot>
    <x-slot name="modals">
        {{-- Opened from the picker on top of it (the picker hides while it is open). After creating, the new entry is
             selected exactly like a click in the list, and both modals close. --}}
        <x-simple-modal name="collection-create">
            <x-slot name="title">
                <p x-text="context.type === 'album' ? (context.parentName ? 'New folder in ' + context.parentName : 'New top-level folder') : 'Create ' + (context.type ?? '')"></p>
            </x-slot>

            <x-slot name="content">
                <template x-if="context.type != null">
                    <div class="flex flex-col gap-2 py-3"
                        x-data="{
                            name: '',
                            error: '',
                            busy: false,

                            eventName()
                            {
                                if(this.context.event != null)
                                {
                                    return this.context.event;
                                }
                                return 'Selected'
                            },

                            async submit()
                            {
                                if(this.busy) return;
                                this.busy = true;
                                const result = await this.$wire.create(this.context.type, this.name, this.context.parentId ?? null);
                                this.busy = false;
                                if(result.error)
                                {
                                    this.error = result.error;
                                    return;
                                }
                                this.$dispatch(this.context.type + this.eventName(), {selection: result.entry});
                                this.closeModal();
                                // Closing this one shows the picker again; it goes too. Sent on the document because this
                                // element leaves the page once the modal is closed.
                                document.dispatchEvent(new CustomEvent('modalClose', {detail: {name: 'collection-selection'}}));
                            }
                        }"
                        x-init="$nextTick(() => $refs.name.focus())"
                    >
                        <label for="collection-create-name" class="text-modal-ink">Name</label>
                        <input type="text" id="collection-create-name" x-ref="name" x-model="name" data-testid="collection-create-name" placeholder="Name..." class=" rounded" x-on:keydown.enter.prevent="submit()">
                        <span class="text-red-700" data-testid="collection-create-error" x-text="error"></span>
                        <div class="flex justify-end gap-2">
                            <x-button variant="success" data-testid="collection-create-submit" x-bind:disabled="busy" x-on:click="submit()">Create</x-button>
                            <x-button variant="danger" x-on:click="closeModal()">Cancel</x-button>
                        </div>
                    </div>
                </template>
            </x-slot>
        </x-simple-modal>
    </x-slot>
</x-simple-modal>
