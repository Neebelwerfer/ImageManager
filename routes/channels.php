<?php

use App\Models\Image;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Upload progress is per user.
Broadcast::channel('upload.{userId}', function ($user, $userId) {
    return (int) $user->id === (int) $userId;
});

// Tag changes of an image: only users who may see the image.
Broadcast::channel('Image.{uuid}', function ($user, $uuid) {
    return Image::visibleTo($user->id)->where('uuid', $uuid)->exists();
});
