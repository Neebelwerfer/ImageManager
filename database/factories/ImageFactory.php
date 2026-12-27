<?php

namespace Database\Factories;

use App\Models\Image;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Image> */
class ImageFactory extends Factory
{
    protected $model = Image::class;

    public function definition(): array
    {
        return [
            'width' => 8,
            'height' => 8,
            'owner_id' => User::factory(),
            'image_hash' => str_repeat('0', 256),
            'format' => 'png',
            // A test that sets only created_at gets the same time as taken_at, so the default order follows it.
            'taken_at' => fn (array $attributes) => \Illuminate\Support\Carbon::parse($attributes['created_at'] ?? now(), 'UTC')->setTimezone(config('app.local_timezone'))->format('Y-m-d H:i:s'),
            'taken_at_source' => Image::TAKEN_AT_FROM_ADDED,
        ];
    }
}
