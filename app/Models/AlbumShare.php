<?php

namespace App\Models;

use App\Support\Enums\AlbumRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlbumShare extends Model
{
    protected $table = 'album_shares';

    protected $fillable = ['album_id', 'shared_with_user_id', 'role'];

    protected $casts = ['role' => AlbumRole::class];

    public function album() : BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    public function user() : BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }
}
