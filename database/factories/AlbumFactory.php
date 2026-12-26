<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Album> */
class AlbumFactory extends Factory
{
    protected $model = Album::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'owner_id' => User::factory(),
        ];
    }

    /**
     * A subfolder of $parent. Tree and owner come from the parent (Album "creating" hook); owner_id is given only so the
     * definition does not make a throwaway user.
     */
    public function childOf(Album $parent): static
    {
        return $this->state(fn () => [
            'parent_id' => $parent->id,
            'owner_id' => $parent->owner_id,
        ]);
    }
}
