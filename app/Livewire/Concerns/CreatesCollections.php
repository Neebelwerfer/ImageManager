<?php

namespace App\Livewire\Concerns;

use App\Exceptions\CategoryNameTaken;
use App\Exceptions\RuleViolation;
use App\Models\Album;
use App\Models\ImageCategory;
use App\Services\AlbumService;
use App\Services\CategoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;

/**
 * The one way the screens create a category or a folder (Manage pages, the pickers' "Create" modals). The rules are in
 * CategoryService and AlbumService; each screen only chooses its own words for the refusals it can meet.
 */
trait CreatesCollections
{
    /**
     * @param 'category'|'album' $type
     * @param ?int $parentId the folder a new folder goes into; null = a top-level folder (ignored for categories)
     * @param array{taken?: string, forbidden?: string, gone?: string} $messages this screen's words; a broken rule
     *        without its own entry shows the rule's message
     * @return Album|ImageCategory|string the new entry, or the message to show
     */
    protected function createCollection(string $type, string $name, ?int $parentId = null, array $messages = []): Album|ImageCategory|string
    {
        try {
            return $type === 'category'
                ? app(CategoryService::class)->create(Auth::user(), $name)
                : app(AlbumService::class)->create(Auth::user(), $name, $parentId);
        } catch (CategoryNameTaken $e) {
            return $messages['taken'] ?? $e->getMessage();
        } catch (AuthorizationException) {
            return $messages['forbidden'] ?? 'You are not allowed to do that';
        } catch (ModelNotFoundException) {
            return $messages['gone'] ?? 'That folder no longer exists';
        } catch (RuleViolation $e) {
            return $e->getMessage();
        }
    }
}
