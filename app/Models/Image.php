<?php

namespace App\Models;

use App\Support\SqlLike;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Image extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    public const SOFT_DELETE_GRACE_DAYS = 1;

    protected $fillable = [
        'category_id',
    ];

    /** How `taken_at_source` says where `taken_at` came from: the picture's EXIF date, or the time it was added (no date in the file). A later 'manual' fits. */
    public const TAKEN_AT_FROM_EXIF = 'exif';
    public const TAKEN_AT_FROM_ADDED = 'added';

    /**
     * `taken_at` is a clock time without a zone (the camera's, or the Pi's local time). The cast keeps it as that same text
     * (also in JSON, where a plain `datetime` would add a false "Z"); never convert its zone.
     */
    protected function casts(): array
    {
        return ['taken_at' => 'datetime:Y-m-d H:i:s'];
    }

    public $primaryKey = 'uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    public function getThumbnailPath() : string
    {
        $split = Image::splitUUID($this->uuid);
        return 'images/' . $split . '/' . hash('sha1', $this->uuid) . '.thumbnail';
    }

    public function getImagePath() : string
    {
        $split = Image::splitUUID($this->uuid);
        return 'images/' . $split . '/' . hash('sha1', $this->uuid);
    }

    public function getOriginalImagePath() : string
    {
        $split = Image::splitUUID($this->uuid);
        return 'originalImages/' . $split . '/' . hash('sha1', $this->uuid);
    }

    public function category() : BelongsTo
    {
        return $this->belongsTo(ImageCategory::class);
    }

    public function tags() : BelongsToMany
    {
        return $this->belongsToMany(Tags::class)->withPivot('added_by');
    }

    public function user() : BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function albums() : BelongsToMany
    {
        return $this->belongsToMany(Album::class, 'album_images', 'image_uuid', 'album_id')->withPivot('added_by');
    }

    public function scopeOwnedBy($query, $user_id)
    {
        $query->where('owner_id', $user_id);
    }

    // Visible = mine, or in an album I own, or in an album shared with me (any role).
    public function scopeVisibleTo($query, $user_id)
    {
        $query->where(function ($q) use ($user_id) {
            $q->where('images.owner_id', $user_id)->orWhereExists(function ($sub) use ($user_id) {
                $sub->selectRaw('1')->from('album_images')
                    ->join('albums', 'albums.id', '=', 'album_images.album_id')
                    ->whereColumn('album_images.image_uuid', 'images.uuid')
                    ->where(fn ($w) => $w->where('albums.owner_id', $user_id)
                        ->orWhereIn('albums.root_id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id)));
            });
        });
    }
    /**
     * The search box: partial, case-insensitive tag names. "lan" finds "Landscape". "dog cat" = has a tag matching dog
     * or cat; "-cat" = has no tag matching cat. Only AND-ed conditions are added, so the caller's owner/visibility scope
     * cannot be widened.
     */
    public function scopeMatchingTagSearch(Builder $query, ?string $search): void
    {
        $positiveTerms = [];
        $negativeTerms = [];
        foreach (preg_split('/\s+/', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            if (str_starts_with($term, '-')) {
                $name = substr($term, 1);
                if ($name !== '') {
                    $negativeTerms[] = $name;
                }
            } else {
                $positiveTerms[] = $term;
            }
        }

        if ($negativeTerms !== []) {
            $query->whereDoesntHave('tags', fn (Builder $tags) => self::tagNameMatchesAny($tags, $negativeTerms));
        }
        if ($positiveTerms !== []) {
            $query->whereHas('tags', fn (Builder $tags) => self::tagNameMatchesAny($tags, $positiveTerms));
        }
    }

    // Grouped so the ORs between terms stay inside the tag subquery.
    private static function tagNameMatchesAny(Builder $tags, array $terms): void
    {
        $tags->where(function (Builder $group) use ($terms) {
            foreach ($terms as $term) {
                $group->orWhere('tags.name', 'ilike', SqlLike::containing($term));
            }
        });
    }

    /** Soft-deleted and still inside the grace period: the ones the owner can still restore. */
    public function scopeRestorable($query)
    {
        return $query->onlyTrashed()->where('deleted_at', '>', now()->subDays(self::SOFT_DELETE_GRACE_DAYS));
    }

    /** When the purge may remove this soft-deleted image for good. */
    public function purgeableAt(): \Illuminate\Support\Carbon
    {
        return $this->deleted_at->copy()->addDays(self::SOFT_DELETE_GRACE_DAYS);
    }

    /** Soft-deleted images whose grace period is over: safe to remove for good. */
    public function scopePastGracePeriod($query)
    {
        return $query->onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::SOFT_DELETE_GRACE_DAYS));
    }

    /**
     * Removes one soft-deleted image for good (rows and files), but only if it is STILL deleted once its row is locked
     * (and, when asked, still past the grace period). A restore that ran in between wins: removing a restored image
     * would destroy a live picture. Returns whether it was removed.
     */
    public static function forceDeleteIfStillDeleted(string $uuid, bool $pastGracePeriodOnly = false): bool
    {
        return DB::transaction(function () use ($uuid, $pastGracePeriodOnly) {
            $query = $pastGracePeriodOnly ? static::pastGracePeriod() : static::onlyTrashed();
            $image = $query->whereKey($uuid)->lockForUpdate()->first();
            if ($image === null) {
                return false;
            }
            $image->forceDelete();

            return true;
        });
    }

    /** Removes every image whose grace period is over (rows and files). Returns how many. */
    public static function purgeExpired(): int
    {
        $removedCount = 0;
        foreach (self::pastGracePeriod()->pluck('uuid') as $uuid) {
            if (self::forceDeleteIfStillDeleted($uuid, pastGracePeriodOnly: true)) {
                $removedCount++;
            }
        }

        return $removedCount;
    }

    protected static function booted(): void
    {
        // A soft delete keeps the files for the grace period; only the final delete removes them, and only once that
        // delete is committed: if the transaction rolls back, the row survives and must still have its picture.
        static::forceDeleted(function (Image $image) {
            DB::afterCommit(function () use ($image) {
                Storage::disk('local')->delete($image->getImagePath());
                Storage::disk('local')->delete($image->getThumbnailPath());
                Storage::disk('local')->delete($image->getOriginalImagePath());
            });
        });
    }

    public static function splitUUID(string $uuid) : string
    {
        $split = substr($uuid, 0, 1).'/'.substr($uuid, 1, 1).'/'.substr($uuid, 2, 1).'/'.substr($uuid, 3, 1);
        return $split;
    }
}
