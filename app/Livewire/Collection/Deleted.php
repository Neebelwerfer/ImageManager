<?php

namespace App\Livewire\Collection;

use App\Models\Image;
use App\Services\DeletedImageService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/** M4: the owner's Recently deleted page. All rules live in DeletedImageService; this only shows and forwards. */
#[Layout('layouts.collection')]
class Deleted extends Component
{
    use WithPagination;

    public const PAGE_SIZE = 50;

    /** @var array<int, string> uuids ticked on this page (the browser toggles them, the service re-checks every one) */
    public array $selected = [];

    /** Shown after a restore until dismissed: which album links were dropped. */
    public string $notice = '';

    public function restore(): void
    {
        $result = app(DeletedImageService::class)->restore(Auth::user(), $this->selected);

        $this->notice = $result['restored'] . ' ' . ($result['restored'] === 1 ? 'image' : 'images') . ' restored.';
        if ($result['dropped_albums'] !== []) {
            $this->notice .= ' Not put back in these folders, because you may no longer add images to them: ' . implode(', ', $result['dropped_albums']) . '.';
        }
        $this->afterChange();
    }

    public function deleteNow(): void
    {
        $count = app(DeletedImageService::class)->deleteNow(Auth::user(), $this->selected);

        $this->notice = $count . ' ' . ($count === 1 ? 'image' : 'images') . ' deleted for good.';
        $this->afterChange();
    }

    public function dismissNotice(): void
    {
        $this->notice = '';
    }

    /** "Removed in 5 h" / "Removed in 40 min": how long until the scheduled purge may remove this image. Minutes up to an hour, then whole hours (never promises more time than is left). */
    public static function timeLeftText(Image $image): string
    {
        $minutesLeft = now()->diffInMinutes($image->purgeableAt(), false);
        if ($minutesLeft <= 0) {
            return 'Removed within the hour';
        }
        if ($minutesLeft <= 60) {
            return 'Removed in ' . (int) ceil($minutesLeft) . ' min';
        }

        // One minute of tolerance, so an image deleted a moment ago reads 24 h and not 23 h.
        return 'Removed in ' . intdiv((int) floor($minutesLeft) + 1, 60) . ' h';
    }

    #[Computed]
    public function images()
    {
        return app(DeletedImageService::class)->listFor(Auth::user())->paginate(self::PAGE_SIZE);
    }

    private function afterChange(): void
    {
        $this->selected = [];
        // A page that just lost its last card must not stay on an empty page number. Count first and only then read the
        // list: the list is cached for the request, so reading it before moving the page would keep the empty page.
        $lastPage = max(1, (int) ceil(app(DeletedImageService::class)->listFor(Auth::user())->count() / self::PAGE_SIZE));
        if ($this->getPage() > $lastPage) {
            $this->setPage($lastPage);
        }
        unset($this->images);
    }

    /** A tick on another page would still count for Restore and Delete now; start every page with nothing selected. */
    public function updatingPaginators(): void
    {
        $this->selected = [];
    }

    public function render()
    {
        return view('livewire.collection.deleted');
    }
}
