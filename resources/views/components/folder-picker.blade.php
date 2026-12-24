@props(['folders' => null, 'source' => null, 'mode' => 'choose', 'openUrl' => null, 'hereId' => null])

{{-- The folder tree of the pickers (upload page, image Details). Pass `folders` (a PHP list) or `source` (an Alpine expression
     that gives the list). It reports with two events and chooses nothing itself: `folder-picked` {id, name, path} (path = full path, e.g. "Family / 2025") when a name is
     clicked, `folder-add` {parentId, parentName} when the + on a row is clicked. In mode "open" (the phone's Folders modal) a click navigates to `openUrl` (with __ID__ replaced), reports `folder-opened`; `hereId` opens the branches down to the folder shown now and marks it. Logic: resources/js/Images/FolderPicker.js --}}
<div x-data="folderPicker({!! $source ?? \Illuminate\Support\Js::from($folders) !!}, {{ \Illuminate\Support\Js::from(['mode' => $mode, 'openUrl' => $openUrl, 'hereId' => $hereId]) }})" {{ $attributes }} data-testid="folder-picker">
    <input type="text" x-model="filter" placeholder="Filter by name..." class="w-full mb-2  rounded" data-testid="folder-filter">

    <div class="overflow-y-auto" style="max-height: 18rem" data-testid="folder-picker-rows">
        <template x-for="row in rows()" :key="row.type + '-' + (row.id ?? row.label)">
            <div>
                <template x-if="row.type === 'heading'">
                    <p class="mt-2 mb-1 text-xs font-semibold uppercase opacity-70" x-text="row.label"></p>
                </template>
                <template x-if="row.type === 'folder'">
                    <div class="flex items-center gap-1 rounded hover:bg-control-hover" :class="row.id === here ? 'bg-control-hover font-semibold' : ''" :style="'padding-left: ' + (row.level * 1.1) + 'rem'" data-testid="folder-row">
                        <button type="button" class="w-5 text-center" x-show="row.hasChildren" x-on:click="toggle(row.id)" :aria-label="row.open ? 'Close' : 'Open'"><span x-text="row.open ? '▾' : '▸'"></span></button>
                        <span class="w-5" x-show="!row.hasChildren"></span>
                        <button type="button" class="flex-1 py-1 text-left truncate" x-on:click="pick(row)" :title="row.name" data-testid="folder-pick">
                            <span x-text="row.name"></span>
                            <span class="ml-1 text-xs opacity-70" x-show="row.path" x-text="row.path"></span>
                            <span class="ml-1 text-xs opacity-70" x-show="row.note" x-text="'(' + row.note + ')'"></span>
                            <span class="ml-1 text-xs opacity-70" x-show="row.id === here">(open now)</span>
                        </button>
                        <button type="button" class="px-2 mr-1 rounded opacity-60 hover:opacity-100 hover:bg-control-hover" x-show="row.canAdd" x-on:click="add(row)" :title="'New folder in ' + row.name" :aria-label="'New folder in ' + row.name" data-testid="folder-add">+</button>
                    </div>
                </template>
            </div>
        </template>
    </div>
    <p x-show="rows().length === 0" class="mt-2" data-testid="folder-picker-empty" x-text="filter.trim() === '' ? 'No folders yet. Create one below.' : 'No folder matches.'"></p>
</div>
