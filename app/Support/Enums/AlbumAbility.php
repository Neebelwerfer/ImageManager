<?php

namespace App\Support\Enums;

// What a person may do in an album. Code asks for an ability, never for a role name,
// so finer permissions can be added later by changing AlbumRole::abilities() only.
enum AlbumAbility
{
    case View;
    case AddImages;
    case RemoveOwnImages;
    case RemoveAnyImage;
    case Rename;
    case ManageParticipants;
    /** Create, move and delete subfolders (M5). Renaming uses Rename; deleting the root stays Delete. */
    case ManageFolders;
    case Delete;
    case Leave;
}
