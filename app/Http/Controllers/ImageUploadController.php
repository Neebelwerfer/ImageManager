<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUploadedImageRequest;
use App\Services\ImageUploadService;
use Illuminate\Http\JsonResponse;

/** Receives one browser-made image (M3). The old pipeline in UploadController stays until the switch-over. */
class ImageUploadController extends Controller
{
    public function store(StoreUploadedImageRequest $request, ImageUploadService $uploads): JsonResponse
    {
        $result = $uploads->store($request->user(), $request->toData());

        return match ($result['status']) {
            'created' => response()->json(['status' => 'created', 'uuid' => $result['uuid']], 201),
            'already_done' => response()->json(['status' => 'already_done', 'uuid' => $result['uuid']]),
            'duplicate' => response()->json([
                'status' => 'duplicate',
                'mode' => $result['mode'],
                'score' => $result['matches'][0]['score'],
                'existing' => ['uuid' => $result['matches'][0]['uuid']],
                'matches' => $result['matches'],
            ], 409),
        };
    }
}
