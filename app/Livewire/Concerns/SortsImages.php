<?php

namespace App\Livewire\Concerns;

use App\Support\ImageSort;
use Livewire\Attributes\Url;

/**
 * M14: the sort control of a page with an endless grid (Images, folder and category pages). Both values live in the page
 * address like the search does, and the default is kept out of it; the browser also remembers the choice per device
 * (resources/js/Images/SortChoice.js) and restores it with applySort(). Needs the trait EndlessGrid (for the reload).
 */
trait SortsImages
{
    // Untyped on purpose: a hand-edited address like ?sort[]=x must not crash the page before it can be cleaned (see mountSortsImages).
    #[Url('sort', except: ImageSort::DEFAULT_SORT)]
    public $sort = ImageSort::DEFAULT_SORT;

    #[Url('dir', except: ImageSort::DEFAULT_DIRECTION)]
    public $dir = ImageSort::DEFAULT_DIRECTION;

    public function mountSortsImages(): void
    {
        $this->cleanSortProperties();
    }

    private function cleanSortProperties(): void
    {
        $this->sort = ImageSort::cleanSort(is_string($this->sort) ? $this->sort : null);
        $this->dir = ImageSort::cleanDirection(is_string($this->dir) ? $this->dir : null);
    }

    /** What the sort adds to the grid's params; the defaults are sent too so the grid's address is the same either way. */
    protected function sortParams(): array
    {
        return ['sort' => ImageSort::cleanSort($this->sort), 'dir' => ImageSort::cleanDirection($this->dir)];
    }

    public function updatedSort(): void
    {
        $this->cleanSortProperties();
        // Choosing My rating shows the highest first, whatever direction the dates had.
        if ($this->sort === ImageSort::RATING) {
            $this->dir = ImageSort::DESC;
        }
        $this->reloadGridWithNewSort();
    }

    public function toggleDirection(): void
    {
        $this->dir = ImageSort::cleanDirection($this->dir) === ImageSort::DESC ? ImageSort::ASC : ImageSort::DESC;
        $this->reloadGridWithNewSort();
    }

    /** The remembered choice of this device, applied once when the page opens without a sort in its address. */
    public function applySort(string $sort, string $dir): void
    {
        $this->sort = ImageSort::cleanSort($sort);
        $this->dir = ImageSort::cleanDirection($dir);
        $this->reloadGridWithNewSort();
    }

    /**
     * Only the order changes: the grid keeps the search and filters it was last given (never the typed but unsubmitted
     * ones), starts at the top, and keeps the ticked images (the same images are in the list).
     */
    private function reloadGridWithNewSort(): void
    {
        $this->shownParams = array_merge($this->shownParams ?? $this->gridParams(), $this->sortParams());
        $this->dispatch('grid-reload', params: $this->shownParams, clearSelection: false);
    }
}
