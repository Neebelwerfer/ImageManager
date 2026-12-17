<?php

namespace Database\Factories;

use App\Models\ImageCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ImageCategory> */
class ImageCategoryFactory extends Factory
{
    protected $model = ImageCategory::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'owner_id' => User::factory(),
        ];
    }
}
