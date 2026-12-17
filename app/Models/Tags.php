<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Tags extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
    ];


    public function images() : BelongsToMany
    {
        return $this->belongsToMany(Image::class);
    }


    // Partial, case-insensitive: "lan" finds "Landscape". "dog cat" = has a tag matching dog or cat; "-cat" = has no tag matching cat.
    // Only AND-ed conditions are added, so the caller's owner/visibility scope cannot be widened.
    public static function sortTags(Builder $query, ?string $tags) : Builder
    {
        $positiveTerms = [];
        $negativeTerms = [];

        foreach (preg_split('/\s+/', trim((string) $tags), -1, PREG_SPLIT_NO_EMPTY) as $term)
        {
            if(str_starts_with($term, '-'))
            {
                $name = substr($term, 1);
                if($name !== '') $negativeTerms[] = $name;
            }
            else
            {
                $positiveTerms[] = $term;
            }
        }

        if(count($negativeTerms) > 0)
        {
            $query->whereDoesntHave('tags', fn (Builder $q) => self::nameMatchesAny($q, $negativeTerms));
        }

        if(count($positiveTerms) > 0)
        {
            $query->whereHas('tags', fn (Builder $q) => self::nameMatchesAny($q, $positiveTerms));
        }

        return $query;
    }

    // Grouped so the ORs between terms stay inside the tag subquery. "%" and "_" typed by the user are literal.
    private static function nameMatchesAny(Builder $query, array $terms) : Builder
    {
        return $query->where(function (Builder $group) use ($terms) {
            foreach ($terms as $term) {
                $group->orWhere('tags.name', 'ilike', '%' . addcslashes($term, '%_\\') . '%');
            }
        });
    }
}
