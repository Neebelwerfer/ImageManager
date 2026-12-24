<?php

namespace App\Services;

use App\Models\Album;
use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * M10: the one place that says which images a grid lists and in which order. The pages (Images, folder, category, Recently
 * deleted) and the endless-scroll endpoints both ask here, so rights and rules cannot drift apart.
 *
 * Every list is newest first (upload time, then id so images with the same time keep a fixed place); Recently deleted is
 * newest deletion first. Rights are in the queries: a list only ever holds images the person may see, and an id they may
 * not see is simply absent from the cards, never an error that tells whether it exists.
 */
class ImageListService
{
    /** Most ids one cards request may carry; more is a tampered request and the rest is ignored. */
    public const CARD_CHUNK_SIZE = 60;

    /** The two views of a folder page: only the folder's own images, or everything below it too. Anything else counts as VIEW_FOLDER. */
    public const VIEW_FOLDER = 'folder';
    public const VIEW_ALL = 'all';

    /** Longest search text the endpoints accept; the pages cut what a person typed to this before sending it. */
    public const TAGS_MAX_CHARS = 200;

    /** A list longer than this is cut (newest kept) and reported as truncated, so one request can never become huge. */
    public const LIST_MAX_IDS = 20000;

    public function __construct(private readonly AlbumService $albums, private readonly DeletedImageService $deleted)
    {
    }

    private function newestFirst(Builder $query): Builder
    {
        return $query->orderByDesc('images.created_at')->orderByDesc('images.uuid');
    }

    /** The Images page: my images, or also those shared with me; optionally only those in no folder; filtered by tags. */
    public function forImagesPage(User $user, string $tags = '', bool $unsorted = false, bool $includeShared = false): Builder
    {
        $query = $includeShared ? Image::visibleTo($user->id) : Image::ownedBy($user->id);
        if ($unsorted) {
            $query->whereDoesntHave('albums');
        }

        return $this->newestFirst(Tags::sortTags($query, $tags));
    }

    /** One of my categories (404 for anyone else's). */
    public function forCategory(User $user, int $categoryId, string $tags = ''): Builder
    {
        ImageCategory::owned($user->id)->findOrFail($categoryId);

        $query = Image::ownedBy($user->id)->whereHas('category', fn ($category) => $category->where('category_id', $categoryId));

        return $this->newestFirst(Tags::sortTags($query, $tags));
    }

    /** Does a folder list reach into the subfolders? A search always does; browsing only in the "all" view. */
    public static function includesSubfolders(string $view, string $tags): bool
    {
        return trim($tags) !== '' || $view === self::VIEW_ALL;
    }

    /** The search text as a page sends it to the endpoints: trimmed and not longer than they accept. */
    public static function cleanTags(?string $tags): string
    {
        return mb_substr(trim((string) $tags), 0, self::TAGS_MAX_CHARS);
    }

    public static function cleanView(?string $view): string
    {
        return $view === self::VIEW_ALL ? self::VIEW_ALL : self::VIEW_FOLDER;
    }

    /** A folder I can open (404 otherwise): its own images, or also everything below it. */
    public function forFolder(User $user, Album|int $folder, bool $includeSubfolders, string $tags = ''): Builder
    {
        $folder = $this->folder($user, $folder);
        $folderIds = $includeSubfolders ? $this->albums->idsInTree($user, $folder) : [$folder->id];

        $query = Image::visibleTo($user->id)->whereHas('albums', fn ($albums) => $albums->whereIn('albums.id', $folderIds));

        return $this->newestFirst(Tags::sortTags($query, $tags));
    }

    /** My soft-deleted images still inside the grace period (see DeletedImageService). */
    public function forDeleted(User $user): Builder
    {
        return $this->deleted->listFor($user);
    }

    /**
     * The ordered ids of a list, cut at $max (LIST_MAX_IDS; a parameter so a test can use a small one).
     * @return array{ids: string[], total: int, truncated: bool}
     */
    public function ids(Builder $list, int $max = self::LIST_MAX_IDS): array
    {
        $ids = (clone $list)->limit($max + 1)->pluck('images.uuid')->all();
        $truncated = count($ids) > $max;
        if ($truncated) {
            array_pop($ids);
        }

        return [
            'ids' => $ids,
            'total' => $truncated ? (clone $list)->reorder()->count() : count($ids),
            'truncated' => $truncated,
        ];
    }

    /**
     * What a card needs besides its id, for up to CARD_CHUNK_SIZE ids, in the order asked. Ids that are not images the person
     * may see (or are not valid ids) are left out. `label` = where the image really sits below the viewed folder, only
     * when that folder list reaches into the subfolders.
     * @param  string[]  $uuids
     * @return array<int, array{uuid: string, owned: bool, label: ?string}>
     */
    public function cards(User $user, array $uuids, Album|int|null $folder = null, bool $includesSubfolders = false, bool $deleted = false): array
    {
        // The folder is checked first, whatever the ids are: a folder the person may not open is 404 for every question about it.
        $viewed = $folder === null ? null : $this->folder($user, $folder);

        $uuids = array_slice(array_values(array_unique(array_filter($uuids, fn ($id) => is_string($id) && Str::isUuid($id)))), 0, self::CARD_CHUNK_SIZE);
        if ($uuids === []) {
            return [];
        }

        $visible = $deleted ? $this->deleted->listFor($user) : Image::visibleTo($user->id);
        $images = $visible->whereIn('images.uuid', $uuids)->get(['images.uuid', 'images.owner_id', 'images.deleted_at'])->keyBy('uuid');

        $labels = [];
        if ($viewed !== null && $includesSubfolders && $images->isNotEmpty()) {
            $labels = $this->albums->subfolderLabels($user, $viewed, $images->keys()->all());
        }

        $cards = [];
        foreach ($uuids as $uuid) {
            if (! $images->has($uuid)) {
                continue;
            }
            $card = ['uuid' => $uuid, 'owned' => $images[$uuid]->owner_id === $user->id, 'label' => $labels[$uuid] ?? null];
            if ($deleted) {
                // Recently deleted cards say how long is left (label) and when it was deleted (hint, the tooltip).
                $card['label'] = DeletedImageService::timeLeftText($images[$uuid]);
                $card['hint'] = 'Deleted ' . $images[$uuid]->deleted_at->diffForHumans();
            }
            $cards[] = $card;
        }

        return $cards;
    }

    private function folder(User $user, Album|int $folder): Album
    {
        return Album::accessibleBy($user->id)->findOrFail($folder instanceof Album ? $folder->id : $folder);
    }
}
