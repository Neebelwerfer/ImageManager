<?php

namespace Tests\Support;

use App\Models\Album;
use App\Models\User;
use App\Services\AlbumService;

/** The folder tree most folder tests start from: Family (root) / 2025 / Holiday. */
trait BuildsFamilyTree
{
    private Album $family;   // root

    private Album $y2025;    // Family / 2025

    private Album $holiday;  // Family / 2025 / Holiday

    private function buildFamilyTree(AlbumService $service, User $owner): void
    {
        $this->family = $service->createRoot($owner, 'Family');
        $this->y2025 = $service->createSubfolder($owner, $this->family, '2025');
        $this->holiday = $service->createSubfolder($owner, $this->y2025, 'Holiday');
    }
}
