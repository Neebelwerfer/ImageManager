<?php

namespace App\Services;

use App\Models\Album;
use App\Models\AlbumShare;
use App\Models\Image;
use App\Models\User;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

// Every album action checks the actor's ability through ImageAccess. Someone with no access to the
// album at all gets "not found" (404), a participant without the right gets AuthorizationException.
class AlbumService
{
    public function __construct(private ImageAccess $access)
    {
    }

    // Own images only, into albums the actor owns or may contribute to.
    public function addImage(User $user, Image $image, Album|int $album)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::AddImages);

        if($image->owner_id !== $user->id)
        {
            throw new AuthorizationException('Only your own images can be added to an album');
        }

        $album->images()->syncWithoutDetaching([$image->uuid => ['added_by' => $user->id]]);
    }

    // Managers and the owner remove anything; contributors only their own images.
    public function removeImage(User $user, Image $image, Album|int $album)
    {
        $album = $this->resolve($user, $album);

        $mayRemove = $this->access->albumCan($user, $album, AlbumAbility::RemoveAnyImage)
            || ($image->owner_id === $user->id && $this->access->albumCan($user, $album, AlbumAbility::RemoveOwnImages));
        if(!$mayRemove)
        {
            throw new AuthorizationException('You may not remove this image from the album');
        }

        $album->images()->detach($image);
    }

    public function rename(User $user, Album $album, string $name)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::Rename);

        $name = trim($name);
        if($name === '') throw new Exception('Album name cannot be empty');

        $album->update(['name' => $name]);
    }

    public function delete(User $user, Album $album)
    {
        $album = $this->resolve($user, $album);
        $this->authorize($user, $album, AlbumAbility::Delete);

        $album->delete();
    }

    public function share(User $actor, Album $album, User $target, AlbumRole $role): AlbumShare
    {
        $album = $this->resolve($actor, $album);
        $this->authorize($actor, $album, AlbumAbility::ManageParticipants);

        if($role === AlbumRole::Owner) throw new Exception('The owner role cannot be given');
        if($target->id === $album->owner_id) throw new Exception('The owner already has full access');
        if($album->shares()->where('shared_with_user_id', $target->id)->exists()) throw new Exception('Already shared with this person');

        return $album->shares()->create(['shared_with_user_id' => $target->id, 'role' => $role]);
    }

    public function changeRole(User $actor, Album $album, User $target, AlbumRole $role)
    {
        $album = $this->resolve($actor, $album);
        $this->authorize($actor, $album, AlbumAbility::ManageParticipants);

        if($role === AlbumRole::Owner) throw new Exception('The owner role cannot be given');
        $share = $album->shares()->where('shared_with_user_id', $target->id)->first();
        if($share === null) throw new ModelNotFoundException('That person is not a participant');

        $share->update(['role' => $role]);

        // A viewer cannot contribute, so what they had added leaves the album (they stay their images).
        if(!$role->can(AlbumAbility::AddImages))
        {
            $this->detachImagesOwnedBy($album, $target);
        }
    }

    // A manager/owner removes someone, or a participant removes themselves. Their images leave the album.
    public function removeParticipant(User $actor, Album $album, User $target)
    {
        $album = $this->resolve($actor, $album);

        $leaving = $actor->id === $target->id;
        $this->authorize($actor, $album, $leaving ? AlbumAbility::Leave : AlbumAbility::ManageParticipants);

        $share = $album->shares()->where('shared_with_user_id', $target->id)->first();
        if($share === null) throw new ModelNotFoundException('That person is not a participant');

        $share->delete();
        $this->detachImagesOwnedBy($album, $target);
    }

    private function detachImagesOwnedBy(Album $album, User $user)
    {
        $uuids = $album->images()->where('images.owner_id', $user->id)->pluck('images.uuid');
        $album->images()->detach($uuids);
    }

    private function resolve(User $user, Album|int $album): Album
    {
        $album = is_int($album) ? Album::find($album) : $album;

        if($album === null || $this->access->albumRole($user, $album) === null)
        {
            throw new ModelNotFoundException('Album not found');
        }

        return $album;
    }

    private function authorize(User $user, Album $album, AlbumAbility $ability)
    {
        if(!$this->access->albumCan($user, $album, $ability))
        {
            throw new AuthorizationException('You are not allowed to do that in this album');
        }
    }
}
