<?php

namespace App\Livewire\Modal\Album;

use App\Models\Album;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use LivewireUI\Modal\ModalComponent;

// Who is in an album: list, invite by email, change role, remove, leave. Every action is re-checked in AlbumService.
class Participants extends ModalComponent
{
    #[Locked]
    public int $albumId;

    public string $email = '';
    public string $newRole = 'viewer';

    public function mount(int $albumId)
    {
        $this->albumId = $albumId;
        if($this->album === null) {
            abort(404, 'Album not found');
        }
    }

    #[Computed()]
    public function album(): ?Album
    {
        return Album::accessibleBy(Auth::id())->with(['owner', 'shares.user'])->find($this->albumId);
    }

    #[Computed()]
    public function canManage(): bool
    {
        return app(ImageAccess::class)->albumCan(Auth::user(), $this->album, AlbumAbility::ManageParticipants);
    }

    #[Computed()]
    public function isOwner(): bool
    {
        return $this->album->owner_id === Auth::id();
    }

    public function invite()
    {
        $this->resetErrorBag();
        if(!$this->canManage) {
            return $this->addError('email', 'You are not allowed to do that');
        }

        $role = AlbumRole::tryFrom($this->newRole);
        if($role === null || $role === AlbumRole::Owner) {
            return $this->addError('email', 'Unknown role');
        }

        $target = User::where('email', trim($this->email))->first();
        if($target === null) {
            return $this->addError('email', 'No user with that email');
        }

        $this->run(fn () => app(AlbumService::class)->share(Auth::user(), $this->album, $target, $role), 'email');
        $this->email = '';
    }

    public function changeRole(int $userId, string $role)
    {
        $target = User::find($userId);
        $newRole = AlbumRole::tryFrom($role);
        if($target === null) return;
        if($newRole === null || $newRole === AlbumRole::Owner) {
            return $this->addError('email', 'Unknown role');
        }

        $this->run(fn () => app(AlbumService::class)->changeRole(Auth::user(), $this->album, $target, $newRole), 'email');
    }

    public function remove(int $userId)
    {
        $target = User::find($userId);
        if($target === null) return;

        $this->run(fn () => app(AlbumService::class)->removeParticipant(Auth::user(), $this->album, $target), 'email');
    }

    public function leave()
    {
        app(AlbumService::class)->removeParticipant(Auth::user(), $this->album, Auth::user());
        $this->redirect(route('collection.album'), true);
    }

    private function run(callable $action, string $errorField)
    {
        try {
            $action();
        } catch (AuthorizationException $e) {
            $this->addError($errorField, 'You are not allowed to do that');
        } catch (Exception $e) {
            $this->addError($errorField, $e->getMessage());
        }
        unset($this->album);
    }

    public function render()
    {
        return view('livewire.modal.album.participants', ['roles' => AlbumRole::shareable()]);
    }
}
