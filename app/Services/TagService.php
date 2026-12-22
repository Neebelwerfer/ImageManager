<?php

namespace App\Services;

use App\Models\Image;
use App\Models\Tags;
use App\Models\User;
use Exception;
use Illuminate\Support\Str;

class TagService
{
    public function find($id) : ?Tags
    {
        return Tags::find($id);
    }

    private const SUGGESTION_LIMIT = 8;
    public const MIN_NAME_LENGTH_CHARS = 3;
    public const MAX_NAME_LENGTH_CHARS = 50;

    // The one rule set for a new tag name; null means the name is fine.
    public function nameProblem(string $name): ?string
    {
        $name = trim($name);
        $length = mb_strlen($name);
        // With the u flag PHP also turns on Unicode properties, so \s covers look-alike spaces (no-break, thin, ideographic).
        if(preg_match('/\s/u', $name)) return "Tag can't have a space in the middle";
        if(str_starts_with($name, '-')) return "Tag can't start with a dash (a dash means exclude in search)";
        if($length < self::MIN_NAME_LENGTH_CHARS) return 'Tag needs at least '.self::MIN_NAME_LENGTH_CHARS.' characters';
        if($length > self::MAX_NAME_LENGTH_CHARS) return 'Tag can be at most '.self::MAX_NAME_LENGTH_CHARS.' characters';
        return null;
    }

    // Suggestions come from tags on images this user can see (own images and images in albums shared with them).
    public function suggest(User $user, string $term, ?Image $skipTagsOf = null): array
    {
        $term = trim($term);
        if($term === '') return [];

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $query = Tags::whereHas('images', fn ($q) => $q->visibleTo($user->id))->where('name', 'ilike', '%'.$escaped.'%');
        if($skipTagsOf !== null) {
            $query->whereNotIn('id', $skipTagsOf->tags()->select('tags.id'));
        }

        return $query->orderBy('name')->limit(self::SUGGESTION_LIMIT)->pluck('name')->all();
    }

    // Tags are global lowercase labels: "Dog" and "dog" are one tag.
    public function getOrCreate($name) : Tags
    {
        $name = Str::lower(trim((string) $name));
        // An existing tag can always be reused, even if it predates the current name rules.
        $existing = Tags::where('name', $name)->first();
        if($existing !== null) return $existing;

        $problem = $this->nameProblem($name);
        if($problem !== null)
            throw new Exception($problem);

        // createOrFirst: two uploads creating the same new tag at once must not fail on the unique name.
        return Tags::createOrFirst(['name' => $name]);
    }
}
