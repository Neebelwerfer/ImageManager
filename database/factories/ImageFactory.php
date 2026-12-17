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
        ];
    }
}
