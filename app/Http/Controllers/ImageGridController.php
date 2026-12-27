<?php

namespace App\Http\Controllers;

use App\Models\ImageCategory;
use App\Services\ImageListService;
use App\Support\ImageSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M10: the two read-only answers the endless-scroll grid needs: the ordered ids of a list, and the small extras of a few
 * cards. All rules live in ImageListService.
 */
class ImageGridController extends Controller
{
    private const SOURCES = ['images', 'album', 'category', 'deleted'];

    public function __construct(private readonly ImageListService $lists)
    {
    }

    public function list(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $user = $request->user();
        $search = (string) ($input['tags'] ?? ''); // the URL parameter is still called tags
        $sort = $input['sort'] ?? ImageSort::DEFAULT_SORT;
        $dir = $input['dir'] ?? ImageSort::DEFAULT_DIRECTION;

        $query = match ($input['source']) {
            'images' => $this->lists->forImagesPage($user, $search, (bool) ($input['unsorted'] ?? false), (bool) ($input['shared'] ?? false), $sort, $dir),
            'category' => $this->lists->forCategory($user, (int) $input['id'], $search, $sort, $dir),
            'album' => $this->lists->forFolder($user, (int) $input['id'], ImageListService::includesSubfolders((string) ($input['view'] ?? ''), $search), $search, $sort, $dir),
            'deleted' => $this->lists->forDeleted($user),
        };

        return $this->noStore(response()->json($this->lists->ids($query)));
    }

    public function cards(Request $request): JsonResponse
    {
        $input = $this->validated($request);
        $request->validate(['ids' => ['required', 'array', 'max:' . ImageListService::CARD_CHUNK_SIZE], 'ids.*' => ['string', 'max:40']]);
        $user = $request->user();
        // The same 404 as the list gives for a category that is not the person's (cards of such a list are never asked for).
        if ($input['source'] === 'category') {
            ImageCategory::owned($user->id)->findOrFail((int) $input['id']);
        }

        $cards = $this->lists->cards(
            $user,
            $request->input('ids'),
            $input['source'] === 'album' ? (int) $input['id'] : null,
            ImageListService::includesSubfolders((string) ($input['view'] ?? ''), (string) ($input['tags'] ?? '')),
            $input['source'] === 'deleted',
        );

        return $this->noStore(response()->json(['cards' => $cards]));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'source' => ['required', Rule::in(self::SOURCES)],
            'id' => ['required_if:source,album,category', 'nullable', 'integer'],
            'tags' => ['nullable', 'string', 'max:' . ImageListService::SEARCH_MAX_CHARS],
            'unsorted' => ['nullable', 'boolean'],
            'shared' => ['nullable', 'boolean'],
            'view' => ['nullable', Rule::in([ImageListService::VIEW_FOLDER, ImageListService::VIEW_ALL])],
            'sort' => ['nullable', Rule::in(ImageSort::SORTS)],
            'dir' => ['nullable', Rule::in(ImageSort::DIRECTIONS)],
        ]);
    }

    /** A list changes with every upload and delete: the browser must always ask again. */
    private function noStore(JsonResponse $response): JsonResponse
    {
        return $response->header('Cache-Control', 'no-store');
    }
}
