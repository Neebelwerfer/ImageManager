<?php

namespace App\Support\Enums;

// Viewer, contributor and manager are stored on a share; owner is derived from albums.owner_id.
enum AlbumRole: string
{
    case Viewer = 'viewer';
    case Contributor = 'contributor';
    case Manager = 'manager';
    case Owner = 'owner';

    /** @return AlbumAbility[] */
    public function abilities(): array
    {
        $viewer = [AlbumAbility::View, AlbumAbility::Leave];
        $contributor = [...$viewer, AlbumAbility::AddImages, AlbumAbility::RemoveOwnImages];
        $manager = [...$contributor, AlbumAbility::RemoveAnyImage, AlbumAbility::Rename, AlbumAbility::ManageParticipants, AlbumAbility::ManageFolders];

        return match ($this) {
            self::Viewer => $viewer,
            self::Contributor => $contributor,
            self::Manager => $manager,
            // The owner cannot leave: the album would have no owner.
            self::Owner => [...array_filter($manager, fn ($a) => $a !== AlbumAbility::Leave), AlbumAbility::Delete],
        };
    }

    public function can(AlbumAbility $ability): bool
    {
        return in_array($ability, $this->abilities(), true);
    }

    /** Stored role values (not owner) that hold an ability, for queries. */
    public static function withAbility(AlbumAbility $ability): array
    {
        return array_values(array_map(fn (self $r) => $r->value, array_filter(self::shareable(), fn (self $r) => $r->can($ability))));
    }

    /** Roles that can be given to someone else. */
    public static function shareable(): array
    {
        return [self::Viewer, self::Contributor, self::Manager];
    }
}
