<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's rating of one image, 1 to 5 whole stars. Rules live in App\Services\RatingService. */
class ImageRating extends Model
{
    protected $fillable = ['user_id', 'image_uuid', 'rating'];

    protected $casts = ['rating' => 'integer'];
}
