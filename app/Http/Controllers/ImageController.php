<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Services\DeletedImageService;
use App\Services\ImageService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class ImageController extends Controller
{
    /** How long a browser may keep a thumbnail without asking again (one day). */
    private const THUMBNAIL_BROWSER_CACHE_SECONDS = 86400;

    private ImageService $ImageService;

    public function __construct()
    {
        $this->ImageService = App::make(ImageService::class);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $imageUuid)
    {
        return view('image.show', $imageUuid);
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

        try {
            $data = file_get_contents(storage_path('app/' . $image->getImagePath()));
            return response()->make(Crypt::decryptString($data, false), 200, ['Content-Type' => 'image/webp;base64']);
        } catch (Exception $e) {
            return response()->noContent('404');
        }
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

        try {
            $data = Cache::remember('thumbnail-' . $image->uuid, 3600, function () use ($image) {
                return Crypt::decryptString(file_get_contents(storage_path('app/' . $image->getThumbnailPath())));
            });
            // A thumbnail never changes for its uuid, so the browser may keep it: scrolling back must not decrypt it again.
            return response()->make($data, 200, ['Content-Type' => 'image/webp;base64', 'Cache-Control' => 'private, max-age=' . self::THUMBNAIL_BROWSER_CACHE_SECONDS, 'Vary' => 'Cookie']);
        } catch (Exception $e) {
            return response()->noContent('404', ['m' => $e->getMessage()]);
        }
    }

    /** M4: thumbnail of one of MY soft-deleted images, for the Recently deleted page only. 404 for everything else. */
    public function getDeletedThumbnail(string $uuid)
    {
        if (!Auth::hasUser()) {
            return redirect(route('login'));
        }

        // Not a uuid, not mine, not deleted, or past the grace period all look the same: 404.
        $image = Str::isUuid($uuid) ? app(DeletedImageService::class)->listFor(Auth::user())->where('uuid', $uuid)->first() : null;
        if (!isset($image)) {
            abort(404);
        }

        try {
            $data = Crypt::decryptString(file_get_contents(storage_path('app/' . $image->getThumbnailPath())));
            return response()->make($data, 200, ['Content-Type' => 'image/webp;base64']);
        } catch (Exception $e) {
            return response()->noContent('404');
        }
    }
}
