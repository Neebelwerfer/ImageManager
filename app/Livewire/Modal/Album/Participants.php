<?php

namespace App\Livewire\Modal\Album;

use App\Exceptions\RuleViolation;
use App\Models\Album;
use App\Models\User;
use App\Services\AlbumService;
use App\Services\ImageAccess;
use App\Support\Enums\AlbumAbility;
use App\Support\Enums\AlbumRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

// Who is in a folder: list, invite by email, change role, remove, leave. Every action is re-checked in AlbumService.
// Not a modal itself any more: it sits inside the Manage folder modal (EditCollection).
class Participants extends Component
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

    // The people of a folder are the people of its root: a subfolder shows them read-only.
    #[Computed()]
    public function treeRoot(): ?Album
    {
        if($this->album === null) return null;

        return Album::accessibleBy(Auth::id())->with(['owner', 'shares.user'])->find($this->album->root_id ?? $this->album->id);
    }

    #[Computed()]
    public function isSubfolder(): bool
    {
        return $this->album !== null && !$this->album->isRoot();
    }

    #[Computed()]
    public function canManage(): bool
    {
        return $this->album !== null && $this->album->isRoot() && app(ImageAccess::class)->albumCan(Auth::user(), $this->album, AlbumAbility::ManageParticipants);
    }

    #[Computed()]
    public function isOwner(): bool
    {
        return $this->album !== null && $this->album->owner_id === Auth::id();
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
        abort_if($this->album === null, 404); // access ended while the modal was open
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
        abort_if($this->album === null, 404);
        $target = User::find($userId);
        if($target === null) return;

        $this->run(fn () => app(AlbumService::class)->removeParticipant(Auth::user(), $this->album, $target), 'email');
    }

    public function leave()
    {
        abort_if($this->album === null, 404);
        // The button is hidden on subfolders and for the owner; a forged call gets the service's refusal as a message.
        if($this->run(fn () => app(AlbumService::class)->removeParticipant(Auth::user(), $this->album, Auth::user()), 'email')) {
            $this->redirect(route('collection.album'), true);
        }
    }

    /** @return bool whether the action went through */
    private function run(callable $action, string $errorField): bool
    {
        $done = false;
        try {
            $action();
            $done = true;
        } catch (AuthorizationException $e) {
            $this->addError($errorField, 'You are not allowed to do that');
        } catch (RuleViolation $e) {
            $this->addError($errorField, $e->getMessage());
        }
        unset($this->album);

        return $done;
    }

    public function render()
    {
        abort_if($this->album === null, 404); // access ended while the modal was open

        return view('livewire.modal.album.participants', ['roles' => AlbumRole::shareable()]);
    }
}
