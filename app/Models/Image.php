<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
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

    public function traits() : HasMany
    {
        return $this->hasMany(ImageTraits::class, 'image_uuid', 'uuid');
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
                        ->orWhereIn('albums.id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id)));
            });
        });
    }
    /** Soft-deleted images whose grace period is over: safe to remove for good. */
    public function scopePastGracePeriod($query)
    {
        return $query->onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::SOFT_DELETE_GRACE_DAYS));
    }

    /** Removes every image whose grace period is over (rows and files). Returns how many. */
    public static function purgeExpired(): int
    {
        $expired = self::pastGracePeriod()->get();
        foreach ($expired as $image) {
            $image->forceDelete();
        }
        return $expired->count();
    }

    protected static function booted(): void
    {
        static::deleting(function (Image $image) {
            // A soft delete keeps the files for the grace period; only the final delete removes them.
            if ($image->isForceDeleting()) {
                Storage::disk('local')->delete($image->getImagePath());
                Storage::disk('local')->delete($image->getThumbnailPath());
                Storage::disk('local')->delete($image->getOriginalImagePath());
            }
            Cache::forget('image-hashes.user-'. $image->owner_id);
        });
    }

    public static function splitUUID(string $uuid) : string
    {
        $split = substr($uuid, 0, 1).'/'.substr($uuid, 1, 1).'/'.substr($uuid, 2, 1).'/'.substr($uuid, 3, 1);
        return $split;
    }
}
