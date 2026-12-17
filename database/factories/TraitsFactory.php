<?php

namespace Database\Factories;

use App\Models\Traits;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Traits> */
class TraitsFactory extends Factory
{
    protected $model = Traits::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'type' => 'integer',
            'min' => 0,
            'max' => 10,
            'default' => '0',
            'owner_id' => User::factory(),
        ];
    }
}
