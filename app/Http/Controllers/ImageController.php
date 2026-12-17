<?php

namespace App\Http\Controllers;

use App\Models\Image;
use App\Models\ImageCategory;
use App\Models\ImageUpload;
use App\Services\ImageService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use SapientPro\ImageComparator\ImageComparator;

class ImageController extends Controller
{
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
            return response()->make($data, 200, ['Content-Type' => 'image/webp;base64']);
        } catch (Exception $e) {
            return response()->noContent('404', ['m' => $e->getMessage()]);
        }
    }

    public function getTempImage(string $uuid)
    {
        if (!Auth::hasUser()) {
            return redirect(route('login'));
        }

        $image = ImageUpload::where('uuid', $uuid)->where('user_id', Auth::id())->first();
        if (!isset($image)) {
            abort(404);
        }

        $data = Crypt::decryptString(file_get_contents($image->fullThumbnailPath(), false));
        return response()->make($data, 200, ['Content-Type' => 'image/' . $image->format . ';base64']);
    }
}
