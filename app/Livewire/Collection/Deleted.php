<?php

namespace App\Livewire\Collection;

use App\Livewire\Concerns\EndlessGrid;
use App\Services\DeletedImageService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * M4/M10: the owner's Recently deleted page. All rules live in DeletedImageService; the cards come from the endless grid
 * (ImageListService, source "deleted"), so this only forwards the ticked ids the browser sends and says what happened.
 */
#[Layout('layouts.collection')]
class Deleted extends Component
{
    use EndlessGrid;

    /** Shown after a restore until dismissed: which album links were dropped. */
    public string $notice = '';

    /** @param array<int, string> $uuids the ticked images (the browser holds the ticks; the service re-checks every id) */
    public function restore(array $uuids = []): void
    {
        $result = app(DeletedImageService::class)->restore(Auth::user(), $uuids);

        $this->notice = $result['restored'] . ' ' . ($result['restored'] === 1 ? 'image' : 'images') . ' restored.';
        if ($result['dropped_albums'] !== []) {
            $this->notice .= ' Not put back in these folders, because you may no longer add images to them: ' . implode(', ', $result['dropped_albums']) . '.';
        }
        $this->afterChange($uuids);
    }

    public function deleteNow(array $uuids = []): void
    {
        $count = app(DeletedImageService::class)->deleteNow(Auth::user(), $uuids);

        $this->notice = $count . ' ' . ($count === 1 ? 'image' : 'images') . ' deleted for good.';
        $this->afterChange($uuids);
    }

    public function dismissNotice(): void
    {
        $this->notice = '';
    }

    private function afterChange(array $uuids): void
    {
        if (count($uuids) > DeletedImageService::MAX_IDS_PER_ACTION) {
            $this->notice .= ' At most ' . DeletedImageService::MAX_IDS_PER_ACTION . ' are handled at a time: select the rest and do it again.';
        }
        // The grid reloads its list (keeping how far it was drawn) and drops the ticks.
        $this->updateImages();
    }

    protected function gridParams(): array
    {
        return ['source' => 'deleted'];
    }

    protected function gridOptions(): array
    {
        // The thumbnail route of this page is owner-only and the only one that serves deleted images. A card is a tick box
        // (Restore, Delete now) and has no Details.
        return ['thumbnailUrl' => url('deleted-thumbnail') . '/', 'details' => false, 'alwaysSelect' => true];
    }

    public function render()
    {
        return view('livewire.collection.deleted', ['gridConfig' => $this->gridConfig()]);
    }
}