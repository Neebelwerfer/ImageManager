<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Services\DeletedImageService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ImageController extends Controller
{
    /** How long a browser may keep a thumbnail without asking again (one day). */
    private const THUMBNAIL_BROWSER_CACHE_SECONDS = 86400;

    /** The stored scaled copy and thumbnail are webp (made by the browser); the paths have no extension, so the type is set here. */
    private const WEBP_HEADERS = ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff'];

    public function __construct(private readonly DeletedImageService $deletedImages)
    {
    }

    public function getImage(string $uuid)
    {
        if (!Auth::hasUser()) {
            return redirect(route('login'));
        }

        // 404 for "not yours" and "does not exist" alike, so uuids cannot be probed.
        $image = Image::visibleTo(Auth::id())->where('uuid', $uuid)->first();
        if (!isset($image)) {
            abort(404);
        }

        return $this->serveStored($image->getImagePath(), self::WEBP_HEADERS);
    }

    public function getThumbnail(string $uuid)
    {
        if (!Auth::hasUser()) {
            return redirect(route('login'));
        }

        // 404 for "not yours" and "does not exist" alike, so uuids cannot be probed.
        $image = Image::visibleTo(Auth::id())->where('uuid', $uuid)->first();
        if (!isset($image)) {
            abort(404);
        }

        // A thumbnail never changes for its uuid, so the browser may keep it: scrolling back must not ask again.
        return $this->serveStored(
            $image->getThumbnailPath(),
            self::WEBP_HEADERS + ['Cache-Control' => 'private, max-age=' . self::THUMBNAIL_BROWSER_CACHE_SECONDS, 'Vary' => 'Cookie'],
        );
    }

    /** M4: thumbnail of one of MY soft-deleted images, for the Recently deleted page only. 404 for everything else. */
    public function getDeletedThumbnail(string $uuid)
    {
        if (!Auth::hasUser()) {
            return redirect(route('login'));
        }

        // Not a uuid, not mine, not deleted, or past the grace period all look the same: 404.
        $image = Str::isUuid($uuid) ? $this->deletedImages->listFor(Auth::user())->where('uuid', $uuid)->first() : null;
        if (!isset($image)) {
            abort(404);
        }

        return $this->serveStored($image->getThumbnailPath(), self::WEBP_HEADERS);
    }

    /**
     * One stored file, streamed from the disk that wrote it (never read whole into memory). A missing file is an empty
     * 404 (it says nothing about why). Rights were checked by the caller before this is reached.
     */
    private function serveStored(string $path, array $headers): Response
    {
        $disk = Storage::disk('local');
        if (!$disk->exists($path)) {
            return response()->noContent(404);
        }

        return $disk->response($path, null, $headers);
    }
}
