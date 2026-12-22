<?php

namespace App\Models;

use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Album extends Model
{
    use HasFactory;

    /** Levels from a root (level 1) down to its deepest subfolder. One named place to raise it. */
    public const MAX_DEPTH_LEVELS = 6;

    // parent_id and root_id are set by the folder rules (AlbumService / factory), never from user input.
    protected $fillable = [
        'name',
        'owner_id',
        'parent_id',
        'root_id',
    ];

    protected static function booted(): void
    {
        // A subfolder is always in its parent's tree; a root is the root of its own tree (its id exists only after the insert).
        static::creating(function (Album $album) {
            if ($album->parent_id !== null && $album->root_id === null) {
                $album->root_id = static::whereKey($album->parent_id)->value('root_id');
            }
        });
        static::created(function (Album $album) {
            if ($album->root_id === null) {
                $album->forceFill(['root_id' => $album->id])->saveQuietly();
            }
        });
    }

    public function images() : BelongsToMany
    {
        return $this->belongsToMany(Image::class, 'album_images', 'album_id', 'image_uuid')->withPivot('added_by');
    }

    public function parent() : BelongsTo
    {
        return $this->belongsTo(Album::class, 'parent_id');
    }

    public function children() : HasMany
    {
        return $this->hasMany(Album::class, 'parent_id');
    }

    /** The root folder of this tree (a root returns itself). Sharing and roles live here. */
    public function root() : BelongsTo
    {
        return $this->belongsTo(Album::class, 'root_id');
    }

    public function isRoot() : bool
    {
        return $this->parent_id === null;
    }

    /** Level of this folder: a root is 1, its subfolders 2, and so on. */
    public function depthLevel() : int
    {
        $level = 1;
        $parentId = $this->parent_id;
        while ($parentId !== null && $level <= self::MAX_DEPTH_LEVELS + 1) {
            $level++;
            $parentId = static::whereKey($parentId)->value('parent_id');
        }

        return $level;
    }

    /** "Family / 2025": the names of the folders above this one, root first (empty for a root). For labels in lists. */
    public function parentPathLabel() : string
    {
        $names = [];
        $parentId = $this->parent_id;
        while ($parentId !== null && count($names) < self::MAX_DEPTH_LEVELS) {
            $parent = static::find($parentId, ['id', 'name', 'parent_id']);
            if ($parent === null) break;
            array_unshift($names, $parent->name);
            $parentId = $parent->parent_id;
        }

        return implode(' / ', $names);
    }

    /** One of the folder's own images as its cover, remembered for an hour. Callers have checked access to the folder. */
    public function coverImage() : ?Image
    {
        $key = 'album-thumbnail-' . $this->id;
        $uuid = \Illuminate\Support\Facades\Cache::get($key);
        $image = $uuid ? $this->images()->whereKey($uuid)->first() : null; // a cached image may have left the folder

        if ($image === null) {
            $image = $this->images()->first();
            if ($image === null) return null;
            \Illuminate\Support\Facades\Cache::set($key, $image->uuid, 3600);
        }

        return $image;
    }

    public function scopeRoots($query)
    {
        $query->whereNull('albums.parent_id');
    }

    public function owner() : BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function shares() : HasMany
    {
        return $this->hasMany(AlbumShare::class);
    }

    public function scopeOwned($query, $user_id)
    {
        $query->where('owner_id', $user_id);
    }

    // Folders the user can reach through a share on their ROOT (every folder of a shared tree, not the roots only).
    // Callers that list top-level folders add ->roots().
    public function scopeSharedWith($query, $user_id)
    {
        $query->whereIn('albums.root_id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id));
    }

    // Albums the user owns or has been invited to, with any role.
    public function scopeAccessibleBy($query, $user_id)
    {
        $query->where(fn ($q) => $q->where('albums.owner_id', $user_id)->orWhereIn('albums.root_id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id)));
    }

    // Albums the user may put their own images into: owned, or shared as contributor or manager.
    public function scopeAddableBy($query, $user_id)
    {
        $query->where(fn ($q) => $q->where('albums.owner_id', $user_id)->orWhereIn('albums.root_id', AlbumShare::select('album_id')
            ->where('shared_with_user_id', $user_id)
            ->whereIn('role', AlbumRole::withAbility(AlbumAbility::AddImages))));
    }
}
