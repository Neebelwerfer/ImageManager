<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Services\DeletedImageService;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ImageController extends Controller
{
    /** How long a browser may keep a thumbnail without asking again (one day). */
    private const THUMBNAIL_BROWSER_CACHE_SECONDS = 86400;

    /** How long the server keeps a decrypted thumbnail, so scrolling a grid does not decrypt the same file again. */
    private const THUMBNAIL_SERVER_CACHE_SECONDS = 3600;

    private const WEBP_HEADERS = ['Content-Type' => 'image/webp;base64'];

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

        return $this->serveEncrypted($image->getImagePath(), self::WEBP_HEADERS);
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

        // A thumbnail never changes for its uuid, so the browser may keep it: scrolling back must not decrypt it again.
        return $this->serveEncrypted(
            $image->getThumbnailPath(),
            self::WEBP_HEADERS + ['Cache-Control' => 'private, max-age=' . self::THUMBNAIL_BROWSER_CACHE_SECONDS, 'Vary' => 'Cookie'],
            cacheKey: 'thumbnail-' . $image->uuid,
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

        return $this->serveEncrypted($image->getThumbnailPath(), self::WEBP_HEADERS);
    }

    /**
     * The decrypted bytes of one stored file, read through the same disk that wrote it. A missing or unreadable file is
     * an empty 404 (it says nothing about why). With a cache key the decrypted bytes are kept on the server for a while.
     */
    private function serveEncrypted(string $path, array $headers, ?string $cacheKey = null): Response
    {
        $readDecrypted = function () use ($path): ?string {
            $encrypted = Storage::disk('local')->get($path);

            return $encrypted === null ? null : Crypt::decryptString($encrypted);
        };

        try {
            $bytes = $cacheKey === null ? $readDecrypted() : Cache::remember($cacheKey, self::THUMBNAIL_SERVER_CACHE_SECONDS, $readDecrypted);
        } catch (Exception) {
            $bytes = null;
        }
        if ($bytes === null) {
            return response()->noContent(404);
        }

        return response()->make($bytes, 200, $headers);
    }
}
