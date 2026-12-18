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

    protected $fillable = [
        'name',
        'owner_id'
    ];

    public function images() : BelongsToMany
    {
        return $this->belongsToMany(Image::class, 'album_images', 'album_id', 'image_uuid')->withPivot('added_by');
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

    // Albums shared with the user (not the ones they own).
    public function scopeSharedWith($query, $user_id)
    {
        $query->whereIn('albums.id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id));
    }

    // Albums the user owns or has been invited to, with any role.
    public function scopeAccessibleBy($query, $user_id)
    {
        $query->where(fn ($q) => $q->where('albums.owner_id', $user_id)->orWhereIn('albums.id', AlbumShare::select('album_id')->where('shared_with_user_id', $user_id)));
    }

    // Albums the user may put their own images into: owned, or shared as contributor or manager.
    public function scopeAddableBy($query, $user_id)
    {
        $query->where(fn ($q) => $q->where('albums.owner_id', $user_id)->orWhereIn('albums.id', AlbumShare::select('album_id')
            ->where('shared_with_user_id', $user_id)
            ->whereIn('role', AlbumRole::withAbility(AlbumAbility::AddImages))));
    }
}
