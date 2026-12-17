<?php

namespace Tests\Feature;

use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** U3 / V3: tag search matches whole names, ignores case, and never widens the caller's scope. */
class TagSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $me;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        $this->other = User::factory()->create();
    }

    private function imageWithTags(User $owner, array $tagNames): Image
    {
        $image = Image::factory()->create(['owner_id' => $owner->id]);
        foreach ($tagNames as $name) {
            $tag = Tags::firstOrCreate(['name' => $name]);
            $image->tags()->attach($tag, ['added_by' => $owner->id, 'personal' => false]);
        }
        return $image;
    }

    private function search(string $terms): array
    {
        return Tags::sortTags(Image::visibleTo($this->me->id), $terms)->pluck('uuid')->all();
    }

    public function test_positive_and_negative_terms(): void
    {
        $dog = $this->imageWithTags($this->me, ['Dog']);
        $dogCat = $this->imageWithTags($this->me, ['Dog', 'Cat']);
        $none = $this->imageWithTags($this->me, []);

        $this->assertEqualsCanonicalizing([$dog->uuid], $this->search('dog -cat'));
        $this->assertEqualsCanonicalizing([$dog->uuid, $dogCat->uuid], $this->search('DOG'));
        $this->assertEqualsCanonicalizing([$dog->uuid, $none->uuid], $this->search('-cat'));
    }

    public function test_partial_match_ignores_case(): void
    {
        $landscape = $this->imageWithTags($this->me, ['Landscape']);
        $portrait = $this->imageWithTags($this->me, ['portrait']);

        $this->assertSame([$landscape->uuid], $this->search('LAN'));
        $this->assertSame([$portrait->uuid], $this->search('-scape'));
        $this->assertEqualsCanonicalizing([$landscape->uuid, $portrait->uuid], $this->search('scape trai'));
    }

    public function test_wildcard_characters_are_literal(): void
    {
        $this->imageWithTags($this->me, ['dog']);
        $odd = $this->imageWithTags($this->me, ['100%_real']);

        $this->assertSame([$odd->uuid], $this->search('%_'));
        $this->assertSame([], $this->search('%x'));
    }

    public function test_never_returns_other_users_images(): void
    {
        $mine = $this->imageWithTags($this->me, ['dog']);
        $othersTagged = $this->imageWithTags($this->other, ['dog']);
        $othersUntagged = $this->imageWithTags($this->other, []);

        foreach (['dog', '-cat', '-dog', '', '   ', '-', 'nothing'] as $terms) {
            $found = $this->search($terms);
            $this->assertNotContains($othersTagged->uuid, $found, "terms: '$terms'");
            $this->assertNotContains($othersUntagged->uuid, $found, "terms: '$terms'");
        }
        $this->assertSame([$mine->uuid], $this->search('dog'));
    }
}
