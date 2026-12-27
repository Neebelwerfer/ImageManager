<x-slot name="header">
    <h2 class="text-xl font-semibold leading-tight text-ink ">
        {{ __('Upload images') }}
    </h2>
</x-slot>

{{-- The picker answers (context.answer) and leaving the page are listened to here, so Alpine removes the listeners with the page.
     The card-* answers come from the pickers opened in one card's panel, so they never touch the selection. --}}
<div x-data="uploadPage({ endpoint: @js(route('upload.image.store')), budgetPoints: @js($budgetPoints), limits: @js($limits) })" class="flex flex-col w-full"
     x-on:upload-category-picked.window="setCategory($event.detail?.selection)"
     x-on:upload-folder-picked.window="addAlbum($event.detail?.selection)"
     x-on:card-category-picked.window="setCardCategory($event.detail?.selection)"
     x-on:card-folder-picked.window="addCardAlbum($event.detail?.selection)"
     x-on:beforeunload.window="warnBeforeUnload($event)"
     x-on:livewire:navigate.document="confirmLeave($event)">

    {{-- top bar, centred: one split button, Upload | cogwheel (Upload settings) --}}
    <div class="flex flex-row justify-center mx-4 mt-3">
        <div class="flex flex-row overflow-hidden border border-green-900 rounded">
            <button class="px-4 py-1 text-white bg-green-700 hover:bg-green-600 disabled:opacity-50 disabled:cursor-not-allowed"
                    data-testid="upload-button" :disabled="!canUpload()" x-on:click="upload()"
                    x-text="countsByState().preparing > 0 ? 'Preparing…' : 'Upload ' + countsByState().ready"></button>
            <button class="px-2 text-white bg-green-700 border-l border-green-900 hover:bg-green-600" data-testid="settings-button"
                    title="Upload settings" x-bind:aria-label="'Upload settings. ' + settingsSummary()" x-on:click="settingsOpen = true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                </svg>
            </button>
        </div>
    </div>
    {{-- login pause and summary --}}
    <div class="flex flex-col items-center gap-2 mx-4 mt-2">
        <div x-show="needsLogin" x-cloak class="flex flex-row flex-wrap items-center gap-3 p-2 text-black bg-yellow-300 rounded">
            <span>You were logged out. Log in again in another tab, then continue.</span>
            <a href="{{ route('login') }}" target="_blank" class="underline">Log in</a>
            <button class="px-2 py-1 text-ink bg-control rounded" data-testid="continue-after-login" x-on:click="continueAfterLogin()">Continue</button>
            <span x-show="loginCheckMessage" class="font-semibold" data-testid="login-check-message" x-text="loginCheckMessage"></span>
        </div>
        <div x-show="started" x-cloak class="flex flex-row flex-wrap items-center justify-center gap-3">
            <span data-testid="summary" x-text="(finished() ? 'Finished: ' : 'Uploading: ') + summaryText()"></span>
            <button x-show="countsByState().duplicate > 1" class="px-2 py-1 bg-control border rounded " x-on:click="skipAllDuplicates()">Skip all duplicates</button>
            <template x-if="finished()">
                <span class="flex flex-row gap-2">
                    <button class="px-2 py-1 bg-control border rounded " x-on:click="Livewire.navigate('{{ route('collection') }}')">Go to images</button>
                    <button class="px-2 py-1 bg-control border rounded " x-on:click="window.location.reload()">Upload more</button>
                </span>
            </template>
        </div>
    </div>

    {{-- the panel: edit bar on top, cards below (library card size 256x300, border colour = state) --}}
    <div class="mx-4 my-2 overflow-hidden border border-black rounded bg-panel  dark:border-white min-h-96">
        <div class="flex flex-row flex-wrap items-center gap-2 p-2 border-b border-black dark:border-white" x-show="!started">
            <label class="inline-flex items-center p-1 bg-control border rounded cursor-pointer min-h-11 md:min-h-0  hover:bg-control-hover ">
                Add images
                <input type="file" accept="image/*" multiple class="hidden" data-testid="file-input" x-on:change="addFiles($event.target.files); $event.target.value = ''">
            </label>
            <span class="mx-1 text-ink-muted">|</span>
            <button class="p-1 bg-control border rounded  disabled:opacity-50" :disabled="cards.length === 0" x-on:click="allSelected() ? selectAll(false) : selectAll(true)" x-text="allSelected() ? 'Deselect all' : 'Select all'"></button>
            <button data-testid="set-category" :disabled="selectedCount() === 0" class="p-1 bg-control border rounded  disabled:opacity-50" x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: { type: 'category', noOption: true, answer: 'upload-category-picked'}})">Set category</button>
            <button data-testid="add-tag" :disabled="selectedCount() === 0" class="p-1 bg-control border rounded  disabled:opacity-50" x-on:click="openTagModal()">Add tag</button>
            <button data-testid="add-album" :disabled="selectedCount() === 0" class="p-1 bg-control border rounded  disabled:opacity-50" x-on:click="$dispatch('modalOpen', {name: 'collection-selection', context: { type: 'album', answer: 'upload-folder-picked'}})">Add folder</button>
            <button data-testid="bulk-remove-tag" :disabled="selectedCount() === 0" class="p-1 bg-control border rounded  disabled:opacity-50" x-on:click="toggleBulkRemove('tag')" title="Take one tag off the selected images">Remove tag…</button>
            <button data-testid="bulk-remove-folder" :disabled="selectedCount() === 0" class="p-1 bg-control border rounded  disabled:opacity-50" x-on:click="toggleBulkRemove('folder')" title="Take one folder off the selected images">Remove folder…</button>
            <button :disabled="selectedCount() === 0" class="p-1 text-white bg-red-700 border rounded disabled:opacity-50" title="Remove the selected images from this list" x-on:click="removeSelected()">Remove</button>
            <span class="ml-2 text-sm" x-text="cards.length + ' images' + (selectedCount() > 0 ? ' · ' + selectedCount() + ' selected' : '') + (countsByState().unsupported ? ' · ' + countsByState().unsupported + ' can\'t be used' : '')"></span>
        </div>

        <div class="flex flex-row flex-wrap items-center gap-2 p-2 border-b border-line" x-show="bulkRemove && !started && selectedCount() > 0" x-cloak data-testid="bulk-remove-row">
            <span class="text-sm" x-text="bulkRemove === 'tag' ? 'Take a tag off the selected images:' : 'Take a folder off the selected images:'"></span>
            <template x-if="bulkRemove === 'tag'">
                <div class="flex flex-wrap gap-1">
                    <template x-for="tag in bulkTags()" :key="tag"><button type="button" data-testid="bulk-tag-chip" class="flex items-center gap-1 px-2 py-1 text-sm bg-control border rounded hover:bg-control-hover" x-on:click="removeTagFromSelected(tag)"><span x-text="tag.charAt(0).toUpperCase() + tag.slice(1)"></span><span aria-hidden="true">×</span></button></template>
                    <span class="text-sm" x-show="bulkTags().length === 0">The selected images have no tags.</span>
                </div>
            </template>
            <template x-if="bulkRemove === 'folder'">
                <div class="flex flex-wrap gap-1">
                    <template x-for="album in bulkAlbums()" :key="album.id"><button type="button" data-testid="bulk-folder-chip" class="flex items-center max-w-full gap-1 px-2 py-1 text-sm bg-control border rounded hover:bg-control-hover" x-on:click="removeAlbumFromSelected(album.id)"><span class="truncate" x-text="album.path || album.name"></span><span aria-hidden="true">×</span></button></template>
                    <span class="text-sm" x-show="bulkAlbums().length === 0">The selected images are in no folder.</span>
                </div>
            </template>
            <button type="button" class="px-2 py-1 text-sm underline" x-on:click="bulkRemove = null">Close</button>
        </div>

        <div class="p-8 text-center" x-show="cards.length === 0" data-testid="empty-hint">Add images to begin. Click a card to select it, then set category, tags and folders for the selection.</div>
        <div class="grid gap-2 p-2 image-grid !w-full" data-testid="cards">
            <template x-for="card in cards" :key="card.id">
                <div class="relative overflow-hidden bg-black border shadow-md cursor-pointer upload-card group shadow-black text-white"
                     x-on:click="clickCard(card)"
                     :data-state="card.state"
                     :class="{
                        'bg-blue-800': card.selected,
                        'border-white/20': card.state === 'preparing' || card.state === 'ready',
                        'border-accent': card.state === 'sending' || card.state === 'waiting',
                        'border-green-600': card.state === 'done',
                        'border-red-700': card.state === 'failed' || card.state === 'unsupported',
                        'border-yellow-500': card.state === 'duplicate',
                        'opacity-50': card.state === 'skipped',
                     }">
                    <template x-if="card.thumbUrl">
                        <img class="object-scale-down w-full" style="height: 240px" :src="card.thumbUrl" alt="">
                    </template>

                    {{-- details: button shows on hover (always on touch screens), panel lists category, tags and albums --}}
                    <button x-show="card.state === 'ready'" data-testid="details-button" title="Details" aria-label="Details"
                            class="absolute top-1 right-1 flex items-center justify-center w-11 h-11 md:w-7 md:h-7 text-sm text-white border border-white/60 rounded-full bg-black/70 hover:bg-black opacity-0 group-hover:opacity-100 focus:opacity-100 [@media(hover:none)]:opacity-100"
                            :class="card.detailsOpen ? '!opacity-100' : ''"
                            x-on:click.stop="card.detailsOpen = !card.detailsOpen">i</button>
                    <div x-show="card.detailsOpen && card.state === 'ready'" data-testid="details-panel" class="absolute left-0 w-full p-3 overflow-y-auto text-xs text-white bg-black/90" style="top: 0; height: 240px" x-on:click.stop="card.detailsOpen = false">
                        <div class="flex items-center gap-2 mb-1 font-semibold"><span>Category</span><button type="button" data-testid="card-add-category" title="Set or change the category" aria-label="Set or change the category" class="relative flex items-center justify-center w-6 h-6 text-base leading-none border rounded-full tap-compact border-white/60 hover:bg-white/20 before:absolute before:-inset-2.5" x-on:click.stop="pickForCard(card, 'category')">+</button></div>
                        <div class="flex flex-wrap gap-1 mb-3">
                            <span x-show="card.category" class="flex items-center max-w-full gap-1 py-1 pl-2 pr-1 text-sm bg-white/20 rounded">
                                <span class="truncate" x-text="card.category?.name"></span>
                                <button class="flex items-center justify-center w-6 h-6 rounded hover:bg-red-700" title="Remove category" aria-label="Remove category" data-testid="remove-category" x-on:click.stop="clearCategory(card)">×</button>
                            </span>
                            <span x-show="!card.category" class="text-sm">None</span>
                        </div>
                        <div class="flex items-center gap-2 mb-1 font-semibold"><span>Tags</span><button type="button" data-testid="card-add-tag" title="Add a tag" aria-label="Add a tag" class="relative flex items-center justify-center w-6 h-6 text-base leading-none border rounded-full tap-compact border-white/60 hover:bg-white/20 before:absolute before:-inset-2.5" x-on:click.stop="openTagModalFor(card)">+</button></div>
                        <div class="flex flex-wrap gap-1 mb-3">
                            <template x-for="tag in card.tags" :key="tag">
                                <span class="flex items-center max-w-full gap-1 py-1 pl-2 pr-1 text-sm bg-white/20 rounded">
                                    <span class="truncate" x-text="tag.charAt(0).toUpperCase() + tag.slice(1)"></span>
                                    <button class="flex items-center justify-center w-6 h-6 rounded hover:bg-red-700" x-bind:title="'Remove tag ' + tag" x-bind:aria-label="'Remove tag ' + tag" data-testid="remove-tag" x-on:click.stop="removeTag(card, tag)">×</button>
                                </span>
                            </template>
                            <span x-show="card.tags.length === 0" class="text-sm">None</span>
                        </div>
                        <div class="flex items-center gap-2 mb-1 font-semibold"><span>Folders</span><button type="button" data-testid="card-add-folder" title="Add a folder" aria-label="Add a folder" class="relative flex items-center justify-center w-6 h-6 text-base leading-none border rounded-full tap-compact border-white/60 hover:bg-white/20 before:absolute before:-inset-2.5" x-on:click.stop="pickForCard(card, 'album')">+</button></div>
                        <div class="flex flex-wrap gap-1">
                            <template x-for="album in card.albums" :key="album.id">
                                <span class="flex items-center max-w-full gap-1 py-1 pl-2 pr-1 text-sm bg-white/20 rounded">
                                    <span class="truncate" style="max-width: 100%" x-text="album.path || album.name" x-bind:title="album.path || album.name" data-testid="album-chip"></span>
                                    <button class="flex items-center justify-center w-6 h-6 rounded hover:bg-red-700" x-bind:title="'Remove folder ' + (album.path || album.name)" x-bind:aria-label="'Remove folder ' + (album.path || album.name)" data-testid="remove-album" x-on:click.stop="removeAlbum(card, album.id)">×</button>
                                </span>
                            </template>
                            <span x-show="card.albums.length === 0" class="text-sm">None</span>
                        </div>
                    </div>
                    <div x-show="card.state === 'preparing'" class="flex items-center justify-center" style="height: 240px"><x-spinning-loader /></div>
                    <div x-show="card.state === 'unsupported'" class="flex items-center justify-center p-3 text-center text-red-400" style="height: 240px" data-testid="unsupported-reason" x-text="card.error || 'This file type is not supported'"></div>

                    {{-- bottom strip: what is set, or what is happening --}}
                    <div class="absolute bottom-0 left-0 w-full p-1 text-xs text-white bg-black/80" style="min-height: 60px">
                        <template x-if="card.state === 'ready'">
                            <div>
                                <div x-text="card.category ? card.category.name : 'No category'"></div>
                                <div x-text="card.tags.length + (card.tags.length === 1 ? ' tag' : ' tags') + ' · ' + card.albums.length + (card.albums.length === 1 ? ' folder' : ' folders')"></div>
                            </div>
                        </template>
                        <template x-if="card.state === 'waiting' || card.state === 'sending'">
                            <div class="w-full h-2 mt-2 bg-white/20 rounded"><div class="h-2 bg-accent rounded" :style="'width:' + card.progress + '%'"></div></div>
                        </template>
                        <div x-show="card.state === 'done'" class="text-green-400">Uploaded</div>
                        <div x-show="card.state === 'skipped'" data-testid="skipped-text" x-text="card.error || 'Skipped'"></div>
                        {{-- Retry only where resending can help (network, 5xx, 429); a refusal shows its reason only --}}
                        <template x-if="card.state === 'failed'">
                            <div><div class="text-red-400" data-testid="failed-reason" x-text="card.error"></div>
                                <button x-show="card.retryable" data-testid="retry-button" class="px-2 mt-1 bg-white/20 rounded" x-on:click.stop="retry(card)">Retry</button></div>
                        </template>
                        <template x-if="card.state === 'duplicate'">
                            <div>
                                <div class="text-yellow-300" data-testid="dup-text" x-text="'Possible duplicate (' + card.matches.length + ')'"></div>
                                <button class="px-2 mt-1 bg-yellow-600 rounded" data-testid="review-button" x-on:click.stop="reviewCard = card">Review</button>
                                <button class="px-2 mt-1 bg-white/20 rounded" x-on:click.stop="skip(card)">Skip</button>
                                <button class="px-2 mt-1 bg-white/20 rounded" x-on:click.stop="uploadAnyway(card)">Upload anyway</button>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- duplicate review modal: the new image and a thumbnail of every match. Inline position for the same reason as below. --}}
    <div x-show="reviewCard && reviewCard.state === 'duplicate'" x-cloak data-testid="review-modal" style="position: fixed; inset: 0" class="z-50 flex items-center justify-center bg-black/60" x-on:keydown.escape.window="reviewCard = null">
        <div class="flex flex-col gap-3 p-5 text-modal-ink rounded bg-modal" x-on:click.outside="reviewCard = null" style="width: min(64rem, 95vw); max-height: 90vh">
            <h3 class="text-lg font-medium" x-text="reviewCard ? 'Possible duplicate: ' + reviewCard.matches.length + (reviewCard.matches.length === 1 ? ' match' : ' matches') : ''"></h3>
            {{-- one grid, one tile style: the new image first (highlighted), then every match, so they can be compared side by side --}}
            <div class="grid gap-2 overflow-y-auto" style="grid-template-columns: repeat(auto-fill, minmax(12rem, 1fr)); max-height: 60vh" data-testid="review-matches">
                <div class="flex flex-col items-center gap-1 p-1 bg-modal-bar border-2 border-yellow-500 rounded" data-testid="review-upload-tile">
                    <span class="text-sm font-semibold">This upload</span>
                    <img class="object-contain w-full bg-black" style="height: 12rem" :src="reviewCard?.thumbUrl" alt="">
                    <span class="text-sm">&nbsp;</span>
                </div>
                <template x-for="match in (reviewCard?.matches ?? [])" :key="match.uuid">
                    <div class="flex flex-col items-center gap-1 p-1 bg-modal-bar border-2 border-transparent rounded">
                        <span class="text-sm" x-text="match.score + '% alike'"></span>
                        <img loading="lazy" class="object-contain w-full bg-black" style="height: 12rem" :src="'{{ url('thumbnail') }}/' + match.uuid" alt="">
                        <a class="text-sm underline" target="_blank" :href="'{{ url('collection/images') }}/' + match.uuid">Open image</a>
                    </div>
                </template>
            </div>
            <div class="flex justify-end gap-2">
                <button class="px-3 py-1 text-ink bg-control border rounded" x-on:click="skipReviewed()">Skip</button>
                <button class="px-3 py-1 text-white bg-green-700 rounded" x-on:click="uploadAnywayReviewed()">Upload anyway</button>
                <button class="px-3 py-1 text-ink bg-control border rounded" x-on:click="reviewCard = null">Close</button>
            </div>
        </div>
    </div>

    {{-- upload settings modal --}}
    <div x-show="settingsOpen" x-cloak style="position: fixed; inset: 0" class="z-50 flex items-center justify-center bg-black/60" x-on:keydown.escape.window="settingsOpen = false">
        <div class="flex flex-col gap-3 p-5 text-modal-ink rounded bg-modal md:min-w-96" x-on:click.outside="settingsOpen = false" style="max-width: calc(100vw - 1rem)">
            <h3 class="text-lg font-medium">Upload settings</h3>
            <label class="flex flex-col gap-1">Duplicate check
                <select x-model="dupMode" :disabled="started" data-testid="dup-mode" class="py-1  rounded">
                    <option value="off">Off</option>
                    <option value="exact">Exact (same file)</option>
                    <option value="confidence">Confidence (same picture, other size or quality)</option>
                </select>
            </label>
            <label class="flex flex-col gap-1" x-show="dupMode === 'confidence'">Confidence ({{ $limits['dupPercentMin'] }} to {{ $limits['dupPercentMax'] }} %)
                <input type="number" min="{{ $limits['dupPercentMin'] }}" max="{{ $limits['dupPercentMax'] }}" x-model="dupPercent" :disabled="started" class="w-24 py-1  rounded">
            </label>
            <div class="flex justify-end"><button class="px-3 py-1 text-ink bg-control border rounded" x-on:click="settingsOpen = false">Done</button></div>
        </div>
    </div>

    {{-- add tag modal --}}
    <div x-show="tagModalOpen" x-cloak style="position: fixed; inset: 0" class="z-50 flex items-center justify-center bg-black/60" x-on:keydown.escape.window="tagModalOpen = false">
        <div class="flex flex-col gap-3 p-5 text-modal-ink rounded bg-modal md:min-w-96" x-on:click.outside="tagModalOpen = false" style="max-width: calc(100vw - 1rem)">
            <h3 class="text-lg font-medium" x-text="tagTargetId ? 'Add tag to this image' : 'Add tag to ' + selectedCount() + (selectedCount() === 1 ? ' image' : ' images')"></h3>
            <input type="text" x-ref="tagInput" x-model="tagInput" data-testid="tag-input" placeholder="Name..." class=" rounded" x-on:keydown.enter.prevent="submitTag()">
            <span class="text-red-700" x-text="tagError"></span>
            <div class="flex justify-end gap-2">
                <button class="px-3 py-1 text-white bg-green-700 rounded" data-testid="tag-submit" x-on:click="submitTag()">Add</button>
                <button class="px-3 py-1 text-white bg-red-700 rounded" x-on:click="tagModalOpen = false">Cancel</button>
            </div>
        </div>
    </div>

    <livewire:modal.upload.collection-selection />
</div>
